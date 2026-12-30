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

$definition = EvoElementTypes::get($type);
$table = "[+prefix+]{$definition['table']}";
$field = $definition['manifest']['body_field'];
$row = db()->getRow(db()->select('*', $table, where('id', '=', (int) $id)));
if (!$row || (string) ($row['manifest_path'] ?? '') === '') {
    alert()->setError(2);
    alert()->dumpError();
}

$editUrl = EvoFormFlow::url(['a' => EvoFormFlow::screen($type, 'edit'), 'id' => $id]);
try {
    $manifest = EvoElementProperties::manifest((string) $row['manifest_path']);
    if ($manifest->type() !== $type || !EvoElementBody::isBundled($manifest)) {
        alert()->setError(2);
        alert()->dumpError();
    }
    $current = $manifest->body();
    // 今の列が過去のバージョンの同梱の本体なら、今の同梱の本体から手直しを始める。違えば、列の本体を続けて使う
    // （今の同梱の本体と同じ動きの列は、サイトで足したコメントを消さないように残す）
    $useCurrent = $source === EvoElementBody::SOURCE_DB
        && EvoElementBody::isFileRow($row)
        && EvoElementBody::state($manifest, (string) ($row[$field] ?? '')) === EvoElementBody::PAST;
} catch (EvoElementManifestException $e) {
    evo()->logEvent(0, 3, $e->getMessage(), 'Element body');
    manager()->noticeDialog(hsc(lang('element_body_unreadable')), lang('element_body_label'));
    header('Location: ' . $editUrl);
    return;
}

sessionv('*itemname', $row['name']);
// 二度押しなど、すでに切り替え先のときは何も変えない
if (($source === EvoElementBody::SOURCE_FILE) !== EvoElementBody::isFileRow($row)) {
    $fields = ['body_source' => $source] + EvoElementTypes::stampFields($type, false);
    if ($type === 'module') {
        $fields['editedon'] = (int) request_time();
    }
    if ($useCurrent) {
        $fields[$field] = $current;
    }
    db()->update(db()->escape($fields), $table, where('id', '=', (int) $id));
    evo()->logEvent(0, 1, "Switched the code of {$type} '{$row['name']}' to {$source}", 'Element body', [
        'type' => $type,
        'id' => $id,
        'source' => $source,
    ]);
    evo()->clearCache();
    manager()->notice(lang($source === EvoElementBody::SOURCE_DB ? 'notice_element_body_db' : 'notice_element_body_file'));
}

header('Location: ' . $editUrl);
