// 共通のメニュー（manager/includes/controls/contextmenu.php の ContextMenu）の部品。popover（popover="manual"）で開く。
// 開閉・位置・キーボード・状態での項目の出し分け・表の行からの開き方（bindRows）・ボタンからの開き方を持つ。
// メニューの要素は ContextMenu::render() が出す。要素の style を直接変えて出す書き方は使えない（open()・hide() を使う）。
// 使い方（行のメニュー）:
//   Evo.ready(function () {
//       EvoContextMenu.bindRows({
//           root: document.querySelector('[data-table="children"]'),  // 表を包む要素（画面の差し替えで消える）
//           menuId: 'cntxm',                  // ContextMenu の id
//           rtl: false,                       // 右から左に書く言語か
//           hide: {published: [{published: true}]},  // 項目のキー => 隠す条件（applyState() の説明）
//           onOpen: function (id, row) { return {published: true}; }  // 行の状態。false を返すと開かない
//       });
//   });
// 開く要素は表の中の button[data-row-menu="<id>"]（クリック）と、[data-row-menu]（右クリック・メニューキー）。
// 使い方（ボタン）: <button type="button" data-menu-button="<メニューの id>" aria-haspopup="menu" aria-expanded="false">。
// ContextMenu::forButton() で作ったメニューを、ボタンの下に出す（もう一度押すと閉じる。ボタンで ↓・↑ を押しても開く。↑ は末尾の項目から）。
// 閉じるのは、どこかのクリック（メニューの中を含む）・Esc・Tab・ウィンドウの大きさの変更・iframe（TinyMCE の本文など）を押したとき。
// シェルは画面を開き直すたびにスクリプトを動かし直す。登録は 1 回だけにする（二重に読んでも害はない）。
// header.inc.php が読むほか、ContextMenu::render() も出す（ヘッダーを通らないモジュールでも使えるように）。
if (!window.EvoContextMenu) {
    window.EvoContextMenu = {};
    (function () {
        const api = window.EvoContextMenu;
        const edge = 5;
        // 今開いているメニュー（{menu, opener}）。同時に開くのは 1 つだけ
        let current = null;

        function itemsOf(menu) {
            return Array.from(menu.querySelectorAll('[role="menuitem"]')).filter(function (el) {
                return el.getAttribute('aria-disabled') !== 'true' && el.offsetParent !== null;
            });
        }

        // キーボード（Enter・Space）で押したクリックか。座標を持たない（Chromium は detail が 0、Firefox は座標が 0・0）
        api.isKeyboardClick = function (e) {
            return e.detail === 0 || (e.clientX === 0 && e.clientY === 0);
        };

        api.get = function (id) {
            return document.getElementById(id);
        };

        api.hide = function (id) {
            const menu = api.get(id);
            if (!menu) {
                return;
            }
            if (menu.matches(':popover-open')) {
                menu.hidePopover();
            }
            if (current && current.menu === menu) {
                release();
            }
        };

        // 開いている印（aria-expanded）を戻して、今開いているメニューを空にする
        function release() {
            if (current.opener && current.opener.hasAttribute('aria-expanded')) {
                current.opener.setAttribute('aria-expanded', 'false');
            }
            current = null;
        }

        // 開いているメニューを閉じる。focusOpener が真なら、開いた要素へフォーカスを戻す
        function close(focusOpener) {
            if (!current) {
                return;
            }
            const opener = current.opener;
            const menu = current.menu;
            release();
            if (menu.matches(':popover-open')) {
                menu.hidePopover();
            }
            if (focusOpener && opener && opener.isConnected) {
                opener.focus();
            }
        }

        // 項目 key を、状態 facts で出すか。hide は 項目のキー => 隠す条件の配列。
        // 条件は {名前: 真偽値} で、条件のキーがすべて facts と一致したら隠す（条件のどれか 1 つで隠す）
        api.itemShown = function (hide, key, facts) {
            return !(hide[key] || []).some(function (condition) {
                return Object.keys(condition).every(function (name) {
                    return !!facts[name] === condition[name];
                });
            });
        };

        // メニューの要素 menu の項目（[data-menu-item="<key>"]）を、状態 facts で出し分ける。
        // display を書くのは、hide に決まりがある項目だけ。決まりの無い項目と、印の無い項目（外部のプラグインが足したもの）の
        // display は書かない（プラグインが隠した項目を出し直さない）。
        // 区切り線（.seperator・.cntxMnuSeparator）は、前後に出ている項目があるときだけ出す。
        // 出ている項目には印の無い項目も数え、見出し（#nameHolder）は数えない
        api.applyState = function (menu, hide, facts) {
            let separator = null;
            let seen = false;
            Array.from(menu.children).forEach(function (el) {
                if (el.matches('.seperator, .cntxMnuSeparator')) {
                    el.style.display = 'none';
                    separator = seen ? el : null;
                    return;
                }
                if (el.id === 'nameHolder') {
                    return;
                }
                const key = el.dataset.menuItem;
                if (key !== undefined && hide[key]) {
                    el.style.display = api.itemShown(hide, key, facts) ? '' : 'none';
                }
                if (el.style.display === 'none') {
                    return;
                }
                if (separator) {
                    separator.style.display = '';
                    separator = null;
                }
                seen = true;
            });
        };

        // メニュー menu を開く。opts:
        //   x・y: 押した位置（ビューポートの座標）。anchor を渡したときは使わない
        //   anchor: 押した要素。メニューキー・Enter で開くときに、この要素の下に出す
        //   rtl: 右から左に書く言語。押した位置の左側に出す
        //   opener: 閉じたときにフォーカスを戻す要素
        //   focus: 'last' なら末尾の項目へ、それ以外は最初の項目へフォーカスを移す
        // ボタンのメニュー（ContextMenu::forButton()。メニューの要素に data-menu-below）は、anchor（ボタン）の下に、ボタンの端にそろえて出す。
        // 下と横にはみ出すぶんだけ画面の中へ戻す
        api.open = function (menu, opts) {
            close(false);
            // 位置を測るため、先に開いて原点に置く（popover は閉じていると大きさが 0）
            menu.style.left = '0px';
            menu.style.top = '0px';
            menu.showPopover();
            const origin = menu.getBoundingClientRect();
            let x;
            let y;
            if (opts.anchor && menu.hasAttribute('data-menu-below')) {
                // 間隔とはみ出しは context-menu.css の --evo-menu-gap・--evo-menu-overhang（px）
                const style = getComputedStyle(menu);
                const gap = parseFloat(style.getPropertyValue('--evo-menu-gap')) || 0;
                const overhang = parseFloat(style.getPropertyValue('--evo-menu-overhang')) || 0;
                const rect = opts.anchor.getBoundingClientRect();
                x = opts.rtl ? rect.left - overhang : rect.right + overhang - origin.width;
                y = rect.bottom + gap;
            } else if (opts.anchor) {
                const rect = opts.anchor.getBoundingClientRect();
                x = opts.rtl ? rect.right - origin.width : rect.left;
                y = rect.bottom;
            } else {
                x = opts.rtl ? opts.x - origin.width : opts.x + 10;
                y = opts.y;
            }
            const maxX = document.documentElement.clientWidth - origin.width - edge;
            const maxY = document.documentElement.clientHeight - origin.height - edge;
            x = Math.max(0, Math.min(x, maxX));
            y = Math.max(0, Math.min(y, maxY));
            menu.style.left = (x - origin.left) + 'px';
            menu.style.top = (y - origin.top) + 'px';
            current = {menu: menu, opener: opts.opener || null};
            if (current.opener && current.opener.hasAttribute('aria-expanded')) {
                current.opener.setAttribute('aria-expanded', 'true');
            }
            const list = itemsOf(menu);
            const target = opts.focus === 'last' ? list[list.length - 1] : list[0];
            if (target) {
                target.focus({preventScroll: true});
            }
        };

        // ボタンで開くメニュー。もう一度押すと閉じる
        function toggleButton(button, focus) {
            const menu = api.get(button.dataset.menuButton);
            if (!menu) {
                return;
            }
            if (current && current.menu === menu && focus === undefined) {
                close(false);
                return;
            }
            api.open(menu, {
                anchor: button,
                rtl: getComputedStyle(document.documentElement).direction === 'rtl',
                opener: button,
                focus: focus
            });
        }

        // 表の中の行のメニューを開く。cfg は上の使い方の通り。同じ表に 2 回付けない
        api.bindRows = function (cfg) {
            const root = cfg.root;
            if (!root || root.hasAttribute('data-row-menu-bound')) {
                return;
            }
            root.setAttribute('data-row-menu-bound', '');

            function show(e, el, viaKey) {
                const menu = api.get(cfg.menuId);
                if (!menu) {
                    return;
                }
                const state = cfg.onOpen(Number(el.dataset.rowMenu), el.closest('tr'));
                if (state === false) {
                    return;
                }
                api.applyState(menu, cfg.hide, state || {});
                api.open(menu, {
                    x: e.clientX,
                    y: e.clientY,
                    anchor: viaKey ? el : null,
                    rtl: !!cfg.rtl,
                    opener: el.closest('button, a')
                });
                // 同じクリックが document に届いて、すぐ閉じないようにする
                e.stopPropagation();
                e.preventDefault();
            }

            // タイトルのクリックはリンクとして動かす。メニューはアイコンのボタンのクリックで開く
            root.addEventListener('click', function (e) {
                const el = e.target.closest('button[data-row-menu]');
                if (el) {
                    // Enter・Space で押したクリックは座標を持たない（detail が 0）
                    show(e, el, api.isKeyboardClick(e));
                }
            });

            // メニューキー・Shift+F10 の contextmenu は、target がフォーカスのある要素。button は Chromium が -1、
            // Firefox が 0（座標は Chromium が要素の中央）。マウスの右クリックは 2。macOS の Ctrl+クリックは button 0 で ctrlKey が真
            root.addEventListener('contextmenu', function (e) {
                const viaKey = e.button === -1 || (e.button === 0 && !e.ctrlKey);
                let el = e.target.closest('[data-row-menu]');
                if (!el && viaKey) {
                    // フォーカスのあるリンク・ボタンの中のアイコンやタイトルから開く（マウスでは、そこ以外の右クリックは標準のメニュー）
                    const link = e.target.closest('a, button');
                    el = link && root.contains(link) ? link.querySelector('[data-row-menu]') : null;
                }
                if (el && root.contains(el)) {
                    show(e, el, viaKey);
                }
            });
        };

        // 開いているメニューの中のキー操作
        document.addEventListener('keydown', function (e) {
            const button = e.target.closest ? e.target.closest('[data-menu-button]') : null;
            if (button && (!current || current.opener !== button) && (e.key === 'ArrowDown' || e.key === 'ArrowUp')) {
                e.preventDefault();
                toggleButton(button, e.key === 'ArrowUp' ? 'last' : 'first');
                return;
            }
            if (!current || !current.menu.contains(document.activeElement)) {
                return;
            }
            const items = itemsOf(current.menu);
            const index = items.indexOf(document.activeElement);
            let target = null;
            switch (e.key) {
                case 'ArrowDown':
                    target = items[(index + 1) % items.length];
                    break;
                case 'ArrowUp':
                    target = items[(index - 1 + items.length) % items.length];
                    break;
                case 'Home':
                    target = items[0];
                    break;
                case 'End':
                    target = items[items.length - 1];
                    break;
                case 'Enter':
                case ' ':
                    // 開いたキーの押しっぱなし（リピート）で、最初の項目を実行しない
                    if (index !== -1 && !e.repeat) {
                        e.preventDefault();
                        close(true);
                        items[index].click();
                    }
                    return;
                case 'Escape':
                    e.preventDefault();
                    close(true);
                    return;
                case 'Tab':
                    // 次の要素へは移らせず、開いた要素へ戻す
                    e.preventDefault();
                    close(true);
                    return;
                default:
                    return;
            }
            if (target) {
                e.preventDefault();
                target.focus();
            }
        });

        // どこかのクリックで閉じる（メニューの中を含む。行のメニューを開いたクリックは stopPropagation で、ここへ届かない）。
        // ボタンのメニューは、ボタンのクリックで開閉する
        document.addEventListener('click', function (e) {
            const button = e.target.closest ? e.target.closest('[data-menu-button]') : null;
            if (button) {
                toggleButton(button);
                return;
            }
            close(false);
        });

        // 右クリック（ツリーなど）・シェルが画面を替えたとき（戻る・進む）も閉じる
        document.addEventListener('contextmenu', function () {
            close(false);
        });
        document.addEventListener('evoshell:load', function () {
            close(false);
        });

        window.addEventListener('resize', function () {
            close(false);
        });

        // iframe の中を押しても、親のページには click が届かない。フォーカスが iframe に移ったら閉じる
        window.addEventListener('blur', function () {
            setTimeout(function () {
                if (document.activeElement && document.activeElement.tagName === 'IFRAME') {
                    close(false);
                }
            }, 0);
        });
    })();
}
