<?php

// ダンプと復元（EvoSqlDump・EvoBackupManager::restoreFile()）の回帰テスト。AUTO_INCREMENT の列の 0・日本語と、接続の sql_mode・文字コードを確かめる。
//   docker exec -w /var/www/html <名前>-app php .github/validation/backup-regression.php
// 検証環境のサイトの DB に、名前が dbreg_ で始まる表を作り、終わったら消す。結果は 1 行に 1 件（PASS / FAIL）。
// 失敗が 1 件でもあれば終了コード 1 を返す
if (PHP_SAPI !== 'cli') {
    exit('CLI only.');
}

define('EVO_CLI', true);
define('MODX_API_MODE', true);
require dirname(__DIR__, 2) . '/manager/includes/cli/bootstrap.php';
require_once MODX_CORE_PATH . 'backup_manager.class.inc.php';

$table = EvoDbTables::name('dbreg_zero');
$manager = new EvoBackupManager();
$files = [];

$failed = 0;
$check = function (string $name, $actual, $expected) use (&$failed) {
    $ok = $actual === $expected;
    $failed += $ok ? 0 : 1;
    echo ($ok ? 'PASS ' : 'FAIL ') . $name . ($ok ? '' : ' -- ' . json_encode($actual, JSON_UNESCAPED_UNICODE)) . "\n";
};
$must = function (string $sql) {
    if (!db()->query($sql, false)) {
        throw new RuntimeException(db()->getLastError() . "\n" . $sql);
    }
};
$sqlMode = function (): string {
    return (string) db()->getValue('SELECT @@SESSION.sql_mode');
};
$setSqlMode = function (string $mode) use ($must) {
    $must("SET SESSION sql_mode='" . db()->escape($mode) . "'");
};
$charset = function (): array {
    return db()->run('SELECT @@character_set_client AS client, @@character_set_results AS results, @@collation_connection AS collation')[0];
};
$setCharset = function (array $values) use ($must) {
    $must("SET character_set_client='{$values['client']}', character_set_results='{$values['results']}', collation_connection='{$values['collation']}'");
};
$rows = function () use ($table): array {
    return db()->run("SELECT id, name FROM `{$table}` ORDER BY id");
};
$setup = function () use ($table, $must) {
    $must("DROP TABLE IF EXISTS `{$table}`");
    $must("CREATE TABLE `{$table}` (id INT NOT NULL AUTO_INCREMENT PRIMARY KEY, name VARCHAR(50) NOT NULL) DEFAULT CHARSET=utf8mb4");
    // 0 は INSERT では入らない（sql_mode によって番号が付く）ので、あとから書き換える
    db()->run("INSERT INTO `{$table}` (id, name) VALUES (10, ?), (1, ?), (5, ?), (6, ?)", ['zero', 'one', "a'b\\c", '日本語😀']);
    $must("UPDATE `{$table}` SET id=0 WHERE id=10");
};
$tempFile = function (string $content = '') use (&$files): string {
    $file = tempnam(sys_get_temp_dir(), 'dbreg');
    $files[] = $file;
    file_put_contents($file, $content);
    return $file;
};
$restore = function (string $dump) use ($manager, $table, $tempFile, &$files): array {
    // 復元の前の控えは、この表だけにする
    $result = $manager->restoreFile($tempFile($dump), static function ($path) use ($table) {
        return EvoSqlDump::writeFile($path, [$table], ['drop' => true]);
    });
    if ($result['pre_restore_file'] !== '') {
        $files[] = rtrim($manager->store()->dir(), '/') . '/' . $result['pre_restore_file'];
    }
    return $result;
};

