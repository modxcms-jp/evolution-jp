<?php

function cli_out($message)
{
    echo $message . "\n";
}

function cli_err($message)
{
    fwrite(STDERR, $message . "\n");
}

function cli_kv($key, $value)
{
    echo $key . '=' . json_encode($value, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES) . "\n";
}

// コマンドの中で止める。起動や共通の処理から止めるときは exit_with_error()（assets/docs/method-index.md の「エラーで止める」）
function cli_usage($message, $code = 1)
{
    cli_err($message);
    exit($code);
}

/**
 * 標準入力が端末（対話）か。判定できない環境では対話でないとみなす（確認なしに進めないため）
 */
function cli_stdin_is_interactive(): bool
{
    if (!defined('STDIN') || !is_resource(STDIN)) {
        return false;
    }
    return stream_isatty(STDIN);
}

/**
 * 端末で 1 行を聞く。問いは標準エラーへ出す（標準出力の結果に混ぜない）。読めなければ null
 */
function cli_prompt(string $prompt): ?string
{
    fwrite(STDERR, $prompt);
    $line = fgets(STDIN);
    return $line === false ? null : rtrim($line, "\r\n");
}

/**
 * 端末で、入力の表示を止められるか（stty が端末を扱えるか）。止められなければ、表示されたまま聞くことになるので聞かない
 */
function cli_can_hide_input(): bool
{
    if (!cli_stdin_is_interactive() || DIRECTORY_SEPARATOR !== '/' || !function_exists('shell_exec')) {
        return false;
    }
    return trim((string)@shell_exec('stty -g 2>/dev/null')) !== '';
}

/**
 * 端末で、入力を表示せずに 1 行を聞く（パスワードなど）。表示を止められない環境（stty が無い・使えない）では聞かずに null
 */
function cli_prompt_secret(string $prompt): ?string
{
    if (!cli_can_hide_input()) {
        return null;
    }
    @shell_exec('stty -echo 2>/dev/null');
    try {
        $line = cli_prompt($prompt);
    } finally {
        @shell_exec('stty echo 2>/dev/null');
        fwrite(STDERR, "\n");
    }
    return $line;
}

function cli_system_log_format_entry(array $entry): string
{
    $level = strtoupper((string)array_get($entry, 'level', ''));
    $time = (string)array_get($entry, 'timestamp_label', array_get($entry, 'timestamp', ''));
    $source = (string)array_get($entry, 'source', '');
    $caller = array_get($entry, 'caller', []);
    $location = '';
    if (is_array($caller) && (string)array_get($caller, 'file', '') !== '') {
        $location = sprintf('%s:%s', array_get($caller, 'file', ''), array_get($caller, 'line', ''));
    }

    $head = trim(sprintf('[%s] %s %s %s', $level, $time, $source, $location));
    $message = trim((string)array_get($entry, 'message', ''));
    if ($message === '') {
        return $head;
    }

    return $head . "\n" . preg_replace('/^/m', '  ', $message);
}

/**
 * Create a temporary MySQL option file for secure credential passing.
 * Pass it with --defaults-file (as the first option) so that the client reads
 * only this file and ~/.my.cnf etc. cannot override the connection settings.
 * MySQL clients still read ~/.mylogin.cnf even with --defaults-file, so this
 * also points MYSQL_TEST_LOGIN_FILE at a path that does not exist (MariaDB
 * clients have no login path file and ignore it).
 * Returns the temp file path. The file is auto-deleted on shutdown.
 */
function cli_mysql_defaults_file()
{
    if (db()->config['host'] === '' || db()->config['user'] === '') {
        cli_usage('Database configuration is missing.');
    }

    $tmpFile = tempnam(sys_get_temp_dir(), 'evo_mysql_');
    if ($tmpFile === false) {
        cli_usage('Failed to create temp file.');
    }
    chmod($tmpFile, 0600);

    register_shutdown_function(function () use ($tmpFile) {
        if (is_file($tmpFile)) {
            unlink($tmpFile);
        }
    });

    // Detect MariaDB vs MySQL client for SSL option compatibility
    $isMariaDB = false;
    $verOutput = shell_exec('mysql --version 2>/dev/null') ?? '';
    if (stripos($verOutput, 'mariadb') !== false) {
        $isMariaDB = true;
    }
    $sslLine = $isMariaDB ? "ssl=0" : "ssl-mode=DISABLED";

    $content = sprintf(
        "[client]\nhost=%s\nuser=%s\npassword=%s\n%s\n",
        db()->config['host'],
        db()->config['user'],
        db()->config['pass'],
        $sslLine
    );
    // /etc/my.cnf is no longer read, so pass the charset the site connects with
    $charset = db()->config['charset'] ?? '';
    if ($charset !== '') {
        $content .= "default-character-set={$charset}\n";
    }
    file_put_contents($tmpFile, $content);
    // Under a regular file, so nobody can create it
    putenv('MYSQL_TEST_LOGIN_FILE=' . $tmpFile . '/nologin');

    return $tmpFile;
}

/**
 * @param array $options ['routines' => false] で --routines --triggers の代わりに --skip-triggers を付ける
 *                       （管理画面の復元で戻せる形。db:export の既定は routines を含める）。
 *                       ['noData' => true] で --no-data --skip-add-drop-table を付ける（構造だけ、DROP なし）
 */
function cli_export_database($driver = 'mysqldump', $outputPath = '', $fullTables = [], $quiet = false, $options = [])
{
    if ($driver !== 'mysqldump' && $driver !== 'php') {
        cli_usage('Usage: php evo.php db:export [--tables=table1,table2] [--output=path] [--driver=mysqldump|php]');
    }

    if ($driver === 'php') {
        require_once MODX_CORE_PATH . 'sql_dump.class.inc.php';
        $tables = $fullTables ?: EvoDbTables::names();
        if ($outputPath !== '') {
            // 書き終えたダンプを --output の先へ写す。先のファイルは mysqldump の --result-file と同じく
            // その場で書き換える（権限・所有者・リンクの先を変えない）。ダンプを書けなかったときは先に何も書かない
            $tmp = tempnam(MODX_CACHE_PATH, 'bktemp');
            if ($tmp === false) {
                cli_usage('Error: export failed.');
            }
            register_shutdown_function(function () use ($tmp) {
                if (is_file($tmp)) {
                    @unlink($tmp);
                }
            });
            if (!EvoSqlDump::writeFile($tmp, $tables, ['drop' => true])) {
                cli_usage('Error: export failed.');
            }
            $copied = copy($tmp, $outputPath);
            unlink($tmp);
            if (!$copied) {
                cli_usage('Error: failed to write output.');
            }
            if (!$quiet) {
                cli_out("Written: {$outputPath} (driver=php)");
            }
            return;
        }
        $stdout = fopen('php://output', 'wb');
        $ok = EvoSqlDump::write($stdout, $tables, ['drop' => true]);
        fclose($stdout);
        if (!$ok) {
            cli_usage('Error: export failed.');
        }
        return;
    }

    $mysqldump = trim(shell_exec('which mysqldump 2>/dev/null') ?? '');
    if ($mysqldump === '') {
        cli_err('Error: mysqldump command not found.');
        cli_usage('Hint: use --driver=php to export with the built-in PHP dumper.');
    }

    $defaultsFile = cli_mysql_defaults_file();
    $dbname = trim(db()->config['dbase'] ?? '', '`');

    $routines = !array_key_exists('routines', $options) || $options['routines'];
    $cmd = sprintf(
        'mysqldump --defaults-file=%s --single-transaction %s --no-tablespaces%s %s',
        escapeshellarg($defaultsFile),
        $routines ? '--routines --triggers' : '--skip-triggers',
        empty($options['noData']) ? '' : ' --no-data --skip-add-drop-table',
        escapeshellarg($dbname)
    );

    if ($fullTables) {
        foreach ($fullTables as $table) {
            $cmd .= ' ' . escapeshellarg($table);
        }
    }

    if ($outputPath !== '') {
        $cmd .= ' --result-file=' . escapeshellarg($outputPath);
    }

    passthru($cmd, $exitCode);
    if ($exitCode !== 0) {
        cli_usage("Error: mysqldump exited with code {$exitCode}.", $exitCode);
    }

    if ($outputPath !== '' && !$quiet) {
        cli_out("Written: {$outputPath}");
    }
}

/**
 * DB を一時ファイルへ書き出し、書き終えてから $path へ移す（途中で止まっても中途半端な .sql を残さない）。
 * 書き出しの失敗は cli_export_database() が終了コード付きで止める。移せなければ false。
 */
function cli_export_database_file($driver, $path, $fullTables = [], $options = [])
{
    $tmp = $path . '.' . uniqid('part', true) . '.tmp';
    register_shutdown_function(function () use ($tmp) {
        if (is_file($tmp)) {
            @unlink($tmp);
        }
    });
    cli_export_database($driver, $tmp, $fullTables, true, $options);
    if (!is_file($tmp) || !rename($tmp, $path)) {
        return false;
    }
    return true;
}

