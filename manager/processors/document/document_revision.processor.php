<?php
// 変更履歴のタブ（revision-history.js）から、過去の内容へ戻す・履歴を消す（a=154）。
// POST: op=restore・id・rev・fields[]（戻す項目）・hash（比較の JSON の hash）。op=delete・id・rev（省くと過去の履歴をすべて）
// 結果は JSON の ok・message（削除では残りの件数 remaining も）。復元したときは url（編集画面。知らせは manager()->notice() で次の画面に出す）。断ったときも HTTP 200
if (!isset($modx) || !evo()->isLoggedin()) {
    exit;
}
require_once MODX_CORE_PATH . 'document_revision_view.class.inc.php';
include_once MODX_CORE_PATH . 'controls/resource_tree.class.php';
include_once MODX_CORE_PATH . 'log.class.inc.php';

// 文書のイベントのプラグインは、保存する文書の ID をグローバルの $id から読むことがある（編集画面の保存と同じ）
$id = post_intvar('id');
$rev = post_intvar('rev');

header('Content-Type: application/json; charset=UTF-8');
echo js_value(post_strvar('op') === 'restore' ? restoreRevision($id, $rev) : deleteRevisions($id, $rev));

function restoreRevision(int $id, int $rev): array
{
    if (!manager()->canOpenDocumentEditor($id) || !manager()->canChangeDocumentContent($id)) {
        return revisionDenied(lang('access_permission_denied'));
    }
    manager()->remove_locks(27);
    $locks = manager()->editLocks(27, [$id]);
    if ($locks) {
        return revisionDenied(sprintf(lang('revision_restore_locked'), $locks[$id]));
    }
    // その文書の記録かどうかと、今の利用者が変えられる項目かどうかを確かめる
    $comparison = EvoDocumentRevisionView::comparison($id, $rev, 'restore');
    if ($comparison === null) {
        return revisionDenied(lang('revision_not_found'));
    }
    $restorable = array_column(array_filter($comparison['items'], static function (array $item) {
        return $item['restorable'];
    }), 'key');
    $treeBefore = ResourceTree::nodeState($id);
    $reason = EvoDocumentRevision::restore(
        $rev,
        array_values(array_intersect($restorable, (array)postv('fields', []))),
        post_strvar('hash'),
        (int)evo()->getLoginUserID()
    );
    if ($reason) {
        return revisionDenied($reason['message']);
    }
    $title = db()->table('site_content')->where('id', $id)->value('pagetitle');
    (new logHandler)->initAndWriteLog('Restored a resource revision', '', '', 154, (string)$id, $title);
    manager()->notice(lang('revision_restored'));
    return ['ok' => true, 'message' => '', 'url' => EvoFormFlow::url([
        'a' => EvoFormFlow::screen('document', 'edit'),
        'id' => $id,
        'after_save' => 'stay',
    ] + (ResourceTree::nodeState($id) !== $treeBefore ? ['refresh' => 'tree'] : []))];
}

function deleteRevisions(int $id, int $rev): array
{
    if (!EvoDocumentRevisionView::canDelete($id)) {
        return revisionDenied(lang('access_permission_denied'));
    }
    $count = EvoDocumentRevision::delete($id, $rev);
    if (!$count) {
        return revisionDenied(lang('revision_nothing_deleted'));
    }
    (new logHandler)->initAndWriteLog("Deleted {$count} resource revision(s)", '', '', 154, (string)$id);
    return ['ok' => true, 'message' => sprintf(lang('revision_deleted'), $count), 'remaining' => count(EvoRevisionStore::all(EvoDocumentRevision::TYPE, $id))];
}

function revisionDenied(string $message): array
{
    return ['ok' => false, 'message' => $message];
}