$initialMode = $sqlMode();
$initialCharset = $charset();
try {
    foreach (['' => '空', 'STRICT_TRANS_TABLES,NO_ENGINE_SUBSTITUTION' => 'STRICT_TRANS_TABLES,NO_ENGINE_SUBSTITUTION'] as $mode => $label) {
        $setSqlMode($mode);
        // サーバーは指定の順を並べ替えるので、読み直した値と比べる
        $mode = $sqlMode();
        $setup();
        $expected = $rows();
        $check("[{$label}] 表に id=0 の行がある", (string) ($expected[0]['id'] ?? ''), '0');

        $file = $tempFile();
        if (!EvoSqlDump::writeFile($file, [$table], ['drop' => true])) {
            throw new RuntimeException('failed to write the dump');
        }
        $dump = (string) file_get_contents($file);
        $check("[{$label}] ダンプを書いたあとの sql_mode は元のまま", $sqlMode(), $mode);
        $check("[{$label}] ダンプを書いたあとの文字コードは元のまま", $charset(), $initialCharset);

        $without = preg_replace('/^SET [^\n]*SQL_MODE[^\n]*\n?/m', '', $dump, -1, $removed);
        $check("[{$label}] ダンプに sql_mode の文が 2 つある", $removed, 2);

        foreach (['PHP の書き手のダンプ' => $dump, 'sql_mode の指定の無いダンプ' => $without] as $case => $sql) {
            $must("DELETE FROM `{$table}`");
            $result = $restore($sql);
            $check("[{$label}] {$case}を復元できる", [$result['ok'], $result['error']], [true, '']);
            $check("[{$label}] {$case}の復元で、中身が同じ", $rows(), $expected);
            $check("[{$label}] {$case}の復元のあと、sql_mode は元のまま", $sqlMode(), $mode);
            $check("[{$label}] {$case}の復元のあと、文字コードは元のまま", $charset(), $initialCharset);
        }

        // 文字コードを指定しない mysql コマンドは、latin1 でつながることがある
        $must("DELETE FROM `{$table}`");
        $must('SET NAMES latin1');
        $latin1 = $charset();
        $stream = fopen($file, 'rb');
        $during = null;
        foreach (EvoSqlDump::statements($stream) as $statement) {
            $must($statement);
            $during = $during ?? $sqlMode();
        }
        fclose($stream);
        $after = $charset();
        $setCharset($initialCharset);
        $during = explode(',', (string) $during);
        $wanted = array_merge(array_filter(explode(',', $mode)), ['NO_AUTO_VALUE_ON_ZERO']);
        sort($during);
        sort($wanted);
        $check("[{$label}] ダンプの指定は、今の sql_mode に足す", $during, $wanted);
        $check("[{$label}] ダンプの文だけを順に実行しても、中身が同じ", $rows(), $expected);
        $check("[{$label}] ダンプの文を順に実行したあと、sql_mode は元のまま", $sqlMode(), $mode);
        $check("[{$label}] ダンプの文を順に実行したあと、文字コードは元のまま", $after, $latin1);

        // sql_mode と文字コードを書き換えたまま、途中の文で失敗するダンプ
        $result = $restore("SET SESSION sql_mode='NO_AUTO_VALUE_ON_ZERO';\nSET NAMES latin1;\nSELECT * FROM `{$table}_none`;\n");
        $check("[{$label}] 途中の文で失敗する", [$result['ok'], $result['failed_at'], $result['error'] !== ''], [false, 3, true]);
        $check("[{$label}] 失敗した復元のあと、sql_mode は元のまま", $sqlMode(), $mode);
        $check("[{$label}] 失敗した復元のあと、文字コードは元のまま", $charset(), $initialCharset);
        $setCharset($initialCharset);
    }
} finally {
    $setSqlMode($initialMode);
    $setCharset($initialCharset);
    db()->query("DROP TABLE IF EXISTS `{$table}`", false);
    foreach ($files as $file) {
        is_file($file) && unlink($file);
    }
}
printf("PHP %s / DB %s: %d 件が失敗\n", PHP_VERSION, db()->getVersion(), $failed);
exit($failed ? 1 : 0);
