<?php

/**
 * 時差の設定 server_offset_time を、サイトのタイムゾーン site_timezone へ移す。
 *
 * 予約の日時（pub_date・unpub_date）は、これまで時差を足したサイトの時刻（本当の時刻 + 時差）として比べていた。
 * 時差を引いて、本当の時刻（UNIX 時間）にそろえる。
 * 下書きの中身（site_revision.content にシリアライズした pub_date・unpub_date とチェックサム）も直す。採用・復元で site_content に書き戻されるため。
 * server_offset_time の行が無ければ何もしない（流し直しても何も変わらない。行は 1 回目の移し替えで消すので、行の有無で済んだかが分かる）。
 * site_timezone の行が既にあれば上書きしない。
 *
 * 表が MyISAM の古いサイトでは ROLLBACK で戻せないので、済んだ段階を system_settings の server_offset_time_progress にカンマ区切りで残す。
 * 段階は、列ごと（site_content.pub_date など）と、下書きの中身（行ごとに site_revision.content@internalKey、全部済むと site_revision.content）。
 * 途中で止まってやり直しても、印にある段階は飛ばして続きから進むので、時差を二重に引かない（InnoDB では印も含めて全部戻る）。
 * 防げないのは、UPDATE と印の保存の間でプロセスが止まる、ごく短い隙間だけ（まれなので受け入れる）。
 * 最後に server_offset_time と印の行を消す。
 */
