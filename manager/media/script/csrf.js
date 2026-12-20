/**
 * 管理画面のCSRFトークン自動付与
 *
 * トークンは header.inc.php が出力する <meta name="csrf-token"> から取得する。
 * 画面ごとの対応に頼らず、送信経路によらず同一オリジンへのPOSTに必ずトークンを付ける。
 * - フォーム: submitイベント(クリック/Enter/requestSubmit)と form.submit() 直接呼び出しの両方で、
 *   送信直前に hidden の csrf_token を補う。AJAX遷移で後から差し込まれたフォームや、
 *   target 付きでシェルを経由しないネイティブ送信も対象になる
 * - XMLHttpRequest / fetch（アドオンが読み込んだ jQuery の AJAX も XHR を通るので含まれる）: メソッドによらず X-CSRF-Token ヘッダを付ける。
 *   GET でも状態を変える操作（サーバー側の csrfProtectedActions()）があり、シェルの GET 遷移も対象になるため。
 *   呼び出し側が既に付けている場合は重複させない
 * - 状態を変える操作（サーバー側の csrfProtectedActions()）は POST でしか受け付けない（GET・HEAD は 405）。
 *   JS からは EvoCsrf.post(url) で送る。id などのパラメータは url のクエリに残し、本文はトークンだけにする。
 *   PHP が出力するリンク・ボタンは data-evo-post 属性を付ける（クリックで href / data-href へ POST する。
 *   値を "full" にすると、シェルを通さず画面全体を移す。ログアウトなど）。
 *   data-evo-confirm 属性に文（HTML。属性の値としてエスケープして出す）を書くと、EvoDialog.confirm() で確かめて OK のときだけ送る（見出しは data-evo-confirm-title）
 * - EvoCsrf.url(url) は URL に csrf_token を付ける。状態を変える操作には使えなくなったため非推奨（外部の拡張のために残す）
 *
 * shell.js が HTMLFormElement.prototype.submit を退避して使うため、shell.js より先に読み込むこと。
 */
