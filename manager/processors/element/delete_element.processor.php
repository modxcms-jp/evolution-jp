<?php
if (!isset($modx) || !evo()->isLoggedin()) {
    exit;
}

require_once MODX_CORE_PATH . 'element_list.class.inc.php';
require_once MODX_CORE_PATH . 'element_trash_list.class.inc.php';

$type = EvoElementTypes::typeByAction('delete', manager()->action);
$def = EvoElementTypes::get($type);
if (!$def) {
    exit;
}

if (!evo()->hasPermission($def['permissions']['delete'])) {
    alert()->setError(3);
    alert()->dumpError();
}

$id = get_intvar('id');
if (!$id) {
    alert()->setError(2);
    alert()->dumpError();
}

// ほかの利用者が編集画面を開いているエレメントは消さない（編集画面を開くときの守り。openElementForm()）。自分の行は除かれる
$username = manager()->editLockedBy(EvoFormFlow::screen($type, 'edit'), $id);
if ($username !== '') {
    alert()->setError(5, sprintf(lang('lock_msg'), $username, lang($def['title'])));
    alert()->dumpError();
}

$trashId = 0;
if (!manager()->deleteElement($type, $id, $trashId)) {
    exit("Something went wrong while trying to delete the {$def['label']}...");
}

evo()->clearCache();
if ($trashId) {
    EvoElementTrashList::noticeDeleted($type, 1, [$trashId]);
}
header('Location: ' . EvoElementList::returnUrl($type));
