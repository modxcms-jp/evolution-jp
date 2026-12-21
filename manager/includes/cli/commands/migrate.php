<?php
/**
 * Command: migrate
 * Description: 未適用のマイグレーションを適用し、アップデーターと同じ残りの手順を行う
 */

require_once MODX_CORE_PATH . 'migrator.class.inc.php';
require_once MODX_CORE_PATH . 'setup.class.inc.php';

$usage = 'Usage: php evo.php migrate [--convert-utf8mb4|--skip-utf8mb4] [--convert-innodb]';
$convertUtf8mb4 = null;
$convertInnodb = false;
foreach ($args as $arg) {
    if ($arg === '--convert-innodb' && !$convertInnodb) {
        $convertInnodb = true;
        continue;
    }
    if ($arg === '--convert-utf8mb4' && $convertUtf8mb4 === null) {
        $convertUtf8mb4 = true;
        continue;
    }
    if ($arg === '--skip-utf8mb4' && $convertUtf8mb4 === null) {
        $convertUtf8mb4 = false;
        continue;
    }
    cli_usage($usage);
}

$migrator = new EvoMigrator();

// baseline を通していない DB は、Web のアップデーター（install/）で上げる（EvoMigrator::requiresInstaller()）
$problem = cli_baseline_problem('migrate');
if ($problem !== null) {
    cli_usage($problem);
}
try {
    $pendingMigrations = $migrator->pending();
} catch (Throwable $e) {
    cli_usage('Error: ' . $e->getMessage());
}

// アップデート待ち（未適用のマイグレーションがある、または settings_version が本体のバージョンと違う）でなければ、何もしない
if (!$migrator->updatePending()) {
    cli_out('Nothing to migrate.');
    return;
}

// ここから upgrade() を呼ぶまでの確かめは、何も変えずに止める
// InnoDB でない表、時差の直し方、utf8mb4 の選択、config.inc.php への書き込み（system:upgrade と共通）。この順に見る
$problem = cli_upgrade_preflight($convertUtf8mb4, $convertInnodb, 'migrate', static function () use ($pendingMigrations): ?string {
    // 時差から時間帯を決められないサイトは、直し方を利用者が選ぶ。移し替えのマイグレーションが止まるときと同じ文を、
    // 手前のマイグレーションを流す前に出す
    if (!in_array(EvoOffsetTimezone::MIGRATION_ID, $pendingMigrations, true)) {
        return null;
    }
    $offsetPending = EvoOffsetTimezone::pendingChoice();
    if ($offsetPending === null) {
        return null;
    }
    return EvoOffsetTimezone::failureMessage(
        $offsetPending['offset'],
        $offsetPending['timezone'],
        (string) db()->table_prefix . 'system_settings'
    );
});
if ($problem !== null) {
    cli_usage($problem);
}

// 確かめがすべて通ってから、upgrade() の前に変換する（upgrade() は InnoDB でない表が残ると中断する）
if ($convertInnodb) {
    migrate_convert_innodb((string) db()->table_prefix, cli_migrate_rerun($convertUtf8mb4, true));
}

$setup = new EvoSetup(static function (string $message, array $context, string $level): void {
    evo()->logEvent(0, $level === 'error' ? 3 : 1, $message, 'Upgrade', $context);
});

try {
    // .htaccess は書き換えない（CLI ではサイトの設置場所が分からず、RewriteBase を誤るため）。状態だけが出来事で返る。
    // 時差の直し方は渡さない（上の確かめで、選ぶ必要のあるサイトは止めている）
    $result = $setup->upgrade([
        // 選ばなかったとき（文字セットが utf8mb4 でない表が無く、上の確かめで止まらなかったとき）は、Web の既定と同じく変換の手順を通す。
        // 変える表が無いので、表も DB の既定も変わらない
        'convert_utf8mb4' => $convertUtf8mb4 ?? true,
        // 管理画面のテーマが RevoStyle のサイトは、聞かずに AuroraFlow へ切り替える（Web はオプションの画面で聞く）
        'switch_revostyle' => true,
    ]);
} catch (Throwable $e) {
    cli_usage('Error: ' . $e->getMessage());
}

