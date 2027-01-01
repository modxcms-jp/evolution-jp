// システム設定の保存が受けるキーのスモーク（#2661）。smoke.js から呼ばれる。これだけを流すとき:
//   NODE_PATH=<作業用>/node_modules node .github/validation/smoke-settings.js
// プラグインが HTML で出した欄は保存され、画面の HTML に無いキーは保存されずにシステムログに名前が残ることと、
// 画面の補助の欄（テンプレートの一括変更など）が保存もログへの記録もされないことを確かめる。
// あわせて、大分類の切り替えと検索（PC とスマートフォンの幅、remember_last_tab が 0 のとき）と、「既定値に戻す」、
// ダッシュボードに重ねたモーダルでの開閉・保存・未保存の確認・ブラウザの「戻る」と、同時の編集、背後の入力を失わないことと操作できないこと、
// 権限の無い人と一度も保存していないサイトでの開き方を確かめる
const { config, sql, appExec, login, openSystemSettings, passwordHash, waitForIdle, refreshCache } = require('./lib');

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

    const beforeSearch = await page.evaluate(() => document.querySelector('.settings-nav').textContent);
    await search.fill('ｓｉｔｅ＿ＮＡＭＥ');
    const byKey = await shown();
    const status = await page.locator('.settings-search-status').textContent();
    const navState = () => page.evaluate(() => [
        [...document.querySelectorAll('.settings-nav button[aria-current]')].map(button => button.dataset.settingsCategory).join(),
        document.querySelectorAll('.settings-nav button[aria-expanded="true"]').length,
    ].join('/'));
    // 検索中に左の一覧と select に出ているもの（文字）と、大分類ごとの件数の合計
    const results = () => page.evaluate(() => ({
        nav: [...document.querySelectorAll('.settings-nav button')].filter(button => button.getClientRects().length).map(button => button.textContent.trim()),
        select: [...document.querySelectorAll('.settings-category-select option')].filter(option => !option.hidden && !option.disabled).map(option => option.textContent.trim()),
        total: [...document.querySelectorAll('.settings-nav button:not([data-settings-section]) .settings-nav__count')].reduce((sum, node) => sum + Number(node.textContent.replace(/\D/g, '')), 0),
        shown: [...document.querySelectorAll('.settings-content .field-row--stacked, .settings-content [data-settings-item]')].filter(item => item.getClientRects().length).length,
    }));
    const searchingNav = await navState();
    await search.fill('smtp');
    const narrowed = await results();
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
    const clearedResults = await results();
    await search.fill('url');
    const many = await results();
    await page.click('.settings-nav button[data-settings-category="settingsTabFiles"]');
    const clicked = [await search.inputValue(), await gapBelow(page, '#settingsTabFiles')];
    await search.press('Escape');
    const afterClick = await visibleCategories();
    const afterSearch = await page.evaluate(() => document.querySelector('.settings-nav').textContent);
    await page.click('.settings-nav button[data-settings-category="settingsTabMail"]');
    check('システム設定: 設定キーで全カテゴリーから探し、条件で隠れた項目は表示させる元の項目を出す。Esc で検索を消す',
        byKey.includes('site_name') && /\d/.test(status) && hidden.join() === 'email_method' && revealed.join() === 'email_method,smtp_host'
        && none.length === 0 && cleared[0] === '' && cleared[1].join() === 'settingsTabMail',
        JSON.stringify({ byKey, status, hidden, revealed, none, cleared }));
    check('システム設定: 検索中は、左の一覧と select を当たった大分類と小見出しだけにして件数を添え、検索を消すと戻る',
        searchingNav.startsWith('/') && narrowed.nav.length > 0 && narrowed.nav.every(text => /\(\d+\)$/.test(text))
        && narrowed.nav.join() === narrowed.select.join() && narrowed.total === narrowed.shown && many.total === many.shown
        && clearedNav === 'settingsTabMail/1' && clearedResults.nav.every(text => !/\(\d+\)$/.test(text)) && afterSearch === beforeSearch,
        JSON.stringify({ searchingNav, narrowed, many, clearedNav, clearedResults }));
    check('システム設定: 検索中に左の一覧を押すと、検索を残して結果の中のその場所へ移り、検索を消すとその大分類を出す',
        clicked[0] === 'url' && clicked[1] >= 0 && afterClick.join() === 'settingsTabFiles', JSON.stringify({ clicked, afterClick }));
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

