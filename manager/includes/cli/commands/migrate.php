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
        cli_print_setup_event(migrate_setup()->ensureHtaccess($baseUrl, ''));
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
        // 設定に言語ごとに違う文面が無いときに入れる文の言語。manager_language の行が無いサイトでは、設定の既定値（管理画面の言語と同じ）
        'manager_language' => (string) evo()->config('manager_language', ''),
        // CLI はサイトの設置場所を知らないので、--base-url を渡したときだけ .htaccess を置く・規則を足す（RewriteBase を誤らないため）。
        // 渡さなければ書き換えず、状態だけが出来事で返る。CLI は IIS を見分けられないので server_software は空
        'htaccess' => $baseUrl !== null ? ['base_url' => $baseUrl, 'server_software' => ''] : null,
    ]);
} catch (Throwable $e) {
    cli_usage('Error: ' . $e->getMessage());
}

foreach ($result['events'] as $event) {
    cli_print_setup_event($event);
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
