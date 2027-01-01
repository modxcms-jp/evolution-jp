// 動作確認スクリプトの共通ヘルパー（CommonJS）。
// playwright はリポジトリに含めない。作業用ディレクトリへ入れ、NODE_PATH で解決させる:
//   NODE_PATH=<作業用>/node_modules node .github/validation/<script>.js
const fs = require('fs');
const path = require('path');
const { execFileSync } = require('child_process');

// 並走時は公開先のアドレスを分ける（127.0.0.2 など）。127.0.0.1 のときは従来どおり localhost で開く
const BIND_IP = process.env.EVO_BIND_IP || '127.0.0.1';
const HOST = BIND_IP === '127.0.0.1' ? 'localhost' : BIND_IP;
const HTTP_PORT = process.env.EVO_HTTP_PORT || '80';
const MAILPIT_PORT = process.env.EVO_MAILPIT_PORT || '8025';
// compose.validation.yml と同じ規則でコンテナ名を決める（並走時は EVO_VALIDATE_NAME で分ける）
const ENV_NAME = process.env.EVO_VALIDATE_NAME || 'evo-validate';

const config = {
    base: process.env.EVO_BASE_URL || `http://${HOST}${HTTP_PORT === '80' ? '' : ':' + HTTP_PORT}`,
    mailpit: process.env.EVO_MAILPIT_URL || `http://${HOST}:${MAILPIT_PORT}`,
    adminUser: process.env.EVO_ADMIN_USER || 'admin',
    adminPassword: process.env.EVO_ADMIN_PASSWORD || 'Passw0rd!2026',
    adminEmail: process.env.EVO_ADMIN_EMAIL || 'admin@example.com',
    appContainer: process.env.EVO_APP_CONTAINER || `${ENV_NAME}-app`,
    dbContainer: process.env.EVO_DB_CONTAINER || `${ENV_NAME}-db`,
    tablePrefix: process.env.EVO_TABLE_PREFIX || 'modx_',
};
// 管理画面の URL の名前を変えたサイトで流すときは、EVO_MANAGER_URL_NAME にその名前を渡す（素材は、名前によらず /manager/ のまま）
config.managerName = process.env.EVO_MANAGER_URL_NAME || 'manager';
config.manager = `${config.base}/${config.managerName}/`;

const sleep = ms => new Promise(r => setTimeout(r, ms));

// DB コンテナのクライアントのコマンド。MariaDB のイメージは mariadb、MySQL のイメージ（EVO_DB_IMAGE=mysql:5.7 など）は mysql。
// DB のイメージの違いは、ここで 1 回だけ調べて吸収する（DB が起きる前に呼ばれたら例外にし、覚えない）
let dbClientName = null;
function dbClient() {
    if (dbClientName === null) {
        dbClientName = execFileSync('docker', [
            'exec', config.dbContainer, 'sh', '-c',
            'if command -v mariadb >/dev/null 2>&1; then echo mariadb; else echo mysql; fi',
        ], { stdio: ['ignore', 'pipe', 'pipe'] }).toString().trim();
    }
    return dbClientName;
}

// DB へ SQL を流す（-N: 列名なし）。結果はタブ区切りの文字列。
// 失敗時は例外になり、クライアントのエラー出力は例外の stderr に入る（画面には出さない）
function sql(query) {
    return execFileSync('docker', [
        'exec', config.dbContainer,
        dbClient(), '-uuser', '-ppassword', 'evodb', '-N', '-e', query,
    ], { stdio: ['ignore', 'pipe', 'pipe'] }).toString().trim();
}

// 検証用の利用者を SQL で直接作るときのパスワードのハッシュ。本体の保存と同じ password_hash() で作る（引用符を含まないので、SQL の '' に入れてよい）。
// 平文はコマンドの引数に出さず、環境変数で渡す
function passwordHash(password) {
    return execFileSync('docker', [
        'exec', '-e', 'EVO_HASH_INPUT', config.appContainer,
        'php', '-r', 'echo password_hash(getenv("EVO_HASH_INPUT"), PASSWORD_DEFAULT);',
    ], { env: { ...process.env, EVO_HASH_INPUT: password }, stdio: ['ignore', 'pipe', 'pipe'] }).toString().trim();
}

// app コンテナでコマンドを実行する（作業ディレクトリは /var/www/html）
function appExec(args) {
    return execFileSync('docker', ['exec', '-w', '/var/www/html', config.appContainer, ...args]).toString().trim();
}

// 応答を待っているリクエスト（ブラウザのコンテキストごと。waitForIdle() が見る）
const pendingRequests = new WeakMap();

