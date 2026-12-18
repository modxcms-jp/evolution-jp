/**
 * 右上のユーザーのメニュー（manager/frames/menu.php の .evo-user-menu）。
 * ボタン（.evo-user-menu__button）を押すと、項目の一覧（.evo-user-menu__panel。role="menu"）が開く。
 * メニューはシェルが取り直して差し替えるので、イベントは document で受ける（1 回だけ登録する）。
 * キーボード: Enter・Space・↓ で開いて先頭の項目へ、↑ で最後の項目へ。開いている間は ↑↓・Home・End で動き、
 * Esc で閉じてボタンに戻り、Tab・外を押す・項目を選ぶと閉じる。
 * 一覧は popover="auto"（トップレイヤー）。#topMenu が overflow: hidden なので、通常の配置では帯の高さで切れるため。
 * 外を押す・Esc の閉じ方はブラウザが担い、aria-expanded と位置はここで合わせる。
 */
if (!window.EvoUserMenu) {
    window.EvoUserMenu = (function () {
        var SELECTOR = '.evo-user-menu';

        function parts(root) {
            return {
                button: root.querySelector('.evo-user-menu__button'),
                panel: root.querySelector('.evo-user-menu__panel')
            };
        }

        function items(root) {
            return Array.prototype.slice.call(root.querySelectorAll('.evo-user-menu__panel [role="menuitem"]'));
        }

        function isOpen(root) {
            var p = parts(root);
            return !!p.panel && p.panel.matches(':popover-open');
        }

        function close(root, returnFocus) {
            var p = parts(root);
            if (!p.panel || !isOpen(root)) {
                return;
            }
            p.panel.hidePopover();
            if (returnFocus) {
                p.button.focus();
            }
        }

        function open(root, last) {
            var p = parts(root);
            var list = items(root);
            p.panel.showPopover();
            if (list.length) {
                list[last ? list.length - 1 : 0].focus();
            }
        }

        function closeAll() {
            Array.prototype.forEach.call(document.querySelectorAll(SELECTOR), function (root) {
                close(root, false);
            });
        }

        // 開く前にボタンの下の右端へ置き、開閉に aria-expanded を合わせる（toggle は bubble しないので capture で受ける）
        document.addEventListener('beforetoggle', function (e) {
            var root = e.target.closest ? e.target.closest(SELECTOR) : null;
            if (!root || e.newState !== 'open') {
                return;
            }
            var rect = parts(root).button.getBoundingClientRect();
            e.target.style.top = Math.round(rect.bottom + 14) + 'px';
            e.target.style.right = Math.max(0, Math.round(document.documentElement.clientWidth - rect.right - 12)) + 'px';
        }, true);
        document.addEventListener('toggle', function (e) {
            var root = e.target.closest ? e.target.closest(SELECTOR) : null;
            if (root) {
                parts(root).button.setAttribute('aria-expanded', e.newState === 'open' ? 'true' : 'false');
            }
        }, true);

        document.addEventListener('click', function (e) {
            var root = e.target.closest ? e.target.closest(SELECTOR) : null;
            if (!root) {
                return;
            }
            if (e.target.closest('.evo-user-menu__button')) {
                if (isOpen(root)) {
                    close(root, false);
                } else {
                    open(root, false);
                }
            } else if (e.target.closest('[role="menuitem"]')) {
                close(root, false);
            }
        });

        document.addEventListener('keydown', function (e) {
            var root = e.target.closest ? e.target.closest(SELECTOR) : null;
            if (!root) {
                return;
            }
            var onButton = !!e.target.closest('.evo-user-menu__button');
            if (onButton) {
                if (!isOpen(root) && (e.key === 'ArrowDown' || e.key === 'ArrowUp')) {
                    e.preventDefault();
                    open(root, e.key === 'ArrowUp');
                } else if (isOpen(root) && e.key === 'Escape') {
                    e.preventDefault();
                    close(root, true);
                }
                return;
            }
            var list = items(root);
            var i = list.indexOf(document.activeElement);
            if (e.key === 'Escape') {
                e.preventDefault();
                close(root, true);
            } else if (e.key === 'Tab') {
                close(root, false);
            } else if (e.key === 'ArrowDown') {
                e.preventDefault();
                list[(i + 1) % list.length].focus();
            } else if (e.key === 'ArrowUp') {
                e.preventDefault();
                list[(i - 1 + list.length) % list.length].focus();
            } else if (e.key === 'Home') {
                e.preventDefault();
                list[0].focus();
            } else if (e.key === 'End') {
                e.preventDefault();
                list[list.length - 1].focus();
            }
        });

        return { close: closeAll };
    })();
}
