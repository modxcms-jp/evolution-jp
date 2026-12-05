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
include_once MODX_BASE_PATH . 'manager/actions/document/mutate_content/functions.php';

// 下書きが持つのは中身の項目（REVISION::DRAFT_FIELDS）と TV だけ。ほかの項目が送られても読まない。
// 種類とテンプレートは、送られた値でなく今の文書の行から取る
$doc = db()->getRow(
    db()->select('type,template', '[+prefix+]site_content', where('id', '=', (int)$id))
);
if (!$doc) {
    alert()->setError(2);
    alert()->dumpError();
    return;
}

$post = evo()->doc->fixTvNest(postv());
$fields = [];
foreach ($post as $key => $value) {
    if (in_array($key, REVISION::DRAFT_FIELDS, true) || preg_match('/^tv[0-9]+(_prefix)?$/', (string)$key)) {
        $fields[$key] = $value;
    }
}
// 通常の保存と同じ整形（前後の空白・空の題名・ウェブリンクの本文）と、列の長さの確かめ。
// 長すぎる値は DB に渡す前に拒否して、入力を残したまま下書きの画面へ戻す
[$fields, $reason] = evo()->doc->draftFieldsForSave($doc, $fields);
if ($reason) {
    manager()->saveFormValues(131);
    evo()->webAlertAndQuit(
        $reason['message'],
        manager()->formReturnUrl(131, $id, $doc['template'])
    );
    exit;
}

// 採用で保存する TV の範囲は、通常の保存と同じにそろえる（今の文書のテンプレートの TV）
$fields = evo()->doc->limitDraftTmplvars(
    $fields + ['template' => $doc['template']],
    $modx->revision->getDraft($id)
);

// 本文に貼り付けた画像（img の src の Data URI）は、通常の保存と同じくファイルにする
$convertDataUri = isset($fields['content'])
    && evo()->doc->shouldConvertDataUri(['type' => $doc['type'], 'content' => $fields['content']]);
if ($convertDataUri) {
    $fields['content'] = convertDataUriToFiles($fields['content'], $id);
}

if ($afterSave === 'save_standby') {
    $rs = $modx->revision->save($id, $fields, 'standby');
} else {
    $rs = $modx->revision->save($id, $fields, 'draft');
}
if ($convertDataUri) {
    finishDataUriFiles((bool)$rs);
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
