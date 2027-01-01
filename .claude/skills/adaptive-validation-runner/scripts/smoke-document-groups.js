// リソースの編集画面のドキュメントグループの欄のスモーク。smoke.js から呼ばれる。これだけを流すとき:
//   NODE_PATH=<作業用>/node_modules node .claude/skills/adaptive-validation-runner/scripts/smoke-document-groups.js
// テンプレートの切り替えで画面を開き直しても、選んだグループ・外したグループがそのまま残り、そのとおりに保存されること、
// 保存が断られて編集画面に戻っても残ること、新規でグループを変えずに親を選び直したときは、選び直した親のグループになることを確かめる
const { config, sql, login, waitForIdle, refreshCache } = require('./lib');

const t = name => config.tablePrefix + name;
const groups = { A: 99971, B: 99972 };
// 親のリソース（グループ A・B に 1 つずつ）と、グループ A の既存のリソース
const docs = { parentA: 99971, parentB: 99972, child: 99973 };
const savedTitle = 'smoke_docgroup_saved';

async function checkDocumentGroups(browser, check) {
    const groupIds = Object.values(groups).join();
    const docIds = Object.values(docs).join();
    const udperms = sql(`SELECT setting_value FROM ${t('system_settings')} WHERE setting_name='use_udperms'`).trim();
    const setUdperms = value => sql(value === '' ? `DELETE FROM ${t('system_settings')} WHERE setting_name='use_udperms'` : `REPLACE INTO ${t('system_settings')} (setting_name, setting_value) VALUES ('use_udperms', '${value}')`);
    const clear = () => {
        sql(`DELETE FROM ${t('document_groups')} WHERE document_group IN (${groupIds})`);
        sql(`DELETE FROM ${t('documentgroup_names')} WHERE id IN (${groupIds})`);
        sql(`DELETE FROM ${t('site_content')} WHERE id IN (${docIds}) OR pagetitle='${savedTitle}'`);
    };
    clear();
    const page = await login(browser);
    try {
        Object.entries(groups).forEach(([name, id]) => sql(`INSERT INTO ${t('documentgroup_names')} (id, name) VALUES (${id}, 'smoke_docgroup_${name}')`));
        Object.entries(docs).forEach(([name, id]) => {
            sql(`INSERT INTO ${t('site_content')} (id, pagetitle, alias, published, isfolder, template) VALUES (${id}, 'smoke_docgroup_${name}', 'smoke-docgroup-${id}', 1, 0, 1)`);
            sql(`INSERT INTO ${t('document_groups')} (document_group, document) VALUES (${name === 'parentB' ? groups.B : groups.A}, ${id})`);
        });
        setUdperms('1');
        await refreshCache(page);

        const open = async query => {
            await page.goto(config.manager + 'index.php?' + query);
            await waitForIdle(page);
        };
        const post = async run => {
            await Promise.all([
                page.waitForResponse(res => res.request().method() === 'POST' && /index\.php/.test(res.url()), { timeout: 15000 }),
                run(),
            ]);
            await waitForIdle(page);
        };
        // changes の checked はグループの選択、parent は親の選び直し。そのあとテンプレートを切り替えて、画面を開き直す
        const switchTemplate = ({ checked = {}, parent = null } = {}) => post(() => page.evaluate(([checked, parent]) => {
            const form = document.querySelector('form[name="mutate"]');
            Object.entries(checked).forEach(([id, value]) => {
                const field = document.getElementById('group-' + id);
                if (field.checked !== value) {
                    field.click();
                }
            });
            if (parent !== null) {
                form.elements.parent.value = parent;
            }
            form.template.value = Array.from(form.template.options, option => option.value).find(value => value !== form.template.value);
            form.template.dispatchEvent(new Event('change', { bubbles: true }));
        }, [checked, parent]));
        const selected = () => page.evaluate(groups => Object.keys(groups).filter(name => document.getElementById('group-' + groups[name]).checked).join() || 'なし', groups);
        const swap = { [groups.A]: false, [groups.B]: true };

        await open(`a=27&id=${docs.child}`);
        const opened = await selected();
        await switchTemplate({ checked: swap });
        const edited = await selected();
        await switchTemplate({ checked: { [groups.B]: false } });
        const cleared = [await selected(), await page.isChecked('#groupall')].join();
        check('ドキュメントグループ: 既存のリソースで、外したグループがテンプレートの切り替えで戻らない', [opened, edited, cleared].join(' / ') === 'A / B / なし,true', [opened, edited, cleared].join(' / '));

        // 保存が入力エラーで断られ、GET で編集画面に戻ったとき（エイリアスを親と重ねる）
        await open(`a=27&id=${docs.child}`);
        await page.evaluate(([groups, alias]) => {
            document.getElementById('group-' + groups.A).click();
            document.getElementById('group-' + groups.B).click();
            document.querySelector('form[name="mutate"]').elements.alias.value = alias;
        }, [groups, `smoke-docgroup-${docs.parentA}`]);
        await post(() => page.evaluate(() => document.querySelector('#save, [name=save]').click()));
        await page.waitForTimeout(1000);
        await waitForIdle(page);
        const rejected = [await page.inputValue('form[name="mutate"] [name="alias"]'), await selected(), sql(`SELECT document_group FROM ${t('document_groups')} WHERE document=${docs.child}`).trim()].join(' / ');
        check('ドキュメントグループ: 保存が入力エラーで断られて戻っても、選び直したグループが残る', rejected === `smoke-docgroup-${docs.parentA} / B / ${groups.A}`, rejected);

        await open(`a=4&pid=${docs.parentA}`);
        const inherited = await selected();
        await switchTemplate({ checked: swap });
        const created = await selected();
        await page.evaluate(title => {
            document.querySelector('form[name="mutate"]').elements.pagetitle.value = title;
        }, savedTitle);
        await post(() => page.evaluate(() => document.querySelector('#save, [name=save]').click()));
        const stored = sql(`SELECT dg.document_group FROM ${t('document_groups')} dg INNER JOIN ${t('site_content')} sc ON sc.id=dg.document WHERE sc.pagetitle='${savedTitle}'`).trim();
        check('ドキュメントグループ: 新規で選び直したグループが、テンプレートの切り替えのあとも残り、そのとおりに保存される', [inherited, created, stored].join(' / ') === `A / B / ${groups.B}`, [inherited, created, stored].join(' / '));

        const moved = [];
        for (const query of [`a=4&pid=${docs.parentA}`, 'a=4']) {
            await open(query);
            await switchTemplate({ parent: docs.parentB });
            moved.push(await selected());
        }
        // 選び直した親のグループになったあとで、初めの親と同じグループを選ぶ
        await switchTemplate({ checked: { [groups.A]: true, [groups.B]: false } });
        moved.push(await selected());
        await open(`a=4&pid=${docs.parentA}`);
        await switchTemplate({ checked: { [groups.A]: false }, parent: docs.parentB });
        moved.push(await selected());
        check('ドキュメントグループ: 新規で親を選び直すと、グループを変えていなければその親のグループになり、変えていればそのまま残る', moved.join(' / ') === 'B / B / A / なし', moved.join(' / '));
    } finally {
        clear();
        setUdperms(udperms);
        await refreshCache(page);
        await page.context().close();
    }
}

module.exports = { checkDocumentGroups };

if (require.main === module) {
    const { [process.env.EVO_BROWSER || 'chromium']: browserType } = require('playwright');
    (async () => {
        const browser = await browserType.launch({ headless: true });
        let failed = 0;
        try {
            await checkDocumentGroups(browser, (name, ok, detail = '') => {
                failed += ok ? 0 : 1;
                console.log(`${ok ? 'PASS' : 'FAIL'} ${name}${detail ? ' -- ' + detail : ''}`);
            });
        } finally {
            await browser.close();
        }
        process.exit(failed ? 1 : 0);
    })();
}
