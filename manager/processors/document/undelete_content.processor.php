<?php
if (!isset($modx) || !evo()->isLoggedin()) {
    exit;
}
if (!evo()->hasPermission('delete_document')) {
    alert()->setError(3);
    alert()->dumpError();
}

$id = request_intvar('id');

if (!$id) {
    alert()->setError(2);
    alert()->dumpError();
}

// ゴミ箱から戻す処理は DocAPI の restoreCheck()・restore()。ここは、リクエストの受け取り・権限の確かめ・キャッシュの消去・戻り先だけを持つ
evo()->loadExtension('DocAPI');

if (!manager()->isDocumentInScope($id)) {
    disp_access_permission_denied();
}

$check = evo()->doc->restoreCheck($id);
if ($check['warning'] !== '') {
    evo()->webAlertAndQuit($check['warning'], 'javascript:history.back();');
}
// 親がゴミ箱にあれば先祖も一緒に戻すので、その先祖も操作できるかを確かめる
foreach ($check['ancestors'] as $ancestorId) {
    if (!manager()->isDocumentInScope($ancestorId)) {
        disp_access_permission_denied();
    }
}

$warning = evo()->doc->restore($id, $check['children'], $check['ancestors']);
if ($warning !== '') {
    evo()->webAlertAndQuit($warning);
}

evo()->clearCache();
include_once(MODX_CORE_PATH . 'controls/child_document_list_state.class.php');
if ($check['parent']) {
    $header = 'Location: ' . ChildDocumentListState::returnUrl($check['parent']);
} else {
    $header = "Location: index.php?a=2&refresh=tree";
}
header($header);

function disp_access_permission_denied()
{
    include_once(MODX_MANAGER_PATH . 'actions/header.inc.php');
    ?>
    <div class="sectionHeader"><?= lang('access_permissions') ?></div>
    <div class="sectionBody">
    <p><?= lang('access_permission_denied') ?></p>
    <?php
    include_once(MODX_MANAGER_PATH . 'actions/footer.inc.php');
    exit;
}
