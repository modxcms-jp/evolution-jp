<?php
if (!isset($modx) || !evo()->isLoggedin()) {
    exit;
}
require_once MODX_CORE_PATH . 'element_trash_list.class.inc.php';
require_once MODX_CORE_PATH . 'controls/list_selection.class.php';
include_once MODX_CORE_PATH . 'controls/contextmenu.php';

// エレメントのゴミ箱。入口の権限は manager/index.php が ManagerAPI::ROUTE_OPERATIONS で確かめている。
// ここでは、見せる種類を削除の権限があるものに限る
$counts = EvoElementTrashList::counts();
$type = get_choicevar('type', EvoElementTrashList::TYPES, '');
if ($type === '') {
    $type = array_key_first(array_filter($counts) ?: $counts);
}
if (!isset($counts[$type])) {
    alert()->setError(3);
    alert()->dumpError();
}
$definition = EvoElementTypes::get($type);
$noun = lang($definition['title']);

$filters = EvoElementTrashList::filters();
$links = EvoElementTrashList::links($type, $filters);
$allRows = EvoElementTrashList::arrange(EvoElementTrashList::rows($type), $filters['q'], $links->orderby(), $links->orderdir());
$allIds = array_map('intval', array_column($allRows, 'id'));
$pager = new DataTablePager(
    count($allRows),
    (int) evo()->config('number_of_results') ?: 20,
    $links->page()
);
$rows = array_slice($allRows, $pager->offset(), $pager->limit() ?: null);
foreach ($rows as &$row) {
    $row['checkbox'] = sprintf('<input type="checkbox" name="batch[]" value="%d">', (int) $row['id']);
}
unset($row);

$columns = EvoElementTrashList::columns($type);
array_unshift($columns, EvoListSelection::column('batch[]'));
$table = new DataTable($columns, [
    'id' => 'element-trash',
    'tableClass' => 'grid',
    'rowAttributes' => static function (array $row) {
        return ['data-title' => (string) $row['name']];
    },
    'emptyMessage' => $filters['q'] !== ''
        ? sprintf(lang('element_list_no_match'), $noun)
        : sprintf(lang('element_trash_none'), $noun),
    'selection' => EvoListSelection::options('batch[]', $allIds),
]);
$tableHtml = $table->render($rows, $links);

// まとめての操作と行のメニュー。確認と送信は一覧と同じ element-list.js（data-confirm の {n}・{name} を置き換える）
$state = EvoElementTrashList::returnParams($type);
$menuHtml = '';
$menuScript = '';
if ($rows) {
    $operations = [
        'restore' => ['label' => 'element_trash_restore', 'icon' => 'icons_undelete_resource'],
        'purge' => ['label' => 'element_trash_purge', 'icon' => 'icons_delete'],
    ];
    $buttons = '';
    $menuItems = [];
    $menuOps = [];
    foreach ($operations as $name => $operation) {
        $url = EvoFormFlow::url(['a' => EvoElementTrashList::PROCESSOR, 'type' => $type, 'op' => $name] + $state);
        $label = lang($operation['label']);
        $buttons .= sprintf(
            '<li%s><button type="submit" formaction="%s" data-element-op="%s" data-confirm="%s" data-confirm-title="%s">%s</button></li>',
            $name === 'purge' ? ' class="is-danger"' : '',
            hsc($url),
            hsc($name),
            hsc(sprintf(lang("element_trash_confirm_{$name}"), '{n}', hsc($noun))),
            hsc($label),
            hsc($label)
        );
        $menuItems[] = ['key' => $name, 'text' => $label, 'icon' => style($operation['icon']), 'separator' => $name === 'purge'];
        $menuOps[$name] = [
            'url' => $url,
            'confirm' => sprintf(lang("element_trash_confirm_{$name}_one"), '{name}'),
            'title' => $label,
        ];
    }
    $tableHtml = '<form method="post" action="index.php">' . $tableHtml
        . '<div data-selection-actions="batch[]"><ul class="actionButtons">' . $buttons . '</ul></div></form>';

    $menuId = 'element-trash-menu';
    $menu = new ContextMenu($menuId, 160);
    $menu->addItems($menuItems, 'EvoElementList.menu');
    $menuHtml = $menu->render();
    $menuScript = sprintf(
        '<script type="text/javascript">EvoElementList.initMenu(%s);</script>',
        js_value([
            'table' => 'element-trash',
            'menuId' => $menuId,
            'rtl' => globalv('modx_textdir') === 'rtl',
            'hide' => [],
            'ops' => $menuOps,
        ])
    );
}

