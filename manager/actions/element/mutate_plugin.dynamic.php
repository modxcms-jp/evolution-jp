<?php
if (!isset($modx) || !evo()->isLoggedin()) {
    exit;
}

$content = manager()->openElementForm('plugin', lang('plugin'));
$id = (int) ($content['id'] ?? 0);
sessionv('*itemname', $content ? $content['name'] : 'New Plugin');

// プロパティの表は DB の行（manifest_path・properties・version）から出す。差し戻された入力は重ねない
$storedRow = $content;
// 名前の検証で差し戻されたときは、送信した入力を重ねる
$content = manager()->restoreElementFormValues($content, 'plugincode', ['disabled'], ['sysevents']);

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
<script language="JavaScript">
    Evo.ready(function() {
        <?php if (manager()->isElementFormReadOnly('plugin')) : ?>
        EvoElementReadonly.apply(document.forms['mutate']);
        <?php endif; ?>
        EvoElementCategory.init(document.forms['mutate']);
        EvoElementManifestView.init(document.forms['mutate']);
        EvoPropertyDefaults.init(document.forms['mutate']);
    });

    function duplicaterecord() {
        if (confirm(<?= js_literal(stripcslashes(lang('confirm_duplicate_record'))) ?>)) {
            documentDirty = false;
            EvoCsrf.post("index.php?id=<?= $id ?>&a=105");
        }
    }

    function deletedocument() {
        if (confirm(<?= js_literal(stripcslashes(lang('confirm_delete_plugin'))) ?>)) {
            documentDirty = false;
            EvoCsrf.post("index.php?id=" + document.mutate.id.value + "&a=104");
        }
    }

    function setTextWrap(ctrl, b) {
        if (!ctrl) return;
        ctrl.wrap = (b) ? "soft" : "off";
    }

    Evo.ready(function() {

        // Try and populate config fields from the text that is pasted in the PHP box
        const phpTextarea = document.getElementById('phptextarea');
        if (!phpTextarea || phpTextarea.readOnly) return;
        phpTextarea.addEventListener('blur', function() {

            // Get the value of the php text field
            var src = phpTextarea.value;

            // 貼り付けた DocBlock の @properties の行。保存の処理が読む（manifest.json とつながっていないときだけ）。ここでは読まない
            const legacyProperties = document.getElementById('legacyProperties');
            if (legacyProperties) legacyProperties.value = '';

            // Is  something in there?
            if (src == '') {
                // Untick all sys events
                document.querySelectorAll('input[name="sysevents[]"]').forEach(function(el) {
                    el.checked = false;
                });
                ['pluginName', 'pluginDescription'].forEach(function(id) {
                    const el = document.getElementById(id);
                    if (el) el.value = '';
                });
                const categorySelect = document.getElementById('categoryid');
                if (categorySelect) categorySelect.value = '0';
                EvoElementCategory.sync(document.forms['mutate']);
                return;
            }

            var find_block = /\/\*\*([\s\S]*)\*\//;
            var theBlock = find_block.exec(src);
            if (theBlock == null) {
                return;
            } else {
                src = theBlock[1];
            }

            var theParams = {};

            // Go through each line and transform into something useful
            var lines = src.split(/\n/);
            lines.forEach(function(theLine) {

                //theLine = theLine.search(/\s\*\s([A-Za-z0-9])/);
                var docblock_regexp = /\s\*\s(.+)/;
                theLine = docblock_regexp.exec(theLine);

                if (theLine != null) { // Does it have words on it?
                    if (!theParams.name) { // The first non-null line we come across should be the name
                        theParams.name = theLine[1];
                    } else if (!theParams.description) { // The second non-null line we come across should be the description
                        theParams.description = theLine[1];
                    } else {

                        var line_regexp = /@([A-Za-z_]+)\s+(.*)/;
                        var theLineDetail = line_regexp.exec(theLine[1]);

                        if (theLineDetail) {
                            switch (theLineDetail[1]) {
                                case 'internal':
                                    var theInternalLineDetail = line_regexp.exec(theLineDetail[2]);
                                    theParams[theInternalLineDetail[1]] = theInternalLineDetail[2];
                                    break;
                                default:
                                    theParams[theLineDetail[1]] = theLineDetail[2];
                                    break;
                            }
                        }
                    }
                }

            });

            if (legacyProperties && theParams.properties) legacyProperties.value = theParams.properties;

            // Populate the events
            if (theParams.events) {
                var events = theParams.events.split(',');

                // Untick all sys events
                document.querySelectorAll('input[name="sysevents[]"]').forEach(function(el) {
                    el.checked = false;
                });

                // The checkbox id is the event name
                events.forEach(function(i) {
                    const el = document.getElementById(i.trim());
                    if (el) el.checked = true;
                });
            }


            // Populate the name
            const nameEl = document.getElementById('pluginName');
            if (theParams.name && nameEl) nameEl.value = theParams.name;

            // Populate the description
            const descEl = document.getElementById('pluginDescription');
            if (theParams.description && descEl) descEl.value = theParams.description;

            // Select the correct dropdown value
            // @modx_category が無いときは、選択にも新しいカテゴリの欄にも触れない
            var modx_category = (theParams.modx_category || '').trim();
            if (modx_category) {
                var modx_category_found = false;
                document.querySelectorAll('#categoryid option').forEach(function(opt) {
                    opt.selected = false;
                    if (opt.value !== '-1' && opt.text.trim() == modx_category) {
                        opt.selected = true;
                        modx_category_found = true;
                    }
                });
                if (modx_category_found) {
                    EvoElementCategory.sync(document.forms['mutate']);
                } else {
                    EvoElementCategory.useNew(document.forms['mutate'], modx_category);
                }
            }

        });
    });
