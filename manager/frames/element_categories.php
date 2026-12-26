<?php
// カテゴリーの選択肢（エレメントツリーの「カテゴリーを変更」。element-tree.js が開くたびに取る）。[[値, 名前], …] の JSON で返す
if (empty($modx) || !evo()->isLoggedin()) {
    exit;
}

require_once MODX_CORE_PATH . 'element_list.class.inc.php';

$choices = [];
if (manager()->canSaveAnyElement()) {
    foreach (EvoElementList::categoryTargets() as $value => $label) {
        if ($value !== '') {
            $choices[] = [(string) $value, $label];
        }
    }
}
header('Content-Type: application/json; charset=UTF-8');
echo js_value($choices);