// 別の利用者が同時に設定を変えたとき。相手が変えた項目は今の値で出し直し、ほかの入力は残す
async function checkConflict(browser, page, check) {
    const keys = ['site_name', 'site_slogan', 'smtppw', 'api_public_tvs', 'tinymce7_body_class', 'smoke_set_text'];
    const table = t('system_settings');
    const backup = t('smoke_settings_conflict');
    sql(`DROP TABLE IF EXISTS ${backup}; CREATE TABLE ${backup} AS SELECT * FROM ${table}`);
    sql(`DELETE FROM ${t('manager_users')} WHERE username='smoke_other'; DELETE FROM ${t('user_attributes')} WHERE email='smoke_other@example.com'`);
    sql(`INSERT INTO ${t('manager_users')} (username, password) VALUES ('smoke_other', '${passwordHash(config.adminPassword)}');
        INSERT INTO ${t('user_attributes')} (internalKey, fullname, role, email) VALUES (LAST_INSERT_ID(), 'smoke other', 1, 'smoke_other@example.com')`);
    const row = name => sql(`SELECT setting_value FROM ${table} WHERE setting_name='${name}'`);
    // 複数のチェックボックスは TV を選ぶ欄で確かめるので、TV が無ければ作る
    const madeTv = sql(`SELECT COUNT(*) FROM ${t('site_tmplvars')}`) === '0';
    if (madeTv) {
        sql(`INSERT INTO ${t('site_tmplvars')} (type, name, caption) VALUES ('text', 'smoke_tv', 'smoke')`);
    }
    let other = null;
    const field = (p, key) => p.locator(`#evoShellModalBody [name="${key}"]`);
    // 入力はどの大分類でも、欄を表示せずに入れる（input と change は出す）
    const type = (p, key, value) => field(p, key).evaluate((el, v) => {
        el.value = v;
        el.dispatchEvent(new Event('input', { bubbles: true }));
        el.dispatchEvent(new Event('change', { bubbles: true }));
    }, value);
    const save = async p => {
        await Promise.all([
            p.waitForResponse(res => res.request().method() === 'POST' && /index\.php/.test(res.url()), { timeout: 15000 }),
            p.click(SAVE),
        ]);
        await waitForIdle(p);
        await p.waitForSelector('#evoShellModalBody #settingsScreen[data-reset-ready]');
        const message = await p.locator('dialog.evo-dialog[open] .evo-dialog-message').textContent({ timeout: 3000 }).catch(() => '');
        if (message) {
            await p.click('dialog.evo-dialog[open] .evo-dialog-ok');
        }
        return message;
    };
    try {
        other = await login(browser, 'smoke_other');
        await openSystemSettings(page);
        const original = await field(page, 'site_slogan').inputValue();

        // 1. 別々の項目を変えた
        await openSystemSettings(other);
        await type(page, 'site_name', 'smoke mine');
        await type(other, 'site_slogan', 'smoke theirs');
        const first = await save(other);
        const refused = await save(page);
        const shown = [await field(page, 'site_name').inputValue(), await field(page, 'site_slogan').inputValue()];
        const slogan = await page.evaluate(() => document.querySelector('[data-field="site_slogan"] [data-field-part="title"]').textContent.trim());
        const name = await page.evaluate(() => document.querySelector('[data-field="site_name"] [data-field-part="title"]').textContent.trim());
        check('システム設定: 別々の項目を変えたとき、相手の項目の名前を知らせて今の値を出し、自分の入力は残す',
            first === '' && refused.includes(`・${slogan}`) && !refused.includes(`・${name}`) && shown.join() === 'smoke mine,smoke theirs'
            && row('site_slogan') === 'smoke theirs' && row('site_name') !== 'smoke mine', JSON.stringify({ first, refused, shown }));
        const again = await save(page);
        check('システム設定: 知らせのあとの保存で、両方の変更が残る',
            again === '' && row('site_name') === 'smoke mine' && row('site_slogan') === 'smoke theirs',
            JSON.stringify({ again, name: row('site_name'), slogan: row('site_slogan') }));

        // 続けて保存しても、自分の保存では知らせない。パスと大きさ（保存のときに形が変わる値）も変わったと扱わない
        await type(page, 'upload_maxsize', '3');
        await type(page, 'export_dir', '[(base_path)]temp/export');
        const own = [await save(page), await save(page), await save(page)];
        check('システム設定: 自分が続けて保存しても、ほかで変わったと知らせない', own.join('') === '', JSON.stringify(own));

        // 2. 同じ項目を変えた。入力の誤りが同時にあれば、両方の理由を出す
        await openSystemSettings(other);
        await openSystemSettings(page);
        await type(page, 'site_slogan', 'smoke mine slogan');
        await type(page, 'emailsender', 'smoke-bad');
        await type(other, 'site_slogan', 'smoke theirs slogan');
        await save(other);
        const both = await save(page);
        const kept = [await field(page, 'site_slogan').inputValue(), await field(page, 'emailsender').inputValue()];
        const sender = await page.evaluate(() => document.querySelector('[data-field="emailsender"] [data-field-part="title"]').textContent.trim());
        check('システム設定: 同じ項目を変えたときは今の値を出し、入力の誤りの理由も一緒に出す',
            both.includes(`・${slogan}`) && both.includes(sender) && kept.join() === 'smoke theirs slogan,smoke-bad'
            && row('site_slogan') === 'smoke theirs slogan', JSON.stringify({ both, kept }));

        // 3. パスワード・複数のチェックボックス・プラグインの欄
        sql(`REPLACE INTO ${table} (setting_name, setting_value) VALUES ('smtppw', '')`);
        await openSystemSettings(page);
        await openSystemSettings(other);
        await type(other, 'smtppw', 'SmokeSecret1');
        await type(other, 'smoke_set_text', 'theirs plugin');
        await type(other, 'tinymce7_body_id', 'smoke-theirs-id');
        await save(other);
        const theirPassword = row('smtppw');
        const checkbox = page.locator('#evoShellModalBody [name="api_public_tvs[]"]').first();
        await checkbox.evaluate(el => { el.checked = true; el.dispatchEvent(new Event('change', { bubbles: true })); });
        await type(page, 'tinymce7_body_class', 'smoke-body');
        await type(page, 'smtppw', 'MineSecret1');
        const secret = await save(page);
        const html = await page.locator('#evoShellModalBody').innerHTML();
        const state = {
            body: await field(page, 'tinymce7_body_class').inputValue(),
            theirs: await field(page, 'tinymce7_body_id').inputValue(),
            checked: await checkbox.isChecked(),
            password: await field(page, 'smtppw').inputValue(),
        };
        const resave = await save(page);
        check('システム設定: パスワードは名前だけを知らせて値を出さず、ほかの入力を残し、保存し直しても相手の値を消さない',
            secret.includes('・') && !secret.includes('SmokeSecret1') && !html.includes('SmokeSecret1') && !html.includes('MineSecret1')
            && !html.includes(theirPassword) && state.body === 'smoke-body' && state.checked && /^\*+$/.test(state.password)
            && resave === '' && theirPassword !== '' && row('smtppw') === theirPassword && row('tinymce7_body_class') === 'smoke-body'
            && row('api_public_tvs') !== '',
            JSON.stringify({ secret, state, resave, kept: row('smtppw') === theirPassword }));
        check('システム設定: プラグインの欄は設定キーで知らせ、evo()->config を読んで描く欄（TinyMCE 7）は今の値を出す',
            secret.includes('・smoke_set_text') && secret.includes('・tinymce7_body_id') && state.theirs === 'smoke-theirs-id',
            JSON.stringify({ secret, state }));

        // 控えが残っていないとき（ログインし直したなど）は、入力を残して知らせる
        await openSystemSettings(page);
        await type(page, 'site_name', 'smoke unknown');
        await page.locator('#evoShellModalBody [name="settings_snapshot"]').evaluate(el => { el.value = 'lost'; });
        const lost = await save(page);
        const left = await field(page, 'site_name').inputValue();
        const retried = await save(page);
        check('システム設定: 表示したときの値を確かめられないときは、入力を残して知らせ、もう一度の保存は通る',
            lost !== '' && !lost.includes('・') && left === 'smoke unknown' && retried === '' && row('site_name') === 'smoke unknown',
            JSON.stringify({ lost, left, retried }));

        // 2 つのタブは、それぞれの表示で比べる
        const tab = await page.context().newPage();
        await openSystemSettings(page);
        await openSystemSettings(tab);
        await type(tab, 'site_name', 'smoke tab');
        const tabSaved = await save(tab);
        const tabRefused = await save(page);
        check('システム設定: 同じ利用者の 2 つのタブでも、古い表示の保存は断る', tabSaved === '' && tabRefused !== '' && row('site_name') === 'smoke tab',
            JSON.stringify({ tabSaved, tabRefused }));
        await tab.close();
        await type(page, 'site_slogan', original);
    } finally {
        if (other) {
            await other.context().close();
        }
        sql(`DELETE FROM ${table}; INSERT INTO ${table} SELECT * FROM ${backup}; DROP TABLE ${backup}`);
        sql(`DELETE FROM ${t('manager_users')} WHERE username='smoke_other'; DELETE FROM ${t('user_attributes')} WHERE email='smoke_other@example.com'`);
        if (madeTv) {
            sql(`DELETE FROM ${t('site_tmplvars')} WHERE name='smoke_tv'`);
        }
        await refreshCache(await page.context().newPage());
    }
}

