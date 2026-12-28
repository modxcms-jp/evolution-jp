<?php

trait ModifiersMiscTrait
{
    private function applyMiscModifier($key, $value, $cmd, $opt)
    {
        global $modx;

        switch ($cmd) {
            case 'ifempty':
            case '_default':
            case 'default':
                if (empty($value)) {
                    return $opt;
                }
                break;
            case 'ifnotempty':
                if (empty($value)) {
                    return null;
                }
                if (!$this->parseValueTags) {
                    return $this->insertValue($opt, $value);
                }
                $opt = str_replace(['[+output+]', '{value}', '%s'], '[+value+]', $opt);
                $opt = evo()->parseText($opt, ['value' => $value]);
                return $opt;
            case 'datagrid':
                include_once(MODX_CORE_PATH . 'controls/data_table.class.php');
                // 見出し行なし。:datagrid(20) なら 20 件ずつのページ送り、件数なし・0 以下・数でない値は全件
                // （DataTableSettings の pageSize の決まり）。1 行目にタブがあればタブ区切り、無ければカンマ区切り
                $text = trim($value);
                $firstLine = strstr($text, "\n", true);
                if ($firstLine === false) {
                    $firstLine = $text;
                }
                $pageSize = (int) $opt;
                return DataTableSettings::render($text, [
                    'delimiter' => strpos($firstLine, "\t") !== false ? "\t" : ',',
                    'pageSize' => $pageSize,
                    'readFile' => $this->parseValueTags,
                ], $pageSize > 0 && $key !== '' ? "mdf_{$key}" : 'mdf');
            case 'rotate':
            case 'evenodd':
                if (strpos($opt, ',') === false) {
                    $opt = 'odd,even';
                }
                $_ = explode(',', $opt);
                $c = count($_);
                $i = (int)$value + $c;
                $i = $i % $c;
                return $_[$i];
            case 'takeval':
                $arr = explode(",", $opt);
                $idx = $value;
                if (!is_numeric($idx)) {
                    return $value;
                }
                return $arr[$idx] ?? '';
            case 'getimage':
                return $this->includeMdfFile('getimage');
            case 'nicesize':
                return evo()->nicesize($value);
            case 'googlemap':
            case 'googlemaps':
                if (empty($opt)) {
                    $opt = 'border:none;width:500px;height:350px;';
                }
                $tpl = '<iframe style="[+style+]" src="https://maps.google.com/maps?ll=[+value+]&output=embed&z=15"></iframe>';
                if (!$this->parseValueTags) {
                    return strtr($tpl, ['[+style+]' => $opt, '[+value+]' => $value]);
                }
                return evo()->parseText($tpl, ['style' => $opt, 'value' => $value]);
            case 'youtube':
            case 'youtube16x9':
                if (empty($opt)) {
                    $opt = 560;
                }
                return sprintf(
                    '<iframe width="%s" height="%s" src="https://www.youtube.com/embed/%s" frameborder="0" allowfullscreen></iframe>',
                    $opt,
                    round($opt * 0.5625),
                    $value
                );
            //case 'youtube4x3':%s*0.75＋25
            case 'setvar':
                $modx->placeholders[$opt] = $value;
                return '';
            case 'csstohead':
                evo()->regClientCSS($value);
                return '';
            case 'htmltohead':
                evo()->regClientStartupHTMLBlock($value);
                return '';
            case 'htmltobottom':
                evo()->regClientHTMLBlock($value);
                return '';
            case 'jstohead':
                evo()->regClientStartupScript($value);
                return '';
            case 'jstobottom':
                evo()->regClientScript($value);
                return '';
            case 'dummy':
                return $value;
        }
        return $value;
    }
}
