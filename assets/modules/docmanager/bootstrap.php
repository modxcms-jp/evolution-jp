<?php

include_once(__DIR__ . '/classes/docmanager.class.php');
include_once(__DIR__ . '/classes/dm_frontend.class.php');
include_once(__DIR__ . '/classes/dm_backend.class.php');

$dm = new DocManager();
$dmf = new DocManagerFrontend($dm);
$dmb = new DocManagerBackend($dm);

$dm->ph = $dm->getLang();

// テンプレートの TV の入力欄の読み込み（main.tpl の loadTemplateVars()）。モジュールの実行（a=112）を通るので、
// 実行してよいか（canExecuteModule()）と CSRF は確かめ済み。入力欄だけを返し、管理画面の枠を付けない
if (is_post() && post_strvar('dmAction') === 'templatevars') {
    header('Content-Type: text/html; charset=' . config('modx_charset', 'UTF-8'));
    $templateId = post_uintvar('tplID');
    echo $templateId === null ? '' : $dmf->renderTemplateVarFields($templateId);
    exit;
}

$dm->ph['theme'] = $dm->getTheme();
$dm->ph['style_tree_path'] = manager_style_image_path('tree');
$dm->ph['ajax.endpoint'] = MODX_MANAGER_URL . EvoFormFlow::url(['a' => 112, 'id' => (int)evo()->moduleObject['id']]);
$dm->ph['datepicker.offset'] = config('datepicker_offset', '-10');
$dm->ph['datetime.format'] = config('datetime_format', 'YYYY/mm/dd');
$dm->ph['csrf_token'] = csrfTokenField();
$dm->ph['csrf_meta'] = csrfTokenMeta();

if (post_strvar('tabAction')) {
    $dmb->handlePostback();
} else {
    $dmf->getViews();
    echo $dm->parseTemplate('main.tpl', $dm->ph);
}