$search = lang('search');
$tools = '<form class="child-list-tools" method="get" action="index.php">'
    . '<input type="hidden" name="a" value="' . EvoElementTrashList::SCREEN . '">'
    . '<input type="hidden" name="type" value="' . hsc($type) . '">';
if ($links->orderby() !== '') {
    $tools .= '<input type="hidden" name="orderby" value="' . hsc($links->orderby()) . '">'
        . '<input type="hidden" name="orderdir" value="' . hsc($links->orderdir()) . '">';
}
$tools .= '<input class="list-search" name="q" type="text" size="15" maxlength="100" value="' . hsc($filters['q'])
    . '" placeholder="' . hsc(lang('element_trash_search_placeholder')) . '" aria-label="' . hsc($search) . '">'
    . '<ul class="actionButtons"><li><button type="submit">' . hsc($search) . '</button></li></ul>';
if ($filters['q'] !== '') {
    $tools .= '<a href="' . hsc($links->url(['q' => null, 'page' => null])) . '" title="'
        . hsc(lang('resources_list_search_clear')) . '"><img src="' . style('icons_refresh')
        . '" alt="' . hsc(lang('resources_list_search_clear')) . '"></a>';
}
if ($links->orderby() !== '') {
    $tools .= '<a href="' . hsc($links->url(['orderby' => null, 'orderdir' => null, 'page' => null])) . '" title="'
        . hsc(lang('resources_list_reset_order')) . '"><img src="' . style('sort')
        . '" alt="' . hsc(lang('resources_list_reset_order')) . '"></a>';
}
$tools .= '</form>';

// 今見ている種類を空にする。種類の切り替えの下の行に置く
$emptyButton = '';
if ($counts[$type]) {
    $emptyButton = sprintf(
        '<ul class="actionButtons"><li><a href="%s" data-evo-post data-evo-confirm="%s" data-evo-confirm-title="%s">%s %s</a></li></ul>',
        hsc(EvoFormFlow::url(['a' => EvoElementTrashList::PROCESSOR, 'type' => $type, 'op' => 'empty'])),
        hsc(sprintf(lang('element_trash_confirm_empty'), hsc($noun), $counts[$type])),
        hsc(lang('empty_recycle_bin')),
        style('empty_recycle_bin'),
        hsc(lang('empty_recycle_bin'))
    );
}

$nav = $pager->render($links, [
    'label' => lang('pagination_label'),
    'first' => lang('pagination_table_first'),
    'last' => lang('pagination_table_last'),
]);
?>
    <script type="text/javascript" src="<?= manager_asset('media/script/data-table.js') ?>"></script>
    <script type="text/javascript" src="<?= manager_asset('media/script/element-list.js') ?>"></script>
    <h1><?= hsc(lang('element_trash_title')) ?></h1>

    <div id="actions">
        <ul class="actionButtons">
            <li><a href="<?= hsc(EvoFormFlow::closeUrl($type)) ?>"><?= lang('cancel') ?></a></li>
        </ul>
    </div>

    <div class="section">
        <div class="sectionBody" data-element-trash="<?= hsc($type) ?>">
            <div><?= hsc(lang('element_trash_intro')) ?></div>
            <nav aria-label="<?= hsc(lang('element_trash_types')) ?>">
                <ul class="actionButtons">
                    <?php foreach ($counts as $key => $count) { ?>
                        <li><a href="<?= hsc(EvoElementTrashList::url($key)) ?>"<?= $key === $type ? ' class="default" aria-current="page"' : '' ?>><?= hsc(sprintf('%s (%d)', lang(EvoElementTypes::get($key)['title']), $count)) ?></a></li>
                    <?php } ?>
                </ul>
            </nav>
            <div class="list-toolbar"><?= $tools . $emptyButton . $nav ?></div>
            <?= $menuScript ?>
            <?= $menuHtml ?>
            <?= $tableHtml ?>
            <?php if ($nav !== '') { ?>
                <div class="list-pager-bottom"><?= $nav ?></div>
            <?php } ?>
        </div>
    </div>