// 検査が失敗したときの記録（recordFailure()）。EVO_FAILURE_DIR があるときだけ書き出す
const failureDir = process.env.EVO_FAILURE_DIR || '';
const TRAFFIC_LIMIT = 300;
const traffic = []; // 直近の通信（画像を除く）。古いものから捨てる
const openPages = new Set();
const screenshots = []; // 撮り終わりを待つ Promise（flushFailures()）
let failureCount = 0;

function trackTraffic(ctx) {
    const entries = new WeakMap();
    ctx.on('request', req => {
        if (req.resourceType() === 'image') {
            return;
        }
        const entry = { at: Date.now(), method: req.method(), url: req.url(), status: '応答なし', headersMs: null, doneMs: null };
        entries.set(req, entry);
        traffic.push(entry);
        if (traffic.length > TRAFFIC_LIMIT) {
            traffic.shift();
        }
    });
    const update = (req, values) => {
        const entry = entries.get(req);
        if (entry) {
            Object.assign(entry, values(Date.now() - entry.at));
        }
    };
    ctx.on('response', res => update(res.request(), ms => ({ status: res.status(), headersMs: ms })));
    ctx.on('requestfinished', req => update(req, ms => ({ doneMs: ms })));
    ctx.on('requestfailed', req => update(req, ms => ({ status: `失敗 ${(req.failure() || {}).errorText || ''}`, doneMs: ms })));
}

// 失敗した検査の名前・開いているページの URL・直近の通信を <番号>.txt に、ページの画面を <番号>-<ページ>.png に残す。
// ヘッダー（Cookie）と本文は書かない。check() から待たずに呼べるよう、画面写真は撮り始めるだけにする。
// newPage() で作ったページとコンテキストは、撮り終わりを待ってから閉じる。ブラウザを閉じる前は、flushFailures() で待つ
function recordFailure(name, detail = '') {
    if (!failureDir) {
        return;
    }
    failureCount++;
    const base = path.join(failureDir, String(failureCount).padStart(3, '0'));
    const pages = [...openPages];
    const ms = value => (value === null ? '-' : `${value}ms`);
    const lines = [
        `検査: ${name}`, `時刻: ${new Date().toISOString()}`, `値: ${detail}`, '',
        ...pages.map((page, i) => `ページ ${i + 1}: ${page.url()}`), '',
        `直近の通信（古い順。始まった時刻 / メソッド / ステータス / 応答のヘッダーまで / 本文の終わりまで / URL）`,
        ...traffic.map(t => [new Date(t.at).toISOString(), t.method, t.status, ms(t.headersMs), ms(t.doneMs), t.url].join('  ')),
    ];
    fs.mkdirSync(failureDir, { recursive: true });
    fs.writeFileSync(`${base}.txt`, lines.join('\n') + '\n');
    pages.forEach((page, i) => {
        screenshots.push(page.screenshot({ path: `${base}-${i + 1}.png`, timeout: 5000 })
            .catch(e => console.log(`  [warn] 画面写真を残せない（${name}）: ${e.message.split('\n')[0]}`)));
    });
}

async function flushFailures() {
    await Promise.all(screenshots);
}

// ページかコンテキストを、画面写真を撮り終えてから閉じるようにする（途中で閉じると、写真が残らない）
function closeAfterScreenshots(target) {
    const close = target.close.bind(target);
    target.close = async options => {
        await flushFailures();
        await close(options);
    };
}

// 同じホストでほかのコンテナが起動・停止すると、Chromium は読み込み中の通信を打ち切る。JS が打ち切られると
// 「EvoShell is not defined」などの失敗になり、画面の不具合に見えるので、失敗したときに理由の手がかりとして出す
const networkChanges = [];

function trackNetworkChanges(ctx) {
    ctx.on('requestfailed', req => {
        if (/ERR_NETWORK_CHANGED/.test((req.failure() || {}).errorText || '')) {
            networkChanges.push({ at: new Date().toISOString(), url: req.url() });
        }
    });
}

function reportNetworkChange() {
    if (networkChanges.length) {
        const { at, url } = networkChanges[0];
        console.error(`  [warn] ホストのネットワークが変わり、通信が ${networkChanges.length} 件打ち切られた（ERR_NETWORK_CHANGED。最初は ${at} ${url}）。`
            + 'ほかのコンテナの起動・停止で起きる。失敗はこのためかもしれないので、環境を入れ直して流し直す');
    }
}

function trackRequests(ctx) {
    const pending = new Set();
    pendingRequests.set(ctx, pending);
    // 画像は数えない。Firefox では、読み込みの途中で要素が消えた画像の終わりが届かず、待ちきれなくなる
    ctx.on('request', req => {
        if (req.resourceType() !== 'image') {
            pending.add(req);
        }
    });
    // 応答が届いたら終わりと数える（本文を読まない fetch は、requestfinished が来ない）
    ctx.on('response', res => pending.delete(res.request()));
    ctx.on('requestfailed', req => pending.delete(req));
}

