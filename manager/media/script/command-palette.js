/**
 * コマンドパレット。リソース・エレメント・画面を名前で探して開く。入れ物は manager/frames/menu.php の #evoCommandPalette（<dialog>）、
 * 候補は manager/frames/palette.php（CommandPalette）が返す HTML。
 *
 * 開き方: Ctrl+K（Mac は ⌘K）か、[data-command-palette-open] のボタン。ダイアログやモーダルが開いているあいだは開かない。
 * 候補はリンクで、選ぶとクリックと同じに扱う（画面の移動は shell.js、POST で送るものは csrf.js）。
 * 最近開いた画面は、画面の番号と ID だけをブラウザーに残す。名前と、今も開けるかは、開くたびにサーバーで確かめる。
 */
(function () {
    'use strict';

    if (window.EvoCommandPalette) {
        return;
    }

    // 同じドメインに複数のサイトがあっても混ざらないように、管理画面の場所を鍵に含める
    const RECENT_KEY = 'evo.shell.recentScreens:' + new URL('.', window.location.href).pathname;
    const RECENT_MAX = 30;
    const DELAY = 120;
    const isMac = /Mac|iPhone|iPad/.test(navigator.platform);

    // 今の画面の控えの鍵。「最近開いたもの」には出さない
    let currentKey = '';
    // 候補の要求の番号。後から始めた要求の応答だけを描く
    let requestId = 0;
    let timer = null;
    // 今の入力に対する候補がまだ届いていないか・届いたら先頭を開くか
    let pending = false;
    let openFirst = false;
    // 押し始めた所。入力欄の文字をなぞって外で離したときに閉じないために見る
    let pressed = null;

    const dialog = () => document.getElementById('evoCommandPalette');
    const input = () => dialog().querySelector('.command-palette__input');
    const list = () => dialog().querySelector('.command-palette__list');
    const active = () => list().querySelector('[aria-selected="true"]');

    // ---- 最近開いた画面 ----

    function recentKeys() {
        try {
            const keys = JSON.parse(localStorage.getItem(RECENT_KEY));
            return Array.isArray(keys) ? keys : [];
        } catch (e) {
            return [];
        }
    }

    function remember(url) {
        const params = new URL(url, window.location.href).searchParams;
        const id = params.get('id');
        currentKey = params.get('a') || '';
        if (!/^\d+$/.test(currentKey)) {
            currentKey = '';
            return;
        }
        if (/^[1-9]\d*$/.test(id)) {
            currentKey += ':' + id;
        }
        try {
            localStorage.setItem(RECENT_KEY, JSON.stringify([currentKey].concat(recentKeys().filter(key => key !== currentKey)).slice(0, RECENT_MAX)));
        } catch (e) {
            // 覚えられなくても、名前では探せる
        }
    }

    // ---- 候補 ----

    function select(item) {
        const before = active();
        if (before) {
            before.setAttribute('aria-selected', 'false');
        }
        if (item) {
            item.setAttribute('aria-selected', 'true');
            item.scrollIntoView({ block: 'nearest' });
            input().setAttribute('aria-activedescendant', item.id);
        } else {
            input().removeAttribute('aria-activedescendant');
        }
    }

    function draw(html, message) {
        list().innerHTML = html;
        list().scrollTop = 0;
        list().hidden = html === '';
        dialog().querySelector('.command-palette__message').textContent = message;
        input().setAttribute('aria-expanded', String(html !== ''));
        select(list().firstElementChild);
    }

    function load() {
        const id = ++requestId;
        const q = input().value.trim();
        const data = q === '' ? { q: '', recent: recentKeys().filter(key => key !== currentKey).join() } : { q: q };
        window.Evo.post('index.php?a=1&f=palette', data).then(function (response) {
            if (!response.ok) {
                throw new Error('command palette request failed: HTTP ' + response.status);
            }
            return response.json();
        }).catch(function (error) {
            console.error(error);
            return { html: '', message: dialog() ? dialog().dataset.failed : '' };
        }).then(function (result) {
            if (id !== requestId || !dialog() || !dialog().open) {
                return;
            }
            pending = false;
            draw(result.html, result.message);
            if (openFirst && active()) {
                active().click();
            }
            openFirst = false;
        });
    }

    function onInput() {
        // 前の入力の応答がこのあと届いても描かない
        requestId++;
        pending = true;
        openFirst = false;
        clearTimeout(timer);
        timer = setTimeout(load, DELAY);
    }

    function move(step) {
        const items = Array.from(list().children);
        if (items.length) {
            select(items[(items.indexOf(active()) + step + items.length) % items.length]);
        }
    }

    // ---- 開閉 ----

    function open() {
        const box = dialog();
        if (!box || document.querySelector('dialog[open], #evoShellModalOverlay:not(.hidden)')) {
            return;
        }
        input().value = '';
        draw('', '');
        box.showModal();
        input().focus();
        pending = true;
        openFirst = false;
        load();
    }

    function close() {
        clearTimeout(timer);
        requestId++;
        dialog().close();
    }

    function onKeydown(event) {
        // 背後のシェルのモーダルやツリーに、キーを渡さない
        event.stopPropagation();
        if (event.isComposing || event.keyCode === 229) {
            return;
        }
        if (isShortcut(event)) {
            event.preventDefault();
            close();
        } else if (event.key === 'ArrowDown' || event.key === 'ArrowUp') {
            event.preventDefault();
            move(event.key === 'ArrowDown' ? 1 : -1);
        } else if (event.key === 'Enter' && event.target === input()) {
            event.preventDefault();
            if (pending) {
                // 打ち終えてすぐの Enter。前の入力の候補を開かない
                openFirst = true;
            } else if (active()) {
                active().click();
            }
        }
    }

    function isShortcut(event) {
        return event.key.toLowerCase() === 'k' && !event.altKey && !event.shiftKey
            && (isMac ? event.metaKey && !event.ctrlKey : event.ctrlKey && !event.metaKey);
    }

    // ヘッダーは保存のあとなどに描き直されるので、要素ではなく document で受ける
    document.addEventListener('keydown', function (event) {
        if (dialog() && dialog().contains(event.target)) {
            onKeydown(event);
        }
    }, true);

    document.addEventListener('keydown', function (event) {
        if (event.key && !event.defaultPrevented && isShortcut(event) && dialog()) {
            event.preventDefault();
            open();
        }
    });

    document.addEventListener('input', function (event) {
        if (dialog() && event.target === input()) {
            onInput();
        }
    });

    document.addEventListener('mousemove', function (event) {
        const item = window.Evo.closest(event, '#evoCommandPalette .command-palette__item');
        if (item && item !== active()) {
            select(item);
        }
    });

    document.addEventListener('pointerdown', function (event) {
        pressed = event.target;
    }, true);

    // 画面を移る処理（shell.js・csrf.js）より先に閉じる。Ctrl+クリックなど別のタブで開くときは、開いたままにする
    document.addEventListener('click', function (event) {
        const plain = event.button === 0 && !event.ctrlKey && !event.metaKey && !event.shiftKey && !event.altKey;
        if (window.Evo.closest(event, '[data-command-palette-open]')) {
            open();
        } else if (dialog() && dialog().open && ((event.target === dialog() && pressed === dialog()) || (plain && window.Evo.closest(event, '#evoCommandPalette .command-palette__item')))) {
            close();
        }
    }, true);

    document.addEventListener('evoshell:load', function (event) {
        const detail = event.detail || {};
        remember(detail.screenUrl || detail.url || window.location.href);
    });

    window.EvoCommandPalette = {
        open: open,
        // ヘッダーを描いたときに、menu.php が呼ぶ
        init: function () {
            if (isMac) {
                document.querySelectorAll('#topMenu .top-menu__key').forEach(function (key) {
                    key.textContent = '⌘K';
                });
            }
        }
    };

    if (window.self === window.top) {
        remember(window.location.href);
    }
})();
