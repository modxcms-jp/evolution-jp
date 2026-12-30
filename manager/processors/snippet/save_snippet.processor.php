<?php
if (!isset($modx) || !evo()->isLoggedin()) {
    exit;
}
require_once MODX_CORE_PATH . 'element_properties_form.class.inc.php';
// 新規の保存は新規の画面と同じ権限（new_*）も要る（ManagerAPI::canSaveElement()）
if (!manager()->canSaveElement('snippet', EvoFormFlow::postedMode('snippet'))) {
    alert()->setError(3);
    alert()->dumpError();
}
// 新規（new）と更新（edit）以外は拒否する
$mode = EvoFormFlow::postedMode('snippet');
$id = post_intvar('id');
if (!$mode || ($mode === 'edit' && !$id)) {
    alert()->setError(2);
    alert()->dumpError();
}

// 本文は文字列だけを受ける。配列で送られたときは、空で上書きせず保存しない
$snippet = postv('post', '');
if (!is_string($snippet)) {
    alert()->setError(2);
    alert()->dumpError();
}
$snippet = trim($snippet);

$rawName = manager()->requireElementName(post_strvar('name'), lang('snippet'), 'snippet', $mode === 'edit' ? $id : 0);
$description = post_strvar('description');
$tbl_site_snippets = evo()->getFullTableName('site_snippets');

$errorReporting = post_choicevar('error_reporting', EvoErrorReporting::elementValues(), EvoErrorReporting::INHERIT);

// strip out PHP tags from snippets
if (strncmp($snippet, '<?', 2) == 0) {
    $snippet = substr($snippet, 2);
    if (strncmp($snippet, 'php', 3) == 0) {
        $snippet = substr($snippet, 3);
    }
    if (substr($snippet, -2, 2) == '?>') {
        $snippet = substr($snippet, 0, -2);
    }
}
$moduleguid = post_strvar('moduleguid');

$isNew = $mode === 'new';
$formId = $isNew ? 0 : $id;
$writesBody = manager()->elementBodyIsSaved('snippet', $formId);

// disallow duplicate names
if (manager()->elementNameExists('snippet', $rawName, $formId)) {
    manager()->redirectToElementForm(
        sprintf(lang('duplicate_name_found_general'), lang('snippet'), $rawName),
        'snippet',
        $formId
    );
}

// プロパティの設定値。型や選択肢に合わない値は、入力を残して編集画面へ戻す。
// manifest_path はフォームから受けず、DB の値で定義を決める。表を出していない送信・manifest.json を読めない状態は、列を変えない
$propertiesForm = EvoElementPropertiesForm::fromPost('snippet', $formId);
if ($propertiesForm['errors']) {
    manager()->redirectToElementForm(implode("\n", $propertiesForm['errors']), 'snippet', $formId);
}

$writesFile = manager()->requireElementFileInSync('snippet', $formId);

// invoke OnBeforeSnipFormSave event
$tmp = [
    'mode' => $isNew ? 'new' : 'upd',
    'id' => $isNew ? '' : $id
];
evo()->invokeEvent('OnBeforeSnipFormSave', $tmp);

$field = [
    'name' => $rawName,
    'description' => $description,
    'moduleguid' => $moduleguid,
    'category' => manager()->resolveElementCategory(post_intvar('categoryid'), post_strvar('newcategory')),
    'error_reporting' => $errorReporting,
];
if ($propertiesForm['properties'] !== null) {
    $field['properties'] = $propertiesForm['properties'];
}
if ($writesBody) {
    $field['snippet'] = $snippet;
}
$field += EvoElementTypes::stampFields('snippet', $isNew);
if ($isNew) {
    $savedId = db()->insert(db()->escape($field), $tbl_site_snippets);
    if (!$savedId) {
        echo '$newid not set! New snippet not saved!';
        exit;
    }
} else {
    $rs = db()->update(db()->escape($field), $tbl_site_snippets, "id='{$id}'");
    if (!$rs) {
        echo '$rs not set! Edited snippet not saved!';
        exit;
    }
    $savedId = $id;
}

// invoke OnSnipFormSave event
$tmp = [
    'mode' => $isNew ? 'new' : 'upd',
    'id' => $savedId
];
evo()->invokeEvent('OnSnipFormSave', $tmp);

evo()->clearCache();
if ($writesFile) {
    manager()->exportElementFile('snippet', $savedId);
}
EvoFormFlow::redirectAfterSave('snippet', $savedId, EvoFormFlow::postedAfterSave());
