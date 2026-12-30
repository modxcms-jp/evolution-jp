// 変更履歴のスモーク。smoke.js から呼ばれる。これだけを流すとき:
//   NODE_PATH=<作業用>/node_modules node .github/validation/smoke-revisions.js
// 記録の規則は revision-regression.php（ここから呼ぶ）、管理画面からの保存で記録されることは、画面の操作と同じ要求を送って確かめる
const path = require('path');
const { execFileSync } = require('child_process');
const { config, sql, passwordHash, appExec, refreshCache, login } = require('./lib');

const t = name => config.tablePrefix + name;

async function checkRevisions(browser, check) {
    const regression = (() => {
        try {
            // 配布 zip から入れたサイトには .github/ が無いので、コンテナへ写して動かす
            execFileSync('docker', ['cp', path.join(__dirname, 'revision-regression.php'), `${config.appContainer}:/tmp/revision-regression.php`], { stdio: ['ignore', 'pipe', 'pipe'] });
            return appExec(['php', '/tmp/revision-regression.php']);
        } catch (e) {
            return `${e.stdout || ''}\nFAIL 終了コード ${e.status} ${e.stderr || ''}`;
        }
    })();
    for (const line of regression.split('\n').filter(Boolean)) {
        check(`変更履歴の記録: ${line.replace(/^(PASS|FAIL) /, '')}`, line.startsWith('PASS '));
    }

    const page = await login(browser);
    const created = [];
    const drop = () => {
        sql(`DROP TRIGGER IF EXISTS smoke_revision_reject`);
        for (const id of created) {
            sql(`DELETE FROM ${t('site_content')} WHERE id=${id}; DELETE FROM ${t('site_revisions')} WHERE type='document' AND target_id=${id}; DELETE FROM ${t('site_tmplvar_contentvalues')} WHERE contentid=${id}`);
        }
    };
    try {
        await page.goto(config.manager);
        // 編集画面のフォームを、欄の値を変えて送る
        const save = (url, changes) => page.evaluate(async ([url, changes]) => {
            const html = await (await fetch(url)).text();
            const form = new DOMParser().parseFromString(html, 'text/html').querySelector('form[name="mutate"]');
            const data = new FormData(form);
            for (const [name, value] of Object.entries(changes)) {
                data.set(name, value);
            }
            const res = await fetch('index.php', { method: 'POST', body: data, headers: { 'X-CSRF-Token': document.querySelector('meta[name="csrf-token"]').content } });
            return { url: res.url, html: await res.text() };
        }, [url, changes]);
        const history = id => sql(`SELECT GROUP_CONCAT(CONCAT(source, ':', createdby) ORDER BY id) FROM ${t('site_revisions')} WHERE type='document' AND target_id=${id}`);
        const user = sql(`SELECT id FROM ${t('manager_users')} WHERE username='${config.adminUser}'`);

        await save('index.php?a=4', { pagetitle: 'smoke revision', ta: 'body', after_save: 'stay' });
        const id = Number(sql(`SELECT COALESCE(MAX(id), 0) FROM ${t('site_content')} WHERE pagetitle='smoke revision'`));
        created.push(id);
        check('変更履歴: 新規作成で 1 件残り、変更者はログイン中の利用者', id > 0 && history(id) === `create:${user}`, history(id));
        const edit = changes => save(`index.php?a=27&id=${id}`, { after_save: 'stay', ...changes });
        await edit({ pagetitle: 'smoke revision 2' });
        await edit({});
        check('変更履歴: 編集画面の保存で 1 件増え、変えずに保存しても増えない', history(id) === `create:${user},edit:${user}`, history(id));

        sql(`CREATE TRIGGER smoke_revision_reject BEFORE INSERT ON ${t('site_revisions')} FOR EACH ROW SIGNAL SQLSTATE '45000' SET MESSAGE_TEXT='smoke reject'`);
        const failed = await edit({ pagetitle: 'smoke revision 3' });
        const title = sql(`SELECT pagetitle FROM ${t('site_content')} WHERE id=${id}`);
        check('変更履歴: 残せなくても保存は成功し、次の画面で知らせる', title === 'smoke revision 3' && failed.html.includes('変更履歴を残せませんでした'), JSON.stringify({ title, url: failed.url }));

        sql('DROP TRIGGER smoke_revision_reject');
        await checkScreen(browser, page, check, id, edit);
    } finally {
        drop();
        await refreshCache(page);
        await page.context().close();
    }
}

