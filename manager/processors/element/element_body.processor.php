<?php
if (!isset($modx) || !evo()->isLoggedin()) {
    exit;
}
require_once MODX_CORE_PATH . 'element_body.class.inc.php';

// 同梱の要素の本体を、同梱のファイルと DB の列のどちらから実行するかを切り替える。
// 種類・id・切り替え先は URL のクエリで受ける（EvoCsrf.post() は本文にトークンだけを送る）
$type = get_choicevar('element_type', ['snippet', 'plugin', 'module'], '');
$source = get_choicevar('source', [EvoElementBody::SOURCE_FILE, EvoElementBody::SOURCE_DB], '');
$id = get_intvar('id');
if ($type === '' || $source === '' || !$id) {
    alert()->setError(2);
    alert()->dumpError();
}

// 保存と同じ権限。入口の権限の表（ROUTE_OPERATIONS）には載せていないので、ここで必ず確かめる
if (!manager()->canSaveElement($type, 'edit')) {
    alert()->setError(3);
    alert()->dumpError();
}

$row = db()->table(EvoElementTypes::get($type)['table'])->where('id', $id)->first();
if (!$row) {
    alert()->setError(2);
    alert()->dumpError();
}

$editUrl = EvoFormFlow::url(['a' => EvoFormFlow::screen($type, 'edit'), 'id' => $id]);
try {
    $manifest = EvoElementBody::bundledManifest($type, $row);
} catch (EvoElementManifestException $e) {
    evo()->logEvent(0, 3, $e->getMessage(), 'Element body');
    manager()->noticeDialog(hsc(lang('element_body_unreadable')), lang('element_body_label'));
    header('Location: ' . $editUrl);
    return;
}
if (!$manifest) {
    alert()->setError(2);
    alert()->dumpError();
}

sessionv('*itemname', $row['name']);
// 二度押しなど、すでに切り替え先のときは知らせも出さない
if (EvoElementBody::switchSource($type, $row, $manifest, $source)) {
    manager()->notice(lang($source === EvoElementBody::SOURCE_DB ? 'notice_element_body_db' : 'notice_element_body_file'));
}

header('Location: ' . $editUrl);
