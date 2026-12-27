<?php
/**
 * Command: install
 * Description: 新規インストール。Web のインストーラーと同じ確かめ（EvoInstallPreflight）と手順の並び（EvoSetup::install()）を通す。
 * 値はオプションと環境変数で受け、対話はしない（足りない値は名前を並べて止まる）。
 * evo.php が EVO_CLI_INSTALL を決めるので、起動では DB につながず設定も読まない。接続はここで行う
 */

require_once MODX_CORE_PATH . 'install_log.class.inc.php';
require_once MODX_CORE_PATH . 'install_preflight.class.inc.php';
require_once MODX_CORE_PATH . 'migrator.class.inc.php';
require_once MODX_CORE_PATH . 'setup.class.inc.php';

if (in_array('--help', $args, true)) {
    cli_out(install_usage());
    return;
}

// 1. 値を読む。管理者のパスワードは読んだらすぐ環境から消す（子のプロセスへ渡さない）。
//    DB のパスワードは消さない（この実行の中で config.inc.php を読むときにも使う）
$env = [];
foreach (cli_install_values() as $def) {
    if ($def['env'] !== null && getenv($def['env']) !== false) {
        $env[$def['env']] = getenv($def['env']);
    }
}
putenv('EVO_ADMIN_PASSWORD');

try {
    $input = cli_install_args($args, $env);
} catch (InvalidArgumentException $e) {
    cli_err($e->getMessage());
    cli_usage(install_usage_line());
}
unset($env['EVO_ADMIN_PASSWORD']);

$missing = cli_install_missing($input);
if ($missing) {
    cli_err('Missing values: ' . implode(', ', $missing));
    cli_usage('Nothing was changed. See php evo.php install --help.');
}

$input['table_prefix'] = EvoInstallPreflight::normalizePrefix($input['table_prefix']);
foreach (cli_install_env_warnings($input, $env) as $warning) {
    cli_err($warning);
}
// .env（環境変数）の SITE_URL があれば、Web と同じくサイトの URL（fixed_site_url）は書かない
$siteUrl = init::env_site_url() ? null : $input['site_url'];
if ($input['site_url'] !== null && $siteUrl === null) {
    cli_err('Warning: SITE_URL is set in the environment (.env). The site uses it, and --site-url is not saved.');
}

// 2. 実行するユーザー。CLI のユーザーで作った設定ファイル・キャッシュ・content/ を、ウェブサーバーが書けなくなるため
$ownerProblem = cli_owner_problem(MODX_BASE_PATH, 'install');
if ($ownerProblem !== null) {
    cli_usage($ownerProblem . ' Nothing was changed.');
}

// 3. 入っているサイト（config.inc.php に $lastInstallTime がある）は、その値でつないで状態を説明し、何も変えない
$config = EvoConfigFile::load();
if ($config && $config['lastInstallTime']) {
    install_report_installed($config);
    return;
}

// 4. 確かめ（何も変えない）。--check は全部の行を出し、そうでなければ通らなかった行だけを出す
$check = $input['check'];
$dbName = $input['db_name'];
$prefix = $input['table_prefix'];
$collation = $input['collation'];
$rows = [['ok' => true, 'text' => sprintf('PHP %s (pdo_mysql, mbstring)', PHP_VERSION)]];

$connected = EvoInstallPreflight::connect($input['db_host'], $input['db_user'], $input['db_password']);
$rows[] = $connected
    ? ['ok' => true, 'text' => "Database server {$input['db_host']} (" . db()->getVersion() . ')']
    : ['ok' => false, 'text' => "Could not connect to the database server {$input['db_host']} as {$input['db_user']}"
        . (db()->getLastError() ? ': ' . db()->getLastError() : '')];

$backupDir = trim(substr(EvoSnapshotStore::defaultDir(), strlen(MODX_BASE_PATH)), '/');
foreach (cli_install_check_rows(EvoInstallPreflight::checks(), $backupDir, 'install_path_exists', 'install_path_creatable') as $row) {
    // つながらないときの InnoDB の行は、接続の行で足りる
    if (!$connected && $row['text'] === 'InnoDB is available') {
        continue;
    }
    $rows[] = $row;
}

