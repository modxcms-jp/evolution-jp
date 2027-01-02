// 外したチェックが、画面の開き直しで戻らないことのスモーク。smoke.js から呼ばれる。これだけを流すとき:
//   NODE_PATH=<作業用>/node_modules node .claude/skills/adaptive-validation-runner/scripts/smoke-unchecked.js
// チャンクの「有効」と「ロック」はエディターの切り替えで、リソースの「キャッシュを消去」はテンプレートの切り替えで確かめる
const { config, sql, login, waitForIdle } = require('./lib');

const chunks = config.tablePrefix + 'site_htmlsnippets';
const CHUNK = 'smoke_unchecked';

async function checkUnchecked(browser, check) {
    const clear = () => sql(`DELETE FROM ${chunks} WHERE name='${CHUNK}'`);
    clear();
    const page = await login(browser);
    const open = async query => {
        await page.goto(config.manager + 'index.php?' + query);
        await waitForIdle(page);
    };
    // 欄を別の値に変え、画面が POST で開き直されるのを待つ
    const switchSelect = async name => {
        await Promise.all([
            page.waitForResponse(res => res.request().method() === 'POST' && /index\.php/.test(res.url()), { timeout: 15000 }),
            page.evaluate(name => {
                const select = document.querySelector(`#mainPane select[name="${name}"]`);
                select.value = Array.from(select.options, option => option.value).find(value => value !== select.value);
                select.dispatchEvent(new Event('change', { bubbles: true }));
            }, name),
        ]);
        await waitForIdle(page);
    };
    // 新しい値にクリックでそろえ、開き直したあとの値を返す
    const reopened = async (checkbox, checked, select) => {
        await page.evaluate(([name, checked]) => {
            const field = document.querySelector(`#mainPane input[type=checkbox][name="${name}"]`);
            if (field.checked !== checked) {
                field.click();
            }
        }, [checkbox, checked]);
        await switchSelect(select);
        return page.isChecked(`#mainPane input[type=checkbox][name="${checkbox}"]`);
    };
    try {
        sql(`INSERT INTO ${chunks} (name, description, snippet, published) VALUES ('${CHUNK}', '', 'x', 1)`);
        const id = sql(`SELECT id FROM ${chunks} WHERE name='${CHUNK}'`).trim();
        const chunk = [];
        for (const query of ['a=77', `a=78&id=${id}`]) {
            await open(query);
            chunk.push(await reopened('published', false, 'which_editor'), await reopened('published', true, 'which_editor'));
        }
        sql(`UPDATE ${chunks} SET locked=1 WHERE id=${id}`);
        await open(`a=78&id=${id}`);
        const locked = [await reopened('locked', false, 'which_editor'), await reopened('locked', true, 'which_editor')].join();
        check('外したチェック: チャンクの「ロック」は、エディターを切り替えても、外した・付けたとおりに残る', locked === 'false,true', locked);
        check('外したチェック: チャンクの「有効」は、エディターを切り替えても、外した・付けたとおりに残る', chunk.join() === 'false,true,false,true', chunk.join());

        await open('a=4');
        const initial = await page.isChecked('#mainPane input[name=syncsitecheck]');
        const value = () => page.inputValue('#mainPane input[name=syncsite]');
        const resource = [await reopened('syncsitecheck', false, 'template'), await value(), await reopened('syncsitecheck', true, 'template'), await value()];
        check('外したチェック: リソースの「キャッシュを消去」は、テンプレートを切り替えても、外した・付けたとおりに残る', initial && resource.join() === 'false,0,true,1', JSON.stringify({ initial, resource }));
    } finally {
        clear();
        await page.context().close();
    }
}

module.exports = { checkUnchecked };

if (require.main === module) {
    const { [process.env.EVO_BROWSER || 'chromium']: browserType } = require('playwright');
    (async () => {
        const browser = await browserType.launch({ headless: true });
        let failed = 0;
        try {
            await checkUnchecked(browser, (name, ok, detail = '') => {
                failed += ok ? 0 : 1;
                console.log(`${ok ? 'PASS' : 'FAIL'} ${name}${detail ? ' -- ' + detail : ''}`);
            });
        } finally {
            await browser.close();
        }
        process.exit(failed ? 1 : 0);
    })();
}
