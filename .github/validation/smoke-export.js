// HTML エクスポートの画面で、範囲の ID の指定を確かめるスモーク（#2745）。smoke.js から呼ばれる。これだけを流すとき:
//   NODE_PATH=<作業用>/node_modules node .github/validation/smoke-export.js
const { config, sql, login, waitForIdle } = require('./lib');

const INVALID = 'リソースのIDを読み取れないため';

async function checkExport(browser, check) {
    const settings = `${config.tablePrefix}system_settings`;
    const friendly = sql(`SELECT setting_value FROM ${settings} WHERE setting_name='friendly_urls'`);
    if (friendly !== '1') {
        throw new Error('フレンドリー URL が有効な環境で流してください');
    }
    const page = await login(browser);
    // 指定して開始し、終わったか断られたときの案内と、ジョブが処理した件数・開始ボタンの有無を返す
    const run = async (target, ids) => {
        await page.goto(`${config.manager}index.php?a=83`);
        await waitForIdle(page);
        await page.check(`#exportFrm [name="target"][value="${target}"]`);
        if (ids !== null) {
            await page.fill(`#exportFrm [name="${target}"]`, ids);
        }
        await page.click('#exportStart');
        await page.waitForFunction(() => {
            const notice = document.querySelector('#exportNotice');
            return !notice.hidden && /完了しました|読み取れない/.test(notice.textContent);
        }, null, { timeout: 60000 });
        const notice = await page.innerText('#exportNotice');
        const job = await page.evaluate(async () => (await Evo.post('index.php?a=308', { op: 'status' })).json());
        return { notice, total: job.total, ready: await page.isVisible('#exportStart') };
    };
    try {
        const all = await run('all', null);
        const allow = await run('allow_ids', ' 1, 2 ');
        const ignore = await run('ignore_ids', '1,2');
        check('HTML エクスポート: カンマ区切りの ID で、出力する・除外するリソースを選べる',
            all.total > 2 && allow.total === 2 && ignore.total === all.total - 2, JSON.stringify({ all, allow, ignore }));

        const refused = {};
        for (const [target, ids] of [['allow_ids', ''], ['ignore_ids', ''], ['ignore_ids', '1 2'], ['allow_ids', '１、２'], ['allow_ids', 'abc']]) {
            refused[`${target}=${ids}`] = await run(target, ids);
        }
        check('HTML エクスポート: 読み取れない ID では始めず、前回の出力を残して知らせる',
            Object.values(refused).every(r => r.notice.includes(INVALID) && r.total === ignore.total && r.ready), JSON.stringify(refused));
    } finally {
        await page.context().close();
    }
}

module.exports = { checkExport };

if (require.main === module) {
    (async () => {
        const { chromium } = require('playwright');
        const browser = await chromium.launch();
        let failed = 0;
        await checkExport(browser, (name, ok, detail = '') => {
            failed += ok ? 0 : 1;
            console.log(`${ok ? 'PASS' : 'FAIL'} ${name}${ok ? '' : ` -- ${detail}`}`);
        });
        await browser.close();
        process.exit(failed ? 1 : 0);
    })().catch(error => { console.error(error); process.exit(1); });
}
