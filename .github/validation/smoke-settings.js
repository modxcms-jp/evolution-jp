// システム設定の保存が受けるキーのスモーク（#2661）。smoke.js から呼ばれる。これだけを流すとき:
//   NODE_PATH=<作業用>/node_modules node .github/validation/smoke-settings.js
// プラグインが HTML で出した欄は保存され、画面の HTML に無いキーは保存されずにシステムログに名前が残ることと、
// 画面の補助の欄（テンプレートの一括変更など）が保存もログへの記録もされないことを確かめる。
// あわせて、大分類の切り替えと検索（PC とスマートフォンの幅、remember_last_tab が 0 のとき）と、「既定値に戻す」、
// ダッシュボードに重ねたモーダルでの開閉・保存・未保存の確認を確かめる
const { config, sql, appExec, login, openSystemSettings, waitForIdle, refreshCache } = require('./lib');

const t = name => config.tablePrefix + name;
const PLUGIN_ID = 99977;
const SAVE = '#evoShellModalFooter li.primary a';
// 保存しなかったキーを知らせるシステムログの行
const logLines = () => appExec(['sh', '-c', 'cat $(find temp/logs/system -name "system-*.php") /dev/null | grep "Settings not saved" || true']).toString().split('\n').filter(Boolean);

// 大分類の切り替えと検索。表示だけを切り替え、入力した値と未保存の印を変えない
async function checkScreen(page, check) {
    await openSystemSettings(page);
    const search = page.locator('.settings-search');
    const shown = () => page.evaluate(() => [...document.querySelectorAll('.field-row--stacked')]
        .filter(row => row.getClientRects().length > 0).map(row => row.dataset.field));
    const visibleCategories = () => page.evaluate(() => [...document.querySelectorAll('.settings-category')]
        .filter(category => category.getClientRects().length > 0).map(category => category.id));

    await search.fill('site_name');
    await search.fill('');
    await page.selectOption('.settings-category-select', 'settingsTabSite', { force: true });
    const untouched = await page.evaluate(() => [EvoShell.isModalUnsaved(), window.documentDirty]);
    check('システム設定: 検索と大分類の切り替えは、未保存にしない', untouched.join() === 'false,false', untouched.join());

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

    await search.fill('キャッシュ');
    await search.blur();
    await search.fill('');
    await search.blur();
    const kept = await page.evaluate(() => [document.forms.settings.querySelector('[name="site_name"]').value,
        [...new FormData(document.forms.settings).keys()].filter(key => key === '')]);
    check('システム設定: 検索は、入力した値を残し、何も送らない',
        kept[0] === 'smoke typed' && kept[1].length === 0, JSON.stringify(kept));

    await page.evaluate(() => EvoShell.closeModal());
    await page.waitForSelector('#settingsScreen', { state: 'detached' });
    await page.evaluate(() => EvoShell.go('index.php?a=17'));
    await page.waitForSelector('#settingsScreen[data-ready]');
    await waitForIdle(page);
    const remembered = await visibleCategories();
    check('システム設定: 閉じて開き直しても、最後に見ていたカテゴリーを表示する', remembered.join() === 'settingsTabMail', remembered.join());
}

// 移った先の上端が、スクロールする中身の上端（検索欄のすぐ下）にあるか。戻り値は検索欄の下端からの距離
const gapBelow = (page, target) => page.evaluate(target => Math.round(
    document.querySelector(target).getBoundingClientRect().top - document.querySelector('.settings-toolbar').getBoundingClientRect().bottom), target);
const isJustBelow = gap => gap >= 0 && gap <= 16;

