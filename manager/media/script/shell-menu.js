// 上のメニュー（manager/frames/menu.php の #topMenu）の動きと、旧フレームの名前の窓口 window.mainMenu。
// ページを読んだときに 1 回だけ動く（メニューの読み直しでは動き直さず、#topMenu の中の script が initMenuState() を呼ぶ）。
// 関数は、外部の拡張やメニューの href・onclick から名前で呼ばれるので、グローバルのまま置く。

// 文言（menu.php が #topMenu の data-menu-text に出す）。メニューを読み直すと新しくなる
function menuText(key) {
    var menu = document.getElementById('topMenu');
    return menu && menu.dataset.menuText ? JSON.parse(menu.dataset.menuText)[key] : '';
}

// 処理中の印（回る輪と文言）を出す。lead は輪の前の空白
function showProgress(el, text, lead) {
    var spinner = document.createElement('span');
    spinner.className = 'evo-loading-spinner';
    spinner.setAttribute('aria-hidden', 'true');
    el.replaceChildren(lead || '\u00a0', spinner, '\u00a0' + text);
}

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
        if (link.protocol !== 'http:' && link.protocol !== 'https:') return;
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

// 60 秒ごと・タブが見える状態に戻ったとき・回線が戻ったときに、セッションの状態を確かめる。
// options.quiet が true なら、null のときに知らせも開き直しもしない。
// 結果（'ok'・'renewed'・null・通信の失敗は 'error'）で解決する Promise を返す。
// renewed: 同じユーザーでログインが戻った（ログイン状態の維持）。画面のトークンを差し替える。保存の知らせは shell.js が出す。
// null: セッションが無い。未保存の変更かモーダルがあれば、入力を失わないよう開き直さずに 1 回だけ知らせる
function keepMeAlive(options) {
    var tokInput = document.getElementById('sessTokenInput');
    var uidInput = document.getElementById('sessUidInput');
    var tok = tokInput ? tokInput.value : '';
    var params = new URLSearchParams({
        "tok": tok,
        "uid": uidInput ? uidInput.value : '',
        "o": Math.random()
    });
    window.__keepAliveLastAt = Date.now();
    // 失敗時（HTTP エラー・JSON でない応答）は何もしない
    return Evo.fetch('session_keepalive.php?' + params.toString())
        .then(function (response) {
            if (!response.ok) throw new Error('keepalive ' + response.status);
            return response.json();
        })
        .then(function (resp) {
            // 空の応答・JSON でない応答は通信の失敗として扱う（status が null のときだけ、セッションが無い）
            if (!resp || typeof resp !== 'object') throw new Error('keepalive empty');
            var status = resp.status;
            if (status === 'ok') {
                window.__keepAliveLostNoticed = false;
                return 'ok';
            }
            if (status === 'renewed') {
                window.__keepAliveLostNoticed = false;
                var current = document.getElementById('sessTokenInput');
                if (current && resp.tok) current.value = resp.tok;
                if (window.EvoCsrf) EvoCsrf.replaceToken(resp.csrf);
                return 'renewed';
            }
            // 保存が断られた直後の呼び出し（quiet）は、呼んだ側が知らせるので、ここでは知らせず開き直しもしない
            if (options && options.quiet) {
                window.__keepAliveLostNoticed = true;
                return null;
            }
            if (EvoShell.hasUnsavedWork()) {
                if (!window.__keepAliveLostNoticed) {
                    window.__keepAliveLostNoticed = true;
                    EvoDialog.alert(EvoShell.sessionLostMessage, '', null, { icon: 'warning' });
                }
                return null;
            }
            // ログイン画面（期限切れ）か、別のユーザーでログインし直した管理画面になる
            EvoShell.refresh('page');
            return null;
        })
        .catch(function () {
            window.__keepAliveLastAt = 0;
            return 'error';
        });
}

// 登録は 1 回だけ（メニューの再読込は #topMenu の中の script だけを実行するので、このスクリプトは全体の読み込みで 1 回読まれる。window.mainMenu 経由で今の keepMeAlive を呼ぶ）
if (!window.__keepAliveEventsBound) {
    window.__keepAliveEventsBound = true;
    var keepAliveOnReturn = function () {
        if (document.visibilityState === 'hidden') return;
        if (Date.now() - (window.__keepAliveLastAt || 0) < 5000) return;
        if (window.mainMenu) window.mainMenu.keepMeAlive();
    };
    document.addEventListener('visibilitychange', keepAliveOnReturn);
    window.addEventListener('online', keepAliveOnReturn);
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
        showProgress(elm, menuText('loadingTree'), '\u00a0\u00a0');
        elm.style.display = '';
    }
    top.tree.restoreTree();
}

function reloadmenu() {
    var elm = document.getElementById('buildText');
    if (elm) {
        showProgress(elm, menuText('loadingMenu'), '\u00a0\u00a0');
        elm.style.display = '';
    }
    EvoShell.reloadMenu();
}

// GENERAL FUNCTIONS - Work
// These functions are used for showing the user the system is working
window.work = function() {
    var workText = document.getElementById('workText');
    if (workText) showProgress(workText, menuText('working'));
}

window.stopWork = function() {
    document.getElementById('workText').innerHTML = '';
}

// GENERAL FUNCTIONS - Remove locks
// This function removes locks on documents, templates, parsers, and snippets
function removeLocks() {
    if (confirm(menuText('confirmRemoveLocks')) == true) {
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
