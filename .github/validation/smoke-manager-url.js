// 管理画面の URL の名前を変えたサイトのスモーク（#672）。smoke.js から呼ばれる。これだけを流すとき:
//   NODE_PATH=<作業用>/node_modules node .github/validation/smoke-manager-url.js
// システム設定で名前を変えて、新しい URL で管理画面が使え、元の manager/ の入口が 404 になることと、
// .env の MANAGER_URL_NAME=manager で戻せることを確かめる。終わったら、設定と .env を元に戻す
const { config, sql, appExec, newPage, waitForIdle, login, refreshCache } = require('./lib');

const NAME = 'smoke-admin';
const content = config.tablePrefix + 'site_content';
const settings = config.tablePrefix + 'system_settings';
const FOLDER_ID = 99901;
// ブラウザが直接開く manager/ の中の PHP
const ENTRIES = [
    '', 'index.php', 'processors/login.processor.php', 'session_keepalive.php',
    'media/browser/evo/browser.php', 'media/browser/evo/api.php', 'processors/remove_installer.processor.php',
];

const get = path => fetch(config.base + path, { redirect: 'manual', headers: { 'Accept-Language': 'ja' } });
const storedName = () => sql(`SELECT setting_value FROM ${settings} WHERE setting_name='manager_url_name'`);

