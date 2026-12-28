// 左の縦の帯（manager/frames/activity_bar.php の #evoActivityBar）と、サイドバー（#evoSidebar）の区画の切り替え。
// 区画は data-sidebar-view を持つ #evoSidebar の直下の要素で、出していないものは hidden にする（DOM は残すので、ツリーの開閉はそのまま）。
(function () {
    'use strict';

    // 最後に選んだ区画（ブラウザーごと）
    const VIEW_KEY = 'evo.shell.sidebarView';
    const DEFAULT_VIEW = 'resources';
    // これより狭い幅では、サイドバーを本文に重ねて出し入れする（引き出し）。shell.css は body の sidebar-drawer だけを見る
    const drawerQuery = window.matchMedia('(max-width: 1023.98px)');

    // スマートフォンの幅。引き出しに加えて縦の帯も隠し、ヘッダーのボタン（data-sidebar-toggle）でまとめて開ける。CSS は body の is-phone だけを見る
    const phoneQuery = window.matchMedia('(max-width: 639.98px)');

    let view = DEFAULT_VIEW;
    // 表示中の画面の URL。リダイレクトしない POST では、アドレスバーと違う
    let screenUrl = window.location.href;
    // 帯のボタンで本文に画面を開いている途中の区画。画面が出たら切り替える（未保存の確認で取りやめたときは、切り替えない）
    let opening = null;
    // 区画ごとのスクロールの位置。hidden にすると失われるので控える
    const scrolls = {};
    // 引き出しにする前（広い幅）に、サイドバーを閉じていたか
    let wideHidden = false;

    function pane(name) {
        return document.querySelector('#evoSidebar > [data-sidebar-view="' + name + '"]');
    }

    function button(name) {
        return document.querySelector('#evoActivityBar [data-sidebar-show="' + name + '"]');
    }

    function toggleButton() {
        return document.querySelector('#topMenu [data-sidebar-toggle]');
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
        if (toggleButton()) {
            toggleButton().setAttribute('aria-expanded', String(!isClosed()));
        }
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

    // url のクエリがすべて、表示中の画面と一致するか
    function isOnScreen(url) {
        const current = new URL(screenUrl, window.location.href).searchParams;
        return Array.from(new URL(url, window.location.href).searchParams).every(function (pair) {
            return current.get(pair[0]) === pair[1];
        });
    }

    // 本文の画面と組になった区画（帯のボタンの data-sidebar-url）なら、その区画に切り替える。閉じているサイドバーは、帯のボタンで開いた画面のときだけ開く
    function showForScreen() {
        const el = Array.from(document.querySelectorAll('#evoActivityBar [data-sidebar-url]')).find(item => isOnScreen(item.dataset.sidebarUrl));
        const name = el ? el.dataset.sidebarShow : null;
        const chosen = name !== null && name === opening;
        opening = null;
        if (name === null) {
            return;
        }
        show(name, chosen);
        if (chosen && isClosed() && !isDrawer()) {
            window.mainMenu.defaultTreeFrame(true);
        }
    }

    // 表示中の画面を開くリンク（モジュール・検索の結果・ヘッダーのメニュー）に aria-current を付ける。リンクのクエリがすべて一致するものを対象にする
    function markCurrent() {
        document.querySelectorAll('.sidebar-list a[href], #topMenu [role="menuitem"][href]').forEach(function (link) {
            if (isOnScreen(link.href)) {
                link.setAttribute('aria-current', 'page');
            } else {
                link.removeAttribute('aria-current');
            }
        });
    }

    function isDrawer() {
        return document.body.classList.contains('sidebar-drawer');
    }

    // 幅に合わせて引き出しにする・やめる。引き出しは閉じた状態から始め、やめたら広い幅での開閉に戻す
    function applyDrawer() {
        const body = document.body.classList;
        const drawer = drawerQuery.matches;
        if (drawer) {
            wideHidden = body.contains('tree-hidden');
        }
        body.toggle('sidebar-drawer', drawer);
        body.toggle('tree-hidden', drawer || wideHidden);
        // 設定でツリーを細くするのは、広い幅のときだけ（header.inc.php の --shell-tree-narrow）
        const narrow = parseFloat(getComputedStyle(document.documentElement).getPropertyValue('--shell-tree-narrow')) > 0;
        body.toggle('tree-narrow', narrow && !drawer);
    }

    function applyPhone() {
        document.body.classList.toggle('is-phone', phoneQuery.matches);
    }

    // body を開いた直後に呼ぶ（header.inc.php）。描き終わってから閉じると、開いたサイドバーが一瞬見える
    function initDrawer() {
        applyDrawer();
        applyPhone();
        wideHidden = window.treeopen === 0;
        drawerQuery.addEventListener('change', applyDrawer);
        phoneQuery.addEventListener('change', applyPhone);
    }

    function openDrawer() {
        if (isDrawer() && isClosed()) {
            window.mainMenu.defaultTreeFrame(true);
        }
    }

    function closeDrawer() {
        if (isDrawer() && !isClosed()) {
            window.mainMenu.hideTreeFrame(true);
        }
    }

    // 画面が移ったら閉じる。移動先をツリーで選ぶ画面では、開いたままにする
    function closeDrawerAfterLoad() {
        if (!window.tree || window.tree.ca !== 'move') {
            closeDrawer();
        }
    }

    // 引き出しの外側（shell.css の body::after の幕）を押したとき。幕は疑似要素なので、target は body になる
    // 中で押して外で離したとき（文字をなぞって選ぶなど）も click の target は body になるので、押し始めた所も見る
    let pressedOutside = false;
    document.addEventListener('pointerdown', function (e) {
        pressedOutside = e.target === document.body;
    }, true);
    document.addEventListener('click', function (e) {
        if (pressedOutside && e.target === document.body) {
            closeDrawer();
        }
    });

    // Esc で閉じる。入力中と、メニュー・ダイアログを閉じる Esc では閉じない
    document.addEventListener('keydown', function (e) {
        if (e.key !== 'Escape' || e.defaultPrevented || !isDrawer() || isClosed()
            || window.Evo.closest(e, 'input, select, textarea, [contenteditable]')
            || document.querySelector('dialog[open], :popover-open')) {
            return;
        }
        const focused = document.querySelector('#evoSidebar:focus-within, #evoActivityBar:focus-within');
        closeDrawer();
        // スマートフォンの幅では、帯も一緒に隠れるので、ヘッダーのボタンへ戻す
        const back = phoneQuery.matches ? toggleButton() : button(view);
        if (focused && back) {
            back.focus();
        }
    });

    // ヘッダーのボタン。最後に選んだ区画のまま開け閉めする
    document.addEventListener('click', function (e) {
        if (!window.Evo.closest(e, '[data-sidebar-toggle]')) {
            return;
        }
        if (isClosed()) {
            openDrawer();
        } else {
            closeDrawer();
        }
    });

    // 帯のボタン。出している区画のボタンをもう一度押すと、サイドバーを閉じる。
    // 本文の画面と組になった区画では、画面が出ていなければ先に開く（切り替えは showForScreen()）。引き出しでは、画面を移らず区画だけを出す
    document.addEventListener('click', function (e) {
        const el = window.Evo.closest(e, '#evoActivityBar [data-sidebar-show]');
        if (!el) {
            return;
        }
        const name = el.dataset.sidebarShow;
        const url = el.dataset.sidebarUrl;
        opening = null;
        if (url && !isDrawer() && !isOnScreen(url)) {
            opening = name;
            window.EvoShell.navigate(url);
            return;
        }
        if (name === view && !isClosed()) {
            window.mainMenu.hideTreeFrame(true);
            return;
        }
        show(name, true);
        if (isClosed()) {
            window.mainMenu.defaultTreeFrame(true);
        }
    });

    // 帯の中は、矢印のキーでも移れる（縦に並ぶときは上下、サイドバーの上に横に並ぶときは左右）
    document.addEventListener('keydown', function (e) {
        const el = window.Evo.closest(e, '#evoActivityBar .activity-bar__item');
        if (!el) {
            return;
        }
        const forward = document.documentElement.dir === 'rtl' ? -1 : 1;
        const horizontal = getComputedStyle(el.parentElement).flexDirection === 'row';
        const step = (horizontal ? { ArrowRight: forward, ArrowLeft: -forward } : { ArrowDown: 1, ArrowUp: -1 })[e.key];
        if (!step || e.altKey || e.ctrlKey || e.metaKey || e.shiftKey) {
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
        if (!detail.reloaded) {
            showForScreen();
            closeDrawerAfterLoad();
        }
    });

    // サイドバーの開閉（つまみ・ツリーのボタンからも変わる）を、帯のボタンの押された状態に写す
    window.Evo.ready(function () {
        showForScreen();
        closeDrawerAfterLoad();
        new MutationObserver(sync).observe(document.body, { attributes: true, attributeFilter: ['class'] });
    });

    try {
        view = localStorage.getItem(VIEW_KEY) || DEFAULT_VIEW;
    } catch (e) {
        // 保存領域が使えないときは、リソースから始める
    }

    window.EvoSidebar = { show: show, sync: sync, markCurrent: markCurrent, initDrawer: initDrawer, openDrawer: openDrawer, closeDrawer: closeDrawer };
})();
