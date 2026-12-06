<?php
if (!isset($modx) || !evo()->isLoggedin()) {
    exit;
}
global $content;
$content = manager()->openElementForm('tmplvar', ' template variable');
$id = (int) ($content['id'] ?? 0);
sessionv('*itemname', $content ? $content['caption'] : 'New Template Variable');

// 入力エラーの差し戻しでは、テンプレートの割り当てと文書グループも入力のままにする（未選択は空配列）
$content = manager()->restoreElementFormValues($content, '', ['locked'], ['template', 'document_groups']);
// 表示パラメーターの入力欄（hidden の params）は、DB の列 display_params と名前が違う
if (isset($content['params'])) {
    $content['display_params'] = $content['params'];
}

// get available RichText Editors
$RTEditors = '';
$tmp = ['forfrontend' => 1];
$evtOut = evo()->invokeEvent('OnRichTextEditorRegister', $tmp);
if (is_array($evtOut)) {
    $RTEditors = implode(',', $evtOut);
}

$form_elements = '<textarea name="elements" maxlength="65535" style="width:400px;height:110px;" class="inputBox phptextarea">' . hsc(entity('elements')) . "</textarea>\n";

$tooltip_tpl = '<img src="[+src+]" title="[+title+]" alt="[+alt+]" class="tooltip" tabindex="0" onclick="alert(this.alt);" />';
$ph = [];
$ph['src'] = style('icons_tooltip_over');
$ph['title'] = lang('tmplvars_input_option_msg');
$ph['alt'] = lang('tmplvars_input_option_msg');
$tooltip_input_option = $modx->parseText($tooltip_tpl, $ph);

function selected($cond)
{
    if ($cond) {
        return 'selected';
    }
    return '';
}

function entity($key, $default = null)
{
    global $content;
    return $content[$key] ?? $default;
}

