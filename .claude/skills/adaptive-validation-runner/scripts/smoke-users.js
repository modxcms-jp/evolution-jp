// 管理ユーザー・ウェブユーザー・グループの保存で、受け取れない入力を断るときのスモーク。smoke.js から呼ばれる。これだけを流すとき:
//   NODE_PATH=<作業用>/node_modules node .claude/skills/adaptive-validation-runner/scripts/smoke-users.js
// 長すぎる値では何も保存せず入力を残すこと（#2681）、すでにあるグループの名前ではエラーの画面にせず元の画面で知らせること（#2682）を確かめる
const { config, sql, login } = require('./lib');

const waitForIdle = page => page.waitForLoadState('networkidle').catch(() => {});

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
