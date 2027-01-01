<?php
/**
 * mm_default
 * @version 1.1 (2012-11-13)
 *
 * Sets a default value for a field when creating a new document.
 *
 * @uses ManagerManager plugin 0.4.
 *
 * @link http://code.divandesign.biz/modx/mm_default/1.1
 *
 * @copyright 2012
 */

function mm_default($field, $value = '', $roles = '', $templates = '', $eval = false)
{
    global $mm_fields;

    // if we aren't creating a new document or folder, we don't want to do this
    // Which action IDs so we want to do this for?
    // 85 =
    // 4  =
    // 72 = Create new weblink

    $allowed_actions = ['85', '4', '72'];
    if (!in_array(manager()->action, $allowed_actions)) {
        return;
    }

    if (event()->name !== 'OnDocFormRender' || !useThisRule($roles, $templates)) {
        return;
    }

    // 開き直した画面（テンプレートの切り替え・入力エラー）では、利用者が変えた欄を初期値に戻さない
    $aliases = ['container' => 'is_folder', 'richtext' => 'is_richtext'];
    if (mm_field_changed($aliases[$field] ?? $field)) {
        return;
    }

// What's the new value, and does it include PHP?
    $new_value = ($eval) ? eval($value) : $value;
    if ($field === 'template' && doc('template') != $new_value) {
        // テンプレートを切り替えて読み直す。form.submit() はシェルの差し替えを通って送られる（以前の .submit() と同じ経路）。
        // submit のイベントは起こさないので、送信前の確認（mm_requireFields など）は通らない
        echo '<script>Evo.ready(function () {';
        echo 'documentDirty = false;';
        echo 'const form = document.getElementById("mutate");';
        echo 'if (!form) { return; }';
        echo 'form.querySelectorAll(\'input[name="a"]\').forEach(function (el) { el.value = 4; });';
        echo 'form.querySelectorAll(\'input[name="newtemplate"]\').forEach(function (el) { el.value = ' . (int)$new_value . '; });';
        echo 'form.submit();';
        echo '});</script>';
    }

    $output = "//  -------------- mm_default :: Begin ------------- \n";

    switch ($field) {
        case 'pub_date':
        case 'unpub_date':
            if ($new_value == '') {
                $new_value = evo()->toDateFormat(time());
            }
            $output .= sprintf(
                'MM.setValue("input[name=%s]", %s); ' . "\n",
                $field,
                js_literal($new_value)
            );
            break;

        case 'published':
            $output .= mm_check_script('published', (bool)$value);
            break;

        case 'hide_menu':
            $output .= mm_check_script('hidemenu', (bool)$value);
            break;

        case 'show_in_menu':
            // Note these are reversed from what you'd think
            $output .= mm_check_script('hidemenu', !$value);
            break;

        case 'searchable':
            $output .= mm_check_script('searchable', (bool)$value);
            break;

        case 'cacheable':
            $output .= mm_check_script('cacheable', (bool)$value);
            break;

        case 'clear_cache':
            $output .= mm_check_script('syncsite', (bool)$value);
            break;

        case 'container':
        case 'is_folder':
            $output .= mm_check_script('isfolder', (bool)$value);
            break;

        case 'is_richtext':
        case 'richtext':
            $output .= 'var originalRichtextValue = (document.getElementById("which_editor") || {}).value; ' . "\n";
            $output .= mm_check_script('richtext', (bool)$value);

            if (!$value) {
                $output .= '
                // Make the RTE displayed match the default value that has been set here
                if (originalRichtextValue&&originalRichtextValue != "none") {
                    MM.setValue("#which_editor", "none");
                    MM.fire("#which_editor", "change");
                }
                ' . "\n";
            }
            break;

        case 'log':
            // Note these are reversed from what you'd think
            $output .= mm_check_script('donthit', !$value);
            break;

        case 'content_type':
            $output .= 'MM.setValue("select[name=contentType]", ' . js_literal($new_value) . ');' . "\n";
            break;

        default:
            if (!isset($mm_fields[$field])) {
                break;
            }
            $output .= sprintf('MM.setField(%s, %s);', js_literal(mmFieldSelector($field)), js_literal($new_value)) . "\n";
            break;
    }

    $output .= "//  -------------- mm_default :: End ------------- \n";

    event()->output($output . "\n");
}
