<?php
if (!isset($modx) || !evo()->isLoggedin()) {
    exit;
}

$type = EvoElementTypes::typeByAction('duplicate', manager()->action);
$def = EvoElementTypes::get($type);
if (!$def) {
    exit;
}

if (!evo()->hasPermission($def['permissions']['duplicate'])) {
    alert()->setError(3);
    alert()->dumpError();
}

$id = get_intvar('id');
if (!$id) {
    alert()->setError(2);
    alert()->dumpError();
}

$newId = manager()->duplicateElement($type, $id);
if ($newId === 0) {
    alert()->setError(7);
    alert()->dumpError();
}
if (!$newId) {
    exit(
        "A database error occured while trying to duplicate {$def['label']}: <br /><br />"
        . hsc(db()->getLastError())
    );
}

// エレメントツリーの行のメニューからは、画面を移らずに、できた要素の id を返す（element-tree.js）
if (get_choicevar('format', ['json'], '') === 'json') {
    header('Content-Type: application/json; charset=UTF-8');
    echo js_value(['ok' => true, 'message' => lang('notice_duplicated'), 'id' => (int) $newId]);
    return;
}

// 一覧の行のメニューからは、一覧に残って知らせる。編集画面からは、できた要素の編集画面へ移る
if (get_choicevar('return', ['list'], '') === 'list' && isset($def['list'])) {
    require_once MODX_CORE_PATH . 'element_list.class.inc.php';
    manager()->notice(lang('notice_duplicated'));
    header('Location: ' . EvoElementList::returnUrl($type));
    return;
}

header('Location: ' . EvoElementTypes::duplicatedUrl($type, $newId));