/**
 * スナップショットを mysqldump で書く（管理画面のスナップショットと同じ中身）。
 * $structureOnly の表（ログの表）は 2 回目に --no-data --skip-add-drop-table で構造だけを書き、
 * CREATE TABLE を CREATE TABLE IF NOT EXISTS にして続ける（戻した先の履歴を消さない）。
 * --ignore-table-data は MariaDB と新しい MySQL にしか無いので使わない
 */
function cli_export_snapshot_mysqldump($path, array $tables, array $structureOnly)
{
    $dataTables = array_values(array_diff($tables, $structureOnly));
    $structureTables = array_values(array_intersect($tables, $structureOnly));
    $tmp = $path . '.' . uniqid('part', true) . '.tmp';
    $structureTmp = $path . '.' . uniqid('part', true) . '.structure.tmp';
    register_shutdown_function(function () use ($tmp, $structureTmp) {
        foreach ([$tmp, $structureTmp] as $file) {
            if (is_file($file)) {
                @unlink($file);
            }
        }
    });
    // 表を渡さない mysqldump は DB の全部の表を書くので、空のときは呼ばない
    if ($dataTables) {
        cli_export_database('mysqldump', $tmp, $dataTables, true, ['routines' => false]);
    } elseif (file_put_contents($tmp, '') === false) {
        return false;
    }
    if ($structureTables) {
        cli_export_database('mysqldump', $structureTmp, $structureTables, true, ['routines' => false, 'noData' => true]);
        $in = fopen($structureTmp, 'rb');
        $out = $in === false ? false : fopen($tmp, 'ab');
        if ($out === false) {
            if ($in !== false) {
                fclose($in);
            }
            return false;
        }
        $ok = true;
        while ($ok && ($line = fgets($in)) !== false) {
            if (strpos($line, 'CREATE TABLE `') === 0) {
                $line = 'CREATE TABLE IF NOT EXISTS `' . substr($line, strlen('CREATE TABLE `'));
            }
            $ok = fwrite($out, $line) === strlen($line);
        }
        fclose($in);
        if (!fclose($out) || !$ok) {
            return false;
        }
        unlink($structureTmp);
    }
    if (!is_file($tmp) || filesize($tmp) === 0 || !rename($tmp, $path)) {
        return false;
    }
    return true;
}

/**
 * InnoDB でない本体の表があるときの文（cli_upgrade_preflight() と、migrate の出来事の表示が使う）。
 * $tables は EvoMigrator::nonInnodbCoreTables() の ['name', 'bytes'] の並びか、表名の並び。表名だけのときは大きさと注意を出さない
 */
function cli_innodb_message(array $tables, $command = 'migrate'): string
{
    $names = [];
    $total = 0;
    $withSize = true;
    foreach ($tables as $table) {
        if (!is_array($table)) {
            $names[] = $table;
            $withSize = false;
            continue;
        }
        $names[] = $table['name'] . ' (' . evo()->nicesize($table['bytes']) . ')';
        $total += $table['bytes'];
    }
    $message = 'These core tables are not InnoDB: ' . implode(', ', $names) . '.'
        . ($withSize ? ' Total: ' . evo()->nicesize($total) . '.' : '') . "\n"
        . "Run php evo.php {$command} again with --convert-innodb to convert them to InnoDB (ALTER TABLE ... ENGINE=InnoDB ROW_FORMAT=DYNAMIC).";
    if ($withSize) {
        $message .= "\nIt takes time on large tables, and converting a table needs free disk space for a full copy of it.";
        // system:upgrade は差し替えの前にスナップショットを取る
        if ($command === 'migrate') {
            $message .= ' Take a backup first (php evo.php db:snapshot).';
        }
    }
    return $message;
}

/**
 * InnoDB への変換に失敗したときの直し方（EvoInnodbConverter::classifyError() の原因ごと）。Web の innodb_cause_* と同じ趣旨。
 * $rerun はやり直すコマンド（cli_migrate_rerun()）
 */
function cli_innodb_failure_hint(string $cause, string $rerun): string
{
    $again = "then run {$rerun} again.";
    switch ($cause) {
        case EvoInnodbConverter::CAUSE_DISK:
            return 'The database server may be out of disk space. Free up space on the disk that holds the database '
                . "(converting a table needs room for a full copy of it), {$again}";
        case EvoInnodbConverter::CAUSE_PRIVILEGE:
            return 'The database user may lack the privilege to alter tables. '
                . "Grant ALTER (and CREATE, INSERT, DROP) on this database to the user, {$again}";
        case EvoInnodbConverter::CAUSE_ROW_SIZE:
            return 'The table may have a row or an index that is too large for InnoDB. '
                . "Check the error message for the column or index concerned, shorten it, {$again} "
                . 'If the message is about a key or index length (error 1071, 1709 or 1478), the server setting '
                . '(such as innodb_large_prefix or innodb_default_row_format) may also be the cause.';
        case EvoInnodbConverter::CAUSE_CRASHED:
            return "The table may be marked as crashed (it cannot be opened). Run REPAIR TABLE on it, {$again}";
    }
    return 'Check the error message and the system log (php evo.php log:search "InnoDB" --level=error), '
        . "fix the cause, {$again} Tables that are already converted are skipped.";
}

/**
 * migrate が upgrade() の前に行う、サイトの今の状態で決まる確かめ（何も変えない）。migrate と system:upgrade が呼ぶ。
 * InnoDB → $afterInnodb（あれば） → utf8mb4 の選択 → config.inc.php の書き込み、の順に見て、最初に当たった問題の文を返す。
 * 問題が無ければ null。
 * $convertUtf8mb4 は --convert-utf8mb4（true）・--skip-utf8mb4（false）の選択。選ばなかったときは null。
 * $convertInnodb は --convert-innodb。真なら InnoDB でない表では止めず、InnoDB が使えるかだけを見る（変換は migrate が、確かめのあとで行う）。
 * $command は、案内に出す、今動かしているコマンドの名前。$afterInnodb は、問題の文か null を返す関数（migrate の時差の確かめ。cli_offset_timezone_problem()）
 */
function cli_upgrade_preflight(?bool $convertUtf8mb4, bool $convertInnodb, $command = 'migrate', ?callable $afterInnodb = null): ?string
{
    // InnoDB でない本体の表が残っていれば、upgrade() も同じ確かめで中断する。一覧を読めないときは止めない（upgrade() も同じ）
    $prefix = (string) db()->table_prefix;
    $nonInnodbTables = EvoMigrator::nonInnodbCoreTables($prefix);
    if ($nonInnodbTables) {
        if (!$convertInnodb) {
            return cli_innodb_message($nonInnodbTables, $command);
        }
        if (!(new EvoInnodbConverter())->isAvailable()) {
            return 'InnoDB is not available on this database server. '
                . 'Enable the InnoDB storage engine on the server, then run php evo.php ' . $command . ' --convert-innodb again.';
        }
    }

    if ($afterInnodb !== null) {
        $problem = $afterInnodb();
        if ($problem !== null) {
            return $problem;
        }
    }

    // utf8mb4 への変換は時間がかかり、text 系の列の型が広がって戻せないので、文字セットが utf8mb4 でない表があるときは選ばせる。
    // 照合順序だけが違う表しか無ければ選ばせない（変換しても何も変えない）。選び方は EvoMigrator::utf8mb4Plan()
    $utf8mb4Plan = EvoSetup::utf8mb4Plan($prefix);
    if ($utf8mb4Plan === null) {
        return 'Error: could not list the tables to convert to utf8mb4: ' . db()->getLastError();
    }
    if ($utf8mb4Plan['convert'] && $convertUtf8mb4 === null) {
        $align = $utf8mb4Plan['align']
            ? 'Converting also changes the collation of these utf8mb4 core tables to utf8mb4_general_ci: '
                . implode(', ', $utf8mb4Plan['align']) . ".\n"
            : '';
        return 'These core tables are not utf8mb4: ' . implode(', ', $utf8mb4Plan['convert']) . ".\n"
            . $align
            . "Run php evo.php {$command} again with one of these options:\n"
            . "  --convert-utf8mb4  convert them to utf8mb4_general_ci (takes time on a large site; text columns get wider and it cannot be undone)\n"
            . '  --skip-utf8mb4     leave them as they are';
    }

    if (!EvoSetup::configWritable()) {
        return 'manager/includes/config.inc.php is not writable by this user. '
            . "Run php evo.php {$command} as the user of the web server, or fix the owner of the file.";
    }

    return null;
}