// 小見出しを押した移動と、スマートフォンの幅の select
async function checkJump(page, check) {
    await openSystemSettings(page);
    await page.click('.settings-nav button[data-settings-category="settingsTabSite"]');
    const section = '.settings-nav button[data-settings-section="settingsTabSite-2"]';
    await page.click(section);
    const marked = await page.locator(section).getAttribute('aria-current');
    const gap = await gapBelow(page, '#settingsTabSite-2');
    const fixed = await page.evaluate(() => [document.getElementById('evoShellModalBody').scrollTop, document.querySelector('.settings-content').scrollTop > 0]);
    check('システム設定: 小見出しを押すと、中身だけがスクロールして検索欄のすぐ下へ移り、その小見出しを選んだ表示にする',
        marked === 'true' && isJustBelow(gap) && fixed.join() === '0,true', JSON.stringify({ marked, gap, fixed }));

    const viewport = page.viewportSize();
    await page.setViewportSize({ width: 375, height: 720 });
    await openSystemSettings(page);
    const full = await page.evaluate(() => {
        const box = document.getElementById('evoShellModal').getBoundingClientRect();
        return [box.width === innerWidth, box.height === innerHeight];
    });
    await page.selectOption('.settings-category-select', 'settingsTabSite-2');
    const sectionGap = await gapBelow(page, '#settingsTabSite-2');
    await page.selectOption('.settings-category-select', 'settingsTabManager');
    const top = await page.evaluate(() => document.querySelector('.settings-content').scrollTop);
    const shown = await page.evaluate(() => [...document.querySelectorAll('.settings-category')]
        .filter(category => category.getClientRects().length > 0).map(category => category.id).join());
    const unsaved = await page.evaluate(() => EvoShell.isModalUnsaved());
    check('システム設定: スマートフォンの幅では全画面になり、select で大分類と小見出しへ移れる',
        full.join() === 'true,true' && isJustBelow(sectionGap) && top === 0 && shown === 'settingsTabManager' && unsaved === false,
        JSON.stringify({ full, sectionGap, top, shown, unsaved }));
    await page.setViewportSize(viewport);
}

