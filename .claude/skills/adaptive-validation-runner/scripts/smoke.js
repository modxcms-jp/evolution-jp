// 検証環境の基本動作を確かめるスモークテスト。個別の確認スクリプトを書くときの見本も兼ねる。
//   NODE_PATH=<作業用>/node_modules node .claude/skills/adaptive-validation-runner/scripts/smoke.js
// 失敗が 1 件でもあれば終了コード 1 を返す
const { chromium } = require('playwright');
const {
    config, newPage, login, shellState, isSafeModeLogin, clearMail, latestMail, sql, refreshCache,
} = require('./lib');
const { checkCache } = require('./smoke-cache');

const results = [];
function check(name, ok, detail = '') {
    results.push(ok);
    console.log(`${ok ? 'PASS' : 'FAIL'} ${name}${detail ? ' -- ' + detail : ''}`);
}

(async () => {
    const browser = await chromium.launch({ headless: true });
    try {
        // 1. 表側
        const front = await fetch(config.base + '/', { headers: { 'Accept-Language': 'ja' } });
        check('表側のトップが 200', front.status === 200, `status=${front.status}`);

        // 2. 管理画面のシェルで、リソースの編集画面を断片として開く
        const page = await login(browser);
        // EvoShell.navigate() は fetch を始めてすぐ戻るため、応答と画面の更新を明示的に待つ
        const [res] = await Promise.all([
            page.waitForResponse(x => /a=27/.test(x.url()) && x.request().resourceType() === 'fetch', { timeout: 15000 }),
            page.evaluate(() => EvoShell.navigate('index.php?a=27&id=1')),
        ]);
        const body = await res.text();
        await page.waitForURL(/a=27/, { timeout: 15000 }).catch(() => {});
        await page.waitForFunction(() => !((document.getElementById('workText') || {}).innerHTML || '').trim(), null, { timeout: 15000 }).catch(() => {});
        const pane = res.headers()['x-evo-pane'] || '';
        const s = await shellState(page);
        check('シェル: 編集画面が X-Evo-Pane の断片で返る', pane === '1' && !/<\s*html\b/i.test(body), `pane=${pane}`);
        check('シェル: #mainPane と #topMenu が 1 つずつ', s.mainPane === 1 && s.topMenu === 1 && !s.htmlInPane, JSON.stringify({ mainPane: s.mainPane, topMenu: s.topMenu }));

        // 2-2. フレンドリー URL で、エイリアスを使わない（friendly_alias_urls=0）とき、エイリアスのパス（use_alias_path）の 1・0 のどちらでも、
        // [~id~] の URL（<ID>.html・フォルダーは <ID>/）が、親のある文書でもその文書を開く（#2379）。削除した文書と存在しない ID は 404。
        // 最上位の文書のエイリアスが別の文書の ID と同じでも、[~id~] の URL はその ID の文書を開く。
        // エイリアスを使い、接頭辞（friendly_url_prefix）を付けたときも、最上位の文書・フォルダー・その中の文書を開く（#2382）
        const contentTable = `${config.tablePrefix}site_content`;
        const urlIds = '99921,99922,99923,99924,99925,99926';
        const urlSettings = {
            friendly_urls: '1', friendly_alias_urls: '0', use_alias_path: '',
            make_folders: '1', friendly_url_prefix: '', friendly_url_suffix: '.html', link_tag_url: 'abs',
        };
        const setSetting = (name, value) => sql(`UPDATE ${config.tablePrefix}system_settings SET setting_value='${value.replace(/'/g, "''")}' WHERE setting_name='${name}'`);
        const urlSettingsBefore = Object.keys(urlSettings).map(name => [name, sql(`SELECT setting_value FROM ${config.tablePrefix}system_settings WHERE setting_name='${name}'`)]);
        const idUrls = {};
        try {
            sql(`DELETE FROM ${contentTable} WHERE id IN (${urlIds})`);
            sql(`INSERT INTO ${contentTable} (id, type, contentType, pagetitle, parent, isfolder, published, deleted, alias, template, content) VALUES
                (99921, 'document', 'text/html', 'smoke url top', 0, 1, 1, 0, 'smoke-url-top', 0, 'smoke-url:99921'),
                (99922, 'document', 'text/html', 'smoke url mid', 99921, 1, 1, 0, 'smoke-url-mid', 0, 'smoke-url:99922'),
                (99923, 'document', 'text/html', 'smoke url leaf', 99922, 0, 1, 0, 'smoke-url-leaf', 0, 'smoke-url:99923'),
                (99924, 'document', 'text/html', 'smoke url deleted', 99922, 0, 1, 1, 'smoke-url-deleted', 0, 'smoke-url:99924'),
                (99925, 'document', 'text/html', 'smoke url numeric alias', 0, 0, 1, 0, '99923', 0, 'smoke-url:99925'),
                (99926, 'document', 'text/html', 'smoke url links', 0, 0, 1, 0, 'smoke-url-links', 0,
                    '<i>99921=[~99921~]</i><i>99922=[~99922~]</i><i>99923=[~99923~]</i><i>99924=[~99924~]</i><i>99925=[~99925~]</i><i>99929=[~99929~]</i>')`);
            Object.entries(urlSettings).forEach(([name, value]) => setSetting(name, value));
            for (const [name, change] of Object.entries({
                1: { use_alias_path: '1' },
                0: { use_alias_path: '0' },
                prefix: { friendly_alias_urls: '1', use_alias_path: '1', friendly_url_prefix: 'smoke-' },
            })) {
                Object.entries({ ...urlSettings, ...change }).forEach(([key, value]) => setSetting(key, value));
                await refreshCache(page);
                const links = await (await fetch(config.base + '/index.php?id=99926', { headers: { 'Accept-Language': 'ja' } })).text();
                idUrls[name] = {};
                for (const [, id, url] of links.matchAll(/<i>(\d+)=([^<]*)<\/i>/g)) {
                    // 2 回開き、2 回めは URL と文書の対応の DB のキャッシュ（docid_by_uri）から引く
                    const opened = [];
                    for (let n = 0; n < 2; n++) {
                        const res = await fetch(new URL(url, config.base), { headers: { 'Accept-Language': 'ja' }, redirect: 'manual' });
                        const text = await res.text();
                        opened.push(`${res.status}:${(text.match(/smoke-url:\d+/) || ['-'])[0]}`);
                    }
                    idUrls[name][id] = `${url} ${opened.join(',')}`;
                }
            }
        } finally {
            sql(`DELETE FROM ${contentTable} WHERE id IN (${urlIds})`);
            urlSettingsBefore.forEach(([name, value]) => setSetting(name, value));
            await refreshCache(page);
        }
        const expectedIdUrls = {
            99921: '/99921/ 200:smoke-url:99921,200:smoke-url:99921',
            99922: '/99922/ 200:smoke-url:99922,200:smoke-url:99922',
            99923: '/99923.html 200:smoke-url:99923,200:smoke-url:99923',
            99924: '/99924.html 404:-,404:-',
            99925: '/99925.html 200:smoke-url:99925,200:smoke-url:99925',
            99929: '/99929.html 404:-,404:-',
        };
        check('フレンドリー URL（エイリアスを使わない。エイリアスのパスは 1・0）: [~id~] の URL が、親のある文書でもその文書を開く。削除・存在しない ID は 404',
            ['1', '0'].every(aliasPath => JSON.stringify(idUrls[aliasPath]) === JSON.stringify(expectedIdUrls)), JSON.stringify(idUrls));

        const prefixUrls = {
            99921: '/smoke-smoke-url-top/ 200:smoke-url:99921,200:smoke-url:99921',
            99922: '/smoke-url-top/smoke-smoke-url-mid/ 200:smoke-url:99922,200:smoke-url:99922',
            99923: '/smoke-url-top/smoke-url-mid/smoke-smoke-url-leaf.html 200:smoke-url:99923,200:smoke-url:99923',
            99925: '/smoke-99923.html 200:smoke-url:99925,200:smoke-url:99925',
        };
        check('フレンドリー URL（接頭辞つき）: [~id~] の URL が、最上位の文書・フォルダー・その中の文書を開く',
            Object.entries(prefixUrls).every(([id, expected]) => idUrls.prefix[id] === expected), JSON.stringify(idUrls.prefix));

        // 2-3. リソースの移動: 移動先にエイリアスが空の文書（URL は ID の 99922）があるとき、エイリアスが 99922 の文書だけを断り、
        // 数字で始まるだけの 99922-foo は移せる（#2386）
        const moveWithAlias = async alias => {
            sql(`DELETE FROM ${contentTable} WHERE id IN (${urlIds})`);
            sql(`INSERT INTO ${contentTable} (id, type, contentType, pagetitle, parent, isfolder, published, alias, template, content) VALUES
                (99921, 'document', 'text/html', 'smoke move folder', 0, 1, 1, 'smoke-move-folder', 0, ''),
                (99922, 'document', 'text/html', 'smoke move empty', 99921, 0, 1, '', 0, ''),
                (99923, 'document', 'text/html', 'smoke move', 0, 0, 1, '${alias}', 0, '')`);
            await page.goto(config.manager + 'index.php?a=51&id=99923');
            await page.waitForSelector('[data-move-form]', { timeout: 15000 });
            await page.evaluate(() => { document.querySelector('[data-move-form]').elements.new_parent.value = '99921'; });
            // 断る知らせはブラウザーの alert()
            let denied = false;
            const onDialog = d => { denied = true; d.accept(); };
            page.on('dialog', onDialog);
            await page.locator('[data-move-action="save"]').click();
            const parent = () => sql(`SELECT parent FROM ${contentTable} WHERE id=99923`);
            for (let n = 0; n < 60 && !denied && parent() === '0'; n++) {
                await page.waitForTimeout(250);
            }
            await page.waitForTimeout(1000); // 保存・断りのあとの画面の移動が落ち着くのを待つ
            page.off('dialog', onDialog);
            return `${denied ? '断る' : '移す'}:${parent()}`;
        };
        const movedAliases = {};
        try {
            for (const alias of ['99922-foo', '99922']) {
                movedAliases[alias] = await moveWithAlias(alias);
            }
        } finally {
            sql(`DELETE FROM ${contentTable} WHERE id IN (${urlIds})`);
        }
        check('リソースの移動: エイリアスが移動先の文書の ID で始まるだけなら移し、ID と同じなら断る',
            movedAliases['99922-foo'] === '移す:99921' && movedAliases['99922'] === '断る:0', JSON.stringify(movedAliases));

        await page.context().close();

        // 2-98. サイトのキャッシュの作り直しと同時の要求
        await checkCache(check);

        // 3. パスワード変更リクエストのメール（mailpit で受け取る）
        await clearMail();
        const anon = await newPage(browser);
        await anon.goto(config.manager + 'index.php?action=send_email&email=' + encodeURIComponent(config.adminEmail));
        const mail = await latestMail();
        check('メール: mailpit に届く', !!mail);
        if (mail) {
            const ct = (mail.headers.match(/^Content-Type:\s*(.*)$/mi) || [])[1] || '';
            check('メール: UTF-8 で、件名と本文が読める', /utf-8/i.test(ct) && /パスワード/.test(mail.msg.Subject) && /パスワード/.test(mail.msg.Text || ''), ct);

            // 4. 再設定リンクをログインしていない状態で開く
            // fmpkey は URL 向けの base64 なので - と _ も含む
            const m = (mail.msg.Text || '').match(/https?:\/\/\S*fmpkey=[A-Za-z0-9_-]+/);
            if (m) {
                const linkPage = await newPage(browser);
                const dialogs = [];
                linkPage.on('dialog', d => { dialogs.push(d.message()); d.accept(); });
                await linkPage.goto(m[0].replace(/^https?:\/\/[^/]+/, config.base));
                await linkPage.waitForLoadState('networkidle').catch(() => {});
                const safe = await isSafeModeLogin(linkPage);
                check('再設定リンク: パスワード変更画面(a=28)へ進む', /a=28/.test(linkPage.url()) && dialogs.length === 0 && !safe, `url=${linkPage.url()} dialogs=${dialogs.join('/')}`);
                await linkPage.context().close();
            } else {
                check('再設定リンク: 本文から取り出せる', false);
            }
        }
        await anon.context().close();
    } finally {
        await browser.close();
    }
    const failed = results.filter(x => !x).length;
    console.log(`\n${results.length - failed}/${results.length} PASS`);
    process.exit(failed ? 1 : 0);
})().catch(e => {
    console.error('FAIL', e.message);
    process.exit(1);
});