// ブラウザの「戻る」は、背後の画面を変えずに設定のモーダルを閉じる
async function checkHistory(page, check) {
    const state = () => page.evaluate(() => {
        const overlay = document.getElementById('evoShellModalOverlay');
        const draft = document.querySelector('#mainPane [name="pagetitle"]');
        return {
            open: !!overlay && !overlay.classList.contains('hidden'),
            confirm: document.querySelectorAll('dialog.evo-dialog-confirm[open]').length,
            value: document.querySelector('#evoShellModalBody [name="site_name"]')?.value ?? null,
            url: location.search,
            draft: draft ? draft.value : null,
            length: history.length,
            entry: Boolean(history.state && history.state.evoModal),
        };
    });
    const settle = async () => {
        await page.waitForTimeout(700);
        await waitForIdle(page);
    };
    const move = async delta => {
        await page.evaluate(delta => history.go(delta), delta);
        await settle();
    };
    const opened = () => page.waitForSelector('#evoShellModalBody #settingsScreen[data-reset-ready]').then(settle);
    const openMenu = async () => {
        await page.evaluate(() => document.querySelector('a[href="index.php?a=17"]').click());
        await opened();
    };
    const type = value => page.evaluate(value => {
        const input = document.querySelector('#evoShellModalBody [name="site_name"]');
        input.value = value;
        input.dispatchEvent(new Event('input', { bubbles: true }));
    }, value);
    const answer = async ok => {
        await page.click(`dialog.evo-dialog-confirm[open] .evo-dialog-${ok ? 'ok' : 'cancel'}`);
        await settle();
    };
    const screen = async url => {
        await page.evaluate(url => EvoShell.navigate(url), url);
        await page.waitForURL(current => current.href.includes(url));
        await settle();
    };

    for (const [width, height] of [[1280, 820], [375, 720]]) {
        const where = width < 640 ? '（スマートフォンの幅）' : '';
        await page.setViewportSize({ width, height });
        await page.goto(config.manager + 'index.php?a=2');
        await waitForIdle(page);
        await screen('index.php?a=75');
        await screen('index.php?a=27&id=1');
        await page.fill('#mainPane [name="pagetitle"]', 'smoke draft');

        await openMenu();
        const pushed = await state();
        await move(-1);
        const back = await state();
        await move(1);
        await opened().catch(() => {});
        const forward = await state();
        check(`システム設定: 「戻る」でモーダルを閉じ、背後と書きかけは変えない。「進む」で開き直す${where}`,
            pushed.open && pushed.entry && !back.open && back.url === '?a=27&id=1' && back.draft === 'smoke draft' && !back.confirm
            && forward.open && forward.entry && forward.url === '?a=27&id=1' && forward.draft === 'smoke draft' && forward.length === pushed.length,
            JSON.stringify({ pushed, back, forward }));

        await type('smoke back');
        await move(-1);
        const asked = await state();
        await move(-1);
        const twice = await state();
        await answer(false);
        const stayed = await state();
        await move(-1);
        await answer(true);
        const discarded = await state();
        check(`システム設定: 未保存で「戻る」と確認を出し、やめると入力も履歴もそのまま。確認中の「戻る」でも壊れない${where}`,
            asked.open && asked.confirm === 1 && asked.entry && twice.open && twice.confirm === 1 && twice.entry && twice.url === '?a=27&id=1'
            && !stayed.confirm && stayed.open && stayed.value === 'smoke back' && stayed.entry && stayed.length === pushed.length
            && !discarded.open && !discarded.entry && discarded.url === '?a=27&id=1' && discarded.draft === 'smoke draft',
            JSON.stringify({ asked, twice, stayed, discarded }));

        // 閉じ方のどれでも、積んだ履歴は残らない（次の「戻る」で、すぐ前の画面へ移る）
        const closers = {
            '×': () => page.click('.evo-modal-close'),
            Esc: () => page.keyboard.press('Escape'),
            背景: width < 640 ? null : () => page.mouse.click(5, 300),
            キャンセル: () => page.click('#evoShellModalFooter li:not(.primary) a'),
        };
        const left = {};
        for (const [name, close] of Object.entries(closers)) {
            if (!close) {
                continue;
            }
            await openMenu();
            await close();
            await settle();
            const closed = await state();
            left[name] = !closed.open && !closed.entry && closed.url === '?a=27&id=1' && closed.draft === 'smoke draft';
        }
        await openMenu();
        await page.click(SAVE);
        await settle();
        await opened();
        await page.click(SAVE);
        await settle();
        await opened();
        const savedTwice = await state();
        await page.click('.evo-modal-close');
        await settle();
        await page.evaluate(() => { window.documentDirty = false; });
        await move(-1);
        const previous = await state();
        check(`システム設定: 保存を繰り返しても履歴は増えず、閉じたあとの「戻る」は 1 回で前の画面へ移る${where}`,
            Object.values(left).every(Boolean) && savedTwice.open && savedTwice.length === pushed.length && previous.url === '?a=75' && !previous.open,
            JSON.stringify({ left, savedTwice, previous }));

        // モーダルの中のリンク
        await openMenu();
        await page.evaluate(() => document.querySelector('.settings-content').insertAdjacentHTML('afterbegin', '<a id="smokeLink" href="index.php?a=76">x</a>'));
        await page.click('#smokeLink');
        await page.waitForURL(/a=76/);
        await settle();
        const linked = await state();
        await move(-1);
        const beforeLink = await state();
        check(`システム設定: モーダルの中のリンクで移ったあとも、「戻る」は 1 回で前の画面へ移る${where}`,
            !linked.open && linked.url === '?a=76' && beforeLink.url === '?a=75' && !beforeLink.open, JSON.stringify({ linked, beforeLink }));

        // URL を直接開いたとき
        await page.goto(config.manager + 'index.php?a=75');
        await waitForIdle(page);
        await openSystemSettings(page);
        await settle();
        const direct = await state();
        await move(-1);
        const dashboard = await state();
        const cards = await page.locator('#mainPane .dashboard').count();
        await move(-1);
        const outside = await state();
        check(`システム設定: URL を直接開いたモーダルは「戻る」でダッシュボードを残して閉じ、次の「戻る」で前のページへ移る${where}`,
            direct.open && direct.url === '?open=settings' && !dashboard.open && dashboard.url === '' && cards === 1
            && outside.url === '?a=75' && !outside.open, JSON.stringify({ direct, dashboard, outside }));

        // モーダルを開いたまま再読み込みしても、履歴を増やさず開き直す
        await screen('index.php?a=76');
        await openMenu();
        const before = await state();
        // Playwright の Firefox の reload() は、履歴の項目を積み直すので、画面から読み直す
        await Promise.all([page.waitForEvent('load'), page.evaluate(() => { setTimeout(() => location.reload(), 0); })]);
        await opened();
        const reloaded = await state();
        await page.click('.evo-modal-close');
        await settle();
        const closedAfter = await state();
        check(`システム設定: 開いたまま再読み込みすると開き直し、履歴は増えない${where}`,
            reloaded.open && reloaded.length === before.length && !closedAfter.open && !closedAfter.entry && closedAfter.url === '?a=76',
            JSON.stringify({ before, reloaded, closedAfter }));
    }
    await page.setViewportSize({ width: 1280, height: 720 });
}

