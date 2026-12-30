<?php

// 下書きの表を site_revision から site_drafts に変えるマイグレーションの回帰テスト。
//   docker exec -w /var/www/html <名前>-app php .github/validation/draft-migration.php
// 接頭辞 dmtest_ の表を作って確かめ、終わったら消す（サイトの表には触れない）。結果は 1 行に 1 件（PASS / FAIL）。
// 失敗が 1 件でもあれば終了コード 1 を返す
if (PHP_SAPI !== 'cli') {
    exit('CLI only.');
}

define('EVO_CLI', true);
define('MODX_API_MODE', true);
require getcwd() . '/manager/includes/cli/bootstrap.php';
require_once MODX_CORE_PATH . 'migration_helper.class.inc.php';

const DM_PREFIX = 'dmtest_';
// 1.0.16J から 1.4.0-beta.2 までの定義
const DM_OLD_TABLE = "CREATE TABLE %s (
    `internalKey` int(10) NOT NULL AUTO_INCREMENT,
    `element` varchar(32) NOT NULL DEFAULT 'resource' COMMENT 'resource, template, chunk, snippet, plugin, module',
    `elmid` int(10) NOT NULL DEFAULT '0' COMMENT 'Resource ID',
    `version` int(10) NOT NULL DEFAULT '0',
    `status` varchar(20) NOT NULL DEFAULT 'inherit' COMMENT 'inherit,pending,draft,auto-draft,standby,private',
    `description` varchar(255) NOT NULL DEFAULT '',
    `content` mediumtext,
    `editedon` int(20) NOT NULL DEFAULT '0',
    `editedby` int(10) NOT NULL DEFAULT '0',
    `submittedon` int(20) NOT NULL DEFAULT '0',
    `submittedby` int(10) NOT NULL DEFAULT '0',
    `approvedon` int(20) NOT NULL DEFAULT '0',
    `approvedby` int(10) NOT NULL DEFAULT '0',
    `pub_date` int(20) NOT NULL DEFAULT '0',
    `checksum` varchar(50) NOT NULL DEFAULT '0',
    PRIMARY KEY (`internalKey`),
    UNIQUE KEY `idx_revision` (`element`, `elmid`, `version`),
    KEY `status` (`status`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE utf8mb4_general_ci COMMENT='Contains revision data.'";

/** $stopAt 番目の SQL の前で止まる補助（中断の再現） */
final class DraftMigrationHelper extends EvoMigrationHelper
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
$siteDefinition = db()->run('SHOW CREATE TABLE [+prefix+]site_drafts')[0]['Create Table'];
db()->config['table_prefix'] = DM_PREFIX;
$migration = require MODX_CORE_PATH . 'migrations/20261230_200000_convert_site_revision_to_site_drafts.php';
$m = new EvoMigrationHelper();

$tables = function () use ($m): array {
    return array_column($m->rows(sprintf(
        "SELECT TABLE_NAME AS name FROM INFORMATION_SCHEMA.TABLES WHERE TABLE_SCHEMA=DATABASE() AND LEFT(TABLE_NAME, %d)='%s' ORDER BY TABLE_NAME",
        strlen(DM_PREFIX),
        DM_PREFIX
    )), 'name');
};
$clear = function () use ($m, $tables) {
    foreach ($tables() as $name) {
        $m->exec("DROP TABLE `{$name}`");
    }
};
$dump = function () use ($m, $tables): array {
    $dump = [];
    foreach ($tables() as $name) {
        $dump[substr($name, strlen(DM_PREFIX))] = $m->rows("SELECT * FROM `{$name}` ORDER BY 1");
    }
    return $dump;
};
$insert = function (string $table, array $row) use ($m) {
    db()->run(
        sprintf('INSERT INTO %s (%s) VALUES (%s)', $m->table($table), implode(', ', array_keys($row)), implode(', ', array_fill(0, count($row), '?'))),
        array_values($row)
    );
};
$oldTable = function (string $table = 'site_revision') use ($m) {
    $m->exec(sprintf(DM_OLD_TABLE, $m->table($table)));
};
$newTable = function () use ($m, $siteDefinition, $sitePrefix) {
    $m->exec(str_replace("CREATE TABLE `{$sitePrefix}site_drafts`", 'CREATE TABLE ' . $m->table('site_drafts'), $siteDefinition));
};
$body = serialize(['pagetitle' => '題名😀', 'content' => "本文 'a' \\ \"b\""]);
$fill = function () use ($insert, $body) {
    $draft = ['content' => $body, 'editedon' => 1700000000, 'editedby' => 7, 'checksum' => 'abcd1234'];
    $rows = [
        ['elmid' => 11, 'status' => 'draft'],
        ['elmid' => 12, 'status' => 'draft', 'pub_date' => 1800000000],
        ['elmid' => 13, 'status' => 'standby', 'pub_date' => 1900000000],
        ['elmid' => 14, 'status' => 'standby'],
        ['elmid' => 15, 'status' => 'draft', 'pub_date' => 1600000000, 'description' => 'adopt_failed:deleted'],
        ['elmid' => 16, 'status' => 'draft', 'pub_date' => 1600000001, 'description' => 'adopt_failed:too_long:pagetitle'],
        ['elmid' => 17, 'status' => 'draft', 'content' => null],
        ['elmid' => 18, 'status' => 'inherit'],
        ['elmid' => 11, 'status' => 'inherit', 'version' => 1],
        ['elmid' => 11, 'status' => 'draft', 'element' => 'chunk'],
        ['elmid' => 19, 'status' => 'standby', 'pub_date' => 1900000001, 'submittedon' => 5, 'submittedby' => 3],
        ['elmid' => 20, 'status' => 'draft', 'description' => 'memo'],
    ];
    foreach ($rows as $row) {
        $insert('site_revision', $row + $draft);
    }
};

$failed = 0;
$check = function (string $name, $actual, $expected) use (&$failed) {
    $ok = $actual === $expected;
    $failed += $ok ? 0 : 1;
    echo ($ok ? 'PASS ' : 'FAIL ') . $name . ($ok ? '' : ' -- ' . json_encode($actual, JSON_UNESCAPED_UNICODE)) . "\n";
};
$summary = function (string $table = 'site_drafts') use ($m): array {
    return array_map(function ($row) {
        return implode('|', [$row['docid'], $row['status'], $row['pub_date'], $row['failure_code'], $row['failure_field']]);
    }, $m->rows("SELECT * FROM {$m->table($table)} ORDER BY docid"));
};

try {
    $clear();
    $migration($m);
    $check('前の表が無ければ何もしない', $tables(), []);

    $oldTable();
    $fill();
    $before = $m->rows("SELECT * FROM {$m->table('site_revision')} ORDER BY internalKey");
    $migration($m);
    $check('状態・日時・失敗の理由が移る', $summary(), [
        '11|draft|0||', '12|draft|1800000000||', '13|scheduled|1900000000||', '14|draft|0||', '15|failed|1600000000|deleted|',
        '16|failed|1600000001|too_long|pagetitle', '17|draft|0||', '18|draft|0||', '19|scheduled|1900000001||', '20|draft|0||',
    ]);
    $rows = $m->rows("SELECT * FROM {$m->table('site_drafts')} ORDER BY docid");
    $check('中身と、最後に保存した日時・利用者は変わらない（NULL は空文字）', array_map(function ($row) use ($body) {
        return [$row['docid'], $row['content'] === $body, $row['editedon'], $row['editedby']];
    }, $rows), array_map(function ($row) {
        return [$row['docid'], $row['docid'] !== '17', '1700000000', '7'];
    }, $rows));
    $check('入らない行は、元の形のまま別の表に残る', $m->rows("SELECT * FROM {$m->table('site_revision_old')} ORDER BY internalKey"), array_slice($before, 8));
    $check('前の表は残らない', array_keys($dump()), ['site_drafts', 'site_revision_old']);

    $converted = $m->rows('SHOW CREATE TABLE ' . $m->table('site_drafts'))[0]['Create Table'];
    $clear();
    $newTable();
    // 文字セットと照合順序は、サイトの表の作り方で変わるので比べない
    $shape = function (string $definition): string {
        return preg_replace('/ (?:CHARACTER SET|COLLATE) \w+|\) ENGINE=.*?(?= COMMENT=)/s', '', $definition);
    };
    $check('表の形が新規インストールと同じになる', $shape($converted), $shape($m->rows('SHOW CREATE TABLE ' . $m->table('site_drafts'))[0]['Create Table']));

    $clear();
    $oldTable();
    $insert('site_revision', ['elmid' => 11, 'status' => 'draft', 'content' => $body]);
    $newTable();
    $migration($m);
    $check('残す行が無ければ表を増やさず、空の新しい表は置き換える', [array_keys($dump()), $summary()], [['site_drafts'], ['11|draft|0||']]);

    // 新しい表に行があり、前に残した表もある
    $both = function () use ($clear, $oldTable, $newTable, $fill, $insert, $body) {
        $clear();
        $oldTable();
        $fill();
        $newTable();
        $insert('site_drafts', ['docid' => 13, 'status' => 'scheduled', 'content' => $body, 'pub_date' => 1700000001]);
        $oldTable('site_revision_old');
        $insert('site_revision_old', ['elmid' => 99, 'status' => 'inherit', 'content' => $body]);
    };
    $both();
    $keptBefore = $m->rows("SELECT * FROM {$m->table('site_revision_old')}");
    $migration($m);
    $complete = $dump();
    $check('両方の表があれば前の表を正とし、新しい表の行は別の表に残る', [$summary()[2], $summary('site_drafts_old')], ['13|scheduled|1900000000||', ['13|scheduled|1700000001||']]);
    $check('前に残した表は変えず、番号を付けた表に残す', [$complete['site_revision_old'] === $keptBefore, count($complete['site_revision_old2'])], [true, 4]);
    $migration($m);
    $check('もう一度流しても変わらない', $dump() === $complete, true);

    // 1 文ごとに止めて、最初から流し直す
    $different = [];
    for ($stopAt = 1; ; $stopAt++) {
        $both();
        $helper = new DraftMigrationHelper($stopAt);
        try {
            $migration($helper);
            break;
        } catch (EvoMigrationException $e) {
            if ($e->getMessage() !== 'stopped by the test') {
                throw $e;
            }
        }
        $migration($m);
        if ($dump() !== $complete) {
            $different[] = $stopAt;
        }
    }
    $check('どの SQL の前で止まっても、流し直すと同じ結果になる（' . ($stopAt - 1) . ' か所）', [$different, $stopAt > 10], [[], true]);
} finally {
    $clear();
    db()->config['table_prefix'] = $sitePrefix;
}
exit($failed ? 1 : 0);
