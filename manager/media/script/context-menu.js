/**
 * 共通のメニュー（manager/includes/controls/contextmenu.php の ContextMenu）の部品。popover で開く。
 *
 * 2 通りの開き方がある。
 * - 右クリック・行のアイコン（popover="manual"）: 画面の JS が EvoContextMenu.show(id, x, y) で座標に出す。
 *   閉じるのは、どこかのクリック（メニューの中を含む。このファイルが document で受ける）か EvoContextMenu.hide(id)。
 *   メニューの要素は ContextMenu::render() が popover="manual" で出す（要素の style を直接変えて出す書き方は使えない）。
 * - ボタン（popover="auto"、data-menu-button）: ボタンの popovertarget で開閉する（ボタンをもう一度押すと閉じる）。
 *   ボタンの下に出し、Esc・外のクリックで閉じ（ブラウザーが担う）、ウィンドウの大きさが変わるか iframe（TinyMCE の本文など）を押しても閉じる。
 *   キーボード: ボタンで ↓・↑ で開く。開くと先頭の項目にフォーカスし、↑↓・Home・End で動き、Esc でボタンに戻り、Tab で閉じる。
 *
 * シェルは画面を開き直すたびにスクリプトを動かし直すので、登録は 1 回だけにする（二重に読んでも害はない）。
 * header.inc.php が読むほか、ContextMenu::render() も出す（ヘッダーを通らないモジュールでも使えるように）。
 */
if (!window.EvoContextMenu) {
    window.EvoContextMenu = (function () {
        // ボタンの下端からメニューまでの間隔と、ボタンの端からメニューの端をはみ出させる幅は、
        // context-menu.css の --evo-menu-gap・--evo-menu-overhang（テーマは --context-menu-button-gap・--context-menu-button-overhang で変える。px で書く）
        function px(menu, name) {
            return parseFloat(getComputedStyle(menu).getPropertyValue(name)) || 0;
        }

        function get(id) {
            return document.getElementById(id);
        }

        function isOpen(menu) {
            return !!menu && menu.matches(':popover-open');
        }

        function hide(id) {
            var menu = get(id);
            if (isOpen(menu)) {
                menu.hidePopover();
            }
        }

        // 座標（ビューポート基準）に出す。開いていれば動かすだけ
        function show(id, x, y) {
            var menu = get(id);
            if (!menu) {
                return;
            }
            if (!isOpen(menu)) {
                menu.showPopover();
            }
            menu.style.left = x + 'px';
            menu.style.top = y + 'px';
        }

        function menus(selector) {
            return Array.prototype.slice.call(document.querySelectorAll(selector));
        }

        function hideOpen(selector, except) {
            menus(selector).forEach(function (menu) {
                if (menu !== except && isOpen(menu)) {
                    menu.hidePopover();
                }
            });
        }

        function invoker(menu) {
            return document.querySelector('[popovertarget="' + menu.id + '"]');
        }

        function items(menu) {
            return menus('#' + menu.id + ' [role="menuitem"]');
        }

        // 右クリックのメニュー: どこを押しても閉じる（押せない項目も同じ。メニューを開いたクリックは各画面が止める）
        document.addEventListener('click', function (e) {
            hideOpen('.contextMenu[popover="manual"]', null);
        });

        // ボタンのメニュー: 開く前にボタンの下へ置き、開いたら先頭の項目にフォーカスする
        document.addEventListener('beforetoggle', function (e) {
            var menu = e.target;
            if (e.newState !== 'open' || !menu.matches || !menu.matches('.contextMenu[data-menu-button]')) {
                return;
            }
            var button = invoker(menu);
            if (!button) {
                return;
            }
            var rect = button.getBoundingClientRect();
            var gap = px(menu, '--evo-menu-gap');
            var overhang = px(menu, '--evo-menu-overhang');
            var rtl = getComputedStyle(document.documentElement).direction === 'rtl';
            menu.style.top = Math.round(rect.bottom + gap) + 'px';
            if (rtl) {
                menu.style.left = Math.max(0, Math.round(rect.left - overhang)) + 'px';
                menu.style.right = 'auto';
            } else {
                menu.style.left = 'auto';
                menu.style.right = Math.max(0, Math.round(document.documentElement.clientWidth - rect.right - overhang)) + 'px';
            }
        }, true);

        document.addEventListener('toggle', function (e) {
            var menu = e.target;
            if (!menu.matches || !menu.matches('.contextMenu[data-menu-button]')) {
                return;
            }
            var button = invoker(menu);
            if (button) {
                button.setAttribute('aria-expanded', e.newState === 'open' ? 'true' : 'false');
            }
            // キーボードで開いたときは、開く側がフォーカスを動かしている（↑ なら末尾）。すでにメニューの中にあれば何もしない
            if (e.newState === 'open' && !menu.contains(document.activeElement)) {
                var list = items(menu);
                if (list.length) {
                    list[0].focus();
                }
            }
        }, true);

        // 項目を選んだら閉じる
        document.addEventListener('click', function (e) {
            var item = e.target.closest ? e.target.closest('.contextMenu[data-menu-button] [role="menuitem"]') : null;
            if (item) {
                item.closest('.contextMenu').hidePopover();
            }
        });

        document.addEventListener('keydown', function (e) {
            var button = e.target.closest ? e.target.closest('[popovertarget][aria-haspopup="menu"]') : null;
            if (button) {
                var target = get(button.getAttribute('popovertarget'));
                if (target && !isOpen(target) && (e.key === 'ArrowDown' || e.key === 'ArrowUp')) {
                    e.preventDefault();
                    target.showPopover();
                    var list = items(target);
                    if (list.length) {
                        list[e.key === 'ArrowUp' ? list.length - 1 : 0].focus();
                    }
                }
                return;
            }
            var menu = e.target.closest ? e.target.closest('.contextMenu[data-menu-button]') : null;
            if (!menu) {
                return;
            }
            var all = items(menu);
            var i = all.indexOf(document.activeElement);
            if (e.key === 'Tab') {
                menu.hidePopover();
            } else if (e.key === 'Escape') {
                // popover="auto" の Esc はブラウザーが閉じる。フォーカスをボタンへ戻す
                var back = invoker(menu);
                if (back) {
                    back.focus();
                }
            } else if (all.length && e.key === 'ArrowDown') {
                e.preventDefault();
                all[(i + 1) % all.length].focus();
            } else if (all.length && e.key === 'ArrowUp') {
                e.preventDefault();
                all[(i - 1 + all.length) % all.length].focus();
            } else if (all.length && e.key === 'Home') {
                e.preventDefault();
                all[0].focus();
            } else if (all.length && e.key === 'End') {
                e.preventDefault();
                all[all.length - 1].focus();
            }
        });

        window.addEventListener('resize', function () {
            hideOpen('.contextMenu[data-menu-button]', null);
        });

        // iframe の中を押しても、親のページには click が届かない。フォーカスが iframe に移ったら閉じる
        window.addEventListener('blur', function () {
            setTimeout(function () {
                if (document.activeElement && document.activeElement.tagName === 'IFRAME') {
                    hideOpen('.contextMenu[data-menu-button]', null);
                }
            }, 0);
        });

        return {get: get, show: show, hide: hide};
    })();
}
