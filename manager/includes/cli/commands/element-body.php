<?php
/**
 * Command: element:body
 * Description: 同梱の要素（スニペット・プラグイン・モジュール）の本体を、同梱のファイルと DB のどちらから実行するかを見る・切り替える。
 * 編集画面の「このサイトで手直しする」「同梱のものに戻す」と同じ（EvoElementBody::switchSource()）
 */

require_once MODX_CORE_PATH . 'element_body.class.inc.php';

$usage = implode("\n", [
    'Usage: php evo.php element:body <snippet|plugin|module> (--name=NAME | --id=ID) [--source=file|db]',
    '  Shows where the code of a bundled element runs from, or switches it.',
    '  --source=file  Run the bundled file. The code saved in the database is kept.',
    '  --source=db    Run the code saved in the database, so that it can be modified on this site.',
    '                 Fixes delivered by updates no longer apply to it.',
]);

if (in_array('--help', $args, true)) {
    cli_out($usage);
    return;
}

$type = array_shift($args);
$id = 0;
$name = '';
$source = '';
foreach ($args as $arg) {
    if (strpos($arg, '--id=') === 0) {
        $id = to_intvar(substr($arg, strlen('--id=')));
    } elseif (strpos($arg, '--name=') === 0) {
        $name = substr($arg, strlen('--name='));
    } elseif (in_array($arg, ['--source=file', '--source=db'], true)) {
        $source = substr($arg, strlen('--source='));
    } else {
        cli_usage($usage);
    }
}
if (!in_array($type, ['snippet', 'plugin', 'module'], true) || ($id > 0) === ($name !== '')) {
    cli_usage($usage);
}

$query = db()->table(EvoElementTypes::get($type)['table']);
$rows = ($id > 0 ? $query->where('id', $id) : $query->where('name', $name))->orderBy('id')->get();
if (!$rows) {
    cli_err("No such {$type}. Nothing was changed.");
    exit(1);
}
if (count($rows) > 1) {
    // 無効なプラグインの控えなど、同じ名前の行がある
    cli_err("More than one {$type} has this name. Use --id=ID: " . implode(', ', array_column($rows, 'id')));
    exit(1);
}
$row = $rows[0];

try {
    $manifest = EvoElementBody::bundledManifest($type, $row);
} catch (EvoElementManifestException $e) {
    cli_err('Cannot read the bundled files. Nothing was changed: ' . $e->getMessage());
    exit(1);
}
if (!$manifest) {
    cli_err("{$row['name']} (ID {$row['id']}) is not a bundled element. Nothing was changed.");
    exit(1);
}

if ($source !== '') {
    $changed = EvoElementBody::switchSource($type, $row, $manifest, $source);
    cli_out(($changed ? 'Switched' : 'No change') . ": {$row['name']} (ID {$row['id']}) runs from {$source}.");
    return;
}
$current = EvoElementBody::isFileRow($row) ? EvoElementBody::SOURCE_FILE : EvoElementBody::SOURCE_DB;
cli_out("{$row['name']} (ID {$row['id']}) runs from {$current}.");