$rows[] = install_language_available($input['language'])
    ? ['ok' => true, 'text' => "Manager language {$input['language']}"]
    : ['ok' => false, 'text' => "Manager language {$input['language']} is not available (manager/includes/lang/<code>.php)"];

$dbState = null;
$inputProblem = $prefix === '' ? 'prefix_empty' : EvoInstallPreflight::inputProblem($dbName, $collation, $prefix);
if ($inputProblem !== '') {
    $rows[] = ['ok' => false, 'text' => install_input_message($inputProblem, $dbName, $collation, $prefix)];
} elseif ($connected) {
    $collations = EvoInstallPreflight::installableCollations();
    $rows[] = in_array($collation, $collations, true)
        ? ['ok' => true, 'text' => "Collation {$collation}"]
        : ['ok' => false, 'text' => "Collation {$collation} is not available on this database server. Use one of: " . implode(', ', $collations)];

    $dbState = EvoInstallPreflight::databaseState($dbName, $prefix);
    $rows[] = install_database_row($dbState, $dbName, $prefix, $collation);
}

$adminProblem = EvoInstallPreflight::adminProblem($input['admin_user'], $input['admin_email'], $input['admin_password']);
$rows[] = $adminProblem === ''
    ? ['ok' => true, 'text' => "Administrator {$input['admin_user']} <{$input['admin_email']}>"]
    : ['ok' => false, 'text' => cli_install_admin_message($adminProblem)];

$failures = install_print_rows($rows, $check);
if ($failures > 0) {
    cli_usage(sprintf('%d problem%s found. Nothing was changed.', $failures, $failures === 1 ? '' : 's'));
}
if ($check) {
    cli_out('Ready to install.');
    return;
}

// 5. ここから変える: DB の作成 → ディレクトリの用意 → EvoSetup::install()
if ($dbState === 'missing') {
    if (!EvoInstallPreflight::createDatabase($dbName, $collation)) {
        cli_usage("Could not create database {$dbName}: " . db()->getLastError() . "\nNothing was changed.");
    }
    cli_out("Created database {$dbName} ({$collation})");
}
$charset = EvoSetup::charsetOf($collation);
if (!@db()->select_db($dbName)) {
    cli_usage("Could not select database {$dbName}: " . db()->getLastError());
}
db()->dbname = $dbName;
db()->table_prefix = $prefix;
db()->charset = $charset;
if (!db()->applyConnectionCharset()) {
    cli_usage("Could not set the connection charset {$charset}: " . db()->getLastError());
}

$prepared = EvoInstallPreflight::prepareDirectories();
foreach ($prepared['failed'] as $path) {
    cli_err("Could not create {$path}");
}
// 用意したあとは、作れるとみなさずに確かめ直す（Web の事前の確かめの画面と同じ順）
$after = cli_install_check_rows(EvoInstallPreflight::checks(), $backupDir, 'install_path_exists', static function (): bool {
    return false;
});
if ($prepared['failed'] || install_print_rows($after, false) > 0) {
    cli_usage('The directories are not ready. Fix the permissions and run php evo.php install again.');
}

EvoInstallLog::registerErrorHandlers();
$logPath = EvoInstallLog::path();
EvoInstallLog::write('Installation started (CLI)', [
    'log_path' => $logPath,
    'table_prefix' => $prefix,
    'sample_data' => $input['sample_data'],
]);

try {
    $setup = new EvoSetup(static function (string $message, array $context): void {
        EvoInstallLog::write($message, $context);
    });
    $result = $setup->install([
        'charset' => $charset,
        'collation' => $collation,
        'admin' => [
            'username' => $input['admin_user'],
            'email' => $input['admin_email'],
            'password_hash' => EvoPasswordPolicy::hash($input['admin_password']),
        ],
        'manager_language' => $input['language'],
        'config' => [
            'database_server' => $input['db_host'],
            'database_user' => $input['db_user'],
            'database_password' => $input['db_password'],
            'dbase' => $dbName,
            'table_prefix' => $prefix,
        ],
        'sample_data' => $input['sample_data'],
        // 同梱の要素は、Web のオプションの画面の初めの選択と同じ（selectedByDefault()）
        'elements' => null,
        // サイトの URL は --site-url を渡したときだけ書く（CLI はアクセスされたホストを知らない）
        'site_url' => $siteUrl,
        // .htaccess は --base-url を渡したときだけ置く・規則を足す（RewriteBase を誤らないため）。
        // 渡さなければ書き換えず、無い・規則が無いときに migrate --base-url の案内を出す
        'htaccess' => $input['base_url'] !== null ? ['base_url' => $input['base_url'], 'server_software' => ''] : null,
    ]);
    foreach ($result['events'] as $event) {
        cli_print_setup_event($event, true);
    }
} catch (Throwable $e) {
    // 受け手（registerErrorHandlers()）はログに書くだけで何も出さないので、ここで捕まえて出す
    EvoInstallLog::write('Uncaught exception during installation', [
        'message' => $e->getMessage(),
        'file' => $e->getFile(),
        'line' => $e->getLine(),
    ]);
    cli_err('Error: ' . $e->getMessage());
    cli_usage("Installation did not finish. See the install log: {$logPath}");
}

