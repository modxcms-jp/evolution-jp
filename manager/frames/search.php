<?php
if (!isset($modx) || !evo()->isLoggedin()) {
    exit;
}
// サイドバーの検索の区画（header.inc.php が描く）。結果は search_results.php が返し、media/script/resource-search.js が描く
include_once MODX_CORE_PATH . 'controls/resource_search_form.class.php';
?>
<section id="searchPane" data-sidebar-view="search" aria-label="<?= hsc(lang('search')) ?>" hidden>
<?php if (manager()->canOpenRoute(71)) { ?>
    <div class="treeframebody">
        <div class="tree-toolbar sidebar-heading">
            <span class="sidebar-heading__title"><?= hsc(lang('search')) ?></span>
        </div>
        <div class="search-pane" data-failed="<?= hsc(lang('search_failed')) ?>">
            <?= ResourceSearchForm::html(new ResourceSearch([]), 'sidebar-search', true) ?>
            <div class="search-pane__head">
                <span class="search-pane__message" role="status"></span>
                <a class="search-pane__table" href="index.php?a=71" hidden><?= hsc(lang('search_open_table')) ?></a>
            </div>
            <ul class="sidebar-list search-pane__list"></ul>
        </div>
    </div>
<?php } ?>
    <?= manager()->loadDatePicker('media/script/datepicker/datepicker.inc.php') ?>
    <script>EvoSidebar.sync();</script>
</section>
