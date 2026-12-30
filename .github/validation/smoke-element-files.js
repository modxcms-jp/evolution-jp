// 要素の「ファイルにも保存する」のスモーク。smoke.js から呼ばれる。これだけを流すとき:
//   NODE_PATH=<作業用>/node_modules node .github/validation/smoke-element-files.js
// 編集画面のボタンと保存を画面で操作し、ファイル・DB・表側の表示を確かめる
const { config, sql, appExec, refreshCache, login, waitForIdle, sleep } = require('./lib');

const t = name => config.tablePrefix + name;
const DOC = 99931;
const CHUNK = 'smokeFileChunk';
const SNIPPETS = ['smokeFileSnippet', 'smokeFileNamespace'];
const CATEGORY = 'smokeFileCategory';
const dir = (type, name) => `assets/elements/${type}/${name}`;
const read = file => appExec(['cat', file]);
const exists = file => appExec(['sh', '-c', 'test -f "$1" && echo 1 || echo 0', 'sh', file]) === '1';
const write = (file, contents) => appExec(['sh', '-c', 'printf %s "$2" > "$1"', 'sh', file, contents]);

async function fetchText(path) {
    const res = await fetch(config.base + path, { headers: { 'Accept-Language': 'ja' } });
    return { status: res.status, body: await res.text() };
}