</script>

<form name="mutate" id="mutate" method="post" action="index.php?a=103" enctype="multipart/form-data">
    <?php
    // invoke OnPluginFormPrerender event
    $tmp = ["id" => $id];
    $evtOut = evo()->invokeEvent("OnPluginFormPrerender", $tmp);
    if (is_array($evtOut)) {
        echo implode("", $evtOut);
    }
    ?>
    <input type="hidden" name="id" value="<?= (int) entity('id') ?>">
    <input type="hidden" name="mode" value="<?= hsc(EvoFormFlow::mode('plugin')) ?>">
    <input type="hidden" name="legacy_properties" id="legacyProperties" value="<?= hsc(entity('legacy_properties', '')) ?>">

    <h1><?= lang('plugin_title') ?></h1>

    <div id="actions">
        <ul class="actionButtons">
            <?php if (!manager()->isElementFormReadOnly('plugin')) : ?>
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
            if ((int) manager()->action === 102) {
                $params = [
                    'onclick' => 'duplicaterecord();',
                    'label' => lang('duplicate')
                ];
                if (evo()->hasPermission('new_plugin')) {
                    echo manager()->ab($params);
                }
                $params = [
                    'onclick' => 'deletedocument();',
                    'label' => lang('delete')
                ];
                if (evo()->hasPermission('delete_plugin')) {
                    echo manager()->ab($params);
                }
            }
            $params = [
                'onclick' => hsc('EvoShell.go(' . js_literal(EvoFormFlow::closeUrl('plugin')) . ');'),
                'label' => lang('cancel')
            ];
            echo manager()->ab($params);
            ?>
        </ul>
    </div>
    <div class="sectionBody">
        <?= EvoElementPropertiesForm::fileNotice('plugin', $storedRow) ?>
        <div class="tab-pane" id="pluginPane">

            <!-- General -->
            <div class="tab-page" id="tabPlugin">
                <h2 class="tab"><?= lang("settings_general") ?></h2>
                <table>
                    <?php
                    echo EvoFieldRow::render([
                        'label' => lang('plugin_name'),
                        'body' => '<input id="pluginName" name="name" type="text" maxlength="100" value="' . hsc(entity('name')) . '" class="field-fixed-width" style="width:300px;">',
                    ]);
                    echo EvoElementPropertiesForm::bodyRow('plugin', $storedRow);
                    ?>
                </table>
                <!-- PHP text editor start -->
                <div class="code-editor" style="width:100%;position:relative">
                    <div class="code-editor-header">
                        <span class="code-editor-title"><?= lang('plugin_code') ?></span>
                        <span class="code-editor-options"><?= lang('wrap_lines') ?>
                            <input
                                name="wrap"
                                type="checkbox"
                                checked="checked"
                                onclick="setTextWrap(this.closest('.code-editor').querySelector('textarea'),this.checked)" />
                        </span>
                    </div>
                    <textarea
                        dir="ltr" <?= $isFileBody ? 'readonly' : 'name="post"' ?> style="width:100%; height:370px;" wrap="soft"
                        class="phptextarea"
                        id="phptextarea"><?= hsc($isFileBody ? (string) EvoElementBody::fileBody($storedRow) : entity('plugincode')) ?></textarea>
                </div>
                <!-- PHP text editor end -->
            </div>

            <div class="tab-page" id="tabInfo">
                <h2 class="tab"><?= lang('settings_config') ?></h2>
                <table>
                    <?php
                    ob_start();
                    ?>
                    <input name="disabled"
                            type="checkbox" <?= entity('disabled') == 1 ? "checked='checked'" : "" ?>
                            value="on">
                    <?php
                    echo EvoFieldRow::render([
                        'label' => entity('disabled') == 1 ? "<span class='warning'>" . lang('plugin_disabled') . "</span>" : lang('plugin_disabled'),
                        'body' => ob_get_clean(),
                    ]);


                    ob_start();
                    ?>
                    <select name="categoryid" id="categoryid" style="width:300px;">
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
                    <input name="newcategory"
                        id="newcategory" type="text"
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
                    <textarea id="pluginDescription" name="description"
                        style="height:4em;"><?= hsc(entity('description')) ?></textarea>
                    <?php
                    echo EvoFieldRow::render([
                        'label' => lang('plugin_desc'),
                        'body' => ob_get_clean(),
                    ]);

                    // 識別子・バージョン・manifest.json の場所・作成日時・更新日時（要素そのものの情報）
                    echo EvoElementPropertiesForm::render('plugin', $storedRow);

                    $pluginErrorReporting = entity('error_reporting', EvoErrorReporting::INHERIT);
                    echo EvoFieldRow::render([
                        'label' => lang('a17_error_reporting_title'),
                        'body' => EvoErrorReporting::radios((string)$pluginErrorReporting),
                        'help' => lang('a17_error_reporting_msg'),
                    ]);
                    ?>
                </table>
            </div>
            <!-- Properties -->
            <?php
            $field = 'sm.id,sm.name,sm.guid';
            $from = '[+prefix+]site_modules sm ' .
                'INNER JOIN [+prefix+]site_module_depobj smd ON smd.module=sm.id AND smd.type=30 ' .
                'INNER JOIN [+prefix+]site_plugins sp ON sp.id=smd.resource';
            $where = sprintf("smd.resource='%d' AND sm.enable_sharedparams='1'", $id);
            $ds = db()->select($field, $from, $where, 'sm.name');
            $importRow = '';
            if (db()->count($ds) > 0) {
                $options = '';
                while ($row = db()->getRow($ds)) {
                    $options .= '<option value="' . hsc($row['guid']) . '"' . selected(entity('moduleguid') == $row["guid"]) . ">" . hsc($row["name"]) . "</option>";
                }
                $importRow = EvoFieldRow::render([
                    'label' => lang('import_params'),
                    'body' => '<select name="moduleguid" style="width:300px;"><option>&nbsp;</option>' . $options . '</select>',
                    'help' => lang('import_params_msg'),
                ]);
            }
            echo EvoElementPropertiesForm::tab('plugin', $storedRow, $content, $importRow);
            ?>

            <!-- System Events -->
            <div class="tab-page" id="tabEvents">
                <h2 class="tab"><?= lang("settings_events") ?></h2>
                <p><?= lang('plugin_event_msg') ?></p>
                <table class="stack-when-narrow">
                    <?php

                    // get selected events
                    if (isset($content['sysevents'])) {
                        // 差し戻された入力があれば、DB よりそちらを優先する
                        $evts = array_map('intval', (array)$content['sysevents']);
                    } elseif ($id) {
                        $evts = [];
                        $rs = db()->select('*', '[+prefix+]site_plugin_events', sprintf("pluginid='%d'", $id));
                        while ($row = db()->getRow($rs)) {
                            $evts[] = $row['evtid'];
                        }
                    } else {
                        $evts = [];
                    }

                    // display system events
                    $evtnames = [];
                    $services = [
                        "Parser Service Events",
                        "Manager Access Events",
                        "Web Access Service Events",
                        "Cache Service Events",
                        "Template Service Events",
                        "User Defined Events"
                    ];
                    $rs = db()->select('*', '[+prefix+]system_eventnames', '', 'service DESC, groupname, name');
                    if (db()->count($rs) == 0) {
                        echo '<tr><td>&nbsp;</td></tr>';
                    } else {
                        $g = 0;
                        $srvID = '';
                        $grpName = '';
                        while ($row = db()->getRow($rs)) {
                            // display records
                            if ($srvID != $row['service']) {
                                $g++;
                                $srvID = $row['service'];
                                if (count($evtnames) > 0) {
                                    echoEventRows($evtnames);
                                }
                                echo '<tr><td colspan="2"><div class="form-divider" style="margin:10px 0;"></div></td></tr>';
                                echo '<tr><td colspan="2"><b>' . "[{$g}] " . $services[$srvID - 1] . '</b></td></tr>';
                            }
                            // display group name
                            if ($grpName != $row['groupname']) {
                                $g++;
                                if (count($evtnames) > 0) {
                                    echoEventRows($evtnames);
                                }
                                echo '<tr><td colspan="2"><div class="form-divider" style="margin:10px 0;"></div></td></tr>';
                                echo '<tr><td colspan="2"><b>' . "[{$g}] " . hsc($row['groupname']) . '</b></td></tr>';
                                $grpName = $row['groupname'];
                            }
                            $evtid = $row['id'];
                            $evtnames[] = '<input name="sysevents[]" type="checkbox"' . checked(in_array(
                                $row['id'],
                                $evts
                            )) . ' value="' . $row['id'] . '" id="' . hsc($row['name']) . '"/><label for="' . hsc($row['name']) . '"' . bold(in_array(
                                $row['id'],
                                $evts
                            )) . '>' . "[{$evtid}] " . hsc($row['name']) . '</label>' . "\n";
                            if (count($evtnames) == 2) {
                                echoEventRows($evtnames);
                            }
                        }
                    }
                    if (count($evtnames) > 0) {
                        echoEventRows($evtnames);
                    }

                    function echoEventRows(&$evtnames)
                    {
                        echo "<tr><td>" . implode("</td><td>", $evtnames) . "</td></tr>";
                        $evtnames = [];
                    }

                    ?>
                </table>
            </div>
            <div class="tab-page" id="tabHelp">
                <h2 class="tab">ヘルプ</h2>
                <?= lang('plugin_msg') ?>
            </div>
        </div>
    </div>
    <script>
        var tpstatus = <?= EvoFormFlow::rememberTab() ? 'true' : 'false'; ?>;
        tp = new WebFXTabPane(document.getElementById("pluginPane"), tpstatus);
    </script>
    <?php
    // invoke OnPluginFormRender event
    $tmp = ["id" => $id];
    $evtOut = evo()->invokeEvent("OnPluginFormRender", $tmp);
    if (is_array($evtOut)) {
        echo implode("", $evtOut);
    }
    ?>
</form>
<?php

function bold($cond = false)
{
    if ($cond !== false) {
        return ' style="background-color:#777;color:#fff;"';
    } else {
        return;
    }
}

function checked($cond)
{
    if ($cond) {
        return 'checked';
    }
    return '';
}

function selected($cond)
{
    if ($cond) {
        return 'selected';
    }
    return '';
}
