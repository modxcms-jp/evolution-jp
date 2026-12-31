<?php

// ダンプと復元（EvoSqlDump・EvoBackupManager::restoreFile()）の回帰テスト。AUTO_INCREMENT の列の 0 と、接続の sql_mode を確かめる。
//   docker exec -w /var/www/html <名前>-app php .claude/skills/adaptive-validation-runner/scripts/backup-regression.php
// 検証環境のサイトの DB に、名前が dbreg_ で始まる表を作り、終わったら消す。結果は 1 行に 1 件（PASS / FAIL）。
// 失敗が 1 件でもあれば終了コード 1 を返す
if (PHP_SAPI !== 'cli') {
    exit('CLI only.');
}

define('EVO_CLI', true);
define('MODX_API_MODE', true);
require dirname(__DIR__, 4) . '/manager/includes/cli/bootstrap.php';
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
$rows = function () use ($table): array {
    return db()->makeArray(db()->query("SELECT id, name FROM `{$table}` ORDER BY id"));
};
$setup = function () use ($table, $must) {
    $must("DROP TABLE IF EXISTS `{$table}`");
    $must("CREATE TABLE `{$table}` (id INT NOT NULL AUTO_INCREMENT PRIMARY KEY, name VARCHAR(50) NOT NULL) DEFAULT CHARSET=utf8mb4");
    // 0 は INSERT では入らない（sql_mode によって番号が付く）ので、あとから書き換える
    $must(sprintf(
        "INSERT INTO `{$table}` (id, name) VALUES (10, 'zero'), (1, 'one'), (5, '%s')",
        db()->escape("a'b\\c")
    ));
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
    if ($result['pre_restore'] !== '') {
        $files[] = $manager->store()->dir() . $result['pre_restore'];
    }
    return $result;
};

$initialMode = $sqlMode();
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

        $without = preg_replace('/^SET [^\n]*SQL_MODE[^\n]*\n?/m', '', $dump, -1, $removed);
        $check("[{$label}] ダンプに sql_mode の文が 2 つある", $removed, 2);

        foreach (['PHP の書き手のダンプ' => $dump, 'sql_mode の指定の無いダンプ' => $without] as $case => $sql) {
            $must("DELETE FROM `{$table}`");
            $result = $restore($sql);
            $check("[{$label}] {$case}を復元できる", [$result['ok'], $result['error']], [true, '']);
            $check("[{$label}] {$case}の復元で、中身が同じ", $rows(), $expected);
            $check("[{$label}] {$case}の復元のあと、sql_mode は元のまま", $sqlMode(), $mode);
        }

        $must("DELETE FROM `{$table}`");
        $stream = fopen($file, 'rb');
        $during = null;
        foreach (EvoSqlDump::statements($stream) as $statement) {
            $must($statement);
            $during = $during ?? $sqlMode();
        }
        fclose($stream);
        $during = explode(',', (string) $during);
        $wanted = array_merge(array_filter(explode(',', $mode)), ['NO_AUTO_VALUE_ON_ZERO']);
        sort($during);
        sort($wanted);
        $check("[{$label}] ダンプの指定は、今の sql_mode に足す", $during, $wanted);
        $check("[{$label}] ダンプの文だけを順に実行しても、中身が同じ", $rows(), $expected);
        $check("[{$label}] ダンプの文を順に実行したあと、sql_mode は元のまま", $sqlMode(), $mode);

        // sql_mode を書き換えたまま、途中の文で失敗するダンプ
        $result = $restore("SET SESSION sql_mode='NO_AUTO_VALUE_ON_ZERO';\nSELECT * FROM `{$table}_none`;\n");
        $check("[{$label}] 途中の文で失敗する", [$result['ok'], $result['failed_at'], $result['error'] !== ''], [false, 2, true]);
        $check("[{$label}] 失敗した復元のあと、sql_mode は元のまま", $sqlMode(), $mode);
    }
} finally {
    $setSqlMode($initialMode);
    db()->query("DROP TABLE IF EXISTS `{$table}`", false);
    foreach ($files as $file) {
        is_file($file) && unlink($file);
    }
}
printf("PHP %s / DB %s: %d 件が失敗\n", PHP_VERSION, db()->getVersion(), $failed);
exit($failed ? 1 : 0);