// remember_last_tab が 0 のときは、見ていた大分類を覚えない
async function checkForget(page, check) {
    const where = "WHERE setting_name='remember_last_tab'";
    const before = sql(`SELECT setting_value FROM ${t('system_settings')} ${where}`);
    const set = value => sql(`REPLACE INTO ${t('system_settings')} (setting_name, setting_value) VALUES ('remember_last_tab', '${value}')`);
    const cookie = async () => (await page.context().cookies()).some(item => item.name.includes('evo_settings_category'));
    const visit = async () => {
        await openSystemSettings(page);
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

// 欄の値と「既定値に戻す」のボタンの状態。複数の値とコンテンツタイプは、並びを比べない
const resetState = (page, key) => page.evaluate((key) => {
    const row = document.querySelector(`.field-row--stacked[data-field="${key}"]`);
    const controls = [...row.querySelectorAll(`[name="${key}"], [name="${key}[]"]`)];
    const multiple = ['radio', 'checkbox'].includes(controls[0].type);
    const sorted = value => value.split(',').filter(Boolean).sort().join();
    let value = multiple ? controls.filter(control => control.checked).map(control => control.value).join() : controls[0].value;
    let expected = row.dataset.default;
    if (controls[0].type === 'checkbox' || controls[0].type === 'hidden') {
        value = sorted(value);
        expected = sorted(expected);
    }
    const button = row.querySelector('.setting-reset');
    return {
        value,
        expected,
        shown: button.getClientRects().length > 0,
        label: [button.title, button.getAttribute('aria-label')],
        focused: row.contains(document.activeElement) && document.activeElement !== button,
    };
}, key);

const openCategoryOf = async (page, key) => {
    const id = await page.evaluate(key => document.querySelector(`[data-field="${key}"]`).closest('.settings-category').id, key);
    await page.click(`.settings-nav button[data-settings-category="${id}"]:not([data-settings-section])`);
};

const resetButton = key => `.field-row--stacked[data-field="${key}"] .setting-reset`;

// 欄の型ごとに 1 項目ずつ、値を変えるとボタンが出て、押すと既定値に戻って消える
async function checkReset(page, check) {
    await openSystemSettings(page);
    const cases = [
        ['text', 'site_name', () => page.fill('[name="site_name"]', 'smoke reset')],
        ['textarea', 'site_slogan', () => page.fill('[name="site_slogan"]', "smoke\nreset")],
        ['radio', 'site_status', () => page.check('[name="site_status"][value="0"]')],
        ['select', 'datetime_format', () => page.selectOption('[name="datetime_format"]', 'dd-mm-YYYY')],
        ['checkboxes', 'api_public_tvs', () => page.locator('[name="api_public_tvs[]"]').first().check(), async () => {
            await page.check('[name="api_enabled"][value="1"]');
            await page.check('[name="api_public_documents"][value="1"]');
        }],
        ['path', 'export_dir', () => page.fill('[name="export_dir"]', '[(base_path)]temp/smoke/')],
        ['content_types', 'custom_contenttype', async () => {
            await page.fill('[name="txt_custom_contenttype"]', 'text/smoke');
            await page.click('[data-field="custom_contenttype"] input[onclick="addContentType()"]');
        }],
        ['lang_text', 'websignupemail_message', () => page.fill('[name="websignupemail_message"]', 'smoke')],
        ['lang_text（言語から読み込む）', 'emailsubject', () => page.selectOption('[name="reload_emailsubject"]', 'en')],
        ['template', 'default_template', () => page.selectOption('[name="default_template"]', '')],
        ['upload_maxsize（MB）', 'upload_maxsize', () => page.fill('[name="upload_maxsize"]', '8')],
    ];
    for (const [type, key, change, prepare] of cases) {
        await openCategoryOf(page, key);
        if (prepare) {
            await prepare();
        }
        await change();
        await page.waitForFunction(key => !document.querySelector(`[data-field="${key}"] .setting-reset`).hidden, key, { timeout: 10000 }).catch(() => {});
        const changed = await resetState(page, key);
        await page.click(resetButton(key));
        const reset = await resetState(page, key);
        const dirty = await page.evaluate(() => EvoShell.isModalUnsaved());
        check(`システム設定: 既定値に戻す（${type}）`,
            changed.shown && changed.value !== changed.expected && !reset.shown && reset.value === reset.expected && reset.focused && dirty,
            JSON.stringify({ changed, reset, dirty }).slice(0, 500));
    }

    // 親の項目を戻すと、条件の行が追随する。検索の結果の中でも同じに使える
    await openCategoryOf(page, 'email_method');
    await page.check('[name="email_method"][value="smtp"]');
    const smtpShown = await page.locator('[data-field="smtp_host"]').isVisible();
    await page.click(resetButton('email_method'));
    const smtpHidden = await page.locator('[data-field="smtp_host"]').isHidden();
    await page.fill('.settings-search', 'site_name');
    await page.fill('[name="site_name"]', 'smoke searched');
    const searched = await resetState(page, 'site_name');
    await page.click(resetButton('site_name'));
    const restored = await resetState(page, 'site_name');
    const labels = await page.evaluate(() => [...new Set([...document.querySelectorAll('.setting-reset')].flatMap(b => [b.title, b.getAttribute('aria-label')]))]);
    check('システム設定: 親の項目を戻すと条件の行が追随し、検索の結果の中でも戻せる。ボタンの名前は 1 つ',
        smtpShown && smtpHidden && searched.shown && !restored.shown && labels.length === 1 && labels[0] !== '',
        JSON.stringify({ smtpShown, smtpHidden, searched, restored, labels }).slice(0, 500));

    // 閉じて開き直しても、同じに動く（JS は同じ window で読み直される）
    await page.goto(config.manager + 'index.php?a=2');
    await waitForIdle(page);
    for (let i = 0; i < 2; i++) {
        await page.evaluate(() => EvoShell.go('index.php?a=17'));
        await page.waitForSelector('#settingsScreen[data-reset-ready]');
        await waitForIdle(page);
        if (i === 0) {
            await page.evaluate(() => EvoShell.closeModal());
            await page.waitForSelector('#settingsScreen', { state: 'detached' });
            await waitForIdle(page);
        }
    }
    await openCategoryOf(page, 'site_name');
    await page.fill('[name="site_name"]', 'smoke shell');
    const shellChanged = await resetState(page, 'site_name');
    await page.click(resetButton('site_name'));
    const shellReset = await resetState(page, 'site_name');
    check('システム設定: 閉じて開き直しても、既定値に戻せる',
        shellChanged.shown && !shellReset.shown && shellReset.value === shellReset.expected, JSON.stringify({ shellChanged, shellReset }));

    // 保存している値が既定値と違う項目を戻して保存すると、DB が既定値になる
    const where = "WHERE setting_name='site_name'";
    const before = sql(`SELECT setting_value FROM ${t('system_settings')} ${where}`);
    try {
        sql(`REPLACE INTO ${t('system_settings')} (setting_name, setting_value) VALUES ('site_name', 'smoke stored')`);
        await refreshCache(page);
        await openSystemSettings(page);
        await openCategoryOf(page, 'site_name');
        const stored = await resetState(page, 'site_name');
        await page.click(resetButton('site_name'));
        // ボタンを押しただけでも、保存していない入力になる
        const pending = await page.evaluate(() => EvoShell.isModalUnsaved());
        const unsaved = sql(`SELECT setting_value FROM ${t('system_settings')} ${where}`);
        await Promise.all([
            page.waitForResponse(res => res.request().method() === 'POST' && /index\.php/.test(res.url()), { timeout: 15000 }),
            page.click(SAVE),
        ]);
        await waitForIdle(page);
        const saved = sql(`SELECT setting_value FROM ${t('system_settings')} ${where}`);
        check('システム設定: 戻した値は保存するまで反映せず、保存すると既定値になる',
            stored.shown && pending && unsaved === 'smoke stored' && saved === stored.expected, JSON.stringify({ stored, pending, unsaved, saved }));
    } finally {
        sql(`REPLACE INTO ${t('system_settings')} (setting_name, setting_value) VALUES ('site_name', UNHEX('${Buffer.from(before).toString('hex')}'))`);
        await refreshCache(page);
    }
}

// 表示できる「既定値に戻す」をすべて押して保存すると、開き直した画面にボタンが 1 つも出ない
async function checkResetAll(page, check) {
    const table = t('system_settings');
    const backup = t('smoke_settings_backup');
    sql(`DROP TABLE IF EXISTS ${backup}; CREATE TABLE ${backup} LIKE ${table}; INSERT INTO ${backup} SELECT * FROM ${table}`);
    const arrows = () => page.evaluate(() => [...document.querySelectorAll('.setting-reset:not([hidden])')]
        .map(button => button.closest('.field-row--stacked').dataset.field));
    try {
        await openSystemSettings(page);
        const pressed = await arrows();
        await page.evaluate(() => document.querySelectorAll('.setting-reset:not([hidden])').forEach(button => button.click()));
        const remaining = await arrows();
        await Promise.all([
            page.waitForResponse(res => res.request().method() === 'POST' && /index\.php/.test(res.url()), { timeout: 15000 }),
            page.click(SAVE),
        ]);
        await waitForIdle(page);
        await openSystemSettings(page);
        const reopened = await arrows();
        check('システム設定: ボタンをすべて押して保存すると、開き直した画面にボタンが出ない',
            pressed.length > 0 && remaining.length === 0 && reopened.length === 0,
            JSON.stringify({ pressed, remaining, reopened }).slice(0, 500));
    } finally {
        sql(`DELETE FROM ${table}; INSERT INTO ${table} SELECT * FROM ${backup}; DROP TABLE ${backup}`);
        await refreshCache(page);
    }
}

// モーダルの状態。背後の書きかけ（本文の見出しの欄）と、モーダルの未保存を並べて見る
const modalState = page => page.evaluate(() => {
    const overlay = document.getElementById('evoShellModalOverlay');
    const open = !!overlay && !overlay.classList.contains('hidden');
    const field = open ? document.querySelector('#evoShellModalBody [name="site_name"]') : null;
    const draft = document.querySelector('#mainPane [name="pagetitle"]');
    return {
        open,
        confirm: !!document.querySelector('dialog.evo-dialog-confirm[open]'),
        value: field ? field.value : null,
        draft: draft ? draft.value : null,
        dirty: window.documentDirty,
        url: location.search,
    };
});

const answer = async (page, ok) => {
    await page.click(`dialog.evo-dialog[open] .evo-dialog-${ok ? 'ok' : 'cancel'}`);
    await page.waitForSelector('dialog.evo-dialog[open]', { state: 'detached' });
};

const saveModal = async page => {
    await Promise.all([
        page.waitForResponse(res => res.request().method() === 'POST' && /index\.php/.test(res.url()), { timeout: 15000 }),
        page.click(SAVE),
    ]);
    await waitForIdle(page);
};

// リソースを書いている途中で設定を開き、閉じる・保存する・保存を断られる、のどれでも書きかけが残る
async function checkModal(page, check) {
    const row = name => sql(`SELECT setting_value FROM ${t('system_settings')} WHERE setting_name='${name}'`);
    const restore = [['site_name', row('site_name')], ['emailsender', row('emailsender')]];
    const openFromMenu = async () => {
        await page.evaluate(() => document.querySelector('a[href="index.php?a=17"]').click());
        await page.waitForSelector('#evoShellModalBody #settingsScreen[data-reset-ready]');
        await waitForIdle(page);
    };
    try {
        await page.goto(config.manager + 'index.php?a=27&id=1');
        await waitForIdle(page);
        await page.fill('#mainPane [name="pagetitle"]', 'smoke draft');
        await openFromMenu();
        const opened = await modalState(page);
        check('システム設定: 書きかけのまま開いても確認は出ず、背後は移らない',
            opened.open && !opened.confirm && opened.draft === 'smoke draft' && opened.dirty === true && opened.url === '?a=27&id=1', JSON.stringify(opened));

        await page.click('.evo-modal-close');
        const closed = await modalState(page);
        await openFromMenu();
        await page.click('.settings-nav button[data-settings-category="settingsTabSite"]');
        const original = (await modalState(page)).value;
        const closers = {
            '×': () => page.click('.evo-modal-close'),
            Esc: () => page.keyboard.press('Escape'),
            背景: () => page.mouse.click(5, 300),
            キャンセル: () => page.click('#evoShellModalFooter li:not(.primary) a'),
        };
        await page.fill('#evoShellModalBody [name="site_name"]', 'smoke unsaved');
        const asked = {};
        for (const [name, close] of Object.entries(closers)) {
            await close();
            const state = await modalState(page);
            if (state.confirm) {
                await answer(page, false);
            }
            asked[name] = state.confirm && (await modalState(page)).value === 'smoke unsaved';
        }
        await page.keyboard.press('Escape');
        await answer(page, true);
        const discarded = await modalState(page);
        await openFromMenu();
        const reopened = (await modalState(page)).value;
        await page.keyboard.press('Escape');
        const unchanged = await modalState(page);
        check('システム設定: 保存していない入力があるときだけ、×・Esc・背景・キャンセルで確認を出す',
            !closed.open && closed.draft === 'smoke draft' && Object.values(asked).every(Boolean)
            && !discarded.open && discarded.draft === 'smoke draft' && discarded.dirty === true && reopened === original
            && !unchanged.open && !unchanged.confirm, JSON.stringify({ closed, asked, discarded, reopened, unchanged }));

        await openFromMenu();
        await page.click('.settings-nav button[data-settings-category="settingsTabSite"]');
        await page.fill('#evoShellModalBody [name="site_name"]', 'smoke saved');
        await saveModal(page);
        await page.waitForSelector('#evoShellModalBody #settingsScreen[data-ready]');
        const saved = await modalState(page);
        const notice = await page.locator('.evo-notice').first().textContent().catch(() => '');
        const unsaved = await page.evaluate(() => EvoShell.isModalUnsaved());
        check('システム設定: 保存してもモーダルは開いたままで知らせが出て、背後の書きかけは残る',
            saved.open && saved.value === 'smoke saved' && saved.draft === 'smoke draft' && saved.dirty === true && !unsaved
            && notice.trim() !== '' && row('site_name') === 'smoke saved', JSON.stringify({ saved, notice, unsaved }));

        await page.click('.settings-nav button[data-settings-category="settingsTabMail"]');
        await page.fill('#evoShellModalBody [name="emailsender"]', 'smoke-bad');
        await saveModal(page);
        const reason = await page.locator('dialog.evo-dialog[open] .evo-dialog-message').textContent({ timeout: 5000 }).catch(() => '');
        await answer(page, true);
        const rejected = await modalState(page);
        const typed = await page.locator('#evoShellModalBody [name="emailsender"]').inputValue();
        const pending = await page.evaluate(() => EvoShell.isModalUnsaved());
        const category = await page.locator('.settings-nav button[aria-current]').getAttribute('data-settings-category');
        check('システム設定: 保存を断ると理由をダイアログで出し、入力と背後の書きかけが残る',
            reason !== '' && rejected.open && typed === 'smoke-bad' && rejected.draft === 'smoke draft' && rejected.dirty === true
            && pending && category === 'settingsTabMail' && row('emailsender') === restore[1][1],
            JSON.stringify({ reason, rejected, typed, pending, category }));

        await page.fill('#evoShellModalBody [name="emailsender"]', restore[1][1]);
        sql(`UPDATE ${t('system_settings')} SET setting_value='smoke other' WHERE setting_name='site_name'`);
        await refreshCache(await page.context().newPage());
        await saveModal(page);
        const conflict = await page.locator('dialog.evo-dialog[open] .evo-dialog-message').textContent({ timeout: 5000 }).catch(() => '');
        await answer(page, true);
        const kept = row('site_name');
        const hashRows = sql(`SELECT COUNT(*) FROM ${t('system_settings')} WHERE setting_name='settings_hash'`);
        check('システム設定: 開いたあとにほかで設定が変わっていれば、保存を断って上書きしない',
            conflict !== '' && kept === 'smoke other' && hashRows === '0', JSON.stringify({ conflict, kept, hashRows }));

        await page.evaluate(() => { EvoShell.closeModal({ reloadMain: false }); window.documentDirty = false; });
        await openSystemSettings(page);
        const direct = await modalState(page);
        const dashboard = await page.locator('#mainPane .dashboard').count();
        await page.click('.evo-modal-close');
        const after = await modalState(page);
        check('システム設定: URL を直接開くとダッシュボードの上にモーダルが出て、閉じると URL から open が消える',
            direct.open && direct.url === '?open=settings' && dashboard === 1 && !after.open && after.url === '', JSON.stringify({ direct, dashboard, after }));
    } finally {
        for (const [name, value] of restore) {
            sql(`UPDATE ${t('system_settings')} SET setting_value=UNHEX('${Buffer.from(value).toString('hex')}') WHERE setting_name='${name}'`);
        }
        await refreshCache(await page.context().newPage());
    }
}

// 既定のテンプレートをボタンで戻すと、一括変更の選択は外れる（選び直しでは外れない）
async function checkResetTemplate(page, check) {
    const where = "WHERE setting_name='default_template'";
    const before = sql(`SELECT setting_value FROM ${t('system_settings')} ${where}`);
    const checked = () => page.evaluate(() => [...document.querySelectorAll('[name="reset_template"]:checked')].map(radio => radio.value).join());
    try {
        // 保存している値と既定値（1）が違うようにする
        const ids = sql(`SELECT id FROM ${t('site_templates')} WHERE id<>1 ORDER BY id LIMIT 1`);
        sql(`REPLACE INTO ${t('system_settings')} (setting_name, setting_value) VALUES ('default_template', '${Number(ids)}')`);
        await refreshCache(page);
        await openSystemSettings(page);
        await openCategoryOf(page, 'default_template');
        await page.selectOption('[name="default_template"]', '');
        await page.check('[name="reset_template"][value="1"]');
        await page.selectOption('[name="default_template"]', '1');
        const reselected = await checked();
        await page.selectOption('[name="default_template"]', '');
        await page.click(resetButton('default_template'));
        const reset = await checked();
        const state = await resetState(page, 'default_template');
        check('システム設定: 既定のテンプレートをボタンで戻すと一括変更の選択が外れ、選び直しでは外れない',
            ids !== '' && reselected === '1' && reset === '' && state.value === '1', JSON.stringify({ ids, reselected, reset, state }));
    } finally {
        sql(`REPLACE INTO ${t('system_settings')} (setting_name, setting_value) VALUES ('default_template', '${Number(before)}')`);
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
        await checkReset(page, check);
        await checkResetAll(page, check);
        await checkResetTemplate(page, check);
        await checkModal(page, check);
        await openSystemSettings(page);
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
            page.click(SAVE),
        ]);
        await waitForIdle(page);

        const saved = sql(`SELECT GROUP_CONCAT(CONCAT(setting_name, '=', setting_value) ORDER BY setting_name SEPARATOR ' ') FROM ${t('system_settings')} WHERE setting_name LIKE 'smoke\\_set\\_%'`).trim();
        check('システム設定: プラグインが HTML で出した欄だけを保存し、画面に無いキーは保存しない。前からある行は残す',
            saved === 'smoke_set_kept=old smoke_set_list=1,2 smoke_set_tail=b smoke_set_text=a', saved);
        const aux = sql(`SELECT COUNT(*) FROM ${t('system_settings')} WHERE setting_name IN ('a', 'csrf_token', 'old_template', 'reset_template', 'emailsubject_default') AND setting_value<>''`).trim();
        check('システム設定: 画面の補助の欄を保存しない', extras.length === 2 && aux === '0', JSON.stringify({ extras, aux }));
        const logs = logLines().slice(before).join('\n');
        check('システム設定: 保存しなかったキーの名前だけを、システムログに残す', /smoke_set_js/.test(logs)
            && !/smoke_set_(text|list|tail|kept)|old_template|_default|csrf_token|settings_hash|reload_/.test(logs), logs.slice(0, 400));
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
