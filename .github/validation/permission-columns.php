<?php

// ロールの権限の列を足すマイグレーションの回帰テスト。
//   docker exec -w /var/www/html <名前>-app php .github/validation/permission-columns.php
// 接頭辞 pctest_ の表を作って確かめ、終わったら消す（サイトの表には触れない）。結果は 1 行に 1 件（PASS / FAIL）。
// 失敗が 1 件でもあれば終了コード 1 を返す
if (PHP_SAPI !== 'cli') {
    exit('CLI only.');
}

define('EVO_CLI', true);
define('MODX_API_MODE', true);
require getcwd() . '/manager/includes/cli/bootstrap.php';
require_once MODX_CORE_PATH . 'migration_helper.class.inc.php';

/** $stopAt 番目の SQL の前で止まる補助（中断の再現） */
final class PermissionColumnsHelper extends EvoMigrationHelper
{
    public $count = 0;
    private $stopAt;

    public function __construct(int $stopAt = 0)
    {
        $this->stopAt = $stopAt;
    }

    public function exec($sql, $summary = null)
    {
        if (++$this->count === $this->stopAt) {
            throw new EvoMigrationException('stopped by the test');
        }
        return parent::exec($sql, $summary);
    }

    public function log($message, array $context = [], $type = 1): void
    {
    }
}

$sitePrefix = db()->config['table_prefix'];
db()->config['table_prefix'] = 'pctest_';
$m = new EvoMigrationHelper();
$table = $m->table('user_roles');
$migrations = array_map(static function ($name) {
    return require MODX_CORE_PATH . "migrations/{$name}.php";
}, ['20261121_180000_add_file_upload_permission', '20261228_190000_add_file_edit_permission', '20261230_120000_add_api_tokens']);
$migrate = static function (EvoMigrationHelper $helper) use ($migrations) {
    foreach ($migrations as $migration) {
        $migration($helper);
    }
};
$create = static function () use ($m, $table) {
    $m->exec("DROP TABLE IF EXISTS {$table}");
    $m->exec("CREATE TABLE {$table} (id int NOT NULL PRIMARY KEY, file_manager int(1) NOT NULL DEFAULT '0', save_password int(1) NOT NULL DEFAULT '0',"
        . ' access_permissions int(1) NOT NULL, web_access_permissions int(1) NOT NULL, change_password int(1) NOT NULL) ENGINE=InnoDB');
    $m->exec("INSERT INTO {$table} (id, access_permissions, web_access_permissions, change_password) VALUES (1, 1, 1, 1), (2, 0, 0, 0), (3, 1, 1, 0)");
};
$dump = static function () use ($m, $table): array {
    return [$m->rows("SHOW CREATE TABLE {$table}"), $m->rows("SELECT * FROM {$table} ORDER BY id")];
};

$failed = 0;
$check = static function (string $name, $actual, $expected) use (&$failed) {
    $ok = $actual === $expected;
    $failed += $ok ? 0 : 1;
    echo ($ok ? 'PASS ' : 'FAIL ') . $name . ($ok ? '' : ' -- ' . json_encode($actual, JSON_UNESCAPED_UNICODE)) . "\n";
};

try {
    $create();
    $migrate($m);
    $complete = $dump();
    $check('ファイルの権限は全ロールに、API トークンの発行は管理者にだけ入る', array_map(static function ($row) {
        return $row['file_upload'] . $row['file_edit'] . $row['issue_api_token'];
    }, $complete[1]), ['111', '110', '110']);

    $different = [];
    for ($stopAt = 1; ; $stopAt++) {
        $create();
        try {
            $migrate(new PermissionColumnsHelper($stopAt));
            break;
        } catch (EvoMigrationException $e) {
            if ($e->getMessage() !== 'stopped by the test') {
                throw $e;
            }
        }
        $migrate($m);
        if ($dump() !== $complete) {
            $different[] = $stopAt;
        }
    }
    $check('どの SQL の前で止まっても、流し直すと同じ結果になる（' . ($stopAt - 1) . ' か所）', [$different, $stopAt > 3], [[], true]);

    $m->exec("UPDATE {$table} SET file_upload=0, file_edit=0, issue_api_token=0");
    $removed = $dump();
    $migrate($m);
    $check('外した権限は、流し直しても戻らない', $dump() === $removed, true);
} finally {
    $m->exec("DROP TABLE IF EXISTS {$table}");
    db()->config['table_prefix'] = $sitePrefix;
}
exit($failed ? 1 : 0);
