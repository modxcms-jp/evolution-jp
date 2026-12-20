<?php
if (!isset($modx) || !evo()->isLoggedin()) {
    exit;
}
if (!evo()->hasPermission('move_document')) {
    alert()->setError(3);
    alert()->dumpError();
}
if (!evo()->hasPermission('edit_document')) {
    alert()->setError(3);
    alert()->dumpError();
}

// 移動するリソース（カンマ区切りで複数可）。一部だけを移動しないよう、1 つでも整数として読めなければ全体を止める
$rawIds = post_strvar('id');
if (trim($rawIds) === '') {
    alert()->setError(601);
    alert()->dumpError();
}
$doc_ids = [];
foreach (explode(',', $rawIds) as $v) {
    $v = to_intvar(trim($v));
    if (!$v) {
        alert()->setError(2);
        alert()->dumpError();
    }
    if (!in_array($v, $doc_ids, true)) {
        $doc_ids[] = $v;
    }
}
$doc_id = $doc_ids[0];

// 移動先。ルート（0）も正しい値なので "0" は受け付け、整数として読めない値は移動先なしとして扱う
$new_parent = post_uintvar('new_parent');
if ($new_parent === null) {
    alert()->setError(602);
    alert()->dumpError();
}
$rs = db()->select(
    'parent',
    '[+prefix+]site_content',
    sprintf("id='%s'", $doc_id)
);
if (!$rs) {
    exit("An error occured while attempting to find the resource's current parent.");
}
$current_parent = (int) db()->getValue($rs);

// 移動の処理は DocAPI の moveAliasConflicts()・move()、確かめは manager()->moveDenial()。
// ここは、リクエストの受け取り・ロールの権限・断ったときの戻り先・キャッシュの消去・済んだあとの行き先だけを持つ
evo()->loadExtension('DocAPI');

// 自分自身・子孫・存在しない移動先、移動するリソースを操作できるか、親が変わるときは移動先に置けるか
// （ルートに置けるか・文書グループ・許可するリソースの範囲。複数移動では全件）
$denial = manager()->moveDenial($doc_ids, $new_parent, $current_parent);
if ($denial['forbidden']) {
    accessDenied('access_permission_denied');
}
if ($denial['message'] !== '') {
    alertAndQuit($denial['message'], $doc_ids);
}

if ($current_parent == $new_parent) {
    alertAndQuit(
        lang('move_resource_new_parent'),
        $doc_ids
    );
    exit;
}

// 先に全件のエイリアスの重なりを確かめる。1 件でも重なれば、何も変えずに止める
$duplicates = evo()->doc->moveAliasConflicts($doc_ids, $new_parent);
if ($duplicates) {
    $messages = [];
    foreach ($duplicates as $d) {
        $messages[] = sprintf(lang('duplicate_alias_found'), $d['target_id'], $d['alias']);
    }
    $editUrl = EvoFormFlow::url(['a' => EvoFormFlow::screen('document', 'edit'), 'id' => $duplicates[0]['doc_id']]);
    evo()->webAlertAndQuit(
        implode("\n", $messages),
        "javascript:parent.tree.ca='open';window.location.href=" . js_literal($editUrl) . ';'
    );
    exit;
}

$moved = evo()->doc->move($doc_ids, $new_parent);
if ($moved['error'] !== '') {
    alertAndQuit($moved['error'], $doc_ids);
}

evo()->clearCache();

// 「元に戻す」のボタンつきで知らせる（戻す処理は a=145。assets/docs/manager-notice.md）
require_once MODX_CORE_PATH . 'document_undo.class.inc.php';
EvoDocumentUndo::noticeMoved($moved['origins'], $new_parent);
// 移動後の URL が実在のファイル・フォルダーとぶつかるなら警告する（移動は通す）
require_once MODX_CORE_PATH . 'url_path_conflict.class.inc.php';
EvoUrlPathConflict::noticeForDocuments($doc_ids);
if ($new_parent !== 0) {
    include_once MODX_CORE_PATH . 'controls/child_document_list_state.class.php';
    header('Location: ' . ChildDocumentListState::returnUrl((int) $current_parent));
    exit;
}

header("Location: index.php?a=2&refresh=tree");

exit;


function accessDenied($lang_key)
{
    include_once(MODX_MANAGER_PATH . 'actions/header.inc.php');
    ?>
    <div class="sectionHeader"><?= lang('access_permissions') ?></div>
    <div class="sectionBody">
        <p><?= lang($lang_key) ?></p>
    </div>
    <?php
    include_once(MODX_MANAGER_PATH . 'actions/footer.inc.php');
    exit;
}

// 断ったあとは、移動の画面に戻す。複数のときは対象を全件引き継ぐ（1 件は id、複数は batch[]。画面の受け取りと同じ）
function alertAndQuit($string, array $docIds)
{
    $docIds = array_map('intval', $docIds);
    if (count($docIds) === 1) {
        $query = 'id=' . $docIds[0];
    } else {
        $query = 'batch[]=' . implode('&batch[]=', $docIds);
    }
    evo()->webAlertAndQuit(
        $string,
        "javascript:parent.tree.ca='open';window.location.href='index.php?a=51&" . $query . "';"
    );
    exit;
}
