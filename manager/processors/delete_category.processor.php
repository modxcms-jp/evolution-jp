<?php
if (!isset($modx) || !evo()->isLoggedin()) {
    exit;
}
if (!manager()->canSaveAnyElement()) {
    header('Location: ' . EvoFormFlow::closeUrl('category'));
    return;
}

manager()->deleteCategory(get_intvar('catId'));
header('Location: ' . EvoFormFlow::closeUrl('category'));