// 一覧と比較の画面（a=153）
async function checkScreen(browser, page, check, id, edit) {
    const template = sql(`SELECT template FROM ${t('site_content')} WHERE id=${id}`);
    const tvs = ['smokeRevOpen', 'smokeRevSecret'].map(name => {
        sql(`INSERT INTO ${t('site_tmplvars')} (name, type, caption, description, default_text, display) VALUES ('${name}', 'text', '${name}Caption', '', '', '')`);
        const tv = Number(sql(`SELECT id FROM ${t('site_tmplvars')} WHERE name='${name}'`));
        sql(`INSERT INTO ${t('site_tmplvar_templates')} (tmplvarid, templateid) VALUES (${tv}, ${template})`);
        return tv;
    });
    const udperms = sql(`SELECT setting_value FROM ${t('system_settings')} WHERE setting_name='use_udperms'`);
    const setUdperms = value => sql(`REPLACE INTO ${t('system_settings')} (setting_name, setting_value) VALUES ('use_udperms', '${value}')`);
    const screen = `${config.manager}index.php?a=153&id=${id}`;
    const userId = 99902;
    let editor;
    try {
        await edit({ pagetitle: 'smoke revision 4', ta: '<p>受付は月曜日です。</p>' });
        await edit({
            ta: '<p>受付は火曜日です。</p><script>window.smokeRevisionRan = 1</script><img src="x" onerror="window.smokeRevisionRan = 1">[[smokeNoSnippet]][*pagetitle*]</script>',
            [`tv${tvs[0]}`]: 'smokeOpenValue',
            [`tv${tvs[1]}`]: 'smokeSecretValue',
        });
        const count = () => sql(`SELECT COUNT(*) FROM ${t('site_revisions')} WHERE type='document' AND target_id=${id}`);
        const latest = sql(`SELECT MAX(id) FROM ${t('site_revisions')} WHERE type='document' AND target_id=${id}`);

        await page.goto(`${config.manager}index.php?a=27&id=${id}`);
        await page.click('#revisions a');
        await page.waitForSelector('[data-table="document-revisions"]');
        const list = await page.textContent('[data-table="document-revisions"]');
        check('変更履歴の画面: 編集画面のボタンから開き、変わった項目と「今の内容」が出る',
            list.includes('smokeRevSecretCaption') && list.includes('本文') && await page.locator('.revision-current').count() === 1, list.replace(/\s+/g, ' ').slice(0, 200));

        const texts = () => page.$$eval('.revision-item', els => Object.fromEntries(els.map(el => [el.dataset.key, el.querySelector('.revision-text').textContent])));
        await page.goto(`${screen}&rev=${latest}`);
        await page.waitForSelector('.revision-item');
        const plain = await texts();
        const marks = await page.$$eval('.revision-item[data-key="content"] :is(ins, del)', els => els.map(el => el.localName + ':' + el.textContent));
        check('変更履歴の画面: 日本語の文章は、変わったところだけに印が付く',
            marks.includes('del:月') && marks.includes('ins:火') && plain.content.includes('[[smokeNoSnippet]][*pagetitle*]'), JSON.stringify(marks));
        await page.check('.revision-item[data-key="content"] .revision-markup input');
        const markup = await texts();
        check('変更履歴の画面: 本文のスクリプトとタグを、実行も展開もせずに文字で出す',
            markup.content.includes('<script>window.smokeRevisionRan = 1</script>') && markup.content.includes('[*pagetitle*]</script>')
            && await page.evaluate(() => window.smokeRevisionRan === undefined && !document.querySelector('#revisionDiff :is(script, img)')), markup.content);

        await page.setViewportSize({ width: 375, height: 800 });
        const narrow = [];
        for (const url of [screen, `${screen}&rev=${latest}`]) {
            await page.goto(url);
            await page.waitForSelector('.revision-item, [data-table="document-revisions"]');
            narrow.push(await page.evaluate(() => Math.max(document.documentElement.scrollWidth, document.getElementById('mainPane').scrollWidth)));
        }
        check('変更履歴の画面: 幅 375px で横にはみ出さない', narrow.every(width => width <= 375), narrow.join(','));

        const before = count();
        sql(`UPDATE ${t('site_content')} SET longtitle='smoke outside' WHERE id=${id}`);
        await page.goto(screen);
        const unrecorded = await page.textContent('#mainPane');
        check('変更履歴の画面: 記録していない今の内容があることを示し、開いただけでは記録しない',
            unrecorded.includes('今の内容は、まだ履歴に入っていません') && count() === before);

        // 変えられない TV
        sql(`INSERT INTO ${t('site_tmplvar_access')} (tmplvarid, documentgroup) VALUES (${tvs[1]}, 99901)`);
        sql(`INSERT INTO ${t('manager_users')} (id, username, password) VALUES (${userId}, 'smoke-revision', '${passwordHash(config.adminPassword)}');
            INSERT INTO ${t('user_attributes')} (internalKey, fullname, role, email) VALUES (${userId}, 'smoke revision', ${userId}, 'smoke-revision@example.com');
            INSERT INTO ${t('user_roles')} (id, name, description, frames, home, view_document, view_unpublished) VALUES (${userId}, 'smoke revision', '', 1, 1, 1, 1)`);
        setUdperms(1);
        await refreshCache(page);
        editor = await login(browser, 'smoke-revision', config.adminPassword);
        const read = url => editor.evaluate(async url => (await fetch(url)).text(), url);
        await editor.goto(config.manager);
        const seen = [await read(screen), await read(`${screen}&rev=${latest}&with=previous`)];
        check('変更履歴の画面: 変えられない TV は、名前も値も出さない',
            seen[0].includes('smokeRevOpenCaption') && seen[1].includes('smokeOpenValue') && !/smokeRevSecret|smokeSecretValue/.test(seen.join('')));
        sql(`UPDATE ${t('site_content')} SET privatemgr=1 WHERE id=${id}`);
        const denied = [await read(screen), await read(`${screen}&rev=${latest}`)];
        check('変更履歴の画面: 開けない文書の履歴は断る', denied.every(html => !/document-revisions|revisionDiff|smokeOpenValue/.test(html)));
        sql(`UPDATE ${t('site_content')} SET privatemgr=0 WHERE id=${id}`);
        sql(`DELETE FROM ${t('site_tmplvars')} WHERE id=${tvs[0]}`);
        const deleted = await page.evaluate(async url => (await fetch(url)).text(), `${screen}&rev=${latest}&with=previous`);
        check('変更履歴の画面: 削除されたテンプレート変数は、変わったことだけを示す',
            deleted.includes('削除されたテンプレート変数の値も') && !deleted.includes('smokeOpenValue'));
        const other = await page.evaluate(async url => (await fetch(url)).text(), `${config.manager}index.php?a=153&id=1&rev=${latest}`);
        check('変更履歴の画面: ほかの文書の履歴の ID では開かない', !/revisionDiff|smokeOpenValue/.test(other));
    } finally {
        if (editor) {
            await editor.context().close();
        }
        setUdperms(udperms || 0);
        sql(`DELETE FROM ${t('manager_users')} WHERE id=${userId}; DELETE FROM ${t('user_attributes')} WHERE internalKey=${userId}; DELETE FROM ${t('user_roles')} WHERE id=${userId}`);
        for (const tv of tvs) {
            sql(`DELETE FROM ${t('site_tmplvars')} WHERE id=${tv}; DELETE FROM ${t('site_tmplvar_templates')} WHERE tmplvarid=${tv}; DELETE FROM ${t('site_tmplvar_access')} WHERE tmplvarid=${tv}`);
        }
        await page.setViewportSize({ width: 1280, height: 900 });
    }
}

module.exports = { checkRevisions };

if (require.main === module) {
    (async () => {
        const { chromium } = require('playwright');
        const browser = await chromium.launch({ headless: true });
        let failed = 0;
        let total = 0;
        try {
            await checkRevisions(browser, (name, ok, detail = '') => {
                total++;
                failed += ok ? 0 : 1;
                console.log(`${ok ? 'PASS' : 'FAIL'} ${name}${detail ? ' -- ' + detail : ''}`);
            });
        } finally {
            await browser.close();
        }
        console.log(`\n${total - failed}/${total} PASS`);
        process.exit(failed ? 1 : 0);
    })().catch(e => {
        console.error('FAIL', e.message, e.stderr ? String(e.stderr) : '');
        process.exit(1);
    });
}
