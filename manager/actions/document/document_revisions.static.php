<?php
// 変更履歴のタブ（revision-history.js）へ返す中身（a=154）。rev が無ければ一覧の HTML、あればその記録の比較の JSON。
// 決まりは assets/docs/revisions.md の「画面」
if (!isset($modx) || !evo()->isLoggedin()) {
    exit;
}
require_once MODX_CORE_PATH . 'document_revision_view.class.inc.php';

$id = get_intvar('id');
$rev = get_intvar('rev');
if (!manager()->canOpenDocumentEditor($id)) {
    http_response_code(403);
    exit(hsc(lang('error_no_privileges')));
}

if (!$rev) {
    exit(EvoDocumentRevisionView::listHtml($id));
}

$comparison = EvoDocumentRevisionView::comparison($id, $rev, get_strvar('with'));
if ($comparison === null) {
    http_response_code(404);
    exit(hsc(lang('revision_not_found')));
}
header('Content-Type: application/json; charset=UTF-8');
exit(js_value($comparison));