async function checkElementFiles(browser, check) {
    const page = await login(browser);
    const cleanup = () => {
        sql(`DELETE FROM ${t('site_content')} WHERE id=${DOC};
            DELETE FROM ${t('site_htmlsnippets')} WHERE name='${CHUNK}';
            DELETE FROM ${t('site_snippets')} WHERE name IN ('${SNIPPETS.join("','")}');
            DELETE FROM ${t('categories')} WHERE category='${CATEGORY}'`);
        appExec(['rm', '-rf', dir('chunk', CHUNK), ...SNIPPETS.map(name => dir('snippet', name))]);
        // このスモークが作ったフォルダーだけが残っていれば削除する
        appExec(['sh', '-c', 'rmdir assets/elements/chunk assets/elements/snippet assets/elements 2>/dev/null || true']);
    };
    cleanup();
    try {
        sql(`INSERT INTO ${t('site_htmlsnippets')} (name, description, snippet) VALUES ('${CHUNK}', 'before', '<p>chunk-1</p>');
            INSERT INTO ${t('site_snippets')} (name, description, snippet, properties) VALUES
                ('smokeFileSnippet', 'd', 'echo "smokeEcho"; return "[S:" . $word . "]";', '{"values":{},"definitions":{"word":{"label":"Word","default":"hello"}}}'),
                ('smokeFileNamespace', 'd', 'namespace Foo;\\necho "smokeEcho";', '');
            INSERT INTO ${t('site_content')} (id, pagetitle, alias, published, template, content) VALUES
                (${DOC}, 'smoke element files', 'smoke-element-files', 1, 0, '[!smokeFileSnippet!]{{${CHUNK}}}')`);
        await refreshCache(page);

        const chunkId = sql(`SELECT id FROM ${t('site_htmlsnippets')} WHERE name='${CHUNK}'`);
        const snippetId = name => sql(`SELECT id FROM ${t('site_snippets')} WHERE name='${name}'`);
        const column = name => Buffer.from(sql(`SELECT HEX(${name}) FROM ${t('site_htmlsnippets')} WHERE id=${chunkId}`), 'hex').toString();
        const front = async () => (await fetchText(`/index.php?id=${DOC}`)).body;
        const row = page.locator('[data-field="element-file"]');
        // 内容が違うときの知らせとボタン。タブの上にあり、どのタブからも見える
        const notice = page.locator('[data-field="element-file-differs"]');
        const openChunk = async () => {
            await page.goto(`${config.manager}index.php?a=78&id=${chunkId}`);
            await waitForIdle(page);
        };
        const openSnippet = async name => {
            await page.goto(`${config.manager}index.php?a=22&id=${snippetId(name)}`);
            await waitForIdle(page);
        };
        // 「ファイルへの保存」の行は、2 つ目のタブ（プロパティ・設定）にある
        const tab = index => page.locator('.tab-row .tab').nth(index).click();
        // 「ファイルへの保存」の行のボタン。確認のダイアログがあれば OK を押す
        const press = async label => {
            const start = label === 'ファイルにも保存する';
            if (start) {
                await tab(1);
            }
            const response = page.waitForResponse(res => /a=137/.test(res.url()));
            await (start ? row : notice).locator(`input[value="${label}"]`).click();
            const ok = page.locator('dialog.evo-dialog[open] .evo-dialog-ok');
            if (!start) {
                await ok.click();
            }
            await response;
            await sleep(500);
            await waitForIdle(page);
        };
        const save = async () => {
            const response = page.waitForResponse(res => res.request().method() === 'POST' && /index\.php/.test(res.url()));
            await page.locator('#actions .primary a').click();
            await response;
            await sleep(1000);
            await waitForIdle(page);
        };

        // 「ファイルを上書きする」は、確認のあと、この画面の保存としてフォームを送る。
        // cancel が真なら、確認でキャンセルする
        const overwrite = async (cancel = false) => {
            await notice.locator('input[value="ファイルを上書きする"]').click();
            const dialog = page.locator('dialog.evo-dialog[open]');
            if (cancel) {
                await dialog.locator('.evo-dialog-cancel').click();
                return;
            }
            const response = page.waitForResponse(res => res.request().method() === 'POST' && /index\.php/.test(res.url()));
            await dialog.locator('.evo-dialog-ok').click();
            await response;
            await sleep(1000);
            await waitForIdle(page);
        };

        const chunkFile = `${dir('chunk', CHUNK)}/chunk.php`;
        const chunkManifest = `${dir('chunk', CHUNK)}/manifest.json`;
        const manifest = () => JSON.parse(read(chunkManifest));
        await openChunk();
        await press('ファイルにも保存する');
        check('要素のファイル: チャンクの manifest.json と chunk.php ができ、1 行目が守りの行',
            exists(chunkManifest) && read(chunkFile).split('\n')[0] === '<?php __halt_compiler(); ?>');
        for (const name of SNIPPETS) {
            await openSnippet(name);
            await press('ファイルにも保存する');
            const file = `${dir('snippet', name)}/snippet.php`;
            const direct = await fetchText(`/${file}`);
            check(`要素のファイル: ${name} の snippet.php は守りの行で始まり、URL で開いても何も出力しない`,
                exists(file) && read(file).split('\n')[0] === "<?php defined('MODX_BASE_PATH') || exit;"
                    // namespace の宣言は守りの行の後ろに置けず、直接開くとコンパイルのエラーになる（本体は実行されない）
                    && direct.status === (name === 'smokeFileNamespace' ? 500 : 200) && direct.body === '', JSON.stringify(direct));
        }
        const directChunk = await fetchText(`/${chunkFile}`);
        check('要素のファイル: chunk.php を URL で開いても何も出力しない', directChunk.status === 200 && directChunk.body === '', JSON.stringify(directChunk));

        await openChunk();
        await tab(0);
        await page.fill('textarea[name="post"]', '<p>\nchunk-2\n</p>');
        await tab(1);
        await page.fill('textarea[name="description"]', 'after');
        await save();
        check('要素のファイル: 保存で chunk.php・manifest.json・表側が変わり、ファイルの改行は LF',
            read(chunkFile) === '<?php __halt_compiler(); ?>\n<p>\nchunk-2\n</p>' && manifest().description === 'after'
                && (await front()).includes('chunk-2'), JSON.stringify({ file: read(chunkFile), column: column('snippet') }));
        await openChunk();
        check('要素のファイル: 保存したあと、ファイルと DB は同じ', (await row.textContent()).includes('にも保存しています') && await notice.count() === 0, await row.textContent());

        write(chunkFile, '<?php __halt_compiler(); ?>\n<p>file-3</p>');
        await openChunk();
        const differs = await notice.textContent();
        check('要素のファイル: chunk.php を直接編集しても表側は変わらず、編集画面に内容の違いが表示される',
            differs.includes('ファイルとデータベースの内容が違います（chunk.php）') && (await front()).includes('chunk-2'), differs);
        await tab(0);
        await page.fill('textarea[name="post"]', '<p>typed-4</p>');
        await save();
        const kept = await page.inputValue('textarea[name="post"]');
        check('要素のファイル: 内容が違うあいだは保存せず、入力を残して編集画面へ戻る',
            column('snippet').includes('chunk-2') && read(chunkFile).includes('file-3') && kept === '<p>typed-4</p>' && await notice.isVisible(), JSON.stringify({ kept, column: column('snippet') }));
        const ok = page.locator('dialog.evo-dialog[open] .evo-dialog-ok');
        if (await ok.count()) {
            await ok.click();
        }
        await overwrite(true);
        check('要素のファイル: 上書きの確認でキャンセルすると、何も変わらない',
            column('snippet').includes('chunk-2') && read(chunkFile).includes('file-3'));
        await overwrite();
        check('要素のファイル: 「ファイルを上書きする」で、入力の内容が DB とファイルに入る',
            column('snippet') === '<p>typed-4</p>' && read(chunkFile) === '<?php __halt_compiler(); ?>\n<p>typed-4</p>', column('snippet'));

        write(chunkFile, '<?php __halt_compiler(); ?>\n<p>file-5</p>');
        write(chunkManifest, JSON.stringify({ ...manifest(), description: 'from file', category: CATEGORY }));
        await openChunk();
        await press('ファイルから読み込む');
        const category = sql(`SELECT c.category FROM ${t('site_htmlsnippets')} h INNER JOIN ${t('categories')} c ON c.id=h.category WHERE h.id=${chunkId}`);
        check('要素のファイル: ファイルから読み込むと、本体・説明・カテゴリーと表側がファイルの内容になる',
            column('snippet') === '<p>file-5</p>' && column('description') === 'from file' && category === CATEGORY && (await front()).includes('file-5'),
            JSON.stringify({ body: column('snippet'), description: column('description'), category }));

        const snippetManifest = `${dir('snippet', 'smokeFileSnippet')}/manifest.json`;
        appExec(['rm', snippetManifest]);
        await openSnippet('smokeFileSnippet');
        const missing = await notice.textContent();
        check('要素のファイル: manifest.json を削除しても表側は既定値まで同じで、編集画面に表示される',
            missing.includes('manifest.json がありません') && (await front()).includes('[S:hello]'), missing);
        await openSnippet('smokeFileSnippet');
        await overwrite();
        check('要素のファイル: ファイルを上書きすると manifest.json を作り直す',
            // つなぐときに既定値は設定値へ移るので、作り直した manifest.json の定義には入らない
            exists(snippetManifest) && JSON.parse(read(snippetManifest)).properties.word.label === 'Word'
                && !('default' in JSON.parse(read(snippetManifest)).properties.word) && (await front()).includes('[S:hello]'));
    } finally {
        cleanup();
        await refreshCache(page);
        await page.context().close();
    }
}

module.exports = { checkElementFiles };

if (require.main === module) {
    const { chromium } = require('playwright');
    let failures = 0;
    (async () => {
        const browser = await chromium.launch({ headless: true });
        try {
            await checkElementFiles(browser, (name, passed, detail = '') => {
                failures += passed ? 0 : 1;
                console.log(`${passed ? 'PASS' : 'FAIL'} ${name}${passed || !detail ? '' : ' -- ' + detail}`);
            });
        } finally {
            await browser.close();
        }
        process.exit(failures ? 1 : 0);
    })();
}
