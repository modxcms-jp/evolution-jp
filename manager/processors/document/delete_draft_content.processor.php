<?php
// 130
if (!isset($modx) || !evo()->isLoggedin()) {
    exit;
}

if (!evo()->hasPermission('save_document')) {
    alert()->setError(3);
    alert()->dumpError();
}

$docid = post_intvar('id');
if (!$docid) {
    alert()->setError(2);
    alert()->dumpError();
}
// 下書きの画面（a=131）と同じ条件
if (!manager()->canOpenDocumentEditor($docid)) {
    alert()->setError(3, lang('access_permission_denied'));
    alert()->dumpError();
}

require_once MODX_CORE_PATH . 'draft_store.class.inc.php';
EvoDraftStore::delete($docid);

$header = "Location: index.php?a=3&id={$docid}&refresh=tree";
header($header);