foreach ($result['events'] as $event) {
    migrate_print_event($event);
}

if ($result['aborted'] || $result['errors'] > 0) {
    if (!$result['aborted']) {
        cli_err('No migration was recorded. Fix the error and run php evo.php migrate again.');
    }
    exit(1);
}

/**
 * InnoDB でない本体の表を 1 表ずつ InnoDB に変換し、経過を出す。Web の変換の段と同じロックを使い、重なれば止まる。
 * 失敗したら止まる（済んだ表は InnoDB のまま残り、やり直すと残りの表から続く）
 */
function migrate_convert_innodb(string $prefix, string $rerun): void
{
    $tables = EvoMigrator::nonInnodbCoreTables($prefix);
    if ($tables === null) {
        cli_usage('Error: could not list the tables to convert to InnoDB: ' . db()->getLastError());
    }

    $converter = new EvoInnodbConverter();
    foreach ($tables as $table) {
        $name = $table['name'];
        $size = evo()->nicesize($table['bytes']);
        $result = $converter->convertExclusive($prefix, $name, static function () use ($name, $size): void {
            cli_out("Converting {$name} to InnoDB ({$size}) ...");
        });

        if ($result['status'] === 'converted') {
            if ($result['already']) {
                continue;
            }
            evo()->logEvent(0, 1, 'Converted table to InnoDB', 'Upgrade', [
                'table' => $name,
                'bytes' => $table['bytes'],
                'seconds' => $result['seconds'],
            ]);
            cli_out("Converted {$name} ({$result['seconds']} s)");
            continue;
        }

        if ($result['status'] === 'busy') {
            $running = $result['converting'] !== null ? " (table {$result['converting']})" : '';
            cli_usage(
                "Another conversion to InnoDB is running{$running}. "
                . "Wait until it finishes and run {$rerun} again."
            );
        }

        // invalid は一覧から渡すので起きないが、来たら失敗と同じに扱う
        $cause = $result['cause'] ?: EvoInnodbConverter::CAUSE_OTHER;
        evo()->logEvent(0, 3, 'Failed to convert table to InnoDB', 'Upgrade', [
            'table' => $name,
            'status' => $result['status'],
            'seconds' => $result['seconds'],
            'error' => $result['error'],
            'cause' => $cause,
        ]);
        cli_err("Failed to convert {$name} to InnoDB: {$result['error']}");
        cli_usage(cli_innodb_failure_hint($cause, $rerun));
    }
}

/**
 * EvoSetup の出来事を 1 行ずつ出す。失敗と警告は標準エラーへ出す。出すものが無い出来事は何も出さない
 */
