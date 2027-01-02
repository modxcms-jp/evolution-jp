<?php

global $tv;
// 文書を保存できる人だけ（管理画面の保存処理と同じく、save_document と文書へのアクセス権を見る）
if (!evo()->hasPermission('save_document') || !$this->checkAccess()) {
    return 'Error: Access denied.';
}
// 編集できるのは、組み込みの項目とこの文書の TV だけ
$tvName = get_strvar('tvname');
$tv = $this->getField($tvName, $docID);
if (!$tv) {
    return 'Error: Unknown field.';
}

$locked = false;
$access = tv('access');
if ($access === null) {
    $access = $this->checkTvAccess(tv('tvid'));
}

if (!$access) {
    return 'Error: Access denied.';
}

if (postv('save')) {
    $this->setLocked(0); // Remove document locked
    $this->saveTv($tvName, tv('tvid', 0));
    exit('<body onload="parent.location.reload();">');
}

if ($this->checkLocked()) {
    $locked = true;
} else {
    $this->setLocked(1);
}

if (tv('type') === 'richtext') {
    $tmp = [
        'editor' => config('which_editor'),
        'elements' => ['tv' . $tvName]
    ];
    $eventOutput = evo()->invokeEvent('OnRichTextEditorInit', $tmp);
    if (is_array($eventOutput)) {
        $editorHtml = implode('', $eventOutput);
    }
}
$tvHtml = evo()->renderFormElement(
    tv('type'),
    $tvName,
    tv('default_text'),
    tv('elements'),
    tv('value')
);

$output = <<< EOT
<!DOCTYPE html>
<html lang="[+lang_attribute+]">
<head>
<meta charset="utf-8">
<title>qm edit</title>
[+theme_stylesheets+]<link rel="stylesheet" type="text/css" href="[+site_url+]assets/plugins/qm/css/style.css?[+qm_css_ver+]" />
</head>
EOT;
$output = parseText(
    $output,
    [
        'lang_attribute' => hsc(globalv('modx_lang_attribute', 'en')),
        'theme_stylesheets' => manager_theme_stylesheets(),
        'qm_css_ver' => asset_version(MODX_BASE_PATH . 'assets/plugins/qm/css/style.css'),
        'site_url' => MODX_SITE_URL
    ]
);

$output .= '<body id="qm-tv-body">';

// Document is locked message
if ($locked) {
    $output .= '
	<h1>' . $_lang['locked'] . '</h1>
	<div id="qm-tv-description">' . $_lang['lock_msg'] . '</div>
	';
} else { // Normal form
    // 画像はプレビューとファイルピッカー、ファイルはファイルピッカーだけ
    if (in_array(tv('type'), ['image', 'file'], true)) {
        $imagePreview = str_replace(
            ['[+site_url+]', '[+tv_value+]', '[+tv_name+]'],
            // tv_name is inside JS strings of the template
            [MODX_SITE_URL, hsc(tv('value')), substr(js_literal($tvName), 1, -1)],
            $this->pickerHtml(tv('type') === 'image')
        );
    } else $imagePreview = '';
    $output .= parseText('
<form
id="qm-tv-form"
name="mutate"
method="post"
enctype="multipart/form-data"
action="[+site_url+]index.php?id=[+docid+]&amp;quickmanagertv=1&amp;tvname=[+tvname+]"
>
<input type="hidden" name="tvid" value="[+tvid+]" />
<input id="save" type="hidden" name="save" value="1" />
<div id="actions">
<ul class="actionButtons">
<li><a
		href="#"
		onclick="document.forms[\'mutate\'].submit(); return false;"
		class="primary"
	><span>[+lang_save+]</span></a></li>
<li><a
		href="#"
		onclick="parent.QM.close(); return false;"
	><span>[+lang_cancel+]</span></a></li>
</ul>
</div>
<h1>[+caption+]</h1>
<div id="qm-tv-description">[+description+]</div>
<div class="section">
<div id="qm-tv-tv" class="sectionBody qm-tv-[+type+]">
[+form+]
</div>
</div>
[+img_preview+]
</form>
[+editor_html+]
</body>
</html>
', [
        'site_url' => MODX_SITE_URL,
        'docid' => $docID,
        'tvname' => urlencode($tvName),
        'tvid' => (int)tv('tvid', 0) ?: '',
        'lang_save' => lang('save'),
        'lang_cancel' => lang('cancel'),
        'caption' => hsc(tv('caption')),
        'description' => tv_input_description_html(tv('description', '')),
        'type' => hsc(tv('type')),
        'form' => $tvHtml,
        'img_preview' => $imagePreview,
        'editor_html' => isset($editorHtml) ? $editorHtml : ''
    ]);
    if (in_array(tv('type'), ['date', 'dateonly'], true)) {
        include_once MODX_MANAGER_PATH . 'media/script/datepicker/datepicker.inc.php';
        $output = str_replace('</body>', (new DATEPICKER())->getDP() . '</body>', $output);
    }
}

return $output;


function tv($key = null, $default = null)
{
    return array_get(globalv('tv'), $key, $default);
}
