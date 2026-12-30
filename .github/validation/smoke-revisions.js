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

// 編集画面とリソース情報の「変更履歴」のタブ（中身は a=153）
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

        const editUrl = `${config.manager}index.php?a=27&id=${id}`;
        const openTab = async target => {
            await target.locator('.tab-row .tab', { hasText: '変更履歴' }).click();
            await target.waitForSelector('[data-table="document-revisions"]');
        };
        const compare = async index => {
            await page.locator('[data-revision-compare]').nth(index).click();
            await page.waitForSelector('.evo-dialog .revision-head');
        };
        const lock = () => sql(`SELECT CONCAT(action, ':', id) FROM ${t('active_users')} WHERE internalKey=1`);
        await page.goto(editUrl);
        const tab = await page.textContent('#tabRevisions .tab, .tab-row .tab:has-text("変更履歴")');
        await openTab(page);
        const list = await page.textContent('[data-table="document-revisions"]');
        check('変更履歴のタブ: 件数を出し、一覧に変わった項目と「今の内容」の行が出る',
            tab.trim() === `変更履歴 ${count()}` && list.includes('smokeRevSecretCaption') && list.includes('本文')
            && await page.locator('tr.is-current-revision .revision-current').count() === 1, tab + list.replace(/\s+/g, ' ').slice(0, 200));

        // 入力を残したまま比べる
        await page.evaluate(() => {
            const field = document.forms.mutate.elements.pagetitle;
            field.value = 'smoke typing';
            field.dispatchEvent(new Event('change', { bubbles: true }));
        });
        const texts = () => page.$$eval('.revision-item', els => Object.fromEntries(els.map(el => [el.dataset.key, el.querySelector('.revision-text').textContent])));
        await compare(0);
        const plain = await texts();
        const marks = await page.$$eval('.revision-item[data-key="content"] :is(ins, del)', els => els.map(el => el.localName + ':' + el.textContent));
        check('変更履歴の比較: 日本語の文章は、変わったところだけに印が付く',
            marks.includes('del:月') && marks.includes('ins:火') && plain.content.includes('[[smokeNoSnippet]][*pagetitle*]'), JSON.stringify(marks));
        const heading = await page.textContent('.evo-titlebar-title');
        const sides = await page.$$eval('.revision-legend', els => els.map(el => el.textContent));
        check('変更履歴の比較: 見出しにリソース名、色の見本に比べる 2 件の日時と変更者が出る',
            heading.includes('smoke revision 4') && sides.length === 2 && sides.every(side => /\d+:\d+:\d+.*admin）?$/.test(side)), JSON.stringify({ heading, sides }));
        await page.check('.revision-item[data-key="content"] .revision-markup input');
        const markup = await texts();
        check('変更履歴の比較: 本文のスクリプトとタグを、実行も展開もせずに文字で出す',
            markup.content.includes('<script>window.smokeRevisionRan = 1</script>') && markup.content.includes('[*pagetitle*]</script>')
            && await page.evaluate(() => window.smokeRevisionRan === undefined && !document.querySelector('.revision-compare :is(script, img)')), markup.content);
        const lines = await page.$$eval('.revision-item[data-key="content"] .revision-line', els => els.map(el => [el.localName, el.textContent, [...el.querySelectorAll('mark')].map(mark => mark.textContent).join('|')]));
        check('変更履歴の比較: HTML は変わった行を削除・追加の順に並べ、変わった語に印を付ける',
            lines.length === 2 && lines[0][0] === 'del' && lines[0][1] === '<p>受付は月曜日です。</p>' && lines[1][0] === 'ins' && lines[1][1].startsWith('<p>受付は火曜日です。</p>')
            && lines[0][2] === '月' && lines[1][2].startsWith('火|<script>'), JSON.stringify(lines));
        await page.click('.evo-dialog-ok');
        await compare(1);
        const unsaved = await page.textContent('.revision-compare');
        await page.keyboard.press('Escape');
        const kept = await page.evaluate(() => [document.forms.mutate.elements.pagetitle.value, window.documentDirty, !document.querySelector('.evo-dialog')]);
        check('変更履歴の比較: 開いて閉じても、入力中の内容・未保存の印・編集中の印が残る',
            unsaved.includes('保存していない編集内容は') && kept[0] === 'smoke typing' && kept[1] === true && kept[2] && lock() === `27:${id}`, JSON.stringify({ kept, lock: lock() }));
        await page.evaluate(() => { window.documentDirty = false; });

        await page.setViewportSize({ width: 375, height: 800 });
        await page.goto(editUrl);
        // 狭い幅では、タブがメニューになることがある
        await page.evaluate(() => document.getElementById('tabRevisions').tabPage.tab.click());
        await page.waitForSelector('[data-table="document-revisions"]');
        const width = () => page.evaluate(() => Math.max(document.documentElement.scrollWidth, document.getElementById('mainPane').scrollWidth,
            ...[...document.querySelectorAll('.evo-dialog-message')].map(el => el.scrollWidth - el.clientWidth + document.documentElement.clientWidth)));
        const narrow = [await width()];
        await compare(1);
        narrow.push(await width());
        check('変更履歴のタブ: 幅 375px で、一覧も比較も横にはみ出さない', narrow.every(value => value <= 375), narrow.join(','));
        await page.keyboard.press('Escape');
        await page.setViewportSize({ width: 1280, height: 900 });

        await page.goto(`${config.manager}index.php?a=3&id=${id}`);
        await openTab(page);
        await compare(0);
        check('変更履歴のタブ: リソース情報でも、一覧と比較が開く', await page.locator('.revision-item').count() > 0);
        await page.keyboard.press('Escape');

        await edit({ ta: '' });
        const emptied = await page.evaluate(async url => (await fetch(url)).text(), screen);
        check('変更履歴の一覧: 本文が消えると、減った文字数が出る', /本文（-\d+ 文字）/.test(emptied));

        const before = count();
        sql(`UPDATE ${t('site_content')} SET longtitle='smoke outside' WHERE id=${id}`);
        const own = url => page.evaluate(async url => (await fetch(url)).text(), url);
        const unrecorded = await own(screen);
        check('変更履歴の一覧: 記録していない今の内容の行を先頭に出し、開いただけでは記録しない',
            /is-current-revision.*?未記録.*?長いタイトル/s.test(unrecorded) && count() === before);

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
        const seen = [await read(screen), await read(`${screen}&rev=${latest}&with=previous`), await read(`${config.manager}index.php?a=27&id=${id}`)];
        check('変更履歴の権限: 変えられない TV は、名前も値も出さない',
            seen[0].includes('smokeRevOpenCaption') && seen[1].includes('smokeOpenValue') && !/smokeRevSecret|smokeSecretValue/.test(seen.join('')));
        sql(`UPDATE ${t('site_content')} SET privatemgr=1 WHERE id=${id}`);
        const denied = [await read(screen), await read(`${screen}&rev=${latest}`)];
        check('変更履歴の権限: 開けない文書の履歴は断る', denied.every(html => !/document-revisions|"items"|smokeOpenValue/.test(html)));
        sql(`UPDATE ${t('site_content')} SET privatemgr=0 WHERE id=${id}`);
        sql(`DELETE FROM ${t('site_tmplvars')} WHERE id=${tvs[0]}`);
        const deleted = await own(`${screen}&rev=${latest}&with=previous`);
        check('変更履歴の権限: 削除されたテンプレート変数は、変わったことだけを示す',
            deleted.includes('"hasDeletedTmplvar":true') && !deleted.includes('smokeOpenValue'));
        const other = await own(`${config.manager}index.php?a=153&id=1&rev=${latest}`);
        check('変更履歴の権限: ほかの文書の履歴の ID では開かない', !/"items"|smokeOpenValue/.test(other));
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
