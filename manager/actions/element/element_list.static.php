<?php
if (!isset($modx) || !evo()->isLoggedin()) {
    exit;
}
require_once MODX_CORE_PATH . 'element_list.class.inc.php';
require_once MODX_CORE_PATH . 'element_operation.class.inc.php';
require_once MODX_CORE_PATH . 'element_trash_list.class.inc.php';
require_once MODX_CORE_PATH . 'controls/list_selection.class.php';

// 種類ごとの一覧（テンプレート・テンプレート変数・チャンク・スニペット・プラグイン）。画面の番号から種類を引く。
// 入口の権限は manager/index.php が ManagerAPI::ROUTE_OPERATIONS で確かめている
$type = EvoElementTypes::typeByListAction((int) manager()->action);
if ($type === null) {
    exit;
}
$definition = EvoElementTypes::get($type);
$list = $definition['list'];

// 一覧の状態（q・category・page・orderby・orderdir）は URL だけで決め、画面状態には覚えない。絞り込みと 1 ページ分の取得は SQL で行う
$filters = EvoElementList::filters();
$links = EvoElementList::links($type, $filters);
$allIds = EvoElementList::ids($type, $filters);
$pager = new DataTablePager(
    count($allIds),
    (int) evo()->config('number_of_results') ?: 20,
    $links->page()
);
$rows = EvoElementList::rows(
    $type,
    $filters,
    EvoElementList::orderBy($type, $links->orderby(), $links->orderdir(), $filters['q'], EvoElementList::nameMatch($type, $filters['q'])),
    $pager->offset(),
    $pager->limit()
);
$filtered = $filters['q'] !== '' || $filters['category'] !== null;

// 検索欄と、絞り込み・並べ替えの解除。子リソースの一覧（a=120）と同じ作り（shell.css の .child-list-tools）
$search = hsc(lang('search'));
$tools = '<form class="child-list-tools" method="get" action="index.php">'
    . '<input type="hidden" name="a" value="' . (int) EvoFormFlow::screen($type, 'close') . '">';
if ($links->orderby() !== '') {
    $tools .= '<input type="hidden" name="orderby" value="' . hsc($links->orderby()) . '">'
        . '<input type="hidden" name="orderdir" value="' . hsc($links->orderdir()) . '">';
}
$tools .= '<select name="category" aria-label="' . hsc(lang('categories')) . '">';
foreach (EvoElementList::categoryChoices($type) as $value => $label) {
    $selected = (string) $value === (string) $filters['category'] ? ' selected' : '';
    $tools .= '<option value="' . hsc((string) $value) . '"' . $selected . '>' . hsc($label) . '</option>';
}
$tools .= '</select>'
    . '<input class="list-search" name="q" type="text" size="15" maxlength="' . EvoElementList::KEYWORD_MAX_LENGTH
    . '" value="' . hsc($filters['q']) . '" placeholder="' . hsc(lang('element_list_search_placeholder'))
    . '" aria-label="' . $search . '">'
    . '<ul class="actionButtons"><li><button type="submit">' . $search . '</button></li></ul>';
if ($filtered) {
    $tools .= '<a href="' . hsc($links->url(['q' => null, 'category' => null, 'page' => null])) . '" title="'
        . hsc(lang('resources_list_search_clear')) . '"><img src="' . style('icons_refresh')
        . '" alt="' . hsc(lang('resources_list_search_clear')) . '"></a>';
}
if ($links->orderby() !== '') {
    $tools .= '<a href="' . hsc($links->url(['orderby' => null, 'orderdir' => null, 'page' => null])) . '" title="'
        . hsc(lang('resources_list_reset_order')) . '"><img src="' . style('sort')
        . '" alt="' . hsc(lang('resources_list_reset_order')) . '"></a>';
}
$tools .= '</form>';