?>
<script src="<?= manager_asset('media/script/element-category.js') ?>" type="text/javascript"></script>
<script src="<?= manager_asset('media/script/element-lock.js') ?>" type="text/javascript"></script>
<script language="JavaScript">
    function duplicaterecord() {
        if (confirm(<?= js_literal(stripcslashes(lang('confirm_duplicate_record'))) ?>) == true) {
            documentDirty = false;
            EvoCsrf.post("index.php?id=<?= $id ?>&a=304");
        }
    }

    function deletedocument() {
        if (confirm(<?= js_literal(stripcslashes(lang('confirm_delete_tmplvars'))) ?>) == true) {
            documentDirty = false;
            EvoCsrf.post("index.php?id=" + document.mutate.id.value + "&a=303");
        }
    }

    // Widget Parameters
    var widgetParams = {}; // name = description;datatype;default or list values - datatype: int, string, list : separated by comma (,)
    widgetParams['date'] = '&dateformat=Date Format;string;%Y年%m月%d日 &default=If no value, use current date;list;Yes,No;No';
    widgetParams['string'] = '&stringformat=String Format;list;Zen-Han,Han-Zen,Upper Case,Lower Case,Sentence Case,Capitalize,nl2br,Number Format,HtmlSpecialChars,HtmlEntities';
    widgetParams['delim'] = '&delim=Delimiter;string;,';
    widgetParams['hyperlink'] = '&text=Display Text;string; &title=Title;string; &linkclass=Class;string &linkstyle=Style;string &target=Target;string &linkattrib=Attributes;string';
    widgetParams['htmltag'] = '&tagoutput=Content;textarea;[+value+] &tagname=Tag Name;string;div &tagid=Tag ID;string &tagclass=Class;string &tagstyle=Style;string &tagattrib=Attributes;string';
    widgetParams['datagrid'] = '&cdelim=Column Delimiter;list;%2C,tab,||,:: &cwrap=Column Wrapper;string;" &enc=Src Encode;list;utf-8,sjis-win,sjis,eucjp-win,euc-jp,jis,auto &detecthead=Detect Header;list;first line,none;first line &cols=Column Names;string &ctype=Column Types;string &psize=Page Size;int;100 &ploc=Pager Location;list;top,bottom,both;top &pclass=Pager Class;string &head=Header Text;string &foot=Footer Text;string &tblc=Grid Class;string &chdrc=Column Header Class;string &egmsg=Empty message;string;No records found';
    widgetParams['richtext'] = '&w=Width;string;100% &h=Height;string;300px &edt=Editor;list;<?= $RTEditors ?>';
    widgetParams['image'] = '&imgoutput=Src;textarea;[+value+] &alttext=Alternate Text;string &align=Align;list;none,baseline,top,middle,bottom,texttop,absmiddle,absbottom,left,right &name=Name;string &imgclass=Class;string &id=ID;string &imgstyle=Style;string &imgattrib=Other Attribs;string';
    widgetParams['custom_widget'] = '&output=Output;textarea;[+value+]';

    // Current Params
    var currentParams = {};
    var lastdf, lastmod = {};

    function showParameters(ctrl) {
        var c, p, df, cp;
        var ar, desc, value, key, dt;

        currentParams = {}; // reset;

        if (ctrl) {
            f = ctrl.form;
        } else {
            f = document.forms['mutate'];
            if (!f) return;
            ctrl = f.display;
        }
        cp = f.params.value.split("&"); // load current setting once

        // get display format
        df = lastdf = ctrl.options[ctrl.selectedIndex].value;

        // load last modified param values
        if (lastmod[df]) cp = lastmod[df].split("&");
        for (p = 0; p < cp.length; p++) {
            cp[p] = (cp[p] + '').replace(/^\s|\s$/, ""); // trim
            ar = cp[p].split("=");
            currentParams[ar[0]] = ar[1];
        }

        // setup parameters
        tr = document.getElementById('displayparamrow');
        dp = (widgetParams[df]) ? widgetParams[df].split("&") : "";
        if (!dp) tr.style.display = 'none';
        else {
            // 値・選択肢は textContent / value で DOM に入れる（HTML の文字列にしない）
            const table = document.createElement('table');
            table.width = '400';
            table.setAttribute('style', 'margin-bottom:3px;background-color:#EEEEEE');
            table.setAttribute('cellpadding', '2');
            table.setAttribute('cellspacing', '1');
            const headRow = document.createElement('tr');
            [<?= js_literal(lang('parameter')) ?>, <?= js_literal(lang('value')) ?>].forEach(function(label) {
                const th = document.createElement('td');
                th.width = '50%';
                th.textContent = label;
                headRow.appendChild(th);
            });
            const thead = document.createElement('thead');
            thead.appendChild(headRow);
            table.appendChild(thead);

            for (p = 0; p < dp.length; p++) {
                dp[p] = (dp[p] + '').replace(/^\s|\s$/, ""); // trim
                ar = dp[p].split("=");
                const key = ar[0]; // param
                ar = (ar[1] + '').split(";");
                const desc = ar[0]; // description
                const dt = ar[1]; // data type
                let value = decode((currentParams[key]) ? currentParams[key] : (dt == 'list') ? ar[3] : (ar[2]) ? ar[2] : '');
                if (value != currentParams[key]) currentParams[key] = value;
                value = (value + '').replace(/^\s|\s$/, ""); // trim
                if (!dt) continue;

                let ctrl;
                switch (dt) {
                    case 'list': {
                        ctrl = document.createElement('select');
                        ctrl.setAttribute('height', '1');
                        ctrl.style.width = '168px';
                        const items = (ar[2] + '').split(",");
                        if (!currentParams[key] || currentParams[key] == 'undefined') {
                            currentParams[key] = items[0]; // use first list item as default
                        }
                        items.forEach(function(item) {
                            const option = document.createElement('option');
                            option.value = decode(item);
                            option.textContent = decode(item);
                            option.selected = (decode(item) == value);
                            ctrl.appendChild(option);
                        });
                        break;
                    }
                    case 'textarea':
                        ctrl = document.createElement('textarea');
                        ctrl.className = 'inputBox phptextarea';
                        ctrl.cols = 25;
                        ctrl.style.width = '320px';
                        ctrl.value = value;
                        break;
                    default: // int, float, string
                        ctrl = document.createElement('input');
                        ctrl.type = 'text';
                        ctrl.size = 30;
                        ctrl.value = value;
                        break;
                }
                ctrl.name = 'prop_' + key;
                ctrl.addEventListener('change', function() {
                    setParameter(key, dt, ctrl);
                });

                const row = document.createElement('tr');
                [desc, ctrl].forEach(function(content) {
                    const cell = document.createElement('td');
                    cell.style.backgroundColor = '#FFFFFF';
                    cell.width = '50%';
                    if (typeof content === 'string') cell.textContent = content;
                    else cell.appendChild(content);
                    row.appendChild(cell);
                });
                table.appendChild(row);
            }
            document.getElementById('displayparams').replaceChildren(table);
            tr.style.display = '';
        }
        implodeParameters();
    }

    function setParameter(key, dt, ctrl) {
        var v;
        if (!ctrl) return null;
        switch (dt) {
            case 'int':
                ctrl.value = parseInt(ctrl.value);
                if (isNaN(ctrl.value)) ctrl.value = 0;
                v = ctrl.value;
                break;
            case 'float':
                ctrl.value = parseFloat(ctrl.value);
                if (isNaN(ctrl.value)) ctrl.value = 0;
                v = ctrl.value;
                break;
            case 'list':
                v = ctrl.options[ctrl.selectedIndex].value;
                break;
            case 'textarea':
                v = ctrl.value + '';
                break;
            default:
                v = ctrl.value + '';
                break;
        }
        currentParams[key] = v;
        implodeParameters();
    }

    function resetParameters() {
        document.mutate.params.value = "";
        lastmod[lastdf] = "";
        showParameters();
    }

    // implode parameters
    function implodeParameters() {
        var v, p, s = '';
        for (p in currentParams) {
            v = currentParams[p];
            if (v) s += '&' + p + '=' + encode(v);
        }
        document.forms['mutate'].params.value = s;
        if (lastdf) lastmod[lastdf] = s;
    }

    function encode(s) {
        s = s + '';
        s = s.replace(/\;/g, '%3B'); // ;
        s = s.replace(/\=/g, '%3D'); // =
        s = s.replace(/\&/g, '%26'); // &
        s = s.replace(/\,/g, '%2C'); // ,
        s = s.replace(/\\/g, '%5C'); // \

        return s;
    }

    function decode(s) {
        s = s + '';
        s = s.replace(/\%3B/g, ';'); // =
        s = s.replace(/\%3D/g, '='); // =
        s = s.replace(/\%26/g, '&'); // &
        s = s.replace(/\%2C/g, ','); // ,
        s = s.replace(/\%5C/g, '\\'); // \

        return s;
    }

    setTimeout('showParameters()', 10);
