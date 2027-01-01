// システム設定の保存が受けるキーのスモーク（#2661）。smoke.js から呼ばれる。これだけを流すとき:
//   NODE_PATH=<作業用>/node_modules node .github/validation/smoke-settings.js
// プラグインが HTML で出した欄は保存され、画面の HTML に無いキーは保存されずにシステムログに名前が残ることと、
// 画面の補助の欄（テンプレートの一括変更など）が保存もログへの記録もされないことを確かめる。
// あわせて、大分類の切り替えと検索（PC とスマートフォンの幅、remember_last_tab が 0 のとき）を確かめる
const { config, sql, appExec, login, waitForIdle, refreshCache } = require('./lib');

const t = name => config.tablePrefix + name;
const PLUGIN_ID = 99977;
// 保存しなかったキーを知らせるシステムログの行
const logLines = () => appExec(['sh', '-c', 'cat $(find temp/logs/system -name "system-*.php") /dev/null | grep "Settings not saved" || true']).toString().split('\n').filter(Boolean);

// 大分類の切り替えと検索。表示だけを切り替え、入力した値と未保存の印を変えない
async function checkScreen(page, check) {
    await page.goto(config.manager + 'index.php?a=17');
    await waitForIdle(page);
    const search = page.locator('.settings-search');
    const shown = () => page.evaluate(() => [...document.querySelectorAll('.field-row--stacked')]
        .filter(row => row.getClientRects().length > 0).map(row => row.dataset.field));
    const visibleCategories = () => page.evaluate(() => [...document.querySelectorAll('.settings-category')]
        .filter(category => category.getClientRects().length > 0).map(category => category.id));

    const fields = await page.evaluate(() => [...document.querySelectorAll('.field-row--stacked')].map(row => row.dataset.field));
    const first = await visibleCategories();
    await page.click('.settings-nav button[data-settings-category="settingsTabMail"]');
    const mail = await visibleCategories();
    const current = await page.locator('.settings-nav button[aria-current]').getAttribute('data-settings-category');
    await page.evaluate(() => { document.forms.settings.querySelector('[name="site_name"]').value = 'smoke typed'; });
    check('システム設定: 大分類を押すと、そのカテゴリーだけを表示する。各項目の行は 1 つずつ',
        first.join() === 'settingsTabSite' && mail.join() === 'settingsTabMail' && current === 'settingsTabMail'
        && fields.length > 80 && new Set(fields).size === fields.length, JSON.stringify({ first, mail, current, fields: fields.length }));

    await search.fill('ｓｉｔｅ＿ＮＡＭＥ');
    const byKey = await shown();
    const status = await page.locator('.settings-search-status').textContent();
    const navState = () => page.evaluate(() => [
        [...document.querySelectorAll('.settings-nav button[aria-current]')].map(button => button.dataset.settingsCategory).join(),
        document.querySelectorAll('.settings-nav button[aria-expanded="true"]').length,
    ].join('/'));
    const searchingNav = await navState();
    await search.fill('smtp_host');
    const hidden = await shown();
    const hint = await page.evaluate(() => {
        const note = document.querySelector('[data-field="email_method"] .settings-search-hint');
        const smtp = document.querySelector('input[name="email_method"][value="smtp"]');
        return {
            text: note ? note.textContent : '',
            parts: [smtp.closest('label').textContent.trim(), document.querySelector('[data-field="smtp_host"] [data-field-part="title"]').textContent.trim()],
            described: Boolean(note) && smtp.getAttribute('aria-describedby') === note.id,
            spoken: Boolean(note) && document.querySelector('.settings-search-status').textContent.includes(note.textContent),
        };
    });
    await page.check('input[name="email_method"][value="smtp"]');
    const revealed = await shown();
    const hintsAfterChoice = await page.locator('.settings-search-hint').count();
    await page.check('input[name="email_method"][value="mail"]');
    await search.fill('smoke-no-such-setting');
    const none = await shown();
    await search.press('Enter');
    await search.press('Escape');
    const cleared = [await search.inputValue(), await visibleCategories()];
    const clearedNav = await navState();
    await search.fill('site_name');
    await page.click('.settings-nav button[data-settings-category="settingsTabMail"]');
    const clicked = [await search.inputValue(), await navState()];
    check('システム設定: 設定キーで全カテゴリーから探し、条件で隠れた項目は表示させる元の項目を出す。Esc で検索を消す',
        byKey.includes('site_name') && /\d/.test(status) && hidden.join() === 'email_method' && revealed.join() === 'email_method,smtp_host'
        && none.length === 0 && cleared[0] === '' && cleared[1].join() === 'settingsTabMail',
        JSON.stringify({ byKey, status, hidden, revealed, none, cleared }));
    check('システム設定: 検索中は一覧の選択と開閉を外し、検索を消すと戻る。検索中に大分類を押すと、その大分類を開く',
        searchingNav === '/0' && clearedNav === 'settingsTabMail/1' && clicked.join() === ',settingsTabMail/1',
        JSON.stringify({ searchingNav, clearedNav, clicked }));
    check('システム設定: 条件で隠れた項目に当たると、元の項目に選ぶ値と項目の名前を添え、条件が満たされるか検索を消すと消える',
        hint.parts.every(part => part !== '' && hint.text.includes(part)) && hint.described && hint.spoken
        && hintsAfterChoice === 0 && await page.locator('.settings-search-hint').count() === 0,
        JSON.stringify({ hint, hintsAfterChoice }));

    // プラグインの欄の中の条件の要素（TinyMCE 7 の表。use_editor が「はい」のときだけ出る）
    await page.click('.settings-nav button[data-settings-category="settingsTabEditor"]');
    await page.check('input[name="use_editor"][value="0"]');
    await search.fill('tinymce7_toolbar_preset');
    const editorOff = await shown();
    await page.check('input[name="use_editor"][value="1"]');
    const editorOn = await page.locator('select[name="tinymce7_toolbar_preset"]').isVisible();
    await search.press('Escape');
    await page.click('.settings-nav button[data-settings-category="settingsTabMail"]');
    check('システム設定: プラグインの欄の隠れた中に当たったら、表示させる元の項目を出し、切り替えると欄が出る',
        editorOff.join() === 'use_editor' && editorOn, JSON.stringify({ editorOff, editorOn }));

    await page.evaluate(() => { window.documentDirty = false; });
    await search.fill('キャッシュ');
    await search.blur();
    await search.fill('');
    await search.blur();
    const kept = await page.evaluate(() => [document.forms.settings.querySelector('[name="site_name"]').value, window.documentDirty,
        [...new FormData(document.forms.settings).keys()].filter(key => key === '')]);
    check('システム設定: 検索は、入力した値を残し、未保存の印を立てず、何も送らない',
        kept[0] === 'smoke typed' && kept[1] === false && kept[2].length === 0, JSON.stringify(kept));

    await page.goto(config.manager + 'index.php?a=2');
    await waitForIdle(page);
    await page.evaluate(() => EvoShell.go('index.php?a=17'));
    await page.waitForSelector('#settingsScreen[data-ready]');
    await waitForIdle(page);
    const remembered = await visibleCategories();
    check('システム設定: 画面を移って戻っても、最後に見ていたカテゴリーを表示する', remembered.join() === 'settingsTabMail', remembered.join());
}