// 設定を 1 つ保存しても戻せるように、表を控えて戻す
async function withSettingsBackup(page, fn) {
    const table = t('system_settings');
    const backup = t('smoke_settings_guard');
    sql(`DROP TABLE IF EXISTS ${backup}; CREATE TABLE ${backup} AS SELECT * FROM ${table}`);
    try {
        await fn();
    } finally {
        await page.unrouteAll({ behavior: 'ignoreErrors' });
        sql(`DELETE FROM ${table}; INSERT INTO ${table} SELECT * FROM ${backup}; DROP TABLE ${backup}`);
        await refreshCache(await page.context().newPage());
    }
}

const dialogText = page => page.locator('dialog.evo-dialog[open] .evo-dialog-message').textContent({ timeout: 5000 }).catch(() => '');

const isModalOpen = page => page.evaluate(() => {
    const overlay = document.getElementById('evoShellModalOverlay');
    return !!overlay && !overlay.classList.contains('hidden');
});

// 本文の画面を開き直してから、メニューから設定を開く
const gotoScreen = async (page, query) => {
    const leave = dialog => dialog.accept().catch(() => {});
    page.on('dialog', leave);
    await page.goto(config.manager + query);
    await waitForIdle(page);
    page.off('dialog', leave);
};
const openFromShell = async page => {
    await page.evaluate(() => EvoShell.navigate('index.php?a=17'));
    await page.waitForSelector('#evoShellModalBody #settingsScreen[data-reset-ready]');
    await waitForIdle(page);
};
const fillModal = (page, name, value) => page.evaluate(([name, value]) => {
    const field = document.querySelector(`#evoShellModalBody [name="${name}"]`);
    field.value = value;
    field.dispatchEvent(new Event('input', { bubbles: true }));
}, [name, value]);

