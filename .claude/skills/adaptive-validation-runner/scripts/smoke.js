// 検証環境の基本動作を確かめるスモークテスト。個別の確認スクリプトを書くときの見本も兼ねる。
//   NODE_PATH=<作業用>/node_modules node .claude/skills/adaptive-validation-runner/scripts/smoke.js
// 失敗が 1 件でもあれば終了コード 1 を返す
const { chromium } = require('playwright');
const {
    config, newPage, login, shellState, isSafeModeLogin, clearMail, latestMail, sql, refreshCache,
} = require('./lib');
const { checkCache } = require('./smoke-cache');
const { checkCondition } = require('./smoke-condition');
const { checkRestore } = require('./smoke-restore');
const { checkEditing } = require('./smoke-editing');
const { checkUsers } = require('./smoke-users');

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

        // 2-4. 未公開のリソースを見る権限（view_unpublished）の無い利用者。ほかの人が最後に編集した未公開のリソースは、
        // 編集画面と同じく、表示画面（a=3）・保存（a=5）・移動（a=52）・複製（a=94）・下書き（a=128〜134）でも断る
        const limitedId = 99992;
        const limitedIds = '99951,99952,99953,99954,99955';
        const dropLimited = () => sql(`DELETE FROM ${config.tablePrefix}manager_users WHERE id=${limitedId}; DELETE FROM ${config.tablePrefix}user_attributes WHERE internalKey=${limitedId};
            DELETE FROM ${config.tablePrefix}user_roles WHERE id=${limitedId}; DELETE FROM ${contentTable} WHERE id IN (${limitedIds}) OR createdby=${limitedId};
            DELETE FROM ${config.tablePrefix}site_revision WHERE elmid IN (${limitedIds})`);
        const limited = {};
        try {
            dropLimited();
            sql(`INSERT INTO ${config.tablePrefix}manager_users (id, username, password) VALUES (${limitedId}, 'smoke-limited', MD5('${config.adminPassword.replace(/'/g, "''")}'));
                INSERT INTO ${config.tablePrefix}user_attributes (internalKey, fullname, role, email) VALUES (${limitedId}, 'smoke limited', ${limitedId}, 'smoke-limited@example.com');
                INSERT INTO ${config.tablePrefix}user_roles (id, name, description, frames, home, view_document, new_document, edit_document, save_document, move_document, publish_document, view_unpublished)
                    VALUES (${limitedId}, 'smoke limited', '', 1, 1, 1, 1, 1, 1, 1, 1, 0);
                INSERT INTO ${contentTable} (id, type, contentType, pagetitle, parent, isfolder, menuindex, published, createdon, editedon, editedby, template, alias, content) VALUES
                    (99951, 'document', 'text/html', 'smoke from', 0, 1, 97, 1, 1000, 1000, 1, 0, 'smoke-from', ''),
                    (99952, 'document', 'text/html', 'smoke others', 99951, 0, 0, 0, 1000, 1000, 1, 0, 'smoke-others', ''),
                    (99953, 'document', 'text/html', 'smoke own', 99951, 0, 1, 0, 1000, 1000, ${limitedId}, 0, 'smoke-own', ''),
                    (99954, 'document', 'text/html', 'smoke public', 99951, 0, 2, 1, 1000, 1000, 1, 0, 'smoke-public', ''),
                    (99955, 'document', 'text/html', 'smoke to', 0, 1, 98, 1, 1000, 1000, 1, 0, 'smoke-to', '')`);
            const limitedState = () => sql(`SELECT GROUP_CONCAT(CONCAT(id,':',parent,':',pagetitle) ORDER BY id SEPARATOR ' ') FROM ${contentTable} WHERE id IN (99952,99953,99954)`);
            const limitedPage = await login(browser, 'smoke-limited', config.adminPassword);
            await limitedPage.goto(config.manager + 'index.php?a=27&id=99952');
            limited.othersForm = await limitedPage.locator('form#mutate').count();
            await limitedPage.goto(config.manager + 'index.php?a=27&id=99953');
            limited.ownForm = await limitedPage.locator('form#mutate').count();
            const limitedSave = (id, title, more = {}) => limitedPage.evaluate(async ([id, title, more]) => {
                const data = new FormData(document.querySelector('form#mutate'));
                data.set('id', id);
                data.set('pagetitle', title);
                // 流用したフォームのエイリアスのままだと、重なりで断られて、権限の確かめまで見られない
                data.set('alias', 'smoke-saved-' + id);
                Object.keys(more).forEach(name => data.set(name, more[name]));
                return (await Evo.fetch('index.php', { method: 'POST', body: data })).status;
            }, [id, title, more]);
            await limitedSave(99952, 'changed others');
            await limitedSave(99953, 'changed own');
            limited.saved = limitedState();
            const limitedPost = (url, data) => limitedPage.evaluate(async ([url, data]) => {
                await (await Evo.post(url, data)).text();
            }, [url, data]);
            // 表示画面（a=3）も、編集画面と同じ条件で開く
            limited.views = (await limitedPage.evaluate(() => Promise.all([99952, 99953, 99954].map(async id => (await (await fetch('index.php?a=3&id=' + id)).text()).includes('id="docInfo"'))))).join();
            // 下書き: 画面・保存・採用・採用の画面・削除・予約の取り消しも、開けないものは断る。自分が編集したものは、下書きを保存して採用できる
            const limitedDrafts = () => sql(`SELECT COALESCE(GROUP_CONCAT(CONCAT(elmid,':',status) ORDER BY elmid), '') FROM ${config.tablePrefix}site_revision WHERE elmid IN (${limitedIds})`);
            const limitedOpens = url => limitedPage.evaluate(async url => (await (await fetch(url)).text()).includes('id="mutate"'), url);
            const limitedDraft = (id, title) => limitedPost('index.php?a=128', { id, parent: 99951, pagetitle: title, content: 'draft', stay: '' });
            limited.draftForms = [await limitedOpens('index.php?a=131&id=99952'), await limitedOpens('index.php?a=133&id=99952'),
                await limitedOpens('index.php?a=131&id=99953'), await limitedOpens('index.php?a=133&id=99953')].join();
            await limitedDraft(99952, 'draft others');
            await limitedDraft(99953, 'draft own');
            limited.drafts = limitedDrafts();
            // ほかの人が作った下書き（予約中）
            sql(`REPLACE INTO ${config.tablePrefix}site_revision (element, elmid, version, status, content, pub_date) SELECT element, 99952, version, 'standby', content, 2000000000 FROM ${config.tablePrefix}site_revision WHERE elmid=99953`);
            await limitedPost('index.php?a=134&id=99952', {});
            await limitedPost('index.php?a=129', { id: 99952, publishoption: 'now' });
            await limitedPost('index.php?a=130', { id: 99952 });
            await limitedPost('index.php?a=129', { id: 99953, publishoption: 'now' });
            limited.adopted = limitedDrafts() + ' ' + limitedState();
            // すでに未公開のものを「非公開」にしても、最後に編集した人は変わらない（変わると、開けるようになる）。公開中のものは非公開になる
            await limitedPost('index.php?a=62&id=99952', {});
            await limitedPost('index.php?a=62&id=99954', {});
            limited.editor = sql(`SELECT GROUP_CONCAT(CONCAT(published,':',editedby) ORDER BY id) FROM ${contentTable} WHERE id IN (99952,99954)`);
            sql(`UPDATE ${contentTable} SET published=1, editedby=1 WHERE id=99954`);
            // 新規作成の画面に ID を付けても、開けないものの中身は出ない
            limited.newForms = [await limitedOpens('index.php?a=4&id=99952'), await limitedOpens('index.php?a=4&id=99953'), await limitedOpens('index.php?a=4')].join();
            // 採用で最後に編集した人と題名が変わるので、このあとの確かめの前提に戻す
            sql(`UPDATE ${contentTable} SET pagetitle='changed own', published=0, editedby=${limitedId} WHERE id=99953`);
            // 複製: 開けないもの（子も含む）は断る。自分が開けるものは複製でき、すぐに開ける
            const limitedCopies = () => sql(`SELECT COUNT(*) FROM ${contentTable} WHERE createdby=${limitedId}`);
            await limitedPost('index.php?a=94&id=99952', {});
            await limitedPost('index.php?a=94&id=99951', {});
            limited.copiedOthers = limitedCopies();
            await limitedPost('index.php?a=94&id=99953', {});
            limited.copiedOwn = limitedCopies();
            const limitedCopy = sql(`SELECT MAX(id) FROM ${contentTable} WHERE createdby=${limitedId}`);
            limited.copyOpens = await limitedPage.evaluate(async id => (await (await fetch('index.php?a=27&id=' + id)).text()).includes('id="mutate"'), limitedCopy);
            // 公開中のものを、自分で非公開にして保存したあとも、続けて保存できる
            await limitedSave(99955, 'smoke to', { parent: 0, published: 0 });
            await limitedSave(99955, 'changed to', { parent: 0, published: 0 });
            limited.closed = sql(`SELECT CONCAT(pagetitle,':',published,':',editedby) FROM ${contentTable} WHERE id=99955`);
            // 公開中のものを非公開にする保存が、エイリアスの重なりで差し戻されても、編集画面に戻れる
            await limitedSave(99954, 'rejected', { published: 0, alias: 'smoke-others' });
            limited.rejected = await limitedOpens('index.php?a=27&id=99954');
            // 移動: 開けないものが混じると全体を断る。自分が編集したものと公開中のものは移せる
            await limitedPost('index.php?a=52', { id: '99953,99952', new_parent: 99955 });
            limited.movedTogether = limitedState();
            await limitedPost('index.php?a=52', { id: '99953,99954', new_parent: 99955 });
            limited.moved = limitedState();
            await limitedPage.context().close();
        } finally {
            dropLimited();
        }
        const limitedSaved = '99952:99951:smoke others 99953:99951:changed own 99954:99951:smoke public';
        check('未公開のリソース: 見る権限の無い利用者は、ほかの人が最後に編集したものを表示も編集もできず、保存も移動も複製も、下書きの保存や採用もできない。自分が編集したものと公開中のものはできる',
            limited.othersForm === 0 && limited.ownForm === 1 && limited.views === 'false,true,true' && limited.saved === limitedSaved && limited.movedTogether === limitedSaved
            && limited.copiedOthers === '0' && limited.copiedOwn === '1' && limited.copyOpens && limited.closed === `changed to:0:${limitedId}` && limited.rejected
            && limited.draftForms === 'false,false,true,true' && limited.drafts === '99953:draft' && limited.editor === `0:1,0:${limitedId}`
            && limited.newForms === 'false,true,true'
            && limited.adopted === '99952:standby 99952:99951:smoke others 99953:99951:draft own 99954:99951:smoke public'
            && limited.moved === '99952:99951:smoke others 99953:99955:changed own 99954:99955:smoke public',
            JSON.stringify(limited));

        await page.context().close();

        // 2-96. 編集中の印と、準備が終わる前のクリック
        await checkEditing(browser, check);

        // 2-97. ユーザーとグループの保存で、受け取れない入力を断る
        await checkUsers(browser, check);

        // 2-98. サイトのキャッシュの作り直しと同時の要求
        await checkCache(check);
        await checkCondition(check);

        // 2-99. アップデート前のスナップショットのリストア
        await checkRestore(browser, check);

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
