<?php
if (!isset($modx) || !evo()->isLoggedin()) {
    exit;
}
unset($_SESSION['itemname']); // clear this, because it's only set for logging purposes

include_once MODX_CORE_PATH . 'controls/resource_search_form.class.php';
include_once MODX_CORE_PATH . 'controls/resource_icon.class.php';
include_once MODX_CORE_PATH . 'controls/data_table.class.php';

$search = ResourceSearch::fromRequest();
?>
    <h1><?= lang('search') ?></h1>
    <div class="section">
        <div class="sectionBody"><?= ResourceSearchForm::html($search, 'search') ?></div>
    </div>
<?php
if (!getv('submitok')) {
    return;
}

// 並べ替えのキー => ORDER BY の式（リクエストの値を直接 SQL に入れない）
$sortColumns = ['id' => 'id', 'pagetitle' => 'pagetitle'];
$linkParams = ['a' => 71, 'submitok' => 1];
$links = DataTableLinks::fromRequest('index.php', $linkParams + $search->params(), array_keys($sortColumns));
// 並べ替えの指定が無いときの既定はタイトル昇順（見出しの aria-sort は付かない）
$orderby = 'pagetitle ASC, id ASC';
if ($links->orderby() !== '') {
    $dir = $links->orderdir() === 'desc' ? 'DESC' : 'ASC';
    $orderby = sprintf('%s %s, id %s', $sortColumns[$links->orderby()], $dir, $dir);
}
$total = $search->total();
$pager = new DataTablePager($total, (int) config('number_of_results') ?: 20, $links->page());
$asText = $search->asText();
?>
    <div class="section">
        <div class="sectionHeader"><?= lang('search_results') ?></div>
        <div class="sectionBody">
            <ul class="search-conds">
                <?php foreach ($search->describe() as $condition): ?>
                    <li><?= hsc($condition) ?></li>
                <?php endforeach; ?>
            </ul>
            <?php
            if ($asText) {
                printf(
                    '<p class="search-astext"><a href="index.php?%s">%s</a></p>',
                    hsc(http_build_query($linkParams + $asText['params'])),
                    hsc(sprintf(lang('search_as_text'), $asText['number'], $asText['count']))
                );
            }
            if ($search->errorHtml() !== '') {
                echo '<p class="search-target-error">' . $search->errorHtml() . '</p>';
            } elseif ($total < 1) {
                echo '<p class="search-empty">' . lang('search_empty') . '</p>';
            } else {
                $table = new DataTable(
                    [
                        [
                            'key' => 'id',
                            'label' => lang('search_results_returned_id'),
                            'sort' => 'id',
                            'class' => 'is-shrink',
                            'html' => true,
                            'format' => function ($value) {
                                return (string) (int) $value;
                            },
                        ],
                        [
                            // Google の検索結果のように、タイトル（押すと編集画面）・ページの URL・説明か本文の抜粋を 1 つの欄に
                            'key' => 'pagetitle',
                            'label' => lang('search_results_returned_title'),
                            'sort' => 'pagetitle',
                            'html' => true,
                            'format' => function ($value, array $row) use ($search) {
                                $title = sprintf(
                                    '<a class="search-hit-title" href="%s">%s %s</a>',
                                    hsc(ResourceSearch::screenUrl($row)),
                                    ResourceIcon::html($row),
                                    $search->highlight((string) $value)
                                );
                                if ($row['isfolder'] == 1) {
                                    $title .= sprintf(
                                        ' <a class="search-hit-sub" href="index.php?a=120&amp;id=%d">%s</a>',
                                        $row['id'],
                                        hsc(lang('search_view_children'))
                                    );
                                }
                                $class = ResourceSearch::stateClass($row);
                                if ($class !== '') {
                                    $title = '<span class="' . $class . '">' . $title . '</span>';
                                }
                                $url = $row['type'] === 'reference' ? '' : (string) evo()->makeUrl($row['id'], '', '', 'full');
                                $meta = '';
                                if ($url !== '') {
                                    $meta = sprintf(
                                        '<div class="search-hit-url"><span>%s</span> <a href="%s" target="previeWin" title="%s"><img src="%s" alt="%s" /></a></div>',
                                        hsc(preg_replace('@^https?://@', '', $url)),
                                        hsc($url),
                                        hsc(lang('search_view_page')),
                                        hsc(style('icons_preview_resource')),
                                        hsc(lang('search_view_page'))
                                    );
                                }
                                $snippet = $search->snippet($row);
                                $body = $snippet !== '' ? '<div class="search-hit-snippet">' . $search->highlight($snippet) . '</div>' : '';
                                return '<div class="search-hit">' . $title . $meta . $body . '</div>';
                            },
                        ],
                    ],
                    ['id' => 'search-results']
                );
                $nav = $pager->render($links, [
                    'label' => lang('pagination_label'),
                    'first' => lang('pagination_table_first'),
                    'last' => lang('pagination_table_last'),
                ]);
                // 子リソースの一覧（resources_list.static.php）と共通の .list-toolbar・.list-pager-bottom（shell.css）で、
                // 上の行は件数を左・ページ送りを右に 1 行で、下のページ送りは右に寄せる。狭いときはページ送りが下に回り込む
                echo '<div class="list-toolbar"><span class="search-results-count">' . sprintf(lang('search_results_returned_msg'), $total) . '</span>' . $nav . '</div>'
                    . $table->render($search->rows($orderby, $pager->limit(), $pager->offset()), $links)
                    . ($nav !== '' ? '<div class="list-pager-bottom">' . $nav . '</div>' : '');
            }
            ?>
        </div>
    </div>
