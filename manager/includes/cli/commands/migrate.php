<?php
/**
 * Command: migrate
 * Description: 未適用のマイグレーションを適用し、アップデーターと同じ残りの手順を行う
 */

require_once MODX_CORE_PATH . 'migrator.class.inc.php';
require_once MODX_CORE_PATH . 'setup.class.inc.php';

$usage = 'Usage: php evo.php migrate [--convert-utf8mb4|--skip-utf8mb4]';
$convertUtf8mb4 = null;
foreach ($args as $arg) {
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
try {
    $requiresInstaller = $migrator->requiresInstaller();
    $pendingMigrations = $migrator->pending();
} catch (Throwable $e) {
    cli_usage('Error: ' . $e->getMessage());
}
if ($requiresInstaller) {
    cli_usage(
        'This database has not been upgraded with the installer yet. '
        . 'Upgrade it with the installer (install/) instead of php evo.php migrate.'
    );
}

// アップデート待ち（未適用のマイグレーションがある、または settings_version が本体のバージョンと違う）でなければ、何もしない
if (!$migrator->updatePending()) {
    cli_out('Nothing to migrate.');
    return;
}

// ここから upgrade() を呼ぶまでの確かめは、何も変えずに止める
$missingFiles = EvoSetup::installerFilesMissing();
if ($missingFiles) {
    cli_usage(
        'These files of the installer are missing: ' . implode(', ', $missingFiles) . '. '
        . 'Put the install/ directory of the package back and run php evo.php migrate again.'
    );
}

// InnoDB でない本体の表が残っていれば、upgrade() も同じ確かめで中断する。ほかの確かめより先に知らせるため、ここでも見る
$prefix = (string) db()->table_prefix;
$nonInnodbTables = EvoSetup::nonInnodbTables($prefix);
if ($nonInnodbTables) {
    migrate_print_event(['step' => 'innodb', 'status' => 'failed', 'data' => ['tables' => $nonInnodbTables]]);
    exit(1);
}

// 時差から時間帯を決められないサイトは、直し方を利用者が選ぶ。移し替えのマイグレーションが止まるときと同じ文を、
// 手前のマイグレーションを流す前に出す
require_once MODX_CORE_PATH . 'offset_timezone.class.inc.php';
if (in_array(EvoOffsetTimezone::MIGRATION_ID, $pendingMigrations, true)) {
    $offsetPending = EvoOffsetTimezone::pendingChoice();
    if ($offsetPending !== null) {
        cli_usage(EvoOffsetTimezone::failureMessage(
            $offsetPending['offset'],
            $offsetPending['timezone'],
            $prefix . 'system_settings'
        ));
    }
}

// utf8mb4 への変換は時間がかかり、text 系の列の型が広がって戻せないので、対象の表があるときは選ばせる
$utf8mb4Targets = EvoSetup::utf8mb4Targets($prefix);
if ($utf8mb4Targets === null) {
    cli_usage('Error: could not list the tables to convert to utf8mb4: ' . db()->getLastError());
}
if ($utf8mb4Targets && $convertUtf8mb4 === null) {
    cli_usage(
        'These core tables are not utf8mb4_general_ci: ' . implode(', ', $utf8mb4Targets) . ".\n"
        . "Run php evo.php migrate again with one of these options:\n"
        . "  --convert-utf8mb4  convert them to utf8mb4_general_ci (takes time on a large site; text columns get wider and it cannot be undone)\n"
        . '  --skip-utf8mb4     leave them as they are'
    );
}

if (!EvoSetup::configWritable()) {
    cli_usage(
        'manager/includes/config.inc.php is not writable by this user. '
        . 'Run php evo.php migrate as the user of the web server, or fix the owner of the file.'
    );
}

$setup = new EvoSetup(static function (string $message, array $context, string $level): void {
    evo()->logEvent(0, $level === 'error' ? 3 : 1, $message, 'Upgrade', $context);
});

try {
    // .htaccess は書き換えない（CLI ではサイトの設置場所が分からず、RewriteBase を誤るため）。状態だけが出来事で返る。
    // 時差の直し方は渡さない（上の確かめで、選ぶ必要のあるサイトは止めている）
    $result = $setup->upgrade([
        // 対象の表が無いときは、Web の既定と同じく行う（DB の既定の文字セットをそろえる）
        'convert_utf8mb4' => $convertUtf8mb4 ?? true,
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
 * EvoSetup の出来事を 1 行ずつ出す。失敗と警告は標準エラーへ出す。出すものが無い出来事は何も出さない
 */
function migrate_print_event(array $event): void
{
    $data = $event['data'];
    $status = $event['status'];

    switch ($event['step']) {
        case 'innodb':
            if ($status === 'failed') {
                cli_err(
                    'These core tables are not InnoDB: ' . implode(', ', $data['tables']) . '. '
                    . 'Convert them to InnoDB with the installer (install/) before running php evo.php migrate.'
                );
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