function migrate_print_event(array $event): void
{
    $data = $event['data'];
    $status = $event['status'];

    switch ($event['step']) {
        case 'innodb':
            if ($status === 'failed') {
                cli_err(cli_innodb_message($data['tables']));
            }
            return;

        case 'offset_timezone':
            if ($status === 'ok') {
                cli_out("Applied the fix for server_offset_time ({$data['choice']}, {$data['timezone']})");
            }
            return;

        case 'migrations':
            foreach ($data['applied'] as $id) {
                cli_out("Applied {$id}");
            }
            if ($status === 'failed') {
                $target = $data['failed'] !== null ? "Migration {$data['failed']} failed" : 'Migration failed';
                cli_err("{$target}: {$data['error']}");
            }
            return;

        case 'create_tables':
            if ($status === 'ok') {
                cli_out("Created missing tables ({$data['file']})");
            }
            return;

        case 'event_names':
            if ($status === 'ok') {
                cli_out('Synchronized event names');
            }
            return;

        case 'database_default':
            if ($status === 'failed') {
                cli_err(
                    "Warning: could not change the default charset of the database {$data['database']} "
                    . "to utf8mb4 ({$data['collation']}): {$data['error']}"
                );
            }
            return;

        case 'convert_utf8mb4':
            if ($status === 'skipped') {
                cli_err("Warning: skipped the conversion to utf8mb4 ({$data['reason']})");
                return;
            }
            if ($data['database_default'] !== null) {
                migrate_print_event($data['database_default']);
            }
            foreach ($data['tables'] as $table) {
                cli_out("Converted {$table} to utf8mb4_general_ci");
            }
            return;

        case 'database':
            if ($status === 'failed') {
                foreach ($data['errors'] as $error) {
                    cli_err('SQL failed: ' . $error['error'] . (isset($error['sql']) ? ' -- ' . $error['sql'] : ''));
                }
            }
            return;

        case 'write_config':
            // 書けなかったときの中身（DB のパスワードを含む）は出さない
            if ($status === 'failed') {
                cli_err('Failed to write manager/includes/config.inc.php');
                return;
            }
            cli_out('Rewrote manager/includes/config.inc.php');
            return;

        case 'elements':
            foreach ($data['types'] as $type => $entries) {
                foreach ($entries['skipped'] as $skipped) {
                    $reasons = $skipped['reasons'] ? ' (' . implode(' / ', $skipped['reasons']) . ')' : '';
                    cli_err("Warning: element {$type} {$skipped['path']} was left out: {$skipped['message']}{$reasons}");
                }
                foreach ($entries['items'] as $item) {
                    $label = "Element {$type} {$item['name']}";
                    if ($item['status'] === 'failed') {
                        cli_err("{$label}: failed: {$item['message']}");
                    } elseif ($item['status'] === 'body_missing') {
                        cli_err("Warning: {$label}: skipped: {$item['message']}");
                    } else {
                        cli_out("{$label}: {$item['status']}" . ($item['version'] !== '' ? " ({$item['version']})" : ''));
                    }
                }
            }
            return;

        case 'private_flags':
            cli_out('Recalculated private flags of documents');
            return;

        case 'mail_texts':
            if ($status === 'failed') {
                cli_err("Warning: could not add the mail text settings: {$data['error']}");
            } elseif (!empty($data['settings'])) {
                cli_out('Added mail text settings: ' . implode(', ', $data['settings']));
            }
            return;

        case 'manager_theme':
            if ($status === 'warning') {
                cli_err(
                    "Warning: did not switch the manager theme from {$data['from']} to {$data['to']}: "
                    . ($data['result'] === 'missing' ? "manager/media/style/{$data['to']}/ is missing" : $data['error'])
                );
            } elseif ($status === 'ok' && $data['result'] === 'switched') {
                cli_out(sprintf(
                    'Switched the manager theme from %s to %s (system setting: %s, users: %d)',
                    $data['from'],
                    $data['to'],
                    $data['system'] ? 'yes' : 'no',
                    $data['users']
                ));
            }
            return;

        case 'settings_version':
            if ($status === 'failed') {
                cli_err("Failed to update settings_version: {$data['error']}");
                return;
            }
            cli_out("Updated settings_version to {$data['version']}");
            return;

        case 'record_migrations':
            if ($status === 'failed') {
                cli_err("Failed to record the migrations: {$data['error']}");
            } elseif ($status === 'ok' && $data['migrations']) {
                $count = count($data['migrations']);
                cli_out(sprintf('Recorded %d migration%s', $count, $count === 1 ? '' : 's'));
            }
            return;

        case 'htaccess':
            if ($status === 'warning') {
                cli_err(
                    'Warning: .htaccess ' . ($data['result'] === EvoHtaccess::MISSING ? 'is missing' : 'has no rewrite rules')
                    . '. Save the system settings with friendly URLs on in the manager, or run the updater (install/).'
                );
            }
            return;

        case 'cleanup':
            if (!empty($data['left'])) {
                cli_err('Warning: could not remove ' . count($data['left']) . ' file(s) under assets/cache/');
            }
            cli_out('Cleared cache');
            return;
    }
}
