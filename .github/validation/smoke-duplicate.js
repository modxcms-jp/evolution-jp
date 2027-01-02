// 要素と文書の複製で付く名前のスモーク（#2737）。smoke.js から呼ばれる。これだけを流すとき:
//   NODE_PATH=<作業用>/node_modules node .github/validation/smoke-duplicate.js
const { config, sql, login } = require('./lib');

const PREFIX = 'コピー - ';
// 既定値の無い列（本文など）を省いて行を作る
const LOOSE = "SET SESSION sql_mode='';";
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
            const own = `${column} LIKE '%smoke_dup%' OR ${column} LIKE '%複複複%'`;
            const copies = id => sql(`SELECT ${column} FROM ${table} WHERE id>${id} ORDER BY id`).split('\n');
            try {
                sql(`${LOOSE}INSERT INTO ${table} (${column}${type === 'plugin' ? ',disabled' : ''}) VALUES ('smoke_dup'${type === 'plugin' ? ',1' : ''})`);
                let id = sql(`SELECT MAX(id) FROM ${table}`);
                await duplicate(action, id);
                await duplicate(action, id);
                const short = copies(id);
                sql(`${LOOSE}INSERT INTO ${table} (${column}${type === 'plugin' ? ',disabled' : ''}) VALUES ('${long}'${type === 'plugin' ? ',1' : ''})`);
                id = sql(`SELECT MAX(id) FROM ${table}`);
                await duplicate(action, id);
                await duplicate(action, id);
                seen[type] = [...short, ...copies(id)];
            } finally {
                sql(`DELETE FROM ${table} WHERE ${own}`);
            }
        }
        const want = [
            `${PREFIX}smoke_dup`, `${PREFIX}smoke_dup (2)`,
            PREFIX + '複'.repeat(50 - PREFIX.length), `${PREFIX}${'複'.repeat(50 - PREFIX.length - 4)} (2)`,
        ];
        check('複製: 要素の名前は、同じ名前があれば番号が付き、長ければ列の長さに収まる',
            Object.values(seen).every(names => JSON.stringify(names) === JSON.stringify(want)), JSON.stringify(seen));

        sql(`${LOOSE}INSERT INTO ${content} (pagetitle,alias,published,template) VALUES ('${title}','smoke-dup',0,1)`);
        const id = sql(`SELECT MAX(id) FROM ${content}`);
        await duplicate(94, id);
        const copied = sql(`SELECT pagetitle FROM ${content} WHERE id>${id}`);
        check('複製: 題名が上限の長さの文書も複製でき、題名は列の長さに収まる',
            copied === PREFIX + '題'.repeat(255 - PREFIX.length), copied.slice(0, 40));
    } finally {
        sql(`DELETE FROM ${content} WHERE pagetitle LIKE '%題題題題%'`);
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
