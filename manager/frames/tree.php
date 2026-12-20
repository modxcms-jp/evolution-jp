<?php
if (!isset($modx) || !evo()->isLoggedin()) {
    exit;
}

$esc_request = getv() ? db()->escape(getv()) : [];

// ゴミ箱。開いているか（セッション tree_trash_open）はログアウトまで覚え、空なら閉じる。
// 描き直したあとの見た目は tree.js の syncTrash() が根の印（nodes.php）にそろえる
include_once MODX_CORE_PATH . 'controls/resource_tree.class.php';
$trashCount = ResourceTree::trashCount();
$trashOpen = $trashCount > 0 && sessionv('tree_trash_open');
// 並べ替えをまだ選んでいなければ、既定の並びを選んだことにする
[$sortby, $sortdir] = explode(' ', ResourceTree::sortKey());
sessionv('*tree_sortby', sessionv('tree_sortby') ?: $sortby);
sessionv('*tree_sortdir', sessionv('tree_sortdir') ?: $sortdir);
// 開いているフォルダーが無ければ、許可するリソースの範囲までの祖先を開いたことにする
if (!sessionv('openedArray')) {
    sessionv('*openedArray', config('allowed_parents') ? manager()->allowedParentAncestorIds() : []);
}

// tree.js の EvoResourceTree.init() に渡す値。文言は、言語ファイルの \n を改行に戻してから渡す
$treeConfig = [
    'opened' => array_values(array_filter(array_map('intval', sessionv('openedArray')))),
    // ツリーの断片を開けない利用者（ManagerAPI::ROUTE_OPERATIONS の 1/nodes）は、行を読み込まない
    'canLoad' => manager()->canOpenRoute(1, 'nodes'),
    'canMove' => manager()->can('document.move'),
    'canUseRoot' => manager()->canUseRootAsParent(),
    'rtl' => $modx_textdir === 'rtl',
    'signOpen' => style('tree_minusnode'),
    'signClosed' => style('tree_plusnode'),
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
        'undoUnsaved' => lang('tree_undo_unsaved'),
    ]),
];

// シェルの部品（header.inc.php が描く。再読み込みは shell.js の reloadPartial）。単独のページとしては出さない。
// tree.js は #treePane の外に置き、ページを読んだときに 1 回だけ動かす。OnManagerTreeInit などの出力の script から window.tree が使えるように、先に読む
?>
    <script src="<?= manager_asset('media/script/tree-dnd.js') ?>"></script>
    <script src="<?= manager_asset('media/script/tree.js') ?>"></script>
<aside id="treePane" data-tree-config="<?= hsc(js_value($treeConfig)) ?>">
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
                            <td><a href="#" class="treeButton" id="treeExpand" onclick="expandTree();return false;"
                                    title="<?= lang('expand_tree') ?>"><?= style('expand_tree') ?></a>
                            </td>
                            <td hidden><a href="#" class="treeButton" id="treeCollapse" onclick="collapseTree();return false;"
                                    title="<?= lang('collapse_tree') ?>"><?= style('collapse_tree') ?></a>
                            </td>
                            <td><a href="#" role="button" class="treeButton" id="treeAutoCollapse" aria-pressed="false"
                                    onclick="toggleTreeAutoCollapse();return false;"
                                    title="<?= lang('tree_auto_collapse') ?>"><?= style('auto_collapse_tree') ?></a>
                            </td>
                            <?php if (manager()->canCreateDocumentUnder(0)) { ?>
                                <td><a href="#" class="treeButton" id="treeNewResource"
                                        onclick="EvoShell.navigate('index.php?a=4');return false;"
                                        title="<?= lang('add_resource') ?>"><?= style('add_doc_tree') ?></a>
                                </td>
                                <td><a href="#" class="treeButton" id="treeNewWeblink"
                                        onclick="EvoShell.navigate('index.php?a=72');return false;"
                                        title="<?= lang('add_weblink') ?>"><?= style('add_weblink_tree') ?></a>
                                </td>
                            <?php } ?>
                            <td><a href="#" class="treeButton" id="treeRefresh" onclick="top.mainMenu.reloadtree();"
                                    title="<?= lang('refresh_tree') ?>"><?= style('refresh_tree') ?></a>
                            </td>
                            <td><a href="#" class="treeButton" id="treeSort" onclick="showSorter(event);return false;"
                                    title="<?= lang('sort_tree') ?>"><?= style('sort_tree') ?></a></td>
                            <td><a href="#" role="button" id="treeTrash"
                                    class="<?= $trashCount ? 'treeButton' : 'treeButtonDisabled' ?><?= $trashOpen ? ' is-active' : '' ?>"
                                    aria-pressed="<?= $trashOpen ? 'true' : 'false' ?>"
                                    aria-disabled="<?= $trashCount ? 'false' : 'true' ?>" aria-controls="treeTrashPanel"
                                    onclick="toggleTrash();return false;"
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
                                        onclick="EvoShell.toggleTreePin();return false;"
                                        title="<?= lang('tree_pin') ?>"><?= style('pin_tree') ?></a>
                                </td>
                            <?php } ?>
                            <td><a href="#" class="treeButton" id="treeHide" onclick="top.mainMenu.hideTreeFrame(true);"
                                    title="<?= lang('hide_tree') ?>"><?= style('hide_tree') ?></a></td>
                        </tr>
                    </table>
                </td>
            </tr>
        </table>

        <div id="treeTrashPanel" class="tree-trash-panel"<?= $trashOpen ? '' : ' hidden' ?>>
            <span class="tree-trash-count" role="status"><?= hsc(sprintf(lang('tree_trash_count'), $trashCount)) ?></span>
            <?php if (evo()->hasPermission('empty_trash')) { ?>
                <button type="button" class="button tree-trash-empty" onclick="emptyTrash();"><?= lang('empty_recycle_bin') ?></button>
            <?php } ?>
        </div>

        <div id="floater">
            <button
                type="button"
                class="tree-sorter-close"
                onclick="hideSorter();return false;"
                aria-label="<?= htmlspecialchars(lang('close'), ENT_QUOTES, $modx_manager_charset) ?>"
                title="<?= htmlspecialchars(lang('close'), ENT_QUOTES, $modx_manager_charset) ?>"
            >×</button>
            <form name="sortFrm" id="sortFrm" action="menu.php">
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
                            <input type="hidden" name="dt" value="<?= hsc(get_strvar('dt')) ?>"/>
                        </td>
                        <td width="1%"><a
                            href="#"
                            class="treeButton"
                            id="button7"
                            style="text-align:right"
                            onclick="updateTree();hideSorter();"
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
        <div>
            <div class="tree-root-row"><?= style('tree_showtree') ?>&nbsp;<span class="rootNode"
                    onclick="treeAction(0, <?= hsc(js_literal(config('site_name'))) ?>);"><b><?= hsc(config('site_name')) ?></b></span></div>
            <div id="treeRoot"></div>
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
    // 右クリックメニュー。項目は DocumentMenu の表から描く（一覧の行メニューと同じ定義）。押すと menuHandler('<キー>') を呼ぶ
    include_once(MODX_CORE_PATH . 'controls/contextmenu.php');
    include_once(MODX_CORE_PATH . 'controls/document_menu.class.php');
    $treeMenu = new ContextMenu('mx_contextmenu', 180);
    $treeMenu->addTitle();
    $treeMenu->addItems(DocumentMenu::items(), 'menuHandler');
    echo $treeMenu->render();
    ?>
</div>
<script>EvoResourceTree.init();</script>
</aside>
