<?php

/**
 * @var array $_lang
 */

if (!isset($modx) || !evo()->isLoggedin()) {
    exit;
}

require_once MODX_CORE_PATH . 'element_properties_form.class.inc.php';

$content = manager()->openElementForm('chunk', lang('chunk'));
$id = (int) ($content['id'] ?? 0);
sessionv('*itemname', $content ? $content['name'] : 'New Chunk');
// manifest.json のパスと版は DB の行から出す。差し戻された入力は重ねない
$storedRow = $content;

// restore saved form
$formRestored = manager()->hasFormValues();
$content = manager()->restoreElementFormValues($content, 'snippet', ['published', 'editor_type']);
if (!$formRestored && postv('changeMode')) {
    $content = array_merge($content, array_filter(postv(), 'is_string'));
    // 外したチェックボックスは送られない
    foreach (['published', 'editor_type'] as $name) {
        $content[$name] = post_boolvar($name) ? 1 : 0;
    }
}

function entity($key, $default = null)
{
    global $content;

    if (!isset($content['published'])) {
        $content['published'] = 1;
    }
    if ($key === 'pub_date') {
        return manager()->dateInputValue($content['pub_date'] ?? '');
    }

    if ($key === 'unpub_date') {
        return manager()->dateInputValue($content['unpub_date'] ?? '');
    }

    return $content[$key] ?? $default;
}

$which_editor = config('which_editor');
if (isset($content['which_editor'])) {
    $which_editor = $content['which_editor'];
} elseif (!entity('editor_type')) {
    $which_editor = 'none';
}

// Print RTE Javascript function
?>
<script src="<?= manager_asset('media/script/element-category.js') ?>" type="text/javascript"></script>
<script src="<?= manager_asset('media/script/element-readonly.js') ?>" type="text/javascript"></script>
<script src="<?= manager_asset('media/script/element-manifest-view.js') ?>" type="text/javascript"></script>
<script>
    // Added for RTE selection
    function changeRTE() {
        var whichEditor = document.getElementById('which_editor');
        if (whichEditor) {
            for (var i = 0; i < whichEditor.length; i++) {
                if (whichEditor[i].selected) {
                    newEditor = whichEditor[i].value;
                    break;
                }
            }
        } else newEditor = '';

        documentDirty = false;
        document.mutate.a.value = <?= manager()->action ?>;
        document.mutate.which_editor.value = newEditor;
        document.mutate.changeMode.value = newEditor;
        document.mutate.submit();
    }

    function duplicaterecord() {
        if (confirm(<?= js_literal(stripcslashes(lang('confirm_duplicate_record'))) ?>)) {
            documentDirty = false;
            EvoCsrf.post("index.php?id=<?= $id ?>&a=97");
        }
    }

    function deletedocument() {
        if (confirm(<?= js_literal(stripcslashes(lang('confirm_delete_htmlsnippet'))) ?>)) {
            documentDirty = false;
            EvoCsrf.post("index.php?id=" + document.mutate.id.value + "&a=80");
        }
    }

    function resetpubdate() {
        if (document.mutate.pub_date.value != '' || document.mutate.unpub_date.value != '') {
            if (confirm(<?= js_literal(stripcslashes(lang('confirm_reset_pub_dates'))) ?>)) {
                document.mutate.pub_date.value = '';
                document.mutate.unpub_date.value = '';
            }
        }
        documentDirty = true;
    }
</script>

