// 左の縦の帯（manager/frames/activity_bar.php の #evoActivityBar）と、サイドバー（#evoSidebar）の区画の切り替え。
// 区画は data-sidebar-view を持つ #evoSidebar の直下の要素で、出していないものは hidden にする（DOM は残すので、ツリーの開閉はそのまま）。
(function () {
    'use strict';

    // 最後に選んだ区画（ブラウザーごと）
    const VIEW_KEY = 'evo.shell.sidebarView';
    const DEFAULT_VIEW = 'resources';

    let view = DEFAULT_VIEW;
    // 表示中の画面の URL。リダイレクトしない POST では、アドレスバーと違う
    let screenUrl = window.location.href;
    // 区画ごとのスクロールの位置。hidden にすると失われるので控える
    const scrolls = {};

    function pane(name) {
        return document.querySelector('#evoSidebar > [data-sidebar-view="' + name + '"]');
    }

    function button(name) {
        return document.querySelector('#evoActivityBar [data-sidebar-show="' + name + '"]');
    }

    function isClosed() {
        return document.body.classList.contains('tree-hidden');
    }

    // 帯と区画を view に合わせる。部品を描いたとき・読み直したときにも呼ぶ
    function sync() {
        if (view !== DEFAULT_VIEW && document.getElementById('evoActivityBar') && !button(view)) {
            // モジュールが 1 つも無くなったなど、選んでいた区画を使えなくなった
            view = DEFAULT_VIEW;
        }
        let shown = null;
        document.querySelectorAll('#evoSidebar > [data-sidebar-view]').forEach(function (el) {
            const name = el.dataset.sidebarView;
            if (!el.hidden && name !== view) {
                scrolls[name] = el.scrollTop;
            }
            if (el.hidden && name === view) {
                shown = el;
            }
            el.hidden = name !== view;
        });
        // ほかの区画を隠し終えてから。途中では、出した区画の高さが決まっていない
        if (shown) {
            shown.scrollTop = scrolls[view] || 0;
            document.dispatchEvent(new CustomEvent('evosidebar:shown', { detail: { view: view } }));
        }
        document.querySelectorAll('#evoActivityBar [data-sidebar-show]').forEach(function (el) {
            el.setAttribute('aria-pressed', String(el.dataset.sidebarShow === view && !isClosed()));
        });
        markCurrent();
    }

    // 区画を出す。remember: 次に開いたときも、この区画から始める
    function show(name, remember) {
        if (!pane(name)) {
            return;
        }
        view = name;
        if (remember) {
            try {
                localStorage.setItem(VIEW_KEY, name);
            } catch (e) {
                // 覚えられなくても、今の画面では切り替わる
            }
        }
        sync();
    }

    // 表示中の画面を開くリンク（帯・モジュール・ヘッダーのメニュー）に aria-current を付ける。リンクのクエリがすべて一致するものを対象にする
    function markCurrent() {
        const current = new URL(screenUrl, window.location.href).searchParams;
        document.querySelectorAll('#evoActivityBar a[href], .sidebar-list a[href], #topMenu [role="menuitem"][href]').forEach(function (link) {
            const matched = Array.from(new URL(link.href).searchParams).every(function (pair) {
                return current.get(pair[0]) === pair[1];
            });
            if (matched) {
                link.setAttribute('aria-current', 'page');
            } else {
                link.removeAttribute('aria-current');
            }
        });
    }

    // 帯のボタン。出している区画のボタンをもう一度押すと、サイドバーを閉じる
    document.addEventListener('click', function (e) {
        const el = window.Evo.closest(e, '#evoActivityBar [data-sidebar-show]');
        if (!el) {
            return;
        }
        const name = el.dataset.sidebarShow;
        if (name === view && !isClosed()) {
            window.mainMenu.hideTreeFrame(true);
            return;
        }
        show(name, true);
        if (isClosed()) {
            window.mainMenu.defaultTreeFrame(true);
        }
    });

    // 帯の中は、上下のキーでも移れる
    document.addEventListener('keydown', function (e) {
        const el = window.Evo.closest(e, '#evoActivityBar .activity-bar__item');
        const step = { ArrowDown: 1, ArrowUp: -1 }[e.key];
        if (!el || !step || e.altKey || e.ctrlKey || e.metaKey || e.shiftKey) {
            return;
        }
        e.preventDefault();
        const items = Array.from(document.querySelectorAll('#evoActivityBar .activity-bar__item'));
        items[(items.indexOf(el) + step + items.length) % items.length].focus();
    });

    document.addEventListener('evoshell:load', function (e) {
        const detail = e.detail || {};
        screenUrl = detail.screenUrl || detail.url || window.location.href;
        markCurrent();
    });

    // サイドバーの開閉（つまみ・ツリーのボタンからも変わる）を、帯のボタンの押された状態に写す
    window.Evo.ready(function () {
        new MutationObserver(sync).observe(document.body, { attributes: true, attributeFilter: ['class'] });
    });

    try {
        view = localStorage.getItem(VIEW_KEY) || DEFAULT_VIEW;
    } catch (e) {
        // 保存領域が使えないときは、リソースから始める
    }

    window.EvoSidebar = { show: show, sync: sync };
})();