// GET・POST の要求を止めておき、release() で送る
async function holdRequests(page, match) {
    const held = [];
    await page.route('**/index.php*', route => (match(route.request()) ? held.push(route) : route.continue()));
    return {
        count: () => held.length,
        release: async () => {
            const route = held.shift();
            const finished = page.waitForEvent('requestfinished', { predicate: request => request === route.request() });
            await route.continue();
            await finished;
            await page.waitForTimeout(700);
        },
    };
}

// 背後の入力を失わないための確かめ
async function checkGuards(page, check) {
    const row = name => sql(`SELECT setting_value FROM ${t('system_settings')} WHERE setting_name='${name}'`);
    const isPost = request => request.method() === 'POST';
    const isSettingsGet = request => request.method() === 'GET' && /[?&]a=17(&|$)/.test(request.url());
    const draft = () => page.locator('#mainPane [name="pagetitle"]').inputValue().catch(() => null);
    const replaced = () => page.locator('#mainPane [name="repl_before"]').inputValue().catch(() => null);

    // 管理画面の URL の名前を変える保存は、背後に書きかけがあれば送らない
    await withSettingsBackup(page, async () => {
        await gotoScreen(page, 'index.php?a=27&id=1');
        await page.fill('#mainPane [name="pagetitle"]', 'smoke draft');
        await openFromShell(page);
        await fillModal(page, 'manager_url_name', 'smokemanager');
        let posted = 0;
        await page.route('**/index.php*', route => {
            if (!isPost(route.request())) {
                return route.continue();
            }
            posted++;
            return route.abort();
        });
        await page.click(SAVE);
        const message = await dialogText(page);
        await page.click('dialog.evo-dialog[open] .evo-dialog-ok').catch(() => {});
        const kept = await page.locator('#evoShellModalBody [name="manager_url_name"]').inputValue();
        check('システム設定: 背後に書きかけがあるときは、管理画面の URL の名前を変える保存を送らず、知らせる',
            posted === 0 && message !== '' && kept === 'smokemanager' && await draft() === 'smoke draft',
            JSON.stringify({ posted, message, kept }));
        await page.evaluate(() => { EvoShell.closeModal({ reloadMain: false }); window.documentDirty = false; });
    });

    // 同じ id が背後にあっても、モーダルの中のラベルと getElementById は、中の要素を指す
    await gotoScreen(page, 'index.php?a=12&id=1');
    await openFromShell(page);
    const ids = await page.evaluate(() => {
        const body = document.getElementById('evoShellModalBody');
        const pane = document.getElementById('mainPane');
        const inner = [...body.querySelectorAll('[id]')].map(el => el.id);
        const shared = inner.filter(id => pane.querySelector(`#${CSS.escape(id)}`));
        const outside = shared.filter(id => !body.contains(document.getElementById(id)));
        const labels = [...body.querySelectorAll('label[for]')].filter(label => label.control && !body.contains(label.control));
        return { shared: shared.length, outside, labels: labels.map(label => label.htmlFor) };
    });
    await page.evaluate(() => EvoShell.closeModal({ reloadMain: false }));
    const closedActions = await page.evaluate(() => {
        const actions = document.getElementById('actions');
        return !!actions && !!actions.closest('#mainPane');
    });
    check('システム設定: 背後と同じ id があっても、モーダルの中のラベルと id は中の要素を指し、閉じると背後を指す',
        ids.shared > 0 && ids.outside.length === 0 && ids.labels.length === 0 && closedActions, JSON.stringify({ ...ids, closedActions }).slice(0, 500));

    // 断片でない応答が返っても、画面を置き換えない
    for (const [status, body] of [[403, '<html><body><h1>Forbidden (WAF)</h1></body></html>'], [500, '']]) {
        await gotoScreen(page, 'index.php?a=27&id=1');
        await page.fill('#mainPane [name="pagetitle"]', 'smoke draft');
        await openFromShell(page);
        await fillModal(page, 'site_name', 'smoke blocked');
        await page.route('**/index.php*', route => (isPost(route.request())
            ? route.fulfill({ status, contentType: 'text/html', body }) : route.continue()));
        await page.click(SAVE);
        const message = await dialogText(page);
        await page.click('dialog.evo-dialog[open] .evo-dialog-ok', { timeout: 3000 }).catch(() => {});
        const kept = await page.locator('#evoShellModalBody [name="site_name"]').inputValue({ timeout: 3000 }).catch(() => null);
        check(`システム設定: 保存に断片でない応答（${status}）が返っても、設定の入力と背後の書きかけを残して知らせる`,
            message !== '' && kept === 'smoke blocked' && await draft() === 'smoke draft', JSON.stringify({ message, kept }));
        await page.unrouteAll();
        await page.evaluate(() => { window.EvoShell?.closeModal({ reloadMain: false }); window.documentDirty = false; });
    }

    // 未保存の印を追わない画面の入力も、設定を閉じたときに取り直して消さない
    await withSettingsBackup(page, async () => {
        await gotoScreen(page, 'index.php?a=83');
        await page.fill('#mainPane [name="repl_before"]', 'smoke replace');
        await openFromShell(page);
        await fillModal(page, 'site_name', 'smoke behind');
        await saveModal(page);
        await page.click('.evo-modal-close');
        await page.waitForTimeout(700);
        await waitForIdle(page);
        check('システム設定: 背後で入力していたら、設定を保存して閉じても取り直さない',
            await replaced() === 'smoke replace' && row('site_name') === 'smoke behind', JSON.stringify({ value: await replaced() }));
    });

    // 閉じて「進む」で開き直している途中に、保存の応答（管理画面ごとの読み直し）が届く
    await withSettingsBackup(page, async () => {
        await gotoScreen(page, 'index.php?a=2');
        await openFromShell(page);
        const open = await page.locator('#evoShellModalBody [name="tree_pane_open_default"]:checked').inputValue();
        await page.evaluate(value => {
            const radio = document.querySelector(`#evoShellModalBody [name="tree_pane_open_default"][value="${value}"]`);
            radio.checked = true;
            radio.dispatchEvent(new Event('change', { bubbles: true }));
        }, open === '1' ? '0' : '1');
        await page.evaluate(() => { window.smokeLoaded = true; });
        const held = await holdRequests(page, request => isPost(request) || isSettingsGet(request));
        await page.click(SAVE);
        await page.waitForTimeout(500);
        await page.click('.evo-modal-close');
        await page.click('dialog.evo-dialog-confirm[open] .evo-dialog-ok');
        await page.waitForTimeout(700);
        await page.evaluate(() => history.forward());
        await page.waitForTimeout(700);
        const waiting = held.count();
        await held.release();
        await held.release().catch(() => {});
        await page.waitForTimeout(1500);
        await waitForIdle(page);
        const reloaded = !await page.evaluate(() => window.smokeLoaded);
        check('システム設定: 閉じたあと開き直している途中に保存の応答が届いても、管理画面ごとの読み直しを行う',
            waiting === 2 && reloaded, JSON.stringify({ waiting, reloaded }));
    });

    // 「進む」で開き直し、中身が届く前に「戻る」
    await gotoScreen(page, 'index.php?a=83');
    await page.fill('#mainPane [name="repl_before"]', 'smoke replace');
    await openFromShell(page);
    await page.evaluate(() => history.back());
    await page.waitForTimeout(700);
    const natives = [];
    const accept = dialog => {
        natives.push(dialog.type());
        dialog.accept().catch(() => {});
    };
    page.on('dialog', accept);
    const held = await holdRequests(page, isSettingsGet);
    await page.evaluate(() => history.forward());
    await page.waitForTimeout(500);
    await page.evaluate(() => history.back());
    await page.waitForTimeout(700);
    await held.release().catch(() => {});
    await waitForIdle(page);
    page.off('dialog', accept);
    await page.unrouteAll();
    const state = { value: await replaced(), open: await isModalOpen(page), natives };
    check('システム設定: 開き直している中身が届く前に「戻る」を押しても、背後に触らず、モーダルは出ない',
        state.value === 'smoke replace' && !state.open && natives.length === 0, JSON.stringify(state));

    // 断ってから出し直すまでの間の、ほかの保存
    await withSettingsBackup(page, async () => {
        await openSystemSettings(page);
        await fillModal(page, 'site_slogan', 'smoke slogan');
        await fillModal(page, 'emailsender', 'smoke-bad');
        await page.route('**/index.php*', async route => {
            if (!isPost(route.request())) {
                return route.continue();
            }
            const rejected = await route.fetch({ maxRedirects: 0 });
            sql(`UPDATE ${t('system_settings')} SET setting_value='smoke between' WHERE setting_name='site_name'`);
            const next = await page.request.get(new URL(rejected.headers().location, route.request().url()).href,
                { headers: { 'X-Requested-With': 'XMLHttpRequest', 'X-Evo-Shell': '1' } });
            return route.fulfill({ response: next });
        });
        await saveModal(page);
        await page.click('dialog.evo-dialog[open] .evo-dialog-ok');
        await page.unrouteAll();
        await page.waitForSelector('#evoShellModalBody #settingsScreen[data-reset-ready]');
        await fillModal(page, 'emailsender', 'smoke@example.com');
        await saveModal(page);
        const message = await dialogText(page);
        await page.click('dialog.evo-dialog[open] .evo-dialog-ok', { timeout: 3000 }).catch(() => {});
        check('システム設定: 断ってから出し直すまでの間に入った保存を、次の保存で黙って上書きしない',
            message !== '' && row('site_name') === 'smoke between', JSON.stringify({ message, name: row('site_name') }));
        await page.evaluate(() => EvoShell.closeModal({ reloadMain: false }));
    });

    // 見出しを、モーダルの名前にする
    await openSystemSettings(page);
    const named = await page.evaluate(() => {
        const label = document.getElementById(document.getElementById('evoShellModal').getAttribute('aria-labelledby'));
        return [!!label && !!label.closest('#evoShellModalHeader'), label ? label.textContent.trim() : ''];
    });
    check('システム設定: モーダルの名前は、見出し', named[0] && named[1] !== '', JSON.stringify(named));
}

