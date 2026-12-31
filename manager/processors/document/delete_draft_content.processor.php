<?php
// 128 / 129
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
if (!evo()->checkPermissions($docid)) {
    alert()->setError(3);
    alert()->dumpError();
}
if (!manager()->isInAllowedParents($docid)) {
    alert()->setError(3, lang('access_permission_denied'));
    alert()->dumpError();
}
// 下書きの画面（a=131）と同じく、未公開の文書を開けるかを確かめる
if (!manager()->canOpenUnpublishedAll([$docid])) {
    alert()->setError(3, lang('access_permission_denied'));
    alert()->dumpError();
}

evo()->loadExtension('REVISION');

$modx->revision->delete($docid, 'draft');
$modx->revision->delete($docid, 'standby');

$header = "Location: index.php?a=3&id={$docid}&refresh=tree";
header($header);
