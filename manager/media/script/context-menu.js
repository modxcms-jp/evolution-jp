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
// 使い方（項目が開くたびに変わるメニュー。ファイルブラウザー）:
//   EvoContextMenu.openItems(rootEl, [{label: '開く', onSelect: fn, danger: false}], {x, y, anchor, label, opener});
// メニューの要素は rootEl の中に 1 つだけ作って使い回す（rootEl は、ダイアログの中など、開く画面の中の要素）。項目を選ぶと、メニューを閉じてから onSelect を呼ぶ。
// 使い方（ボタン）: <button type="button" data-menu-button="<メニューの id>" aria-haspopup="menu" aria-expanded="false">。
// ContextMenu::forButton() で作ったメニューを、ボタンの下に出す（もう一度押すと閉じる。ボタンで ↓・↑ を押しても開く。↑ は末尾の項目から）。
// 閉じるのは、メニューの外の押し下げ・どこかのクリック（メニューの中を含む）・Esc・Tab・scrollEl（下の open() の説明）のスクロール・ウィンドウの大きさの変更・画面やモーダルが替わったとき・iframe（TinyMCE の本文など）を押したとき。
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

        // メニューキー・Shift+F10 の contextmenu か（target はフォーカスのある要素）。
        // マウスの右クリックは button が 2、macOS の Ctrl+クリックは 0 で ctrlKey が真。キーは、ブラウザーによって -1 か 0
        api.isKeyboardContextMenu = function (e) {
            return e.button === -1 || (e.button === 0 && !e.ctrlKey);
        };

        // opener の開閉の印（aria-expanded）を書き換えてよいか。メニューを開くボタン（aria-haspopup）だけ。
        // ツリーの行など、ほかの意味で aria-expanded を持つ要素は書き換えない
        function marksOpen(opener) {
            return !!opener && opener.hasAttribute('aria-haspopup') && opener.hasAttribute('aria-expanded');
        }

        // メニューが開いているか
        api.isOpen = function () {
            return current !== null;
        };

        api.get = function (id) {
            return document.getElementById(id);
        };

        api.hide = function (id) {
            const menu = api.get(id);
            if (!menu) {
                return;
            }
            if (current && current.menu === menu) {
                close('inside');
            } else if (menu.matches(':popover-open')) {
                menu.hidePopover();
            }
        };

        // 開いている印（aria-expanded）を戻して、今開いているメニューを空にする
        function release() {
            if (marksOpen(current.opener)) {
                current.opener.setAttribute('aria-expanded', 'false');
            }
            current = null;
        }

        // 開いているメニューを閉じる。focus は、開いた要素（opener）へフォーカスを戻すか:
        //   'opener': 戻す（Esc・Tab・Enter）
        //   'inside': フォーカスがメニューの中にあるときだけ戻す（項目を押した・スクロールなど。閉じるとフォーカスの行き場が無くなる）
        //   'none': 戻さない（メニューの外を押した・別のメニューを開く）
        function close(focus) {
            if (!current) {
                return;
            }
            const opener = current.opener;
            const menu = current.menu;
            const inside = menu.contains(document.activeElement);
            release();
            if (menu.matches(':popover-open')) {
                menu.hidePopover();
            }
            if ((focus === 'opener' || (focus === 'inside' && inside)) && opener && opener.isConnected) {
                opener.focus({preventScroll: true});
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
        // 区切り線（.cntxMnuSeparator）は、前後に出ている項目があるときだけ出す。
        // 出ている項目には印の無い項目も数え、見出し（.cntxMnuTitle）は数えない
        api.applyState = function (menu, hide, facts) {
            let separator = null;
            let seen = false;
            Array.from(menu.children).forEach(function (el) {
                if (el.matches('.cntxMnuSeparator')) {
                    el.style.display = 'none';
                    separator = seen ? el : null;
                    return;
                }
                if (el.matches('.cntxMnuTitle')) {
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
        //   opener: 閉じたときにフォーカスを戻す要素。aria-haspopup と aria-expanded を持つ要素（メニューのボタン）なら、開いているあいだ aria-expanded を true にする
        //   focus: 'last' なら末尾の項目へ、それ以外は最初の項目へフォーカスを移す
        //   scrollEl: これをスクロールしたら閉じる（開いたときの位置から動いたときだけ。メニューを開く前後の、選んだ行を見せるためのスクロールで閉じないように）
        // ボタンのメニュー（ContextMenu::forButton()。メニューの要素に data-menu-below）は、anchor（ボタン）の下に、ボタンの端にそろえて出す。
        // 下と横にはみ出すぶんだけ画面の中へ戻す
        api.open = function (menu, opts) {
            close('none');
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
            current = {
                menu: menu,
                opener: opts.opener || null,
                scrollEl: opts.scrollEl || null,
                scrollTop: opts.scrollEl ? opts.scrollEl.scrollTop : 0,
                scrollLeft: opts.scrollEl ? opts.scrollEl.scrollLeft : 0
            };
            if (marksOpen(current.opener)) {
                current.opener.setAttribute('aria-expanded', 'true');
            }
            const list = itemsOf(menu);
            const target = opts.focus === 'last' ? list[list.length - 1] : list[0];
            if (target) {
                target.focus({preventScroll: true});
            }
        };

        // 項目の配列 items（{label, onSelect, danger}）から、rootEl の中のメニューを作り直して開く。opts は open() と同じ（label はメニューの aria-label）。
        // 項目が無いときは開かない。opener を渡さないときは、今フォーカスのある要素へ、閉じたときにフォーカスを戻す
        api.openItems = function (rootEl, items, opts) {
            close('none');
            if (!items.length) {
                return;
            }
            let menu = rootEl.querySelector(':scope > .contextMenu[data-menu-items]');
            if (!menu) {
                menu = document.createElement('div');
                menu.className = 'contextMenu';
                menu.setAttribute('role', 'menu');
                menu.setAttribute('popover', 'manual');
                menu.setAttribute('data-menu-items', '');
                rootEl.appendChild(menu);
            }
            menu.textContent = '';
            menu.setAttribute('aria-label', opts.label || '');
            items.forEach(function (item) {
                const el = document.createElement('div');
                el.className = 'cntxMnuItem' + (item.danger ? ' cntxMnuDanger' : '');
                el.setAttribute('role', 'menuitem');
                el.tabIndex = -1;
                el.textContent = item.label;
                el.addEventListener('click', function () {
                    // 項目の処理（prompt やダイアログ）のフォーカス移動を邪魔しないよう、先に閉じてフォーカスを戻す
                    close('opener');
                    item.onSelect();
                });
                menu.appendChild(el);
            });
            api.open(menu, Object.assign({
                rtl: getComputedStyle(document.documentElement).direction === 'rtl',
                opener: document.activeElement
            }, opts));
        };

        // ボタンで開くメニュー。もう一度押すと閉じる
        function toggleButton(button, focus) {
            const menu = api.get(button.dataset.menuButton);
            if (!menu) {
                return;
            }
            if (current && current.menu === menu && focus === undefined) {
                close('none');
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

            // メニューキー・Shift+F10 の contextmenu は、target がフォーカスのある要素
            root.addEventListener('contextmenu', function (e) {
                const viaKey = api.isKeyboardContextMenu(e);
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
                        close('opener');
                        items[index].click();
                    }
                    return;
                case 'Escape':
                    e.preventDefault();
                    close('opener');
                    return;
                case 'Tab':
                    // 次の要素へは移らせず、開いた要素へ戻す
                    e.preventDefault();
                    close('opener');
                    return;
                default:
                    return;
            }
            if (target) {
                e.preventDefault();
                target.focus();
            }
        });

        // メニューの外を押し下げたら閉じる。click を止める部品（stopPropagation）やドラッグ・中クリックでも閉じるように、取り込みの段階で受ける。
        // ボタンのメニューは、ここで閉じると続く click で開き直すので、ボタンの click に任せる
        document.addEventListener('mousedown', function (e) {
            if (current && !current.menu.contains(e.target) && !(e.target.closest && e.target.closest('[data-menu-button]'))) {
                close('none');
            }
        }, true);

        // どこかのクリックで閉じる（メニューの中を含む。行のメニューを開いたクリックは stopPropagation で、ここへ届かない）。
        // ボタンのメニューは、ボタンのクリックで開閉する
        document.addEventListener('click', function (e) {
            const button = e.target.closest ? e.target.closest('[data-menu-button]') : null;
            if (button) {
                toggleButton(button);
                return;
            }
            close('inside');
        });

        // 右クリック（ツリーなど）・シェルが画面やモーダルを替えたとき（戻る・進む）も閉じる
        document.addEventListener('contextmenu', function () {
            close('none');
        });
        ['evoshell:load', 'evoshell:unload', 'evoshell:modalclose'].forEach(function (name) {
            document.addEventListener(name, function () {
                close('inside');
            });
        });

        // scrollEl を渡して開いたメニューは、その要素が開いた位置から動いたら閉じる（スクロールは document に届かないので、取り込みの段階で受ける）
        document.addEventListener('scroll', function (e) {
            if (current && current.scrollEl === e.target
                && (current.scrollEl.scrollTop !== current.scrollTop || current.scrollEl.scrollLeft !== current.scrollLeft)) {
                close('inside');
            }
        }, true);

        window.addEventListener('resize', function () {
            close('inside');
        });

        // iframe の中を押しても、親のページには click が届かない。フォーカスが iframe に移ったら閉じる
        window.addEventListener('blur', function () {
            setTimeout(function () {
                if (document.activeElement && document.activeElement.tagName === 'IFRAME') {
                    close('none');
                }
            }, 0);
        });
    })();
}