// 画面の JS が値を入れた欄と、背後の操作のできなさ・キーボード・エラーの応答
async function checkBehind(page, check) {
    const save = async () => {
        await fillModal(page, 'site_name', 'smoke behind');
        await saveModal(page);
        await page.click('.evo-modal-close');
        await page.waitForTimeout(700);
        await waitForIdle(page);
    };
    // ピッカーやツリーで選んだ値を入れる関数を、画面から呼ぶ
    for (const [label, query, pick, value] of [
        ['ユーザーの写真', 'index.php?a=12&id=1', () => window.SetUrl('content/images/smoke.png'), () => document.userform.photo.value],
        ['モジュールのアイコン', 'index.php?a=107', () => window.SetUrl('content/images/smoke.png'), () => document.mutate.icon.value],
        ['移動先', 'index.php?a=51&id=2', () => window.setMoveValue(1, 'smoke'), () => document.querySelector('[data-move-form]').elements.new_parent.value],
    ]) {
        await withSettingsBackup(page, async () => {
            await gotoScreen(page, query);
            await page.evaluate(pick);
            const picked = await page.evaluate(value);
            const dirty = await page.evaluate(() => window.documentDirty);
            await openFromShell(page);
            await save();
            const kept = await page.evaluate(value).catch(() => null);
            check(`システム設定: 画面の JS が値を入れた欄（${label}）は未保存になり、設定を保存して閉じても残る`,
                picked !== '' && dirty && kept === picked, JSON.stringify({ picked, dirty, kept }));
            await page.evaluate(() => { window.documentDirty = false; });
        });
    }

    // 編集のフォームが無い画面は、取り直して保存した内容を反映する
    await withSettingsBackup(page, async () => {
        await gotoScreen(page, 'index.php?a=2');
        await page.evaluate(() => { document.querySelector('#mainPane').firstElementChild.smokeOld = true; });
        await openFromShell(page);
        await save();
        const old = await page.evaluate(() => !!document.querySelector('#mainPane').firstElementChild.smokeOld);
        check('システム設定: 編集のフォームが無い画面は、設定を保存して閉じると取り直す', !old, JSON.stringify({ old }));
    });

    // 保存が致命的エラー（X-Evo-Pane つきの 500）になった場合
    const fail = body => page.route('**/index.php*', route => (route.request().method() === 'POST'
        ? route.fulfill({ status: 500, contentType: 'text/html', headers: { 'X-Evo-Pane': '1' }, body }) : route.continue()));
    await gotoScreen(page, 'index.php?a=83');
    await page.fill('#mainPane [name="repl_before"]', 'smoke replace');
    await openFromShell(page);
    await fillModal(page, 'site_name', 'smoke fatal');
    await fail('<div><button type="button">セーフモードで表示</button></div>');
    await page.click(SAVE);
    const silent = await dialogText(page);
    await page.click('dialog.evo-dialog[open] .evo-dialog-ok', { timeout: 3000 }).catch(() => {});
    const typed = await page.locator('#evoShellModalBody [name="site_name"]').inputValue({ timeout: 3000 }).catch(() => null);
    check('システム設定: 保存に文の無いエラーの応答が返っても、入力を残して知らせる',
        silent !== '' && typed === 'smoke fatal', JSON.stringify({ silent, typed }));
    await page.unrouteAll();
    // 前の確かめが失敗して画面が置き換わっていたら、開き直して続ける
    if (typed === null) {
        await gotoScreen(page, 'index.php?a=83');
        await page.fill('#mainPane [name="repl_before"]', 'smoke replace');
        await openFromShell(page);
    }
    await fail('<p>Fatal error: smoke</p>');
    await page.click(SAVE);
    await page.waitForTimeout(1000);
    await waitForIdle(page);
    const shown = await page.locator('#evoShellModalBody').textContent();
    let fetched = 0;
    const count = request => { fetched += /[?&]a=83(&|$)/.test(request.url()) ? 1 : 0; };
    page.on('request', count);
    await page.evaluate(() => history.back());
    await page.waitForTimeout(1000);
    await waitForIdle(page);
    page.off('request', count);
    await page.unrouteAll();
    const after = { open: await isModalOpen(page), value: await page.locator('#mainPane [name="repl_before"]').inputValue().catch(() => null), fetched };
    check('システム設定: 保存がエラーになったあとの「戻る」は、背後に触らずモーダルを閉じる',
        shown.includes('Fatal error: smoke') && !after.open && after.value === 'smoke replace' && after.fetched === 0, JSON.stringify(after));

    // 開いているあいだは背後を操作できず、Tab で抜けない。どの閉じ方でも元に戻る
    const behind = () => page.evaluate(() => ['#topMenu', '#evoActivityBar', '#evoSidebar', '#mainPane']
        .map(selector => document.querySelector(selector).inert));
    const escaped = async () => {
        const outside = [];
        for (let i = 0; i < 40; i++) {
            await page.keyboard.press('Tab');
            const name = await page.evaluate(() => document.activeElement.closest('#topMenu, #evoActivityBar, #evoSidebar, #mainPane, #evoTreeResizer')?.id);
            if (name) {
                outside.push(name);
            }
        }
        return [...new Set(outside)];
    };
    const inModal = () => page.evaluate(() => !!document.activeElement.closest('#evoShellModal'));
    await gotoScreen(page, 'index.php?a=27&id=1');
    await page.locator('#mainPane [name="pagetitle"]').focus();
    await openFromShell(page);
    const opened = { inert: await behind(), dirty: await page.evaluate(() => window.documentDirty), focus: await inModal(), outside: await escaped() };
    await withSettingsBackup(page, async () => {
        await saveModal(page);
        await page.waitForTimeout(700);
        opened.saved = await behind();
        await page.click('.evo-modal-close');
        await page.waitForTimeout(500);
    });
    const closed = await behind();
    check('システム設定: 開いているあいだは背後を操作できず、Tab で抜けない。保存でメニューを読み直しても同じで、閉じると戻る',
        opened.inert.every(Boolean) && !opened.dirty && opened.focus && opened.outside.length === 0
        && opened.saved.every(Boolean) && !closed.some(Boolean), JSON.stringify({ ...opened, closed }));

    // 属性の無いモーダル（TV の並び順）も、キーボードだけで使える
    const tvs = [99801, 99802];
    sql(`REPLACE INTO ${t('site_tmplvars')} (id, type, name, caption) VALUES ${tvs.map(id => `(${id}, 'text', 'smoke_${id}', 'smoke')`).join()};
        REPLACE INTO ${t('site_tmplvar_templates')} (tmplvarid, templateid, \`rank\`) VALUES ${tvs.map(id => `(${id}, 1, 1)`).join()}`);
    try {
        await gotoScreen(page, 'index.php?a=16&id=1');
        const link = page.locator('a[data-modal][href*="a=117"]');
        // 端まで来て回り込まないブラウザ（自動操作の Firefox）もあるので、戻る向きでも探す
        const tabTo = async text => {
            for (let i = 0; i < 60; i++) {
                if (await page.evaluate(text => document.activeElement.textContent.trim() === text
                    && !!document.activeElement.closest('#evoShellModal'), text)) {
                    return true;
                }
                await page.keyboard.press(i < 30 ? 'Tab' : 'Shift+Tab');
            }
            return false;
        };
        // 並び順の入口は、テンプレート変数のタブの中
        await link.evaluate(el => el.closest('.tab-page')?.tabPage?.tab.click());
        await link.focus();
        await page.keyboard.press('Enter');
        await page.waitForSelector('#evoShellModalBody .sortableList');
        await waitForIdle(page);
        const first = { inert: await behind(), focus: await inModal(), outside: await escaped() };
        const label = (await page.locator('#evoShellModalFooter li a').first().textContent()).trim();
        const reached = await tabTo(label);
        await Promise.all([page.waitForResponse(res => res.request().method() === 'POST'), page.keyboard.press('Enter')]);
        await page.waitForTimeout(700);
        await waitForIdle(page);
        const saved = { focus: await inModal(), inert: await behind() };
        await page.keyboard.press('Escape');
        await page.waitForTimeout(500);
        const closed = { open: await isModalOpen(page), inert: await behind(), back: await link.evaluate(el => el === document.activeElement).catch(() => false) };
        check('モーダル: TV の並び順をキーボードだけで開いて保存して閉じる。開いているあいだは背後へ移らない',
            first.inert.every(Boolean) && first.focus && first.outside.length === 0 && reached && saved.focus && saved.inert.every(Boolean)
            && !closed.open && !closed.inert.some(Boolean), JSON.stringify({ first, reached, saved, closed }));
    } finally {
        sql(`DELETE FROM ${t('site_tmplvar_templates')} WHERE tmplvarid IN (${tvs}); DELETE FROM ${t('site_tmplvars')} WHERE id IN (${tvs})`);
    }
}