/**
 * php evo.php migrate の引数を読む。
 * convert_utf8mb4 は --convert-utf8mb4（true）・--skip-utf8mb4（false）・選ばない（null）、convert_innodb は --convert-innodb、
 * offset_timezone は --offset-timezone=<値>（EvoOffsetTimezone::ALL_CHOICES のどれか。選ばないなら null）、
 * base_url は --base-url=<設置場所>（cli_base_url_value() でそろえた値。選ばないなら null）。
 * 知らない引数、同じ指定を重ねたとき、utf8mb4 の 2 つの選択を同時に付けたとき、--offset-timezone の値が無い・知らない値のとき、
 * --base-url の値が使えないときは InvalidArgumentException
 * （そのサイトで選べる時差の直し方かは、DB を見る cli_offset_timezone_problem() が確かめる）
 *
 * @return array{convert_utf8mb4: ?bool, convert_innodb: bool, offset_timezone: ?string, base_url: ?string}
 */
function cli_migrate_args(array $args): array
{
    $parsed = ['convert_utf8mb4' => null, 'convert_innodb' => false, 'offset_timezone' => null, 'base_url' => null];
    $prefix = '--offset-timezone=';
    $baseUrlPrefix = '--base-url=';
    foreach ($args as $arg) {
        $arg = (string) $arg;
        if ($arg === '--convert-innodb' && !$parsed['convert_innodb']) {
            $parsed['convert_innodb'] = true;
            continue;
        }
        if ($arg === '--convert-utf8mb4' && $parsed['convert_utf8mb4'] === null) {
            $parsed['convert_utf8mb4'] = true;
            continue;
        }
        if ($arg === '--skip-utf8mb4' && $parsed['convert_utf8mb4'] === null) {
            $parsed['convert_utf8mb4'] = false;
            continue;
        }
        if (strpos($arg, $prefix) === 0 && $parsed['offset_timezone'] === null) {
            $value = substr($arg, strlen($prefix));
            if (in_array($value, EvoOffsetTimezone::ALL_CHOICES, true)) {
                $parsed['offset_timezone'] = $value;
                continue;
            }
        }
        if (strpos($arg, $baseUrlPrefix) === 0 && $parsed['base_url'] === null) {
            $value = cli_base_url_value(substr($arg, strlen($baseUrlPrefix)));
            if ($value !== null) {
                $parsed['base_url'] = $value;
                continue;
            }
        }
        throw new InvalidArgumentException("Invalid argument: {$arg}");
    }
    return $parsed;
}

/**
 * --base-url（サイトの設置場所。MODX_BASE_URL と同じ形）の値をそろえる。前後の / を補い、/ か /<区切り>/.../ にして返す
 * （sub・/sub は /sub/）。使えない値は null。
 * 区切りに使えるのは A-Z a-z 0-9 . _ ~ - だけで、. と .. の区切り、空の区切り（//）、スキームやホスト、空の値は使えない。
 * 値は .htaccess の RewriteBase の行に書き、system:upgrade はシェルのコマンドの文字列で migrate に渡すので、
 * 改行や、sh と Windows の cmd で特別な意味を持つ文字を入れさせない（Windows の escapeshellarg() は % と ! を空白に替える）
 */
function cli_base_url_value(string $value): ?string
{
    if ($value === '/') {
        return '/';
    }
    if ($value === '') {
        return null;
    }
    $path = $value;
    if ($path[0] === '/') {
        $path = substr($path, 1);
    }
    if ($path !== '' && substr($path, -1) === '/') {
        $path = substr($path, 0, -1);
    }
    if ($path === '') {
        return null;
    }
    foreach (explode('/', $path) as $segment) {
        if ($segment === '.' || $segment === '..' || !preg_match('/^[A-Za-z0-9._~-]+$/D', $segment)) {
            return null;
        }
    }
    return '/' . $path . '/';
}

/**
 * EvoSetup の出来事を 1 行ずつ出す（migrate と install が使う）。失敗と警告は標準エラーへ出す。出すものが無い出来事は何も出さない。
 * $fresh は新規インストール（install）の文にするか
 */
