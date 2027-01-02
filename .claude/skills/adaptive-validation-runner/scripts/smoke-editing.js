// 編集中の印と、準備が終わる前のクリックのスモーク。smoke.js から呼ばれる。これだけを流すとき:
//   NODE_PATH=<作業用>/node_modules node .claude/skills/adaptive-validation-runner/scripts/smoke-editing.js
// 編集中で断られた人を「編集中」に数えないこと（#2642）、画面の準備が終わる前に押したボタンが捨てられないこと（#2429）を確かめる
const { config, sql, sleep, login } = require('./lib');

const contentTable = config.tablePrefix + 'site_content';
const activeTable = config.tablePrefix + 'active_users';
const DOCS = '99961,99962,99963';
const OTHER = 99990;

async function checkEditing(browser, check) {
    const cleanUp = () => sql(`DELETE FROM ${contentTable} WHERE id IN (${DOCS}); DELETE FROM ${activeTable} WHERE internalKey=${OTHER}`);
    cleanUp();
    const page = await login(browser);
    try {
        sql(`INSERT INTO ${contentTable} (id, type, contentType, pagetitle, parent, isfolder, menuindex, published, createdon, editedon, editedby, template, alias, content) VALUES
            (99961, 'document', 'text/html', 'smoke editing', 0, 0, 95, 1, 1000, 1000, 1, 0, 'smoke-editing', ''),
            (99962, 'document', 'text/html', 'smoke locked', 0, 0, 96, 1, 1000, 1000, 1, 0, 'smoke-locked', ''),
            (99963, 'document', 'text/html', 'smoke folder', 0, 1, 97, 1, 1000, 1000, 1, 0, 'smoke-folder', '')`);
        const userId = sql(`SELECT id FROM ${config.tablePrefix}manager_users WHERE username='${config.adminUser}'`);
        const mark = () => sql(`SELECT CONCAT(action, ':', id) FROM ${activeTable} WHERE internalKey=${userId}`);
        const openEdit = id => page.evaluate(async id => (await fetch('index.php?a=27&id=' + id)).text(), id);

        await openEdit(99961);
        const opened = mark();
        sql(`REPLACE INTO ${activeTable} (internalKey, username, lasthit, id, action, ip) VALUES (${OTHER}, 'smoke-other', UNIX_TIMESTAMP(), 99962, '27', '')`);
        const refused = (await openEdit(99962)).includes('smoke-other');
        const kept = mark();
        sql(`DELETE FROM ${activeTable} WHERE internalKey=${userId}`);
        const refusedAgain = (await openEdit(99962)).includes('smoke-other');
        const none = mark();
        check('編集中のリソースを開こうとして断られても、断られた人の編集中の印は開く前のまま（無ければ無いまま）',
            opened === '27:99961' && refused && kept === opened && refusedAgain && none === '', JSON.stringify({ opened, refused, kept, refusedAgain, none }));

        // Playwright の click() は、要素がクリックを受け付けるまで待つ
        await page.goto(config.manager + 'index.php?a=2');
        await page.waitForLoadState('networkidle').catch(() => {});
        await page.route(/\/move-document\.js/, async route => {
            await sleep(1500);
            await route.continue();
        });
        await page.evaluate(() => EvoShell.navigate('index.php?a=51&id=99961'));
        await page.waitForSelector('#mainPane [data-move-form]', { state: 'attached', timeout: 15000 });
        const pending = await page.evaluate(() => {
            document.querySelector('[data-move-form]').elements.new_parent.value = '99963';
            return document.getElementById('mainPane').classList.contains('evo-pane-pending');
        });
        await page.locator('#mainPane [data-move-action="save"]').click();
        const parent = () => sql(`SELECT parent FROM ${contentTable} WHERE id=99961`);
        for (let n = 0; n < 40 && parent() === '0'; n++) {
            await sleep(250);
        }
        check('画面のスクリプトの読み込みが遅くても、準備が終わる前に押した「保存」が捨てられない（リソースの移動）',
            pending && parent() === '99963', JSON.stringify({ pending, parent: parent() }));
    } finally {
        await page.context().close();
        cleanUp();
    }
}

module.exports = { checkEditing };

if (require.main === module) {
    (async () => {
        const browser = await require('playwright').chromium.launch();
        let failed = 0;
        try {
            await checkEditing(browser, (name, ok, detail = '') => {
                failed += ok ? 0 : 1;
                console.log(`${ok ? 'PASS' : 'FAIL'} ${name}${ok ? '' : ` (${detail})`}`);
            });
        } finally {
            await browser.close();
        }
        process.exit(failed ? 1 : 0);
    })().catch(e => {
        console.error('FAIL', e.message);
        process.exit(1);
    });
}
