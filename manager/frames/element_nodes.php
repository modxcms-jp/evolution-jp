<?php
// エレメントツリーの行（element-tree.js が取る）。type があればその種類の中、無ければ種類から描く
if (empty($modx) || !evo()->isLoggedin()) {
    exit;
}

include_once MODX_CORE_PATH . 'controls/element_tree_view.class.php';

$view = new ElementTreeView(explode(',', post_strvar('opened')), post_strvar('reveal'));
$type = post_choicevar('type', EvoElementTypes::listTypes(), '');
echo $type === '' ? $view->types() : $view->elements($type);
