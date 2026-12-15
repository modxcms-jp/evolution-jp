<?php
if (!isset($modx) || !evo()->isLoggedin()) {
    exit;
}
require_once MODX_CORE_PATH . 'element_manifest_writer.class.inc.php';

// 種類と id は URL のクエリで受ける（EvoCsrf.post() は本文にトークンだけを送る）
$type = get_choicevar('element_type', array_keys(EvoElementTypes::all()), '');
$id = get_intvar('id');
if ($type === '' || !$id) {
    alert()->setError(2);
    alert()->dumpError();
}

// 保存と同じ権限。入口の権限の表（ROUTE_OPERATIONS）には載せていないので、ここで必ず確かめる
if (!manager()->canSaveElement($type, 'edit')) {
    alert()->setError(3);
    alert()->dumpError();
}

try {
    $result = EvoElementManifestWriter::generate($type, $id);
    manager()->notice(sprintf(
        lang($result['created'] ? 'notice_manifest_generated' : 'notice_manifest_linked'),
        $result['path']
    ));
} catch (EvoElementManifestWriteException $e) {
    manager()->noticeDialog(nl2br(hsc($e->userMessage())), lang('element_manifest_gen_failed_title'));
}

header('Location: ' . EvoFormFlow::url(['a' => EvoFormFlow::screen($type, 'edit'), 'id' => $id]));