// まだ設定を保存していないサイトは、ダッシュボードに設定を重ねて出す
async function checkNeverSaved(page, check) {
    await withSettingsBackup(page, async () => {
        sql(`DELETE FROM ${t('system_settings')} WHERE setting_name='settings_version'`);
        await refreshCache(page);
        await gotoScreen(page, 'index.php?a=2');
        await page.waitForSelector('#evoShellModalBody #settingsScreen[data-reset-ready]', { timeout: 10000 }).catch(() => {});
        const state = [await isModalOpen(page), new URL(page.url()).search, await page.locator('#mainPane .dashboard').count()];
        check('システム設定: 一度も保存していないサイトは、ダッシュボードの上に設定を出す', state.join() === 'true,?open=settings,1', state.join());
    });
}

// 設定の権限が無い人には、空のモーダルを残さない
async function checkForbidden(browser, page, check) {
    const user = 'smoke_noperm';
    const clear = () => sql(`DELETE FROM ${t('manager_users')} WHERE username='${user}'; DELETE FROM ${t('user_attributes')} WHERE email='${user}@example.com'; DELETE FROM ${t('user_roles')} WHERE name='${user}'`);
    let other = null;
    try {
        clear();
        // 管理者の次の役割を写して、設定の権限だけを外した役割を作る
        sql(`CREATE TEMPORARY TABLE smoke_role AS SELECT * FROM ${t('user_roles')} WHERE id=2; UPDATE smoke_role SET id=0, name='${user}', settings=0; INSERT INTO ${t('user_roles')} SELECT * FROM smoke_role`);
        const role = sql(`SELECT id FROM ${t('user_roles')} WHERE name='${user}'`);
        sql(`INSERT INTO ${t('manager_users')} (username, password) VALUES ('${user}', '${passwordHash(config.adminPassword)}');
            INSERT INTO ${t('user_attributes')} (internalKey, fullname, role, email) VALUES (LAST_INSERT_ID(), '${user}', ${Number(role)}, '${user}@example.com')`);
        await refreshCache(page);
        other = await login(browser, user);
        const outcome = {};
        for (const [name, open] of [
            ['shell', () => other.evaluate(() => EvoShell.navigate('index.php?a=17'))],
            ['a=17', () => other.goto(config.manager + 'index.php?a=17')],
            ['open=settings', () => other.goto(config.manager + 'index.php?a=2&open=settings')],
        ]) {
            await other.goto(config.manager + 'index.php?a=2');
            await waitForIdle(other);
            await open();
            await other.waitForSelector('dialog.evo-dialog[open]', { timeout: 10000 }).catch(() => {});
            await waitForIdle(other);
            outcome[name] = {
                warned: await other.locator('dialog.evo-dialog[open]').count() > 0,
                modal: await isModalOpen(other),
                form: await other.locator('form[name="settings"]').count(),
            };
        }
        check('システム設定: 権限の無い人には、設定を出さず、空のモーダルも残さない',
            outcome.shell.warned && outcome['a=17'].warned && Object.values(outcome).every(o => !o.modal && o.form === 0), JSON.stringify(outcome));
    } finally {
        if (other) {
            await other.context().close();
        }
        clear();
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
        await checkConflict(browser, page, check);
        await checkHistory(page, check);
        await checkGuards(page, check);
        await checkBehind(page, check);
        await checkNeverSaved(page, check);
        await checkForbidden(browser, page, check);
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
            && !/smoke_set_(text|list|tail|kept)|old_template|_default|csrf_token|settings_snapshot|reload_/.test(logs), logs.slice(0, 400));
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