</script>

<form name="mutate" id="mutate" method="post" action="index.php" enctype="multipart/form-data">
    <?php
    // invoke OnTVFormPrerender event
    $tmp = ['id' => $id];
    $evtOut = evo()->invokeEvent('OnTVFormPrerender', $tmp);
    if (is_array($evtOut)) {
        echo implode("", $evtOut);
    }
    ?>
    <input type="hidden" name="id" value="<?= (int) entity('id') ?>">
    <input type="hidden" name="a" value="302">
    <input type="hidden" name="mode" value="<?= hsc(EvoFormFlow::mode('tmplvar')) ?>">
    <input type="hidden" name="params" value="<?= hsc(entity('display_params')) ?>">

    <h1><?= lang('tmplvars_title');
        if ($id) {
            echo "(ID:{$id})";
        } ?></h1>

    <div id="actions">
        <ul class="actionButtons">
            <?php if (evo()->hasPermission('save_template')) : ?>
                <li id="Button1" class="mutate">
                    <a href="#"
                        onclick="documentDirty=false;var f=document.getElementById('mutate');f.noValidate=true;f.requestSubmit();">
                        <?= lang('update') ?>
                    </a><span class="and"> + </span>
                    <select id="stay" name="after_save">
                        <?= EvoFormFlow::afterSaveOptions(EvoFormFlow::requestedAfterSave(), true) ?>
                    </select>
                </li>
            <?php endif; ?>
            <?php
            if ((int) manager()->action === 301) {
                $params = [
                    'onclick' => 'duplicaterecord();',
                    'label' => lang('duplicate')
                ];
                if (manager()->can('tmplvar.duplicate')) {
                    echo manager()->ab($params);
                }
                $params = [
                    'onclick' => 'deletedocument();',
                    'label' => lang('delete')
                ];
                if (evo()->hasPermission('delete_template')) {
                    echo manager()->ab($params);
                }
            }
            $params = [
                'onclick' => "EvoShell.go('index.php?a=76');",
                'label' => lang('cancel')
            ];
            echo manager()->ab($params);
            ?>
        </ul>
    </div>

    <div class="sectionBody">
        <div class="tab-pane" id="tmplvarsPane">
            <div class="tab-page" id="tabGeneral">
                <h2 class="tab"><?= lang('settings_general') ?></h2>
                <table>
                    <?php
                    echo EvoFieldRow::render([
                        'label' => lang('tmplvars_name'),
                        'body' => '[*<input name="name" type="text" maxlength="50" value="' . hsc(entity('name')) . '" class="inputBox" style="width:300px;">*]',
                    ]);
                    echo EvoFieldRow::render([
                        'label' => lang('tmplvars_caption'),
                        'body' => '<input name="caption" type="text" maxlength="80" value="' . hsc(entity('caption')) . '" class="inputBox" style="width:300px;">',
                    ]);

                    ob_start();
                    ?>
                            <select id="type" name="type" size="1" class="inputBox" style="width:300px;">
                                <?php
                                $option = [];
                                $option['custom_tv'] = 'Custom Form';
                                $option['text'] = 'Text';
                                $option['textarea'] = 'Textarea';
                                $option['textareamini'] = 'Textarea (Mini)';
                                $option['richtext'] = 'RichText';
                                $option['dropdown'] = 'DropDown List Menu';
                                $option['listbox'] = 'Listbox (Single-Select)';
                                $option['listbox-multiple'] = 'Listbox (Multi-Select)';
                                $option['option'] = 'Radio Options';
                                $option['checkbox'] = 'Check Box';
                                $option['image'] = 'Image';
                                $option['file'] = 'File';
                                $option['url'] = 'URL';
                                $option['email'] = 'Email';
                                $option['number'] = 'Number';
                                $option['tel'] = 'Telephone';
                                $option['zipcode'] = 'Zip Code';
                                $option['date'] = 'DateTime';
                                $option['dateonly'] = 'DateOnly';
                                $option['hidden'] = 'Hidden';
                                $result = db()->select('name', '[+prefix+]site_snippets', "name like'input:%'");
                                if (0 < db()->count($result)) {
                                    while ($row = db()->getRow($result)) {
                                        $input_name = trim(substr($row['name'], 6));
                                        $option[strtolower($input_name)] = ucwords(strtolower($input_name));
                                    }
                                }
                                $result = db()->select(
                                    'name',
                                    '[+prefix+]site_plugins',
                                    "name like'input:%' and disabled!=1"
                                );
                                if (0 < db()->count($result)) {
                                    while ($row = db()->getRow($result)) {
                                        $input_name = trim(substr($row['name'], 6));
                                        $option[strtolower($input_name)] = ucwords(strtolower($input_name));
                                    }
                                }
                                if (!entity('type')) {
                                    entity('type') === 'text';
                                }
                                foreach ($option as $k => $v) {
                                    $selected = '';
                                    if (empty(entity('type'))) {
                                        $content['type'] = 'text';
                                    }
                                    if (strtolower(entity('type')) == strtolower($k)) {
                                        $selected = 'selected="selected"';
                                    }
                                    $row[$k] = '<option value="' . hsc($k) . '" ' . $selected . '>' . hsc($v) . '</option>';
                                }
                                echo implode("\n", $row);
                                ?>
                            </select>
                    <?php
                    echo EvoFieldRow::render([
                        'label' => lang('tmplvars_type'),
                        'body' => ob_get_clean(),
                    ]);

                    switch (entity('type')) {
                        case 'dropdown':
                        case 'listbox':
                        case 'listbox-multiple':
                        case 'checkbox':
                        case 'option':
                        case 'custom_tv':
                            $showOptions = true;
                            break;
                        default:
                            $showOptions = false;
                    }

                    function getInputTypeName($query) {
                        $value = db()->getValue(
                            db()->select('name', '[+prefix+]site_plugins', $query)
                        );
                        if (!$value) {
                            return '';
                        }
                        return strtolower(substr($value, 6));
                    }

                    $name1 = getInputTypeName("name like'input:%' and disabled!=1");
                    $name2 = getInputTypeName("name like'input:%'");

                    if ($name1 == entity('type') || $name2 == entity('type')) {
                        $showOptions = true;
                    }
                    // type が選択肢を持つときだけ出す。type の change で JS が表示と、見出しの visibility を切り替える
                    echo EvoFieldRow::render([
                        'label' => lang('tmplvars_elements'),
                        'body' => $form_elements . $tooltip_input_option,
                        'attr' => ['id' => 'inputoption'] + ($showOptions ? [] : ['style' => 'display:none;']),
                    ]);

                    ob_start();
                    ?>
                    <textarea name="default_text"
                        class="inputBox phptextarea" rows="5"
                        style="width:400px;"><?= hsc(entity('default_text')) ?></textarea>
                    <?php
                    echo EvoFieldRow::render([
                        'label' => lang('tmplvars_default'),
                        'body' => ob_get_clean(),
                    ]);

                    ob_start();
                    ?>
                    <select name="display" size="1" class="inputBox" style="width:400px;"
                        onchange="showParameters(this);">
                        <option value="" <?= selected(entity('display') == '') ?>>&nbsp;</option>
                        <option value="custom_widget" <?= selected(entity('display') === 'custom_widget') ?>>
                            Custom Processor
                        </option>
                        <option value="image" <?= selected(entity('display') === 'image') ?>>Image
                        </option>
                        <option value="hyperlink" <?= selected(entity('display') === 'hyperlink') ?>>
                            Hyperlink
                        </option>
                        <option value="htmltag" <?= selected(entity('display') === 'htmltag') ?>>HTML
                            Generic Tag
                        </option>
                        <option value="string" <?= selected(entity('display') === 'string') ?>>String
                            Formatter
                        </option>
                        <option value="date" <?= selected(entity('display') === 'date') ?>>Date
                            Formatter
                        </option>
                        <option value="unixtime" <?= selected(entity('display') === 'unixtime') ?>>
                            Unixtime
                        </option>
                        <option value="delim" <?= selected(entity('display') === 'delim') ?>>Delimited
                            List
                        </option>
                        <option value="datagrid" <?= selected(entity('display') === 'datagrid') ?>>
                            Data Grid
                        </option>
                    </select>
                    <?php
                    echo EvoFieldRow::render([
                        'label' => lang('tmplvars_widget'),
                        'body' => ob_get_clean(),
                    ]);

                    // パラメーターの表は #displayparams の中身を JS が置き換え、行ごと表示を切り替える
                    ob_start();
                    ?>
                    <div><a href="javascript://"
                            onclick="resetParameters(); return false"><img
                                src="<?= style('icons_refresh') ?>"
                                alt="<?= lang('tmplvars_reset_params') ?>"></a></div>
                    <?php
                    echo EvoFieldRow::render([
                        'label' => lang('tmplvars_widget_prop'),
                        'label_extra' => ob_get_clean(),
                        'body' => '<div id="displayparams">&nbsp;</div>',
                        'attr' => ['id' => 'displayparamrow'],
                    ]);
                    ?>
                </table>
            </div>

            <!-- Template Permission -->
            <div class="tab-page" id="tabPerm">
                <h2 class="tab"><?= lang('tmplvar_tmpl_access') ?></h2>
                <p><?= lang('tmplvar_tmpl_access_msg') ?></p>
                <style type="text/css">
                    #tmplvarsPane label {
                        display: block;
                    }
                </style>
                <table width="100%" cellspacing="0" cellpadding="0">
                    <?php
                    $from = '[+prefix+]site_templates as tpl';
                    $from .= " LEFT JOIN [+prefix+]site_tmplvar_templates as stt ON stt.templateid=tpl.id AND stt.tmplvarid='{$id}'";
                    $rs = db()->select('id,templatename,tmplvarid', $from);
                    ?>
                    <tr>
                        <td>
                            <?php
                            if (0 < db()->count($rs)) :
                                while ($row = db()->getRow($rs)) :
                                    if (is_array(entity('template'))) {
                                        $checked = in_array($row['id'], entity('template'));
                                    } elseif ((int) manager()->action === 300 && config('default_template') == $row['id']) {
                                        $checked = true;
                                    } elseif (get_intvar('tpl') && (int)$row['id'] === get_intvar('tpl')) {
                                        $checked = true;
                                    } else {
                                        $checked = $row['tmplvarid'];
                                    }

                                    $ph['checked'] = $checked ? 'checked' : '';
                                    $ph['id'] = $row['id'];
                                    $ph['templatename'] = hsc($row['templatename']);
                                    echo $modx->parseText(
                                        '<label><input type="checkbox" name="template[]" value="[+id+]" [+checked+] /> [[+id+]] [+templatename+]</label>',
                                        $ph
                                    );
                                endwhile;
                            endif;
                            ?>
                        </td>
                    </tr>
                </table>
            </div>

            <div class="tab-page" id="tabInfo">
                <h2 class="tab"><?= lang('settings_properties') ?></h2>
                <table>
                    <?php
                    if (evo()->hasPermission('save_template') == 1) {
                        ob_start();
                        ?>
                        <input name="locked" value="on"
                                type="checkbox" <?= entity('locked') == 1 ? "checked='checked'" : "" ?>
                                class="inputBox" />
                        <?php
                        echo EvoFieldRow::render([
                            'label' => lang('lock_tmplvars'),
                            'body' => ob_get_clean(),
                            'help' => lang('lock_tmplvars_msg'),
                        ]);
                    }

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
                        class="inputBox"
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
                        'label' => lang('tmplvars_description'),
                        'body' => ob_get_clean(),
                    ]);

                    echo EvoFieldRow::render([
                        'label' => lang('tmplvars_rank'),
                        'body' => '<input name="rank" type="text" maxlength="4" value="' . hsc(entity('rank', 0)) . '" class="inputBox" style="width:300px;">',
                    ]);
                    ?>
                </table>
            </div>

            <!-- Access Permissions -->
            <?php
            if (config('use_udperms') == 1) {
                $groupsarray = [];

                // fetch permissions for the variable
                $rs = db()->select('documentgroup', '[+prefix+]site_tmplvar_access', "tmplvarid='{$id}'");
                while ($row = db()->getRow($rs)) {
                    $groupsarray[] = $row['documentgroup'];
                }
                if (evo()->hasPermission('access_permissions')) {
            ?>
                    <div class="tab-page" id="tabAccess">
                        <h2 class="tab"><?= lang('access_permissions') ?></h2>
                        <script type="text/javascript">
                            function makePublic(b) {
                                var notPublic = false;
                                var f = document.forms['mutate'];
                                var chkpub = f['chkalldocs'];
                                var chks = f['document_groups[]'];
                                if (!chks && chkpub) {
                                    chkpub.checked = true;
                                    return false;
                                } else if (!b && chkpub) {
                                    if (!chks.length) notPublic = chks.checked;
                                    else
                                        for (i = 0; i < chks.length; i++)
                                            if (chks[i].checked) notPublic = true;
                                    chkpub.checked = !notPublic;
                                } else {
                                    if (!chks.length) chks.checked = (b) ? false : chks.checked;
                                    else
                                        for (i = 0; i < chks.length; i++)
                                            if (b) chks[i].checked = false;
                                    chkpub.checked = true;
                                }
                            }
                        </script>
                        <p><?= lang('tmplvar_access_msg') ?></p>
                        <?php
                        $chks = '';
                        $notPublic = false;
                        $rs = db()->select('name, id', '[+prefix+]documentgroup_names');
                        if (is_array(entity('document_groups'))) {
                            $groupsarray = entity('document_groups');
                        }
                        $number_of_g = 0;
                        // 消したリソースグループだけに限っていた制限（ManagerAPI::TMPLVAR_ACCESS_NO_GROUP。管理者だけが使える）。
                        // 選んだままにしておけば、ふつうに保存しても制限は残る
                        $noGroup = (string) ManagerAPI::TMPLVAR_ACCESS_NO_GROUP;
                        if (in_array($noGroup, array_map('strval', $groupsarray), true)) {
                            $notPublic = true;
                            $chks .= '<label><input type="checkbox" name="document_groups[]" value="' . $noGroup . '" checked="checked" onclick="makePublic(false)" />' . lang('tmplvar_access_no_group') . '</label>';
                            $number_of_g++;
                        }
                        while ($row = db()->getRow($rs)) {
                            $checked = in_array($row['id'], $groupsarray);
                            if ($checked) {
                                $notPublic = true;
                            }
                            $chks .= '<label><input type="checkbox" name="document_groups[]" value="' . $row['id'] . '"' . ($checked ? ' checked="checked"' : '') . ' onclick="makePublic(false)" />' . hsc($row['name']) . '</label>';
                            $number_of_g++;
                        }
                        $disabled = ($number_of_g === 0) ? 'disabled="disabled"' : '';
                        $chks = '<label><input type="checkbox" name="chkalldocs" ' . (!$notPublic ? "checked='checked'" : '') . ' onclick="makePublic(true)" ' . $disabled . ' /><span class="warning">' . lang('all_doc_groups') . '</span></label>' . $chks;
                        echo $chks;
                        ?>
                    </div>
            <?php
                }
            }
            ?>
            <div class="tab-page" id="tabHelp">
                <h2 class="tab">ヘルプ</h2>
                <?= lang('tmplvars_msg') ?>
            </div>
            <?php
            // invoke OnTVFormRender event
            $tmp = ['id' => $id];
            $evtOut = evo()->invokeEvent('OnTVFormRender', $tmp);
            if (is_array($evtOut)) {
                echo implode('', $evtOut);
            }
            ?>
        </div>
    </div>
