<?php
// 128
if (!isset($modx) || !evo()->isLoggedin()) {
    exit;
}

if (!hasPermission('save_document')) {
    alert()->setError(3);
    alert()->dumpError();
}

$id = post_intvar('id');
if (!$id) {
    alert()->setError(2);
    alert()->dumpError();
    return;
}
if (!evo()->checkPermissions($id)) {
    alert()->setError(3);
    alert()->dumpError();
    return;
}
if (!manager()->isInAllowedParents($id)) {
    alert()->setError(3, lang('access_permission_denied'));
    alert()->dumpError();
    return;
}
// 下書きの画面（a=131）と同じく、未公開の文書を開けるかを確かめる
if (!manager()->canOpenUnpublishedAll([$id])) {
    alert()->setError(3, lang('access_permission_denied'));
    alert()->dumpError();
    return;
}

$afterSave = EvoFormFlow::postedAfterSave(['save_draft', 'save_standby']);
// 予約は公開の予定を決める操作なので、公開の権限を求める（採用の処理 a=129 と同じ）
if ($afterSave === 'save_standby' && !hasPermission('publish_document')) {
    alert()->setError(3);
    alert()->dumpError();
    return;
}
// 日付の誤りなどで差し戻されても選択が残るよう、先頭で覚える。次に文書の画面を開いたときの既定として覚える（下書きの採用は覚えても、文書の画面ではグローバル設定の既定になる）
EvoFormFlow::rememberDocumentAfterSave($afterSave);

evo()->loadExtension('REVISION');
evo()->loadExtension('DocAPI');

// 解釈できない日付は DB に渡す前に拒否して、編集画面へ戻す（通常の保存と同じ規則）
$post = postv();
foreach (['pub_date', 'unpub_date'] as $dateField) {
    // 空白だけは空の日付（通常の保存の initValue() と同じ）
    $dateValue = trim((string)array_get($post, $dateField, ''));
    if (isset($post[$dateField])) {
        $post[$dateField] = $dateValue;
    }
    if (evo()->parseDateInput($dateValue) === null) {
        manager()->saveFormValues(131);
        evo()->webAlertAndQuit(
            lang('mgrlog_dateinvalid'),
            manager()->formReturnUrl(131, $id, array_get($post, 'template'))
        );
        exit;
    }
}

// 公開日・公開終了日による published の決め方は、リソースの保存と同じ DocAPI::setPubStatus() を使う
$fields = evo()->doc->setPubStatus(
    evo()->doc->fixTvNest($post)
);

// 公開の権限が無いときは、通常の保存と同じく、文書の今の公開の状態と日付を保つ（採用で 0 にしない）
if (!hasPermission('publish_document')) {
    $fields = array_merge($fields, db()->getRow(
        db()->select('published,pub_date,unpub_date', '[+prefix+]site_content', where('id', '=', (int)$id))
    ) ?: []);
}

// 採用で保存する TV の範囲は、通常の保存と同じにそろえる
$fields = evo()->doc->limitDraftTmplvars($fields, $modx->revision->getDraft($id));

// 通常の保存（DocAPI::initValue()）と同じ規則で親を整える（数字だけなら整数、そうでなければ 0）
$parent = trim((string)array_get($fields, 'parent', 0));
$parent = preg_match('@^[0-9]+$@', $parent) ? (int)$parent : 0;
$fields['parent'] = $parent;
$currentParent = (int)db()->getValue(
    db()->select('parent', '[+prefix+]site_content', where('id', '=', (int)$id))
);
if ($parent !== $currentParent) {
    $message = manager()->parentChangeDeniedMessage([$id], $parent);
    if ($message) {
        alert()->setError(3, $message);
        alert()->dumpError();
        return;
    }
}

if ($afterSave === 'save_standby') {
    $rs = $modx->revision->save($id, $fields, 'standby');
} else {
    $rs = $modx->revision->save($id, $fields, 'draft');
}
if ($rs) {
    EvoFormFlow::noticeSaved();
}

if ($afterSave === 'new') {
    header(
        sprintf('Location: index.php?a=131&id=%s&refresh=tree', $id)
    );
    return;
}
if ($afterSave === 'stay') {
    header(
        sprintf('Location: index.php?a=131&id=%s&after_save=stay', $id)
    );
    return;
}
if (in_array($afterSave, ['save_draft', 'save_standby'], true)) {
    header(
        sprintf('Location: index.php?a=133&id=%s&refresh=tree', $id)
    );
    return;
}

header(sprintf('Location: index.php?a=3&id=%s&refresh=tree', $id));
