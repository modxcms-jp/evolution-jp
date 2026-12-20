<?php
if (!isset($modx) || !evo()->isLoggedin()) {
    exit;
}

if (!evo()->hasPermission('delete_document')) {
    alert()->setError(3);
    alert()->dumpError();
}

$id = get_intvar('id');

if (!$id) {
    alert()->setError(2);
    alert()->dumpError();
}

// ゴミ箱へ移す処理は DocAPI の trashCheck()・trash()。ここは、リクエストの受け取り・権限の確かめ・キャッシュの消去・戻り先だけを持つ
evo()->loadExtension('DocAPI');

if (!manager()->isDocumentInScope($id)) {
    evo()->webAlertAndQuit(lang('access_permission_denied'), 'javascript:history.back();');
}

// 文書・リンク・子孫（サイト開始ページ・エラーページ・サイト停止中のページ）を確かめる
$check = evo()->doc->trashCheck($id);
$reason = $check['warning'] !== '' ? $check['warning'] : manager()->movedDocumentsDenial($check);
if ($reason !== '') {
    evo()->webAlertAndQuit($reason, 'javascript:history.back();');
}

$warning = evo()->doc->trash($id, $check['children']);
if ($warning !== '') {
    evo()->webAlertAndQuit($warning);
}

evo()->clearCache();
// 「元に戻す」のボタンつきで知らせる（戻す処理は a=145。assets/docs/manager-notice.md）
require_once MODX_CORE_PATH . 'document_undo.class.inc.php';
EvoDocumentUndo::noticeTrashed([$id]);
$pid = db()->getValue(db()->select('parent', '[+prefix+]site_content', 'id=' . $id));
include_once(MODX_CORE_PATH . 'controls/child_document_list_state.class.php');
if ($pid !== '0') {
    $url = ChildDocumentListState::returnUrl((int) $pid);
} else {
    $url = 'index.php?a=2&refresh=tree';
}
header("Location: {$url}");
