// ManagerManager のルールが新規リソースの画面に効くかのスモーク。smoke.js から呼ばれる。これだけを流すとき:
//   NODE_PATH=<作業用>/node_modules node .github/validation/smoke-managermanager.js
// mm_default() で公開日の値を省略すると今の日時、指定するとその値が入り、
// 開き直した画面の入力は置き換えないことを確かめる（#2629）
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

        // テンプレートを切り替えると、入力した値を重ねて画面を開き直す
        const switchTemplate = async pubDate => {
            await Promise.all([
                page.waitForResponse(res => res.request().method() === 'POST' && /index\.php/.test(res.url()), { timeout: 15000 }),
                page.evaluate(pubDate => {
                    const form = document.querySelector('form[name="mutate"]');
                    form.pagetitle.value = 'smoke mm_default';
                    if (pubDate !== null) {
                        form.pub_date.value = pubDate;
                    }
                    form.template.value = Array.from(form.template.options, option => option.value).find(value => value !== form.template.value);
                    form.template.dispatchEvent(new Event('change', { bubbles: true }));
                }, pubDate),
            ]);
            await waitForIdle(page);
            return page.evaluate(() => ['pagetitle', 'pub_date'].map(name => document.querySelector(`form[name="mutate"] [name=${name}]`).value).join());
        };
        const reserved = await switchTemplate('2036/02/03 04:05:06');
        check('ManagerManager: テンプレートを切り替えても、入力した公開日を今の日時に置き換えない', reserved === 'smoke mm_default,2036/02/03 04:05:06', reserved);
        const cleared = [await switchTemplate(''), await switchTemplate(null)];
        check('ManagerManager: 消した公開日は、テンプレートを続けて切り替えても空のまま', cleared.every(value => value === 'smoke mm_default,'), cleared.join(' / '));

        // 今のテンプレートには当たらず、切り替えた先のテンプレートだけに当たるルール
        await page.goto(config.manager + 'index.php?a=4');
        await waitForIdle(page);
        const target = await page.evaluate(() => {
            const select = document.querySelector('form[name="mutate"] [name=template]');
            return Array.from(select.options, option => option.value).find(value => value !== select.value);
        });
        setRules(Buffer.from(`mm_default('pub_date', '', '', '${target}');\n`).toString('hex'));
        await page.goto(config.manager + 'index.php?a=4');
        await waitForIdle(page);
        const untouched = await page.inputValue('form[name="mutate"] [name=pub_date]');
        const applied = await switchTemplate(null);
        check('ManagerManager: 切り替えた先のテンプレートのルールで、公開日が入る', untouched === '' && /,\d{4}\/\d\d\/\d\d /.test(applied), `${target}: ${untouched} → ${applied}`);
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
