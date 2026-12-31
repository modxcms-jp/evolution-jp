// ManagerManager のルールが新規リソースの画面に効くかのスモーク。smoke.js から呼ばれる。これだけを流すとき:
//   NODE_PATH=<作業用>/node_modules node .github/validation/smoke-managermanager.js
// mm_default() で公開日の値を省略すると今の日時、指定するとその値が入り、
// mm_inherit() で親の値が入ること、開き直した画面では利用者が変えた欄だけを初期値・親の値に戻さないことを確かめる
const { config, sql, appExec, login, waitForIdle } = require('./lib');

const chunks = config.tablePrefix + 'site_htmlsnippets';
const contents = config.tablePrefix + 'site_content';
const setRules = hex => {
    sql(`UPDATE ${chunks} SET snippet=UNHEX('${hex}') WHERE name='mm_rules'`);
    appExec(['php', 'evo.php', 'cache:clear']);
};
// サイトのタイムゾーンと日付の書式での、今の日時
const now = () => appExec(['php', '-r', 'define("EVO_CLI", true); define("MODX_API_MODE", true); require "manager/includes/cli/bootstrap.php"; echo evo()->toDateFormat(time());']).trim();

async function checkManagerManager(browser, check) {
    const original = sql(`SELECT HEX(snippet) FROM ${chunks} WHERE name='mm_rules'`);
    // mm_inherit の親にするリソース（id=1）の欄。値を借りて、最後に戻す
    const parentFields = ['longtitle', 'description'];
    const originalParent = parentFields.map(name => sql(`SELECT HEX(${name}) FROM ${contents} WHERE id=1`));
    const page = await login(browser);
    try {
        setRules(Buffer.from("mm_default('pub_date');\nmm_default('unpub_date', '2037/01/02 03:04:05');\n").toString('hex'));
        const before = now();
        await page.goto(config.manager + 'index.php?a=4');
        await waitForIdle(page);
        const after = now();
        const dates = await page.evaluate(() => ['pub_date', 'unpub_date'].map(name => document.querySelector(`input[name=${name}]`).value));
        check('ManagerManager: mm_default で値を省略した公開日に、今の日時が入る', before <= dates[0] && dates[0] <= after, `${before} <= ${dates[0]} <= ${after}`);
        check('ManagerManager: mm_default で指定した日時は、そのまま入る', dates[1] === '2037/01/02 03:04:05', dates[1]);

        // テンプレートを切り替えると、入力した値を重ねて画面を開き直す
        // changes は、切り替える前に変える欄の値（チェックボックスは true / false）。template は切り替える先（省略すると別のどれか）
        const switchTemplate = async (changes = {}, template = '') => {
            await Promise.all([
                page.waitForResponse(res => res.request().method() === 'POST' && /index\.php/.test(res.url()), { timeout: 15000 }),
                page.evaluate(([changes, template]) => {
                    const form = document.querySelector('form[name="mutate"]');
                    Object.entries(changes).forEach(([name, value]) => {
                        const field = form.elements[name];
                        if (typeof value === 'boolean') {
                            // 隠しの値も変わるよう、クリックする
                            if (field.checked !== value) {
                                field.click();
                            }
                            return;
                        }
                        field.value = value;
                        field.dispatchEvent(new Event('change', { bubbles: true }));
                    });
                    form.template.value = template || Array.from(form.template.options, option => option.value).find(value => value !== form.template.value);
                    form.template.dispatchEvent(new Event('change', { bubbles: true }));
                }, [changes, template]),
            ]);
            await waitForIdle(page);
        };
        const values = names => page.evaluate(names => names.map(name => {
            const field = document.querySelector('form[name="mutate"]').elements[name];
            return field.type === 'checkbox' ? field.checked : field.value;
        }).join(), names);
        await switchTemplate({ pagetitle: 'smoke mm_default', pub_date: '2036/02/03 04:05:06' });
        const reserved = await values(['pagetitle', 'pub_date']);
        check('ManagerManager: テンプレートを切り替えても、入力した公開日を今の日時に置き換えない', reserved === 'smoke mm_default,2036/02/03 04:05:06', reserved);
        const cleared = [];
        for (const changes of [{ pub_date: '' }, {}]) {
            await switchTemplate(changes);
            cleared.push(await values(['pagetitle', 'pub_date']));
        }
        check('ManagerManager: 消した公開日は、テンプレートを続けて切り替えても空のまま', cleared.every(value => value === 'smoke mm_default,'), cleared.join(' / '));

        // 今のテンプレートには当たらず、切り替えた先のテンプレートだけに当たるルール
        await page.goto(config.manager + 'index.php?a=4');
        await waitForIdle(page);
        const [current, target] = await page.evaluate(() => {
            const select = document.querySelector('form[name="mutate"] [name=template]');
            return [select.value, Array.from(select.options, option => option.value).find(value => value !== select.value)];
        });
        setRules(Buffer.from(`mm_default('pub_date', '', '', '${target}');\n`).toString('hex'));
        await page.goto(config.manager + 'index.php?a=4');
        await waitForIdle(page);
        const untouched = await page.inputValue('form[name="mutate"] [name=pub_date]');
        await switchTemplate({}, target);
        const applied = await values(['pub_date']);
        check('ManagerManager: 切り替えた先のテンプレートのルールで、公開日が入る', untouched === '' && /^\d{4}\/\d\d\/\d\d /.test(applied), `${target}: ${untouched} → ${applied}`);

        // 今のテンプレートだけに当たるルール。当たらないテンプレートを挟んで戻っても、変えた欄だけが残る
        const names = ['longtitle', 'unpub_date', 'searchablecheck', 'searchable', 'description', 'cacheablecheck', 'cacheable'];
        setRules(Buffer.from([
            ['longtitle', "'初期値'"], ['unpub_date', "'2037/01/02 03:04:05'"], ['searchable', '0'],
            ['description', "'初期値'"], ['cacheable', '0'],
        ].map(([field, value]) => `mm_default('${field}', ${value}, '', '${current}');\n`).join('')).toString('hex'));
        await page.goto(config.manager + 'index.php?a=4');
        await waitForIdle(page);
        const initial = await values(names);
        check('ManagerManager: 文字・日時・チェックボックスの初期値が入る', initial === '初期値,2037/01/02 03:04:05,false,0,初期値,false,0', initial);
        await switchTemplate({ longtitle: '入力した値', unpub_date: '', searchablecheck: true }, target);
        await switchTemplate({ description: '' }, current);
        const kept = await values(names);
        check('ManagerManager: 変えた欄は、ルールの当たるテンプレートに戻しても残り、変えていない欄は初期値のまま', kept === '入力した値,,true,1,,false,0', kept);

        // 「公開」を外したときの確認で消えた公開日と、ツリーで選んだ親。どちらも画面の JS が値を入れる欄
        setRules(Buffer.from("mm_default('pub_date');\nmm_default('parent', 0);\n").toString('hex'));
        await page.goto(config.manager + 'index.php?a=4');
        await waitForIdle(page);
        page.once('dialog', dialog => dialog.accept());
        await page.evaluate(() => {
            const field = document.querySelector('form[name="mutate"]').elements.publishedcheck;
            if (!field.checked) {
                throw new Error('新規リソースの「公開」が初めから外れている');
            }
            field.click();
            window.allowParentSelection = true;
            window.setParent(1, 'smoke');
        });
        await switchTemplate();
        const byScript = await values(['publishedcheck', 'pub_date', 'parent']);
        check('ManagerManager: 公開を外して消した公開日と、ツリーで選んだ親が、テンプレートを切り替えても残る', byScript === 'false,,1', byScript);

        // 親の値の引き継ぎ。description は切り替えた先のテンプレートだけに当て、変えていない欄に切り替えた後も入ることを見る
        sql(`UPDATE ${contents} SET longtitle='parent title', description='parent description' WHERE id=1`);
        const inheritUrl = config.manager + 'index.php?a=4&pid=1';
        // 親を指定すると初めのテンプレートが変わりうるので、切り替える先はこの画面から選ぶ
        await page.goto(inheritUrl);
        await waitForIdle(page);
        const [first, other] = await page.evaluate(() => {
            const select = document.querySelector('form[name="mutate"] [name=template]');
            return [select.value, Array.from(select.options, option => option.value).find(value => value !== select.value)];
        });
        setRules(Buffer.from(`mm_inherit('longtitle');\nmm_inherit('description', '', '${other}');\n`).toString('hex'));
        await page.goto(inheritUrl);
        await waitForIdle(page);
        const inherited = await values(parentFields);
        check('ManagerManager: mm_inherit で、親の値が入る', inherited === 'parent title,', inherited);
        await switchTemplate({ longtitle: '入力した値' }, other);
        const overwritten = await values(parentFields);
        check('ManagerManager: テンプレートを切り替えても、変えた欄は親の値に戻らず、変えていない欄には親の値が入る', overwritten === '入力した値,parent description', overwritten);
        await switchTemplate({ longtitle: '' }, first);
        await switchTemplate({}, other);
        const emptied = await values(parentFields);
        check('ManagerManager: 空にした欄は、テンプレートを続けて切り替えても親の値に戻らない', emptied === ',parent description', emptied);
    } finally {
        parentFields.forEach((name, i) => sql(`UPDATE ${contents} SET ${name}=UNHEX('${originalParent[i]}') WHERE id=1`));
        setRules(original);
        await page.context().close();
    }
}

module.exports = { checkManagerManager };

if (require.main === module) {
    const { chromium } = require('playwright');
    (async () => {
        const browser = await chromium.launch();
        let failed = 0;
        try {
            await checkManagerManager(browser, (label, ok, detail = '') => {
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
