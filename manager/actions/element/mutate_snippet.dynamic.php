<?php
if (!isset($modx) || !evo()->isLoggedin()) {
    exit;
}

$content = manager()->openElementForm('snippet', lang('snippet'));
$id = (int) ($content['id'] ?? 0);
sessionv('*itemname', $content ? $content['name'] : 'New snippet');

// プロパティの表は DB の行（manifest_path・properties・version）から出す。差し戻された入力は重ねない
$storedRow = $content;
// restore saved form
$content = manager()->restoreElementFormValues($content, 'snippet');

function entity($key, $default = null)
{
    global $content;
    return $content[$key] ?? $default;
}

require_once MODX_CORE_PATH . 'element_properties_form.class.inc.php';
// 同梱のファイルを実行する行は、本体の欄にファイルの中身を読むだけで出し、送らない
$isFileBody = EvoElementBody::isFileRow($storedRow);

?>
<script src="<?= manager_asset('media/script/element-category.js') ?>" type="text/javascript"></script>
<script src="<?= manager_asset('media/script/element-readonly.js') ?>" type="text/javascript"></script>
<script src="<?= manager_asset('media/script/element-manifest-view.js') ?>" type="text/javascript"></script>
<script src="<?= manager_asset('media/script/element-properties.js') ?>" type="text/javascript"></script>
<script type="text/javascript">
    function duplicaterecord() {
        if (confirm(<?= js_literal(stripcslashes(lang('confirm_duplicate_record'))) ?>)) {
            documentDirty = false;
            EvoCsrf.post("index.php?id=<?= $id ?>&a=98");
        }
    }

    function deletedocument() {
        if (confirm(<?= js_literal(stripcslashes(lang('confirm_delete_snippet'))) ?>)) {
            documentDirty = false;
            EvoCsrf.post("index.php?id=" + document.mutate.id.value + "&a=25");
        }
    }

    function setTextWrap(ctrl, b) {
        if (!ctrl) return;
        ctrl.wrap = (b) ? "soft" : "off";
    }

</script>

