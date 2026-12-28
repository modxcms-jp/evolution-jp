<?php
if (!isset($modx) || !evo()->isLoggedin()) {
    exit;
}
// サイドバーのエレメントの区画（header.inc.php が描く）。行は、区画を初めて出したときに element-tree.js が取る。
// ツリーの共通の部品（evo-tree.js）は、先に描く tree.php が読み込む
require_once MODX_CORE_PATH . 'element_list.class.inc.php';
require_once MODX_CORE_PATH . 'element_trash_list.class.inc.php';
include_once MODX_CORE_PATH . 'controls/contextmenu.php';

$elementTypes = array_keys(EvoElementList::entrances());
// 種類 => 編集の画面の番号（今開いているエレメントの行を探す）と、一覧・編集・カテゴリーの画面の番号（保存のあとに読み直す）
$elementTreeConfig = [
    'edit' => [],
    'list' => [],
    'screens' => [EvoFormFlow::screen('category', 'close')],
    // 名前を変えると本文の中の呼び出しのタグも書き換わる種類と、その本文を編集する画面
    'tagTypes' => [],
    'tagScreens' => [EvoFormFlow::screen('document', 'edit'), EvoFormFlow::screen('template', 'edit'), EvoFormFlow::screen('chunk', 'edit')],
    // 保存できる種類（名前とカテゴリーを変えられる）
    'savable' => [],
    // カテゴリーの名前を変えられるか・名前の長さの上限
    'renameCategory' => manager()->canSaveAnyElement(),
    'categoryMaxLength' => EvoElementCategory::NAME_MAX_LENGTH,
    'menu' => [],
    'rtl' => globalv('modx_textdir') === 'rtl',
    'text' => [
        'unsaved' => lang('element_tree_unsaved'),
        'failed' => lang('element_tree_failed'),
        'category' => lang('element_op_category_choose'),
        'newCategory' => lang('element_tree_new_category'),
        'name' => lang('name'),
        'undo' => lang('notice_undo'),
    ],
    // ゴミ箱の画面で戻したあとも行を取り直す。ボタンの見た目は、件数を行の応答で受けて element-tree.js が書き換える
    'trash' => [
        'screen' => EvoElementTrashList::SCREEN,
        'url' => EvoElementTrashList::url(),
        'label' => lang('element_trash_link'),
        'icon' => style('empty_recycle_bin'),
        'iconEmpty' => style('empty_recycle_bin_empty'),
    ],
];
$elementRowMenus = '';
$elementMenu = (new ContextMenu('evoElementMenu', 180))->forButton();
$hasElementMenu = false;
foreach ($elementTypes as $type) {
    $newUrl = EvoElementList::newUrl($type);
    $elementTreeConfig['edit'][$type] = EvoFormFlow::screen($type, 'edit');
    $elementTreeConfig['list'][$type] = EvoFormFlow::screen($type, 'close');
    $elementTreeConfig['screens'][] = EvoFormFlow::screen($type, 'new');
    if ($newUrl !== null) {
        $elementMenu->addLink(lang(EvoElementTypes::get($type)['list']['new_label']), $newUrl);
        $hasElementMenu = true;
    }
    if (manager()->can("element.{$type}.save")) {
        $elementTreeConfig['savable'][] = $type;
    }
    if (isset(EvoElementTypes::get($type)['name_tags'])) {
        $elementTreeConfig['tagTypes'][] = $type;
    }
    // 行のメニュー。項目は種類と権限で違うので、種類ごとに 1 つ描く。確認の文の {name} は element-tree.js が名前に置き換える
    $rowMenu = new ContextMenu("evoElementRowMenu-{$type}", 180);
    $rowMenu->addTitle();
    $rowMenu->addItems(EvoElementList::menuItems($type, EvoElementTypes::operations($type), true), 'EvoElementTree.menu');
    $elementRowMenus .= $rowMenu->render();
    $elementTreeConfig['menu'][$type] = ['hide' => EvoElementList::menuHide($type), 'operations' => [
        'duplicate' => [
            'url' => EvoFormFlow::url(['a' => EvoElementTypes::get($type)['actions']['duplicate'], 'format' => 'json']),
            'title' => lang('duplicate'),
            'confirm' => sprintf(lang('element_list_confirm_duplicate'), '{name}'),
        ],
    ]];
    foreach (EvoElementTypes::operations($type) as $name => $operation) {
        $elementTreeConfig['menu'][$type]['operations'][$name] = [
            'url' => EvoFormFlow::url(['a' => 144, 'type' => $type, 'op' => $name, 'format' => 'json']),
            'title' => lang($operation['label']),
            'confirm' => isset($operation['confirm_one']) ? sprintf(lang($operation['confirm_one']), '{name}') : '',
            'reload' => EvoElementTypes::reloadsManager($type, $name),
        ];
    }
}
if ($elementTreeConfig['renameCategory']) {
    $rowMenu = new ContextMenu('evoElementRowMenu-category', 180);
    $rowMenu->addTitle();
    $rowMenu->addItems([['key' => 'rename', 'text' => lang('rename'), 'icon' => style('icons_rename'), 'separator' => false]], 'EvoElementTree.menu');
    $elementRowMenus .= $rowMenu->render();
}
foreach ($elementTypes as $type) {
    foreach (EvoElementList::extraLinks($type) as $link) {
        $elementMenu->addLink($link['label'], $link['url'], $link['modal'] ? ['data-modal' => ''] : []);
        $hasElementMenu = true;
    }
}
if (manager()->canOpenRoute(143)) {
    $elementMenu->addLink(lang('categories'), EvoFormFlow::closeUrl('category'));
    $hasElementMenu = true;
}
?>
<section id="elementPane" data-sidebar-view="elements" data-tree-config="<?= hsc(json_encode($elementTreeConfig)) ?>" aria-label="<?= hsc(lang('elements')) ?>" hidden>
<?php if ($elementTypes) { ?>
    <div class="treeframebody">
        <div class="tree-toolbar sidebar-heading">
            <span class="sidebar-heading__title"><?= hsc(lang('elements')) ?></span>
            <button type="button" class="treeButton sidebar-heading__menu" id="elementRefresh" aria-label="<?= hsc(lang('element_tree_refresh')) ?>" title="<?= hsc(lang('element_tree_refresh')) ?>"><?= style('refresh_tree') ?></button>
            <?php if (EvoElementTrashList::types()) { ?>
                <a id="elementTrash"></a>
            <?php } ?>
            <?php if ($hasElementMenu) { ?>
                <button type="button" class="treeButton sidebar-heading__menu" <?= $elementMenu->buttonAttributes() ?> aria-label="<?= hsc(lang('row_menu')) ?>" title="<?= hsc(lang('row_menu')) ?>"><span aria-hidden="true">…</span></button>
                <?= $elementMenu->render() ?>
            <?php } ?>
        </div>
        <div id="elementHolder" class="tree-holder is-trim-title">
            <div role="tree" aria-label="<?= hsc(lang('elements')) ?>">
                <div id="elementRoot" role="group"></div>
            </div>
        </div>
    </div>
    <?= $elementRowMenus ?>
    <script src="<?= manager_asset('media/script/element-tree.js') ?>"></script>
    <script>EvoElementTree.init();</script>
<?php } ?>
    <script>EvoSidebar.sync();</script>
</section>
