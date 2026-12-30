<?php

/**
 * 下書きの表 site_revision を site_drafts に変える（1 つの文書に 1 行。主キーは docid）。
 * 状態は draft・scheduled（予約中）・failed（予約の採用に失敗）の 3 つにし、失敗の理由は description の接頭辞から専用の列へ分ける。
 * 下書きの中身・予約の日時・最後に保存した日時と利用者は変えない。
 * 新しい表に入らないもの（文書の下書きでない行・履歴・申請や承認の記録・説明）は、元の形のまま site_revision_old に残す。
 *
 * どこで止まっても流し直せる。値の変更は、変える前の値の行だけを対象にし、表の形は最後の 1 文で変える。
 */
return static function (EvoMigrationHelper $m) {
    if (!$m->tableExists('site_revision')) {
        return;
    }
    $revision = $m->table('site_revision');
    $count = static function (string $table, string $where = '1=1') use ($m): int {
        return (int)$m->rows("SELECT COUNT(*) AS n FROM {$table} WHERE {$where}")[0]['n'];
    };
    // 残す表の名前。行の入った同じ名前の表があれば番号を付ける。空の表は、前の実行が作った直後に止まったものなので作り直す
    $keepName = static function (string $base) use ($m, $count): string {
        for ($i = 1; ; $i++) {
            $name = $base . '_old' . ($i === 1 ? '' : $i);
            if (!$m->tableExists($name) || $count($m->table($name)) === 0) {
                $m->dropTableIfExists($name);
                return $name;
            }
        }
    };

    // 新しい表が先にある（新しい版で使ったあとに、前の版のバックアップを戻したときなど）。前の版の表を正とする
    if ($m->tableExists('site_drafts')) {
        $rows = $count($m->table('site_drafts'));
        if ($rows === 0) {
            $m->dropTableIfExists('site_drafts');
        } else {
            $kept = $keepName('site_drafts');
            $m->exec(sprintf('RENAME TABLE %s TO %s', $m->table('site_drafts'), $m->table($kept)));
            $m->log(
                'Both site_revision and site_drafts existed. Kept the rows of site_drafts in another table; it can be dropped if not needed',
                ['table' => $kept, 'rows' => $rows],
                2
            );
        }
    }

    // 新しい表に入らないものを、元の形のまま残す
    $notDraft = "(element<>'resource' OR version<>0)";
    $extra = "({$notDraft} OR submittedon<>0 OR submittedby<>0 OR approvedon<>0 OR approvedby<>0"
        . " OR (description<>'' AND LEFT(description, 13)<>'adopt_failed:'))";
    $rows = $count($revision, $extra);
    if ($rows) {
        $kept = $keepName('site_revision');
        $m->exec(sprintf('CREATE TABLE %s LIKE %s', $m->table($kept), $revision));
        $m->exec('START TRANSACTION');
        try {
            $m->exec(sprintf('INSERT INTO %s SELECT * FROM %s WHERE %s', $m->table($kept), $revision, $extra));
            $m->exec("DELETE FROM {$revision} WHERE {$notDraft}");
            $m->exec(
                "UPDATE {$revision} SET submittedon=0, submittedby=0, approvedon=0, approvedby=0,"
                . " description=IF(LEFT(description, 13)='adopt_failed:', description, '') WHERE {$extra}"
            );
            $m->exec('COMMIT');
        } catch (Throwable $e) {
            db()->query('ROLLBACK', false);
            throw $e;
        }
        $m->log(
            'Kept the rows of site_revision that do not fit in site_drafts in another table; it can be dropped if not needed',
            ['table' => $kept, 'rows' => $rows]
        );
    }

    $code = "varchar(20) NOT NULL DEFAULT ''";
    $field = "varchar(50) NOT NULL DEFAULT ''";
    $m->addColumn('site_revision', 'failure_code', $code);
    $m->addColumn('site_revision', 'failure_field', $field);
    // 理由は「adopt_failed:<コード>」か「adopt_failed:<コード>:<項目名>」
    $m->exec(
        "UPDATE {$revision} SET failure_code=SUBSTRING_INDEX(SUBSTRING(description, 14), ':', 1),"
        . " failure_field=IF(LOCATE(':', description, 14)=0, '', SUBSTRING(description, LOCATE(':', description, 14)+1)),"
        . " status='failed' WHERE status='draft' AND LEFT(description, 13)='adopt_failed:'"
    );
    // 日時の無い予約は、これまでも採用されなかった
    $m->exec(
        "UPDATE {$revision} SET status=IF(status='standby' AND pub_date<>0, 'scheduled', 'draft')"
        . " WHERE status NOT IN ('draft', 'scheduled', 'failed')"
    );
    $m->exec("UPDATE {$revision} SET content='' WHERE content IS NULL");

    $m->exec(
        "ALTER TABLE {$revision}"
        . ' DROP PRIMARY KEY, DROP INDEX `idx_revision`, DROP COLUMN `internalKey`, DROP COLUMN `element`, DROP COLUMN `version`,'
        . ' DROP COLUMN `description`, DROP COLUMN `submittedon`, DROP COLUMN `submittedby`, DROP COLUMN `approvedon`,'
        . ' DROP COLUMN `approvedby`, DROP COLUMN `checksum`,'
        . ' CHANGE COLUMN `elmid` `docid` int(10) NOT NULL FIRST,'
        . " MODIFY COLUMN `status` varchar(20) NOT NULL DEFAULT 'draft' COMMENT 'draft,scheduled,failed' AFTER `docid`,"
        . ' MODIFY COLUMN `content` mediumtext NOT NULL AFTER `status`,'
        . " MODIFY COLUMN `pub_date` int(20) NOT NULL DEFAULT '0' AFTER `content`,"
        . " MODIFY COLUMN `failure_code` {$code} AFTER `pub_date`,"
        . " MODIFY COLUMN `failure_field` {$field} AFTER `failure_code`,"
        . ' ADD PRIMARY KEY (`docid`),'
        . " COMMENT='Contains document drafts.',"
        . ' RENAME TO ' . $m->table('site_drafts')
    );
    $m->log('Converted site_revision to site_drafts', ['table' => 'site_drafts', 'rows' => $count($m->table('site_drafts'))]);
};
