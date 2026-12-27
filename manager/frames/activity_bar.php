<?php
if (!isset($modx) || !evo()->isLoggedin()) {
    exit;
}
// シェルの部品（header.inc.php が描く。再読み込みは shell.js の reloadPartial）。動きは media/script/sidebar.js
include_once MODX_CORE_PATH . 'controls/manager_sidebar.class.php';
$barItems = ManagerSidebar::items();
?>
<nav id="evoActivityBar" aria-label="<?= hsc(lang('activity_bar')) ?>"<?= ManagerSidebar::isBarVisible($barItems) ? '' : ' hidden' ?>>
<?php foreach ($barItems as $key => $item) { ?>
    <button type="button" class="activity-bar__item" data-sidebar-show="<?= $key ?>"<?= isset($item['action']) ? ' data-sidebar-url="index.php?a=' . $item['action'] . '"' : '' ?> aria-controls="<?= $item['pane'] ?>" aria-pressed="false" aria-label="<?= hsc($item['label']) ?>" title="<?= hsc($item['label']) ?>"><span class="activity-bar__icon activity-bar__icon--<?= $key ?>" aria-hidden="true"></span></button>
<?php } ?>
    <script>EvoSidebar.sync();</script>
</nav>