// 移った先の上端が、上に残る帯（PC は検索欄、スマートフォンは見出し）のすぐ下にあるか。戻り値は帯の下端からの距離
const gapBelow = (page, target, band) => page.evaluate(([target, band]) => Math.round(
    document.querySelector(target).getBoundingClientRect().top - document.querySelector(band).getBoundingClientRect().bottom), [target, band]);
const isJustBelow = gap => gap >= 0 && gap <= 16;

// 小見出しを押した移動と、スマートフォンの幅の select
async function checkJump(page, check) {
    await page.goto(config.manager + 'index.php?a=17');
    await waitForIdle(page);
    await page.click('.settings-nav button[data-settings-category="settingsTabSite"]');
    const section = '.settings-nav button[data-settings-section="settingsTabSite-2"]';
    await page.click(section);
    const marked = await page.locator(section).getAttribute('aria-current');
    await page.waitForSelector('.settings-screen.is-stuck');
    const gap = await gapBelow(page, '#settingsTabSite-2', '.settings-toolbar');
    check('システム設定: 小見出しを押すと、検索欄のすぐ下へ移り、その小見出しを選んだ表示にする',
        marked === 'true' && isJustBelow(gap), JSON.stringify({ marked, gap }));

    const viewport = page.viewportSize();
    await page.setViewportSize({ width: 402, height: 780 });
    await page.goto(config.manager + 'index.php?a=17');
    await waitForIdle(page);
    await page.evaluate(() => { window.documentDirty = false; });
    const band = '#mainPane h1.is-page-title';
    await page.selectOption('.settings-category-select', 'settingsTabSite-2');
    await page.waitForSelector('.settings-screen.is-stuck');
    const sectionGap = await gapBelow(page, '#settingsTabSite-2', band);
    await page.selectOption('.settings-category-select', 'settingsTabManager');
    const categoryGap = await gapBelow(page, '#settingsScreen', band);
    const shown = await page.evaluate(() => [...document.querySelectorAll('.settings-category')]
        .filter(category => category.getClientRects().length > 0).map(category => category.id).join());
    const dirty = await page.evaluate(() => window.documentDirty);
    check('システム設定: スマートフォンの幅では、select で大分類と小見出しへ移り、見出しの帯のすぐ下に合わせる',
        isJustBelow(sectionGap) && isJustBelow(categoryGap) && shown === 'settingsTabManager' && dirty === false,
        JSON.stringify({ sectionGap, categoryGap, shown, dirty }));
    await page.setViewportSize(viewport);
}

// remember_last_tab が 0 のときは、見ていた大分類を覚えない
async function checkForget(page, check) {
    const where = "WHERE setting_name='remember_last_tab'";
    const before = sql(`SELECT setting_value FROM ${t('system_settings')} ${where}`);
    const set = value => sql(`REPLACE INTO ${t('system_settings')} (setting_name, setting_value) VALUES ('remember_last_tab', '${value}')`);
    const cookie = async () => (await page.context().cookies()).some(item => item.name.includes('evo_settings_category'));
    const visit = async () => {
        await page.goto(config.manager + 'index.php?a=17');
        await waitForIdle(page);
    };
    try {
        set('0');
        await refreshCache(page);
        await visit();
        await page.click('.settings-nav button[data-settings-category="settingsTabMail"]');
        const kept = await cookie();
        await visit();
        const current = await page.locator('.settings-nav button[aria-current]').getAttribute('data-settings-category');
        check('システム設定: remember_last_tab が 0 なら、見ていた大分類を覚えず、先頭を開く',
            !kept && current === 'settingsTabSite', JSON.stringify({ kept, current }));
    } finally {
        if (before === '') {
            sql(`DELETE FROM ${t('system_settings')} ${where}`);
        } else {
            set(before);
        }
        await refreshCache(page);
    }
}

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

        await checkScreen(page, check);
        await checkJump(page, check);
        await checkForget(page, check);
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
