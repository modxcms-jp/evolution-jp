<?php
if (!isset($modx) || !evo()->isLoggedin()) {
    exit;
}
// シェルの部品（header.inc.php が描く。再読み込みは shell.js の reloadPartial）。単独のページとしては出さない
require_once MODX_CORE_PATH . 'element_list.class.inc.php';

// shell-menu.js に渡す文言。言語ファイルの \n を改行に戻してから渡す
$menuText = array_map('stripcslashes', [
    'loadingTree' => lang('loading_doc_tree'),
    'loadingMenu' => lang('loading_menu'),
    'working' => lang('working'),
    'confirmRemoveLocks' => lang('confirm_remove_locks'),
]);
?>
    <script src="<?= manager_asset('media/script/shell-menu.js') ?>"></script>
    <header id="topMenu" class="<?= $modx_textdir === 'rtl' ? 'rtl' : 'ltr' ?>" data-menu-text="<?= hsc(js_value($menuText)) ?>">
        <script type="text/javascript">
            // シェルの部分再取得では#topMenu内のscriptだけが実行されるため、メニュー状態を再初期化する
            if (window.mainMenu && typeof window.mainMenu.initMenuState === 'function') {
                window.mainMenu.initMenuState();
            }
        </script>

    <div id="topbar">
        <div id="topbar-container">
            <div id="statusbar">
                <span id="buildText"></span>
                <span id="workText"></span>
            </div>

            <div id="supplementalNav">
                <?php
                $supplementalNavItems = [];

                // 右上のユーザーのメニュー（共通のメニュー ContextMenu のボタン版）。項目の出し分けは今までと同じ
                include_once(MODX_CORE_PATH . 'controls/contextmenu.php');
                $userMenu = (new ContextMenu('evoUserMenu', 180))->forButton();
                if (evo()->hasPermission('change_password')) {
                    $userMenu->addLink(lang('profile'), 'index.php?a=74');
                    $userMenu->addLink(lang('change_password'), 'index.php?a=28');
                }
                if (evo()->hasPermission('help')) {
                    $userMenu->addLink(lang('help'), 'index.php?a=9');
                }
                $userMenu->addLink(lang('logout'), 'index.php?a=8', true);
                $userMenu->addSeparator();
                $userMenu->addLabel("MODX {$modx_branch} {$modx_version}", config('site_name') . ' – ' . $modx_full_appname);

                $supplementalNavItems[] = sprintf(
                    '<span class="supplementalNav__item supplementalNav__item--user">'
                    . '<button type="button" class="supplementalNav__button" %s><span class="supplementalNav__icon" aria-hidden="true"></span>%s</button>%s</span>',
                    $userMenu->buttonAttributes(),
                    hsc($modx->getLoginUserName()),
                    $userMenu->render()
                );

                $safeModeNavItem = manager_safe_mode_nav_item_html();
                if ($safeModeNavItem !== '') {
                    $supplementalNavItems[] = $safeModeNavItem;
                }
                ?>
                <?= implode("\n                    ", $supplementalNavItems) ?>
                <!-- close #supplementalNav --></div>
        </div>
    </div>

    <form name="menuForm" action="l4mnu.php" class="clear">
        <input name="sessToken" type="hidden" id="sessTokenInput" value="<?= md5(session_id()) ?>"/>
        <input name="sessUid" type="hidden" id="sessUidInput" value="<?= (int) evo()->getLoginUserID() ?>"/>
        <nav id="Navcontainer" class="top-nav">
            <ul id="nav">
                <?php
                // タブと項目の並びは、ここ 1 か所で決める。項目は権限で出し分ける（出さない項目は false）。
                // 残るタブの id は番号を変えない。無くしたタブの番号（7）は使い回さない。

                $perm_mgruser = (evo()->hasPermission('access_permissions') && config('use_udperms') == 1) ? 1 : 0;
                $perm_webuser = (evo()->hasPermission('web_access_permissions') && config('use_udperms') == 1) ? 1 : 0;

                $elementItems = [];
                foreach (EvoElementList::entrances() as $key => $entrance) {
                    $elementItems["{$key}_list"] = item(hsc($entrance['label']), $entrance['action']);
                }
                $elementItems['category_list'] = item(lang('categories'), 143, manager()->canOpenRoute(143));
                $elementItems['manage_files'] = item(lang('manage_files'), 31, evo()->hasPermission('file_manager'));

                // 項目が 1 つも無いとき（管理の権限も、実行できるモジュールも無い）は、モジュールのタブを出さない
                $moduleItems = [];
                if (manager()->can('module.execute')) {
                    $moduleItems['module_management'] = item(lang('menu_module_management'), 106,
                        manager()->canManageElement('module') ? 1 : 0);
                    // 実行してよいモジュールだけ（判定は ManagerAPI::canExecuteModule()。実行の処理と同じ）
                    foreach (manager()->getExecutableModules() as $content) {
                        // 断片出力のモジュールはシェル内に表示される。
                        // 完全HTMLを出すモジュールはshell.jsが自動でフルページ表示へフォールバックする
                        $moduleItems[$content['name']] = item(hsc($content['name']),
                            "index.php?a=112&amp;id=" . (int)$content['id']);
                    }
                }

                $tabs = [
                    ['id' => 1, 'name' => lang('menu_site'), 'items' => [
                        'home' => item(lang('home'), 2),
                        'preview' => item(lang('view_site'), hsc(config('site_url')), 1, 'target="_blank"'),
                        'refresh_site' => item(lang('refresh_site'), 26,
                            evo()->hasPermission('empty_cache'), 'data-evo-post'),
                        'search' => item(lang('search'), 71, manager()->canOpenRoute(71)),
                        'resource_list' => item(lang('resources_list'), 120, manager()->can('document.view')),
                        'site_schedule' => item(lang('menu_site_schedule'), 70,
                            evo()->hasPermission('view_schedule')),
                        'add_resource' => item(lang('add_resource'), 4, manager()->canCreateDocumentUnder(0)),
                        'add_weblink' => item(lang('add_weblink'), 72, manager()->canCreateDocumentUnder(0)),
                    ]],
                    ['id' => 2, 'name' => lang('elements'), 'items' => $elementItems],
                    ['id' => 3, 'name' => lang('modules'), 'items' => $moduleItems],
                    ['id' => 4, 'name' => lang('users'), 'items' => [
                        'user_manage' => item(lang('menu_user_manage'), 75, manager()->can('user.edit')),
                        'web_user_manage' => item(lang('menu_web_user_manage'), 99,
                            manager()->can('webuser.edit')),
                        'role_manage' => item(lang('menu_role_manage'), 86, manager()->can('role.edit')),
                        'manager_permissions' => item(lang('manager_permissions'), 40, $perm_mgruser),
                        'web_permissions' => item(lang('web_permissions'), 91, $perm_webuser),
                    ]],
                    ['id' => 5, 'name' => lang('tools'), 'items' => [
                        'bk_manager' => item(lang('bk_manager'), 93, evo()->hasPermission('bk_manager')),
                        'export_site' => item(lang('export_site'), 83, evo()->hasPermission('export_static')),
                        'remove_locks' => item(lang('remove_locks'), 'javascript:removeLocks();',
                            evo()->hasPermission('remove_locks')),
                        'edit_settings' => item(lang('edit_settings'), 17, evo()->hasPermission('settings')),
                    ]],
                    ['id' => 6, 'name' => lang('reports'), 'items' => [
                        'eventlog_viewer' => item(lang('eventlog_viewer'), 114,
                            evo()->hasPermission('view_eventlog')),
                        'view_logging' => item(lang('view_logging'), 13, evo()->hasPermission('logs')),
                        'view_login_history' => item(lang('login_history'), 136, evo()->hasPermission('logs')),
                        'view_sysinfo' => item(lang('view_sysinfo'), 53, evo()->hasPermission('logs')),
                    ]],
                ];

                // 出す項目があるタブだけ出す。最初のタブ（id 1）に class="active" を付ける
                $tpl = '<li id="limenu[+id+]"><a href="#menu[+id+]" onclick="new NavToggle(this); return false;">[+name+]</a><ul class="subnav" id="menu[+id+]">[+menuitem+]</ul></li>' . "\n";
                $tplActive = str_replace(']"><a', ']" class="active"><a', $tpl);
                foreach ($tabs as $tab) {
                    $menuItems = array_filter($tab['items']);
                    if (!$menuItems) {
                        continue;
                    }
                    echo $modx->parseText($tab['id'] === 1 ? $tplActive : $tpl, [
                        'id' => (string)$tab['id'],
                        'name' => $tab['name'],
                        'menuitem' => implode("\n", $menuItems),
                    ]);
                }
                ?>
            </ul>
        </nav>
    </form>
    <script type="text/javascript">
        // メニューを組み立てた直後に測り、最初の描画から帯が隠れないようにする
        watchMenuHeight();
    </script>

    <div id="menuSplitter"></div>
    </header>

<?php
function item($name, $href, $display = 1, $attrib = '')
{
    if ($display == 0) {
        return false;
    }
    if (preg_match('@^[1-9][0-9]*$@', $href)) {
        $href = (int)$href === 2 ? './' : "index.php?a={$href}";
    }
    return sprintf('<li><a onclick="this.blur();" href="%s" %s>%s</a></li>', $href, $attrib, $name);
}
