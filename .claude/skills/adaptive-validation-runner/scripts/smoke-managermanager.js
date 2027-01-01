// ManagerManager のルールが新規リソースの画面に効くかのスモーク。smoke.js から呼ばれる。これだけを流すとき:
//   NODE_PATH=<作業用>/node_modules node .claude/skills/adaptive-validation-runner/scripts/smoke-managermanager.js
// mm_default() で公開日の値を省略すると今の日時、指定するとその値が入り、
// mm_inherit() で親の値が入り、そのとおりに保存されること、開き直した画面では利用者が変えた欄だけを初期値・親の値に戻さないことを確かめる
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
    const tvValuesTable = config.tablePrefix + 'site_tmplvar_contentvalues';
    const settingsTable = config.tablePrefix + 'system_settings';
    // mm_inherit で引き継ぐ TV。value は親の値、display は出力ウィジェット（入力欄には、ウィジェットを通さない値が入る）
    const inheritTvs = [
        { id: 99961, name: 'smoke_mm_checkbox', type: 'checkbox', value: 'A||C', display: '' },
        { id: 99962, name: 'smoke_mm_radio', type: 'option', value: 'B', display: '' },
        { id: 99963, name: 'smoke_mm_multiple', type: 'listbox-multiple', value: 'A||C', display: 'delim' },
        { id: 99964, name: 'smoke_mm_text', type: 'text', value: 'raw', display: 'htmltag' },
    ];
    const inheritTvIds = inheritTvs.map(tv => tv.id).join();
    const parentSettings = sql(`SELECT CONCAT_WS(',', searchable, cacheable, hidemenu) FROM ${contents} WHERE id=1`).trim().split(',');
    const setParentSettings = ([searchable, cacheable, hidemenu]) => sql(`UPDATE ${contents} SET searchable=${searchable}, cacheable=${cacheable}, hidemenu=${hidemenu} WHERE id=1`);
    const defaults = ['search_default', 'cache_default'].map(name => [name, sql(`SELECT setting_value FROM ${settingsTable} WHERE setting_name='${name}'`).trim()]);
    const setDefault = ([name, value]) => sql(value === '' ? `DELETE FROM ${settingsTable} WHERE setting_name='${name}'` : `REPLACE INTO ${settingsTable} (setting_name, setting_value) VALUES ('${name}', '${value}')`);
    const setInheritTvs = () => {
        clearInheritTvs();
        inheritTvs.forEach(({ id, name, type, value, display }) => {
            sql(`INSERT INTO ${config.tablePrefix}site_tmplvars (id, name, caption, description, type, elements, display) VALUES (${id}, '${name}', '${name}', '', '${type}', '${type === 'text' ? '' : 'A||B||C'}', '${display}')`);
            sql(`INSERT INTO ${config.tablePrefix}site_tmplvar_templates (tmplvarid, templateid) SELECT ${id}, id FROM ${config.tablePrefix}site_templates`);
            sql(`INSERT INTO ${tvValuesTable} (tmplvarid, contentid, value) VALUES (${id}, 1, '${value}')`);
        });
        setParentSettings([1, 1, 1]);
        defaults.forEach(([name]) => setDefault([name, '0']));
    };
    const clearInheritTvs = () => {
        sql(`DELETE FROM ${tvValuesTable} WHERE tmplvarid IN (${inheritTvIds})`);
        sql(`DELETE FROM ${config.tablePrefix}site_tmplvar_templates WHERE tmplvarid IN (${inheritTvIds})`);
        sql(`DELETE FROM ${config.tablePrefix}site_tmplvars WHERE id IN (${inheritTvIds})`);
        sql(`DELETE FROM ${contents} WHERE pagetitle IN ('smoke_mm_inherit_a', 'smoke_mm_inherit_b')`);
        setParentSettings(parentSettings);
        defaults.forEach(setDefault);
    };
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

        // 親を選び直すと、変えていない欄には選び直した親の値が入る（URL の pid は初めの親のまま）。エイリアスのパスも変わる
        sql(`DELETE FROM ${contents} WHERE id=99965`);
        sql(`INSERT INTO ${contents} (id, pagetitle, alias, longtitle, description, type, contentType, published, parent, isfolder, template, createdon) VALUES (99965, 'smoke_mm_other_parent', 'smoke-mm-other-parent', 'other title', '', 'document', 'text/html', 1, 0, 1, '${first}', UNIX_TIMESTAMP())`);
        appExec(['php', 'evo.php', 'cache:clear']);
        const switchParent = async parent => {
            await page.evaluate(parent => {
                window.allowParentSelection = true;
                window.setParent(parent, 'smoke');
            }, parent);
            await switchTemplate();
            return values(['parent', 'longtitle']);
        };
        setRules(Buffer.from("mm_inherit('longtitle');\n").toString('hex'));
        await page.goto(inheritUrl);
        await waitForIdle(page);
        const reparented = [await values(['parent', 'longtitle']), await switchParent(99965)];
        const aliasRow = await page.evaluate(() => document.querySelector('form[name="mutate"] [name=alias]').closest('tr').textContent);
        check('ManagerManager: 新規作成の画面で親を変えると、mm_inherit とエイリアスのパスは変えた親のものになる',
            reparented.join(' / ') === '1,parent title / 99965,other title' && aliasRow.includes('smoke-mm-other-parent/'), `${reparented.join(' / ')} ${aliasRow.replace(/\s+/g, ' ').trim()}`);

        // ウィジェットが元の欄に入れた値。開いただけでは未保存にならず、操作すると未保存になり、開き直しても親の値に戻らない
        setInheritTvs();
        const openWidget = async rules => {
            setRules(Buffer.from(rules).toString('hex'));
            await page.goto(inheritUrl);
            await waitForIdle(page);
        };
        const dirty = () => page.evaluate(() => Boolean(window.documentDirty));
        const widgetResult = async (name, opened, edited) => {
            const changed = await dirty();
            // 「テンプレートなし」には TV が無いので、ほかのテンプレートに切り替える
            await switchTemplate({}, await page.evaluate(() => {
                const select = document.querySelector('form[name="mutate"] [name=template]');
                return Array.from(select.options, option => option.value).find(value => Number(value) && value !== select.value);
            }));
            return [opened, changed, edited, await values([name])].join();
        };

        await openWidget("mm_inherit('longtitle');\nmm_synch_fields('pagetitle,longtitle');\n");
        let opened = await dirty();
        await page.focus('form[name="mutate"] [name=pagetitle]');
        await page.keyboard.type('synched');
        const synched = await widgetResult('longtitle', opened, await values(['longtitle']));
        check('ManagerManager: mm_synch_fields で写った値が、テンプレートを切り替えても親の値に戻らない', synched === 'false,true,synched,synched', synched);

        const multipleRules = "mm_inherit('smoke_mm_text');\nmm_ddMultipleFields('smoke_mm_text', '', '', 'field,field', 'a,b', '100', '||', '::');\n";
        const cells = '#tv99964ddMultipleField .ddField';
        await openWidget(multipleRules);
        opened = await dirty();
        // 欄は閉じたタブの中にあるので、画面の外から操作する
        await page.locator(cells).nth(1).evaluate(el => {
            el.value = 'cell';
            el.dispatchEvent(new Event('change', { bubbles: true }));
        });
        const multiple = await widgetResult('tv99964', opened, await page.locator(cells).evaluateAll(els => els.map(el => el.value).join('::')));
        check('ManagerManager: mm_ddMultipleFields の表に入力した値が、テンプレートを切り替えても親の値に戻らない', multiple === 'false,true,raw::cell,raw::cell', multiple);
        await openWidget(multipleRules);
        await page.locator('#tv99964ddMultipleField .ddDeleteButton').evaluate(el => el.click());
        const removed = await widgetResult('tv99964', false, await page.locator(cells).evaluateAll(els => els.map(el => el.value).join('::')));
        check('ManagerManager: mm_ddMultipleFields の表で消した値が、テンプレートを切り替えても親の値に戻らない', removed === 'false,true,::,', removed);

        // Google のサーバーには送らず、使う部分だけの代わりを返す
        await page.route('https://maps.googleapis.com/**', route => route.fulfill({ contentType: 'text/javascript', body: `
            window.smokeMapEvents = {};
            var LatLng = function (lat, lng) { return { lat: () => Number(lat), lng: () => Number(lng) }; };
            window.google = { maps: {
                LatLng, MapTypeId: {}, GeocoderStatus: { OK: 'OK' }, Geocoder: function () {},
                Map: function () { this.setCenter = () => {}; }, Marker: function () { this.setMap = () => {}; },
                event: { addListener: (target, type, fn) => { window.smokeMapEvents[type] = fn; } },
            } };
            initMap();` }));
        sql(`UPDATE ${tvValuesTable} SET value='35.5,139.5' WHERE tmplvarid=99964 AND contentid=1`);
        const mapResults = [];
        for (const type of ['dblclick', 'dragend']) {
            await openWidget("mm_inherit('smoke_mm_text');\nmm_widget_googlemap('smoke_mm_text');\n");
            await page.waitForFunction(() => window.smokeMapEvents && window.smokeMapEvents.dragend);
            opened = await dirty();
            await page.evaluate(type => window.smokeMapEvents[type]({ latLng: google.maps.LatLng(34.25, 135.25) }), type);
            mapResults.push(await widgetResult('tv99964', opened, await values(['tv99964'])));
        }
        check('ManagerManager: googlemap で選んだ位置が、テンプレートを切り替えても親の値に戻らない',
            mapResults.every(result => result === 'false,true,34.25,135.25,34.25,135.25'), mapResults.join(' / '));

        // 選ぶ形の項目の引き継ぎ。サイトの既定がオフの設定と、親が「メニューに表示しない」、値を 2 つ選んだ TV を、画面から保存した値まで見る
        setInheritTvs();
        setRules(Buffer.from(`mm_inherit('searchable,cacheable,show_in_menu,${inheritTvs.map(tv => tv.name).join()}');\n`).toString('hex'));
        const saveInherited = async (title, change = () => {}) => {
            await page.goto(inheritUrl);
            await waitForIdle(page);
            await page.evaluate(title => {
                document.querySelector('form[name="mutate"]').elements.pagetitle.value = title;
            }, title);
            await page.evaluate(change);
            await Promise.all([
                page.waitForResponse(res => res.request().method() === 'POST' && /index\.php/.test(res.url()), { timeout: 15000 }),
                page.click('li.primary a'),
            ]);
            await waitForIdle(page);
            const settings = sql(`SELECT CONCAT_WS(',', searchable, cacheable, hidemenu) FROM ${contents} WHERE pagetitle='${title}'`).trim();
            const tvValues = inheritTvs.map(tv => sql(`SELECT v.value FROM ${tvValuesTable} v JOIN ${contents} c ON c.id=v.contentid WHERE c.pagetitle='${title}' AND v.tmplvarid=${tv.id}`).trim());
            return [settings, ...tvValues].join(' ');
        };
        const savedAsIs = await saveInherited('smoke_mm_inherit_a');
        check('ManagerManager: mm_inherit で引き継いだ設定・チェックボックス・ラジオ・複数選択の TV が、親と同じ値で保存される', savedAsIs === '1,1,1 A||C B A||C raw', savedAsIs);
        const savedChanged = await saveInherited('smoke_mm_inherit_b', () => {
            const form = document.querySelector('form[name="mutate"]');
            form.elements.searchablecheck.click();
            document.querySelectorAll('[name="tv99961[]"]').forEach(el => {
                if (el.checked !== (el.value === 'B')) {
                    el.click();
                }
            });
        });
        check('ManagerManager: mm_inherit で引き継いだあとに選び直した値が保存される', savedChanged === '0,1,1 B B A||C raw', savedChanged);
    } finally {
        sql(`DELETE FROM ${contents} WHERE id=99965`);
        clearInheritTvs();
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
