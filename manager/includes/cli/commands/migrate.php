<?php
/**
 * Command: migrate
 * Description: 未適用のマイグレーションを適用し、アップデーターと同じ残りの手順を行う
 */

require_once MODX_CORE_PATH . 'migrator.class.inc.php';
require_once MODX_CORE_PATH . 'setup.class.inc.php';

$usage = 'Usage: php evo.php migrate [--convert-utf8mb4|--skip-utf8mb4] [--convert-innodb] [--offset-timezone='
    . implode('|', EvoOffsetTimezone::ALL_CHOICES) . '] [--base-url=<path>]';
try {
    $parsedArgs = cli_migrate_args($args);
} catch (InvalidArgumentException $e) {
    cli_usage($usage);
}
$convertUtf8mb4 = $parsedArgs['convert_utf8mb4'];
$convertInnodb = $parsedArgs['convert_innodb'];
$offsetTimezone = $parsedArgs['offset_timezone'];
// サイトの設置場所。渡したときだけ、Web のアップデーターと同じく .htaccess を置く・規則を足す
$baseUrl = $parsedArgs['base_url'];

$migrator = new EvoMigrator();

// 1.0.0J より古い DB は上げない（Web のアップデーターと同じ確かめ）
try {
    if (EvoMigrator::isUnsupportedOldDb()) {
        cli_usage(
            'This database is from a version older than 1.0.0J and cannot be upgraded to this version. '
            . 'The database has not been changed. Restore the previous site files.'
        );
    }
    $pendingMigrations = $migrator->pending();
} catch (Throwable $e) {
    cli_usage('Error: ' . $e->getMessage());
}

// アップデート待ち（未適用のマイグレーションがある、または settings_version が本体のバージョンと違う）でなければ、DB は変えない。
// --base-url を渡したときは .htaccess の手順だけを行う（警告を見て渡し直したときに置けるように）
if (!$migrator->updatePending()) {
    cli_out('Nothing to migrate.');
    if ($baseUrl !== null) {
        migrate_print_event(migrate_setup()->ensureHtaccess($baseUrl, ''));
    }
    return;
}

// ここから upgrade() を呼ぶまでの確かめは、何も変えずに止める
// InnoDB でない表、時差の直し方（--offset-timezone）、utf8mb4 の選択、config.inc.php への書き込み（system:upgrade と共通）。この順に見る。
// 時差の直し方は、移し替えのマイグレーションが止まるより前に、手前のマイグレーションを流さずに確かめる
$problem = cli_upgrade_preflight($convertUtf8mb4, $convertInnodb, 'migrate', static function () use ($offsetTimezone, $pendingMigrations): ?string {
    return cli_offset_timezone_problem($offsetTimezone, $pendingMigrations);
});
if ($problem !== null) {
    cli_usage($problem);
}

// 確かめがすべて通ってから、upgrade() の前に変換する（upgrade() は InnoDB でない表が残ると中断する）
if ($convertInnodb) {
    migrate_convert_innodb((string) db()->table_prefix, cli_migrate_rerun($convertUtf8mb4, true, $offsetTimezone, $baseUrl));
}

try {
    $result = migrate_setup()->upgrade([
        // 選ばなかったとき（文字セットが utf8mb4 でない表が無く、上の確かめで止まらなかったとき）は、Web の既定と同じく変換の手順を通す。
        // 変える表が無いので、表も DB の既定も変わらない
        'convert_utf8mb4' => $convertUtf8mb4 ?? true,
        // 管理画面のテーマが RevoStyle のサイトは、聞かずに AuroraFlow へ切り替える（Web はオプションの画面で聞く）
        'switch_revostyle' => true,
        // 時差の直し方は、移し替えのマイグレーションが未適用のときだけ渡す（選べない値は上の確かめで止めている）。
        // 移し替えが済んだサイトに時差の行が残っていても、選んだ値を当てない
        'offset_timezone_choice' => in_array(EvoOffsetTimezone::MIGRATION_ID, $pendingMigrations, true) ? $offsetTimezone : null,
        // 設定にメールの文面が無いときに入れる文の言語。manager_language の行が無いサイトでは、設定の既定値（管理画面の言語と同じ）
        'manager_language' => (string) evo()->config('manager_language', ''),
        // CLI はサイトの設置場所を知らないので、--base-url を渡したときだけ .htaccess を置く・規則を足す（RewriteBase を誤らないため）。
        // 渡さなければ書き換えず、状態だけが出来事で返る。CLI は IIS を見分けられないので server_software は空
        'htaccess' => $baseUrl !== null ? ['base_url' => $baseUrl, 'server_software' => ''] : null,
    ]);
} catch (Throwable $e) {
    cli_usage('Error: ' . $e->getMessage());
}

