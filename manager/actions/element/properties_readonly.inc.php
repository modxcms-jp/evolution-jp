<?php
if (!isset($modx) || !evo()->isLoggedin()) {
    exit;
}

require_once MODX_CORE_PATH . 'element_properties.class.inc.php';

/**
 * 要素のプロパティの今の値（既定値と設定値を合わせたもの）を、読むだけの表の行にして返す。
 * 値が 1 つも無ければ空文字。スニペット・プラグイン・モジュールの編集画面が使う
 *
 * @param string $label 行の見出し（言語ファイルの文）
 * @param array $content 要素の行（properties・manifest_path）
 */
function element_properties_readonly_row($label, array $content)
{
    $values = EvoElementProperties::runtimeValues($content);
    if (!$values) {
        return '';
    }
    $rows = '';
    foreach ($values as $name => $value) {
        $rows .= sprintf('<tr><td>%s</td><td>%s</td></tr>', hsc($name), hsc($value));
    }
    return EvoFieldRow::render([
        'label' => $label,
        'body' => '<table>' . $rows . '</table>',
    ]);
}
