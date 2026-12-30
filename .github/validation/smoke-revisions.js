// 変更履歴のスモーク。smoke.js から呼ばれる。これだけを流すとき:
//   NODE_PATH=<作業用>/node_modules node .github/validation/smoke-revisions.js
// 記録の規則は revision-regression.php（ここから呼ぶ）、管理画面からの保存で記録されることは、画面の操作と同じ要求を送って確かめる
const path = require('path');
const { execFileSync } = require('child_process');
const { config, sql, appExec, refreshCache, login } = require('./lib');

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
    } finally {
        drop();
        await refreshCache(page);
        await page.context().close();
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