foreach ($result['events'] as $event) {
    migrate_print_event($event);
}

if ($result['aborted'] || $result['errors'] > 0) {
    if (!$result['aborted']) {
        cli_err('No migration was recorded. Fix the error and run ' . cli_migrate_rerun($convertUtf8mb4, $convertInnodb, $offsetTimezone, $baseUrl) . ' again.');
    }
    exit(1);
}

/**
 * アップデートの手順（ログはシステムログの Upgrade に残す）
 */
function migrate_setup(): EvoSetup
{
    return new EvoSetup(static function (string $message, array $context, string $level): void {
        evo()->logEvent(0, $level === 'error' ? 3 : 1, $message, 'Upgrade', $context);
    });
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
                cli_out("Applied the fix for server_offset_time ({$data['choice']}, site_timezone: {$data['site_timezone']})");
            } elseif ($status === 'skipped' && isset($data['choice'])) {
                // 当てる必要があったのに DB を書けなかった
                cli_err("Warning: could not apply the fix for server_offset_time ({$data['choice']}, site_timezone: {$data['site_timezone']})");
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
            if (isset($data['base_url'])) {
                migrate_print_htaccess($data['result'], $data['base_url']);
                return;
            }
            if ($status === 'warning') {
                cli_err(
                    'Warning: .htaccess '
                    . ($data['result'] === EvoHtaccess::MISSING ? 'is missing. To place it' : 'has no rewrite rules. To add them')
                    . ', run php evo.php migrate --base-url=<URL path of this site, e.g. / or /sub/>.'
                    . ' Ignore this on nginx or IIS, which do not use .htaccess.'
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

/**
 * --base-url を渡したときの .htaccess の結果（EvoSetup::ensureHtaccess() の result）を出す。置けない・足せないときは標準エラーへ。
 * RewriteBase は EvoHtaccess::ensure() が書くのと同じ形（/sub/ なら /sub）で出す
 */
function migrate_print_htaccess(string $result, string $baseUrl): void
{
    $rewriteBase = '/' . trim($baseUrl, '/');
    switch ($result) {
        case EvoHtaccess::PLACED:
            cli_out("Placed .htaccess from sample.htaccess (RewriteBase {$rewriteBase})");
            return;
        case EvoHtaccess::ADDED:
            cli_out("Added the rewrite rules to .htaccess (RewriteBase {$rewriteBase})");
            return;
        case EvoHtaccess::EXISTS:
            cli_out('.htaccess already has the rewrite rules (not changed)');
            return;
        case EvoHtaccess::NO_SAMPLE:
            cli_err(
                'Warning: .htaccess is missing and sample.htaccess was not found. '
                . "Put sample.htaccess from the release and run php evo.php migrate --base-url={$baseUrl} again."
            );
            return;
        case EvoHtaccess::NO_REWRITE:
            cli_err(
                'Warning: could not add the rewrite rules to .htaccess. '
                . "Add the lines from # BEGIN MODX to # END MODX of sample.htaccess with RewriteBase {$rewriteBase}."
            );
            return;
        case EvoHtaccess::FAILED_PLACE:
            cli_err('Warning: could not rename sample.htaccess to .htaccess.');
            return;
        case EvoHtaccess::FAILED_WRITE:
            cli_err("Warning: placed .htaccess but could not set RewriteBase {$rewriteBase} in it. Set it yourself.");
            return;
    }
}
