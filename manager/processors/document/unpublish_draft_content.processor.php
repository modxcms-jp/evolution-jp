<?php
/*
 *  公開設定中の下書きの公開日を削除
 */
if( !defined('IN_MANAGER_MODE') || IN_MANAGER_MODE != 'true') exit();
if( !$modx->hasPermission('save_document') || !$modx->hasPermission('publish_document') ){
	alert()->setError(3);
	alert()->dumpError();
}

$id = get_intvar('id');
if (!$id) {
	alert()->setError(2);
	alert()->dumpError();
}
// 下書きの画面（a=131）と同じ条件
if (!manager()->canOpenDocumentEditor($id)) {
	alert()->setError(3, lang('access_permission_denied'));
	alert()->dumpError();
}

require_once MODX_CORE_PATH . 'draft_store.class.inc.php';
EvoDraftStore::cancelSchedule($id);

header(getv('back') === 'publist'
    ? 'Location: index.php?a=70&refresh=tree'
    : "Location: index.php?a=3&id={$id}&refresh=tree");
