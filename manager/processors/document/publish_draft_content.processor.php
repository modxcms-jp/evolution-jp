<?php
// 129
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

require_once MODX_CORE_PATH . 'draft_adoption.class.inc.php';

// 予約は公開の予定を決める操作なので、公開の権限を求める（採用の画面 a=133 と同じ）
if (postv('publishoption') === 'reserve' && !evo()->hasPermission('publish_document')) {
    alert()->setError(3);
    alert()->dumpError();
}

// 空白だけの日付は空の日付（即時公開）として扱う
$reserveDate = trim(post_strvar('pub_date'));
$pub_date = 0;
if (postv('publishoption') === 'reserve' && $reserveDate !== '') {
    $pub_date = evo()->parseDateInput($reserveDate);
    if ($pub_date === null) {
        // 解釈できない日付で即時に公開しない
        manager()->saveFormValues(133);
        evo()->webAlertAndQuit(
            lang('mgrlog_dateinvalid'),
            sprintf('index.php?a=133&id=%s', $docid)
        );
        exit;
    }
}

$isReservation = request_time() < $pub_date;
$reason = $isReservation ? EvoDraftAdoption::schedule($docid, $pub_date) : EvoDraftAdoption::adoptNow($docid);
if ($reason) {
    // 採用できない理由があるときは、文書も下書きも変えずに下書きの画面へ戻す
    evo()->webAlertAndQuit($reason['message'], sprintf('index.php?a=131&id=%s', $docid));
    exit;
}
if ($isReservation) {
    evo()->setCacheRefreshTime($pub_date);
    evo()->clearCache();
}

header(sprintf('Location: index.php?a=3&id=%s&refresh=tree', $docid));
