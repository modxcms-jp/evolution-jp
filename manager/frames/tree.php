<?php
if (!isset($modx) || !evo()->isLoggedin()) {
    exit;
}

$esc_request = getv() ? db()->escape(getv()) : [];

// ゴミ箱。開いているか（セッション tree_trash_open）はログアウトまで覚え、空なら閉じる。
// 描き直したあとの見た目は resource-tree.js の syncTrash() が根の印（nodes.php）にそろえる
include_once MODX_CORE_PATH . 'controls/resource_tree.class.php';
$trashCount = ResourceTree::trashCount();
$trashOpen = $trashCount > 0 && sessionv('tree_trash_open');
// 並べ替えをまだ選んでいなければ、既定の並びを選んだことにする
[$sortby, $sortdir] = explode(' ', ResourceTree::sortKey());
sessionv('*tree_sortby', sessionv('tree_sortby') ?: $sortby);
sessionv('*tree_sortdir', sessionv('tree_sortdir') ?: $sortdir);
// 開閉をまだ覚えていなければ、許可するリソースの範囲までの祖先を開いたことにする（すべて閉じた空の状態は、そのまま使う）
if (sessionv('openedArray') === null) {
    sessionv('*openedArray', config('allowed_parents') ? manager()->allowedParentAncestorIds() : []);
}

// resource-tree.js の EvoResourceTree.init() に渡す値。文言は、言語ファイルの \n を改行に戻してから渡す
$treeConfig = [
    // ツリーの断片を開けない利用者（ManagerAPI::ROUTE_OPERATIONS の 1/nodes）は、行を読み込まない
    'canLoad' => manager()->canOpenRoute(1, 'nodes'),
    'canMove' => manager()->can('document.move'),
    'canRename' => manager()->can('document.rename') && !ResourceTree::namesByDate(),
    'canUseRoot' => manager()->canUseRootAsParent(),
    'rtl' => $modx_textdir === 'rtl',
    'trashIcon' => style('empty_recycle_bin'),
    'trashIconEmpty' => style('empty_recycle_bin_empty'),
    'text' => array_map('stripcslashes', [
        'trash' => lang('tree_show_deleted'),
        'trashEmpty' => lang('empty_recycle_bin_empty'),
        'trashCount' => lang('tree_trash_count'),
        'confirmEmptyTrash' => lang('confirm_empty_trash'),
        'parentFailed' => lang('unable_set_parent'),
        'linkFailed' => lang('unable_set_link'),
        'placeFailed' => lang('tree_place_failed'),
        'placeUnsaved' => lang('tree_place_unsaved'),
        'renameFailed' => lang('tree_rename_failed'),
        'renameUnsaved' => lang('tree_rename_unsaved'),
        'undoUnsaved' => lang('tree_undo_unsaved'),
    ]),
];

include_once MODX_CORE_PATH . 'controls/contextmenu.php';
$resourceMenu = null;
if (manager()->can('document.view')) {
    $resourceMenu = (new ContextMenu('evoResourceMenu', 160))->forButton();
    $resourceMenu->addLink(lang('resources_list'), 'index.php?a=120');
}
if (evo()->hasPermission('view_schedule')) {
    $resourceMenu = $resourceMenu ?: (new ContextMenu('evoResourceMenu', 160))->forButton();
    $resourceMenu->addLink(lang('menu_site_schedule'), 'index.php?a=70');
}

// シェルの部品（header.inc.php が描く。再読み込みは shell.js の reloadPartial）。単独のページとしては出さない。
// スクリプトは #treePane の外に置き、ページを読んだときに 1 回だけ動かす。OnManagerTreeInit などの出力の script から window.tree が使えるように、先に読む
?>
    <script src="<?= manager_asset('media/script/tree-dnd.js') ?>"></script>
    <script src="<?= manager_asset('media/script/evo-tree.js') ?>"></script>
    <script src="<?= manager_asset('media/script/tree-rename.js') ?>"></script>
    <script src="<?= manager_asset('media/script/resource-tree.js') ?>"></script>
