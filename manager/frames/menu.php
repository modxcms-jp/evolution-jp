<?php
if (!isset($modx) || !evo()->isLoggedin()) {
    exit;
}
// シェルの部品（header.inc.php が描く。再読み込みは shell.js の reloadPartial）。単独のページとしては出さない
require_once MODX_CORE_PATH . 'element_list.class.inc.php';
?>
        <script type="text/javascript">
            function initMenuState() {
                // シェルでのメニュー再読込時にタイマーが多重登録されないよう、一旦解除する
                if (window.__menuTimers) {
                    window.__menuTimers.forEach(clearInterval);
                }
                window.__menuTimers = [];
                window.__menuTimers.push(window.setInterval(keepMeAlive, 1000 * 60));

                if (top.__hideTree) {
                    hideTreeFrame();
                }

                markCurrentMenu(window.location.href);
            }

            Evo.ready(function () {
                initMenuState();
            });

            // シェル遷移ではメニューが再描画されないため、表示中の画面が変わるたびに付け直す。
            // リダイレクトしないPOST（サイトをリフレッシュ等）ではアドレスバーが元の画面のままなので、表示した画面のURLで判定する
            document.addEventListener('evoshell:load', function (e) {
                var detail = e.detail || {};
                markCurrentMenu(detail.screenUrl || detail.url || window.location.href);
            });

            // 表示中の画面に対応するサブメニュー項目に aria-current を付け、その親タブを開く。
            // リンクのクエリ（a、モジュールなら id も）がすべて一致する項目を対象にする。ダッシュボードは対象外
            function markCurrentMenu(url) {
                var nav = document.getElementById('nav');
                if (!nav) return;

                var current = new URL(url, window.location.href).searchParams;
                var action = current.get('a');
                var matched = null;
                nav.querySelectorAll('ul.subnav a[href]').forEach(function (link) {
                    link.removeAttribute('aria-current');
                    if (matched || !action || action === '2') return;
                    var href = link.getAttribute('href');
                    if (href.indexOf('javascript:') === 0) return;
                    var params = new URL(href, window.location.href).searchParams;
                    if (params.get('a') !== action) return;
                    for (var [key, value] of params) {
                        if (current.get(key) !== value) return;
                    }
                    matched = link;
                });
                if (!matched) return;

                matched.setAttribute('aria-current', 'page');
                var tab = matched.closest('ul.subnav').parentNode;
                Array.prototype.forEach.call(nav.children, function (li) {
                    li.classList.toggle('active', li === tab);
                });
            }

            // シェルのメニュー行の高さ(--shell-menu-height)を、表示中のサブメニュー帯の下端に合わせる。
            // 帯はテーマ側で絶対配置されているため、行の高さを固定値にすると帯の下が #mainPane に隠れる
            function fitMenuHeight() {
                var menu = document.getElementById('topMenu');
                if (!menu || menu.tagName === 'BODY') return;

                var subnav = document.querySelector('#nav > li.active > ul.subnav');
                var target = subnav && subnav.getClientRects().length ? subnav : document.getElementById('Navcontainer');
                if (!target) return;
                var height = Math.ceil(target.getBoundingClientRect().bottom - menu.getBoundingClientRect().top);
                if (height > 0) {
                    document.documentElement.style.setProperty('--shell-menu-height', height + 'px');
                }
            }

            // タブの切り替え・帯の折り返し・メニューの再読込に追随する。再読込で要素が替わるため、そのたびに付け直す
            function watchMenuHeight() {
                if (window.__menuHeightObserver) {
                    window.__menuHeightObserver.disconnect();
                }
                fitMenuHeight();
                if (!window.ResizeObserver) return;
                window.__menuHeightObserver = new ResizeObserver(fitMenuHeight);
                document.querySelectorAll('#nav, #nav > li > ul.subnav').forEach(function (el) {
                    window.__menuHeightObserver.observe(el);
                });
            }

            function keepMeAlive() {
                var tokInput = document.getElementById('sessTokenInput');
                var tok = tokInput ? tokInput.value : '';
                var o = Math.random();
                var params = new URLSearchParams({"tok": tok, "o": o});
                // 失敗時（HTTP エラー・JSON でない応答）は何もしない。
                // ok でないときは、この画面を開いたときのセッションが無く、ログアウトを送っても CSRF トークンが古くて断られる。管理画面を開き直す
                // （期限切れならログイン画面、別のタブでログインし直していれば新しいセッションの管理画面になる）
                Evo.fetch('session_keepalive.php?' + params.toString())
                    .then(function (response) {
                        return response.ok ? response.json() : null;
                    })
                    .then(function (resp) {
                        if (resp && resp.status != 'ok') EvoShell.refresh('page');
                    })
                    .catch(function () {});
            }

            // ツリーを隠す・表示するときの短い動き。利用者の操作のとき（animate が true）だけ付け、ページを開いたときには付けない
            function animateTreePane() {
                document.body.classList.add('tree-animating');
                clearTimeout(window.__treeAnimationTimer);
                window.__treeAnimationTimer = setTimeout(function () {
                    document.body.classList.remove('tree-animating');
                }, 300);
            }

            function hideTreeFrame(animate) {
                if (animate === true) animateTreePane();
                document.body.classList.add('tree-hidden');
                top.__hideTree = true;
            }

            function defaultTreeFrame(animate) {
                if (animate === true) animateTreePane();
                document.body.classList.remove('tree-hidden');
                top.__hideTree = false;
            }

            // GENERAL FUNCTIONS - Refresh
            // These functions are used for refreshing the tree or menu
            function reloadtree() {
                var elm = document.getElementById('buildText');
                if (elm) {
                    elm.innerHTML = <?= js_literal("&nbsp;&nbsp;<img src='" . hsc(style('icons_loading_doc_tree')) . "' />&nbsp;" . hsc(stripcslashes(lang('loading_doc_tree')))) ?>;
                    elm.style.display = '';
                }
                top.tree.saveFolderState(); // save folder state
                setTimeout('top.tree.restoreTree()', 100);
            }

            function reloadmenu() {
                var elm = document.getElementById('buildText');
                if (elm) {
                    elm.innerHTML = <?= js_literal("&nbsp;&nbsp;<img src='" . hsc(style('icons_working')) . "' />&nbsp;" . hsc(stripcslashes(lang('loading_menu')))) ?>;
                    elm.style.display = '';
                }
                EvoShell.reloadMenu();
            }

            // GENERAL FUNCTIONS - Work
            // These functions are used for showing the user the system is working
            window.work = function() {
                var workText = document.getElementById('workText');
                if (workText) workText.innerHTML = <?= js_literal('&nbsp;<img src="' . hsc(style('icons_working')) . '" />&nbsp;' . hsc(stripcslashes(lang('working')))) ?>;
            }

            window.stopWork = function() {
                document.getElementById('workText').innerHTML = '';
            }

            // GENERAL FUNCTIONS - Remove locks
            // This function removes locks on documents, templates, parsers, and snippets
            function removeLocks() {
                if (confirm(<?= js_literal(stripcslashes(lang('confirm_remove_locks'))) ?>) == true) {
                    EvoCsrf.post("index.php?a=67");
                }
            }

            function showWin() {
                window.open('../');
            }

            function NavToggle(element) {
                // This gives the active tab its look
                var navid = document.getElementById('nav');
                var navs = navid.getElementsByTagName('li');
                var navsCount = navs.length;
                for (j = 0; j < navsCount; j++) {
                    active = (navs[j].id == element.parentNode.id) ? "active" : "";
                    navs[j].className = active;
                }

                // remove focus from top nav
                if (element) element.blur();
            }

            // 旧フレーム参照(top.mainMenu.X)の互換API。シェルではこのオブジェクトが窓口になる
            window.mainMenu = {
                keepMeAlive: keepMeAlive,
                hideTreeFrame: hideTreeFrame,
                defaultTreeFrame: defaultTreeFrame,
                reloadtree: reloadtree,
                reloadmenu: reloadmenu,
                removeLocks: removeLocks,
                showWin: showWin,
                initMenuState: initMenuState,
                work: function () { window.work(); },
                stopWork: function () { window.stopWork(); }
            };
        </script>
    <header id="topMenu" class="<?= $modx_textdir === 'rtl' ? 'rtl' : 'ltr' ?>">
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
                $charset = $modx_manager_charset;
                $supplementalNavItems = [];

                // 右上のユーザーのメニュー（EvoUserMenu。manager/media/script/evo-user-menu.js）。項目の出し分けは今までと同じ
                $loginName = htmlspecialchars($modx->getLoginUserName(), ENT_QUOTES, $charset);
                $userMenuItems = [];
                if (evo()->hasPermission('change_password')) {
                    $userMenuItems[] = ['href' => 'index.php?a=74', 'label' => lang('profile')];
                    $userMenuItems[] = ['href' => 'index.php?a=28', 'label' => lang('change_password')];
                }
                if (evo()->hasPermission('help')) {
                    $userMenuItems[] = ['href' => 'index.php?a=9', 'label' => lang('help')];
                }
                $userMenuItems[] = ['href' => 'index.php?a=8', 'label' => lang('logout'), 'attr' => ' data-evo-post="full"'];

                $userMenuHtml = '';
                foreach ($userMenuItems as $userMenuItem) {
                    $userMenuHtml .= sprintf(
                        '<li role="none"><a role="menuitem" tabindex="-1" href="%s"%s>%s</a></li>',
                        $userMenuItem['href'],
                        $userMenuItem['attr'] ?? '',
                        htmlspecialchars($userMenuItem['label'], ENT_QUOTES, $charset)
                    );
                }
                $versionTitle = htmlspecialchars(config('site_name') . ' – ' . $modx_full_appname, ENT_QUOTES, $charset);
                $supplementalNavItems[] = sprintf(
                    '<span class="supplementalNav__item supplementalNav__item--user evo-user-menu">'
                    . '<button type="button" class="evo-user-menu__button" aria-haspopup="menu" aria-expanded="false" aria-controls="evoUserMenu">'
                    . '<img src="%s" alt="" width="16" height="16"><span class="evo-user-menu__name">%s</span></button>'
                    . '<ul id="evoUserMenu" class="evo-user-menu__panel" role="menu" popover="auto">%s'
                    . '<li role="none" class="evo-user-menu__version" title="%s">%s</li></ul></span>',
                    hsc(style('icons_user')),
                    $loginName,
                    $userMenuHtml,
                    $versionTitle,
                    htmlspecialchars($modx_version, ENT_QUOTES, $charset)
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
