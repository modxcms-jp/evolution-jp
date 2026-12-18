<?php
if (!isset($modx) || !evo()->isLoggedin()) {
    exit;
}
require_once MODX_CORE_PATH . 'element_list.class.inc.php';
?>
    <h1><?= lang('element_categories') ?></h1>

    <div id="actions">
        <ul class="actionButtons">
            <li><a href="#" onclick="EvoShell.go('index.php?a=2');"><?= lang('cancel') ?></a></li>
        </ul>
    </div>

    <div class="section">
        <div class="sectionBody" data-element-categories>
            <div><?= lang('category_msg') ?></div>
            <ul>
                <?= EvoElementList::renderCategories() ?>
            </ul>
        </div>
    </div>
