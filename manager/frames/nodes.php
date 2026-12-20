<?php
/**
 *  Tree Nodes
 *  Build and return document tree view nodes
 *
 */
if (empty($modx) || !evo()->isLoggedin()) {
    exit;
}

if (evo()->getLoginUserType() !== 'manager') {
    exit('Not Logged In!');
}

include_once MODX_CORE_PATH . 'controls/resource_tree.class.php';
include_once MODX_CORE_PATH . 'controls/resource_tree_view.class.php';

// save folderstate

if (getv('savestateonly')) {
    // 開いているフォルダの ID（整数）だけを残す
    $opened = get_strvar('opened');
    sessionv(
        '*openedArray',
        $opened !== ''
            ? array_values(array_filter(array_map('intval', explode('|', $opened))))
            : []
    );
    exit('savestateonly');
}

// setup sorting
if (get_strvar('tree_sortby')) {
    sessionv('*tree_sortby', get_strvar('tree_sortby'));
}

if (get_strvar('tree_sortdir')) {
    sessionv('*tree_sortdir', get_strvar('tree_sortdir'));
}

// ゴミ箱のボタンで開け閉めした状態（tree.js の toggleTrash()）。ログアウトまで覚える
$trashOpen = get_boolvar('tree_trash_open', null);
if ($trashOpen !== null) {
    sessionv('*tree_trash_open', $trashOpen ? 1 : 0);
}

$parent = get_intvar('parent');
$indent = get_intvar('indent');

if (get_strvar('offset') !== '') {
    // 件数超過で省略したリソースの続き
    echo (new ResourceTreeView())->more($parent, $indent, get_intvar('offset'));
    exit;
}

// 「残り N 件を表示」で続きまで出していた親と、その件数（tree.js の refreshTreeInPlace()。形は <親の ID>:<件数>|…）。
// 描き直したときも、同じ件数の続きを出す
$shownRows = [];
foreach (explode('|', get_strvar('shown')) as $pair) {
    if (preg_match('/\A([1-9][0-9]{0,9}):([1-9][0-9]{0,9})\z/', $pair, $m)) {
        $shownRows[(int)$m[1]] = (int)$m[2];
    }
}

$view = new ResourceTreeView(get_intvar('expandAll'), array_map('intval', sessionv('openedArray') ?: []), $shownRows);
echo $view->children($parent, $indent), $view->expandedMark();

if ($parent === 0) {
    $trashCount = ResourceTree::trashCount();
    echo ResourceTreeView::rootMarks($trashCount);
    // 空になったら、開いていたゴミ箱も閉じる
    if ($trashCount === 0 && sessionv('tree_trash_open')) {
        sessionv('*tree_trash_open', 0);
    }
}