async function checkManagerUrl(browser, check) {
    if (config.managerName !== 'manager') {
        console.log('管理画面の URL の名前を変えて流しているので、名前を変える検査は飛ばす');
        return;
    }
    const renamed = `${config.base}/${NAME}/`;
    const hadSetting = sql(`SELECT COUNT(*) FROM ${settings} WHERE setting_name='manager_url_name'`) !== '0';
    appExec(['sh', '-c', 'if [ -f .env ]; then cp -p .env temp/smoke-env.bak; fi']);
    const front = async () => {
        const res = await get('/');
        return `${res.status} ${((await res.text()).match(/<title>[^<]*<\/title>/) || [''])[0]}`;
    };
    const frontBefore = await front();

    const page = await login(browser);
    // 保存を断るときの知らせは、ブラウザの alert() か EvoDialog で出る
    const alerts = [];
    page.on('dialog', dialog => {
        alerts.push(dialog.message());
        dialog.accept().catch(() => {});
    });
    // 設定の画面を開いて、名前を入れて保存する。欄は表示していないタブにあるので、値を直接入れる
    const saveName = async (manager, value) => {
        await page.goto(manager + 'index.php?a=17');
        await waitForIdle(page);
        await page.$eval('input[name="manager_url_name"]', (el, v) => { el.value = v; }, value);
        alerts.length = 0;
        await page.click('li.primary a');
        await page.waitForTimeout(1500);
        await waitForIdle(page);
    };
    const closeDialog = async () => {
        const message = await page.locator('dialog.evo-dialog[open] .evo-dialog-message').textContent({ timeout: 5000 }).catch(() => '');
        if (message) {
            await page.click('dialog.evo-dialog[open] .evo-dialog-ok');
            await waitForIdle(page);
        }
        return [...alerts, message].join('');
    };

    try {
        await saveName(config.manager, 'assets');
        const invalid = await closeDialog();
        const kept = await page.locator('input[name="manager_url_name"]').inputValue().catch(() => '');
        check('管理画面の URL: 使えない名前は保存せず、入力を残す',
            invalid.includes('assets') && kept === 'assets' && ['', 'manager'].includes(storedName()),
            JSON.stringify({ invalid, kept, stored: storedName() }));

        // 同じ URL になるリソース（ルートのフォルダー）があると、設定の保存を断る
        sql(`DELETE FROM ${content} WHERE id=${FOLDER_ID};
            INSERT INTO ${content} (id, pagetitle, alias, parent, isfolder, published, content) VALUES (${FOLDER_ID}, 'smoke manager url', '${NAME}', 0, 1, 1, '')`);
        await refreshCache(page);
        await saveName(config.manager, NAME);
        const taken = await closeDialog();
        check('管理画面の URL: 同じ URL のリソースがあると保存しない',
            taken.includes(String(FOLDER_ID)) && ['', 'manager'].includes(storedName()), JSON.stringify({ taken, stored: storedName() }));
        // 接頭辞を使うサイトでは、別名 admin のリソースの URL が smoke-admin になる
        const prefixBefore = sql(`SELECT setting_value FROM ${settings} WHERE setting_name='friendly_url_prefix'`);
        const suffixBefore = sql(`SELECT setting_value FROM ${settings} WHERE setting_name='friendly_url_suffix'`);
        const setAffixes = (prefix, suffix) => sql(`REPLACE INTO ${settings} (setting_name, setting_value) VALUES ('friendly_url_prefix', '${prefix}'), ('friendly_url_suffix', '${suffix}')`);
        try {
            setAffixes('smoke-', '');
            sql(`UPDATE ${content} SET alias='admin', isfolder=0 WHERE id=${FOLDER_ID}`);
            await refreshCache(page);
            await saveName(config.manager, NAME);
            const prefixed = await closeDialog();
            check('管理画面の URL: 接頭辞の付いた URL が同じになるリソースがあっても保存しない',
                prefixed.includes(String(FOLDER_ID)) && ['', 'manager'].includes(storedName()), JSON.stringify({ prefixed, stored: storedName() }));
        } finally {
            setAffixes(prefixBefore, suffixBefore);
        }
        sql(`DELETE FROM ${content} WHERE id=${FOLDER_ID}`);
        await refreshCache(page);

        await saveName(config.manager, NAME);
        await page.waitForURL(url => url.href.startsWith(renamed), { timeout: 15000 }).catch(() => {});
        await waitForIdle(page);
        check('管理画面の URL: 保存すると、新しい URL で管理画面ごと読み直す',
            page.url() === renamed && await page.locator('#mainPane').count() === 1 && storedName() === NAME,
            JSON.stringify({ url: page.url(), stored: storedName() }));

        const closed = [];
        for (const entry of ENTRIES) {
            closed.push(`${(await get('/manager/' + entry)).status}`);
        }
        check('管理画面の URL: 元の manager/ の入口は 404', closed.every(status => status === '404'), closed.join(' '));
        const opened = [];
        for (const entry of ENTRIES) {
            const res = await get(`/${NAME}/${entry}`);
            const body = await res.text();
            opened.push({ entry, status: res.status, broken: /Fatal error|Parse error|Warning:/.test(body) });
        }
        // ログインしていない要求への応答は入口ごとに違うので、公開側の「ページが無い」にならないことと、PHP のエラーが無いことを見る
        check('管理画面の URL: 新しい URL で、直接開く PHP に届く',
            opened.every(r => !r.broken) && opened[0].status === 200 && opened[1].status === 200 && opened[3].status === 200,
            JSON.stringify(opened));
        const slash = await get(`/${NAME}?a=2`);
        check('管理画面の URL: スラッシュの無い URL は、スラッシュ付きへ送る',
            slash.status === 302 && slash.headers.get('location') === `/${NAME}/?a=2`, `${slash.status} ${slash.headers.get('location')}`);
        const asset = await get('/manager/media/style/common/shell.css');
        check('管理画面の URL: 素材は manager/ のまま読める', asset.status === 200, `status=${asset.status}`);

        // ここから、新しい URL の画面で 4xx・5xx の応答が出ないことを見る
        // メニューの部分の読み直し（グローバルの版の変数などを使う）も、直接開いたときと同じに動く
        const menu = await page.request.get(renamed + 'index.php?a=1&f=menu');
        const menuBody = await menu.text();
        check('管理画面の URL: メニューの読み直しが新しい URL で動く',
            menu.status() === 200 && /MODX Evolution \d/.test(menuBody), `status=${menu.status()}`);

        const failed = [];
        const oldUrls = [];
        const watch = res => {
            // subnav.png は、ファイルピッカーの CSS が相対で指していて、名前を変えなくても 404 になる
            if (res.status() >= 400 && !res.url().endsWith('/images/misc/subnav.png')) {
                failed.push(`${res.status()} ${res.url()}`);
            }
            if (res.url().startsWith(config.base + '/manager/') && !res.url().startsWith(config.base + '/manager/media/')) {
                oldUrls.push(res.url());
            }
        };
        page.on('response', watch);

        // ログアウトは POST だけなので、フォームを作って送る
        await page.goto(renamed);
        await waitForIdle(page);
        await page.evaluate(() => {
            const form = document.createElement('form');
            form.method = 'post';
            form.action = 'index.php?a=8';
            form.innerHTML = `<input type="hidden" name="csrf_token" value="${document.querySelector('meta[name="csrf-token"]').content}">`;
            document.body.appendChild(form);
            HTMLFormElement.prototype.submit.call(form);
        });
        await page.waitForSelector('#username', { timeout: 15000 }).catch(() => {});
        const loggedOut = page.url();
        await page.fill('#username', config.adminUser);
        await page.fill('#password', config.adminPassword);
        await page.click('#submitButton');
        await page.waitForSelector('#mainPane', { state: 'attached', timeout: 15000 }).catch(() => {});
        await waitForIdle(page);
        check('管理画面の URL: ログアウトとログインが新しい URL で動く',
            loggedOut.startsWith(renamed) && page.url().startsWith(renamed) && await page.locator('#mainPane').count() === 1,
            JSON.stringify({ loggedOut, url: page.url() }));
        await page.evaluate(() => EvoShell.navigate('index.php?a=27&id=1'));
        await page.waitForURL(/a=27/, { timeout: 15000 }).catch(() => {});
        await waitForIdle(page);
        await page.click('li.primary a');
        await page.waitForTimeout(1500);
        await waitForIdle(page);
        check('管理画面の URL: 画面の移動とリソースの保存が新しい URL で動く',
            /smoke-admin\/index\.php\?a=3&id=1$/.test(page.url()), page.url());

        await page.goto(renamed + 'index.php?a=107');
        await waitForIdle(page);
        const listed = page.waitForResponse(x => x.url().startsWith(`${renamed}media/browser/evo/api.php`) && /action=list/.test(x.url()), { timeout: 15000 })
            .then(x => x.json()).catch(e => ({ error: e.message }));
        await page.evaluate(() => BrowseServer());
        const list = await listed;
        await waitForIdle(page);
        check('管理画面の URL: ファイルピッカーが新しい URL で開き、一覧を読める',
            Array.isArray(list.folders) && Array.isArray(list.files), JSON.stringify(list).slice(0, 200));

        const loggedInFront = await page.request.get(config.base + '/');
        const qm = await loggedInFront.text();
        check('管理画面の URL: 公開側の QuickManager のリンクが新しい URL になる',
            qm.includes(`${renamed}index.php?a=27`) && !qm.includes('/manager/index.php'),
            (qm.match(/href="[^"]*index\.php\?a=27[^"]*"/) || ['なし'])[0]);

        page.off('response', watch);
        check('管理画面の URL: 新しい URL の画面で、失敗する要求と元の URL への要求が無い',
            failed.length === 0 && oldUrls.length === 0, JSON.stringify({ failed, oldUrls }));
        check('管理画面の URL: 公開側のトップは変わらない', await front() === frontBefore, `${frontBefore} / ${await front()}`);

        appExec(['rm', 'temp/cache/basicConfig.php']);
        await get('/');
        const rebuilt = [(await get(`/${NAME}/`)).status, (await get('/manager/')).status];
        check('管理画面の URL: basicConfig.php が消えても、次の要求で作り直して新しい URL に戻る',
            rebuilt.join() === '200,404', rebuilt.join());

        appExec(['sh', '-c', 'echo "MANAGER_URL_NAME=manager" >> .env']);
        const restored = await get('/manager/');
        const gone = await get(`/${NAME}/`);
        const goneBody = await gone.text();
        check('管理画面の URL: .env の MANAGER_URL_NAME=manager で manager/ に戻る',
            restored.status === 200 && !goneBody.includes('id="loginfrm"'), `manager=${restored.status} ${NAME}=${gone.status}`);
        const envPage = await newPage(browser);
        try {
            await envPage.goto(config.manager);
            await envPage.fill('#username', config.adminUser);
            await envPage.fill('#password', config.adminPassword);
            await envPage.click('#submitButton');
            await envPage.waitForSelector('#mainPane', { state: 'attached', timeout: 15000 }).catch(() => {});
            await envPage.goto(config.manager + 'index.php?a=17');
            await waitForIdle(envPage);
            const html = await envPage.content();
            check('管理画面の URL: .env の値があると、設定の欄に知らせる', html.includes('MANAGER_URL_NAME（manager）'), envPage.url());
        } finally {
            await envPage.context().close();
        }
    } finally {
        appExec(['sh', '-c', 'if [ -f temp/smoke-env.bak ]; then mv temp/smoke-env.bak .env; else rm -f .env; fi']);
        sql(`DELETE FROM ${content} WHERE id=${FOLDER_ID}`);
        if (hadSetting) {
            sql(`UPDATE ${settings} SET setting_value='manager' WHERE setting_name='manager_url_name'`);
        } else {
            sql(`DELETE FROM ${settings} WHERE setting_name='manager_url_name'`);
        }
        appExec(['php', 'evo.php', 'cache:clear']);
        await page.context().close();
    }
}

module.exports = { checkManagerUrl };

if (require.main === module) {
    const { chromium } = require('playwright');
    (async () => {
        const browser = await chromium.launch({ headless: true });
        const results = [];
        try {
            await checkManagerUrl(browser, (name, ok, detail = '') => {
                results.push(ok);
                console.log(`${ok ? 'PASS' : 'FAIL'} ${name}${detail ? ' -- ' + detail : ''}`);
            });
        } finally {
            await browser.close();
        }
        const failures = results.filter(x => !x).length;
        console.log(`\n${results.length - failures}/${results.length} PASS`);
        process.exit(failures ? 1 : 0);
    })().catch(e => {
        console.error('FAIL', e.stack);
        process.exit(1);
    });
}
