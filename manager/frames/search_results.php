<?php
// サイドバーの検索（search.php）の結果。GET: 検索の画面（a=71）と同じ条件。{html, message} の JSON で返す（どちらも HTML）
if (empty($modx) || !evo()->isLoggedin()) {
    exit;
}

include_once MODX_CORE_PATH . 'controls/resource_search.class.php';
include_once MODX_CORE_PATH . 'controls/resource_icon.class.php';

// サイドバーに出す数。続きは検索の画面の表で見る
$limit = 50;

$search = ResourceSearch::fromRequest();
$total = $search->total();
if ($search->errorHtml() !== '') {
    $message = $search->errorHtml();
} elseif ($total === 0) {
    $message = hsc(lang('search_none'));
} else {
    $message = hsc(sprintf(lang($total > $limit ? 'search_count_limited' : 'search_count'), $total, $limit));
}
$asText = $search->asText();
if ($asText) {
    $message .= ' <button type="button" class="evo-link-button" data-search-query="' . hsc($asText['params']['q']) . '">'
        . hsc(sprintf(lang('search_as_text'), $asText['number'], $asText['count'])) . '</button>';
}

$html = '';
foreach ($total ? $search->rows('pagetitle ASC, id ASC', $limit) : [] as $row) {
    $excerpt = $search->excerpt($row);
    $html .= '<li><a class="sidebar-list__item search-result" href="' . hsc(ResourceSearch::screenUrl($row)) . '" title="' . hsc($row['pagetitle']) . '">'
        . ResourceIcon::html($row)
        . '<span class="search-result__body"><span class="search-result__title"><span class="' . ResourceSearch::stateClass($row) . '">' . $search->highlight((string) $row['pagetitle']) . '</span> <span class="search-result__id">[' . (int) $row['id'] . ']</span></span>'
        . ($excerpt === '' ? '' : '<span class="search-result__excerpt">' . $search->highlight($excerpt) . '</span>')
        . '</span></a></li>';
}
header('Content-Type: application/json; charset=UTF-8');
echo js_value(['html' => $html, 'message' => $message]);