</form>
<script>
    tpTmplvars = new WebFXTabPane(document.getElementById("tmplvarsPane"), <?= EvoFormFlow::rememberTab() ? 'true' : 'false' ?>);
    // EvoShell は再表示時にこの script を同じ window で再実行するため、変数は関数の中に置く
    (function() {
        EvoElementLock.init(document.forms['mutate'], {
            locked: <?= entity('locked') == 1 ? 'true' : 'false' ?>,
            saveButton: '#Button1'
        });
        EvoElementCategory.init(document.forms['mutate']);
    })();
    var itype = document.getElementById('type');
    if (itype) itype.addEventListener('change', function() {
        const inputOption = document.getElementById('inputoption');
        const optionHeader = document.querySelector('#inputoption > .field-label');
        const optionTextareas = document.querySelectorAll('#inputoption textarea');
        const optionValue = optionTextareas.length ? optionTextareas[0].value : undefined;
        const setOptionValue = function(value) {
            optionTextareas.forEach(function(el) {
                el.value = value;
            });
        };
        switch (itype.value) {
            case 'dropdown':
            case 'listbox':
            case 'listbox-multiple':
            case 'checkbox':
            case 'option':
            case 'custom_tv':
                <?php
                $result = db()->select('name', '[+prefix+]site_plugins', "name like'input:%' and disabled!=1");
                while ($row = db()->getRow($result)) {
                    $type = strtolower(str_replace("input:", "", $row["name"]));
                    echo "\t\t\tcase '" . $type . "':\n";
                }
                ?>
                if (inputOption) inputOption.style.display = '';
                var ctv = '<textarea name="[+name+]">[+value+]</textarea>';
                if (itype.value == 'custom_tv') {
                    if (optionHeader) optionHeader.style.setProperty('visibility', 'hidden');
                    if (optionValue == '') setOptionValue(ctv);
                } else {
                    if (optionHeader) optionHeader.style.setProperty('visibility', 'visible');
                    if (optionValue == ctv) setOptionValue('');
                }
                break;
            default:
                if (inputOption) inputOption.style.display = 'none';
        }
    });
</script>
