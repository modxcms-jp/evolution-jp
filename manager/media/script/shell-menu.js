// ヘッダー（manager/frames/menu.php の #topMenu）の処理中の表示・セッションの確認と、旧フレームの名前の窓口 window.mainMenu。
// ページを読んだときに 1 回だけ動く（ヘッダーの読み直しでは動き直さない）。
// 関数は、外部の拡張から名前で呼ばれるので、グローバルのまま置く。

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

Evo.ready(function () {
    window.setInterval(keepMeAlive, 1000 * 60);
    if (top.__hideTree) {
        hideTreeFrame();
    }
});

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

// 登録は 1 回だけ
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

// 旧フレーム参照(top.mainMenu.X)の互換API。シェルではこのオブジェクトが窓口になる
window.mainMenu = {
    keepMeAlive: keepMeAlive,
    hideTreeFrame: hideTreeFrame,
    defaultTreeFrame: defaultTreeFrame,
    reloadtree: reloadtree,
    reloadmenu: reloadmenu,
    work: function () { window.work(); },
    stopWork: function () { window.stopWork(); }
};