if (!$result['finished']) {
    EvoInstallLog::write('Installation did not finish (CLI)', ['errors' => $result['errors']]);
    cli_usage("Installation did not finish. See the install log: {$logPath}");
}
// 最後まで進んだがエラーがあった（config.inc.php を書けない・要素の失敗）。マイグレーションは記録されず、アップデート待ちのまま
if ($result['errors'] > 0) {
    EvoInstallLog::write('Installation finished with errors (CLI)', ['errors' => $result['errors']]);
    cli_usage(
        "Installation finished with errors. See the install log: {$logPath}\n"
        . 'Fix the errors above and run php evo.php migrate to finish it.'
    );
}
EvoInstallLog::write('Installation finished (CLI)');

cli_out(sprintf(
    'Installed MODX %s (database %s, table prefix %s). Log in to manager/ as %s.',
    EvoMigrator::codeVersion(),
    $dbName,
    $prefix,
    $input['admin_user']
));
// Web のインストーラーを使わないなら消してよい（インストール済みのサイトでは、管理画面のログインを求めるので入れ直しには使えない）
if (is_dir(MODX_BASE_PATH . 'install')) {
    cli_out('Note: install/ is still there. Remove it if you do not use the web installer.');
}

/**
 * 使い方の 1 行（オプションの名前は cli_install_values() から作る）
 */
function install_usage_line(): string
{
    $parts = [];
    foreach (cli_install_values() as $key => $def) {
        if ($def['option'] === null) {
            continue;
        }
        $part = $def['option'] . '=<' . str_replace('_', '-', $key) . '>';
        $parts[] = $def['required'] && $def['env'] === null ? $part : "[{$part}]";
    }
    foreach (array_keys(cli_install_flags()) as $flag) {
        $parts[] = "[{$flag}]";
    }
    return 'Usage: php evo.php install ' . implode(' ', $parts) . ' [--help]';
}

function install_usage(): string
{
    $lines = [install_usage_line(), '', 'Values (option > environment variable > default):'];
    foreach (cli_install_values() as $def) {
        $lines[] = rtrim(sprintf(
            '  %-16s %-20s %s',
            $def['option'] ?? '(no option)',
            $def['env'] ?? '',
            $def['required'] ? 'required' : ($def['default'] !== null ? "default: {$def['default']}" : '')
        ));
    }
    return implode("\n", array_merge($lines, [
        '',
        'Passwords are read only from environment variables (DB_PASSWORD, EVO_ADMIN_PASSWORD), not from options.',
        'Set an empty DB_PASSWORD for a database user without a password. Do not write EVO_ADMIN_PASSWORD in .env.',
        '  --sample-data  install the sample site',
        '  --check        only check the values and the site; change nothing',
        '  --site-url     saved as the site URL (fixed_site_url). Without it, the URL follows each request',
        '  --base-url     place .htaccess (from sample.htaccess) with this RewriteBase. Without it, .htaccess is not changed',
        '',
        'Run it as the user of the web server (the owner of manager/).',
        'Exit code: 0 (installed, already installed, or --check passed), 1 (anything else).',
        'An installed site is not changed. A site with manager/includes/config.inc.php but without its database,',
        'or with an unfinished update, stops with exit code 1. Table prefixes already used in the database are not overwritten.',
    ]));
}

/**
 * config.inc.php に $lastInstallTime があるサイトの状態を出して終える（何も変えない）。入っていれば 0、そうでなければ 1
 */
