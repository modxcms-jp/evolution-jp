// QuickManager の、公開側の TV の編集画面のスモーク（#2756）。smoke.js から呼ばれる。これだけを流すとき:
//   NODE_PATH=<作業用>/node_modules node .github/validation/smoke-qm.js
const { appExec, config, sql, login, waitForCodeReload } = require('./lib');

const ID = 99881;
const FILE_TV = ID + 1;
// 既定値の無い列を省いて行を作る
const LOOSE = "SET SESSION sql_mode='';";

async function checkQuickManager(browser, check) {
    const t = name => `${config.tablePrefix}${name}`;
    const plugin = `${t('site_plugins')} WHERE name='Quick Manager+'`;
    const properties = sql(`SELECT HEX(properties) FROM ${plugin}`);
    const setProperties = hex => sql(`UPDATE ${t('site_plugins')} SET properties=${hex ? `0x${hex}` : "''"} WHERE name='Quick Manager+'`);
    const clearCache = () => appExec(['php', 'evo.php', 'cache:clear']);
    const remove = () => sql(`DELETE FROM ${t('site_content')} WHERE id=${ID};`
        + `DELETE FROM ${t('site_templates')} WHERE id=${ID};`
        + `DELETE FROM ${t('site_tmplvars')} WHERE id IN(${ID},${FILE_TV});`
        + `DELETE FROM ${t('site_tmplvar_templates')} WHERE templateid=${ID}`);
    const page = await login(browser);
    remove();
    try {
        sql(`${LOOSE}INSERT INTO ${t('site_templates')} (id,templatename,content) VALUES (${ID},'smoke_qm','<html><head></head><body>smoke</body></html>');`
            + `INSERT INTO ${t('site_tmplvars')} (id,name,caption,type,default_text) VALUES (${ID},'smoke_qm_date','smoke_qm_date','date',''),(${FILE_TV},'smoke_qm_file','smoke_qm_file','file','');`
            + `INSERT INTO ${t('site_tmplvar_templates')} (tmplvarid,templateid) VALUES (${ID},${ID}),(${FILE_TV},${ID});`
            + `INSERT INTO ${t('site_content')} (id,pagetitle,alias,template,published,contentType) VALUES (${ID},'smoke_qm','smoke-qm',${ID},1,'text/html')`);
        setProperties(Buffer.from('{"values":{"tvbuttons":"true"}}').toString('hex'));
        clearCache();
        await waitForCodeReload(); // temp/cache のファイルに、OPcache の古い内容が残る
        const open = name => page.goto(`${config.base}/index.php?id=${ID}&quickmanagertv=1&tvname=${name}`);

        await open('smoke_qm_date');
        const icon = await page.locator('a[data-clear-date] img').evaluate(img => [img.getAttribute('src'), img.naturalWidth]);
        check('QuickManager: 日付の TV の編集画面に、日付を消すアイコンが出る', icon[1] > 0, JSON.stringify(icon));

        await open('smoke_qm_file');
        const picker = await page.evaluate(() => {
            let opened = '';
            window.open = url => { opened = url; };
            document.querySelector('.sectionBody input[type=button]').click();
            const pick = url => {
                window.SetUrl && SetUrl(url);
                return document.querySelector('.sectionBody input[type=text]').value;
            };
            return [opened, pick('https://cdn.example.com/a.pdf'), pick('content/files/a.pdf')];
        });
        check('QuickManager: ファイルの TV の「挿入」がファイルピッカーを開き、返った値（相対パス・ホストつきの URL）がそのまま入る',
            /browser\.php\?type=files$/.test(picker[0]) && picker[1] === 'https://cdn.example.com/a.pdf' && picker[2] === 'content/files/a.pdf',
            JSON.stringify(picker));
    } finally {
        remove();
        setProperties(properties.trim());
        clearCache();
        await waitForCodeReload();
        await page.context().close();
    }
}

module.exports = { checkQuickManager };

if (require.main === module) {
    (async () => {
        const { chromium } = require('playwright');
        const browser = await chromium.launch();
        let failed = 0;
        await checkQuickManager(browser, (name, ok, detail = '') => {
            failed += ok ? 0 : 1;
            console.log(`${ok ? 'PASS' : 'FAIL'} ${name}${ok ? '' : ` -- ${detail}`}`);
        });
        await browser.close();
        process.exit(failed ? 1 : 0);
    })().catch(error => { console.error(error); process.exit(1); });
}
