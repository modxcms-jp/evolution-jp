// 右クリックメニュー（manager/includes/controls/contextmenu.php の ContextMenu）の部品。
// 開閉・位置・キーボード・状態での項目の出し分け・表の行からの開き方（bindRows）を持つ。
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
// シェルは画面を開き直すたびにスクリプトを動かし直すので、登録は 1 回だけにする。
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

        api.get = function (id) {
            return document.getElementById(id);
        };

        api.hide = function (id) {
            const menu = api.get(id);
            if (!menu) {
                return;
            }
            menu.style.visibility = 'hidden';
            if (current && current.menu === menu) {
                current = null;
            }
        };

        // 開いているメニューを閉じる。focusOpener が真なら、開いた要素へフォーカスを戻す
        function close(focusOpener) {
            if (!current) {
                return;
            }
            const opener = current.opener;
            current.menu.style.visibility = 'hidden';
            current = null;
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
        // 下と横にはみ出すぶんだけ画面の中へ戻し、最初の項目へフォーカスを移す
        api.open = function (menu, opts) {
            close(false);
            menu.style.left = '0px';
            menu.style.top = '0px';
            const origin = menu.getBoundingClientRect();
            let x;
            let y;
            if (opts.anchor) {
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
            menu.style.visibility = 'visible';
            current = {menu: menu, opener: opts.opener || null};
            const first = itemsOf(menu)[0];
            if (first) {
                first.focus({preventScroll: true});
            }
        };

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
                    show(e, el, e.detail === 0);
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

        // 外のクリックで閉じる（メニューを開いたクリックは stopPropagation で、ここへ届かない）
        document.addEventListener('click', function () {
            close(false);
        });
    })();
}
