// ManagerManager のルールが新規リソースの画面に効くかのスモーク。smoke.js から呼ばれる。これだけを流すとき:
//   NODE_PATH=<作業用>/node_modules node .github/validation/smoke-managermanager.js
// mm_default() で公開日の値を省略すると今の日時、指定するとその値が入ることを確かめる（#2629）
const { config, sql, appExec, login, waitForIdle } = require('./lib');

const chunks = config.tablePrefix + 'site_htmlsnippets';
const setRules = hex => {
    sql(`UPDATE ${chunks} SET snippet=UNHEX('${hex}') WHERE name='mm_rules'`);
    appExec(['php', 'evo.php', 'cache:clear']);
};
// サイトのタイムゾーンと日付の書式での、今の日時
const now = () => appExec(['php', '-r', 'define("EVO_CLI", true); define("MODX_API_MODE", true); require "manager/includes/cli/bootstrap.php"; echo evo()->toDateFormat(time());']).trim();

async function checkManagerManager(browser, check) {
    const original = sql(`SELECT HEX(snippet) FROM ${chunks} WHERE name='mm_rules'`);
    const page = await login(browser);
    try {
        setRules(Buffer.from("mm_default('pub_date');\nmm_default('unpub_date', '2037/01/02 03:04:05');\n").toString('hex'));
        const before = now();
        await page.goto(config.manager + 'index.php?a=4');
        await waitForIdle(page);
        const after = now();
        const dates = await page.evaluate(() => ['pub_date', 'unpub_date'].map(name => document.querySelector(`input[name=${name}]`).value));
        check('ManagerManager: mm_default で値を省略した公開日に、今の日時が入る', before <= dates[0] && dates[0] <= after, `${before} <= ${dates[0]} <= ${after}`);
        check('ManagerManager: mm_default で指定した日時は、そのまま入る', dates[1] === '2037/01/02 03:04:05', dates[1]);
    } finally {
        setRules(original);
        await page.context().close();
    }
}

module.exports = { checkManagerManager };

if (require.main === module) {
    const { chromium } = require('playwright');
    (async () => {
        const browser = await chromium.launch();
        let failed = 0;
        try {
            await checkManagerManager(browser, (label, ok, detail = '') => {
                console.log(`${ok ? 'PASS' : 'FAIL'} ${label}${ok ? '' : ` (${detail})`}`);
                failed += ok ? 0 : 1;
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
