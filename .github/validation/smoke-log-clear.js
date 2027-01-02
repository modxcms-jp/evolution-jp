// 管理操作ログを消す前に確かめることのスモーク（#2765）。smoke.js から呼ばれる。これだけを流すとき:
//   NODE_PATH=<作業用>/node_modules node .github/validation/smoke-log-clear.js
const { config, sql, login } = require('./lib');

const MARK = 99876;

async function checkLogClear(browser, check) {
    const table = `${config.tablePrefix}manager_log`;
    const mark = () => sql(`SET SESSION sql_mode='';INSERT INTO ${table} (itemid, message) VALUES('${MARK}', 'smoke')`);
    const marked = () => sql(`SELECT COUNT(*) FROM ${table} WHERE itemid='${MARK}'`) !== '0';
    const page = await login(browser);
    const screens = {
        '管理操作ログ': 'index.php?a=13&log_submit=1',
        'バックアップ': 'index.php?a=93',
    };
    try {
        for (const [name, url] of Object.entries(screens)) {
            mark();
            const results = [];
            for (const button of ['キャンセル', 'OK']) {
                await page.goto(`${config.manager}${url}`);
                await page.locator(`#mainPane a[data-evo-post][href*="truncate=${table}"]`).click();
                const answer = page.locator('dialog[open] button', { hasText: new RegExp(`^${button}$`) });
                const asked = await answer.waitFor({ timeout: 5000 }).then(() => true, () => false);
                if (asked) {
                    await Promise.all([
                        button === 'OK' ? page.waitForResponse(r => r.url().includes('a=54')) : null,
                        answer.click(),
                    ]);
                }
                await page.waitForLoadState('networkidle');
                results.push([asked, marked()]);
            }
            check(`${name}: ログをすべて消す前に確かめ、キャンセルでは消さず、OK で消す`,
                JSON.stringify(results) === '[[true,true],[true,false]]', JSON.stringify(results));
        }
    } finally {
        sql(`DELETE FROM ${table} WHERE itemid='${MARK}'`);
        await page.context().close();
    }
}

module.exports = { checkLogClear };

if (require.main === module) {
    (async () => {
        const { chromium } = require('playwright');
        const browser = await chromium.launch();
        let failed = 0;
        await checkLogClear(browser, (name, ok, detail = '') => {
            failed += ok ? 0 : 1;
            console.log(`${ok ? 'PASS' : 'FAIL'} ${name}${ok ? '' : ` -- ${detail}`}`);
        });
        await browser.close();
        process.exit(failed ? 1 : 0);
    })().catch(error => { console.error(error); process.exit(1); });
}
