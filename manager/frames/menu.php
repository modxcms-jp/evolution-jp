<?php
if (!isset($modx) || !evo()->isLoggedin()) {
    exit;
}
// シェルのヘッダー（header.inc.php が描く。再読み込みは shell.js の reloadPartial）。単独のページとしては出さない
include_once MODX_CORE_PATH . 'controls/contextmenu.php';
include_once MODX_CORE_PATH . 'controls/manager_system_menu.class.php';
require_once MODX_CORE_PATH . 'settings_form.class.inc.php';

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
foreach (ManagerSystemMenu::userItems() as $item) {
    $userMenu->addLink($item['label'], $item['href'], $item['attributes']);
}
if (manager()->canOpenRoute(1, 'theme')) {
    $themeMenu = new ContextMenu('evoThemeMenu', 160);
    foreach (EvoSettingsForm::themes() as $name => $label) {
        $themeMenu->addChoice(
            $name === (string)evo()->systemConfig('manager_theme') ? sprintf(lang('user_theme_default'), $label) : $label,
            $name === (string)config('manager_theme'),
            ['data-theme-choice' => $name, 'data-theme-css' => manager_asset(manager_theme_css($name))]
        );
    }
    $userMenu->addSubmenu(lang('user_theme'), $themeMenu, ['data-failed' => lang('user_theme_failed')]);

    // 明るさ。対応しないテーマのあいだは、user-theme.js が項目を隠す
    $schemeMenu = new ContextMenu('evoColorSchemeMenu', 160);
    foreach (EvoSettingsForm::colorSchemes() as $name => $label) {
        $schemeMenu->addChoice($label, $name === manager_color_scheme(), ['data-color-scheme-choice' => $name]);
    }
    $userMenu->addSubmenu(lang('color_scheme'), $schemeMenu, ['data-failed' => lang('color_scheme_failed')]);
}
$userMenu->addLink(lang('logout'), 'index.php?a=8', ['data-evo-post' => 'full']);
$userMenu->addSeparator();
$userMenu->addLabel("MODX {$modx_branch} {$modx_version}", config('site_name') . ' – ' . $modx_full_appname);

$headerIcon = static function (string $name): string {
    return '<span class="top-menu__icon top-menu__icon--' . $name . '" aria-hidden="true"></span>';
};
?>
    <script src="<?= manager_asset('media/script/shell-menu.js') ?>"></script>
    <script src="<?= manager_asset('media/script/user-theme.js') ?>"></script>
    <header id="topMenu" data-menu-text="<?= hsc(js_value($menuText)) ?>">
        <?php // スマートフォンの幅だけで出す（topmenu.css）。サイドバーと縦の帯をまとめて開け閉めする（sidebar.js） ?>
        <button type="button" class="top-menu__item top-menu__sidebar" data-sidebar-toggle aria-controls="evoSidebar" aria-expanded="false" title="<?= hsc(lang('sidebar')) ?>" aria-label="<?= hsc(lang('sidebar')) ?>"><?= $headerIcon('menu') ?></button>
        <a class="top-menu__item top-menu__home" href="./" title="<?= hsc(lang('home')) ?>" aria-label="<?= hsc(config('site_name') . ' – ' . lang('home')) ?>"><?= $headerIcon('home') ?><span class="top-menu__label"><?= hsc(config('site_name')) ?></span></a>
        <a class="top-menu__item" href="<?= hsc(config('site_url')) ?>" target="_blank" title="<?= hsc(lang('view_site')) ?>" aria-label="<?= hsc(lang('view_site')) ?>"><?= $headerIcon('external') ?><span class="top-menu__label"><?= hsc(lang('view_site')) ?></span></a>
        <button type="button" class="top-menu__item top-menu__palette" data-command-palette-open aria-haspopup="dialog" title="<?= hsc(lang('command_palette_open')) ?>" aria-label="<?= hsc(lang('command_palette_open')) ?>"><?= $headerIcon('search') ?><span class="top-menu__label"><?= hsc(lang('command_palette_open')) ?></span><kbd class="top-menu__key">Ctrl+K</kbd></button>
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
        <dialog id="evoCommandPalette" class="command-palette" aria-label="<?= hsc(lang('command_palette')) ?>" data-failed="<?= hsc(lang('command_palette_failed')) ?>">
            <input type="text" class="command-palette__input" role="combobox" aria-expanded="false" aria-autocomplete="list" aria-controls="evoCommandPaletteList" aria-label="<?= hsc(lang('command_palette_placeholder')) ?>" placeholder="<?= hsc(lang('command_palette_placeholder')) ?>" autocomplete="off" spellcheck="false" maxlength="100">
            <p class="command-palette__message" role="status"></p>
            <div class="command-palette__list" id="evoCommandPaletteList" role="listbox" aria-label="<?= hsc(lang('command_palette')) ?>" hidden></div>
        </dialog>
        <input type="hidden" id="sessTokenInput" value="<?= md5(session_id()) ?>">
        <input type="hidden" id="sessUidInput" value="<?= (int) evo()->getLoginUserID() ?>">
        <script>EvoSidebar.sync(); EvoCommandPalette.init(); document.dispatchEvent(new CustomEvent('evo:menuready'));</script>
    </header>
