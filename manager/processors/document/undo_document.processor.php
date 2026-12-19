<?php
// リソースの移動・削除を元に戻す（a=145）。知らせ（トースト）の「元に戻す」から POST で来る。
// GET: token（操作のときにセッションへ控えた番号。1 回だけ使える）、一覧の page・orderby・q（戻り先に引き継ぐ）。
// 何を戻すかは控えから読み、リクエストからは受け取らない。戻す処理と確かめは EvoDocumentUndo（document_undo.class.inc.php）
if (!isset($modx) || !evo()->isLoggedin()) {
    exit;
}

require_once MODX_CORE_PATH . 'document_undo.class.inc.php';
include_once MODX_CORE_PATH . 'controls/child_document_list_state.class.php';

// 戻せなかったときは、移った先の画面のダイアログで知らせる（値は文字として表示する）
$entry = EvoDocumentUndo::take(get_strvar('token'));
if (!$entry) {
    manager()->noticeDialog(hsc(lang('undo_expired')), lang('undo_failed_title'));
    header('Location: index.php?a=2&refresh=tree');
    return;
}
if (!EvoDocumentUndo::permitted($entry)) {
    alert()->setError(3);
    alert()->dumpError();
}

$result = EvoDocumentUndo::undo($entry);

EvoDocumentUndo::writeLog($entry, $result['docs']);

if ($result['error'] !== '') {
    manager()->noticeDialog(hsc($result['error']), lang('undo_failed_title'));
} else {
    manager()->notice(lang('notice_undone'));
}
// 戻り先は、ゴミ箱から戻す操作（a=63）と同じ（親の一覧。ルートの文書はダッシュボード）
if ($result['parent']) {
    header('Location: ' . ChildDocumentListState::returnUrl($result['parent']));
} else {
    header('Location: index.php?a=2&refresh=tree');
}
