<?php

// 同梱の要素の更新（EvoElementInstaller::install()）が、利用者の紐付けを残すことの回帰テスト。
//   docker exec -w /var/www/html <名前>-app php .github/validation/element-upgrade-regression.php
// 検証環境のサイトの DB に、名前が element_upgrade_regression で始まるプラグイン・TV・テンプレートを作り、終わったら消す。
// 結果は 1 行に 1 件（PASS / FAIL）。失敗が 1 件でもあれば終了コード 1 を返す
if (PHP_SAPI !== 'cli') {
    exit('CLI only.');
}

define('EVO_CLI', true);
define('MODX_API_MODE', true);
require getcwd() . '/manager/includes/cli/bootstrap.php';
require_once MODX_CORE_PATH . 'element_installer.class.inc.php';

const EUR_NAME = 'element_upgrade_regression';

$failed = 0;
$check = function (string $name, $actual, $expected) use (&$failed) {
    $ok = $actual === $expected;
    $failed += $ok ? 0 : 1;
    echo ($ok ? 'PASS ' : 'FAIL ') . $name . ($ok ? '' : ' -- ' . json_encode($actual, JSON_UNESCAPED_UNICODE)) . "\n";
};

$directory = sys_get_temp_dir() . '/' . EUR_NAME . getmypid();
// 本体は install() がサイトから読むので、あるファイルと同じ場所の manifest.json にする
$path = 'assets/plugins/qm/manifest.json';
$plugin = function (string $version, array $events, array $since = []) use ($directory, $path): EvoElementManifest {
    file_put_contents("{$directory}/{$path}", json_encode([
        'schemaVersion' => 1,
        'name' => 'modxcms-jp/' . EUR_NAME,
        'type' => 'plugin',
        'elementName' => EUR_NAME,
        'version' => $version,
        'file' => 'plugin.php',
        'events' => $events,
    ] + ($since ? ['eventsSince' => $since] : [])));
    return EvoElementManifest::fromFile($path, $directory);
};
$tv = function (string $version, array $templates): EvoElementManifest {
    return EvoElementManifest::fromArray([
        'schemaVersion' => 1,
        'name' => 'modxcms-jp/' . EUR_NAME,
        'type' => 'tmplvar',
        'elementName' => EUR_NAME,
        'version' => $version,
        'inputType' => 'text',
        'upgrade' => true,
        'templateAssignments' => $templates,
    ]);
};
// 「イベント名:実行順」を名前の順に
$events = function (int $id): string {
    $rows = db()->run(
        'SELECT e.name, pe.priority FROM [+prefix+]site_plugin_events pe'
        . ' JOIN [+prefix+]system_eventnames e ON e.id = pe.evtid WHERE pe.pluginid = ? ORDER BY e.name',
        [$id]
    );
    return implode(',', array_map(static function (array $row): string {
        return "{$row['name']}:{$row['priority']}";
    }, $rows));
};
$eventId = function (string $name): int {
    return (int) db()->table('system_eventnames')->where('name', $name)->first()['id'];
};
$templates = function (int $id): string {
    $rows = db()->run(
        'SELECT t.templatename FROM [+prefix+]site_tmplvar_templates tt'
        . ' JOIN [+prefix+]site_templates t ON t.id = tt.templateid WHERE tt.tmplvarid = ? ORDER BY t.templatename',
        [$id]
    );
    return implode(',', array_column($rows, 'templatename'));
};
$clean = function () {
    foreach (db()->table('site_plugins')->where('name', EUR_NAME)->column('id') as $id) {
        db()->table('site_plugin_events')->where('pluginid', (int) $id)->delete();
    }
    db()->table('site_plugins')->where('name', EUR_NAME)->delete();
    foreach (db()->table('site_tmplvars')->where('name', EUR_NAME)->column('id') as $id) {
        db()->table('site_tmplvar_templates')->where('tmplvarid', (int) $id)->delete();
    }
    db()->table('site_tmplvars')->where('name', EUR_NAME)->delete();
    db()->table('site_templates')->whereIn('templatename', [EUR_NAME . '_a', EUR_NAME . '_b'])->delete();
};

mkdir(dirname("{$directory}/{$path}"), 0777, true);
file_put_contents(dirname("{$directory}/{$path}") . '/plugin.php', "<?php\nreturn;\n");
$clean();
try {
    $installer = new EvoElementInstaller();

    $id = $installer->install($plugin('1.0.0', ['OnWebPageInit', 'OnParseDocument']))['id'];
    $check('新しいプラグインは events のすべてに紐付く', $events($id), 'OnParseDocument:0,OnWebPageInit:0');

    // 利用者が OnParseDocument を外し、OnDocFormSave を足して、実行順を変えた
    db()->table('site_plugin_events')->where('pluginid', $id)->where('evtid', $eventId('OnParseDocument'))->delete();
    db()->table('site_plugin_events')->where('pluginid', $id)->update(['priority' => 3]);
    db()->table('site_plugin_events')->insert(['pluginid' => $id, 'evtid' => $eventId('OnDocFormSave'), 'priority' => 7]);

    $second = $plugin('1.1.0', ['OnWebPageInit', 'OnParseDocument', 'OnWebPagePrerender'], ['OnWebPagePrerender' => '1.1.0']);
    $check('更新は同じ行に行う', $installer->install($second), ['status' => 'upgraded', 'id' => $id]);
    $check('更新は利用者の紐付けと実行順を残し、増えたイベントだけを足す', $events($id), 'OnDocFormSave:7,OnWebPageInit:3,OnWebPagePrerender:0');

    // 増えたイベントも外した。次の更新では、前の更新で足したイベントを足し直さない
    db()->table('site_plugin_events')->where('pluginid', $id)->where('evtid', $eventId('OnWebPagePrerender'))->delete();
    $installer->install($plugin('1.2.0', ['OnWebPageInit', 'OnParseDocument', 'OnWebPagePrerender'], ['OnWebPagePrerender' => '1.1.0']));
    $check('増えたあとに外したイベントは戻らない', $events($id), 'OnDocFormSave:7,OnWebPageInit:3');

    db()->table('site_templates')->insert(['templatename' => EUR_NAME . '_a', 'content' => '']);
    db()->table('site_templates')->insert(['templatename' => EUR_NAME . '_b', 'content' => '']);
    $id = $installer->install($tv('1.0.0', [EUR_NAME . '_a']))['id'];
    $check('新しい TV は templateAssignments に紐付く', $templates($id), EUR_NAME . '_a');
    $templateB = (int) db()->table('site_templates')->where('templatename', EUR_NAME . '_b')->first()['id'];
    db()->table('site_tmplvar_templates')->where('tmplvarid', $id)->update(['templateid' => $templateB]);
    $check('TV の更新は同じ行に行う', $installer->install($tv('1.1.0', [EUR_NAME . '_a'])), ['status' => 'upgraded', 'id' => $id]);
    $check('TV の更新は利用者のテンプレートの割り当てを残す', $templates($id), EUR_NAME . '_b');
} finally {
    $clean();
    unlink("{$directory}/{$path}");
    unlink(dirname("{$directory}/{$path}") . '/plugin.php');
    foreach (['/assets/plugins/qm', '/assets/plugins', '/assets', ''] as $dir) {
        rmdir($directory . $dir);
    }
}
exit($failed ? 1 : 0);