function install_report_installed(array $config): void
{
    $dbName = trim((string) $config['dbase'], '`');
    $prefix = (string) $config['table_prefix'];
    $host = (string) $config['database_server'];
    $facts = ['connected' => false, 'required_tables' => false, 'update_pending' => false];
    if (EvoInstallPreflight::connect($host, (string) $config['database_user'], (string) $config['database_password'])
        && $dbName !== '' && @db()->select_db($dbName)) {
        $facts['connected'] = true;
        db()->dbname = $dbName;
        db()->table_prefix = $prefix;
        db()->charset = (string) $config['database_connection_charset'];
        db()->applyConnectionCharset();
        $facts['required_tables'] = EvoInstallPreflight::requiredTablesExist();
        $facts['update_pending'] = $facts['required_tables'] && (new EvoMigrator())->updatePending();
    }

    $where = "database {$dbName}, table prefix {$prefix}";
    switch (cli_install_state($facts)) {
        case 'installed':
            cli_out("Already installed ({$where}). Nothing was changed.");
            return;
        case 'update_pending':
            cli_usage("Already installed ({$where}), but the update has not been completed. Run php evo.php migrate. Nothing was changed.");
    }
    $reason = $facts['connected']
        ? "the required tables are missing ({$where})"
        : "could not connect to the database ({$where}, host {$host})";
    cli_usage(
        "manager/includes/config.inc.php exists, but {$reason}. "
        . 'Remove it to install again, or restore the database. Nothing was changed.'
    );
}

/**
 * 入力の DB の状態の行（EvoInstallPreflight::databaseState()）
 */
function install_database_row(string $dbState, string $dbName, string $prefix, string $collation): array
{
    if ($dbState === 'in_use') {
        return ['ok' => false, 'text' => "Table prefix {$prefix} is already used in database {$dbName}. "
            . 'Use another --table-prefix or another database.'];
    }
    switch ($dbState) {
        case 'missing':
            return ['ok' => true, 'text' => "Database {$dbName} does not exist and will be created ({$collation})"];
        case 'leftover':
            return ['ok' => true, 'text' => "Database {$dbName} has only empty tables with prefix {$prefix} "
                . '(left by an unfinished installation). They are used as they are'];
    }
    return ['ok' => true, 'text' => "Database {$dbName} exists (table prefix {$prefix} is free)"];
}

/**
 * EvoInstallPreflight::inputProblem() の結果（と空の接頭辞）の文
 */
function install_input_message(string $problem, string $dbName, string $collation, string $prefix): string
{
    switch ($problem) {
        case 'db_name':
            return "Invalid database name: {$dbName} (letters, digits, _, \$ and -, up to 64 characters)";
        case 'collation':
            return "Invalid collation: {$collation}";
        case 'prefix_empty':
            return 'The table prefix is empty. Set --table-prefix (letters, digits and _, e.g. modx_)';
    }
    return "Invalid table prefix: {$prefix} (letters, digits and _)";
}

/**
 * 管理画面の言語ファイル（manager/includes/lang/<code>.php）がある言語か
 */
function install_language_available(string $language): bool
{
    return (bool) preg_match('/\A[a-z][a-z0-9_-]*\z/', $language) && is_file(MODX_CORE_PATH . "lang/{$language}.php");
}

/**
 * 確かめの行を出し、通らなかった行の数を返す。$all なら通った行も出す（--check）。通らなかった行は標準エラーへ
 */
function install_print_rows(array $rows, bool $all): int
{
    $failures = 0;
    foreach ($rows as $row) {
        if ($row['ok']) {
            if ($all) {
                cli_out("[OK] {$row['text']}");
            }
            continue;
        }
        $failures += 1;
        cli_err("[FAIL] {$row['text']}");
    }
    return $failures;
}

function install_path_exists(string $path): bool
{
    return file_exists(MODX_BASE_PATH . $path);
}

/**
 * いちばん近いある親のディレクトリに書き込めるか（作れるか）
 */
function install_path_creatable(string $path): bool
{
    $dir = dirname(MODX_BASE_PATH . $path);
    while (!is_dir($dir) && dirname($dir) !== $dir) {
        $dir = dirname($dir);
    }
    return is_writable($dir);
}
