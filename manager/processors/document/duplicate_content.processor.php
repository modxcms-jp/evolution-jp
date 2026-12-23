<?php
if (!isset($modx) || !evo()->isLoggedin()) {
    exit;
}
if (!evo()->hasPermission('new_document') || !evo()->hasPermission('save_document')) {
    alert()->setError(3);
    alert()->dumpError();
}

// 権限の判定と複製で同じ値を使うため、先に整数へ揃える
$id = get_intvar('id');

if (!$id) {
    alert()->setError(2);
    alert()->dumpError();
}

// 複製元と、複製の置き場所（複製元の親）が、許可するリソースの範囲の中かも確かめる
$source = db()->getRow(
    db()->select('parent', '[+prefix+]site_content', sprintf("id='%d'", $id))
);
$parentOfSource = (int)($source['parent'] ?? 0);

evo()->loadExtension('DocAPI');

// check permissions on the document
if (
    !$modx->checkPermissions($id, true)
    || ($parentOfSource == 0 && !manager()->canPlaceAtRoot())
    || !manager()->isInAllowedParents($id)
    || !manager()->isInAllowedParents($parentOfSource)
    // 複製した文書は編集画面で開けるので、編集画面を開けない未公開の文書が 1 つでもあれば（一緒に複製する子孫も）全体を止める
    || !manager()->canOpenUnpublishedAll(array_merge([$id], array_keys(evo()->doc->descendants($id), false, true)))
) {
    include(MODX_MANAGER_PATH . 'actions/header.inc.php');
    ?>
    <div class="sectionHeader"><?= lang('access_permissions') ?></div>
    <div class="sectionBody">
    <p><?= lang('access_permission_denied') ?></p>
    <?php
    include(MODX_MANAGER_PATH . 'actions/footer.inc.php');
    exit;
}

// 存在の有無は、権限の確かめのあとに返す（権限の無い利用者に、文書の有無を知らせない）
if (!$source) {
    alert()->setError(7);
    alert()->dumpError();
}

// Run the duplicator
$newid = duplicateDocument($id);
$modx->clearCache();


// finish cloning - redirect
$pid = db()->getValue(
    db()->select(
        'parent',
        '[+prefix+]site_content',
        sprintf("id='%s'", $newid)
    )
);
manager()->notice(lang('notice_duplicated'));
// 複製の起点のリソースの URL が実在のファイル・フォルダーとぶつかるなら警告する（子孫は調べない）
require_once MODX_CORE_PATH . 'url_path_conflict.class.inc.php';
EvoUrlPathConflict::noticeForDocuments([(int)$newid]);
if ($pid == 0) {
    header("Location: index.php?refresh=tree&a=3&id=" . $newid);
    return;
}
include_once MODX_CORE_PATH . 'controls/child_document_list_state.class.php';
header('Location: ' . ChildDocumentListState::returnUrl((int) $pid));


function duplicateDocument($docid, $parent = null, $_toplevel = 0, $reset_alias = true)
{
    // invoke OnBeforeDocDuplicate event
    $tmp = [
        'id' => $docid
    ];
    evo()->invokeEvent('OnBeforeDocDuplicate', $tmp);

    // Grab the original document
    $rs = db()->select(
        '*',
        '[+prefix+]site_content',
        sprintf("id='%s'", $docid)
    );
    $content = db()->getRow($rs);

    // Once we've grabbed the document object, start doing some modifications
    if ($_toplevel == 0 && $reset_alias === true) {
        $content['pagetitle'] = str_replace(
            '[+title+]',
            $content['pagetitle'],
            lang('duplicate_title_string')
        );
        $content['alias'] = '';
    } elseif (
        (!evo()->config('friendly_urls') || !evo()->config('allow_duplicate_alias'))
        &&
        $reset_alias === true
    ) {
        $content['alias'] = '';
    }

    // change the parent accordingly
    if ($parent !== null) {
        $content['parent'] = $parent;
    }

    // Change the author
    $content['createdby'] = evo()->getLoginUserID();
    $content['createdon'] = request_time();
    // 新規作成と同じに、複製した利用者が編集したものにする（view_unpublished が無くても、自分の複製を開ける）
    $content['editedby'] = $content['createdby'];
    $content['editedon'] = $content['createdon'];
    $content['deleted'] = 0;
    $content['deletedby'] = 0;
    $content['deletedon'] = 0;

    // Set the published status to unpublished by default (see above ... commit #3388)
    $content['published'] = 0;
    $content['pub_date'] = 0;
    $content['unpub_date'] = 0;
    $content['publishedon'] = 0;

    // increase menu index
    if ($_toplevel == 0 && evo()->config('auto_menuindex') === '1') {
        $content['menuindex'] = db()->getValue(
                db()->select(
                    'max(menuindex)',
                    '[+prefix+]site_content',
                    "parent='" . (int)$content['parent'] . "'"
                )
            ) + 1;
    }

    // Duplicate the Document
    $new_id = evo()->doc->getNewDocID();
    if (empty($new_id)) {
        unset($content['id']);
    } else {
        $content['id'] = $new_id;
    }

    $new_id = db()->insert(
        db()->escape($content),
        '[+prefix+]site_content'
    );

    duplicateTVs($docid, $new_id);
    duplicateAccess($docid, $new_id);

    // invoke OnDocDuplicate event
    $tmp = [
        'id' => $docid,
        'new_id' => $new_id
    ];
    evo()->invokeEvent('OnDocDuplicate', $tmp);

    // Start duplicating all the child documents that aren't deleted.
    $rs = db()->select(
        'id',
        '[+prefix+]site_content',
        "parent='" . $docid . "' AND deleted=0",
        'id ASC'
    );
    if (db()->count($rs)) {
        $_toplevel++;
        while ($row = db()->getRow($rs)) {
            duplicateDocument(
                $row['id'],
                $new_id,
                $_toplevel,
                $reset_alias === false
            );
        }
    }
    // return the new doc id
    return $new_id;
}

// Duplicate Document TVs
function duplicateTVs($oldid, $newid)
{
    $tbltvc = evo()->getFullTableName('site_tmplvar_contentvalues');
    db()->insert(
        'contentid,tmplvarid,value',
        $tbltvc,
        $newid . ",tmplvarid,value",
        $tbltvc,
        "contentid='" . $oldid . "'"
    );
}

// Duplicate Document Access Permissions
function duplicateAccess($oldid, $newid)
{
    $tbldg = evo()->getFullTableName('document_groups');
    db()->insert(
        'document,document_group',
        $tbldg,
        $newid . ",document_group",
        $tbldg,
        "document='" . $oldid . "'"
    );
}