// 読み込みが終わり、応答を待つリクエストの無い状態が quietMs 続くまで待つ。待ちきれなければ、残っている URL を出して false を返す。
// Playwright の networkidle は使わない。本文を読まない fetch（リソースの編集画面のツリーの開閉の保存など）があると、いつも時間切れになる。
// newPage()・login() で作ったコンテキストのページに使う
async function waitForIdle(page, { timeoutMs = 15000, quietMs = 500 } = {}) {
    const pending = pendingRequests.get(page.context());
    if (!pending) {
        throw new Error('waitForIdle: newPage() か login() で作ったページを渡す');
    }
    const waiting = () => [...pending].filter(req => {
        try {
            return req.frame().page() === page;
        } catch (e) {
            return false; // フレームの無いリクエスト（Service Worker など）
        }
    });
    const until = Date.now() + timeoutMs;
    const loaded = await page.waitForLoadState('load', { timeout: timeoutMs }).then(() => true, () => false);
    let quietSince = Date.now();
    while (loaded && Date.now() < until) {
        if (waiting().length) {
            quietSince = Date.now();
        } else if (Date.now() - quietSince >= quietMs) {
            return true;
        }
        await sleep(50);
    }
    console.log(`  [warn] waitForIdle: ${timeoutMs}ms 待っても落ち着かない（${page.url()}）。残り: ${waiting().map(r => r.url()).join(' ') || 'なし'}`);
    return false;
}

// 管理画面は Accept-Language が無いと 404 を返すため、必ず付ける
async function newPage(browser) {
    const ctx = await browser.newContext({ locale: 'ja-JP', extraHTTPHeaders: { 'Accept-Language': 'ja' } });
    trackRequests(ctx);
    trackNetworkChanges(ctx);
    if (failureDir) {
        trackTraffic(ctx);
        closeAfterScreenshots(ctx);
        ctx.on('page', opened => {
            openPages.add(opened);
            closeAfterScreenshots(opened);
            opened.on('close', () => openPages.delete(opened));
        });
    }
    const page = await ctx.newPage();
    page.on('pageerror', e => console.log(`  [pageerror] ${e.message}`));
    return page;
}

// システム設定を開く。画面はダッシュボードに重ねたモーダルに出るので、中身の用意ができるまで待つ
async function openSystemSettings(page, manager = config.manager) {
    // 開き直すときは、保存していない入力の確認を承諾する
    const leave = dialog => {
        if (dialog.type() === 'beforeunload') {
            dialog.accept().catch(() => {});
        }
    };
    page.on('dialog', leave);
    try {
        await page.goto(manager + 'index.php?a=17', { waitUntil: 'domcontentloaded' });
        await page.waitForSelector('#evoShellModalBody #settingsScreen[data-reset-ready]');
        await waitForIdle(page);
    } finally {
        page.off('dialog', leave);
    }
}

async function login(browser, user = config.adminUser, password = config.adminPassword) {
    const page = await newPage(browser);
    await page.goto(config.manager);
    await page.fill('#username', user);
    await page.fill('#password', password);
    await page.click('#submitButton');
    // 1.2 系の管理画面はフレームセット（frame[name="main"]）。main 以降はシェルの #mainPane
    await page.waitForSelector('#mainPane, frame[name="main"]', { state: 'attached', timeout: 15000 });
    await waitForIdle(page);
    return page;
}

// キャッシュは「サイトをリフレッシュ」(a=26) で作り直す（CLI なら php evo.php cache:clear でもよい。どちらもすぐ作り直す）。
// temp/cache/*.php を直接消しても次のアクセスで作り直されるが、確認の手順ではこちらを使う
// a=26 は状態を変える操作のため、POST でしか受け付けず（GET は 405）、CSRF トークンが要る。
// トークンは <meta name="csrf-token"> から読み、開いたばかりのページなどで無ければ、先に管理画面を開いて取得する
async function refreshCache(page) {
    const readToken = () => page.evaluate(() => {
        const meta = document.querySelector('meta[name="csrf-token"]');
        return meta ? meta.getAttribute('content') : null;
    }).catch(() => null);
    let token = await readToken();
    if (!token) {
        await page.goto(config.manager, { waitUntil: 'domcontentloaded' });
        token = await readToken();
    }
    if (!token) {
        throw new Error('refreshCache: CSRF トークンを取得できない（管理画面にログインしていない可能性）');
    }
    // page.request はページと Cookie（ログインのセッション）を共有する
    const res = await page.request.post(config.manager + 'index.php?a=26', { form: { csrf_token: token } });
    if (res.status() >= 400) {
        throw new Error(`refreshCache: サイトのリフレッシュ（a=26）が失敗した（status=${res.status()}）`);
    }
    await page.waitForTimeout(1000);
}

