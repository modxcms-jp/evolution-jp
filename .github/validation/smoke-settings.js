// システム設定の保存が受けるキーのスモーク（#2661）。smoke.js から呼ばれる。これだけを流すとき:
//   NODE_PATH=<作業用>/node_modules node .github/validation/smoke-settings.js
// プラグインが HTML で出した欄は保存され、画面の HTML に無いキーは保存されずにシステムログに名前が残ることと、
// 画面の補助の欄（テンプレートの一括変更など）が保存もログへの記録もされないことを確かめる
const { config, sql, appExec, login, waitForIdle, refreshCache } = require('./lib');

const t = name => config.tablePrefix + name;
const PLUGIN_ID = 99977;
// 保存しなかったキーを知らせるシステムログの行
const logLines = () => appExec(['sh', '-c', 'cat $(find temp/logs/system -name "system-*.php") /dev/null | grep "Settings not saved" || true']).toString().split('\n').filter(Boolean);

async function checkSettings(browser, check) {
    const clear = () => {
        sql(`DELETE FROM ${t('site_plugins')} WHERE id=${PLUGIN_ID}`);
        sql(`DELETE FROM ${t('site_plugin_events')} WHERE pluginid=${PLUGIN_ID}`);
        sql(`DELETE FROM ${t('system_settings')} WHERE setting_name LIKE 'smoke\\_set\\_%'`);
    };
    const code = `if (event()->name === 'OnSiteSettingsRender') {
        event()->output('<input type="text" name="smoke_set_text" value="a"><input type="checkbox" name="smoke_set_list[]" value="1" checked><input type="checkbox" name="smoke_set_list[]" value="2" checked>');
    } else {
        event()->output('<input type="hidden" name="smoke_set_tail" value="b">');
    }`;
    clear();
    const page = await login(browser);
    try {
        sql(`INSERT INTO ${t('site_plugins')} (id, name, description, plugincode, disabled) VALUES (${PLUGIN_ID}, 'smoke_set', '', UNHEX('${Buffer.from(code).toString('hex')}'), 0)`);
        sql(`INSERT INTO ${t('site_plugin_events')} (pluginid, evtid, priority) SELECT ${PLUGIN_ID}, id, 0 FROM ${t('system_eventnames')} WHERE name IN ('OnSiteSettingsRender', 'OnSystemSettingsRender')`);
        sql(`INSERT INTO ${t('system_settings')} (setting_name, setting_value) VALUES ('smoke_set_kept', 'old')`);
        // コマンドで消すと、OPcache が古いプラグインの一覧を 2 秒ほど返すので、画面から消す
        await refreshCache(page);
        const before = logLines().length;

        await page.goto(config.manager + 'index.php?a=17');
        await waitForIdle(page);
        const extras = await page.evaluate(() => {
            const input = document.createElement('input');
            input.type = 'hidden';
            input.name = 'smoke_set_js';
            input.value = 'c';
            document.forms.settings.append(input);
            return ['old_template', 'emailsubject_default'].filter(name => new FormData(document.forms.settings).has(name));
        });
        await Promise.all([
            page.waitForResponse(res => res.request().method() === 'POST' && /index\.php/.test(res.url()), { timeout: 15000 }),
            page.click('li.primary a'),
        ]);
        await waitForIdle(page);

        const saved = sql(`SELECT GROUP_CONCAT(CONCAT(setting_name, '=', setting_value) ORDER BY setting_name SEPARATOR ' ') FROM ${t('system_settings')} WHERE setting_name LIKE 'smoke\\_set\\_%'`).trim();
        check('システム設定: プラグインが HTML で出した欄だけを保存し、画面に無いキーは保存しない。前からある行は残す',
            saved === 'smoke_set_kept=old smoke_set_list=1,2 smoke_set_tail=b smoke_set_text=a', saved);
        const aux = sql(`SELECT COUNT(*) FROM ${t('system_settings')} WHERE setting_name IN ('a', 'csrf_token', 'old_template', 'reset_template', 'emailsubject_default') AND setting_value<>''`).trim();
        check('システム設定: 画面の補助の欄を保存しない', extras.length === 2 && aux === '0', JSON.stringify({ extras, aux }));
        const logs = logLines().slice(before).join('\n');
        check('システム設定: 保存しなかったキーの名前だけを、システムログに残す', /smoke_set_js/.test(logs)
            && !/smoke_set_(text|list|tail|kept)|old_template|_default|csrf_token|reload_/.test(logs), logs.slice(0, 400));
    } finally {
        clear();
        await refreshCache(page);
        await page.context().close();
    }
}

module.exports = { checkSettings };

if (require.main === module) {
    const { chromium } = require('playwright');
    (async () => {
        const browser = await chromium.launch();
        let failed = 0;
        try {
            await checkSettings(browser, (label, ok, detail = '') => {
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