return static function (EvoMigrationHelper $m) {
    if (!$m->hasSetting('server_offset_time')) {
        return;
    }
    $offset = (int)$m->setting('server_offset_time');
    $tz = date_default_timezone_get();
    if (evo() && evo()->serverTimezone !== null) {
        $tz = evo()->serverTimezone;
    }
    $m->log('Moving server_offset_time to site_timezone', ['offset' => $offset, 'timezone' => $tz]);

    if (!$m->hasSetting('site_timezone')) {
        if ($offset === 0) {
            if ($tz !== 'Asia/Tokyo') {
                $m->saveSetting('site_timezone', $tz);
            }
        } else {
            $seconds = (new DateTime('now', new DateTimeZone($tz)))->getOffset() + $offset;
            if ($seconds === 32400) {
                $name = 'Asia/Tokyo';
            } elseif ($seconds === 0) {
                $name = 'UTC';
            } elseif ($seconds % 3600 === 0 && $seconds >= -12 * 3600 && $seconds <= 14 * 3600) {
                // Etc/GMT の符号は逆（UTC+9 は Etc/GMT-9）。名前は Etc/GMT-14 から Etc/GMT+12 まで
                $h = intdiv($seconds, 3600);
                $name = 'Etc/GMT' . ($h > 0 ? '-' : '+') . abs($h);
            } else {
                throw new EvoMigrationException(
                    sprintf('Cannot decide site_timezone from the offset (%d seconds, offset %d, timezone %s)', $seconds, $offset, $tz),
                    ['offset' => $offset, 'timezone' => $tz, 'seconds' => $seconds]
                );
            }
            if (!evo()->isTimezoneName($name)) {
                throw new EvoMigrationException(
                    sprintf('Invalid timezone name (%s)', $name),
                    ['offset' => $offset, 'timezone' => $tz, 'name' => $name]
                );
            }
            $m->saveSetting('site_timezone', $name);
        }
    }

    if ($offset === 0) {
        $m->deleteSetting('server_offset_time');
        return;
    }

    $targets = [
        'site_content' => ['pub_date', 'unpub_date'],
        'site_revision' => ['pub_date'],
        'site_htmlsnippets' => ['pub_date', 'unpub_date'],
    ];
    // 済んだ段階の印（カンマ区切り）。段階は「表.列」と、下書きの中身の site_revision.content（行ごとに site_revision.content@internalKey）
    $progressName = 'server_offset_time_progress';
    $progress = array_filter(explode(',', (string)$m->setting($progressName, '')), 'strlen');
    $mark = static function (string $entry, string $replace = '') use ($m, $progressName, &$progress) {
        if ($replace !== '') {
            $progress = array_diff($progress, [$replace]);
        }
        $progress[] = $entry;
        $m->saveSetting($progressName, implode(',', $progress));
    };
    $resumeKey = 0;
    $resumeEntry = '';
    foreach ($progress as $entry) {
        if (strpos($entry, 'site_revision.content@') === 0) {
            $resumeKey = (int)substr($entry, strlen('site_revision.content@'));
            $resumeEntry = $entry;
        }
    }
    if ($progress) {
        $m->log('Resuming from an interrupted run', ['done' => array_values($progress), 'offset' => $offset]);
    }

    $m->exec('START TRANSACTION', 'START TRANSACTION');
    try {
        foreach ($targets as $table => $columns) {
            if (!$m->tableExists($table)) {
                continue;
            }
            foreach ($columns as $column) {
                if (in_array("{$table}.{$column}", $progress, true)) {
                    continue;
                }
                $m->exec(
                    sprintf(
                        'UPDATE %1$s SET `%2$s` = `%2$s` - %3$d WHERE `%2$s` <> 0',
                        $m->table($table),
                        $column,
                        (int)$offset
                    ),
                    "UPDATE {$table}.{$column} minus offset"
                );
                $rows = (int)db()->getAffectedRows();
                $mark("{$table}.{$column}");
                $m->log('Corrected the schedule dates', ['table' => $table, 'column' => $column, 'rows' => $rows, 'offset' => $offset]);
            }
        }
        if ($m->tableExists('site_revision') && !in_array('site_revision.content', $progress, true)) {
            $rs = db()->select(
                'internalKey, content',
                $m->table('site_revision'),
                'internalKey > ' . (int)$resumeKey,
                'internalKey'
            );
            $fixed = 0;
            $skipped = 0;
            while ($row = db()->getRow($rs)) {
                $data = @unserialize((string)$row['content'], ['allowed_classes' => false]);
                if (!is_array($data)) {
                    $skipped++;
                    continue;
                }
                $changed = false;
                foreach (['pub_date', 'unpub_date'] as $key) {
                    $v = $data[$key] ?? 0;
                    if ((is_int($v) || (is_string($v) && preg_match('/^-?[0-9]+$/', $v))) && (int)$v !== 0) {
                        $data[$key] = (int)$v - $offset;
                        $changed = true;
                    }
                }
                if (!$changed) {
                    continue;
                }
                $content = serialize($data);
                $m->exec(
                    sprintf(
                        "UPDATE %s SET content='%s', checksum='%s' WHERE internalKey=%d",
                        $m->table('site_revision'),
                        db()->escape($content),
                        db()->escape(hash('crc32b', $content)),
                        (int)$row['internalKey']
                    ),
                    'UPDATE site_revision.content minus offset'
                );
                $entry = 'site_revision.content@' . (int)$row['internalKey'];
                $mark($entry, $resumeEntry);
                $resumeEntry = $entry;
                $fixed++;
            }
            $mark('site_revision.content', $resumeEntry);
            $m->log('Corrected the dates in drafts', ['table' => 'site_revision', 'column' => 'content', 'rows' => $fixed, 'skipped' => $skipped, 'offset' => $offset]);
        }
        $m->deleteSetting($progressName);
        $m->deleteSetting('server_offset_time');
        $m->exec('COMMIT', 'COMMIT');
    } catch (Throwable $e) {
        db()->query('ROLLBACK', false);
        throw new EvoMigrationException(
            sprintf(
                '%s (offset %d, done: %s. InnoDB rolls everything back; MyISAM keeps the done steps and a rerun continues after them)',
                $e->getMessage(),
                $offset,
                implode(', ', $progress) ?: 'none'
            ),
            ['offset' => $offset, 'done' => array_values($progress)],
            $e
        );
    }

    $m->log(
        'Not corrected: values already shifted by saving, and publishedon of documents published by schedule. '
        . 'If site_timezone is an Etc/GMT form, choose a named region in the global settings.',
        ['offset' => $offset],
        2
    );
};
