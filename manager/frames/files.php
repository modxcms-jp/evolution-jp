<?php
if (!isset($modx) || !evo()->isLoggedin()) {
    exit;
}
// サイドバーのファイルの区画（header.inc.php が描く）。中のツリーは、区画を初めて出したときに js/sidebarTree.js が作る。
// ツリーの共通の部品（evo-tree.js）は、先に描く tree.php が読み込む
require_once MODX_MANAGER_PATH . 'media/browser/evo/lib/PathGuard.php';
require_once MODX_MANAGER_PATH . 'media/browser/evo/lib/BrowserScope.php';
require_once MODX_MANAGER_PATH . 'media/browser/evo/lib/ManageScope.php';
require_once MODX_MANAGER_PATH . 'media/browser/evo/lib/BrowserModules.php';

$canManageFiles = evo()->hasPermission('file_manager');
$fileTreeConfig = $canManageFiles ? [
    'screenUrl' => 'index.php?a=31',
    'apiUrl' => 'media/browser/evo/api.php',
    'apiParams' => ['scope' => 'manage'],
    'rootLabel' => ManageScope::rootName(evo()),
    'lang' => [
        'fb_tree_label' => lang('fb_tree_label'),
        'fb_load_failed' => lang('fb_load_failed'),
        'fb_network_error' => lang('fb_network_error'),
    ],
] : null;
?>
<section id="filesPane" data-sidebar-view="files"<?= $canManageFiles ? ' data-tree-config="' . hsc(json_encode($fileTreeConfig)) . '"' : '' ?> aria-label="<?= hsc(lang('file_manager')) ?>" hidden>
<?php if ($canManageFiles) { ?>
    <div class="treeframebody">
        <div class="tree-toolbar sidebar-heading">
            <span class="sidebar-heading__title"><?= hsc(lang('file_manager')) ?></span>
        </div>
        <div id="fileTree" data-role="tree"></div>
    </div>
    <script type="module" src="<?= hsc(BrowserModules::url('js/sidebarTree.js')) ?>"></script>
<?php } ?>
    <script>EvoSidebar.sync();</script>
</section>
