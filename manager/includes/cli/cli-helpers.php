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

// コマンドの中で止める。起動や共通の処理から止めるときは exit_with_error()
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
