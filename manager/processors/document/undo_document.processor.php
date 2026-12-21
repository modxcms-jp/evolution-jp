<?php
// リソースの移動・削除を元に戻す（a=145）。知らせ（トースト）の「元に戻す」から POST で来る。
// GET: token（操作のときにセッションへ控えた番号。1 回だけ使える）、一覧の page・orderby・q（戻り先に引き継ぐ）。
// 何を戻すかは控えから読み、リクエストからは受け取らない。戻す処理と確かめは EvoDocumentUndo（document_undo.class.inc.php）。
// format=json のときは、画面を移らずに結果を JSON で返す（ツリーのドラッグでの移動・並べ替え。resource-tree.js の undoTreePlacement()）
if (!isset($modx) || !evo()->isLoggedin()) {
    exit;
}

require_once MODX_CORE_PATH . 'document_undo.class.inc.php';
include_once MODX_CORE_PATH . 'controls/child_document_list_state.class.php';

$asJson = get_choicevar('format', ['json'], '') === 'json';

// 戻せなかったときは、移った先の画面のダイアログで知らせる（値は文字として表示する）
$token = get_strvar('token');
$entry = EvoDocumentUndo::take($token);
if (!$entry) {
    if ($asJson) {
        undoDocumentJson(false, lang('notice_undo_expired'));
        return;
    }
    manager()->noticeDialog(hsc(lang('notice_undo_expired')), lang('notice_undo_failed_title'));
    header('Location: index.php?a=2&refresh=tree');
    return;
}
if (!EvoDocumentUndo::permitted($entry)) {
    if ($asJson) {
        undoDocumentJson(false, lang('access_permission_denied'));
        return;
    }
    alert()->setError(3);
    alert()->dumpError();
}

$result = EvoDocumentUndo::undo($entry);

EvoDocumentUndo::writeLog($entry, $result['docs']);

if ($asJson) {
    if ($result['changed']) {
        // 続けて 2 回動かしたときの古いほうなど。新しいほうを戻したあとで、もう一度押せるように、控えとボタンを残す
        EvoDocumentUndo::putBack($token, $entry);
        undoDocumentJson(false, $result['error'], ['retry' => true]);
        return;
    }
    $undone = $result['error'] === '';
    undoDocumentJson(
        $undone,
        $undone ? lang('notice_undone') : $result['error'],
        EvoDocumentUndo::placement(
            (int)array_key_first($entry['docs']),
            (int)($entry['to'] ?? $result['parent']),
            $result['parent'],
            $entry['shift'] ?? []
        )
    );
    return;
}

if ($result['error'] !== '') {
    // 理由の中の改行は、EvoDialog が <br> にする
    manager()->noticeDialog(hsc($result['error']), lang('notice_undo_failed_title'));
} else {
    manager()->notice(lang('notice_undone'));
}
// 戻り先は、戻せたときも戻せなかったときも、操作の前の親の一覧（ルートの文書はダッシュボード。ゴミ箱から戻す a=63 と同じ）
if ($result['parent']) {
    header('Location: ' . ChildDocumentListState::returnUrl($result['parent']));
} else {
    header('Location: index.php?a=2&refresh=tree');
}

/**
 * 結果を JSON で返す。形は a=146（place_document.processor.php）と同じで、戻せなかったときは見出し（title）も付ける。
 * 戻せなかったときは、ほかの操作で変わっていることがあるので、ツリーを取り直させる（reload）。
 * retry: true なら、番号をあとでもう一度使える
 */
function undoDocumentJson(bool $ok, string $message, array $extra = []): void
{
    header('Content-Type: application/json; charset=UTF-8');
    echo js_value(
        ['ok' => $ok, 'message' => $message]
        + ($ok ? [] : ['title' => lang('notice_undo_failed_title'), 'reload' => true])
        + $extra
    );
}