$nav = $pager->render($links, [
    'label' => lang('pagination_label'),
    'first' => lang('pagination_table_first'),
    'last' => lang('pagination_table_last'),
]);
// まとめての操作（a=144）。できる操作が 1 つでもあるときだけ、行にチェックボックスを付け、選んだときの帯にボタンを並べる
$operations = $rows ? EvoElementOperation::available($type) : [];
$columns = EvoElementList::columns($type);
if ($operations) {
    array_unshift($columns, EvoListSelection::column('batch[]'));
    foreach ($rows as &$row) {
        $row['checkbox'] = sprintf('<input type="checkbox" name="batch[]" value="%d">', (int) $row['id']);
    }
    unset($row);
}
$table = new DataTable($columns, [
    'id' => 'element-list',
    'tableClass' => 'grid',
    'rowAttributes' => function (array $row) use ($type) {
        return EvoElementList::rowAttributes($type, $row);
    },
    'emptyMessage' => $filtered
        ? sprintf(lang('element_list_no_match'), lang($definition['title']))
        : lang('no_results'),
    'selection' => $operations ? EvoListSelection::options('batch[]', $allIds) : null,
]);
$tableHtml = $table->render($rows, $links);
if ($operations) {
    // ボタンごとの送り先は formaction。確認は element-list.js が data-confirm の文（{n}・{category} を置き換える）で行う
    $state = EvoElementList::returnParams($type);
    $noun = lang($definition['title']);
    $buttons = '';
    foreach ($operations as $name => $operation) {
        if ($name === 'category') {
            $buttons .= '<li><select name="to_category" data-element-category aria-label="' . hsc(lang($operation['label'])) . '">';
            foreach (EvoElementList::categoryTargets() as $value => $label) {
                $buttons .= '<option value="' . hsc((string) $value) . '">' . hsc($label) . '</option>';
            }
            $buttons .= '</select></li>';
        }
        $buttons .= sprintf(
            '<li%s><button type="submit" formaction="%s" data-element-op="%s" data-confirm="%s" data-confirm-title="%s"%s>%s</button></li>',
            !empty($operation['danger']) ? ' class="is-danger"' : '',
            hsc(EvoFormFlow::url(['a' => 144, 'type' => $type, 'op' => $name] + $state)),
            hsc($name),
            hsc(sprintf(lang($operation['confirm']), '{n}', hsc($noun), '{category}')),
            hsc(lang($operation['label'])),
            $name === 'category' ? ' disabled' : '',
            hsc(lang($operation['label']))
        );
    }
    $tableHtml = '<form method="post" action="index.php">' . $tableHtml
        . '<div data-selection-actions="batch[]"><ul class="actionButtons">' . $buttons . '</ul></div></form>';
}

// 行のメニュー（EvoContextMenu.bindRows()。項目はリソースの一覧と同じ ContextMenu）。確認の文の {name} は element-list.js が名前に置き換える
$menuHtml = '';
$menuScript = '';
if ($rows) {
    include_once MODX_CORE_PATH . 'controls/contextmenu.php';
    $menuId = 'element-menu';
    $state = EvoElementList::returnParams($type);
    $menuOps = [];
    foreach (EvoElementList::menuOperations($type) as $name => $operation) {
        $menuOps[$name] = [
            'url' => EvoFormFlow::url(['a' => 144, 'type' => $type, 'op' => $name] + $state),
            'confirm' => sprintf(lang($operation['confirm_one']), '{name}'),
            'title' => lang($operation['label']),
        ];
    }
    $cm = new ContextMenu($menuId, 160);
    $cm->addItems(EvoElementList::menuItems($type, EvoElementList::menuOperations($type)), 'EvoElementList.menu');
    $menuHtml = $cm->render();
    $menuScript = sprintf(
        '<script type="text/javascript">EvoElementList.initMenu(%s);</script>',
        js_value([
            'menuId' => $menuId,
            'rtl' => globalv('modx_textdir') === 'rtl',
            'hide' => EvoElementList::menuHide($type),
            'edit' => EvoFormFlow::url(['a' => EvoFormFlow::screen($type, 'edit')]),
            'duplicate' => [
                'url' => EvoFormFlow::url(['a' => $definition['actions']['duplicate'], 'return' => 'list'] + $state),
                'confirm' => sprintf(lang('element_list_confirm_duplicate'), '{name}'),
                'title' => lang('duplicate'),
            ],
            'ops' => $menuOps,
        ])
    );
}
?>
    <script type="text/javascript" src="<?= manager_asset('media/script/data-table.js') ?>"></script>
    <script type="text/javascript" src="<?= manager_asset('media/script/element-list.js') ?>"></script>
    <h1><?= hsc(lang($list['title'])) ?></h1>

    <div id="actions">
        <ul class="actionButtons">
            <?php if (evo()->hasPermission($definition['permissions']['new'])) { ?>
                <li><a class="default" href="<?= hsc(EvoFormFlow::url(['a' => EvoFormFlow::screen($type, 'new')])) ?>"><?= lang($list['new_label']) ?></a></li>
            <?php } ?>
            <?php foreach ($list['extra_actions'] ?? [] as $extra) { ?>
                <?php if (evo()->hasPermission($extra['permission'])) { ?>
                    <li><a href="<?= hsc(EvoFormFlow::url(['a' => $extra['action']])) ?>"<?= $extra['modal'] ? ' data-modal' : '' ?>><?= lang($extra['label']) ?></a></li>
                <?php } ?>
            <?php } ?>
            <?= EvoElementTrashList::entryLink($type) ?>
            <li><a href="#" onclick="EvoShell.go('index.php?a=2');"><?= lang('cancel') ?></a></li>
        </ul>
    </div>

    <div class="section">
        <div class="sectionBody" data-element-list="<?= hsc($type) ?>">
            <div><?= lang($list['intro']) ?></div>
            <div class="list-toolbar"><?= $tools . $nav ?></div>
            <?= $menuScript ?>
            <?= $menuHtml ?>
            <?= $tableHtml ?>
            <?php if ($nav !== '') { ?>
                <div class="list-pager-bottom"><?= $nav ?></div>
            <?php } ?>
        </div>
    </div>
