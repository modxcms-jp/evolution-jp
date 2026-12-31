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

        $fieldtype = $mm_fields[$field]['fieldtype'];
        $fieldname = $mm_fields[$field]['fieldname'];
        $dbname = $mm_fields[$field]['tv'] ? $field : $mm_fields[$field]['dbname'];

        // Get this field data from the parent
        $newArray = evo()->getTemplateVarOutput($dbname, $parentID);
        if (empty($newArray)) { // If no results, check if there is an unpublished doc
            $newArray = evo()->getTemplateVarOutput($dbname, $parentID, 0);
        }
        // false when the parent's template has no such TV
        $newvalue = is_array($newArray) ? ($newArray[$dbname] ?? '') : '';

        if (empty($newvalue)) {
            continue;
        }

        $output .= "
        // fieldtype $fieldtype
        // fieldname $fieldname
        // dbname $dbname
        ";
        $date_format = evo()->toDateFormat(null, 'formatOnly');

        // fieldname の \\[\\] は CSS のエスケープなので外し、属性値を引用して組み立てる。change は起こさない
        $name = str_replace('\\', '', $fieldname);
        $input = js_literal(sprintf('input[name="%s"]', $name));

        switch ($field) {
            case 'log':
            case 'hide_menu':
            case 'show_in_menu':
                $output .= 'MM.setChecked(' . $input . ', ' . ($newvalue ? 'false' : 'true') . '); ';
                break;

            case 'is_folder':
            case 'is_richtext':
            case 'searchable':
            case 'cacheable':
            case 'published':
                $output .= 'MM.setChecked(' . $input . ', ' . ($newvalue ? 'true' : 'false') . '); ';
                break;

            case 'pub_date':
            case 'unpub_date':
                $output .= 'MM.setValue(' . $input . ', ' . js_literal(evo()->mb_strftime($date_format . ' %H:%M:%S', $newvalue)) . '); ';
                break;

            default:
                switch ($fieldtype) {
                    case 'textarea':
                        $output .= 'MM.setValue(' . js_literal(sprintf('textarea[name="%s"]', $name)) . ', ' . js_literal($newvalue) . '); ';
                        break;

                    default:
                        $output .= 'MM.setValue(' . js_literal(sprintf('%s[name="%s"]', $fieldtype, $name)) . ', ' . js_literal($newvalue) . '); ';
                        break;
                }
                break;
        }
    }

    $output .= "//  -------------- mm_inherit (from page $parentID) :: End ------------- \n";

    event()->output($output . "\n");
}
