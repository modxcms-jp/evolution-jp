<?php
if (!isset($modx) || !evo()->isLoggedin()) {
    exit;
}
require_once MODX_CORE_PATH . 'element_properties_form.class.inc.php';
// 新規の保存は新規の画面と同じ権限（new_*）も要る（ManagerAPI::canSaveElement()）
if (!manager()->canSaveElement('module', EvoFormFlow::postedMode('module'))) {
    alert()->setError(3);
    alert()->dumpError();
}

$tbl_site_modules = evo()->getFullTableName('site_modules');

// 新規（new）と更新（edit）以外は拒否する
$mode = EvoFormFlow::postedMode('module');
$id = post_intvar('id');
if (!$mode || ($mode === 'edit' && !$id)) {
    alert()->setError(2);
    alert()->dumpError();
}

// 本文は文字列だけを受ける。配列で送られたときは、空で上書きせず保存しない
$modulecode = postv('post', '');
if (!is_string($modulecode)) {
    alert()->setError(2);
    alert()->dumpError();
}

$name = manager()->requireElementName(post_strvar('name'), lang('module'), 'module', $mode === 'edit' ? $id : 0);
$enable_resource = postv('enable_resource') === 'on' ? 1 : 0;
$icon = post_strvar('icon');
if ($icon !== '' && preg_match('@^(' . config('rb_base_url') . ')@', $icon) == 1) {
    $icon = '../' . $icon;
}
$disabled = postv('disabled') === 'on' ? 1 : 0;
$wrap = postv('wrap') === 'on' ? 1 : 0;
$enable_sharedparams = postv('enable_sharedparams') === 'on' ? 1 : 0;
$createdon = $editedon = time();

$isNew = $mode === 'new';
$writesBody = manager()->elementBodyIsSaved('module', $isNew ? 0 : $id);

$writesFile = manager()->requireElementFileInSync('module', $isNew ? 0 : $id);

// invoke OnBeforeModFormSave event
$eventParams = [
    'mode' => $isNew ? 'new' : 'upd',
    'id' => $isNew ? '' : $id
];
evo()->invokeEvent('OnBeforeModFormSave', $eventParams);

// 名前の重複を確かめるのは新規だけ
if ($isNew && manager()->elementNameExists('module', $name)) {
    manager()->redirectToElementForm(
        sprintf(lang('duplicate_name_found_module'), $name),
        'module',
        0
    );
}

// プロパティの設定値。型や選択肢に合わない値は、入力を残して編集画面へ戻す。
// manifest_path はフォームから受けず、DB の値で定義を決める。表を出していない送信・manifest.json を読めない状態は、列を変えない
$propertiesForm = EvoElementPropertiesForm::fromPost('module', $isNew ? 0 : $id);
if ($propertiesForm['errors']) {
    manager()->redirectToElementForm(implode("\n", $propertiesForm['errors']), 'module', $isNew ? 0 : $id);
}

$f = [
    'name' => $name,
    'description' => post_strvar('description'),
    'icon' => $icon,
    'enable_resource' => $enable_resource,
    'resourcefile' => post_strvar('resourcefile'),
    'disabled' => $disabled,
    'wrap' => $wrap,
    'category' => manager()->resolveElementCategory(post_intvar('categoryid'), post_strvar('newcategory')),
    'enable_sharedparams' => $enable_sharedparams,
    'guid' => post_strvar('guid'),
    'editedon' => $editedon
];
if ($propertiesForm['properties'] !== null) {
    $f['properties'] = $propertiesForm['properties'];
}
if ($writesBody) {
    $f['modulecode'] = $modulecode;
}
if ($isNew) {
    $f['createdon'] = $createdon;
    $savedId = db()->insert(db()->escape($f), $tbl_site_modules);
    if (!$savedId) {
        echo '$newid not set! New module not saved!';
        exit;
    }
} else {
    $rs = db()->update(db()->escape($f), $tbl_site_modules, "id='" . $id . "'");
    if (!$rs) {
        echo '$rs not set! Edited module not saved!' . db()->getLastError();
        exit;
    }
    $savedId = $id;
}

// save user group access permissions
saveUserGroupAccessPermissons($savedId);

// invoke OnModFormSave event
$eventParams = [
    'mode' => $isNew ? 'new' : 'upd',
    'id' => $savedId
];
evo()->invokeEvent('OnModFormSave', $eventParams);

// キャッシュを削除するのは、設定の共有を使うモジュールだけ
if ($enable_sharedparams !== 0) {
    evo()->clearCache();
}
if ($writesFile) {
    manager()->exportElementFile('module', $savedId);
}
EvoFormFlow::redirectAfterSave(
    'module',
    $savedId,
    EvoFormFlow::postedAfterSave(),
    EvoElementTypes::refreshQuery('module')
);

// saves module user group access
function saveUserGroupAccessPermissons($id)
{
    // check for permission update access
    if (config('use_udperms') != 1) {
        return;
    }

    // グループのアクセス設定を変える権限が無いときは、今の設定を変えない（画面も欄を出さない）
    if (!evo()->hasPermission('access_permissions')) {
        return;
    }

    // delete old permissions on the module
    $rs = db()->delete('[+prefix+]site_module_access', "module='" . $id . "'");
    if (!$rs) {
        echo "An error occured while attempting to delete previous module user access permission entries.";
        exit;
    }

    // 配列だけを受ける。配列でないときは何も登録しない
    $usrgroups = postv('user_groups');
    if (!is_array($usrgroups)) {
        return;
    }

    foreach (to_idsvar($usrgroups) as $value) {
        $f = [
            'module' => $id,
            'usergroup' => $value
        ];
        $rs = db()->insert(db()->escape($f), '[+prefix+]site_module_access');
        if (!$rs) {
            echo "An error occured while attempting to save module user acess permissions.";
            exit;
        }
    }
}
