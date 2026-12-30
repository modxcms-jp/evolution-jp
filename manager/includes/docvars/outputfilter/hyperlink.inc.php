<?php
if (!defined('IN_PARSER_MODE') && !defined('IN_MANAGER_MODE')) exit();

$urls = $this->parseInput($value, '||', 'array');
$o = '';
foreach ($urls as $url) {
    // 1 列の @SELECT や「==」の無い値は、URL をそのまま表示の名前にも使う
    [$name, $url] = array_pad(is_array($url) ? $url : explode('==', $url), 2, '');
    if (!$url) $url = $name;
    if ($url) {
        if ($o) $o .= '<br />';
        $attributes = '';
        // setup the link attributes
        $attr = [
            'href' => $url,
            'title' => ($params['title'] ?? '') ? htmlspecialchars($params['title']) : $name,
            'class' => $params['linkclass'] ?? '',
            'style' => $params['linkstyle'] ?? '',
            'target' => $params['target'] ?? '',
        ];
        foreach ($attr as $k => $v) {
            $attributes .= ($v ? " {$k}=\"{$v}\"" : '');
        }
        $attributes .= ' ' . ($params['linkattrib'] ?? ''); // add extra

        // Output the link
        $o .= '<a' . rtrim($attributes) . '>' . (($params['text'] ?? '') ? htmlspecialchars($params['text']) : $name) . '</a>';
    }
}

return $o;
