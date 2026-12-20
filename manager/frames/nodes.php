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

// 根の描き直しと開閉の保存は POST、フォルダーの子と続きの読み込みは GET で来る（resource-tree.js）。
// 開いているフォルダーの ID（空なら、すべて閉じている）。付いていなければ、覚えてある状態のまま描く
if (postv('opened') !== null) {
    sessionv('*openedArray', post_idsvar('opened'));
}
if (post_boolvar('savestateonly')) {
    exit('savestateonly');
}

// setup sorting
if (post_strvar('tree_sortby')) {
    sessionv('*tree_sortby', post_strvar('tree_sortby'));
}

if (post_strvar('tree_sortdir')) {
    sessionv('*tree_sortdir', post_strvar('tree_sortdir'));
}

// ゴミ箱のボタンで開け閉めした状態（resource-tree.js の toggleTrash()）。ログアウトまで覚える
$trashOpen = post_boolvar('tree_trash_open', null);
if ($trashOpen !== null) {
    sessionv('*tree_trash_open', $trashOpen ? 1 : 0);
}

$parent = get_intvar('parent');

if (get_strvar('offset') !== '') {
    // 件数超過で省略したリソースの続き
    echo (new ResourceTreeView())->more($parent, get_intvar('offset'));
    exit;
}

// 「残り N 件を表示」で続きまで出していた親と、その件数（resource-tree.js の refreshTreeInPlace()。形は <親の ID>:<件数>|…）。
// 描き直したときも、同じ件数の続きを出す
$shownRows = [];
foreach (explode('|', post_strvar('shown')) as $pair) {
    if (preg_match('/\A([1-9][0-9]{0,9}):([1-9][0-9]{0,9})\z/', $pair, $m)) {
        $shownRows[(int)$m[1]] = (int)$m[2];
    }
}

// フォルダーの子は、中のフォルダーを閉じた形で返す
$opened = $parent === 0 ? array_map('intval', sessionv('openedArray') ?: []) : [];
$view = new ResourceTreeView($opened, post_boolvar('expandAll'), $shownRows);
echo $view->children($parent);

if ($parent === 0) {
    $trashCount = ResourceTree::trashCount();
    echo ResourceTreeView::rootMark($trashCount);
    // 空になったら、開いていたゴミ箱も閉じる
    if ($trashCount === 0 && sessionv('tree_trash_open')) {
        sessionv('*tree_trash_open', 0);
    }
}
