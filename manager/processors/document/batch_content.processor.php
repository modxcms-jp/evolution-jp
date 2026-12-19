<?php
// 一覧（a=120）でチェックしたリソースの一括の削除・公開・非公開（a=121）
// POST: batch[]（リソースの ID）、parent（一覧のリソースの ID。戻り先）。操作の種類 op（delete・publish・unpublish）は、
// 送り先の URL（一覧のボタンの formaction）のクエリで受ける。一覧の page・orderby・q も同じクエリで引き継ぐ
if (!isset($modx) || !evo()->isLoggedin()) {
    exit;
}

$op = get_choicevar('op', ['delete', 'publish', 'unpublish'], '');
if ($op === '') {
    alert()->setError(2);
    alert()->dumpError();
}
if ($op === 'delete') {
    $permitted = evo()->hasPermission('delete_document');
} else {
    $permitted = evo()->hasPermission('save_document') && evo()->hasPermission('publish_document');
}
if (!$permitted) {
    alert()->setError(3);
    alert()->dumpError();
}

include_once(MODX_CORE_PATH . 'controls/list_selection.class.php');
// 一部だけを操作しないよう、1 つでも整数として読めなければ全体を止める（空の配列で返る）
$ids = EvoListSelection::postedIds('batch[]');
if (!$ids) {
    alert()->setError(2);
    alert()->dumpError();
}

include_once(MODX_CORE_PATH . 'controls/child_document_list_state.class.php');
// 状態を変える処理は DocAPI（trashCheck()・trash()・publish()・unpublish()）。ここは、リクエストの受け取り・権限の確かめ・戻り先だけを持つ
evo()->loadExtension('DocAPI');

$returnUrl = ChildDocumentListState::returnUrl(post_uintvar('parent', 0));

// 先に全件を確かめる。1 件でも操作できなければ、何も変えずに文書の ID と理由を示して止める
$problems = [];
$children = [];
foreach ($ids as $docid) {
    $title = db()->getValue(db()->select('pagetitle', '[+prefix+]site_content', 'id=' . $docid));
    // 存在しない文書と操作できない文書は、タイトルを示さず ID と権限が無いことだけを示す
    if ($title === false || $title === null || !manager()->isDocumentInScope($docid)) {
        $problems[] = sprintf('ID:%d %s', $docid, lang('access_permission_denied'));
        continue;
    }
    $reason = '';
    if ($op === 'delete') {
        $check = evo()->doc->trashCheck($docid);
        $reason = $check['warning'] !== '' ? $check['warning'] : manager()->movedDocumentsDenial($check);
        $children[$docid] = $check['children'];
    } elseif ($op === 'publish') {
        $reason = manager()->canPublishDocument($docid) ? '' : lang('error_no_privileges');
    } else {
        $reason = evo()->doc->unpublishCheck($docid);
    }
    if ($reason !== '') {
        $problems[] = sprintf('ID:%d (%s) %s', $docid, $title, $reason);
    }
}
if ($problems) {
    evo()->webAlertAndQuit(implode("\n", $problems), $returnUrl);
}

// 公開・非公開は、DocAPI がまとめて更新し、キャッシュの消去を 1 回だけ行う（イベントの順は 1 件の操作と同じ）
if ($op === 'publish') {
    evo()->doc->publish($ids);
} elseif ($op === 'unpublish') {
    evo()->doc->unpublish($ids);
} else {
    // ゴミ箱へ移すのは 1 件ずつ（プラグインが止めたら、そこまでで止める）。キャッシュの消去は最後に 1 回だけ行う
    $done = 0;
    foreach ($ids as $docid) {
        $interrupted = evo()->doc->trash($docid, $children[$docid]);
        if ($interrupted !== '') {
            if ($done) {
                evo()->clearCache();
            }
            evo()->webAlertAndQuit(sprintf('ID:%d %s (%d / %d)', $docid, $interrupted, $done, count($ids)), $returnUrl);
        }
        $done++;
    }
    evo()->clearCache();
    // 「元に戻す」のボタンつきで知らせる（戻す処理は a=145。assets/docs/manager-notice.md）
    require_once MODX_CORE_PATH . 'document_undo.class.inc.php';
    EvoDocumentUndo::noticeTrashed($ids);
}
header('Location: ' . $returnUrl);
