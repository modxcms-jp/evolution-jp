<?php
// コマンドパレットの候補（command-palette.js が、開いたときと入力のたびに取る）。
// POST: q（入力）・recent（入力が空のとき。最近開いた画面の控え）。{html, message} の JSON で返す
if (empty($modx) || !evo()->isLoggedin()) {
    exit;
}

include_once MODX_CORE_PATH . 'controls/command_palette.class.php';

$q = mb_substr(post_strvar('q'), 0, 100);
if ($q === '') {
    $items = CommandPalette::recent(post_strvar('recent'));
    $message = lang($items ? 'command_palette_recent' : 'command_palette_start');
} else {
    $items = CommandPalette::search($q);
    $count = count($items);
    $message = $count ? sprintf(lang($count < CommandPalette::LIMIT ? 'command_palette_count' : 'command_palette_limited'), $count) : lang('command_palette_none');
}
header('Content-Type: application/json; charset=UTF-8');
echo js_value(['html' => CommandPalette::html($items), 'message' => $message]);
