<?php
if (!isset($modx) || !evo()->isLoggedin()) {
    exit;
}
require_once MODX_CORE_PATH . 'element_category.class.inc.php';

// カテゴリー一覧（a=143）の名前の変更。format=json を付けると、画面を移らずに結果を JSON（ok・message）で返す（エレメントツリー。element-tree.js）。
// POST と CSRF トークンは manager/includes/accesscontrol.inc.php が確かめる
$asJson = get_choicevar('format', ['json'], '') === 'json';
if (!manager()->canSaveAnyElement()) {
    if ($asJson) {
        header('Content-Type: application/json; charset=UTF-8');
        echo js_value(['ok' => false, 'message' => lang('access_permission_denied')]);
        return;
    }
    alert()->setError(3);
    alert()->dumpError();
}

$id = post_intvar('id');
$name = post_textvar('category', '');
$error = $id > 0 ? EvoElementCategory::rename($id, $name) : 'category_not_found';
$message = $error === ''
    ? lang('notice_category_renamed')
    : sprintf(lang($error), manager()->normalizeElementName($name), EvoElementCategory::NAME_MAX_LENGTH);
if ($asJson) {
    header('Content-Type: application/json; charset=UTF-8');
    echo js_value(['ok' => $error === '', 'message' => $message]);
    return;
}
if ($error === '') {
    manager()->notice($message);
} else {
    manager()->noticeDialog(hsc($message), lang('category_rename'));
}
header('Location: ' . EvoFormFlow::closeUrl('category'));
