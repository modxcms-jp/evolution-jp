<?php
if (!isset($modx) || !evo()->isLoggedin()) {
    exit;
}
// シェルのヘッダー（header.inc.php が描く。再読み込みは shell.js の reloadPartial）。単独のページとしては出さない
include_once MODX_CORE_PATH . 'controls/contextmenu.php';
include_once MODX_CORE_PATH . 'controls/manager_system_menu.class.php';

// shell-menu.js に渡す文言。言語ファイルの \n を改行に戻してから渡す
$menuText = array_map('stripcslashes', [
    'loadingTree' => lang('loading_doc_tree'),
    'loadingMenu' => lang('loading_menu'),
    'working' => lang('working'),
]);

$systemMenu = null;
foreach (ManagerSystemMenu::groups() as $group) {
    if ($systemMenu) {
        $systemMenu->addSeparator();
    } else {
        $systemMenu = (new ContextMenu('evoSystemMenu', 200))->forButton();
    }
    $systemMenu->beginGroup($group['label']);
    foreach ($group['items'] as $item) {
        $systemMenu->addLink($item['label'], $item['href'], $item['attributes']);
    }
    $systemMenu->endGroup();
}

$userMenu = (new ContextMenu('evoUserMenu', 180))->forButton();
if (evo()->hasPermission('change_password')) {
    $userMenu->addLink(lang('profile'), 'index.php?a=74');
    $userMenu->addLink(lang('change_password'), 'index.php?a=28');
}
if (evo()->hasPermission('help')) {
    $userMenu->addLink(lang('help'), 'index.php?a=9');
}
$userMenu->addLink(lang('logout'), 'index.php?a=8', ['data-evo-post' => 'full']);
$userMenu->addSeparator();
$userMenu->addLabel("MODX {$modx_branch} {$modx_version}", config('site_name') . ' – ' . $modx_full_appname);

$headerIcon = static function (string $name): string {
    return '<span class="top-menu__icon top-menu__icon--' . $name . '" aria-hidden="true"></span>';
};
?>
    <script src="<?= manager_asset('media/script/shell-menu.js') ?>"></script>
    <header id="topMenu" data-menu-text="<?= hsc(js_value($menuText)) ?>">
        <a class="top-menu__item top-menu__home" href="./" title="<?= hsc(lang('home')) ?>" aria-label="<?= hsc(config('site_name') . ' – ' . lang('home')) ?>"><?= $headerIcon('home') ?><span class="top-menu__label"><?= hsc(config('site_name')) ?></span></a>
        <a class="top-menu__item" href="<?= hsc(config('site_url')) ?>" target="_blank" title="<?= hsc(lang('view_site')) ?>" aria-label="<?= hsc(lang('view_site')) ?>"><?= $headerIcon('external') ?><span class="top-menu__label"><?= hsc(lang('view_site')) ?></span></a>
        <div id="statusbar">
            <span id="buildText"></span>
            <span id="workText"></span>
        </div>
        <?= manager_safe_mode_nav_item_html() ?>
        <?php if ($systemMenu) { ?>
            <button type="button" class="top-menu__item top-menu__button" <?= $systemMenu->buttonAttributes() ?> title="<?= hsc(lang('system_menu')) ?>" aria-label="<?= hsc(lang('system_menu')) ?>"><?= $headerIcon('settings') ?><span class="top-menu__label"><?= hsc(lang('system_menu')) ?></span></button>
            <?= $systemMenu->render() ?>
        <?php } ?>
        <button type="button" class="top-menu__item top-menu__button" <?= $userMenu->buttonAttributes() ?> title="<?= hsc(evo()->getLoginUserName()) ?>" aria-label="<?= hsc(evo()->getLoginUserName()) ?>"><?= $headerIcon('user') ?><span class="top-menu__label"><?= hsc(evo()->getLoginUserName()) ?></span></button>
        <?= $userMenu->render() ?>
        <input type="hidden" id="sessTokenInput" value="<?= md5(session_id()) ?>">
        <input type="hidden" id="sessUidInput" value="<?= (int) evo()->getLoginUserID() ?>">
        <script>EvoSidebar.sync();</script>
    </header>
