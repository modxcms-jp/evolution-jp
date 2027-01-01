// 条件分岐タグの条件の値のスモーク。smoke.js から呼ばれる。これだけを流すとき:
//   node .claude/skills/adaptive-validation-runner/scripts/smoke-condition.js
// 電話番号や日付のように、数と記号だけで式として計算できない条件でも、ページが 500 にならないこと（#2704）を確かめる
const { config, sql } = require('./lib');

const content = config.tablePrefix + 'site_content';
const ID = 99961;
// 条件 => 期待（T: 真、F: 偽）。計算できるものの結果は変えない
const CONDITIONS = { '090-1234-5678': 'T', '2027-08-01': 'T', '1+': 'T', '5%0': 'T', '1+1': 'T', '1-1': 'F', '0': 'F', abc: 'T', '': 'F' };

async function checkCondition(check) {
    const clear = () => sql(`DELETE FROM ${content} WHERE id=${ID}`);
    const results = {};
    try {
        for (const condition of Object.keys(CONDITIONS)) {
            clear();
            // 値は項目に入れ、条件からはタグで読む。文書のキャッシュは使わない
            sql(`INSERT INTO ${content} (id, type, contentType, pagetitle, longtitle, published, template, cacheable, content)
                VALUES (${ID}, 'document', 'text/html', 'smoke condition', '${condition}', 1, 0, 0, 'result:<@IF:[*longtitle*]>T<@ELSE>F<@ENDIF>:end')`);
            const res = await fetch(`${config.base}/index.php?id=${ID}`, { headers: { 'Accept-Language': 'ja' } });
            results[condition] = ((await res.text()).match(/result:([TF]):end/) || [0, res.status])[1];
        }
    } finally {
        clear();
    }
    check('条件分岐タグ: 式として計算できない条件は真になり、ページは 500 にならない',
        JSON.stringify(results) === JSON.stringify(CONDITIONS), JSON.stringify(results));
}

module.exports = { checkCondition };

if (require.main === module) {
    let failed = 0;
    checkCondition((name, ok, detail = '') => {
        failed += ok ? 0 : 1;
        console.log(`${ok ? 'PASS' : 'FAIL'} ${name}${detail ? ' -- ' + detail : ''}`);
    }).then(() => process.exit(failed ? 1 : 0));
}