<aside id="treePane" data-sidebar-view="resources" data-tree-config="<?= hsc(js_value($treeConfig)) ?>">
<?php
// invoke OnTreePrerender event
$evtOut = evo()->invokeEvent('OnManagerTreeInit', $esc_request);
if (is_array($evtOut)) {
    echo implode("\n", $evtOut);
}
?>
<div class="treeframebody">
    <div class="tree-toolbar">
        <table id="treeMenu" width="100%" border="0" cellpadding="0" cellspacing="0">
            <tr>
                <td>
                    <table cellpadding="0" cellspacing="0" border="0">
                        <tr>
                            <td><a href="#" class="treeButton" id="treeExpand" data-tree-action="expand"
                                    title="<?= lang('expand_tree') ?>"><?= style('expand_tree') ?></a>
                            </td>
                            <td hidden><a href="#" class="treeButton" id="treeCollapse" data-tree-action="collapse"
                                    title="<?= lang('collapse_tree') ?>"><?= style('collapse_tree') ?></a>
                            </td>
                            <td><a href="#" role="button" class="treeButton" id="treeAutoCollapse" aria-pressed="false"
                                    data-tree-action="auto-collapse"
                                    title="<?= lang('tree_auto_collapse') ?>"><?= style('auto_collapse_tree') ?></a>
                            </td>
                            <?php if (manager()->canCreateDocumentUnder(0)) { ?>
                                <td><a href="#" class="treeButton" id="treeNewResource"
                                        data-tree-action="new-document"
                                        title="<?= lang('add_resource') ?>"><?= style('add_doc_tree') ?></a>
                                </td>
                                <td><a href="#" class="treeButton" id="treeNewWeblink"
                                        data-tree-action="new-weblink"
                                        title="<?= lang('add_weblink') ?>"><?= style('add_weblink_tree') ?></a>
                                </td>
                            <?php } ?>
                            <td><a href="#" class="treeButton" id="treeRefresh" data-tree-action="refresh"
                                    title="<?= lang('refresh_tree') ?>"><?= style('refresh_tree') ?></a>
                            </td>
                            <td><a href="#" class="treeButton" id="treeSort" data-tree-action="sorter"
                                    title="<?= lang('sort_tree') ?>"><?= style('sort_tree') ?></a></td>
                            <td><a href="#" role="button" id="treeTrash"
                                    class="<?= $trashCount ? 'treeButton' : 'treeButtonDisabled' ?><?= $trashOpen ? ' is-active' : '' ?>"
                                    aria-pressed="<?= $trashOpen ? 'true' : 'false' ?>"
                                    aria-disabled="<?= $trashCount ? 'false' : 'true' ?>" aria-controls="treeTrashPanel"
                                    data-tree-action="trash"
                                    title="<?= lang($trashCount ? 'tree_show_deleted' : 'empty_recycle_bin_empty') ?>"><?= style($trashCount ? 'empty_recycle_bin' : 'empty_recycle_bin_empty') ?></a>
                            </td>
                        </tr>
                    </table>
                </td>
                <td align="right">
                    <table cellpadding="0" cellspacing="0" border="0">
                        <tr>
                            <?php if (manager_tree_narrow()) { ?>
                                <td class="tree-pin-cell"><a href="#" role="button" class="treeButton" id="treePin" aria-pressed="false"
                                        data-tree-action="pin"
                                        title="<?= lang('tree_pin') ?>"><?= style('pin_tree') ?></a>
                                </td>
                            <?php } ?>
                            <?php if ($resourceMenu) { ?>
                                <td><button type="button" class="treeButton sidebar-heading__menu" <?= $resourceMenu->buttonAttributes() ?> aria-label="<?= hsc(lang('row_menu')) ?>" title="<?= hsc(lang('row_menu')) ?>"><span aria-hidden="true">…</span></button><?= $resourceMenu->render() ?></td>
                            <?php } ?>
                            <td><a href="#" class="treeButton" id="treeHide" data-tree-action="hide"
                                    title="<?= lang('hide_tree') ?>"><?= style('hide_tree') ?></a></td>
                        </tr>
                    </table>
                </td>
            </tr>
        </table>

        <div id="treeTrashPanel" class="tree-trash-panel"<?= $trashOpen ? '' : ' hidden' ?>>
            <span class="tree-trash-count" role="status"><?= hsc(sprintf(lang('tree_trash_count'), $trashCount)) ?></span>
            <?php if (evo()->hasPermission('empty_trash')) { ?>
                <button type="button" class="button tree-trash-empty" data-tree-action="empty-trash"><?= lang('empty_recycle_bin') ?></button>
            <?php } ?>
        </div>

        <div id="floater">
            <button
                type="button"
                class="tree-sorter-close"
                data-tree-action="close-sorter"
                aria-label="<?= htmlspecialchars(lang('close'), ENT_QUOTES, $modx_manager_charset) ?>"
                title="<?= htmlspecialchars(lang('close'), ENT_QUOTES, $modx_manager_charset) ?>"
            >×</button>
            <form name="sortFrm" id="sortFrm">
                <table style="width:100%;border:none;padding:0;margin:0">
                    <tr>
                        <td style="padding-left: 10px;padding-top: 1px;" colspan="2">
                            <select name="sortby">
                                <?php foreach (ResourceTree::sortOptions() as $column => $label) { ?>
                                    <option value="<?= $column ?>"<?= sessionv('tree_sortby') === $column ? ' selected' : '' ?>><?= $label ?></option>
                                <?php } ?>
                            </select>
                        </td>
                    </tr>
                    <tr>
                        <td width="99%" style="padding-left: 10px;padding-top: 1px;">
                            <select name="sortdir">
                                <?php foreach (['DESC' => 'sort_desc', 'ASC' => 'sort_asc'] as $dir => $label) { ?>
                                    <option value="<?= $dir ?>"<?= sessionv('tree_sortdir') === $dir ? ' selected' : '' ?>><?= lang($label) ?></option>
                                <?php } ?>
                            </select>
                        </td>
                        <td width="1%"><a
                            href="#"
                            class="treeButton"
                            id="button7"
                            style="text-align:right"
                            data-tree-action="sort"
                            title="<?= lang('sort_tree') ?>"
                        ><?= lang('sort_tree') ?></a>
                        </td>
                    </tr>
                </table>
            </form>
        </div>
    </div>

    <div id="treeHolder"<?= config('manager_treepane_trim_title') ? ' class="is-trim-title"' : '' ?>>
        <?php
        // invoke OnTreeRender event
        $evtOut = evo()->invokeEvent('OnManagerTreePrerender', $esc_request);
        if (is_array($evtOut)) {
            echo implode("\n", $evtOut);
        }
        ?>
        <div role="tree" aria-label="<?= hsc(lang('resource_tree')) ?>">
            <div class="tree-root-row" role="treeitem" aria-expanded="true" aria-owns="treeRoot" tabindex="0" data-id="0" data-title="<?= hsc(config('site_name')) ?>" data-screen="120"><span aria-hidden="true"><?= style('tree_showtree') ?></span><span class="rootNode"><b><?= hsc(config('site_name')) ?></b></span></div>
            <div id="treeRoot" role="group"></div>
        </div>
        <?php
        // invoke OnTreeRender event
        $evtOut = evo()->invokeEvent('OnManagerTreeRender', $esc_request);
        if (is_array($evtOut)) {
            echo implode("\n", $evtOut);
        }
        ?>
    </div>

    <?php
    // 右クリックメニュー。項目は DocumentMenu の表から描く（一覧の行メニューと同じ定義）。押すと EvoResourceTree.menu('<キー>') を呼ぶ
    include_once(MODX_CORE_PATH . 'controls/contextmenu.php');
    include_once(MODX_CORE_PATH . 'controls/document_menu.class.php');
    $treeMenu = new ContextMenu('mx_contextmenu', 180);
    $treeMenu->addTitle();
    $treeMenu->addItems(DocumentMenu::items('tree'), 'EvoResourceTree.menu');
    echo $treeMenu->render();
    ?>
</div>
<script>EvoResourceTree.init(); EvoSidebar.sync();</script>
</aside>
