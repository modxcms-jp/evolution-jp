<?php
if (!isset($modx) || !evo()->isLoggedin()) {
    exit;
}

include_once(__DIR__ . '/mutate_content/functions.php');
include_once(tpl_base_dir() . 'fields.php');
include_once(tpl_base_dir() . 'action_buttons.php');

// $modx->config['custom_tpl_dir'] = 'manager/actions/document/mutate_content/test/';

evo()->loadExtension('DocAPI');

$modx->doc->mode = 'normal';

abort_if_document_form_denied(any_intvar('id'));
if (any_intvar('id')) {
    checkDocLock(any_intvar('id'));
}

global $default_template; // For plugins (ManagerManager etc...)
$default_template = getDefaultTemplate();

global $docObject;
if (any_intvar('id')) {
    $docObject = db_value(any_intvar('id'));
} else {
    $docObject = default_value(any_intvar('pid'), any_intvar('newtemplate'));
}

require_once MODX_CORE_PATH . 'draft_store.class.inc.php';
$draftRow = any_intvar('id') && config('enable_draft') ? EvoDraftStore::find(any_intvar('id')) : null;

if (preg_match('/[1-9][0-9]*/', any_intvar('newtemplate'))) {
    $docObject['template'] = any_intvar('newtemplate');
}

$tvTemplate = doc('template');
$tmplVars = getTmplvars(any_intvar('id'), $tvTemplate);
$docObject += $tmplVars;

manager()->saveFormValues();
$docObject = mergeReloadValues($docObject);

$content = $docObject; //Be compatible with old plugins
$modx->documentObject = &$docObject;

$modx->event->vars['documentObject'] = &$docObject;
// invoke OnDocFormPrerender event
$tmp = ['id' => any_intvar('id')];
$OnDocFormPrerender = evo()->invokeEvent('OnDocFormPrerender', $tmp);
$modx->event->vars = [];

// 差し戻しやプラグイン（OnDocFormPrerender）でテンプレートが変わったら、そのテンプレートの入力欄に組み立て直す
if ((int)doc('template') !== (int)$tvTemplate) {
    foreach (array_keys($tmplVars) as $tvKey) {
        unset($docObject[$tvKey]);
    }
    $tmplVars = getTmplvars(any_intvar('id'), doc('template'));
    $docObject += $tmplVars;
}

global $template; // For plugins (ManagerManager etc...)
$template = doc('template');

sessionv('*itemname', doc('pagetitle'));

$body = [];
$body[] = parseText(
    file_get_tpl('tab_general.tpl'),
    collect_tab_general_ph(any_intvar('id'))
);

if (!tvsBelowContent() && $tmplVars) {
    $body[] = parseText(
        file_get_tpl('tab_tv.tpl'),
        collect_tab_tv_ph()
    );
}

$body[] = parseText(
    file_get_tpl('tab_settings.tpl'),
    collect_tab_settings_ph(any_intvar('id'))
);

if (config('use_udperms') == 1) {
    $permissions = getUDGroups(any_intvar('id'));

    // See if the Access Permissions section is worth displaying...
    if ($permissions) {
        $ph = [];
        $ph['_lang_access_permissions'] = lang('access_permissions');
        $ph['_lang_access_permissions_docs_message'] = lang('access_permissions_docs_message');
        $ph['UDGroups'] = implode("\n", $permissions);
        // 出した選択がどの親のものか。開き直しで、利用者がグループを変えたかを見分ける（selectedDocumentGroupIds()）
        $ph['document_groups_parent'] = (int)doc('parent');
        $body[] = parseText(file_get_tpl('tab_access.tpl'), $ph);
    } elseif (manager()->hasDocumentGroupCollision()) {
        $body[] = '<p>' . lang('access_permissions_docs_collision') . '</p>';
    }
}

if (manager()->action == 27 && evo()->doc->mode === 'normal') {
    require_once MODX_CORE_PATH . 'document_revision_view.class.inc.php';
    $body[] = EvoDocumentRevisionView::tabHtml(any_intvar('id'), true);
}

// invoke OnDocFormRender event
$tmp = ['id' => any_intvar('id')];
$OnDocFormRender = evo()->invokeEvent('OnDocFormRender', $tmp);

$OnRichTextEditorInit = '';
if (config('use_editor') === '1') {
    $rte_fields = rte_fields();
    if ($rte_fields) {
        // invoke OnRichTextEditorInit event
        $tmp = [
            'editor' => currentEditor(),
            'elements' => $rte_fields
        ];
        $evtOut = evo()->invokeEvent('OnRichTextEditorInit', $tmp);
        if (is_array($evtOut)) {
            $OnRichTextEditorInit = implode('', $evtOut);
        }
    }
}

$template = file_get_tpl('_template.tpl');
if (any_intvar('pid')) {
    $template = str_replace('<input type="hidden" name="pid" value="[+pid+]" />', '', $template);
}
$ph = collect_template_ph(
    any_intvar('id'),
    $OnDocFormPrerender,
    $OnDocFormRender,
    $OnRichTextEditorInit,
    $draftRow
);
$ph['content'] = implode("\n", $body);
echo parseText($template, $ph);
