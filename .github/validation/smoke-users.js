// 管理ユーザー・ウェブユーザー・グループ・ロールの保存で、受け取れない入力を断るときのスモーク。smoke.js から呼ばれる。これだけを流すとき:
//   NODE_PATH=<作業用>/node_modules node .github/validation/smoke-users.js
// 長すぎる値では何も保存せず入力を残すこと（#2681）、すでにあるグループの名前ではエラーの画面にせず元の画面で知らせること（#2682）、
// ロールの保存を断るときに入力を残して知らせること（#2701）を確かめる
const { config, sql, login, waitForIdle } = require('./lib');

const table = name => config.tablePrefix + name;
const USER = 'smoke-profile';
const GROUP = 'smoke <b>"group"';
const OTHER = 'smoke other';
const quoted = GROUP.replace(/'/g, "''");
const KINDS = [
    { label: '管理ユーザー', create: 11, users: 'manager_users', attributes: 'user_attributes' },
    { label: 'ウェブユーザー', create: 87, users: 'web_users', attributes: 'web_user_attributes' },
];
const GROUPS = [
    { label: '管理操作グループ', screen: 40, userGroups: 'membergroup_names' },
    { label: 'ウェブのグループ', screen: 91, userGroups: 'webgroup_names' },
];

function cleanUp() {
    for (const { users, attributes } of KINDS) {
        sql(`DELETE a FROM ${table(attributes)} a JOIN ${table(users)} u ON u.id=a.internalKey WHERE u.username='${USER}';
            DELETE FROM ${table(users)} WHERE username='${USER}'`);
    }
    for (const name of ['membergroup_names', 'webgroup_names', 'documentgroup_names']) {
        sql(`DELETE FROM ${table(name)} WHERE name IN ('${quoted}', '${OTHER}')`);
    }
    sql(`DELETE FROM ${table('user_roles')} WHERE name IN ('${quoted}', '${OTHER}')`);
}

async function checkUsers(browser, check) {
    const settings = table('system_settings');
    const original = sql(`SELECT setting_value FROM ${settings} WHERE setting_name='use_udperms'`);
    cleanUp();
    const page = await login(browser);
    const open = async query => {
        await page.goto(`${config.manager}index.php?${query}`);
        await waitForIdle(page);
    };
    // 知らせは、ブラウザの alert() か EvoDialog で出る。押して閉じ、文を返す
    const alerts = [];
    page.on('dialog', dialog => {
        alerts.push(dialog.message());
        dialog.accept().catch(() => {});
    });
    const submit = async action => {
        alerts.length = 0;
        await action();
        await page.waitForTimeout(1000);
        await waitForIdle(page);
        const opened = page.locator('dialog[open]');
        if (await opened.count()) {
            alerts.push(await opened.first().innerText());
            await page.keyboard.press('Escape');
            await waitForIdle(page);
        }
        return alerts.join(' / ');
    };
    try {
        sql(`REPLACE INTO ${settings} (setting_name, setting_value) VALUES ('use_udperms', '1')`);

        for (const kind of KINDS) {
            await open(`a=${kind.create}`);
            const fill = values => page.evaluate(values => {
                for (const [name, value] of Object.entries(values)) {
                    const field = document.querySelector(`#mainPane [name="${name}"]`);
                    field.removeAttribute('maxlength'); // 画面の上限を通り抜けた値でも、保存の側で断る
                    field.value = value;
                }
            }, values);
            const save = () => submit(() => page.evaluate(() => document.querySelector('#mainPane [name="state"]').form.requestSubmit()));
            const limit = await page.getAttribute('#mainPane [name="state"]', 'maxlength');
            await fill({ newusername: USER, email: 'smoke-profile@example.com', fullname: '長さの確認', state: 'あ'.repeat(26) });
            const message = await save();
            const rows = sql(`SELECT COUNT(*) FROM ${table(kind.users)} WHERE username='${USER}'`);
            const kept = await page.locator('#mainPane [name="fullname"]').inputValue().catch(() => '');
            check(`${kind.label}: 都道府県が長すぎると、何も保存せず、入力を残して知らせる`,
                limit === '25' && /都道府県.*25/.test(message) && rows === '0' && kept === '長さの確認',
                JSON.stringify({ limit, message, rows, kept }));
            cleanUp();
        }

        for (const { label, screen, userGroups } of GROUPS) {
            const problems = [];
            for (const [field, names] of [['newusergroup', userGroups], ['newdocgroup', 'documentgroup_names']]) {
                sql(`DELETE FROM ${table(names)} WHERE name='${quoted}'`);
                // 1 回目は作れる。2 回目の同じ名前と、空の名前は断る
                for (const [value, expected] of [[GROUP, ''], [GROUP, `「${GROUP}」`], ['', 'グループ名を入力']]) {
                    await open(`a=${screen}`);
                    const message = await submit(() => page.evaluate(([field, value]) => {
                        const input = document.querySelector(`#mainPane [name="${field}"]`);
                        input.value = value;
                        input.form.requestSubmit();
                    }, [field, value]));
                    const back = await page.locator('#mainPane [name="newusergroup"]').count() === 1;
                    if (!back || (expected === '' ? message !== '' : !message.includes(expected))) {
                        problems.push({ field, value, back, message });
                    }
                }
                const rows = sql(`SELECT COUNT(*) FROM ${table(names)} WHERE name='${quoted}'`);
                if (rows !== '1') {
                    problems.push({ names, rows });
                }
            }
            // 名前の変更は、同じ名前のままなら通り、ほかのグループの名前なら断る
            sql(`INSERT INTO ${table(userGroups)} (name) VALUES ('${OTHER}')`);
            for (const [value, expected] of [[OTHER, ''], [GROUP, `「${GROUP}」`]]) {
                await open(`a=${screen}`);
                const message = await submit(() => page.evaluate(([from, to]) => {
                    const input = [...document.querySelectorAll('#mainPane [name="newgroupname"]')].find(field => field.value === from);
                    input.value = to;
                    input.form.requestSubmit();
                }, [OTHER, value]));
                const rows = sql(`SELECT COUNT(*) FROM ${table(userGroups)} WHERE name='${OTHER}'`);
                if (rows !== '1' || (expected === '' ? message !== '' : !message.includes(expected))) {
                    problems.push({ rename: value, rows, message });
                }
            }
            check(`${label}: すでにある名前と空の名前は、作る・名前を変えるときに断り、元の画面で知らせる`, problems.length === 0, JSON.stringify(problems));
        }

        // ロール。断られたあとの画面に、説明と、変えた権限のチェック（logs）が残る
        const roles = table('user_roles');
        const roleCount = () => sql(`SELECT COUNT(*) FROM ${roles}`);
        sql(`INSERT INTO ${roles} (name) VALUES ('${quoted}'), ('${OTHER}')`);
        const other = sql(`SELECT id FROM ${roles} WHERE name='${OTHER}'`).trim();
        const before = roleCount();
        const roleProblems = [];
        const long = 'あ'.repeat(256);
        for (const [query, name, description, expected] of [
            ['a=38', GROUP, '説明', `「${GROUP}」`], ['a=38', ' ', '説明', 'ロール名を入力'], ['a=38', 'smoke long', long, '255'],
            [`a=35&id=${other}`, GROUP, '説明', `「${GROUP}」`], [`a=35&id=${other}`, '', '説明', 'ロール名を入力'],
        ]) {
            await open(query);
            const state = () => page.evaluate(() => {
                const form = document.querySelector('#mainPane form.role-form');
                return form && JSON.stringify([form.elements.name.value, form.elements.description.value, form.elements.logs.value]);
            });
            await page.evaluate(([name, description]) => {
                const form = document.querySelector('#mainPane form.role-form');
                form.elements.description.removeAttribute('maxlength');
                form.elements.name.value = name;
                form.elements.description.value = description;
                form.querySelector('[data-permission="logs"]').click();
            }, [name, description]);
            const sent = await state();
            const message = await submit(() => page.evaluate(() => document.querySelector('#mainPane form.role-form').requestSubmit()));
            const kept = await state();
            if (!message.includes(expected) || kept !== sent) {
                roleProblems.push({ query, name, message: message.slice(0, 80), kept: (kept || '').slice(0, 80) });
            }
        }
        // 同じ名前のロールがすでにあっても、名前を変えない保存は通る
        sql(`UPDATE ${roles} SET name='${quoted}' WHERE id=${other}`);
        await open(`a=35&id=${other}`);
        await page.fill('#mainPane form.role-form [name=description]', 'smoke saved');
        const savedMessage = await submit(() => page.evaluate(() => document.querySelector('#mainPane form.role-form').requestSubmit()));
        const saved = sql(`SELECT description FROM ${roles} WHERE id=${other}`).trim();
        check('ロール: 使えない名前と長すぎる説明は、保存せず、入力を残して知らせる。名前を変えない保存は通る',
            roleProblems.length === 0 && roleCount() === before && saved === 'smoke saved' && savedMessage === '', JSON.stringify({ roleProblems, before, after: roleCount(), saved, savedMessage }));

        // 短いパスワードで保存しようとしたときは、送らずに、理由を 1 回だけ出す（#2767）
        await open('a=28');
        await page.fill('[data-password-input]', 'short');
        await page.locator('#mainPane .actionButtons a.default').click();
        const reasons = await page.locator('[data-password-note]:visible, [data-password-status]:visible').allInnerTexts();
        check('パスワード変更: 短いパスワードでは送らず、理由を 1 回だけ出す',
            reasons.filter(text => text.trim() !== '').length === 1, JSON.stringify(reasons));
    } finally {
        sql(original === ''
            ? `DELETE FROM ${settings} WHERE setting_name='use_udperms'`
            : `UPDATE ${settings} SET setting_value='${original}' WHERE setting_name='use_udperms'`);
        cleanUp();
        await page.context().close();
    }
}

module.exports = { checkUsers };

if (require.main === module) {
    (async () => {
        const browser = await require('playwright').chromium.launch();
        let failed = 0;
        try {
            await checkUsers(browser, (name, ok, detail = '') => {
                failed += ok ? 0 : 1;
                console.log(`${ok ? 'PASS' : 'FAIL'} ${name}${ok ? '' : ` (${detail})`}`);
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
