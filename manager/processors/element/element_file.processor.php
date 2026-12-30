<?php
// 要素の「ファイルにも保存する」の操作（a=137）。URL: index.php?a=137&element_type=<種類>&id=<id>&op=<start・stop・import>
if (!isset($modx) || !evo()->isLoggedin()) {
    exit;
}
require_once MODX_CORE_PATH . 'element_file.class.inc.php';

// 種類と id は URL のクエリで受ける（EvoCsrf.post() は本文にトークンだけを送る）
$type = get_choicevar('element_type', array_keys(EvoElementTypes::all()), '');
$id = get_intvar('id');
$op = get_choicevar('op', ['start', 'stop', 'import'], 'start');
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
    if ($op === 'start') {
        $result = EvoElementFile::startMirror($type, $id);
        manager()->notice(sprintf(lang('notice_element_file_started'), dirname($result['path']) . '/'));
    } elseif ($op === 'stop') {
        EvoElementFile::stopMirror($type, $id);
        manager()->notice(lang('notice_element_file_stopped'));
    } else {
        $result = EvoElementFile::import($type, $id);
        manager()->notice(lang('notice_element_file_imported'));
        $lines = [];
        if ($result['file_name'] !== null) {
            $lines[] = sprintf(lang('notice_element_file_name_unchanged'), $result['file_name']);
        }
        if ($result['write_error'] !== null) {
            $lines[] = sprintf(lang('element_file_save_failed'), $result['write_error']);
        }
        if ($lines) {
            manager()->noticeDialog(nl2br(hsc(implode("\n", $lines))), lang('element_file_label'));
        }
    }
} catch (EvoElementManifestWriteException $e) {
    manager()->noticeDialog(nl2br(hsc($e->userMessage())), lang('notice_element_file_failed_title'));
}

header('Location: ' . EvoFormFlow::url(['a' => EvoFormFlow::screen($type, 'edit'), 'id' => $id]));
