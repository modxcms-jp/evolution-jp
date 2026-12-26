<?php
if (!isset($modx) || !evo()->isLoggedin()) {
    exit;
}
// サイドバーのモジュールの区画（header.inc.php が描く。再読み込みは shell.js の reloadPartial）
include_once MODX_CORE_PATH . 'controls/manager_sidebar.class.php';
include_once MODX_CORE_PATH . 'controls/contextmenu.php';

$moduleMenu = null;
if (ManagerSidebar::hasModules() && manager()->canManageElement('module')) {
    $moduleMenu = (new ContextMenu('evoModuleMenu', 160))->forButton();
    $moduleMenu->addLink(lang('module_management'), 'index.php?a=106');
    if (manager()->can('element.module.create')) {
        $moduleMenu->addLink(lang('new_module'), 'index.php?a=107');
    }
}
?>
<section id="modulePane" data-sidebar-view="modules" aria-label="<?= hsc(lang('modules')) ?>" hidden>
<?php if (ManagerSidebar::hasModules()) { ?>
    <div class="treeframebody">
        <div class="tree-toolbar sidebar-heading">
            <span class="sidebar-heading__title"><?= hsc(lang('modules')) ?></span>
            <?php if ($moduleMenu) { ?>
                <button type="button" class="treeButton sidebar-heading__menu" <?= $moduleMenu->buttonAttributes() ?> aria-label="<?= hsc(lang('row_menu')) ?>" title="<?= hsc(lang('row_menu')) ?>"><span aria-hidden="true">…</span></button>
                <?= $moduleMenu->render() ?>
            <?php } ?>
        </div>
        <ul class="sidebar-list">
            <?php foreach (ManagerSidebar::modules() as $module) { ?>
                <li><a class="sidebar-list__item" href="index.php?a=112&amp;id=<?= (int) $module['id'] ?>" title="<?= hsc($module['name']) ?>"><span class="sidebar-list__icon" aria-hidden="true"></span><span class="sidebar-list__name"><?= hsc($module['name']) ?></span></a></li>
            <?php } ?>
        </ul>
    </div>
<?php } ?>
    <script>EvoSidebar.sync();</script>
</section>