function cli_print_setup_event(array $event, bool $fresh = false): void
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
                cli_out(($fresh ? 'Created tables' : 'Created missing tables') . " ({$data['file']})");
            }
            return;

        // 失敗は database の出来事がまとめて出す
        case 'default_settings':
            if ($status === 'ok') {
                cli_out('Installed default settings');
            }
            return;

        case 'site_url':
            if ($status === 'ok') {
                cli_out("Set fixed_site_url to {$data['url']}");
            }
            return;

        case 'sample_data':
            if ($status === 'failed') {
                cli_print_sql_errors($data['errors']);
                return;
            }
            cli_out('Installed the sample site');
            return;

        // SQL の失敗のあと、この実行で作った表を消した結果
        case 'cleanup_tables':
            if ($data['skipped']) {
                cli_err('Warning: could not list the tables, so the tables created by this run were not removed.');
            } elseif ($data['left']) {
                cli_err('Warning: could not remove these tables created by this run: ' . implode(', ', $data['left']));
            } else {
                cli_out('Removed the tables created by this run');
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
                cli_print_setup_event($data['database_default'], $fresh);
            }
            foreach ($data['tables'] as $table) {
                cli_out("Converted {$table} to utf8mb4_general_ci");
            }
            return;

        case 'database':
            if ($status === 'failed') {
                cli_print_sql_errors($data['errors']);
            }
            return;

        case 'write_config':
            // 書けなかったときの中身（DB のパスワードを含む）は出さない
            if ($status === 'failed') {
                cli_err('Failed to write manager/includes/config.inc.php');
                return;
            }
            cli_out(($fresh ? 'Wrote' : 'Rewrote') . ' manager/includes/config.inc.php');
            return;

        case 'elements':
            foreach ($data['types'] as $type => $entries) {
                foreach ($entries['skipped'] as $skipped) {
                    $reasons = $skipped['reasons'] ? ' (' . implode(' / ', $skipped['reasons']) . ')' : '';
                    cli_err("Warning: element {$type} {$skipped['path']} was left out: {$skipped['message']}{$reasons}");
                }
                foreach ($entries['items'] as $item) {
                    $label = "Element {$type} {$item['name']}";
                    if ($item['restored']) {
                        cli_out("{$label}: restored from the trash");
                    }
                    foreach ($item['notes'] as $note) {
                        cli_err("Warning: {$label}: {$note}");
                    }
                    if ($item['status'] === 'not_restored') {
                        cli_err("Warning: {$label}: not installed: could not restore it from the trash: {$item['message']}");
                    } elseif ($item['status'] === 'failed') {
                        cli_err("{$label}: failed: {$item['message']}");
                    } elseif ($item['status'] === 'body_missing') {
                        cli_err("Warning: {$label}: skipped: {$item['message']}");
                    } else {
                        cli_out("{$label}: {$item['status']}" . ($item['version'] !== '' ? " ({$item['version']})" : ''));
                    }
                }
            }
            foreach ($data['trashed'] as $trashed) {
                cli_out("Element {$trashed['type']} {$trashed['name']}: not installed: it is in the trash");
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
            } elseif ($status === 'ok' && $fresh) {
                // 新規インストールは、本体のマイグレーションをすべて適用済みとして記録する（流さない）
                cli_out('Recorded all migrations as applied');
            } elseif ($status === 'ok' && $data['migrations']) {
                $count = count($data['migrations']);
                cli_out(sprintf('Recorded %d migration%s', $count, $count === 1 ? '' : 's'));
            }
            return;

        case 'htaccess':
            if (isset($data['base_url'])) {
                cli_print_htaccess($data['result'], $data['base_url']);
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
 * SQL の失敗（EvoSqlParser の mysqlErrors の、error と sql の組）を標準エラーへ出す
 */
function cli_print_sql_errors(array $errors): void
{
    foreach ($errors as $error) {
        cli_err('SQL failed: ' . $error['error'] . (isset($error['sql']) ? ' -- ' . $error['sql'] : ''));
    }
}

/**
 * --base-url を渡したときの .htaccess の結果（EvoSetup::ensureHtaccess() の result）を出す。置けない・足せないときは標準エラーへ。
 * RewriteBase は EvoHtaccess::ensure() が書くのと同じ形（/sub/ なら /sub）で出す
 */
function cli_print_htaccess(string $result, string $baseUrl): void
{
    $rewriteBase = '/' . trim($baseUrl, '/');
    switch ($result) {
        case EvoHtaccess::PLACED:
            cli_out("Placed .htaccess from sample.htaccess (RewriteBase {$rewriteBase})");
            return;
        case EvoHtaccess::ADDED:
            cli_out("Added the rewrite rules to .htaccess (RewriteBase {$rewriteBase})");
            return;
        case EvoHtaccess::UPDATED:
            cli_out('Updated the lines from # BEGIN MODX to # END MODX in .htaccess');
            return;
        case EvoHtaccess::OUTDATED:
            cli_out(
                'The rewrite rules in .htaccess are from an older version (not changed). '
                . 'To use the API (/api/v1/...), replace them with the lines from # BEGIN MODX to # END MODX of sample.htaccess.'
            );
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

// ---- php evo.php install の値と判定（DB とファイルに触れない関数は、tests/Unit/InstallArgsTest.php で確かめる） ----

/**
 * php evo.php install が受ける値。オプションの名前・環境変数の名前・既定値・必須かは、ここだけに書く
 * （cli_install_args()・cli_install_missing()・cli_install_env_warnings()・使い方の文が読む）。
 * - option が null の値はオプションで受けない（パスワード。シェルの履歴とプロセスの一覧に残るため）
 * - env はオプションが無いときに読む環境変数（.env を含む）。DB の値は config.inc.php が実行のたびに読む名前と同じ
 * - default が null の値は既定値が無い
 *
 * @return array<string, array{option: ?string, env: ?string, default: ?string, required: bool}>
 */
function cli_install_values(): array
{
    return [
        'db_host' => ['option' => '--db-host', 'env' => 'DB_HOST', 'default' => 'localhost', 'required' => false],
        'db_name' => ['option' => '--db-name', 'env' => 'DB_DATABASE', 'default' => null, 'required' => true],
        'db_user' => ['option' => '--db-user', 'env' => 'DB_USERNAME', 'default' => null, 'required' => true],
        'db_password' => ['option' => null, 'env' => 'DB_PASSWORD', 'default' => null, 'required' => true],
        'table_prefix' => ['option' => '--table-prefix', 'env' => 'TABLE_PREFIX', 'default' => 'modx_', 'required' => false],
        'collation' => ['option' => '--collation', 'env' => null, 'default' => 'utf8mb4_general_ci', 'required' => false],
        'language' => ['option' => '--language', 'env' => null, 'default' => 'ja', 'required' => false],
        'admin_user' => ['option' => '--admin-user', 'env' => null, 'default' => null, 'required' => true],
        'admin_email' => ['option' => '--admin-email', 'env' => null, 'default' => null, 'required' => true],
        'admin_password' => ['option' => null, 'env' => 'EVO_ADMIN_PASSWORD', 'default' => null, 'required' => true],
        'site_url' => ['option' => '--site-url', 'env' => null, 'default' => null, 'required' => false],
        'base_url' => ['option' => '--base-url', 'env' => null, 'default' => null, 'required' => false],
    ];
}

/**
 * php evo.php install の値のないオプション（付ければ真）
 *
 * @return array<string, string> オプション => 戻り値のキー
 */
function cli_install_flags(): array
{
    return ['--sample-data' => 'sample_data', '--check' => 'check'];
}

/**
 * php evo.php install の引数と環境変数を読む。順は「オプション > 環境変数 > 既定値」。
 * $env は環境変数の名前 => 値（設定されているものだけ。空の値も値として使う）。
 * 戻り値は cli_install_values() のキーの値（無ければ null）と、sample_data・check（bool）。
 * base_url は cli_base_url_value() でそろえた値、site_url は init::normalize_site_url() でそろえた値（パスは base_url、無ければ /）。
 * 知らない引数・同じ指定の重ね・値の無いオプション・パスワードのオプション・使えない --base-url と --site-url は InvalidArgumentException
 */
function cli_install_args(array $args, array $env): array
{
    $spec = cli_install_values();
    $flags = cli_install_flags();
    $options = [];
    foreach ($spec as $key => $def) {
        if ($def['option'] !== null) {
            $options[$def['option']] = $key;
        }
    }

    $given = [];
    $parsed = array_fill_keys(array_values($flags), false);
    foreach ($args as $arg) {
        $arg = (string) $arg;
        $name = strpos($arg, '=') !== false ? substr($arg, 0, strpos($arg, '=')) : $arg;
        if (stripos($name, 'password') !== false) {
            throw new InvalidArgumentException(
                "Do not pass passwords as options ({$name}). Pass passwords in environment variables: DB_PASSWORD, EVO_ADMIN_PASSWORD."
            );
        }
        if (isset($flags[$arg]) && !$parsed[$flags[$arg]]) {
            $parsed[$flags[$arg]] = true;
            continue;
        }
        // 値は出さない（パスワードを打ち間違えた引数などを、端末やログに残さない）
        if (!isset($options[$name])) {
            throw new InvalidArgumentException("Invalid argument: {$name}");
        }
        $key = $options[$name];
        if (array_key_exists($key, $given)) {
            throw new InvalidArgumentException("{$name} is given more than once");
        }
        $value = substr($arg, strlen($name) + 1);
        if ($name === $arg || $value === '') {
            throw new InvalidArgumentException("{$name} needs a value ({$name}=<value>)");
        }
        $given[$key] = $value;
    }

    foreach ($spec as $key => $def) {
        if (array_key_exists($key, $given)) {
            $parsed[$key] = $given[$key];
        } elseif ($def['env'] !== null && isset($env[$def['env']])) {
            $parsed[$key] = (string) $env[$def['env']];
        } else {
            $parsed[$key] = $def['default'];
        }
    }

    if ($parsed['base_url'] !== null) {
        $baseUrl = cli_base_url_value($parsed['base_url']);
        if ($baseUrl === null) {
            throw new InvalidArgumentException("Invalid --base-url: {$parsed['base_url']} (use the URL path of the site, e.g. / or /sub/)");
        }
        $parsed['base_url'] = $baseUrl;
    }
    if ($parsed['site_url'] !== null) {
        $siteUrl = init::normalize_site_url($parsed['site_url'], $parsed['base_url'] ?? '/');
        if ($siteUrl === '') {
            throw new InvalidArgumentException("Invalid --site-url: {$parsed['site_url']} (e.g. https://example.com/)");
        }
        $parsed['site_url'] = $siteUrl;
    }
    return $parsed;
}

/**
 * 必須の値のうち無いものの名前（オプションか環境変数。両方で受ける値は「--db-name (or DB_DATABASE)」の形）
 *
 * @param array $values cli_install_args() の戻り値
 * @return string[]
 */
function cli_install_missing(array $values): array
{
    $missing = [];
    foreach (cli_install_values() as $key => $def) {
        if (!$def['required'] || ($values[$key] ?? null) !== null) {
            continue;
        }
        if ($def['option'] === null) {
            $missing[] = $def['env'];
        } elseif ($def['env'] === null) {
            $missing[] = $def['option'];
        } else {
            $missing[] = "{$def['option']} (or {$def['env']})";
        }
    }
    return $missing;
}

/**
 * インストールに使う値が、同じ値の環境変数と違うときの警告。config.inc.php は実行のたびに環境変数を優先するので、
 * インストールだけが別の DB・接頭辞に向く。パスワードは比べない（文に値を出さないため）
 *
 * @param array $values インストールに使う値（接頭辞はそろえたあとの値）
 * @param array $env 環境変数の名前 => 値
 * @return string[]
 */
function cli_install_env_warnings(array $values, array $env): array
{
    $warnings = [];
    foreach (cli_install_values() as $key => $def) {
        if ($def['option'] === null || $def['env'] === null || !isset($env[$def['env']])) {
            continue;
        }
        $value = (string) ($values[$key] ?? '');
        $envValue = (string) $env[$def['env']];
        if ($value === $envValue) {
            continue;
        }
        $warnings[] = "Warning: {$def['env']} is set to '{$envValue}' in the environment. "
            . "The site will use it instead of {$def['option']}={$value} when it runs.";
    }
    return $warnings;
}

/**
 * config.inc.php に $lastInstallTime があるサイトの状態の判定（何も変えない）。$facts:
 * - connected (bool): config.inc.php の値で DB につながり、DB を選べた
 * - required_tables (bool): 必須の表がそろう
 * - update_pending (bool): アップデート待ち
 * （config.inc.php の無いサイトは、確かめの行で EvoInstallPreflight::databaseState() を見る）
 *
 * @return string installed（入っている）・update_pending（入っているがアップデート待ち）・
 *                broken（config.inc.php はあるが、DB につながらない・必須の表が欠ける）
 */
function cli_install_state(array $facts): string
{
    if (empty($facts['connected']) || empty($facts['required_tables'])) {
        return 'broken';
    }
    return !empty($facts['update_pending']) ? 'update_pending' : 'installed';
}

/**
 * 実行するユーザーが manager/ の持ち主と違うときの文。同じとき・確かめられない環境（posix が無い）は null。
 * 別のユーザーで作ったファイル（設定ファイル・キャッシュなど）を、ウェブサーバーが書けなくなるため
 */
function cli_owner_problem(string $basePath, string $command): ?string
{
    if (!function_exists('posix_geteuid') || !function_exists('posix_getpwuid')) {
        return null;
    }
    $ownerId = @fileowner(rtrim($basePath, '/') . '/manager');
    if ($ownerId === false || posix_geteuid() === $ownerId) {
        return null;
    }
    $owner = posix_getpwuid($ownerId);
    $ownerName = $owner ? $owner['name'] : (string) $ownerId;
    // sudo は既定で環境変数を引き継がないので、install はパスワードの環境変数を渡す形で案内する
    $preserve = $command === 'install' ? ' --preserve-env=DB_PASSWORD,EVO_ADMIN_PASSWORD' : '';
    return "manager/ is owned by {$ownerName}, not by the user running this command. "
        . "Run it as that user, e.g. sudo -u {$ownerName}{$preserve} php evo.php {$command} ...";
}

/**
 * EvoInstallPreflight::adminProblem() の結果の文。'' なら ''
 */
function cli_install_admin_message(string $problem): string
{
    $messages = [
        'username' => 'The administrator login name (--admin-user) is empty.',
        'email' => 'The administrator email (--admin-email) is empty.',
        'password_invalid' => 'EVO_ADMIN_PASSWORD must be valid UTF-8 without control characters.',
        'password_too_short' => 'EVO_ADMIN_PASSWORD is too short. Use at least ' . EvoPasswordPolicy::MIN_LENGTH . ' characters.',
        'password_too_long' => 'EVO_ADMIN_PASSWORD is too long. Use at most ' . EvoPasswordPolicy::MAX_BYTES . ' bytes.',
        'password_context' => 'EVO_ADMIN_PASSWORD must not be the same as the login name or the email.',
        'password_common' => 'EVO_ADMIN_PASSWORD is a simple pattern (such as a repeated or sequential string). Use another password.',
    ];
    if ($problem === '') {
        return '';
    }
    return $messages[$problem] ?? "The administrator values are not accepted ({$problem}).";
}

/**
 * 事前の確かめ（EvoInstallPreflight::checks()）の行を、CLI の行にする。
 * --check は何も作らないので、インストールが作るもの（prepareDirectories() が作るディレクトリとキャッシュのファイル）が
 * まだ無いだけの行は、作れるなら「作る」の行にして通し、そのあとの同じ場所の行は出さない。
 * 作れるかは $creatable（パスを受け、いちばん近いある親のディレクトリに書き込めるか。テストで差し替える）、
 * 無いかは $exists で見る（「〜があるか」の行は、無いときだけ失敗になるので見ない）。パスはサイトの直下からの相対
 *
 * @param array $checks EvoInstallPreflight::checks() の戻り値
 * @param string $backupDir スナップショットの既定の置き場所（サイトの直下からの相対。末尾の / なし）
 * @return array<int, array{ok: bool, text: string}>
 */
function cli_install_check_rows(array $checks, string $backupDir, callable $exists, callable $creatable): array
{
    // 言語のキー => [場所, 文, prepareDirectories() が作るか]
    $map = [
        'checking_if_cache_exist' => ['temp/cache', 'temp/cache/ exists', true],
        'checking_if_cache_writable' => ['temp/cache', 'temp/cache/ is writable', true],
        'checking_if_cache_file_writable' => ['temp/cache/siteCache.idx.php', 'temp/cache/siteCache.idx.php is writable', true],
        'checking_if_cache_file2_writable' => ['temp/cache/basicConfig.php', 'temp/cache/basicConfig.php is writable', true],
        'checking_if_content_exists' => ['content', 'content/ exists', false],
        'checking_if_content_writable' => ['content', 'content/ is writable', false],
        'checking_if_images_exist' => ['content/images', 'content/images/, content/files/, content/media/ exist', true],
        'checking_if_images_writable' => ['content/images', 'content/images/, content/files/, content/media/ are writable', false],
        'checking_if_temp_exists' => ['temp', 'temp/ exists', false],
        'checking_if_temp_writable' => ['temp', 'temp/ is writable', false],
        'checking_if_export_exists' => ['temp/export', 'temp/export/ exists', true],
        'checking_if_export_writable' => ['temp/export', 'temp/export/ is writable', true],
        'checking_if_backup_exists' => [$backupDir, "{$backupDir}/ exists", true],
        'checking_if_backup_writable' => [$backupDir, "{$backupDir}/ is writable", true],
        'checking_if_config_exist_and_writable' => ['manager/includes/config.inc.php', 'manager/includes/config.inc.php can be written', false],
        'checking_innodb' => [null, 'InnoDB is available', false],
    ];
    $rows = [];
    $toCreate = [];
    foreach ($checks as $check) {
        [$path, $text, $created] = $map[$check['key']] ?? [null, $check['key'], false];
        if ($check['ok']) {
            $rows[] = ['ok' => true, 'text' => $text];
            continue;
        }
        if ($path !== null && isset($toCreate[$path])) {
            continue;
        }
        $existsRow = (bool) preg_match('/_exists?\z/', $check['key']);
        if ($created && ($existsRow || !$exists($path)) && $creatable($path)) {
            $toCreate[$path] = true;
            $rows[] = ['ok' => true, 'text' => preg_replace('/ (exists?|is writable)\z/', ' will be created', $text)];
            continue;
        }
        $rows[] = ['ok' => false, 'text' => $text];
    }
    return $rows;
}

/**
 * migrate の、時差の直し方の確かめ（何も変えない）。問題の文を返す。無ければ null。
 * 移し替えのマイグレーションが未適用で、時差と PHP の時間帯から時間帯を決められないサイト（EvoOffsetTimezone::pendingChoice()）だけを見る。
 * $choice は --offset-timezone の値。選んでいなければ、直し方を並べた文（移し替えのマイグレーションが止まるときと同じ文に、
 * 予約の日時の 1 行を足す）。そのサイトで選べない値なら、その旨に続けて同じ文。要らないサイトでは $choice を見ない
 */
function cli_offset_timezone_problem(?string $choice, array $pendingMigrations): ?string
{
    if (!in_array(EvoOffsetTimezone::MIGRATION_ID, $pendingMigrations, true)) {
        return null;
    }
    $pending = EvoOffsetTimezone::pendingChoice();
    if ($pending === null) {
        return null;
    }
    if ($choice !== null && in_array($choice, EvoOffsetTimezone::choices($pending), true)) {
        return null;
    }
    $message = EvoOffsetTimezone::failureMessage($pending['offset'], $pending['timezone']);
    $hint = EvoOffsetTimezone::scheduleHint($pending);
    if ($hint !== '') {
        $message .= "\n" . $hint;
    }
    if ($choice !== null) {
        $message = "--offset-timezone={$choice} does not apply to this site.\n" . $message;
    }
    return $message;
}

/**
 * スナップショットの書き手（EvoBackupManager::createSnapshot() の 'writer'）。管理画面のスナップショットと同じ中身にする
 * （プレフィックスのテーブルだけ、ルーチンとトリガーなし、ログの表は構造だけ）。$driver は mysqldump か php
 */
function cli_snapshot_writer(string $driver): callable
{
    return function ($path, array $tables, array $structureOnly) use ($driver) {
        if (!$tables) {
            cli_usage('Error: no tables found with the configured prefix.');
        }
        if ($driver === 'php') {
            return EvoSqlDump::writeFile($path, $tables, ['drop' => true, 'structureOnly' => $structureOnly]);
        }
        return cli_export_snapshot_mysqldump($path, $tables, $structureOnly);
    };
}

// ---- system:upgrade の判定（ファイルの読み書きと通信を持たない関数は、tests/Unit/UpgradeHelpersTest.php で確かめる） ----

/**
 * version.inc.php のようなファイルから、$<name> = '...'; の値を読む（include しない）。読めなければ空文字
 */
function upgrade_read_version($file, $name = 'modx_version')
{
    $source = is_file($file) ? file_get_contents($file) : false;
    if ($source === false) {
        return '';
    }
    $pattern = '/^\s*\$' . preg_quote($name, '/') . '\s*=\s*([\'"])([^\'"]*)\1\s*;/m';
    return preg_match($pattern, $source, $m) ? $m[2] : '';
}

/**
 * 版の系列（先頭の 2 つの数。1.3.2J → 1.3）。数字で始まらなければ空文字
 */
function upgrade_series($version)
{
    $core = EvoVersionRequirement::coreVersion((string) $version);
    if ($core === '') {
        return '';
    }
    return implode('.', array_slice(explode('.', $core), 0, 2));
}

/**
 * リリースの一覧（GitHub API の releases）から、引数なしのときに取るものを選ぶ。
 * タグが release- で始まる正式版（下書き・プレリリースを除く）のうち、今の版と同じ系列で、今の版より新しい最新のもの。無ければ null
 */
function upgrade_pick_release(array $releases, $current)
{
    $currentSeries = upgrade_series($current);
    $currentVersion = EvoVersionRequirement::withoutJ((string) $current);
    $picked = null;
    $pickedVersion = '';
    foreach ($releases as $release) {
        if (!is_array($release) || !empty($release['draft']) || !empty($release['prerelease'])) {
            continue;
        }
        $tag = isset($release['tag_name']) ? (string) $release['tag_name'] : '';
        if (strpos($tag, 'release-') !== 0) {
            continue;
        }
        $version = EvoVersionRequirement::withoutJ($tag);
        if (!preg_match('/^[0-9]+(?:\.[0-9]+){1,2}$/', $version) || upgrade_series($version) !== $currentSeries) {
            continue;
        }
        if (version_compare($version, $currentVersion) <= 0) {
            continue;
        }
        if ($picked === null || version_compare($version, $pickedVersion) > 0) {
            $picked = $release;
            $pickedVersion = $version;
        }
    }
    return $picked;
}

/**
 * zip の項目の名前を、展開の前に調べる。危ない名前（絶対パス・\ や NUL を含む・.. の区切り・ドライブ名）があれば、その名前を返す。無ければ null
 */
function upgrade_check_zip_entries(array $names)
{
    foreach ($names as $name) {
        $name = (string) $name;
        if (
            $name === ''
            || $name[0] === '/'
            || strpos($name, "\\") !== false
            || strpos($name, "\0") !== false
            || preg_match('/^[A-Za-z]:/', $name)
            || in_array('..', explode('/', $name), true)
        ) {
            return $name;
        }
    }
    return null;
}

/**
 * 配布 zip の項目の並びを確かめる。問題があればその文を、無ければ null。
 * $required は必ずある項目（ファイル）。assets/ の下の項目も 1 つは要る。
 * 直下に置いてよいディレクトリは assets content install manager temp だけ（ファイルの項目だけが並ぶので、項目の先頭の名前で数える）
 */
function upgrade_check_zip_layout(array $names, array $required)
{
    $allowed = ['assets', 'content', 'install', 'manager', 'temp'];
    $hasAssets = false;
    foreach ($names as $name) {
        $name = (string) $name;
        $slash = strpos($name, '/');
        if ($slash === false) {
            continue;
        }
        $top = substr($name, 0, $slash);
        if (!in_array($top, $allowed, true)) {
            return "Unexpected directory in the package: {$top}/";
        }
        if ($top === 'assets' && substr($name, -1) !== '/') {
            $hasAssets = true;
        }
    }
    foreach ($required as $file) {
        if (!in_array($file, $names, true)) {
            return "The package does not contain {$file}";
        }
    }
    return $hasAssets ? null : 'The package does not contain assets/';
}

/**
 * 新しい manager/・install/ へ引き継ぐ、サイト固有のファイル（$baseDir からの相対パス。あるものだけ）。
 * $packageDir（展開した配布物）を渡すと、配布物に同名のフォルダが無いテーマ（manager/media/style/<名前>/）を、フォルダごと加える
 */
function upgrade_site_files($baseDir, $packageDir = null)
{
    $baseDir = rtrim($baseDir, '/') . '/';
    $files = [
        'manager/includes/config.inc.php',
        'manager/includes/extra.config.php',
        'manager/includes/controls/phpmailer/config.inc.php',
        'manager/.htaccess',
        'manager/.htpasswd',
        'manager/php.ini',
        'manager/.user.ini',
        'install/install-config.php',
    ];
    foreach (glob($baseDir . 'manager/media/style/*/config.php') ?: [] as $path) {
        $files[] = substr($path, strlen($baseDir));
    }
    if ($packageDir !== null) {
        $packageDir = rtrim($packageDir, '/') . '/';
        foreach (glob($baseDir . 'manager/media/style/*', GLOB_ONLYDIR) ?: [] as $theme) {
            $rel = substr($theme, strlen($baseDir));
            if (is_dir($packageDir . $rel)) {
                continue;
            }
            foreach (upgrade_list_files($theme) as $file) {
                $files[] = $rel . '/' . $file;
            }
        }
    }
    return array_values(array_unique(array_filter($files, static function ($rel) use ($baseDir) {
        return is_file($baseDir . $rel);
    })));
}

/**
 * 書き込めないものを返す。$rels（$baseDir からの相対パス）のうち、あるファイルは書けないもの、
 * 無いファイルは、いちばん近い既存の親のディレクトリに書けないもの
 */
function upgrade_unwritable($baseDir, array $rels)
{
    $baseDir = rtrim($baseDir, '/') . '/';
    $result = [];
    foreach ($rels as $rel) {
        $path = $baseDir . $rel;
        if (is_file($path)) {
            if (!is_writable($path)) {
                $result[] = $rel;
            }
            continue;
        }
        $parent = dirname($path);
        while (!file_exists($parent) && $parent !== dirname($parent)) {
            $parent = dirname($parent);
        }
        if (!is_dir($parent) || !is_writable($parent)) {
            $result[] = $rel;
        }
    }
    return $result;
}

/**
 * シンボリックリンクが道をふさぐものを返す（assets/ 自体がリンクなのは許す。その下の親のフォルダや、対象のファイルがリンクのとき）。
 * $rels は $baseDir からの相対パス（assets/... とルートのファイル）
 */
function upgrade_link_conflicts($baseDir, array $rels)
{
    $baseDir = rtrim($baseDir, '/');
    $result = [];
    foreach ($rels as $rel) {
        $parts = explode('/', $rel);
        $path = $baseDir;
        foreach ($parts as $i => $part) {
            $path .= '/' . $part;
            if ($i === 0 && $part === 'assets' && count($parts) > 1) {
                continue;
            }
            if (is_link($path)) {
                $result[] = $rel;
                break;
            }
        }
    }
    return $result;
}

/**
 * 展開したディレクトリの下のモードを、umask 任せにせず、ディレクトリは $dirMode、ファイルは $fileMode にそろえる。
 * $gid があれば、グループもそろえる。合わせられなかったパスを返す
 */
function upgrade_normalize_modes($dir, $dirMode, $fileMode, $gid = null)
{
    $dir = rtrim($dir, '/');
    $groupFailed = [];
    $iterator = new RecursiveIteratorIterator(
        new RecursiveDirectoryIterator($dir, FilesystemIterator::SKIP_DOTS),
        RecursiveIteratorIterator::SELF_FIRST
    );
    $items = [$dir => true];
    foreach ($iterator as $item) {
        if (!$item->isLink()) {
            $items[$item->getPathname()] = $item->isDir();
        }
    }
    foreach ($items as $path => $isDir) {
        chmod($path, $isDir ? $dirMode : $fileMode);
        if ($gid !== null && filegroup($path) !== $gid && !@chgrp($path, $gid)) {
            $groupFailed[] = $path;
        }
    }
    clearstatcache();
    return $groupFailed;
}

/**
 * 新しく作ったファイル・ディレクトリのグループを、親のディレクトリに合わせる（合わせられなくても続ける）
 */
function upgrade_inherit_group($path)
{
    $group = filegroup(dirname($path));
    if ($group !== false && filegroup($path) !== $group) {
        @chgrp($path, $group);
    }
}

/**
 * temp/upgrade/ の下の、前の実行が残した作業用のディレクトリ（名前が 日時-32 桁 で、backup/ が無いもの）。
 * backup/ があるものは、差し替えに進んだ実行のものなので含めない
 */
function upgrade_stale_workdirs($root)
{
    $root = rtrim($root, '/');
    $result = [];
    foreach (scandir($root) ?: [] as $name) {
        if (preg_match('/^[0-9]{8}-[0-9]{6}-[0-9a-f]{32}$/', $name)
            && is_dir($root . '/' . $name)
            && !is_link($root . '/' . $name)
            && !file_exists($root . '/' . $name . '/backup')) {
            $result[] = $root . '/' . $name;
        }
    }
    return $result;
}

/**
 * ディレクトリの下のファイルを、ディレクトリからの相対パスで並べる（シンボリックリンクはたどらない）
 */
function upgrade_list_files($dir)
{
    $dir = rtrim($dir, '/');
    $files = [];
    if (!is_dir($dir)) {
        return $files;
    }
    $iterator = new RecursiveIteratorIterator(
        new RecursiveDirectoryIterator($dir, FilesystemIterator::SKIP_DOTS),
        RecursiveIteratorIterator::LEAVES_ONLY
    );
    foreach ($iterator as $file) {
        if (!$file->isDir() || $file->isLink()) {
            $files[] = substr($file->getPathname(), strlen($dir) + 1);
        }
    }
    sort($files);
    return $files;
}

/**
 * ディレクトリを中身ごと消す（シンボリックリンクは、先をたどらずリンクだけを消す）
 */
function upgrade_rmdir($path)
{
    if (is_link($path) || is_file($path)) {
        return @unlink($path);
    }
    if (!is_dir($path)) {
        return true;
    }
    foreach (scandir($path) ?: [] as $name) {
        if ($name !== '.' && $name !== '..') {
            upgrade_rmdir($path . '/' . $name);
        }
    }
    return @rmdir($path);
}

/**
 * サイトのファイル一式の zip（--backup-zip）に入れない、秘密の値（DB・SMTP のパスワードなど）を含む設定のファイル
 * （サイトのフォルダーからの相対パス）。system:upgrade は、これらを差し替えない（manager/ の下のものは新しい manager/ へ
 * 引き継ぎ、.env には触らない）ので、戻すときは今のファイルをそのまま使う
 */
const UPGRADE_BACKUP_SECRET_FILES = [
    '.env',
    'manager/includes/config.inc.php',
    'manager/includes/extra.config.php',
    'manager/includes/controls/phpmailer/config.inc.php',
];

/**
 * サイトのファイル一式の zip（--backup-zip）から除く場所を、$baseDir からの相対パスにそろえる。
 * フォルダーは末尾に / を付け、UPGRADE_BACKUP_SECRET_FILES のファイル（末尾に / なし）を必ず加える。
 * サイトの外・サイトのフォルダーそのもの・.. を含むフォルダーは除く。$dirs は絶対パス（無いフォルダーも可）
 */
function upgrade_backup_excludes($baseDir, array $dirs)
{
    $baseDir = rtrim(str_replace('\\', '/', $baseDir), '/') . '/';
    $realBase = realpath($baseDir);
    $realBase = $realBase === false ? null : rtrim(str_replace('\\', '/', $realBase), '/') . '/';
    $result = [];
    foreach ($dirs as $dir) {
        $dir = rtrim(str_replace('\\', '/', (string) $dir), '/') . '/';
        $rel = null;
        if (strpos($dir, $baseDir) === 0) {
            $rel = substr($dir, strlen($baseDir));
        } elseif ($realBase !== null && ($real = realpath($dir)) !== false) {
            $real = rtrim(str_replace('\\', '/', $real), '/') . '/';
            if (strpos($real, $realBase) === 0) {
                $rel = substr($real, strlen($realBase));
            }
        }
        if ($rel === null || $rel === '' || in_array('..', explode('/', $rel), true) || in_array('.', explode('/', rtrim($rel, '/')), true)) {
            continue;
        }
        $result[] = $rel;
    }
    $result = array_merge($result, UPGRADE_BACKUP_SECRET_FILES);
    sort($result);
    // ほかの除くフォルダーの中にあるもの（content/ の中の content/images/ など）は、並べない
    $outer = [];
    foreach ($result as $rel) {
        $last = end($outer);
        if ($last === false || substr($last, -1) !== '/' || strpos($rel, $last) !== 0) {
            $outer[] = $rel;
        }
    }
    return $outer;
}

/**
 * サイトのファイル一式の zip に入れるものを集める。$excludes（upgrade_backup_excludes() の値）のフォルダーには入らず、そのファイルは入れない。
 * シンボリックリンクはたどらず、ふつうのファイルでないものと合わせて skipped に入れる。
 * 属性を取れないもの・入れないフォルダー・読めないファイルは unreadable に入れる（欠けた zip を作らないよう、呼ぶ側が止める）。
 * 返す値: files（ファイルの相対パス）、empty_dirs（入れるものが無いフォルダー。末尾に /）、
 * skipped（入れないリンクなど）、unreadable（読めないファイル・フォルダー）、bytes（files の大きさの合計）
 */
function upgrade_backup_scan($baseDir, array $excludes)
{
    $result = ['files' => [], 'empty_dirs' => [], 'skipped' => [], 'unreadable' => [], 'bytes' => 0];
    upgrade_backup_scan_dir(rtrim($baseDir, '/') . '/', '', $excludes, $result);
    return $result;
}

/**
 * upgrade_backup_scan() の中身。$rel は $baseDir からの相対パス（'' か、末尾に /）
 */
function upgrade_backup_scan_dir($baseDir, $rel, array $excludes, array &$result)
{
    $entries = @scandir($baseDir . $rel);
    if ($entries === false) {
        $result['unreadable'][] = $rel;
        return;
    }
    $included = 0;
    foreach ($entries as $name) {
        if ($name === '.' || $name === '..') {
            continue;
        }
        $path = $rel . $name;
        $full = $baseDir . $path;
        if (in_array($path . '/', $excludes, true) || in_array($path, $excludes, true)) {
            continue;
        }
        // 属性を取れないもの（入れないフォルダーの中の項目など）は、種類が分からないので読めないものにする
        $stat = @lstat($full);
        if ($stat === false) {
            $result['unreadable'][] = $path;
            continue;
        }
        $type = $stat['mode'] & 0170000;
        if ($type === 0040000) {
            // 名前は読めても、入れない（実行の権限の無い）フォルダーは、中の項目を読めない
            if (!is_executable($full)) {
                $result['unreadable'][] = $path . '/';
                continue;
            }
            upgrade_backup_scan_dir($baseDir, $path . '/', $excludes, $result);
            $included++;
            continue;
        }
        if ($type !== 0100000) {
            // シンボリックリンク・FIFO・ソケットなど
            $result['skipped'][] = $path;
            continue;
        }
        if (!is_readable($full)) {
            $result['unreadable'][] = $path;
            continue;
        }
        $result['files'][] = $path;
        $result['bytes'] += (int) $stat['size'];
        $included++;
    }
    if ($included === 0 && $rel !== '') {
        $result['empty_dirs'][] = $rel;
    }
}

/**
 * upgrade_backup_scan() で集めたものを $zipFile に書く。zip の中のパスはサイトのフォルダーからの相対パス
 * （配布 zip と同じく、上にフォルダーを置かない）で、ファイルの権限も入れる。
 * 書けたら null、書けなければ理由を返す（作りかけの zip は残さない）
 */
function upgrade_backup_zip($baseDir, array $scan, $zipFile)
{
    $baseDir = rtrim($baseDir, '/') . '/';
    if (!class_exists('ZipArchive')) {
        return 'The zip extension (ZipArchive) is not available.';
    }
    if (file_exists($zipFile)) {
        return "{$zipFile} already exists.";
    }
    $zip = new ZipArchive();
    $opened = $zip->open($zipFile, ZipArchive::CREATE | ZipArchive::EXCL);
    if ($opened !== true) {
        return "Cannot create {$zipFile} (ZipArchive error {$opened}).";
    }
    $failed = null;
    foreach ($scan['empty_dirs'] as $dir) {
        if (!$zip->addEmptyDir(rtrim($dir, '/'))) {
            $failed = "Cannot add {$dir}";
            break;
        }
    }
    if ($failed === null) {
        foreach ($scan['files'] as $rel) {
            // 集めたあとで消えた・読めなくなったファイル。PHP 8 の addFile() は警告も出すので、先に確かめて理由を返す
            if (!is_file($baseDir . $rel) || !is_readable($baseDir . $rel) || !$zip->addFile($baseDir . $rel, $rel)) {
                $failed = "Cannot read {$rel}";
                break;
            }
            $mode = @fileperms($baseDir . $rel);
            if ($mode !== false) {
                $zip->setExternalAttributesName($rel, ZipArchive::OPSYS_UNIX, ($mode & 0xFFFF) << 16);
            }
        }
    }
    // addFile() はファイルを close() のときに読むので、読めない・書けない（空きが無いなど）は close() の戻り値に出る。
    // 理由は close() の警告から取る（PHP 7.4 では、close() に失敗したあとの getStatusString() が使えない）
    if ($failed === null) {
        error_clear_last();
        if (!@$zip->close()) {
            $error = error_get_last();
            $failed = 'Cannot write the zip' . ($error ? ': ' . preg_replace('/^ZipArchive::close\(\): /', '', $error['message']) : '.');
        }
    } else {
        $zip->unchangeAll();
        @$zip->close();
    }
    if ($failed !== null) {
        @unlink($zipFile);
        return $failed;
    }
    return null;
}

/**
 * 通信の応答の状態（200 など）。最後の HTTP/ の行で見る（リダイレクトのあとの行）。無ければ 0
 */
function upgrade_http_status(array $headers)
{
    $status = 0;
    foreach ($headers as $line) {
        if (preg_match('#^HTTP/\S+\s+([0-9]{3})#', (string) $line, $m)) {
            $status = (int) $m[1];
        }
    }
    return $status;
}

/**
 * 応答のヘッダーのうち、最後の HTTP/ の状態の行（最後のヘッダー行ではない）。無ければ 'no response'
 */
function upgrade_http_status_line(array $headers)
{
    $line = 'no response';
    foreach ($headers as $header) {
        if (strpos((string) $header, 'HTTP/') === 0) {
            $line = (string) $header;
        }
    }
    return $line;
}

/**
 * GET する。$saveTo があればファイルへ直接書き（メモリに載せない）、無ければ本文を返す。
 * 状態が 200 でなければ、状態の行と本文の先頭 200 文字を添えて RuntimeException を投げる
 */
function upgrade_http_get($url, $saveTo = null)
{
    $context = stream_context_create([
        'http' => [
            'method' => 'GET',
            'header' => "User-Agent: evo-system-upgrade\r\nAccept: application/vnd.github+json\r\n",
            'timeout' => 60,
            'ignore_errors' => true,
        ],
    ]);
    $stream = fopen($url, 'rb', false, $context);
    if ($stream === false) {
        throw new RuntimeException("Could not connect to {$url}");
    }
    $meta = stream_get_meta_data($stream);
    $headers = isset($meta['wrapper_data']) && is_array($meta['wrapper_data']) ? $meta['wrapper_data'] : [];
    $status = upgrade_http_status($headers);
    if ($status !== 200) {
        $body = (string) stream_get_contents($stream, 200);
        fclose($stream);
        $line = upgrade_http_status_line($headers);
        throw new RuntimeException("GET {$url} failed ({$line}): " . $body);
    }
    if ($saveTo === null) {
        $body = stream_get_contents($stream);
        fclose($stream);
        return (string) $body;
    }
    $out = fopen($saveTo, 'wb');
    if ($out === false) {
        fclose($stream);
        throw new RuntimeException("Could not write {$saveTo}");
    }
    $copied = stream_copy_to_stream($stream, $out);
    fclose($stream);
    if (!fclose($out) || $copied === false) {
        throw new RuntimeException("Could not write {$saveTo}");
    }
    return '';
}

// ---- system:upgrade の差し替え。cli_usage() と exit を呼ばず、失敗は RuntimeException で返す。
// 差し替えのあとは古い manager/ のクラスを読み込めないので、組み込み関数とこのファイルの関数だけで書く ----

/**
 * ディレクトリを rename() で移し、成功したあとにジャーナルへ記録する
 */
function upgrade_move_dir($from, $to, array &$journal)
{
    if (!is_dir($from)) {
        throw new RuntimeException("Not a directory: {$from}");
    }
    if (!rename($from, $to)) {
        throw new RuntimeException("Cannot move {$from} to {$to}");
    }
    $journal[] = ['op' => 'dir_moved', 'from' => $from, 'to' => $to];
}

/**
 * $dir の親を、無いものだけ作る。作る前に 1 つずつジャーナルへ記録する
 */
function upgrade_make_parents($dir, array &$journal)
{
    if (is_dir($dir)) {
        return;
    }
    $parent = dirname($dir);
    upgrade_make_parents($parent, $journal);
    $journal[] = ['op' => 'dir_created', 'path' => $dir];
    // 親と同じモードにする（umask 任せにしない）
    $mode = fileperms($parent) & 0777;
    if (!mkdir($dir, $mode) && !is_dir($dir)) {
        throw new RuntimeException("Cannot create the directory {$dir}");
    }
    chmod($dir, $mode);
    upgrade_inherit_group($dir);
}

/**
 * $src を $dst へ書く。中身が同じなら何もしない（false を返す）。
 * 上書きなら、$backupDir/$rel へ控えてから、ジャーナルに記録し、書く。新規なら、記録してから書く
 * （途中まで書かれたファイルも、記録だけで戻せるように、記録は書き込みの前に行う）
 */
function upgrade_put_file($src, $dst, $backupDir, $rel, array &$journal)
{
    // 中身が同じなら、リンクでも何もしない（リンクは保たれる）
    if (is_file($dst) && hash_file('sha256', $src) === hash_file('sha256', $dst)) {
        return false;
    }
    if (is_link($dst) || (file_exists($dst) && !is_file($dst))) {
        throw new RuntimeException("Not a regular file: {$dst}");
    }
    if (is_file($dst)) {
        $backup = rtrim($backupDir, '/') . '/' . $rel;
        if (!is_dir(dirname($backup)) && !mkdir(dirname($backup), 0755, true)) {
            throw new RuntimeException("Cannot create the backup directory of {$rel}");
        }
        if (!copy($dst, $backup)) {
            throw new RuntimeException("Cannot back up {$dst}");
        }
        $journal[] = ['op' => 'file_overwritten', 'path' => $dst, 'backup' => $backup];
        if (!copy($src, $dst)) {
            throw new RuntimeException("Cannot write {$dst}");
        }
        return true;
    }
    upgrade_make_parents(dirname($dst), $journal);
    $journal[] = ['op' => 'file_created', 'path' => $dst];
    if (!copy($src, $dst)) {
        throw new RuntimeException("Cannot write {$dst}");
    }
    chmod($dst, fileperms($src) & 0777);
    upgrade_inherit_group($dst);
    return true;
}

/**
 * $srcDir のファイルを 1 つずつ $dstDir へ書く（無いディレクトリは作る。$dstDir にだけあるファイルは残す）。書いた数を返す。
 * $rel はバックアップの下の置き場所の先頭（root・assets）
 */
function upgrade_overlay_dir($srcDir, $dstDir, $backupDir, $rel, array &$journal)
{
    $count = 0;
    foreach (upgrade_list_files($srcDir) as $file) {
        if (upgrade_put_file(
            rtrim($srcDir, '/') . '/' . $file,
            rtrim($dstDir, '/') . '/' . $file,
            $backupDir,
            $rel . '/' . $file,
            $journal
        )) {
            $count++;
        }
    }
    return $count;
}

/**
 * ジャーナルを逆順にたどって戻す（どの操作も、やり直しても同じ結果になる）。戻せなかった項目の説明の配列を返す
 */
function upgrade_rollback(array $journal)
{
    $failed = [];
    foreach (array_reverse($journal) as $entry) {
        switch ($entry['op']) {
            case 'dir_moved':
                if (!is_dir($entry['to']) && !is_link($entry['to'])) {
                    // 移した先が無い。元の場所にあれば戻し済み、どちらも無ければ戻せなかった
                    if (!is_dir($entry['from']) && !is_link($entry['from'])) {
                        $failed[] = "{$entry['to']} is missing (was moved from {$entry['from']})";
                    }
                    break;
                }
                if (!@rename($entry['to'], $entry['from'])) {
                    $failed[] = "{$entry['to']} -> {$entry['from']}";
                }
                break;
            case 'file_overwritten':
                // 控えと中身が同じなら、戻し済み
                if (is_file($entry['path']) && is_file($entry['backup'])
                    && hash_file('sha256', $entry['path']) === hash_file('sha256', $entry['backup'])) {
                    break;
                }
                if (!is_file($entry['backup']) || !@copy($entry['backup'], $entry['path'])) {
                    $failed[] = "{$entry['backup']} -> {$entry['path']}";
                }
                break;
            case 'file_created':
                if (is_file($entry['path']) && !@unlink($entry['path'])) {
                    $failed[] = "remove {$entry['path']}";
                }
                break;
            case 'dir_created':
                if (is_dir($entry['path']) && !@rmdir($entry['path']) && !upgrade_dir_not_empty($entry['path'])) {
                    $failed[] = "remove {$entry['path']}";
                }
                break;
        }
    }
    return $failed;
}

/**
 * ディレクトリが空でないか（空でなければ、戻すときに消さなくてよい）
 */
function upgrade_dir_not_empty($dir)
{
    return count(scandir($dir) ?: []) > 2;
}

/**
 * 差し替えのあとに、新しいコードで動かす php evo.php migrate のコマンドの文字列（passthru() に渡す）。
 * オプションも 1 つずつ引用する
 */
function upgrade_migrate_command($php, $evo, $convertUtf8mb4, bool $convertInnodb = false, ?string $baseUrl = null)
{
    $options = array_map('escapeshellarg', upgrade_migrate_options($convertUtf8mb4, $convertInnodb, null, $baseUrl));
    return escapeshellarg($php) . ' ' . escapeshellarg($evo) . ' migrate' . ($options ? ' ' . implode(' ', $options) : '');
}

/**
 * migrate に渡すオプションの並び。$convertUtf8mb4 は --convert-utf8mb4（true）・--skip-utf8mb4（false）・選ばない（null）。
 * $offsetTimezone は --offset-timezone の値、$baseUrl は --base-url の値（どちらも、選ばないなら null）
 */
function upgrade_migrate_options($convertUtf8mb4, bool $convertInnodb, ?string $offsetTimezone = null, ?string $baseUrl = null): array
{
    $options = [];
    if ($convertUtf8mb4 === true) {
        $options[] = '--convert-utf8mb4';
    } elseif ($convertUtf8mb4 === false) {
        $options[] = '--skip-utf8mb4';
    }
    if ($convertInnodb) {
        $options[] = '--convert-innodb';
    }
    if ($offsetTimezone !== null) {
        $options[] = '--offset-timezone=' . $offsetTimezone;
    }
    if ($baseUrl !== null) {
        $options[] = '--base-url=' . $baseUrl;
    }
    return $options;
}

/**
 * やり直しの案内に出す php evo.php migrate のコマンド（受け取ったオプションを付ける）
 */
function cli_migrate_rerun($convertUtf8mb4, bool $convertInnodb, ?string $offsetTimezone = null, ?string $baseUrl = null): string
{
    $options = upgrade_migrate_options($convertUtf8mb4, $convertInnodb, $offsetTimezone, $baseUrl);
    return 'php evo.php migrate' . ($options ? ' ' . implode(' ', $options) : '');
}
