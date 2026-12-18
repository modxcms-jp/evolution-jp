<?php
if (!isset($modx) || !evo()->isLoggedin()) {
    exit;
}
require_once MODX_CORE_PATH . 'element_category.class.inc.php';

// カテゴリー一覧（a=143）の名前の変更。POST と CSRF トークンは manager/includes/accesscontrol.inc.php が確かめる
if (!manager()->canSaveAnyElement()) {
    alert()->setError(3);
    alert()->dumpError();
}

$id = post_intvar('id');
$name = post_textvar('category', '');
$error = $id > 0 ? EvoElementCategory::rename($id, $name) : 'category_not_found';
if ($error === '') {
    manager()->notice(lang('notice_category_renamed'));
} else {
    manager()->noticeDialog(
        sprintf(lang($error), hsc(manager()->normalizeElementName($name)), EvoElementCategory::NAME_MAX_LENGTH),
        lang('category_rename')
    );
}
header('Location: ' . EvoFormFlow::closeUrl('category'));
