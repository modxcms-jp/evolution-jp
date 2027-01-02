// Doc Manager の TV の一括変更のスモーク（#2755）。smoke.js から呼ばれる。これだけを流すとき:
//   NODE_PATH=<作業用>/node_modules node .github/validation/smoke-docmanager.js
const { config, sql, login } = require('./lib');

const ID = 99871;
const OTHER_TV = ID + 1;
const DEFAULT_TV = ID + 2;
// 既定値の無い列を省いて行を作る
const LOOSE = "SET SESSION sql_mode='';";

async function checkDocManager(browser, check) {
    const t = name => `${config.tablePrefix}${name}`;
    const remove = () => sql(`DELETE FROM ${t('site_content')} WHERE id=${ID};`
        + `DELETE FROM ${t('site_templates')} WHERE id=${ID};`
        + `DELETE FROM ${t('site_tmplvars')} WHERE id IN(${ID},${OTHER_TV},${DEFAULT_TV});`
        + `DELETE FROM ${t('site_tmplvar_templates')} WHERE templateid=${ID};`
        + `DELETE FROM ${t('site_tmplvar_contentvalues')} WHERE contentid=${ID}`);
    const values = () => sql(`SELECT CONCAT(tmplvarid,'=',value) FROM ${t('site_tmplvar_contentvalues')} WHERE contentid=${ID} ORDER BY tmplvarid`);
    const moduleId = sql(`SELECT id FROM ${t('site_modules')} WHERE name='Doc Manager' LIMIT 1`);
    const page = await login(browser);
    const post = fields => page.evaluate(async ([id, body]) => {
        const token = document.querySelector('meta[name=csrf-token]').content;
        const response = await fetch(`index.php?a=112&id=${id}`, { method: 'POST', body: new URLSearchParams({ csrf_token: token, ...body }) });
        return response.text();
    }, [moduleId, fields]);
    const change = (tv, value) => post({
        tabAction: 'changeTV', pids: String(ID), template_id: String(ID), [`update_tv_${tv}`]: 'yes', [`tv${tv}`]: value,
    });
    remove();
    try {
        sql(`${LOOSE}INSERT INTO ${t('site_templates')} (id,templatename) VALUES (${ID},'smoke_docmanager');`
            + `INSERT INTO ${t('site_tmplvars')} (id,name,caption,type,default_text) VALUES (${ID},'smoke_dm','smoke_dm','text',''),(${OTHER_TV},'smoke_dm_other','smoke_dm_other','text',''),(${DEFAULT_TV},'smoke_dm_default','smoke_dm_default','text','1');`
            + `INSERT INTO ${t('site_tmplvar_templates')} (tmplvarid,templateid) VALUES (${ID},${ID}),(${DEFAULT_TV},${ID});`
            + `INSERT INTO ${t('site_content')} (id,pagetitle,template,published) VALUES (${ID},'smoke_docmanager',${ID},0)`);
        const seen = [];
        for (const [tv, value] of [[ID, '1.0'], [ID, '1'], [DEFAULT_TV, '1.0'], [DEFAULT_TV, '1'], [OTHER_TV, 'x'], [ID, '']]) {
            await change(tv, value);
            seen.push(values());
        }
        const want = [`${ID}=1.0`, `${ID}=1`, `${ID}=1\n${DEFAULT_TV}=1.0`, `${ID}=1`, `${ID}=1`, ''];
        check('Doc Manager: TV の一括変更は、数値として等しいだけの値も書き換え、既定値と空は行を消し、テンプレートに無い TV は変えない',
            JSON.stringify(seen) === JSON.stringify(want), JSON.stringify(seen));

        const html = await post({ tabAction: 'pullDocGroup', pids: String(ID), newvalue: '99871' });
        check('Doc Manager: 入っていないグループから外すとき、既に入っているとは言わない',
            /含まれていません|is not part of/.test(html) && !/既に含まれて|already part of/.test(html), html.slice(-600));

        const state = () => sql(`SELECT CONCAT(published,',',publishedon=pub_date,',',pub_date>0) FROM ${t('site_content')} WHERE id=${ID}`);
        const setDates = fields => post({ tabAction: 'changeOther', pids: String(ID), setoption: '0', newvalue: '', ...fields });
        sql(`UPDATE ${t('site_content')} SET published=1,publishedon=1 WHERE id=${ID}`);
        const states = [];
        for (const fields of [{ pubdate: '2037/01/02 03:04:00' }, { pubdate: '2020/01/02 03:04:00' }, { createdon: '2020/01/02 03:04:00' }, { unpubdate: '2021/01/02 03:04:00' }, { unpubdate: '2037/01/02 03:04:00' }]) {
            await setDates(fields);
            states.push(state());
        }
        check('Doc Manager: 公開日・公開終了日の一括変更は、編集画面と同じく公開の状態も変える（未来の公開日は非公開、過ぎた公開日は公開、過ぎた公開終了日は公開日を残して非公開、延ばせば公開日のまま再公開）',
            states[0].startsWith('0,') && states[0].endsWith(',1') && states[1] === '1,1,1' && states[2] === '1,1,1' && states[3] === '0,0,1' && states[4] === '1,1,1', JSON.stringify(states));
    } finally {
        remove();
        await page.context().close();
    }
}

module.exports = { checkDocManager };

if (require.main === module) {
    (async () => {
        const { chromium } = require('playwright');
        const browser = await chromium.launch();
        let failed = 0;
        await checkDocManager(browser, (name, ok, detail = '') => {
            failed += ok ? 0 : 1;
            console.log(`${ok ? 'PASS' : 'FAIL'} ${name}${ok ? '' : ` -- ${detail}`}`);
        });
        await browser.close();
        process.exit(failed ? 1 : 0);
    })().catch(error => { console.error(error); process.exit(1); });
}
