// 存在しない ID の編集画面を開いたときの知らせのスモーク（#2694）。smoke.js から呼ばれる。これだけを流すとき:
//   NODE_PATH=<作業用>/node_modules node .github/validation/smoke-missing-row.js
const { config, sql, login, waitForIdle } = require('./lib');

const MISSING = 99999999;
const NOT_FOUND = 'データベースから該当するデータが見つかりません。';
const DENIED = 'この操作をする権限がありません。';
// 表示・編集の画面のアクション番号
const DOCUMENTS = [3, 27];
const OTHERS = [12, 16, 22, 35, 78, 88, 102, 108, 301];

async function messages(page, actions) {
    const seen = {};
    for (const a of actions) {
        await page.goto(`${config.manager}index.php?a=${a}&id=${MISSING}`);
        const dialog = page.locator('dialog.evo-dialog[open]');
        await dialog.waitFor({ timeout: 5000 }).catch(() => {});
        seen[a] = await dialog.count() ? await dialog.innerText() : `(ダイアログなし) ${(await page.locator('body').innerText()).slice(0, 80)}`;
        await waitForIdle(page);
    }
    return seen;
}

async function checkMissingRow(browser, check) {
    const roles = `${config.tablePrefix}user_roles`;
    const attributes = `${config.tablePrefix}user_attributes`;
    const admin = `internalKey=(SELECT id FROM ${config.tablePrefix}manager_users WHERE username='${config.adminUser}')`;
    const roleId = sql(`SELECT role FROM ${attributes} WHERE ${admin}`);
    const before = sql(`SELECT view_unpublished FROM ${roles} WHERE id=${roleId}`);
    try {
        let page = await login(browser);
        const all = await messages(page, [...DOCUMENTS, ...OTHERS]);
        check('存在しない ID の編集画面: 見つからないことを知らせる',
            Object.values(all).every(text => text.includes(NOT_FOUND)), JSON.stringify(all));
        await page.context().close();

        // 権限はログインのときにセッションへ入るので、入り直す
        sql(`UPDATE ${roles} SET view_unpublished=0 WHERE id=${roleId}`);
        page = await login(browser);
        const limited = await messages(page, DOCUMENTS);
        check('存在しない ID のリソース: 未公開のリソースを開けないユーザーには、開けないリソースと同じ知らせにする',
            Object.values(limited).every(text => text.includes(DENIED)), JSON.stringify(limited));
        await page.context().close();
    } finally {
        sql(`UPDATE ${roles} SET view_unpublished=${before} WHERE id=${roleId}`);
    }
}

module.exports = { checkMissingRow };

if (require.main === module) {
    (async () => {
        const browser = await require('playwright').chromium.launch();
        let failed = 0;
        try {
            await checkMissingRow(browser, (name, ok, detail = '') => {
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