(function () {
    'use strict';

    var FIELD_NAME = 'csrf_token';
    var HEADER_NAME = 'X-CSRF-Token';

    function getToken() {
        var meta = document.querySelector('meta[name="csrf-token"]');
        return meta ? meta.getAttribute('content') : '';
    }

    function isSameOrigin(url) {
        try {
            return new URL(url, window.location.href).origin === window.location.origin;
        } catch (e) {
            return false;
        }
    }

    window.EvoCsrf = {
        token: getToken,
        // ログインし直してセッションが変わったとき、画面に残っているトークンを差し替える
        // （<meta name="csrf-token"> と、文書の中の input[name="csrf_token"]）
        replaceToken: function (token) {
            if (!token) {
                return;
            }
            var meta = document.querySelector('meta[name="csrf-token"]');
            if (meta) {
                meta.setAttribute('content', token);
            }
            document.querySelectorAll('input[name="' + FIELD_NAME + '"]').forEach(function (field) {
                field.value = token;
            });
        },
        // 非推奨。URL に csrf_token を付ける（PHP の csrfUrl() と同じ形）。状態を変える操作は GET では受け付けないので、post() を使う
        url: function (url) {
            var token = getToken();
            if (!token) {
                return url;
            }
            return url + (String(url).indexOf('?') === -1 ? '?' : '&') + FIELD_NAME + '=' + encodeURIComponent(token);
        },
        // url へ POST する。パラメータは url のクエリのまま送り、本文はトークンだけにする。
        // シェルの中では EvoShell.submit() で #mainPane に表示する。opts.fullPage が true なら画面全体を移す。
        // opts.fields（[名前, 値] の組の配列）は、本文に hidden として足す（batch[] など、同じ名前を何度も足せる）。
        // 送ったら true、未保存の確認でキャンセルされて送らなかったら false を返す
        post: function (url, opts) {
            var form = document.createElement('form');
            form.method = 'post';
            form.setAttribute('action', url);
            form.style.display = 'none';
            var field = document.createElement('input');
            field.type = 'hidden';
            field.name = FIELD_NAME;
            field.value = getToken();
            form.appendChild(field);
            ((opts && opts.fields) || []).forEach(function (pair) {
                var extra = document.createElement('input');
                extra.type = 'hidden';
                extra.name = pair[0];
                extra.value = pair[1];
                form.appendChild(extra);
            });

            var inShell = document.body && document.body.classList.contains('evo-shell')
                && window.EvoShell && typeof window.EvoShell.submit === 'function';
            if (inShell && !(opts && opts.fullPage)) {
                // EvoShell.submit() は未保存の確認をせずに画面を差し替えるため、navigate() と同じく先に確かめる。
                // 画面全体を移すときは、ブラウザの beforeunload で確かめる
                if (typeof window.EvoShell.confirmIfDirty === 'function' && !window.EvoShell.confirmIfDirty()) {
                    return false;
                }
                window.EvoShell.submit(form);
                return true;
            }
            form.setAttribute('data-no-ajax', '');
            document.body.appendChild(form);
            formSubmit.call(form);
            return true;
        }
    };

    // data-evo-post を付けたリンク・ボタンのクリックを POST にする。
    // インラインの onclick（confirm など）で取り消されたときは送らない。shell.js のリンクの横取りより先に登録される
    document.addEventListener('click', function (e) {
        if (e.defaultPrevented || e.button !== 0 || e.metaKey || e.ctrlKey || e.shiftKey || e.altKey) {
            return;
        }
        var el = e.target && e.target.closest ? e.target.closest('[data-evo-post]') : null;
        if (!el) {
            return;
        }
        var url = el.getAttribute('data-href') || el.getAttribute('href');
        if (!url || url === '#') {
            return;
        }
        e.preventDefault();
        var options = { fullPage: el.getAttribute('data-evo-post') === 'full' };
        var message = el.getAttribute('data-evo-confirm');
        if (!message) {
            window.EvoCsrf.post(url, options);
            return;
        }
        window.EvoDialog.confirm(message, el.getAttribute('data-evo-confirm-title') || '', function (ok) {
            if (ok) {
                window.EvoCsrf.post(url, options);
            }
        });
    });

    function ensureFormToken(form) {
        if (!form || String(form.getAttribute('method') || '').toLowerCase() !== 'post') {
            return;
        }
        // form.action は name="action" の入力要素に隠されるため属性から読む
        if (!isSameOrigin(form.getAttribute('action') || window.location.href)) {
            return;
        }
        var token = getToken();
        if (!token) {
            return;
        }
        var field = form.querySelector('input[name="' + FIELD_NAME + '"]');
        if (!field) {
            field = document.createElement('input');
            field.type = 'hidden';
            field.name = FIELD_NAME;
            form.insertBefore(field, form.firstChild);
        }
        if (!field.value) {
            field.value = token;
        }
    }

    // クリック/Enter/requestSubmit。shell.js等のバブリング段階のハンドラがFormDataを作る前に補う
    document.addEventListener('submit', function (e) {
        if (e.target && e.target.tagName === 'FORM') {
            ensureFormToken(e.target);
        }
    }, true);

    // form.submit() はsubmitイベントを発火しない
    var formSubmit = HTMLFormElement.prototype.submit;
    HTMLFormElement.prototype.submit = function () {
        ensureFormToken(this);
        return formSubmit.call(this);
    };

    // XMLHttpRequest（アドオンが読み込んだ jQuery の AJAX もここを通る）。
    // 呼び出し側の設定に左右されないよう、XHR自体で付与する
    var xhrOpen = XMLHttpRequest.prototype.open;
    var xhrSetRequestHeader = XMLHttpRequest.prototype.setRequestHeader;
    var xhrSend = XMLHttpRequest.prototype.send;

    XMLHttpRequest.prototype.open = function (method, url) {
        this._evoCsrf = { method: method, url: url, hasHeader: false };
        return xhrOpen.apply(this, arguments);
    };

    XMLHttpRequest.prototype.setRequestHeader = function (name, value) {
        if (this._evoCsrf && String(name).toLowerCase() === HEADER_NAME.toLowerCase()) {
            this._evoCsrf.hasHeader = true;
        }
        return xhrSetRequestHeader.apply(this, arguments);
    };

    XMLHttpRequest.prototype.send = function () {
        var info = this._evoCsrf;
        if (info && !info.hasHeader && isSameOrigin(info.url)) {
            var token = getToken();
            if (token) {
                xhrSetRequestHeader.call(this, HEADER_NAME, token);
            }
        }
        return xhrSend.apply(this, arguments);
    };

    if (typeof window.fetch === 'function') {
        var nativeFetch = window.fetch;
        window.fetch = function (input, init) {
            var isRequest = typeof Request !== 'undefined' && input instanceof Request;
            var url = isRequest ? input.url : String(input);
            if (isSameOrigin(url)) {
                var headers = new Headers((init && init.headers) || (isRequest ? input.headers : undefined));
                var token = getToken();
                if (token && !headers.has(HEADER_NAME)) {
                    headers.set(HEADER_NAME, token);
                    init = Object.assign({}, init, { headers: headers });
                }
            }
            return nativeFetch.call(window, input, init);
        };
    }
})();