<form class="htmlsnippet" id="mutate" name="mutate" method="post" action="index.php" enctype="multipart/form-data">
    <?php

    // invoke OnChunkFormPrerender event
    $tmp = ['id' => $id];
    $evtOut = evo()->invokeEvent('OnChunkFormPrerender', $tmp);
    if (is_array($evtOut)) {
        echo implode('', $evtOut);
    }

    ?>
    <input type="hidden" name="a" value="79" />
    <input type="hidden" name="id" value="<?= $id ?>" />
    <input type="hidden" name="mode" value="<?= hsc(EvoFormFlow::mode('chunk')) ?>" />
    <input type="hidden" name="changeMode" value="" />

    <h1><?= lang('htmlsnippet_title') ?></h1>

    <div id="actions" class="editor-actions">
        <?php if (!manager()->isElementFormReadOnly('chunk')) : ?>
            <button type="submit" id="save" class="d-btn d-btn-sm d-btn-primary"><?= lang('update') ?></button>
            <span>+</span>
            <select id="after_save" name="after_save" class="d-select d-select-sm">
                <?= EvoFormFlow::afterSaveOptions(EvoFormFlow::requestedAfterSave(), evo()->hasPermission('new_chunk')) ?>
            </select>
        <?php endif; ?>
        <?php if ((int) manager()->action === 78 && evo()->hasPermission('new_chunk')) : ?>
            <button type="button" class="d-btn d-btn-sm" onclick="duplicaterecord();"><?= lang('duplicate') ?></button>
        <?php endif; ?>
        <?php if ((int) manager()->action === 78 && evo()->hasPermission('delete_chunk')) : ?>
            <button type="button" class="d-btn d-btn-sm d-btn-error d-btn-outline" onclick="deletedocument();"><?= lang('delete') ?></button>
        <?php endif; ?>
        <button type="button" class="d-btn d-btn-sm" onclick="<?= hsc('EvoShell.go(' . js_literal(EvoFormFlow::closeUrl('chunk')) . ');') ?>"><?= lang('cancel') ?></button>
    </div>

    <div class="d-card d-card-border d-card-sm editor-card">
        <div class="tab-pane d-card-body" id="chunkPane" data-tab-style="daisyui">
            <div class="tab-page" id="tabGeneral">
                <h2 class="tab"><?= lang('settings_general') ?></h2>
                    <?= EvoFieldRow::render([
                        'fieldset' => true,
                        'label' => lang('htmlsnippet_name'),
                        'body' => '{{<input name="name" type="text" maxlength="100" value="' . hsc(entity('name')) . '" class="d-input d-input-sm">}}',
                    ]) ?>

                <fieldset class="d-fieldset">
                    <legend class="d-fieldset-legend"><?= lang('chunk_code') ?></legend>
                    <textarea
                        dir="ltr" class="phptextarea d-textarea d-textarea-sm editor-code" name="post" id="post"
                        rows="20"><?= hsc(entity('post') ?? entity('snippet')) ?></textarea>
                </fieldset>

                <label for="which_editor"><?= lang('which_editor_title') ?></label>
                <select id="which_editor" name="which_editor" class="d-select d-select-sm"
                    onchange="gotosave=true;documentDirty=false;changeRTE();">
                    <option value="none" <?= $which_editor === 'none' ? ' selected="selected"' : '' ?>>
                        <?= lang('none') ?>
                    </option>
                    <?php
                    // invoke OnRichTextEditorRegister event
                    $evtOut = evo()->invokeEvent('OnRichTextEditorRegister');
                    if (is_array($evtOut)) {
                        foreach ($evtOut as $i => $editor) {
                            echo "\t" . '<option value="' . $editor . '"' . ($which_editor == $editor ? ' selected="selected"' : '') . '>' . $editor . "</option>\n";
                        }
                    }
                    ?>
                </select>
                <?php

                // invoke OnChunkFormRender event
                $tmp = ['id' => $id];
                $evtOut = evo()->invokeEvent('OnChunkFormRender', $tmp);
                if (is_array($evtOut)) {
                    echo implode('', $evtOut);
                }
                ?>

            </div>

            <div class="tab-page" id="tabInfo">
                <h2 class="tab"><?= lang('settings_properties') ?></h2>
                    <?php
                    ob_start();
                    ?>
                    <input
                        name="published" onclick="resetpubdate();"
                        type="checkbox" class="d-checkbox d-checkbox-sm"
                        <?= (entity('published') == 1) ? ' checked="checked"' : '' ?>
                        value="1" />
                    <?php
                    echo EvoFieldRow::render([
                        'fieldset' => true,
                        'label' => lang('chunk_opt_published'),
                        'body' => ob_get_clean(),
                    ]);

                    // 公開日・公開終了日と、日付を消すボタン
                    foreach (['pub_date' => 'page_data_publishdate', 'unpub_date' => 'page_data_unpublishdate'] as $name => $labelKey) {
                        ob_start();
                        ?>
                        <input id="<?= $name ?>" name="<?= $name ?>" type="text"
                            value="<?= entity($name) ?>" class="DatePicker d-input d-input-sm" />
                        <a class="clickable-label"
                            onclick="document.mutate.<?= $name ?>.value=''; documentDirty=true; return true;">
                            <img src="<?= style("icons_cal_nodate") ?>"
                                alt="<?= lang('remove_date') ?>" /></a>
                        <?php
                        echo EvoFieldRow::render([
                            'fieldset' => true,
                            'label' => lang($labelKey),
                            'body' => ob_get_clean(),
                        ]);
                    }


                    ob_start();
                    ?>
                    <select name="categoryid" class="d-select d-select-sm">
                        <?= manager()->elementCategoryOptions(entity('categoryid', entity('category'))) ?>
                    </select>
                    <?php
                    echo EvoFieldRow::render([
                        'fieldset' => true,
                        'label' => lang('existing_category'),
                        'body' => ob_get_clean(),
                    ]);

                    // 新しいカテゴリの行は、element-category.js が表示を切り替える
                    ob_start();
                    ?>
                    <input
                        name="newcategory"
                        type="text" maxlength="45"
                        value="<?= hsc(entity('newcategory')) ?>"
                        class="d-input d-input-sm">
                    <?php
                    echo EvoFieldRow::render([
                        'fieldset' => true,
                        'field' => 'newcategory',
                        'label' => lang('new_category'),
                        'body' => ob_get_clean(),
                        'attr' => ['id' => 'newcategry', 'style' => 'display:none;'],
                    ]);

                    ob_start();
                    ?>
                    <textarea
                        name="description"
                        class="d-textarea d-textarea-sm" rows="3"><?= hsc(entity('description')) ?></textarea>
                    <?php
                    echo EvoFieldRow::render([
                        'fieldset' => true,
                        'label' => lang('htmlsnippet_desc'),
                        'body' => ob_get_clean(),
                    ]);

                    ob_start();
                    ?>
                    <input
                        name="editor_type"
                        type="checkbox" class="d-checkbox d-checkbox-sm"
                        <?= entity('editor_type') == 1 ? ' checked="checked"' : '' ?>
                        value="1" />
                    <?php
                    echo EvoFieldRow::render([
                        'fieldset' => true,
                        'label' => lang('resource_opt_richtext'),
                        'body' => ob_get_clean(),
                    ]);

                    echo EvoElementPropertiesForm::render('chunk', $storedRow, ['fieldset' => true]);
                    ?>
            </div>
            <div class="tab-page" id="tabHelp">
                <h2 class="tab"><?= lang('help') ?></h2>
                <?= lang('htmlsnippet_msg') ?>
            </div>
        </div>
        <script>
            var tpstatus = <?=
                        EvoFormFlow::rememberTab() ? 'true' : 'false'
                        ?>;
            chunkPane = new WebFXTabPane(document.getElementById('chunkPane'), tpstatus);
        </script>
    </div>
</form>
<script>
    // EvoShell は再表示時にこの script を同じ window で再実行するため、変数は関数の中に置く
    (function() {
        <?php if (manager()->isElementFormReadOnly('chunk')) : ?>
        EvoElementReadonly.apply(document.forms['mutate']);
        <?php endif; ?>
        EvoElementCategory.init(document.forms['mutate']);
        EvoElementManifestView.init(document.forms['mutate']);
    })();
    document.getElementById('mutate').addEventListener('submit', function() {
        documentDirty = false;
    });
</script>
<?php
// invoke OnRichTextEditorInit event
if (config('use_editor') == 1) {
    $tmp = [
        'editor' => $which_editor,
        'elements' => ['post']
    ];
    $evtOut = evo()->invokeEvent('OnRichTextEditorInit', $tmp);
    if (is_array($evtOut)) {
        echo implode('', $evtOut);
    }
}
