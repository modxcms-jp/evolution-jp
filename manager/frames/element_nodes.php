<?php
// エレメントツリーの行（element-tree.js が取る）。type があればその種類の中、無ければ種類から描く
if (empty($modx) || !evo()->isLoggedin()) {
    exit;
}

include_once MODX_CORE_PATH . 'controls/element_tree_view.class.php';

require_once MODX_CORE_PATH . 'element_trash_list.class.inc.php';
// 区画のメニューの「ゴミ箱 (件数)」を、行と一緒に新しくする
header('X-Evo-Element-Trash: ' . EvoElementTrashList::total());

$view = new ElementTreeView(explode(',', post_strvar('opened')), post_strvar('reveal'));
$type = post_choicevar('type', EvoElementTypes::listTypes(), '');
echo $type === '' ? $view->types() : $view->elements($type);
