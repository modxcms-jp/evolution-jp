<?php
if (!isset($modx) || !evo()->isLoggedin()) {
    exit;
}
// サイドバーのエレメントの区画（header.inc.php が描く）。行は、区画を初めて出したときに element-tree.js が取る。
// ツリーの共通の部品（evo-tree.js）は、先に描く tree.php が読み込む
require_once MODX_CORE_PATH . 'element_list.class.inc.php';
include_once MODX_CORE_PATH . 'controls/contextmenu.php';

$elementTypes = array_keys(EvoElementList::entrances());
// 種類 => 編集の画面の番号（今開いているエレメントの行を探す）と、一覧・編集・カテゴリーの画面の番号（保存のあとに読み直す）
$elementTreeConfig = ['edit' => [], 'list' => [], 'screens' => [EvoFormFlow::screen('category', 'close')]];
$elementMenu = (new ContextMenu('evoElementMenu', 180))->forButton();
$hasElementMenu = false;
foreach ($elementTypes as $type) {
    $new = EvoFormFlow::screen($type, 'new');
    $elementTreeConfig['edit'][$type] = EvoFormFlow::screen($type, 'edit');
    $elementTreeConfig['list'][$type] = EvoFormFlow::screen($type, 'close');
    $elementTreeConfig['screens'][] = $new;
    if (manager()->canOpenRoute($new)) {
        $elementMenu->addLink(lang(EvoElementTypes::get($type)['list']['new_label']), EvoFormFlow::url(['a' => $new]));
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
            <?php if ($hasElementMenu) { ?>
                <button type="button" class="treeButton sidebar-heading__menu" <?= $elementMenu->buttonAttributes() ?> aria-label="<?= hsc(lang('row_menu')) ?>" title="<?= hsc(lang('row_menu')) ?>"><span aria-hidden="true">…</span></button>
                <?= $elementMenu->render() ?>
            <?php } ?>
        </div>
        <div id="elementHolder" class="is-trim-title">
            <div role="tree" aria-label="<?= hsc(lang('elements')) ?>">
                <div id="elementRoot" role="group"></div>
            </div>
        </div>
    </div>
    <script src="<?= manager_asset('media/script/element-tree.js') ?>"></script>
    <script>EvoElementTree.init();</script>
<?php } ?>
    <script>EvoSidebar.sync();</script>
</section>