// app コンテナが /var/www/html にマウントしている作業ツリー（ホストのパス）。
// カレントやスクリプトの場所でなく、動いているコンテナから決める（setup-site.js・upgrade-fixture.js の overlay が使う）
function mountedRoot() {
    let source = '';
    try {
        source = execFileSync('docker', [
            'inspect', '-f', '{{range .Mounts}}{{if eq .Destination "/var/www/html"}}{{.Source}}{{end}}{{end}}',
            config.appContainer,
        ], { stdio: ['ignore', 'pipe', 'pipe'] }).toString().trim();
    } catch (e) {
        throw new Error(`${config.appContainer} を調べられない（コンテナが起動しているか、EVO_VALIDATE_NAME が合っているか確かめる）`);
    }
    if (source === '') {
        throw new Error(`${config.appContainer} に /var/www/html のマウントが無い。作業ツリーを決められない`);
    }
    if (!fs.existsSync(source)) {
        throw new Error(`マウント元 ${source} がこのホストから見えない（Docker がホストと別のファイルシステムで動いている可能性）`);
    }
    return source;
}

// ブランチ切り替え直後は OPcache（revalidate_freq=2）が古いコードを返すことがある
async function waitForCodeReload(ms = 3000) {
    await sleep(ms);
}

// shell.js の fetch 応答を記録する（X-Evo-Pane の有無と本文）
function watchFetch(page, urlPattern) {
    const seen = [];
    page.on('response', async res => {
        if (res.request().resourceType() !== 'fetch' || !urlPattern.test(res.url())) {
            return;
        }
        let body = '';
        try { body = await res.text(); } catch (e) {}
        seen.push({ url: res.url(), status: res.status(), pane: res.headers()['x-evo-pane'] || '', body });
    });
    return seen;
}

// jAlert（evo-dialog.js の <dialog>）の OK を押す
async function clickAlertOk(page) {
    const ok = await page.$('dialog.evo-dialog[open] .evo-dialog-ok');
    if (!ok) {
        return false;
    }
    await ok.click();
    await page.waitForTimeout(1000);
    await waitForIdle(page);
    return true;
}

// シェルの構造（入れ子・ダイアログ・モーダル・ローディング表示）をまとめて取る
async function shellState(page) {
    return page.evaluate(() => ({
        url: location.href,
        mainPane: document.querySelectorAll('#mainPane').length,
        topMenu: document.querySelectorAll('#topMenu').length,
        htmlInPane: !!document.querySelector('#mainPane html, #mainPane head, #mainPane body'),
        alert: (document.querySelector('dialog.evo-dialog[open] .evo-dialog-message') || {}).textContent || '',
        modalOpen: !!document.querySelector('#evoShellModalOverlay:not(.hidden)'),
        working: ((document.getElementById('workText') || {}).innerHTML || '').trim() !== '',
    }));
}

// セーフモードのログイン画面（media/style/common/login.tpl）はテーマの style.css を読み込まない
async function isSafeModeLogin(page) {
    return page.evaluate(() => !!document.querySelector('#loginfrm') && !document.querySelector('link[href*="/style.css"]'));
}

async function mailpitApi(path, opts) {
    const res = await fetch(config.mailpit + '/api/v1' + path, opts);
    return (res.headers.get('content-type') || '').includes('json') ? res.json() : res.text();
}

async function clearMail() {
    await mailpitApi('/messages', { method: 'DELETE' });
}

// 最新のメールを待って返す（msg: 解析済み、raw: 生のメール、headers: 先頭ヘッダー）
async function latestMail(timeoutMs = 10000) {
    const until = Date.now() + timeoutMs;
    while (Date.now() < until) {
        const list = await mailpitApi('/messages');
        if (list.messages && list.messages.length) {
            const id = list.messages[0].ID;
            const msg = await mailpitApi(`/message/${id}`);
            const raw = await mailpitApi(`/message/${id}/raw`);
            return { msg, raw, headers: raw.split(/\r?\n\r?\n/)[0] };
        }
        await sleep(500);
    }
    return null;
}

module.exports = {
    config, sleep, sql, passwordHash, dbClient, appExec, mountedRoot, newPage, waitForIdle, login, openSystemSettings, refreshCache, waitForCodeReload,
    recordFailure, flushFailures, reportNetworkChange, watchFetch, clickAlertOk, shellState, isSafeModeLogin, clearMail, latestMail,
};
