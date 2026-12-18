<?php
if (!isset($modx) || !evo()->isLoggedin()) {
    exit;
}
if (!manager()->canSaveAnyElement()) {
    header('Location: ' . EvoFormFlow::closeUrl('category'));
    return;
}

if (manager()->deleteCategory(get_intvar('catId'))) {
    manager()->notice(lang('notice_category_deleted'));
}
header('Location: ' . EvoFormFlow::closeUrl('category'));
