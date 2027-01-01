<?php
/**
 * mm_inherit
 * @version 1.1 (2012-11-13)
 *
 * Inherit values from a parent.
 *
 * @uses ManagerManager plugin 0.4.
 *
 * @link http://code.divandesign.biz/modx/mm_inherit/1.1
 *
 * @copyright 2012
 */

function mm_inherit($fields, $roles = '', $templates = '')
{
    global $mm_fields;

    // if we aren't creating a new document or folder, we don't want to do this
    if (manager()->action != '85' && manager()->action != '4') {
        return;
    }

    // Are we using this rule?
    if (event()->name !== 'OnDocFormRender' || !useThisRule($roles, $templates)) {
        return;
    }

    // Get the parent info
    $parentID = request_intvar('pid') ?: request_intvar('parent');

    if (!$parentID) {
        return;
    }

    $output = "//  -------------- mm_inherit (from page $parentID) :: Begin ------------- \n";

    // if we've been supplied with a string, convert it into an array
    $fields = makeArray($fields);
    foreach ($fields as $field) {
        // get some info about the field we are being asked to use
        if (!isset($mm_fields[$field]['dbname'])) {
            continue;     // If it's not something stored in the database, don't get the value
        }

        // 開き直した画面（テンプレートの切り替え・入力エラー）では、利用者が変えた欄を親の値に戻さない
        if (mm_field_changed($field)) {
            continue;
        }

        $dbname = $mm_fields[$field]['tv'] ? $field : $mm_fields[$field]['dbname'];
        $newvalue = mm_parent_value($dbname, $parentID);

        if (empty($newvalue)) {
            continue;
        }

        $input = js_literal(mmFieldSelector($field));

        // change は起こさない
        switch ($field) {
            case 'log':
            case 'hide_menu':
            case 'show_in_menu':
            case 'is_folder':
            case 'is_richtext':
            case 'searchable':
            case 'cacheable':
            case 'published':
                $output .= mm_check_script($dbname, (bool)$newvalue);
                break;

            case 'pub_date':
            case 'unpub_date':
                $format = evo()->toDateFormat(null, 'formatOnly') . ' %H:%M:%S';
                $output .= sprintf('MM.setValue(%s, %s);', $input, js_literal(evo()->mb_strftime($format, $newvalue))) . "\n";
                break;

            default:
                $output .= sprintf('MM.setField(%s, %s);', $input, js_literal($newvalue)) . "\n";
                break;
        }
    }

    $output .= "//  -------------- mm_inherit (from page $parentID) :: End ------------- \n";

    event()->output($output . "\n");
}

/**
 * 親の項目・TV の値を、入力欄に入れる形で返す（TV の出力ウィジェットは通さない。複数の値は || で区切る）。無ければ空文字
 */
function mm_parent_value($name, $parentID)
{
    // 公開中の親が無ければ、非公開の親を探す
    $rows = evo()->getTemplateVars([$name], '*', $parentID) ?: evo()->getTemplateVars([$name], '*', $parentID, 0);
    foreach ($rows ?: [] as $row) {
        if ($row['name'] !== $name) {
            continue;
        }
        if (!isset($row['type'])) {
            return (string)$row['value'];
        }
        // バインディングは解決する
        return (string)evo()->tvProcessor(
            ['display' => '', 'display_params' => '', 'docid' => $parentID, 'sep' => '||'] + $row
        );
    }
    return '';
}
