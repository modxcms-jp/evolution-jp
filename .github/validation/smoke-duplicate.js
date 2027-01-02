// 要素と文書の複製で付く名前のスモーク（#2737）。smoke.js から呼ばれる。これだけを流すとき:
//   NODE_PATH=<作業用>/node_modules node .github/validation/smoke-duplicate.js
const { config, sql, login } = require('./lib');

const PREFIX = 'コピー - ';
// 既定値の無い列（本文など）を省いて行を作る
const LOOSE = "SET SESSION sql_mode='';";
// 日本語は 16 進で受け渡す（DB のイメージによって、クライアントの既定の文字コードが違う）
const text = value => `CONVERT(0x${Buffer.from(value).toString('hex')} USING utf8mb4)`;
const read = (column, from) => sql(`SELECT HEX(${column}) FROM ${from}`).split('\n').map(hex => Buffer.from(hex.trim(), 'hex').toString());
// 種類 => [表, 名前の列, 複製のアクション番号]
const ELEMENTS = {
    template: ['site_templates', 'templatename', 96],
    chunk: ['site_htmlsnippets', 'name', 97],
    snippet: ['site_snippets', 'name', 98],
    plugin: ['site_plugins', 'name', 105],
    module: ['site_modules', 'name', 111],
    tmplvar: ['site_tmplvars', 'name', 304],
};

async function checkDuplicate(browser, check) {
    const content = `${config.tablePrefix}site_content`;
    const lastDocument = sql(`SELECT MAX(id) FROM ${content}`);
    const long = '複'.repeat(50);
    const title = '題'.repeat(255);
    const page = await login(browser);
    const duplicate = (action, id) => page.evaluate(
        ([a, rowId]) => Evo.post(`index.php?a=${a}&id=${rowId}`, {}).then(() => '', error => String(error)), [action, id]
    );
    try {
        const seen = {};
        for (const [type, [name, column, action]] of Object.entries(ELEMENTS)) {
            const table = `${config.tablePrefix}${name}`;
            const last = sql(`SELECT COALESCE(MAX(id),0) FROM ${table}`);
            const copyTwice = async source => {
                sql(`${LOOSE}INSERT INTO ${table} (${column}${type === 'plugin' ? ',disabled' : ''}) VALUES (${text(source)}${type === 'plugin' ? ',1' : ''})`);
                const id = sql(`SELECT MAX(id) FROM ${table}`);
                await duplicate(action, id);
                await duplicate(action, id);
                return read(column, `${table} WHERE id>${id} ORDER BY id`);
            };
            try {
                seen[type] = [...await copyTwice('smoke_dup'), ...await copyTwice(long)];
            } finally {
                sql(`DELETE FROM ${table} WHERE id>${last}`);
            }
        }
        const want = [
            `${PREFIX}smoke_dup`, `${PREFIX}smoke_dup (2)`,
            PREFIX + '複'.repeat(50 - PREFIX.length), `${PREFIX}${'複'.repeat(50 - PREFIX.length - 4)} (2)`,
        ];
        check('複製: 要素の名前は、同じ名前があれば番号が付き、長ければ列の長さに収まる',
            Object.values(seen).every(names => JSON.stringify(names) === JSON.stringify(want)), JSON.stringify(seen));

        sql(`${LOOSE}INSERT INTO ${content} (pagetitle,alias,published,template) VALUES (${text(title)},'smoke-dup',0,1)`);
        const id = sql(`SELECT MAX(id) FROM ${content}`);
        await duplicate(94, id);
        const [copied] = read('pagetitle', `${content} WHERE id>${id}`);
        check('複製: 題名が上限の長さの文書も複製でき、題名は列の長さに収まる',
            copied === PREFIX + '題'.repeat(255 - PREFIX.length), copied.slice(0, 40));
    } finally {
        sql(`DELETE FROM ${content} WHERE id>${lastDocument}`);
        await page.context().close();
    }
}

module.exports = { checkDuplicate };

if (require.main === module) {
    (async () => {
        const { chromium } = require('playwright');
        const browser = await chromium.launch();
        let failed = 0;
        await checkDuplicate(browser, (name, ok, detail = '') => {
            failed += ok ? 0 : 1;
            console.log(`${ok ? 'PASS' : 'FAIL'} ${name}${ok ? '' : ` -- ${detail}`}`);
        });
        await browser.close();
        process.exit(failed ? 1 : 0);
    })().catch(error => { console.error(error); process.exit(1); });
}