<form name="mutate" id="mutate" method="post" action="index.php?a=24" enctype="multipart/form-data">
    <?php
    // invoke OnSnipFormPrerender event
    $tmp = ["id" => $id];
    $evtOut = evo()->invokeEvent("OnSnipFormPrerender", $tmp);
    if (is_array($evtOut)) {
        echo implode("", $evtOut);
    }
    ?>
    <input type="hidden" name="id" value="<?= (int) entity('id') ?>">
    <input type="hidden" name="mode" value="<?= hsc(EvoFormFlow::mode('snippet')) ?>">

    <h1><?= lang('snippet_title') ?></h1>

    <div id="actions">
        <ul class="actionButtons">
            <?php if (!manager()->isElementFormReadOnly('snippet')) : ?>
                <li class="primary">
                    <a href="#"
                        onclick="documentDirty=false;var f=document.getElementById('mutate');f.noValidate=true;f.requestSubmit();">
                        <?= lang('update') ?>
                    </a>
                    <span class="and"> + </span>
                    <select id="after_save" name="after_save">
                        <?= EvoFormFlow::afterSaveOptions(EvoFormFlow::requestedAfterSave(), true) ?>
                    </select>
                </li>
            <?php endif; ?>
            <?php
            if ((int) manager()->action === 22) {
                if (evo()->hasPermission('new_snippet')) {
                    echo manager()->ab([
                        'onclick' => 'duplicaterecord();',
                        'label' => lang('duplicate')
                    ]);
                }
                if (evo()->hasPermission('delete_snippet')) {
                    echo manager()->ab([
                        'onclick' => 'deletedocument();',
                        'label' => lang('delete')
                    ]);
                }
            }
            echo manager()->ab([
                'onclick' => hsc('EvoShell.go(' . js_literal(EvoFormFlow::closeUrl('snippet')) . ');'),
                'label' => lang('cancel')
            ]);
            ?>
        </ul>
    </div>

    <div class="sectionBody">
        <?= EvoElementPropertiesForm::fileNotice('snippet', $storedRow) ?>
        <div class="tab-pane" id="snippetPane">
            <!-- General -->
            <div class="tab-page" id="tabSnippet">
                <h2 class="tab"><?= lang('settings_general') ?></h2>
                <table>
                    <?= EvoFieldRow::render([
                        'label' => lang('snippet_name'),
                        'body' => '[[<input name="name" type="text" maxlength="100" value="' . hsc(entity('name')) . '" class="field-fixed-width" style="width:300px;">]]',
                    ]) ?>
                    <?= EvoElementPropertiesForm::bodyRow('snippet', $storedRow) ?>
                </table>
                <!-- PHP text editor start -->
                <div class="code-editor">
                    <div class="code-editor-header">
                        <span class="code-editor-title"><?= lang('snippet_code') ?></span>
                        <span class="code-editor-options"><?= lang('wrap_lines') ?>
                            <input name="wrap" type="checkbox" checked="checked"
                                onclick="setTextWrap(this.closest('.code-editor').querySelector('textarea'),this.checked)" /></span>
                    </div>
                    <?php
                    if ($isFileBody) {
                        $code = trim(hsc((string) EvoElementBody::fileBody($storedRow)));
                    } elseif (isset($content['snippet'])) {
                        $code = trim(hsc(entity('snippet')));
                    } elseif (isset($content['post'])) {
                        $code = trim(hsc(entity('post')));
                    } else {
                        $code = '';
                    }
                    ?>
                    <textarea class="phptextarea" dir="ltr" <?= $isFileBody ? 'readonly' : 'name="post"' ?> style="width:100%; height:370px;"
                        wrap="soft"><?= $code ?></textarea>
                </div>
                <!-- PHP text editor end -->
            </div>

            <!-- Settings -->
            <div class="tab-page" id="tabConfig">
                <h2 class="tab"><?= lang('settings_config') ?></h2>
                <table>
                    <?php

                    ob_start();
                    ?>
                    <select name="categoryid" style="width:300px;">
                        <?= manager()->elementCategoryOptions(entity('category')) ?>
                    </select>
                    <?php
                    echo EvoFieldRow::render([
                        'label' => lang('existing_category'),
                        'body' => ob_get_clean(),
                    ]);

                    // 新しいカテゴリの行は、element-category.js が表示を切り替える
                    ob_start();
                    ?>
                    <input name="newcategory" type="text"
                        maxlength="45" value="<?= hsc(entity('newcategory', '')) ?>"
                        class="field-fixed-width"
                        style="width:300px;">
                    <?php
                    echo EvoFieldRow::render([
                        'field' => 'newcategory',
                        'label' => lang('new_category'),
                        'body' => ob_get_clean(),
                        'attr' => ['id' => 'newcategry', 'style' => 'display:none;'],
                    ]);

                    ob_start();
                    ?>
                    <textarea name="description"
                        style="height:4em;"><?= hsc(entity('description')) ?></textarea>
                    <?php
                    echo EvoFieldRow::render([
                        'label' => lang('snippet_desc'),
                        'body' => ob_get_clean(),
                    ]);

                    // 識別子・バージョン・manifest.json の場所・作成日時・更新日時（要素そのものの情報）
                    echo EvoElementPropertiesForm::render('snippet', $storedRow);

                    $snippetErrorReporting = entity('error_reporting', EvoErrorReporting::INHERIT);
                    echo EvoFieldRow::render([
                        'label' => lang('a17_error_reporting_title'),
                        'body' => EvoErrorReporting::radios((string)$snippetErrorReporting),
                        'help' => lang('a17_error_reporting_msg'),
                    ]);

                    ?>
                </table>
            </div>

            <!-- Properties -->
            <?php
            $from = "[+prefix+]site_modules AS sm " .
                "INNER JOIN [+prefix+]site_module_depobj AS smd ON smd.module=sm.id AND smd.type=40 " .
                "INNER JOIN [+prefix+]site_snippets AS ss ON ss.id=smd.resource ";
            $ds = db()->select(
                'sm.id,sm.name,sm.guid',
                $from,
                "smd.resource='{$id}' AND sm.enable_sharedparams='1'",
                'sm.name'
            );
            $importRow = '';
            if (db()->count($ds) > 0) {
                $options = '';
                while ($row = db()->getRow($ds)) {
                    $options .= '<option value="' . hsc($row['guid']) . '"' . (entity('moduleguid') == $row['guid'] ? " selected='selected'" : "") . ">" . hsc($row['name']) . "</option>";
                }
                $importRow = EvoFieldRow::render([
                    'label' => lang('import_params'),
                    'body' => '<select name="moduleguid" style="width:300px;">' . $options . '</select>',
                    'help' => lang('import_params_msg'),
                ]);
            }
            echo EvoElementPropertiesForm::tab('snippet', $storedRow, $content, $importRow);
            ?>
            <div class="tab-page" id="tabHelp">
                <h2 class="tab">ヘルプ</h2>
                <?= lang('snippet_msg') ?>
            </div>
        </div>
    </div>
    <?php
    // invoke OnSnipFormRender event
    $tmp = ["id" => $id];
    $evtOut = evo()->invokeEvent("OnSnipFormRender", $tmp);
    if (is_array($evtOut)) {
        echo implode("", $evtOut);
    }
    ?>
</form>

<script type="text/javascript">
    var tpstatus = <?= EvoFormFlow::rememberTab() ? 'true' : 'false' ?>;
    tpSnippet = new WebFXTabPane(document.getElementById("snippetPane"), tpstatus);
    // EvoShell は再表示時にこの script を同じ window で再実行するため、変数は関数の中に置く
    (function() {
        <?php if (manager()->isElementFormReadOnly('snippet')) : ?>
        EvoElementReadonly.apply(document.forms['mutate']);
        <?php endif; ?>
        EvoElementCategory.init(document.forms['mutate']);
        EvoElementManifestView.init(document.forms['mutate']);
        EvoPropertyDefaults.init(document.forms['mutate']);
    })();
</script>