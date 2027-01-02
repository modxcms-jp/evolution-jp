/*
 * EvoShell - 管理画面シェルのSPAナビゲーション (frameset代替)
 *
 * コンテンツ領域(#mainPane)だけをfetchで差し替え、メニューとツリーを
 * 再描画せずに画面遷移する。URLはHistory API(pushState)で同期する。
 * サーバー側は X-Requested-With: XMLHttpRequest を検出すると
 * header/footer抜きの断片HTMLを X-Evo-Pane ヘッダー付きで返す(manager/index.php)。
 * Vanilla JS (ES6+)。jQueryには依存しない。
 */
(function () {
    'use strict';

    // 現在表示中の内容に対応するURL(popstateキャンセル時に履歴を戻すために追跡する)
    let currentUrl = window.location.href;
    // モーダルに表示中のコンテンツのURL。モーダル内フォームのaction=""(自己送信)は
    // ページのURLではなくこちらを基準に解決する(モーダルはhistoryに触らないため乖離する)
    let currentModalUrl = '';
    // モーダル内でPOST(保存)が行われたか。真なら閉じる際に背後の#mainPaneを再取得する
    let modalDirty = false;
    // フォームに data-unsaved-guard のあるモーダルで、保存していない入力があるか（背後の画面の window.documentDirty とは別）
    let modalUnsaved = false;
    // 自分で履歴を戻す・進めて popstate を待っている間は、その後に行う処理。待っていなければ null
    let traversal = null;
    // 履歴の移動が終わるまで待たせる画面の移動
    let deferred = [];
    // モーダルを開く前にフォーカスのあった要素(押したボタンやリンク)。閉じたときに、そこへフォーカスを戻す
    let modalOpener = null;
    // 今の履歴の位置が、モーダルの項目か（pushModalEntry() と popstate で更新する）
    let onModalEntry = false;
    // 出しているモーダルが、閉じる前に確かめる画面（data-unsaved-guard）を出したか。エラーの表示に変わっても、閉じるまで残す
    let modalGuarded = false;
    // openPicker/openFilePickerで開いたピッカーの選択結果を受け取るコールバック
    let pickerCallback = null;
    // 画面を差し替える要求（request()）を始めた順の番号。本体(#mainPane)とモーダルは別に数える。
    // 応答が届いたとき、番号が最後でなければ、その後に別の画面を始めている（または閉じた）ので画面を差し替えない
    const generations = { main: 0, modal: 0 };
    // 最後に始めた要求が終わったか（モーダルを閉じたときは、最後の要求が無いので終わった扱い）
    const latestDone = { main: true, modal: true };
    // 本体で最後に始めた要求が、同じ画面の取り直し（reloadPane()）か
    let latestIsReload = false;
    // 保存の応答（refresh=reload）が、あとから始めた要求より遅れて届いたときの印。最後の要求の応答が届いたところで、その移動先を読み直す
    const pendingReload = { main: false, modal: false };
    // 本文の POST の送信を待たせる Promise（EvoShell.holdSubmit()）。待つものが無ければ null
    let submitHold = null;

    function resolveUrl(url) {
        return new URL(url, window.location.href).href;
    }

    // data-shell-once="<グローバル変数の名前>" の付いたスクリプト（外部のライブラリの本体）の、読めた URL と、そのとき出来た変数の値。
    // 変数が出来ていれば読めたとみなす。変数が覚えた値のままのあいだは、画面を移っても読み直さない
    // （別のスクリプトが同じ名前の変数を作り直していたら読み直す）。全体の読み込みで読んだものは DOMContentLoaded で拾う
    const loadedOnceScripts = new Map();

    function rememberOnceScript(el, resolvedUrl) {
        const name = el.getAttribute('data-shell-once');
        if (name && window[name]) {
            loadedOnceScripts.set(resolvedUrl, window[name]);
        }
    }

    function isLoadedOnce(el, resolvedUrl) {
        const name = el.getAttribute('data-shell-once');
        return !!name && loadedOnceScripts.has(resolvedUrl) && window[name] === loadedOnceScripts.get(resolvedUrl);
    }

    function hasLiveScriptTag(resolvedUrl, exceptNode) {
        return Array.from(document.querySelectorAll('script[src]')).some(function (el) {
            if (el === exceptNode) {
                return false;
            }
            const src = el.getAttribute('src');
            return src && resolveUrl(src) === resolvedUrl;
        });
    }

    function isManagerUrl(url) {
        const resolved = new URL(url, window.location.href);
        if (resolved.origin !== window.location.origin) {
            return false;
        }
        const base = window.location.pathname.replace(/[^\/]*$/, '');
        return resolved.pathname === base + 'index.php' || resolved.pathname === base;
    }

    // target="main" は frameset 時代の「本文のフレーム」。シェルでは本文が #mainPane なので、target の無いリンク・フォームと同じに扱う
    function hasOwnTarget(el) {
        const target = el.getAttribute('target');
        return !!target && target !== 'main';
    }

    function normalizeManagerUrl(url) {
        const resolved = new URL(url, window.location.href);
        if (!isManagerUrl(resolved.href)) {
            return resolved.href;
        }
        if (resolved.searchParams.get('a') === '2') {
            resolved.searchParams.delete('a');
            resolved.pathname = window.location.pathname.replace(/(?:index\.php)?$/, '');
        }
        return resolved.href;
    }

    function getCsrfToken() {
        const meta = document.querySelector('meta[name="csrf-token"]');
        return meta ? meta.getAttribute('content') : '';
    }

    // フォーカス中の入力欄の変更は、blur するまで change が出ず、未保存の印にまだ反映されない。
    // 先に blur して change を出させる（印を見る前・画面を差し替える前に呼ぶ）
    function commitFocusedField(pane) {
        const el = document.activeElement;
        if (pane && el && el !== document.body && pane.contains(el) && typeof el.blur === 'function') {
            el.blur();
        }
    }

    function confirmIfDirty() {
        commitFocusedField(document.getElementById('mainPane'));
        if (!window.documentDirty) {
            return true;
        }
        const ok = window.confirm(EvoShell.unsavedMessage);
        if (ok) {
            window.documentDirty = false;
        }
        return ok;
    }

    // 「処理中」の表示は、始めた request() の数が 0 に戻るまで出す
    // （応答が後から届く要求が重なっても、先に終わった要求が消さないように）
    let workCount = 0;

    function startWork() {
        workCount++;
        if (window.mainMenu && typeof window.mainMenu.work === 'function') {
            window.mainMenu.work();
        }
    }

    function stopWork() {
        workCount = Math.max(0, workCount - 1);
        if (workCount === 0 && window.mainMenu && typeof window.mainMenu.stopWork === 'function') {
            window.mainMenu.stopWork();
        }
    }

    // 差し替えたHTML内の<script>は自動実行されないため、生成し直して順次実行する。
    // src のある <script> は onload を待つので、その間にブラウザが JS で整える前の HTML
    // （タブの見出しが縦に並ぶ、全タブの中身が出ているなど）を描いてしまう。
    // 呼び出し側は差し替える前に container へ evo-pane-pending（shell.css）を付けて隠し、done の最初で外す
    function executeScripts(container, done) {
        const scripts = Array.from(container.querySelectorAll('script'));

        function runNext(index) {
            if (index >= scripts.length) {
                if (done) done();
                return;
            }
            const old = scripts[index];
            // 先に動いたスクリプトが、まだ動かしていないスクリプトごと画面を消すことがある
            // （MM の accessdenied など）。文書から外れたスクリプトは、ブラウザと同じく動かさない
            if (!old.isConnected) {
                runNext(index + 1);
                return;
            }
            const src = old.getAttribute('src');

            if (src) {
                const resolved = resolveUrl(src);
                // 「過去に一度読んだ」だけで永久スキップすると、#mainPane差し替えで
                // 消えたページ専用script(TinyMCE初期化補助など)が再訪時に復活しない。
                // 現在のDOMに同一scriptタグが生きている場合だけ重複読込を避ける
                if (hasLiveScriptTag(resolved, old)) {
                    runNext(index + 1);
                    return;
                }
                // ライブラリの本体は、一度読んだら読み直さない（作り直すと、前の本体が窓に付けたリスナーなどが残る）
                if (isLoadedOnce(old, resolved)) {
                    runNext(index + 1);
                    return;
                }
                const el = document.createElement('script');
                Array.from(old.attributes).forEach(function (attr) {
                    if (attr.name === 'async' || attr.name === 'defer') {
                        return;
                    }
                    el.setAttribute(attr.name, attr.value);
                });
                el.async = false;
                el.onload = function () {
                    rememberOnceScript(el, resolved);
                    runNext(index + 1);
                };
                el.onerror = function () {
                    runNext(index + 1);
                };
                old.parentNode.replaceChild(el, old);
                return;
            }

            const el = document.createElement('script');
            Array.from(old.attributes).forEach(function (attr) {
                if (attr.name === 'async' || attr.name === 'defer') {
                    return;
                }
                el.setAttribute(attr.name, attr.value);
            });
            el.text = old.text;
            old.parentNode.replaceChild(el, old);
            runNext(index + 1);
        }

        runNext(0);
    }

    function fullReload(url) {
        window.location.href = normalizeManagerUrl(url);
    }

    // セッション切れのとき、ログイン画面を出すためにページ全体を読み直す。
    // # を付けたままだと、今と同じ URL（戻る・進むの移動先など）への代入はページ内の移動になり、読み直されない
    function reloadForLogin(url) {
        window.location.href = normalizeManagerUrl(url).split('#')[0];
    }

    function isFullDocumentHtml(text) {
        return /<\s*html\b/i.test(text);
    }

    function paneTargetFromHash(pane, hash) {
        if (!pane || !hash || hash === '#') {
            return null;
        }
        const id = decodeURIComponent(hash.slice(1));
        if (!id) {
            return null;
        }
        const byId = pane.ownerDocument.getElementById(id);
        if (byId && pane.contains(byId)) {
            return byId;
        }
        return Array.from(pane.querySelectorAll('[name]')).find(function (element) {
            return element.getAttribute('name') === id;
        }) || null;
    }

    function scrollPaneToHash(url) {
        const pane = document.getElementById('mainPane');
        const hash = new URL(url, window.location.href).hash;
        const target = pane ? paneTargetFromHash(pane, hash) : null;
        if (!target) {
            return;
        }
        requestAnimationFrame(function () {
            const paneTop = pane.getBoundingClientRect().top;
            const targetTop = target.getBoundingClientRect().top;
            pane.scrollTop += targetTop - paneTop;
            window.scrollTo(0, 0);
        });
    }

    function responseUrlWithRequestHash(responseUrl, requestUrl) {
        const finalUrl = new URL(responseUrl, window.location.href);
        const requested = new URL(requestUrl, window.location.href);
        if (requested.hash) {
            finalUrl.hash = requested.hash;
        }
        return normalizeManagerUrl(finalUrl.href);
    }

    // 断片内のスタイルシートを<head>へ移す。
    // 断片ごと消えると、body直下に残るUI部品(ライブラリのポップアップ等)が
    // スタイルを失いシェルのグリッドを崩すため、headに恒久配置して重複は除去する
    function hoistStylesheets(container) {
        container.querySelectorAll('link[rel="stylesheet"]').forEach(function (link) {
            const href = resolveUrl(link.getAttribute('href'));
            const exists = Array.from(document.head.querySelectorAll('link[rel="stylesheet"]')).some(function (el) {
                return resolveUrl(el.getAttribute('href')) === href;
            });
            if (exists) {
                link.remove();
            } else {
                document.head.appendChild(link);
            }
        });
    }

    // 応答全体でドキュメントを書き換える(断片でない完全HTMLが返った場合の保険)。
    // document.writeはアドレスバーを更新しないため、応答先URLをhistoryへ反映する。
    // 画面を移るとき(push)は、直前の画面の項目を残して積む（戻るで管理画面へ戻れる）
    function replaceDocument(html, finalUrl, push) {
        commitFocusedField(document.body);
        window.documentDirty = false;
        if (finalUrl && finalUrl !== window.location.href) {
            if (push) {
                window.history.pushState({ url: finalUrl }, '', finalUrl);
            } else {
                window.history.replaceState({ url: finalUrl }, '', finalUrl);
            }
        }
        document.open();
        document.write(html);
        document.close();
        // document.open() で window のリスナー（シェルの popstate）が消えている。
        // 戻る・進むで別の URL になったら、その URL の画面を読み直す（管理画面ならシェルが戻る。モジュールは 1 回だけ動く）。
        // ページ内リンクのハッシュだけの移動では読み直さない
        const shownUrl = window.location.href.split('#')[0];
        window.addEventListener('popstate', function () {
            if (window.location.href.split('#')[0] !== shownUrl) {
                window.location.reload();
            }
        });
    }

    // 前ページが残したグローバルなUI部品を破棄する(差し替え前のクリーンアップ)
    function teardownPane(pane) {
        document.dispatchEvent(new CustomEvent('evoshell:unload'));

        // TinyMCEはEditorManagerに旧インスタンスが残ると同じidで再初期化できない。
        // ただし全インスタンスを無条件にremove()すると、モーダルを閉じただけで
        // 背後の#mainPane側のエディタまで消えてしまう(モーダル内にエディタを含まない
        // 操作でも発生する重大な副作用だった)。paneの外側にあるエディタは対象外にする
        // 全インスタンスは tinymce.get() で得る（TinyMCE 6 以降は tinymce.editors が無い）
        if (window.tinymce && typeof window.tinymce.get === 'function') {
            window.tinymce.get().slice().forEach(function (editor) {
                const el = typeof editor.getElement === 'function' ? editor.getElement() : null;
                if (el && pane.contains(el)) {
                    editor.remove();
                }
            });
        }

        // タブ（tabpane.js）の幅と見出しの監視を止める。エディタと同じく、pane の中のものだけ
        pane.querySelectorAll('.tab-pane').forEach(function (el) {
            if (el.tabPane) {
                el.tabPane.dispose();
            }
        });
    }

    // <title> を「画面名 | サイト名」にする。書式は header.inc.php が manager_title() で作って渡す。
    // 画面名は #mainPane の最初の [data-page-title] の値、無ければ最初の h1（どちらも無ければサイト名だけ）
    function updateDocumentTitle() {
        const titleEl = document.querySelector('head > title[data-format]');
        if (!titleEl) {
            return;
        }
        const pane = document.getElementById('mainPane');
        const named = pane ? pane.querySelector('[data-page-title]') : null;
        const h1 = pane ? pane.querySelector('h1') : null;
        const source = named && named.getAttribute('data-page-title').trim()
            ? named.getAttribute('data-page-title')
            : (h1 ? h1.textContent : '');
        const screen = source.replace(/\s+/g, ' ').trim();
        document.title = screen
            ? titleEl.getAttribute('data-format').replace('{screen}', function () { return screen; })
            : titleEl.getAttribute('data-site-only');
    }

    // finalUrl はアドレスバーと履歴に残すURL、screenUrl は表示する画面のURL（省略時は finalUrl）。
    // リダイレクトしないPOSTの結果では、アドレスバーは元の画面のまま、表示するのは操作の結果の画面になる
    // reloaded は、同じ画面の取り直し（EvoShell.reloadPane()）のとき true
    function applyFragment(html, finalUrl, push, screenUrl, reloaded) {
        const pane = document.getElementById('mainPane');
        if (!pane) {
            fullReload(finalUrl);
            return;
        }

        teardownPane(pane);
        commitFocusedField(pane);
        // 未保存の印は、画面を実際に差し替えるここで消す（送信を始めた時点では消さない）
        window.documentDirty = false;
        pane.classList.add('evo-pane-pending');
        pane.innerHTML = html;
        pane.scrollTop = 0;
        hoistStylesheets(pane);

        currentUrl = finalUrl;
        if (push) {
            // shellNav: シェルの中で移ってきた履歴の目印（前の履歴も管理画面だと分かる。MM の accessdenied の「戻る」が使う）
            window.history.pushState({ url: finalUrl, shellNav: true }, '', finalUrl);
        }

        // 遷移のたびにツリーのクリック動作を既定(開く)へ戻す(旧header.inc.php相当)
        if (window.tree) {
            window.tree.ca = 'open';
        }

        executeScripts(pane, function () {
            stopWork();
            pane.classList.remove('evo-pane-pending');
            // 断片内のready相当は即時実行済み。共通後処理を行う
            const preLoader = document.getElementById('preLoader');
            if (preLoader) {
                preLoader.style.display = 'none';
            }
            // window.load / DOMContentLoaded 依存の既存ライブラリを再初期化する
            if (window.MODXSortable && typeof window.MODXSortable.init === 'function') {
                window.MODXSortable.init();
            }
            // 編集系アクションでは未保存変更の検知を再バインドする(header.inc.phpで定義)
            if (typeof window.evoBindDirtyTracking === 'function') {
                const action = new URL(finalUrl, window.location.href).searchParams.get('a');
                window.evoBindDirtyTracking(action);
            }
            updateDocumentTitle();
            handleRefreshParam(finalUrl);
            scrollPaneToHash(finalUrl);
            document.dispatchEvent(new CustomEvent('evoshell:load', { detail: { url: finalUrl, screenUrl: screenUrl || finalUrl, reloaded: !!reloaded } }));
        });
    }

    // 閉じる前に未保存を確かめる画面（フォームの data-unsaved-guard）。出していなければ null
    function modalGuardForm() {
        const body = document.getElementById('evoShellModalBody');
        return body ? body.querySelector('form[data-unsaved-guard]') : null;
    }

    function isModalUnsaved() {
        return modalUnsaved && !!modalGuardForm();
    }

    // 利用者の操作でモーダルを閉じる（×・Esc・背景・キャンセル・モーダルの中のリンク）。保存していない入力があれば確かめる。
    // after を渡すと、閉じたあとに呼ぶ（別の画面へ移るので、背後は取り直さない）
    function dismissModal(after) {
        const close = function () {
            closeModal(after ? false : undefined, after);
        };
        if (!isModalUnsaved()) {
            close();
            return;
        }
        window.EvoDialog.confirm(EvoShell.unsavedMessage, '', function (ok) {
            if (ok) {
                close();
            }
        });
    }

    // モーダルで開く画面（番号は header.inc.php が渡す）の URL か
    function isModalScreen(url) {
        return isManagerUrl(url)
            && EvoShell.modalScreens.indexOf(Number(new URL(url, window.location.href).searchParams.get('a'))) !== -1;
    }

    // open は、開いたときにモーダルを出す指定（a=2&open=settings）。閉じたあとや読み直しでは持ち越さない
    function withoutOpenParam(url) {
        const resolved = new URL(url, window.location.href);
        resolved.searchParams.delete('open');
        return resolved.href;
    }

    // 今の履歴の項目が、未保存を確かめるモーダルのために積んだものなら、そのモーダルの URL
    function modalEntry() {
        return (window.history.state && window.history.state.evoModal) || '';
    }

    // 未保存を確かめるモーダルは、開くと履歴を 1 つ積み、「戻る」で閉じる。手前の項目は背後の画面で、open を持たせない
    function pushModalEntry(url) {
        if (modalEntry()) {
            return;
        }
        const shown = window.location.href;
        const base = withoutOpenParam(shown);
        window.history.replaceState(Object.assign({}, window.history.state, { url: base }), '', base);
        window.history.pushState({ url: base, evoModal: url }, '', shown);
        onModalEntry = true;
        currentUrl = withoutOpenParam(currentUrl);
    }

    function traverse(delta, then) {
        traversal = then;
        window.history.go(delta);
    }

    // モーダルのために積んだ履歴を戻し終えてから then を呼ぶ
    function afterModalEntry(then) {
        if (traversal) {
            // 戻り終えてから、もう一度判定する
            deferred.push(function () {
                afterModalEntry(then);
            });
        } else if (modalEntry()) {
            traverse(-1, then);
        } else {
            then();
        }
    }

    // 背後の画面を取り直してよいか。閉じる前に確かめる画面（設定）を閉じたときは、編集のフォーム（POST）がある画面を取り直さない
    // （画面の JS が値を入れた欄など、未保存の印に出ない入力を消さないため）。
    // 取り直して消える入力の無い、操作のボタンだけのフォームには data-refetch-ok を付ける
    function canRefetchPane(guarded) {
        return !window.documentDirty
            && !(guarded && document.querySelector('#mainPane form[method="post" i]:not([data-refetch-ok])'));
    }

    // モーダルを開いている間、操作できなくする背後の部品（.tox-tinymce-aux は本文のエディタのメニューとダイアログ）
    const BEHIND_MODAL = '#topMenu, #evoActivityBar, #evoSidebar, #mainPane, #evoTreeResizer, .tox-tinymce-aux';

    function setBehindInert(inert) {
        document.querySelectorAll(BEHIND_MODAL).forEach(function (el) {
            el.inert = inert;
        });
    }

    // 保存すると管理画面の開き直しが要る欄（data-needs-clean-pane は保存している値）を、変えたか
    function changesCleanPaneField(form) {
        return Array.from(form.querySelectorAll('[data-needs-clean-pane]')).some(function (field) {
            return field.value !== field.getAttribute('data-needs-clean-pane');
        });
    }

    // 背後の画面の URL か（ハッシュと open の違いは見ない）
    function isCurrentScreen(url) {
        const screen = value => withoutOpenParam(value).split('#')[0];
        return screen(url) === screen(currentUrl);
    }

    // 汎用モーダル(data-modalリンク・EvoShell.openModal用)のDOMを遅延生成する
    function getModalElements() {
        let overlay = document.getElementById('evoShellModalOverlay');
        if (overlay) {
            return { overlay: overlay, body: document.getElementById('evoShellModalBody') };
        }
        overlay = document.createElement('div');
        overlay.id = 'evoShellModalOverlay';
        overlay.className = 'hidden';
        overlay.innerHTML =
            '<div id="evoShellModal" role="dialog" aria-modal="true">' +
            '<div id="evoShellModalHeader" class="evo-titlebar">' +
            '<button type="button" class="evo-modal-close evo-titlebar-close" aria-label="Close">&times;</button>' +
            '</div>' +
            '<div id="evoShellModalBody"></div>' +
            '<div id="evoShellModalFooter"></div>' +
            '</div>';
        // 本文より前に置き、同じ id があっても、モーダルの中の label と getElementById が中の要素を指すようにする
        const pane = document.getElementById('mainPane');
        if (pane && pane.parentNode === document.body) {
            document.body.insertBefore(overlay, pane);
        } else {
            document.body.appendChild(overlay);
        }
        overlay.addEventListener('click', function (e) {
            if (e.target === overlay) {
                dismissModal();
            }
        });
        overlay.querySelector('.evo-modal-close').addEventListener('click', function () {
            dismissModal();
        });
        document.addEventListener('keydown', function (e) {
            // モーダルの中の部品が受けて止めた Esc(ファイルブラウザの印を外すなど)では閉じない
            if (overlay.classList.contains('hidden')) {
                return;
            }
            if (e.key === 'Escape' && !e.defaultPrevented) {
                if (modalGuardForm()) {
                    if (e.isComposing) {
                        return;
                    }
                    // 止めないと、ブラウザーがこの Esc で、いま開く確認のダイアログまで閉じる
                    e.preventDefault();
                }
                dismissModal();
            }
        });
        const body = overlay.querySelector('#evoShellModalBody');
        const markUnsaved = function (e) {
            if (e.target.closest('form[data-unsaved-guard]') && !e.target.closest('[data-unsaved-ignore]')) {
                modalUnsaved = true;
            }
        };
        body.addEventListener('input', markUnsaved);
        body.addEventListener('change', markUnsaved);
        // 大きいモーダルは、本文（#mainPane）と同じく、幅を測って狭い幅の並べ方（narrow.css）にする
        if (typeof ResizeObserver === 'function') {
            new ResizeObserver(function () {
                body.classList.toggle('is-narrow', body.parentElement.classList.contains('is-large') && body.offsetWidth < NARROW_PANE);
            }).observe(body);
        }
        // TinyMCE等のダイアログはdocumentのfocusinを監視してフォーカスを奪還するため、
        // モーダル内のフォーカス移動を外へ伝播させない(入力欄が使えなくなるのを防ぐ)
        overlay.addEventListener('focusin', function (e) {
            e.stopPropagation();
        });

        return { overlay: overlay, body: document.getElementById('evoShellModalBody') };
    }

    // 見出しとボタンは本文の外（ヘッダー・フッター）へ移してあるので、中身と別に消す。
    // モーダルは本文より前にあるので、残すと id が本文の要素より先に当たる
    function clearModalChrome() {
        document.querySelectorAll('#evoShellModalHeader h1').forEach(function (el) {
            el.remove();
        });
        document.getElementById('evoShellModalFooter').innerHTML = '';
        document.getElementById('evoShellModal').removeAttribute('aria-labelledby');
    }

    // reloadMain=falseなら、モーダル内の保存(modalDirty)があっても背後の#mainPaneを再取得しない
    // (閉じた直後に別の画面へnavigateする場合、再取得と競合して古い画面が残るのを防ぐ)。
    // 背後で入力していたときも再取得しない
    // after は、積んだ履歴を戻し終えたあとに呼ぶ（もう閉じていても呼ぶ）
    function closeModal(reloadMain, after) {
        const overlay = document.getElementById('evoShellModalOverlay');
        // 閉じたあとに届く、モーダルの応答では開き直さない（中身を待っている間に閉じたときも）
        generations.modal++;
        latestDone.modal = true;
        if (!overlay || overlay.classList.contains('hidden')) {
            if (after) {
                afterModalEntry(after);
            }
            return;
        }
        const body = document.getElementById('evoShellModalBody');
        if (body) {
            teardownPane(body);
            body.innerHTML = '';
        }
        clearModalChrome();
        const guarded = modalGuarded;
        modalGuarded = false;
        currentModalUrl = '';
        pickerCallback = null;
        modalUnsaved = false;
        overlay.classList.add('hidden');
        // 背後の要素へフォーカスを戻すので、その前に操作できるようにする
        setBehindInert(false);
        // 開く前の要素へフォーカスを戻す。モーダルの中にあったフォーカス(中身を消したので body に落ちている)だけを戻し、
        // 利用者がモーダルの外へ移したフォーカスは動かさない
        const opener = modalOpener;
        modalOpener = null;
        if (opener && opener !== document.body && opener.isConnected
            && (document.activeElement === document.body || overlay.contains(document.activeElement))) {
            opener.focus({ preventScroll: true });
        }
        const saved = modalDirty;
        modalDirty = false;
        document.dispatchEvent(new CustomEvent('evoshell:modalclose'));
        const finish = function () {
            // モーダルで保存された変更を背後の画面へ反映する(#mainPaneを黙って再取得)。
            // 背後の入力が消えうるときは取り直さない
            if (saved && reloadMain !== false && canRefetchPane(guarded)) {
                request(currentUrl, { method: 'GET' }, false);
            }
            if (after) {
                after();
            }
        };
        // 「戻る」でなく閉じたときは、積んだ履歴を戻す
        afterModalEntry(finish);
    }

    function applyModalFragment(html, finalUrl) {
        const { overlay, body } = getModalElements();
        if (!body) {
            return;
        }
        overlay.querySelector('.evo-modal-close').setAttribute(
            'aria-label',
            window.EvoShell && typeof window.EvoShell.closeLabel === 'string' && window.EvoShell.closeLabel
                ? window.EvoShell.closeLabel
                : 'Close'
        );
        if (finalUrl) {
            currentModalUrl = finalUrl;
        }
        teardownPane(body);
        body.classList.add('evo-pane-pending');
        body.innerHTML = html;
        body.scrollTop = 0;
        hoistStylesheets(body);
        modalUnsaved = false;
        const modal = document.getElementById('evoShellModal');
        modal.classList.toggle('is-large', !!body.querySelector('form[data-modal-size="large"]'));
        if (modalGuardForm()) {
            modalGuarded = true;
            pushModalEntry(finalUrl);
        }
        const opening = overlay.classList.contains('hidden');
        if (opening) {
            document.getElementById('evoShellModal').style.translate = '';
            modalOpener = document.activeElement;
            // 打ちかけの欄の change を出し、未保存の印を立ててから inert にする
            commitFocusedField(document.getElementById('mainPane'));
            setBehindInert(true);
        }
        overlay.classList.remove('hidden');

        // #actionsはスクロールしないフッターへ、見出し(h1)は固定ヘッダーへ移す
        // (断片側は#mainPane前提のマークアップのため、移動先の存在はここでしか保証できない)
        const footer = document.getElementById('evoShellModalFooter');
        const actions = body.querySelector('#actions');
        if (footer) {
            footer.innerHTML = '';
            if (actions) {
                footer.appendChild(actions);
            }
        }

        const header = document.getElementById('evoShellModalHeader');
        const closeButton = header ? header.querySelector('.evo-modal-close') : null;
        const heading = body.querySelector('h1');
        if (header) {
            header.querySelectorAll('h1').forEach(function (el) {
                el.remove();
            });
            modal.removeAttribute('aria-labelledby');
            if (heading) {
                heading.classList.add('evo-titlebar-title');
                heading.id = heading.id || 'evoShellModalTitle';
                modal.setAttribute('aria-labelledby', heading.id);
                header.insertBefore(heading, closeButton);
            }
        }

        executeScripts(body, function () {
            stopWork();
            body.classList.remove('evo-pane-pending');
            if (window.MODXSortable && typeof window.MODXSortable.init === 'function') {
                window.MODXSortable.init(body);
            }
            document.dispatchEvent(new CustomEvent('evoshell:modalload'));
            // 知らせを出す script だけの応答（権限が無いときの dumpError() など）は、空のモーダルを残さない
            const shown = Array.from(body.childNodes).some(function (node) {
                return node.nodeType === Node.ELEMENT_NODE
                    ? !node.matches('script, style, link')
                    : node.nodeType === Node.TEXT_NODE && node.textContent.trim() !== '';
            });
            if (!shown && !heading && !actions) {
                closeModal();
                return;
            }
            const guard = modalGuardForm();
            // 差し戻された入力（data-unsaved）は、初めから保存していない扱いにする。画面の初期化が出す change は数えない
            if (guard) {
                modalUnsaved = guard.hasAttribute('data-unsaved');
            }
            // 画面が自分でフォーカスを移していなければ、モーダルの中へ移す
            if (!overlay.contains(document.activeElement) && !document.querySelector('dialog[open]')) {
                const target = opening ? body.querySelector('[data-modal-autofocus]') : null;
                if (!target) {
                    modal.setAttribute('tabindex', '-1');
                }
                (target || modal).focus({ preventScroll: true });
            }
        });
    }

    // processorのリダイレクトURLに付くrefreshは、ツリー・メニュー・管理画面の読み直しの合図（受け口はEvoShell.refresh）
    function handleRefreshParam(url) {
        EvoShell.refresh(refreshTargetOf(url));
    }

    function refreshTargetOf(url) {
        return new URL(url, window.location.href).searchParams.get('refresh');
    }

    // 読み直す画面の URL から refresh と # を落とす（refresh を残すと、読み直した先で知らせが読まれない。
    // # が付いたままだと、今と同じ URL への代入がページ内の移動になり、読み直されない）
    function withoutRefreshParam(url) {
        const resolved = new URL(url, window.location.href);
        resolved.searchParams.delete('refresh');
        resolved.hash = '';
        return resolved.href;
    }

    // refresh=reload の読み直し。url が無ければ今のページ。keepDirty が偽なら未保存の印を消して確認なしで読み直す（保存した画面の応答を受けたとき）。真なら印を残し、入力中なら beforeunload の確認が出る（モーダルの保存、応答が届く前に移った別の画面）
    // 処理中の数（startWork/stopWork）は呼び出し側が合わせる
    function reloadWhole(url, keepDirty) {
        if (!keepDirty) {
            window.documentDirty = false;
        }
        fullReload(withoutRefreshParam(url || window.location.href));
    }

    // Content-Disposition: attachment の応答をファイル保存として処理する
    function downloadResponse(response) {
        const disposition = response.headers.get('Content-Disposition') || '';
        const match = disposition.match(/filename\*?=(?:UTF-8'')?"?([^";]+)"?/i);
        let filename = 'download';
        if (match) {
            try {
                filename = decodeURIComponent(match[1]);
            } catch (e) {
                // URLエンコードされていない/不正な%シーケンスはそのまま使う
                filename = match[1];
            }
        }
        return response.blob().then(function (blob) {
            const link = document.createElement('a');
            link.href = URL.createObjectURL(blob);
            link.download = filename;
            document.body.appendChild(link);
            link.click();
            link.remove();
            URL.revokeObjectURL(link.href);
        });
    }

    // 応答待ちのフォーム。同じフォームの送信が重ならないよう、送信中は次の送信を無視する。
    // 値は送信中の印を付けた要素と押したボタン(フォームが画面から外れても、その要素から確実に外す)
    const submittingForms = new WeakMap();

    // 押したボタンだけに出すアニメーションの種類(テーマの --evo-submitting-style)
    const SUBMITTING_STYLES = ['spinner', 'stripes', 'dots'];
    const CLICK_TARGET_SELECTOR = '.actionButtons a, button[type="submit"], button:not([type]), input[type="submit"], input[type="image"]';

    // 直前にクリックされた見えるボタン。submitterの無い送信(form.submit())で押したボタンを知るために使う。
    // 同じクリックの処理の中で送信されたときだけ有効(クリックの直後のタスクで消す)。
    // 送信しないボタンのクリックが残り、後の別の送信(入力欄でEnterなど)の押したボタンと取り違えないため
    let lastClicked = null;

    function isVisible(el) {
        return el.getClientRects().length > 0;
    }

    // 上に貼り付けたタブの行（shell.css）に、CSS の変数で渡す。
    // ページの地（body の背景）: 行の後ろを地と同じ模様で塗り、スクロールした本文を透かさない。
    // #actions の幅: 貼り付いているとき（is-stuck）だけ、右上に固定したボタンの列の分を行の右に空ける。
    // 画面ごとにボタンの数が違うので測る。貼り付く前のボタンは見出しの行にあり、タブとは重ならない。
    // 本文の見えている幅: 見出しの下のボタンの列を、この幅で折り返す。
    // #actions の高さ: ボタンの列が見出しの下にあるとき（is-actions-below）、行をその下に貼り付ける
    const STICKY_TAB_ROW = '.dynamic-tab-pane-control:not(.dynamic-tab-pane-control .dynamic-tab-pane-control) > .tab-row';

    function copyPageBackground() {
        const bg = getComputedStyle(document.body);
        const root = document.documentElement.style;
        root.setProperty('--shell-page-bg-color', bg.backgroundColor);
        root.setProperty('--shell-page-bg-image', bg.backgroundImage);
        root.setProperty('--shell-page-bg-position', bg.backgroundPosition);
        root.setProperty('--shell-page-bg-size', bg.backgroundSize);
        root.setProperty('--shell-page-bg-repeat', bg.backgroundRepeat);
    }

    // 本文がこの幅（px）より狭いとき、狭い幅の並べ方（narrow.css）にする。幅の境目はここだけが持つ
    const NARROW_PANE = 640;

    const actionsObserver = typeof ResizeObserver === 'function'
        ? new ResizeObserver(syncActions)
        : null;

    // 見出しの文字とボタンの列が、1 行に並ばないか。ボタンの数も見出しの長さも画面ごとに違うので測る
    function isActionsCrowded(pane, actions) {
        const title = pane.querySelector('h1');
        if (!actions || !title) {
            return false;
        }
        const range = document.createRange();
        range.selectNodeContents(title);
        const text = range.getBoundingClientRect();
        const box = pane.getBoundingClientRect();
        const textEnd = getComputedStyle(pane).direction === 'rtl' ? box.right - text.left : text.right - box.left;
        // 24: 文字とボタンの列の間（8px）と、ボタンの列の外側の間（16px）
        return text.width > 0 && actions.offsetWidth > 0 && textEnd + actions.offsetWidth + 24 > pane.clientWidth;
    }

    // スマートフォンの幅（sidebar.js の is-phone）で、見出しとボタンの列が 1 行に並ばないとき、主なボタン（.primary。無ければ先頭）のほかを「…」のメニューにまとめる。
    // 項目は、ボタンの列にある元のボタンを押す。元のボタンは narrow.css が見えなくするだけなので、プラグインが隠したり変えたりしたものもそのまま映る
    function foldActions(pane, actions) {
        pane.classList.remove('is-actions-folded');
        const list = actions && actions.querySelector('ul.actionButtons');
        const more = list && list.querySelector(':scope > .actions-more');
        if (!list || !document.body.classList.contains('is-phone')) {
            if (more) {
                more.remove();
            }
            return;
        }
        const buttons = Array.from(list.children).filter(function (li) {
            return li !== more && isVisible(li);
        });
        const main = buttons.find(li => li.classList.contains('primary')) || buttons[0];
        list.querySelectorAll(':scope > .is-main').forEach(li => li.classList.remove('is-main'));
        if (main) {
            main.classList.add('is-main');
        }
        pane.classList.add('is-actions-measuring');
        const fold = buttons.length > 1 && isActionsCrowded(pane, actions);
        pane.classList.remove('is-actions-measuring');
        if (fold && !more) {
            list.appendChild(createMoreButton(list));
        }
        pane.classList.toggle('is-actions-folded', fold);
    }

    function createMoreButton(list) {
        const li = document.createElement('li');
        const button = document.createElement('button');
        li.className = 'actions-more';
        button.type = 'button';
        button.title = EvoShell.moreActionsLabel;
        button.setAttribute('aria-label', EvoShell.moreActionsLabel);
        window.EvoContextMenu.bindItemsButton(button, function () {
            return Array.from(list.children).filter(function (item) {
                return item !== li && !item.classList.contains('is-main') && isVisible(item);
            }).map(item => item.querySelector('a, button, input')).filter(Boolean).map(function (el) {
                return { label: (el.textContent || el.value || '').trim(), onSelect: () => el.click() };
            });
        }, EvoShell.moreActionsLabel);
        li.appendChild(button);
        return li;
    }

    function syncActions() {
        const pane = document.getElementById('mainPane');
        if (!pane) {
            return;
        }
        const actions = pane.querySelector('#actions');
        // 縦のスクロールバーの有無で切り替わりを繰り返さないよう、スクロールバーを含む幅で決める
        pane.classList.toggle('is-narrow', pane.offsetWidth < NARROW_PANE);
        pane.style.setProperty('--shell-pane-width', pane.clientWidth + 'px');
        foldActions(pane, actions);
        pane.classList.toggle('is-actions-below', !document.body.classList.contains('is-phone') && isActionsCrowded(pane, actions));
        pane.style.setProperty('--shell-actions-width', (actions ? actions.offsetWidth : 0) + 'px');
        pane.style.setProperty('--shell-actions-height', (actions ? actions.offsetHeight : 0) + 'px');
    }

    function watchActions() {
        const actions = document.querySelector('#mainPane #actions');
        // 画面の見出し（本文の最初の h1。#actions より前にあるもの）。本文の中のほかの h1（phpinfo の出力など）と分けて、narrow.css が帯にする
        const title = document.querySelector('#mainPane h1');
        const isBeforeActions = title && (!actions || title.compareDocumentPosition(actions) & Node.DOCUMENT_POSITION_FOLLOWING);
        if (isBeforeActions && !title.classList.contains('dashboard-title')) {
            title.classList.add('is-page-title');
        }
        if (actionsObserver) {
            actionsObserver.disconnect();
            const pane = document.getElementById('mainPane');
            if (pane) {
                actionsObserver.observe(pane);
            }
            if (actions) {
                actionsObserver.observe(actions);
            }
        }
        syncActions();
        syncStuckTabRows();
    }

    function syncStuckTabRows() {
        const pane = document.getElementById('mainPane');
        if (!pane) {
            return;
        }
        const paneTop = pane.getBoundingClientRect().top + parseFloat(getComputedStyle(pane).paddingTop);
        pane.querySelectorAll(STICKY_TAB_ROW).forEach(function (row) {
            const stuckTop = paneTop + (parseFloat(getComputedStyle(row).top) || 0);
            row.classList.toggle('is-stuck', pane.scrollTop > 0 && row.getBoundingClientRect().top <= stuckTop + 1);
        });
    }

    let stuckFrame = 0;

    function onPaneScroll() {
        if (!stuckFrame) {
            stuckFrame = requestAnimationFrame(function () {
                stuckFrame = 0;
                syncStuckTabRows();
            });
        }
    }

    // アニメーションを出すボタンを決める。決まらなければnull(今の半透明のまま)
    function resolveTrigger(submitter, targets) {
        const clicked = lastClicked;
        lastClicked = null;
        let trigger = null;
        if (submitter instanceof Element && isVisible(submitter)) {
            trigger = submitter;
        } else if (clicked && clicked.isConnected && targets.some(function (t) {
            return t.contains(clicked);
        })) {
            trigger = clicked;
        }
        if (!trigger) {
            return null;
        }
        const style = getComputedStyle(trigger).getPropertyValue('--evo-submitting-style').trim();
        if (SUBMITTING_STYLES.indexOf(style) === -1) {
            return null;
        }
        // inputは疑似要素を持てない(明滅のみ)ので、種類のクラスは付けない
        trigger.classList.add('evo-submitting-trigger');
        if (trigger.tagName !== 'INPUT') {
            trigger.classList.add('evo-submitting--' + style);
        }
        return { el: trigger, style: style };
    }

    // 送信中の見た目。送信ボタンと、同じ画面(#mainPane/モーダル)のactionButtonsを押せない見た目にする
    function setSubmitting(form, on, submitter) {
        if (on) {
            const container = form.closest('#mainPane, #evoShellModal');
            const targets = [form];
            if (container) {
                container.querySelectorAll('.actionButtons').forEach(function (el) {
                    targets.push(el);
                });
            }
            // 先に登録する。途中で例外が出ても、解除(clear)が付けた印を確実に外せる
            const state = { targets: targets, trigger: null };
            submittingForms.set(form, state);
            state.trigger = resolveTrigger(submitter, targets);
            targets.forEach(function (el) {
                el.classList.add('evo-submitting');
                el.setAttribute('aria-busy', 'true');
            });
            return;
        }
        const state = submittingForms.get(form);
        if (!state) {
            return;
        }
        state.targets.forEach(function (el) {
            el.classList.remove('evo-submitting');
            el.removeAttribute('aria-busy');
        });
        if (state.trigger) {
            state.trigger.el.classList.remove('evo-submitting-trigger', 'evo-submitting--' + state.trigger.style);
        }
        submittingForms.delete(form);
    }

    function getFormData(form, submitter) {
        const formData = new FormData(form);
        if (submitter && submitter.name && !submitter.disabled) {
            formData.append(submitter.name, submitter.value);
        }
        return formData;
    }

    // POSTが届かなかった・結果を受け取れなかったときは、画面と入力をそのまま残して知らせる。
    // 入力が保存されていないままなので、未保存の印を戻す（インラインの onclick などが送信前に消していても、ここで戻る）
    function reportFailedPost(message, keepDirty) {
        stopWork();
        if (keepDirty) {
            window.documentDirty = true;
        }
        EvoDialog.alert(message, '', null, { icon: 'warning' });
    }

    // 保存がログイン切れ・CSRF トークンの不一致で断られたとき。メニューの keepMeAlive() でログインが戻せたら、
    // 画面のトークンは差し替わっているので、もう一度保存するよう知らせる（保存は自動でやり直さない）。戻せなければ message で知らせる
    function reportRejectedPost(message, keepDirty) {
        const menu = window.mainMenu;
        if (!menu || typeof menu.keepMeAlive !== 'function') {
            reportFailedPost(message, keepDirty);
            return Promise.resolve();
        }
        return menu.keepMeAlive({ quiet: true }).then(function (result) {
            reportFailedPost(result === 'renewed' ? EvoShell.sessionRenewedMessage : message, keepDirty);
        }, function () {
            reportFailedPost(message, keepDirty);
        });
    }

    // 画面を差し替える要求の番号を進める。返す関数は、そのあとに別の要求が始まっていなければ true を返す
    function takeTurn(slot, reloaded) {
        const generation = ++generations[slot];
        latestDone[slot] = false;
        if (slot === 'main') {
            latestIsReload = !!reloaded;
        }
        return function () {
            return generation === generations[slot];
        };
    }

    // submitHold が終わってから send() で送る。待つあいだも、保存の応答を待っているときと同じに数える。
    // 待つあいだに別の画面を始めたか、フォームが文書から外れたら送らない。まだ保存していないので、
    // 未保存の印を立てておき、画面を移る前に確認が出るようにする
    function sendAfterHold(form, send) {
        startWork();
        const isLatest = takeTurn('main');
        const state = submittingForms.get(form);
        const wasDirty = window.documentDirty;
        window.documentDirty = true;
        state.held = true;
        return submitHold.then(function () {
            state.held = false;
            stopWork();
            if (!isLatest()) {
                return null;
            }
            if (!form.isConnected) {
                latestDone.main = true;
                return null;
            }
            window.documentDirty = wasDirty;
            return send();
        });
    }

    // targetが'modal'の場合、断片はEvoShellモーダルへ差し込む(#mainPaneやhistoryは触らない)。
    // 画面を差し替えるのは、最後に始めた要求の応答だけ。POSTは中断しないが、その後に別の画面を始めていれば、
    // 結果の画面では上書きしない（サーバーの処理は終わっている。結果の画面と、その中の知らせは出ない）
    function request(url, options, push, target, reloaded) {
        startWork();
        const isModalTarget = target === 'modal';
        const isPost = options.method === 'POST';
        const slot = isModalTarget ? 'modal' : 'main';
        const isLatest = takeTurn(slot, reloaded);
        // モーダルの保存を始めたときの本体の番号。応答が古くなったとき、その間に本体で何も始めていないかを見る
        const mainAtStart = generations.main;
        const guardedAtStart = modalGuarded;
        const headers = Object.assign({ 'X-Requested-With': 'XMLHttpRequest', 'X-Evo-Shell': '1' }, options.headers || {});
        // モーダルの中の refresh=reload で読み直す URL。背後の画面を読み直すが、管理画面の URL の名前が変わったときは、
        // 今の URL が開けないので応答の URL にする
        const modalReloadUrl = function (responseUrl) {
            const folder = url => new URL(url, window.location.href).pathname.replace(/[^\/]*$/, '');
            modalUnsaved = false;
            return folder(responseUrl) === folder(window.location.href) ? withoutOpenParam(window.location.href) : responseUrl;
        };
        // モーダルの中の保存で管理画面ごと読み直すときは、積んだ履歴が残らないよう、閉じてから読み直す
        const reloadFromModal = function (responseUrl) {
            const target = modalReloadUrl(responseUrl);
            if (modalEntry()) {
                closeModal(false, function () {
                    reloadWhole(target, true);
                });
            } else {
                reloadWhole(target, true);
            }
        };
        // 通信の失敗（fetch と本文の受信）だけをここで扱う。結果を適用中の例外は、通信失敗にしない
        const onNetworkFailure = function () {
            if (isPost) {
                // POST(保存等)の通信失敗を無反応のまま放置しない。再送信も再読み込みもせず、入力を残す
                reportFailedPost(EvoShell.networkErrorMessage, !isModalTarget && isLatest());
                return;
            }
            stopWork();
            if (isLatest()) {
                fullReload(url);
            }
        };
        return fetch(url, Object.assign({}, options, { headers: headers, credentials: 'same-origin' }))
            .then(function (response) {
                // 先に届いた保存の応答が「読み直したい」と言っていたら、この最後の要求の移動先を読み直す
                let mustReload = false;
                // 本文を適用する直前にも呼ぶ（ヘッダーのあとに、古い保存の本文が届いて印を立てることがある）
                const takePendingReload = function () {
                    if (!mustReload && isLatest() && pendingReload[slot]) {
                        pendingReload[slot] = false;
                        mustReload = true;
                    }
                    return mustReload;
                };
                takePendingReload();
                const isReloadResponse = response.headers.get('X-Evo-Pane') === '1' && refreshTargetOf(response.url) === 'reload';
                if (response.headers.get('X-Evo-Login') === 'required') {
                    if (isPost && !response.redirected) {
                        // セッション切れ。画面を変えずに入力を残す。ログイン状態の維持で戻れたら、もう一度保存するよう知らせる
                        const keepDirty = !isModalTarget && isLatest();
                        return reportRejectedPost(EvoShell.sessionExpiredMessage, keepDirty).then(function () {
                            return null;
                        });
                    }
                    stopWork();
                    if (!isLatest()) {
                        return null;
                    }
                    if (isPost && !isModalTarget) {
                        // 送信は処理され、移った先の画面だけが開けない（スナップショットのリストアで、アップデート待ちになったときなど）
                        window.documentDirty = false;
                        reloadForLogin(response.url);
                        return null;
                    }
                    // 開こうとした画面（モーダルなら今の画面）をフルリロードしてログイン画面を出す。
                    // ログイン画面はその URL のまま出て、ログイン後にその画面へ戻る
                    reloadForLogin(isModalTarget ? window.location.href : url);
                    return null;
                }
                if (/attachment/i.test(response.headers.get('Content-Disposition') || '')) {
                    return downloadResponse(response).then(function () {
                        stopWork();
                        if (takePendingReload()) {
                            reloadWhole(undefined, true);
                        }
                    }, onNetworkFailure);
                }
                // POSTがリダイレクトせずに結果を返したときは、アドレスバーと履歴を操作のURLにしない。
                // 状態を変える操作のURLはGETで開けない(405)ため、再読み込みや戻るで失敗しないよう、元の画面のURLのままにする
                const keepUrl = isPost && !response.redirected && !isModalTarget;
                const screenUrl = responseUrlWithRequestHash(response.url, url);
                const finalUrl = keepUrl ? currentUrl : screenUrl;
                return response.text().then(function (text) {
                    stopWorkOnThrow(function () {
                        if (isPost) {
                            // 画面を差し込むかによらず、送信の応答が届いたことを知らせる（エレメントツリーの取り直し）
                            document.dispatchEvent(new CustomEvent('evoshell:posted', { detail: { screenUrl: screenUrl } }));
                        }
                        if (!isLatest()) {
                            stopWork();
                            if (isPost && isReloadResponse) {
                                // 管理画面ごと読み直したい。あとから始めた移動がまだ届いていなければ、その応答のときに行う。
                                // 届いたあとなら、今の画面を読み直す
                                if (latestDone[slot]) {
                                    if (isModalTarget) {
                                        reloadFromModal(screenUrl);
                                    } else {
                                        reloadWhole(undefined, true);
                                    }
                                } else {
                                    pendingReload[slot] = true;
                                }
                                return;
                            }
                            if (isPost) {
                                // 保存の結果が求めるツリー・メニューの読み直しだけは行う
                                handleRefreshParam(screenUrl);
                            }
                            if (isPost && isModalTarget) {
                                refreshAfterStaleModalSave(mainAtStart, guardedAtStart);
                            }
                            return;
                        }
                        if (takePendingReload()) {
                            stopWork();
                            if (isModalTarget) {
                                reloadFromModal(screenUrl);
                            } else {
                                reloadWhole(finalUrl, true);
                            }
                            return;
                        }
                        if (reloaded && EvoShell.isPaneDirty()) {
                            stopWork();
                            return;
                        }
                        // refresh=reload（プラグインの保存のあとなど）は、断片を差し込まずに管理画面ごと読み直す。
                        // <head> に出る部品（OnManagerMainFrameHeaderHTMLBlock の出力など）は、全体の読み込みでしか作り直されない
                        if (isReloadResponse) {
                            stopWork();
                            if (isModalTarget) {
                                reloadFromModal(screenUrl);
                            } else {
                                reloadWhole(finalUrl, false);
                            }
                            return;
                        }
                        // 閉じる前に確かめる画面の保存が、文の無いエラー（致命的エラーを隠した 500）なら、断片として差し込まない
                        const isSilentError = isPost && isModalTarget && !!modalGuardForm() && !response.ok && !hasMessage(text);
                        if (response.headers.get('X-Evo-Pane') === '1' && !isSilentError) {
                            if (isModalTarget) {
                                if (isPost) {
                                    modalDirty = true;
                                }
                                applyModalFragment(text, finalUrl);
                                // 開いたままにする画面（data-unsaved-guard）は、保存の応答でツリーとメニューを読み直す
                                if (isPost && modalGuardForm()) {
                                    handleRefreshParam(finalUrl);
                                }
                            } else {
                                applyFragment(text, finalUrl, push && !keepUrl, screenUrl, reloaded);
                            }
                        } else if (isPost && response.status === 403 && /^text\/plain/i.test(response.headers.get('Content-Type') || '')) {
                            // CSRFトークンの不一致（ログインし直したあとの保存など）の、文字だけの 403。
                            // 画面と入力は残して知らせる
                            reportRejectedPost(EvoShell.saveRejectedMessage, !isModalTarget);
                        } else if (isPost && isModalTarget && modalGuardForm() && (!response.redirected || !response.ok)) {
                            // 閉じる前に確かめる画面は、断片でない応答（WAF の 403・空の 500 など）でページを置き換えず、入力を残す。
                            // 転送した先の画面（ログインやアップデート）は、下で開く
                            reportFailedPost(EvoShell.networkErrorMessage, false);
                        } else if (isPost || isFullDocumentHtml(text)) {
                            // 断片で返せない応答(モジュール実行等)はドキュメントごと差し替える。
                            // document.writeはアドレスバーを更新しないため、応答先のURLで補正する
                            replaceDocument(text, finalUrl, push && !keepUrl);
                        } else {
                            stopWork();
                            fullReload(url);
                        }
                    });
                    return null;
                }, onNetworkFailure);
            }, onNetworkFailure)
            .finally(function () {
                if (isLatest()) {
                    latestDone[slot] = true;
                    pendingReload[slot] = false;
                }
            });
    }

    // 応答に、画面で読める文があるか（ボタンだけ（セーフモードの案内）や script は数えない）
    function hasMessage(html) {
        const doc = new DOMParser().parseFromString(html, 'text/html');
        doc.querySelectorAll('script, style, button, title').forEach(function (el) {
            el.remove();
        });
        return doc.body.textContent.trim() !== '';
    }

    // 結果の適用中に例外が出ても「処理中」の数が合うよう、数えてから投げ直す
    // （適用の同期の部分で出る例外。画面の差し替え後の stopWork は executeScripts の done の先頭で行う）
    function stopWorkOnThrow(fn) {
        try {
            fn();
        } catch (e) {
            stopWork();
            throw e;
        }
    }

    // モーダルの保存の応答が、モーダルを閉じたあとに届いたとき。背後が未保存で、その間に本体で何も始めていなければ、閉じたときにできなかった取り直しを行う。
    // 別のモーダルが開いていれば、それを閉じるときの取り直しに任せる
    function refreshAfterStaleModalSave(mainAtStart, guarded) {
        const overlay = document.getElementById('evoShellModalOverlay');
        if (overlay && !overlay.classList.contains('hidden')) {
            modalDirty = true;
        } else if (canRefetchPane(guarded) && generations.main === mainAtStart) {
            request(currentUrl, { method: 'GET' }, false);
        }
    }

    // ツリー/メニュー部品を再取得して差し替える(セッション切れ検出込み。失敗したら今の部品のまま)
    function reloadPartial(url, elementId) {
        const current = document.getElementById(elementId);
        if (!current) {
            return;
        }
        fetch(url, {
            headers: { 'X-Requested-With': 'XMLHttpRequest', 'X-Evo-Shell': '1' },
            credentials: 'same-origin'
        })
            .then(function (response) {
                if (response.headers.get('X-Evo-Login') === 'required') {
                    reloadForLogin(window.location.href);
                    return null;
                }
                return response.text();
            })
            .then(function (html) {
                if (html === null) {
                    return;
                }
                const tpl = document.createElement('template');
                tpl.innerHTML = html;
                const fresh = tpl.content.getElementById(elementId);
                if (!fresh) {
                    return;
                }
                if (current.dataset.sidebarView) {
                    // 出していない区画は、隠したまま差し替える
                    fresh.hidden = current.hidden;
                }
                // モーダルを開いている間は、読み直した部品も操作できないままにする
                fresh.inert = current.inert;
                current.replaceWith(fresh);
                executeScripts(fresh);
            })
            .catch(function () {
                // 失敗したら今の部品のまま
            });
    }

    const EvoShell = {
        // header.inc.phpが言語別メッセージで上書きする
        unsavedMessage: 'Your changes are not saved. Continue?',
        moreActionsLabel: 'More actions',
        // モーダルで開く画面の番号（正本は ManagerAPI::MODAL_SCREENS）
        modalScreens: [],
        networkErrorMessage: 'The request failed, so it is not known whether your changes were saved. What you entered is still on this screen. Check your connection and save again.',
        sessionExpiredMessage: 'Your session has expired, so your changes were not saved. What you entered is still on this screen. Log in to the manager in another tab, come back to this screen and save again.',
        saveRejectedMessage: 'This screen could not save. Its permission to save is no longer valid, for example because you logged in again. What you entered is still on this screen. Log in to the manager in another tab, come back to this screen and save again.',
        sessionLostMessage: 'Your session has expired. What you entered is still on this screen. Log in to the manager in another tab, then come back to this screen and you will be able to save.',
        sessionRenewedMessage: 'You are logged in again. Please save once more.',
        paneDirtyMessage: 'This change cannot be saved while the screen behind has unsaved changes. Save or close that screen first, then make the change.',

        // ツリーの上のピン（manager/frames/tree.php の #treePin）。押すと自動の拡縮を止め、もう一度押すと戻す
        toggleTreePin: function () {
            setTreeNarrowOff(!isTreeNarrowOff());
        },

        // ピンの押された状態を、止めているか（body の tree-narrow-off）に合わせる。ツリーを読み直したときは resource-tree.js の EvoResourceTree.init() が呼ぶ
        syncTreePin: function () {
            syncTreePin();
        },

        // 未保存の変更があれば確認する。続けてよいなら true(EvoCsrf.post()も送る前に使う)
        confirmIfDirty: function () {
            return confirmIfDirty();
        },

        // 入力中の作業があるか。未保存の印・モーダル・ダイアログのどれかがあれば、フォーカスを動かさずに true を返す。
        // どれも無いときだけ、フォーカス中の欄の入力を確定（blur）させて、未保存の印を見直す（フォーカスを動かすので、開き直すかどうかを決めるときだけ呼ぶ）
        hasUnsavedWork: function () {
            const overlay = document.getElementById('evoShellModalOverlay');
            if (window.documentDirty
                || (overlay && !overlay.classList.contains('hidden'))
                || document.querySelector('dialog[open]')) {
                return true;
            }
            commitFocusedField(document.body);
            return !!window.documentDirty;
        },

        // 本文の画面に、保存していない変更があるか。フォーカス中の欄の入力を確定（blur）させてから見る
        // （モーダルやダイアログは見ない。それも含めて見るときは hasUnsavedWork()）
        // 未保存なら画面が残るので、入力を続けられるようにフォーカスを元の欄へ戻す
        isPaneDirty: function () {
            const pane = document.getElementById('mainPane');
            const el = document.activeElement;
            if (!window.documentDirty) {
                commitFocusedField(pane);
                if (window.documentDirty && pane.contains(el)) {
                    el.focus({ preventScroll: true });
                }
            }
            return !!window.documentDirty;
        },

        // 本文で、画面の移動・保存の応答を待っているか（holdSubmit() で待たせている保存も数える。reloadPane() は数えない。取り直しは、あとのものだけが要る）
        isPaneLoading: function () {
            return !latestDone.main && !latestIsReload;
        },

        // 本文の画面を、履歴を積まずに今の URL で取り直す。未保存の確認は出さないので、呼ぶ前に isPaneDirty() で確かめる。
        // 応答を待つあいだに入力が始まっていたら、差し替えずに入力を残す。
        // 応答を扱い終えると（失敗も含む）終わる Promise を返す。
        // evoshell:load の detail.reloaded が true になる（ツリーは、開いているフォルダーをそのままにする）
        reloadPane: function () {
            return request(withoutRefreshParam(currentUrl), { method: 'GET' }, false, undefined, true);
        },

        // 管理画面ごと読み直す（画面の外で送った操作の結果に、<head> の出力の変化が含まれるとき）。
        // 画面の移動・保存の応答を待っているあいだは、届いた移動先を読み直す。入力中なら、読み直す前にブラウザーが確認を出す
        reloadAll: function () {
            if (latestDone.main) {
                reloadWhole(undefined, true);
            } else {
                pendingReload.main = true;
            }
        },

        // promise が終わる（失敗も含む）まで、本文のフォームの POST を送らずに待たせる。そのあいだに押された保存は、
        // 終わった時点の欄の値で送る。本文の欄を書き換える処理の応答を待つときに使う。
        // モーダルのフォーム・GET・本文の外のフォーム（EvoCsrf.post()）は待たせない
        holdSubmit: function (promise) {
            const hold = Promise.allSettled([submitHold, promise]).then(function () {
                if (submitHold === hold) {
                    submitHold = null;
                }
            });
            submitHold = hold;
        },

        // モーダルで開く画面（modalScreens）は、本文を差し替えずに重ねて出すので、未保存の確認をしない
        navigate: function (url, opts) {
            const push = !opts || opts.push !== false;
            // 履歴を戻している途中で移ると、移った先の項目を戻してしまう
            if (traversal) {
                deferred.push(function () {
                    EvoShell.navigate(url, opts);
                });
                return;
            }
            if (isModalScreen(url)) {
                // 開いている画面の入力を消さない
                if (!modalGuardForm()) {
                    EvoShell.openModal(normalizeManagerUrl(url));
                }
                return;
            }
            // 未保存を確かめるモーダルを開いたまま別の画面へ移るときは、閉じてから移る
            if (push && modalGuardForm()) {
                dismissModal(function () {
                    EvoShell.navigate(url, opts);
                });
                return;
            }
            if (!confirmIfDirty()) {
                return;
            }
            request(normalizeManagerUrl(url), { method: 'GET' }, push);
        },

        // 画面の JS から別の画面へ移る(キャンセル・ボタン・行クリック)ときの入口。
        // シェルの中なら #mainPane だけを入れ替え、シェルの外(別窓など)ならページ全体で移る。
        // opts.discard === true なら、未保存の確認を出さずに移る(キャンセル用)
        go: function (url, opts) {
            if (opts && opts.discard) {
                commitFocusedField(document.getElementById('mainPane'));
                window.documentDirty = false;
            }
            if (document.body.classList.contains('evo-shell') && isManagerUrl(url)) {
                EvoShell.navigate(url);
            } else {
                window.location.href = url;
            }
        },

        submit: function (form, submitter) {
            if (submittingForms.has(form)) {
                // 待たせているあいだにもう一度押されると、画面の側が未保存の印を消している
                if (submittingForms.get(form).held) {
                    window.documentDirty = true;
                }
                return;
            }
            const method = (form.getAttribute('method') || 'GET').toUpperCase();
            // モーダル内フォームはhistory/#mainPaneに触れず、モーダル自身を差し替える。
            // action未指定(自己送信)はページのURLではなくモーダルコンテンツのURLへ送る
            const isModalForm = !!form.closest('#evoShellModal');
            const target = isModalForm ? 'modal' : undefined;
            const push = !isModalForm;
            // 押したボタンの formaction があれば、フォームの action より優先する（ネイティブの送信と同じ）
            const action = (submitter && submitter.getAttribute && submitter.getAttribute('formaction'))
                || form.getAttribute('action')
                || (isModalForm && currentModalUrl)
                || window.location.href;

            if (method === 'GET') {
                // 本体の画面を差し替えるので、未保存なら確認する（モーダルのフォームは背後に触れない）
                if (!isModalForm && !confirmIfDirty()) {
                    return;
                }
                const params = new URLSearchParams(getFormData(form, submitter));
                const url = action.split('?')[0] + '?' + params.toString();
                request(url, { method: 'GET' }, push, target);
                return;
            }

            // 保存のあとの開き直しで背後の書きかけが保存できなくなる変更は、送る前に止める
            if (isModalForm && changesCleanPaneField(form) && EvoShell.isPaneDirty()) {
                EvoDialog.alert(EvoShell.paneDirtyMessage, '', null, { icon: 'warning' });
                return;
            }

            // 未保存の印は送信では消さない。応答で画面を差し替えるとき（applyFragment）に消える
            // 応答・エラー・同期の例外のどれでも送信中の印を外す
            const clear = function () {
                setSubmitting(form, false);
            };
            const send = function () {
                return request(action, {
                    method: 'POST',
                    body: getFormData(form, submitter),
                    headers: { 'X-CSRF-Token': getCsrfToken() }
                }, push, target);
            };
            try {
                setSubmitting(form, true, submitter);
                (submitHold && form.closest('#mainPane') ? sendAfterHold(form, send) : send()).then(clear, function (e) {
                    clear();
                    throw e;
                });
            } catch (e) {
                clear();
                throw e;
            }
        },

        openModal: function (url) {
            request(url, { method: 'GET' }, false, 'modal');
        },

        // opts.reloadMain === false で、閉じた後の#mainPane再取得を行わない
        closeModal: function (opts) {
            closeModal(opts && opts.reloadMain === false ? false : undefined);
        },

        // 利用者の操作（キャンセルなど）で閉じる。保存していない入力があれば確かめる
        dismissModal: function () {
            dismissModal();
        },

        isModalUnsaved: function () {
            return isModalUnsaved();
        },

        // 選択ダイアログ(親リソースの選択等)をモーダルで開く。断片側が EvoShell.pick(value) を呼ぶと、
        // モーダルが閉じてonPick(value)が実行される
        openPicker: function (url, onPick) {
            pickerCallback = typeof onPick === 'function' ? onPick : null;
            request(url, { method: 'GET' }, false, 'modal');
        },

        // closeModal()がpickerCallbackをクリアするため、先に退避してから閉じる
        pick: function (value) {
            const callback = pickerCallback;
            pickerCallback = null;
            closeModal();
            if (callback) {
                callback(value);
            }
        },

        // ファイルブラウザをモーダルで開く。断片側はグローバルフック
        // EvoFileBrowserPick(url) を呼ぶと、モーダルが閉じてonPick(url)が実行される
        openFilePicker: function (url, onPick) {
            const resolved = new URL(url, window.location.href);
            resolved.searchParams.set('modal', '1');
            EvoShell.openPicker(resolved.href, onPick);
        },

        reloadTree: function () {
            reloadPartial('index.php?a=1&f=tree', 'treePane');
        },

        // メニューと、同じ権限・モジュールから描く縦の帯・モジュールの区画
        reloadMenu: function () {
            const bar = document.getElementById('topMenu');
            if (!bar || bar.tagName === 'BODY') {
                window.location.reload();
                return;
            }
            reloadPartial('index.php?a=1&f=menu', 'topMenu');
            reloadPartial('index.php?a=1&f=activity_bar', 'evoActivityBar');
            reloadPartial('index.php?a=1&f=modules', 'modulePane');
        },

        // 再読み込みの受け口。target は tree / menu / all(ツリーとメニュー) / page(管理画面ごと) / reload(今のページを管理画面ごと)。reload は応答を受けた request() が差し込みの前に見るので、ここに来るのは画面の script からの直接の呼び出しだけ（今の画面を読み直す）。
        // シェルの画面でなければ(QuickManager などのクロームレス)何もしない
        refresh: function (target) {
            if (!document.body.classList.contains('evo-shell')) {
                return;
            }
            if (target === 'tree' || target === 'all') {
                EvoShell.reloadTree();
            }
            if (target === 'menu' || target === 'all') {
                EvoShell.reloadMenu();
            }
            if (target === 'page') {
                window.location.href = 'index.php';
            }
            if (target === 'reload') {
                reloadWhole(undefined, true);
            }
        }
    };

    window.EvoShell = EvoShell;

    // モーダル内ファイルブラウザ(filebrowser.js)が選択確定時に呼ぶグローバルフック
    window.EvoFileBrowserPick = function (pickedUrl) {
        EvoShell.pick(pickedUrl);
    };

    // 既存コードのform.submit()直接呼び出し(submitイベント非発火)もシェル経由にする
    const nativeFormSubmit = HTMLFormElement.prototype.submit;
    HTMLFormElement.prototype.submit = function () {
        const action = this.getAttribute('action') || window.location.href;
        if (
            document.body.classList.contains('evo-shell')
            && this.closest('#mainPane, #evoShellModal')
            && !this.hasAttribute('data-no-ajax')
            && !hasOwnTarget(this)
            && isManagerUrl(action)
        ) {
            EvoShell.submit(this);
            return;
        }
        nativeFormSubmit.call(this);
    };

    // ツリーの欄（サイドバー）と本文の境目のつまみ（header.inc.php の #evoTreeResizer）。
    // 開いているとき: ドラッグでツリーの幅（--shell-tree-width）を変え、幅をブラウザに覚えさせる。下限よりさらに左へ動かして
    // 離すか、そこでしばらく待つと、ツリーを閉じる。ダブルクリックで既定の幅（header.inc.php の値）に戻す。
    // 閉じているとき: 左端の帯になり、押す（Enter・Space）と前の幅で開き、右へドラッグするとその幅で開く。
    // ツリーを細くしているとき: 細い状態でのドラッグとダブルクリックは、元の幅ではなく細い幅を変える・戻す。
    // 細い状態で元の幅まで広げると自動の拡縮を止め、止めているあいだのダブルクリックで戻す
    const TREE_WIDTH_KEY = 'evo.shell.treeWidth';
    const TREE_WIDTH_MIN = 160;
    // ツリーを細くしているとき（shell.css の tree-narrow）の細い幅。初めは「元の幅 ÷ 設定」で、細い状態で境目を動かすと別に覚える
    const TREE_NARROW_WIDTH_KEY = 'evo.shell.treeNarrowWidth';
    const TREE_NARROW_WIDTH_MIN = 64;
    // 細い状態で元の幅まで広げたら、このブラウザーでは自動の拡縮を止める（境目のダブルクリックで戻す）。
    // 値は止めたときの設定の数（--shell-tree-narrow）で、設定が変わったら止めた状態を解く
    const TREE_NARROW_OFF_KEY = 'evo.shell.treeNarrowOff';
    // 直前の描画でのツリーの幅（#mainPane の ResizeObserver が測る）。境目へ移った時点では、
    // ホバーが外れて縮み始めている（動きを減らす設定では縮み終わっている）ので、広げていたかはこの値で見る
    let lastTreeWidth = 0;

    function setTreeWidth(px) {
        document.documentElement.style.setProperty('--shell-tree-width', px + 'px');
    }

    function saveStored(key, value) {
        try {
            localStorage.setItem(key, String(value));
        } catch (e) {
            // 覚えられなくても、今の画面の幅は変わっている
        }
    }

    function forgetStored(key) {
        try {
            localStorage.removeItem(key);
        } catch (e) {
            // 保存領域が使えないときは、消すものも無い
        }
    }

    function isTreeHidden() {
        return document.body.classList.contains('tree-hidden');
    }

    function setTreeNarrowWidth(px) {
        document.documentElement.style.setProperty('--shell-tree-narrow-width', px + 'px');
    }

    function forgetTreeNarrowWidth() {
        document.documentElement.style.removeProperty('--shell-tree-narrow-width');
        forgetStored(TREE_NARROW_WIDTH_KEY);
    }

    // 設定で元の幅を割る数（header.inc.php の --shell-tree-narrow。細くしない設定では 0）
    function treeNarrowDivisor() {
        return parseFloat(getComputedStyle(document.documentElement).getPropertyValue('--shell-tree-narrow')) || 0;
    }

    // 設定で細くしていて、このブラウザーで自動の拡縮を止めているか
    function isTreeNarrowOff() {
        return document.body.classList.contains('tree-narrow') && document.body.classList.contains('tree-narrow-off');
    }

    // 自動の拡縮を止める・戻す。どちらも細い幅を忘れ、戻したときは既定の細い幅（元の幅 ÷ 設定）で出す
    function setTreeNarrowOff(off) {
        document.body.classList.toggle('tree-narrow-off', off);
        forgetTreeNarrowWidth();
        if (off) {
            saveStored(TREE_NARROW_OFF_KEY, treeNarrowDivisor());
        } else {
            forgetStored(TREE_NARROW_OFF_KEY);
        }
    }

    // 今の画面でツリーを細くしているか（shell.css の細くする規則と同じ条件）
    function isTreeNarrowed() {
        return document.body.classList.contains('tree-narrow')
            && !isTreeNarrowOff()
            && !isTreeHidden()
            && !document.querySelector('#mainPane [data-shell-tree="full"]')
            && window.matchMedia('(hover: hover)').matches;
    }

    // 元の幅（覚えた幅。画面の幅の半分まで）
    function fullTreeWidth() {
        const width = parseFloat(getComputedStyle(document.documentElement).getPropertyValue('--shell-tree-width')) || 260;
        return Math.min(width, window.innerWidth / 2);
    }

    // 細いときの幅（覚えた細い幅、無ければ元の幅 ÷ 設定。元の幅より広くしない）
    function narrowTreeWidth() {
        const saved = parseFloat(getComputedStyle(document.documentElement).getPropertyValue('--shell-tree-narrow-width'));
        return Math.min(saved || fullTreeWidth() / (treeNarrowDivisor() || 1), fullTreeWidth());
    }

    // ツリーを広げて見せているか（ホバーで元の幅へ戻している途中も含む）。width を省くと今の幅で見る
    function isTreeExpanded(width) {
        const pane = document.getElementById('evoSidebar');
        const current = width === undefined ? (pane ? pane.getBoundingClientRect().width : 0) : width;
        return current > narrowTreeWidth() + 2;
    }

    // ツリーの上のボタンの並び（#treeMenu）が切れない幅。テーマでボタンの大きさが違うので、ドラッグを始めるときに測る
    function minTreeWidth() {
        const menu = document.getElementById('treeMenu');
        const pane = document.getElementById('evoSidebar');
        if (!menu || !pane) {
            return TREE_WIDTH_MIN;
        }
        // 幅はどの区画でも共通なので、ツリーを出していないときも、測るあいだだけ出して同じ下限にする
        const tree = document.getElementById('treePane');
        const hidden = tree.hidden;
        tree.hidden = false;
        const outside = pane.getBoundingClientRect().width - menu.getBoundingClientRect().width;
        menu.style.width = 'min-content';
        const need = menu.getBoundingClientRect().width + outside;
        menu.style.width = '';
        tree.hidden = hidden;
        return Math.max(TREE_WIDTH_MIN, Math.ceil(need));
    }

    // ポインターの位置を、サイドバーの始まりの端（右から左に書く言語では右端）からの距離で表す
    function sidebarOffset(e) {
        const box = document.getElementById('evoSidebar').getBoundingClientRect();
        return document.documentElement.dir === 'rtl' ? box.right - e.clientX : e.clientX - box.left;
    }

    function clampTreeWidth(x, min) {
        const max = Math.max(min, Math.round(window.innerWidth / 2));
        return Math.min(max, Math.max(min, Math.round(x)));
    }

    // 開いているときのドラッグ（幅を変える・左端まで動かして閉じる）。
    // 細くしているとき（narrow）は細い幅を変え、元の幅より広くしない。広げて見せているときは元の幅を変える
    function dragOpenTree(handle, e, narrow) {
        document.body.classList.add('is-resizing-tree');
        document.body.classList.toggle('is-resizing-narrow', narrow);
        let width = 0;
        let collapsing = false;
        let finished = false;
        const min = narrow ? TREE_NARROW_WIDTH_MIN : minTreeWidth();
        const max = narrow ? Math.round(fullTreeWidth()) : 0;
        const setWidth = narrow ? setTreeNarrowWidth : setTreeWidth;
        const pane = document.getElementById('evoSidebar');
        const startWidth = pane.getBoundingClientRect().width;
        // 押した位置と境目のずれ。つまみの当たりは境目より広いので、ポインターの位置そのものを幅にすると、押しただけで幅が飛ぶ
        const grab = sidebarOffset(e) - startWidth;
        const narrowBefore = document.documentElement.style.getPropertyValue('--shell-tree-narrow-width');
        let started = false;
        // ドラッグを終える。離したとき（lostpointercapture）と、薄くなったまま待ったとき（animationend）の両方から呼ぶ
        const finish = function () {
            if (finished) {
                return;
            }
            finished = true;
            handle.removeEventListener('pointermove', move);
            pane.removeEventListener('animationend', collapseAfterWait);
            document.body.classList.remove('is-resizing-tree', 'is-resizing-narrow', 'is-collapsing-tree');
            if (collapsing && window.mainMenu) {
                // 閉じる前の幅に戻しておき、開き直したときにその幅で出す。細い幅は、覚えていなければ「元の幅 ÷ 設定」のままにする
                if (!narrow) {
                    setTreeWidth(Math.round(startWidth));
                } else if (narrowBefore) {
                    document.documentElement.style.setProperty('--shell-tree-narrow-width', narrowBefore);
                } else {
                    document.documentElement.style.removeProperty('--shell-tree-narrow-width');
                }
                window.mainMenu.hideTreeFrame(true);
                return;
            }
            if (narrow && width >= max) {
                setTreeNarrowOff(true);
                return;
            }
            if (!width) {
                return;
            }
            saveStored(narrow ? TREE_NARROW_WIDTH_KEY : TREE_WIDTH_KEY, width);
            // 元の幅を、覚えた細い幅以下まで縮めたら、細い幅を忘れる（細くしても幅が変わらなくなるのを避ける）
            if (!narrow && narrowBefore && parseFloat(narrowBefore) >= width) {
                forgetTreeNarrowWidth();
            }
        };
        const move = function (ev) {
            // 4px 動くまでは始めない（押しただけ・ダブルクリックの手ぶれで幅を変えない）
            if (!started) {
                if (Math.abs(ev.clientX - e.clientX) < 4) {
                    return;
                }
                started = true;
            }
            // 下限の半分より左まで動かしたら、離したときにツリーを閉じる
            const x = sidebarOffset(ev);
            collapsing = x < min / 2;
            document.body.classList.toggle('is-collapsing-tree', collapsing);
            width = clampTreeWidth(x - grab, min);
            if (max) {
                width = Math.min(width, max);
            }
            setWidth(width);
        };
        // 薄くなったまま待ち、薄くなりきったら（shell.css の tree-collapse-wait の終わり）、離さなくても閉じる。
        // 捕捉を解いた合図（lostpointercapture）は次にマウスが動くまで来ないので、ここで直接終える
        const collapseAfterWait = function (ev) {
            if (ev.animationName !== 'tree-collapse-wait' || !collapsing) {
                return;
            }
            finish();
            if (handle.hasPointerCapture(e.pointerId)) {
                handle.releasePointerCapture(e.pointerId);
            }
        };
        handle.addEventListener('pointermove', move);
        pane.addEventListener('animationend', collapseAfterWait);
        handle.addEventListener('lostpointercapture', finish, { once: true });
    }

    // 閉じているときの帯の操作。動かさずに離したら前の幅で開き、右へ動かしたらその幅で開く
    function dragClosedTree(handle, e) {
        const startX = sidebarOffset(e);
        let min = 0;
        let width = 0;
        const move = function (ev) {
            if (!min) {
                if (sidebarOffset(ev) - startX < 4) {
                    return;
                }
                window.mainMenu.defaultTreeFrame();
                document.body.classList.add('is-resizing-tree');
                min = minTreeWidth();
            }
            width = clampTreeWidth(sidebarOffset(ev), min);
            setTreeWidth(width);
        };
        handle.addEventListener('pointermove', move);
        handle.addEventListener('lostpointercapture', function () {
            handle.removeEventListener('pointermove', move);
            document.body.classList.remove('is-resizing-tree');
            if (!min) {
                window.mainMenu.defaultTreeFrame(true);
                return;
            }
            saveStored(TREE_WIDTH_KEY, width);
        }, { once: true });
    }

    function syncTreePin() {
        const pin = document.getElementById('treePin');
        if (!pin) {
            return;
        }
        const off = isTreeNarrowOff();
        pin.classList.toggle('is-active', off);
        pin.setAttribute('aria-pressed', off ? 'true' : 'false');
    }

    // 閉じているときは帯をボタンとして読ませ、キーボードでも開けるようにする
    function syncTreeRail(handle) {
        if (isTreeHidden()) {
            handle.setAttribute('role', 'button');
            handle.setAttribute('tabindex', '0');
            handle.setAttribute('aria-label', handle.dataset.showLabel || '');
            handle.title = handle.dataset.showLabel || '';
            handle.removeAttribute('aria-orientation');
        } else {
            handle.setAttribute('role', 'separator');
            handle.setAttribute('aria-orientation', 'vertical');
            handle.removeAttribute('tabindex');
            handle.removeAttribute('aria-label');
            // 自動の拡縮を止めているときは、戻し方を出す
            if (isTreeNarrowOff()) {
                handle.title = handle.dataset.narrowRestoreLabel || '';
            } else {
                handle.removeAttribute('title');
            }
        }
    }

    function initTreeResizer() {
        const handle = document.getElementById('evoTreeResizer');
        if (!handle || !window.mainMenu) {
            return;
        }
        try {
            const saved = parseInt(localStorage.getItem(TREE_WIDTH_KEY), 10);
            if (saved >= TREE_WIDTH_MIN) {
                setTreeWidth(saved);
            }
            const savedNarrow = parseInt(localStorage.getItem(TREE_NARROW_WIDTH_KEY), 10);
            if (savedNarrow >= TREE_NARROW_WIDTH_MIN) {
                setTreeNarrowWidth(savedNarrow);
            }
            const off = localStorage.getItem(TREE_NARROW_OFF_KEY);
            if (off !== null && off !== String(treeNarrowDivisor())) {
                forgetStored(TREE_NARROW_OFF_KEY);
            }
            document.body.classList.toggle('tree-narrow-off', off !== null && off === String(treeNarrowDivisor()));
        } catch (e) {
            // 保存領域が使えないときは、既定の幅のまま
        }

        // 細くしているとき、境目に乗っただけではツリーを広げない（shell.css）。ただし広げて見せている途中で境目へ移ったときは、
        // 縮めると境目が逃げてつかめないので、離れるまで広げたままにする
        new ResizeObserver(function () {
            const pane = document.getElementById('evoSidebar');
            lastTreeWidth = pane ? pane.getBoundingClientRect().width : 0;
        }).observe(document.getElementById('mainPane'));
        handle.addEventListener('pointerenter', function () {
            document.body.classList.toggle('tree-resizer-hold', isTreeNarrowed() && isTreeExpanded(lastTreeWidth));
        });
        handle.addEventListener('pointerleave', function () {
            document.body.classList.remove('tree-resizer-hold');
        });

        syncTreeRail(handle);
        syncTreePin();
        new MutationObserver(function () {
            syncTreeRail(handle);
            syncTreePin();
        }).observe(document.body, { attributes: true, attributeFilter: ['class'] });

        handle.addEventListener('pointerdown', function (e) {
            if (e.button !== 0) {
                return;
            }
            e.preventDefault();
            handle.setPointerCapture(e.pointerId);
            if (isTreeHidden()) {
                dragClosedTree(handle, e);
            } else {
                dragOpenTree(handle, e, isTreeNarrowed() && !isTreeExpanded());
            }
        });

        handle.addEventListener('keydown', function (e) {
            if (isTreeHidden() && (e.key === 'Enter' || e.key === ' ')) {
                e.preventDefault();
                window.mainMenu.defaultTreeFrame(true);
            }
        });

        // ダブルクリックで既定の幅に戻す。細くしているときは細い幅を、広げて見せているときは元の幅を戻す
        handle.addEventListener('dblclick', function () {
            if (isTreeHidden()) {
                return;
            }
            if (isTreeNarrowOff()) {
                setTreeNarrowOff(false);
                return;
            }
            if (isTreeNarrowed() && !isTreeExpanded()) {
                forgetTreeNarrowWidth();
                return;
            }
            document.documentElement.style.removeProperty('--shell-tree-width');
            forgetStored(TREE_WIDTH_KEY);
            // 戻した元の幅以上の細い幅は忘れる（細くしても幅が変わらなくなるのを避ける。ドラッグの終わりと同じ）
            const narrowWidth = parseFloat(document.documentElement.style.getPropertyValue('--shell-tree-narrow-width'));
            if (narrowWidth >= fullTreeWidth()) {
                forgetTreeNarrowWidth();
            }
        });
    }

    document.addEventListener('DOMContentLoaded', function () {
        updateDocumentTitle();
        if (!document.body.classList.contains('evo-shell')) {
            return;
        }

        document.querySelectorAll('script[src][data-shell-once]').forEach(function (el) {
            rememberOnceScript(el, resolveUrl(el.getAttribute('src')));
        });

        initTreeResizer();

        // 未保存を確かめるモーダルの項目で再読み込みしたときは、項目の目印を残して開き直す
        const reopen = modalEntry();
        onModalEntry = !!reopen;
        window.history.replaceState(Object.assign({ url: window.location.href }, reopen ? { evoModal: reopen } : {}), '', window.location.href);
        if (reopen && !new URL(window.location.href).searchParams.has('open') && isModalScreen(reopen)) {
            EvoShell.openModal(reopen);
        }

        // 直前に押したボタンを覚える。見えない要素(document.mutate.save.click()の合成クリック)は無視する
        document.addEventListener('click', function (e) {
            const el = window.Evo.closest(e, CLICK_TARGET_SELECTOR);
            if (el && el.closest('#mainPane, #evoShellModal') && isVisible(el)) {
                lastClicked = el;
                setTimeout(function () {
                    if (lastClicked === el) {
                        lastClicked = null;
                    }
                }, 0);
            }
        }, true);

        // リンククリックの委譲。data-no-ajax / target付き(target="main" を除く) / 外部URLは素通しする
        document.addEventListener('click', function (e) {
            if (e.defaultPrevented || e.button !== 0 || e.metaKey || e.ctrlKey || e.shiftKey || e.altKey) {
                return;
            }
            const link = window.Evo.closest(e, 'a[href]');
            if (!link || link.hasAttribute('data-no-ajax') || hasOwnTarget(link) || link.hasAttribute('download')) {
                return;
            }
            const href = link.getAttribute('href');
            if (!href || href.startsWith('javascript:')) {
                return;
            }
            if (href.startsWith('#')) {
                // href="#" はボタン用途のリンクでもブラウザの履歴を変更するため、
                // クリックハンドラからシェル遷移した後の二重取得を防ぐ
                if (href === '#') {
                    e.preventDefault();
                    return;
                }
                const url = new URL(window.location.href);
                url.hash = href;
                const pane = document.getElementById('mainPane');
                if (paneTargetFromHash(pane, url.hash)) {
                    e.preventDefault();
                    window.history.pushState({ url: url.href, shellNav: true }, '', url.href);
                    scrollPaneToHash(url.href);
                }
                return;
            }
            if (!isManagerUrl(href)) {
                return;
            }
            const url = new URL(href, window.location.href);
            if (!url.searchParams.get('a') && !(url.pathname === window.location.pathname.replace(/[^\/]*$/, '') && !url.search)) {
                return;
            }
            e.preventDefault();
            const opensModal = link.hasAttribute('data-modal');
            const follow = function () {
                if (opensModal) {
                    EvoShell.openModal(normalizeManagerUrl(url.href));
                    return;
                }
                EvoShell.navigate(normalizeManagerUrl(url.href));
            };
            // 未保存を確かめる画面の中のリンクは、閉じてから移る
            if (link.closest('#evoShellModal') && modalGuardForm()) {
                dismissModal(follow);
                return;
            }
            follow();
        });

        // コンテンツ領域のフォーム送信の委譲
        document.addEventListener('submit', function (e) {
            if (e.defaultPrevented) {
                return;
            }
            const form = e.target;
            if (form.tagName !== 'FORM' || !form.closest('#mainPane, #evoShellModal')) {
                return;
            }
            if (form.hasAttribute('data-no-ajax') || hasOwnTarget(form)) {
                return;
            }
            const action = (e.submitter && e.submitter.getAttribute('formaction')) || form.getAttribute('action') || window.location.href;
            if (!isManagerUrl(action)) {
                return;
            }
            e.preventDefault();
            EvoShell.submit(form, e.submitter);
        });

        // ブラウザの戻る/進む
        window.addEventListener('popstate', function (e) {
            const evoModal = e.state && e.state.evoModal;
            const leftModal = onModalEntry && !evoModal;
            onModalEntry = !!evoModal;
            if (traversal) {
                const then = traversal;
                traversal = null;
                then();
                deferred.splice(0).forEach(function (run) {
                    run();
                });
                return;
            }
            const url = (e.state && e.state.url) ? e.state.url : window.location.href;
            if (evoModal) {
                if (modalGuardForm()) {
                    return;
                }
                // 「進む」で、閉じたモーダルの項目に来た
                if (isCurrentScreen(url)) {
                    EvoShell.openModal(evoModal);
                    return;
                }
            } else if (leftModal && isCurrentScreen(url)) {
                // モーダルの項目から背後の画面の項目へ戻った。モーダルを閉じる（中身を待っていれば、その要求を無効にする）だけで、背後は移らない
                if (!isModalUnsaved()) {
                    closeModal();
                    return;
                }
                // 先にモーダルの項目へ戻してから確かめる（やめたら、そのまま残る）
                traverse(1, function () {
                    if (!document.querySelector('dialog.evo-dialog-confirm[open]')) {
                        dismissModal();
                    }
                });
                return;
            }
            if (!confirmIfDirty()) {
                // 履歴は既に移動済みのため、表示中の内容に対応するURLへ戻して整合させる
                window.history.pushState({ url: currentUrl }, '', currentUrl);
                return;
            }
            EvoShell.navigate(url, { push: false });
        });

        scrollPaneToHash(window.location.href);

        copyPageBackground();
        document.addEventListener('evo:themechange', copyPageBackground);
        watchActions();
        document.addEventListener('evoshell:load', watchActions);
        const pane = document.getElementById('mainPane');
        if (pane) {
            pane.addEventListener('scroll', onPaneScroll, { passive: true });
        }
    });
})();
