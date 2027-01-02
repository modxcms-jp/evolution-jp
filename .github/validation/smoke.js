// 検証環境の基本動作を確かめるスモークテスト。個別の確認スクリプトを書くときの見本も兼ねる。
//   NODE_PATH=<作業用>/node_modules node .github/validation/smoke.js
// 失敗が 1 件でもあれば終了コード 1 を返す。EVO_BROWSER=firefox で Firefox でも流せる（既定は chromium）
// EVO_FAILURE_DIR=<ディレクトリ> を渡すと、失敗した検査ごとに直近の通信の一覧と画面写真を残す（CI は成果物に上げる）
const { [process.env.EVO_BROWSER || 'chromium']: browserType } = require('playwright');
const {
    config, newPage, waitForIdle, login, openSystemSettings, shellState, isSafeModeLogin, clearMail, latestMail, sql, clickAlertOk, refreshCache, sleep, appExec, passwordHash,
    recordFailure, flushFailures, reportNetworkChange,
} = require('./lib');
const { checkCache } = require('./smoke-cache');
const { checkDrafts } = require('./smoke-drafts');
const { checkRevisions } = require('./smoke-revisions');
const { checkRestore } = require('./smoke-restore');
const { checkManagerManager } = require('./smoke-managermanager');
const { checkUsers } = require('./smoke-users');
const { checkManagerUrl } = require('./smoke-manager-url');
const { checkPrivateDocs } = require('./smoke-private-docs');
const { checkDocumentGroups } = require('./smoke-document-groups');
const { checkQuickManager } = require('./smoke-qm');
const { checkSettings } = require('./smoke-settings');
const { checkDbDown } = require('./smoke-db-down');
const { checkMissingRow } = require('./smoke-missing-row');
const { checkUnchecked } = require('./smoke-unchecked');
const { checkDocManager } = require('./smoke-docmanager');
const { checkDuplicate } = require('./smoke-duplicate');
const { checkExport } = require('./smoke-export');
const { checkLogClear } = require('./smoke-log-clear');

const results = [];
function check(name, ok, detail = '') {
    results.push(ok);
    console.log(`${ok ? 'PASS' : 'FAIL'} ${name}${detail ? ' -- ' + detail : ''}`);
    if (!ok) {
        recordFailure(name, detail);
    }
}

// 新しいバージョンの確認の記録を今の時刻で置く。ダッシュボードが GitHub へ通信しないようにする
function updateRecord(tags) {
    const record = { checked_at: Math.floor(Date.now() / 1000), failed: false, releases: tags.map(tag_name => ({ tag_name })) };
    appExec(['sh', '-c', 'printf %s "$1" > temp/update_check.json', 'sh', JSON.stringify(record)]);
}

(async () => {
    updateRecord([]);
    const browser = await browserType.launch({ headless: true });
    try {
        // 1. 表側
        const front = await fetch(config.base + '/', { headers: { 'Accept-Language': 'ja' } });
        check('表側のトップが 200', front.status === 200, `status=${front.status}`);

        // 2. 管理画面のシェルで、リソースの編集画面を断片として開く
        const page = await login(browser);
        // EvoShell.navigate() は fetch を始めてすぐ戻るため、応答と画面の更新を明示的に待つ
        const [res] = await Promise.all([
            page.waitForResponse(x => /a=27/.test(x.url()) && x.request().resourceType() === 'fetch', { timeout: 15000 }),
            page.evaluate(() => EvoShell.navigate('index.php?a=27&id=1')),
        ]);
        const body = await res.text();
        await page.waitForURL(/a=27/, { timeout: 15000 }).catch(() => {});
        await page.waitForFunction(() => !((document.getElementById('workText') || {}).innerHTML || '').trim(), null, { timeout: 15000 }).catch(() => {});
        const pane = res.headers()['x-evo-pane'] || '';
        const s = await shellState(page);
        check('シェル: 編集画面が X-Evo-Pane の断片で返る', pane === '1' && !/<\s*html\b/i.test(body), `pane=${pane}`);
        check('シェル: #mainPane と #topMenu が 1 つずつ', s.mainPane === 1 && s.topMenu === 1 && !s.htmlInPane, JSON.stringify({ mainPane: s.mainPane, topMenu: s.topMenu }));

        // 2-1. 閉じた欄のまとまりの見出しに、中の欄の名前が並ぶ。ManagerManager が使う操作（欄の名前を変える・隠す）のあとも合う
        const groupSummary = await page.evaluate(() => {
            const read = () => Array.from(document.querySelectorAll('[data-group-summary]'), el => el.textContent.split(' ・ '));
            const name = field => Evo.fieldPart(field, 'title').textContent.trim();
            const names = [name('longtitle'), name('alias'), name('hidemenu')];
            const before = read();
            Evo.fieldPart('menuindex', 'title').textContent = 'smoke order';
            Evo.fieldRow('longtitle').style.display = 'none';
            Evo.hideEmptyFieldGroups();
            const after = read();
            // 親の行ごと隠すと、入れ子の「メニューに表示」の名前も消える
            Evo.fieldRow('menuindex').style.display = 'none';
            Evo.hideEmptyFieldGroups();
            return { names, before, after, nested: read() };
        });
        check('投稿画面: 閉じたまとまりの見出しに、見えている欄の名前が並ぶ',
            groupSummary.before.length === 2
            && groupSummary.before[0].includes(groupSummary.names[0]) && groupSummary.before[1].includes(groupSummary.names[2])
            && !groupSummary.after[0].includes(groupSummary.names[0]) && groupSummary.after[0].includes(groupSummary.names[1])
            && groupSummary.after[1].includes('smoke order') && !groupSummary.nested[1].includes(groupSummary.names[2]),
            JSON.stringify(groupSummary));

        // 2-2. エレメントの種類ごとの一覧（a=138〜142）とカテゴリー一覧（a=143）を、シェルの移動と全体の読み込みの両方で開く。
        // 番号の表（EvoManagerActions）の layout を書き漏らすと、全体の読み込みだけが壊れる
        const elementLists = [
            [138, '[data-element-list="template"]'], [139, '[data-element-list="tmplvar"]'],
            [140, '[data-element-list="chunk"]'], [141, '[data-element-list="snippet"]'],
            [142, '[data-element-list="plugin"]'], [143, '[data-element-categories]'],
        ];
        for (const [action, selector] of elementLists) {
            const pattern = new RegExp(`[?&]a=${action}$`);
            const [paneRes] = await Promise.all([
                page.waitForResponse(x => pattern.test(x.url()) && x.request().resourceType() === 'fetch', { timeout: 15000 }),
                page.evaluate(a => EvoShell.navigate('index.php?a=' + a), action),
            ]);
            const paneBody = await paneRes.text();
            await page.waitForURL(pattern, { timeout: 15000 }).catch(() => {});
            await page.waitForSelector('#mainPane ' + selector, { timeout: 15000 }).catch(() => {});
            const ps = await shellState(page);
            const inPane = await page.locator('#mainPane ' + selector).count();
            check(`一覧 a=${action}: シェルの移動で断片が返り、一覧が出る`,
                paneRes.headers()['x-evo-pane'] === '1' && !/<\s*html\b/i.test(paneBody)
                && ps.mainPane === 1 && ps.topMenu === 1 && !ps.htmlInPane && inPane === 1,
                JSON.stringify({ pane: paneRes.headers()['x-evo-pane'] || '', mainPane: ps.mainPane, topMenu: ps.topMenu, list: inPane }));
        }
        for (const [action, selector] of elementLists) {
            const fullRes = await page.goto(config.manager + 'index.php?a=' + action);
            await waitForIdle(page);
            const fs = await shellState(page);
            const inPane = await page.locator('#mainPane ' + selector).count();
            const text = await page.content();
            check(`一覧 a=${action}: 全体の読み込みで開く`,
                fullRes.status() === 200 && fs.mainPane === 1 && fs.topMenu === 1 && inPane === 1
                && !/Fatal error|Parse error|SQL syntax/.test(text),
                JSON.stringify({ status: fullRes.status(), mainPane: fs.mainPane, topMenu: fs.topMenu, list: inPane }));
        }

        // 2-2b. 一覧の URL の引数（検索・カテゴリー・並べ替え・ページ）に不正な値が来ても、表のまま開く（エラーにならない）
        const badListUrl = 'index.php?a=140&q=zzz-not-found&category=0&orderby=bogus&orderdir=sideways&page=abc';
        const badListPattern = /[?&]a=140&q=zzz-not-found/;
        const [badRes] = await Promise.all([
            page.waitForResponse(x => badListPattern.test(x.url()) && x.request().resourceType() === 'fetch', { timeout: 15000 }),
            page.evaluate(u => EvoShell.navigate(u), badListUrl),
        ]);
        const badBody = await badRes.text();
        await page.waitForSelector('#mainPane [data-element-list="chunk"] table', { timeout: 15000 }).catch(() => {});
        const badTables = await page.locator('#mainPane [data-element-list="chunk"] table').count();
        check('一覧 a=140: 不正な引数でも、シェルの移動で表が出る',
            badRes.status() === 200 && badTables === 1 && !/Fatal error|Parse error|SQL syntax/.test(badBody),
            JSON.stringify({ status: badRes.status(), tables: badTables }));
        const badFull = await page.goto(config.manager + badListUrl);
        await waitForIdle(page);
        const badFullTables = await page.locator('#mainPane [data-element-list="chunk"] table').count();
        const badFullText = await page.content();
        check('一覧 a=140: 不正な引数でも、全体の読み込みで表が出る',
            badFull.status() === 200 && badFullTables === 1 && !/Fatal error|Parse error|SQL syntax/.test(badFullText),
            JSON.stringify({ status: badFull.status(), tables: badFullTables }));

        // 行が出る並べ替え（TV の並べ替え順・プラグインとチャンクの状態）が、エラーにならず表で開く
        for (const url of ['index.php?a=139&orderby=rank&orderdir=desc', 'index.php?a=140&orderby=status', 'index.php?a=142&orderby=status']) {
            const sortRes = await page.goto(config.manager + url);
            await waitForIdle(page);
            const sortTables = await page.locator('#mainPane [data-element-list] table').count();
            const sortText = await page.content();
            check(`一覧 ${url}: 並べ替えて表が出る`,
                sortRes.status() === 200 && sortTables === 1 && !/Fatal error|Parse error|SQL syntax/.test(sortText),
                JSON.stringify({ status: sortRes.status(), tables: sortTables }));
        }

        // 内容にだけ含まれる語（サンプルの TopicPath のコードの中の BreadcrumbList。名前・説明には無い）で、内容の検索が当たる
        const contentRes = await page.goto(config.manager + 'index.php?a=141&q=BreadcrumbList');
        await waitForIdle(page);
        const contentRows = await page.locator('#mainPane [data-element-list="snippet"] tbody a', { hasText: 'TopicPath' }).count();
        const contentText = await page.content();
        check('一覧 a=141: 内容にだけ含まれる語で当たる',
            contentRes.status() === 200 && contentRows === 1 && !/Fatal error|Parse error|SQL syntax/.test(contentText),
            JSON.stringify({ status: contentRes.status(), rows: contentRows }));

        // 2-2c. 一覧からの削除（チャンクを SQL で 1 件作り、行のメニューの「削除」 → 確認のダイアログの OK）。
        // 消えたあとも同じ一覧（検索語つき）に戻ること。シェルの移動で開いた一覧と、全体の読み込みで開いた一覧の両方で行う
        const chunkTable = `${config.tablePrefix}site_htmlsnippets`;
        const smokeChunk = 'smoke_delete_chunk';
        const rowLink = () => page.locator('#mainPane [data-element-list="chunk"] tbody a', { hasText: smokeChunk });
        for (const full of [false, true]) {
            sql(`DELETE FROM ${chunkTable} WHERE name='${smokeChunk}'`);
            sql(`INSERT INTO ${chunkTable} (name, description, snippet, published, category) VALUES ('${smokeChunk}', 'smoke', 'x', 1, 0)`);
            const listUrl = 'index.php?a=140&q=' + smokeChunk;
            if (full) {
                await page.goto(config.manager + listUrl);
                await waitForIdle(page);
            } else {
                await page.evaluate(u => EvoShell.navigate(u), listUrl);
                await page.waitForSelector('#mainPane [data-element-list="chunk"] table', { timeout: 15000 });
            }
            const before = await rowLink().count();
            const posts = [];
            const onResponse = r => { if (r.request().method() === 'POST' && /[?&]a=144(&|$)/.test(r.url())) { posts.push(r.status()); } };
            page.on('response', onResponse);
            await page.locator('#mainPane [data-element-list="chunk"] tbody button[data-row-menu]').first().click();
            await page.locator('#element-menu [data-menu-item="delete"]').click();
            await page.waitForSelector('dialog.evo-dialog[open]', { timeout: 15000 }).catch(() => {});
            const clicked = await clickAlertOk(page);
            await page.waitForURL(/a=140/, { timeout: 15000 }).catch(() => {});
            await waitForIdle(page);
            page.off('response', onResponse);
            const after = await rowLink().count();
            const tables = await page.locator('#mainPane [data-element-list="chunk"] table').count();
            const errorText = /Fatal error|Uncaught|Parse error/.test(await page.content());
            const left = sql(`SELECT COUNT(*) FROM ${chunkTable} WHERE name='${smokeChunk}'`);
            check(`一覧 a=140: 行のメニューの削除で消え、同じ一覧に戻る（${full ? '全体の読み込み' : 'シェルの移動'}）`,
                before === 1 && clicked && after === 0 && left === '0' && /a=140/.test(page.url()) && page.url().includes('q=' + smokeChunk)
                && posts.includes(302) && tables === 1 && !errorText,
                JSON.stringify({ before, clicked, after, left, posts, tables, errorText, url: page.url() }));
            sql(`DELETE FROM ${chunkTable} WHERE name='${smokeChunk}'`);
        }

        // 2-2e. 一覧からのまとめての操作（a=144）。チャンクを SQL で 2 件作り、2 行を選んで非公開 → 削除（どちらも確認の OK）。
        // 応答の 302・着いた一覧（検索語つき）の表・エラーの文字列が無いことも見る。シェルの移動と全体の読み込みの両方で行う
        const batchNames = ['smoke_batch_a', 'smoke_batch_b'];
        const batchRows = () => page.locator('#mainPane [data-element-list="chunk"] tbody input[name="batch[]"]');
        for (const full of [false, true]) {
            sql(`DELETE FROM ${chunkTable} WHERE name LIKE 'smoke_batch_%'`);
            for (const name of batchNames) {
                sql(`INSERT INTO ${chunkTable} (name, description, snippet, published, category) VALUES ('${name}', 'smoke', 'x', 1, 0)`);
            }
            const batchUrl = 'index.php?a=140&q=smoke_batch_';
            if (full) {
                await page.goto(config.manager + batchUrl);
                await waitForIdle(page);
            } else {
                await page.evaluate(u => EvoShell.navigate(u), batchUrl);
                await page.waitForSelector('#mainPane [data-element-list="chunk"] table', { timeout: 15000 });
            }
            const batchPosts = [];
            const onBatchResponse = r => { if (r.request().method() === 'POST' && /[?&]a=144(&|$)/.test(r.url())) { batchPosts.push(r.status()); } };
            page.on('response', onBatchResponse);
            const operate = async op => {
                await page.waitForSelector('#mainPane [data-element-list="chunk"] tbody input[name="batch[]"]', { timeout: 15000 });
                for (const box of await batchRows().all()) {
                    await box.check();
                }
                await page.locator(`#mainPane button[data-element-op="${op}"]`).click();
                await page.waitForSelector('dialog.evo-dialog[open]', { timeout: 15000 }).catch(() => {});
                const ok = await clickAlertOk(page);
                await page.waitForURL(/a=140/, { timeout: 15000 }).catch(() => {});
                await waitForIdle(page);
                return ok;
            };
            const hiddenOk = await operate('unpublish');
            const unpublished = sql(`SELECT COUNT(*) FROM ${chunkTable} WHERE name LIKE 'smoke_batch_%' AND published=0`);
            const stamped = sql(`SELECT COUNT(*) FROM ${chunkTable} WHERE name LIKE 'smoke_batch_%' AND editedon<>0`);
            const tablesAfterHide = await page.locator('#mainPane [data-element-list="chunk"] table').count();
            const deletedOk = await operate('delete');
            page.off('response', onBatchResponse);
            const remaining = sql(`SELECT COUNT(*) FROM ${chunkTable} WHERE name LIKE 'smoke_batch_%'`);
            const opButtons = await page.locator('#mainPane button[data-element-op]').count();
            const batchError = /Fatal error|Uncaught|Parse error|Warning:/.test(await page.content());
            check(`一覧 a=140: 2 行を選んで非公開 → 削除できる（${full ? '全体の読み込み' : 'シェルの移動'}）`,
                hiddenOk && deletedOk && unpublished === '2' && stamped === '2' && remaining === '0' && tablesAfterHide === 1 && opButtons === 0
                && batchPosts.length === 2 && batchPosts.every(code => code === 302) && /a=140&q=smoke_batch_/.test(page.url()) && !batchError,
                JSON.stringify({ hiddenOk, deletedOk, unpublished, stamped, remaining, opButtons, tablesAfterHide, batchPosts, batchError, url: page.url() }));
        }
        sql(`DELETE FROM ${chunkTable} WHERE name LIKE 'smoke_batch_%'`);

        // 2-2e2. テンプレートの編集画面の「削除」。使用中・既定・親のテンプレートは消さず、編集画面に理由のダイアログを出す。使われていなければ消して一覧へ移る
        const templateTable = `${config.tablePrefix}site_templates`;
        const templateDocs = `${config.tablePrefix}site_content`;
        const dropTemplates = `DELETE FROM ${templateTable} WHERE id IN (99951, 99952); DELETE FROM ${templateDocs} WHERE id BETWEEN 99951 AND 99956;
            DELETE FROM ${config.tablePrefix}element_trash WHERE type='template' AND element_id=99951;`;
        // 場合ごとに入れ直す（前の場合で消えてしまっても、次の場合を確かめられるように）
        const resetTemplates = (childParent, docs) => sql(`${dropTemplates}
            INSERT INTO ${templateTable} (id, templatename, description, content, parent) VALUES (99951, 'smoke <b>delete</b>', '', '', 0), (99952, 'smoke child', '', '', ${childParent});
            ${docs.length ? `INSERT INTO ${templateDocs} (id, pagetitle, template) VALUES ${docs.map(n => `(9995${n}, 'smoke user ${n}', 99951)`).join()}` : ''}`);
        const deleteTemplate = async id => {
            await page.goto(config.manager + 'index.php?a=16&id=' + id);
            await waitForIdle(page);
            page.once('dialog', dialog => dialog.accept());
            await Promise.all([
                page.waitForResponse(r => r.request().method() === 'POST' && /[?&]a=21(&|$)/.test(r.url()), { timeout: 15000 }),
                page.evaluate(() => deletedocument()),
            ]);
            await waitForIdle(page);
            const refusal = await page.locator('dialog.evo-dialog[open]').innerText({ timeout: 3000 }).catch(() => '');
            await clickAlertOk(page);
            return {
                refusal, screen: (page.url().match(/[?&]a=(\d+)/) || [])[1],
                left: sql(`SELECT COUNT(*) FROM ${templateTable} WHERE id=${id}`),
            };
        };
        const defaultTemplate = sql(`SELECT setting_value FROM ${config.tablePrefix}system_settings WHERE setting_name='default_template'`);
        let usedTemplate, parentTemplate, defaultRefused, unusedTemplate;
        try {
            resetTemplates(0, [1, 2, 3, 4, 5, 6]);
            usedTemplate = await deleteTemplate(99951);
            resetTemplates(99951, []);
            parentTemplate = await deleteTemplate(99951);
            // 既定のテンプレートも文書が使っていると「使用中」の理由になるので、使われていないものを既定にする
            resetTemplates(0, []);
            sql(`UPDATE ${config.tablePrefix}system_settings SET setting_value='99951' WHERE setting_name='default_template'`);
            await refreshCache(page);
            defaultRefused = await deleteTemplate(99951);
            sql(`UPDATE ${config.tablePrefix}system_settings SET setting_value='${defaultTemplate}' WHERE setting_name='default_template'`);
            await refreshCache(page);
            resetTemplates(0, []);
            unusedTemplate = await deleteTemplate(99951);
        } finally {
            sql(`UPDATE ${config.tablePrefix}system_settings SET setting_value='${defaultTemplate}' WHERE setting_name='default_template'; ${dropTemplates}`);
            await refreshCache(page);
        }
        const refused = [usedTemplate, parentTemplate, defaultRefused];
        check('テンプレートの編集画面: 使用中・親・既定のテンプレートは消さず、編集画面で理由を知らせる',
            refused.every(r => r.screen === '16' && r.left === '1' && r.refusal.includes('「smoke <b>delete</b>」は削除できません。'))
            && /6 件のリソース/.test(usedTemplate.refusal) && /smoke user 5 \(99955\)/.test(usedTemplate.refusal)
            && !/smoke user 6/.test(usedTemplate.refusal) && /ほか 1 件/.test(usedTemplate.refusal)
            && /1 件のテンプレートの親/.test(parentTemplate.refusal) && /既定のテンプレート/.test(defaultRefused.refusal),
            JSON.stringify(refused));
        check('テンプレートの編集画面: 使われていないテンプレートは消えて、一覧へ移る',
            unusedTemplate.left === '0' && unusedTemplate.refusal === '' && unusedTemplate.screen !== '16', JSON.stringify(unusedTemplate));

        // 2-2f. 一覧の更新日時。記録の無い行（editedon が 0）は、昇順でも降順でも最後に回り、セルは「-」。
        // 編集画面には更新日時の行があり、作成日時（0）の行は無い。シェルの移動と全体の読み込みの両方で行う
        sql(`DELETE FROM ${chunkTable} WHERE name LIKE 'smoke_ts_%'`);
        sql(`INSERT INTO ${chunkTable} (name, description, snippet, published, category, createdon, editedon) VALUES ('smoke_ts_a', 'smoke', 'x', 1, 0, 0, 0), ('smoke_ts_b', 'smoke', 'x', 1, 0, 0, 1700000000)`);
        const stampId = sql(`SELECT id FROM ${chunkTable} WHERE name='smoke_ts_b'`);
        for (const full of [false, true]) {
            const results = {};
            for (const dir of ['desc', 'asc']) {
                const stampUrl = `index.php?a=140&q=smoke_ts_&orderby=editedon&orderdir=${dir}`;
                if (full) {
                    await page.goto(config.manager + stampUrl);
                    await waitForIdle(page);
                } else {
                    await page.evaluate(u => EvoShell.navigate(u), stampUrl);
                    await page.waitForURL(new RegExp(`orderdir=${dir}`), { timeout: 15000 });
                    await waitForIdle(page);
                    await page.waitForSelector('#mainPane [data-element-list="chunk"] tbody tr', { timeout: 15000 });
                }
                results[dir] = await page.locator('#mainPane [data-element-list="chunk"] tbody tr').evaluateAll(trs => trs.map(tr => ({
                    name: tr.dataset.title,
                    cell: tr.querySelector('td:last-child').textContent.trim(),
                })));
            }
            const editUrl = `index.php?a=78&id=${stampId}`;
            if (full) {
                await page.goto(config.manager + editUrl);
                await waitForIdle(page);
            } else {
                await page.evaluate(u => EvoShell.navigate(u), editUrl);
                await page.waitForSelector('#mainPane [data-field="editedon"]', { timeout: 15000 }).catch(() => {});
            }
            const editedonRow = await page.locator('#mainPane [data-field="editedon"]').count();
            const createdonRow = await page.locator('#mainPane [data-field="createdon"]').count();
            const stampError = /Fatal error|Uncaught|Parse error|Warning:/.test(await page.content());
            const ordered = ['desc', 'asc'].every(dir => results[dir].length === 2 && results[dir][0].name === 'smoke_ts_b' && results[dir][1].name === 'smoke_ts_a' && results[dir][1].cell === '-' && results[dir][0].cell !== '-');
            check(`一覧 a=140: 更新日時の並べ替えで記録の無い行が最後・編集画面に更新日時の行（${full ? '全体の読み込み' : 'シェルの移動'}）`,
                ordered && editedonRow === 1 && createdonRow === 0 && !stampError,
                JSON.stringify({ results, editedonRow, createdonRow, stampError }));
        }
        sql(`DELETE FROM ${chunkTable} WHERE name LIKE 'smoke_ts_%'`);

        // 2-2d. モジュールの削除（a=110）も同じ処理を通る。一覧の定義が無い種類でも、モジュール管理（a=106）へ戻る
        const moduleTable = `${config.tablePrefix}site_modules`;
        const smokeModule = 'smoke_delete_module';
        sql(`DELETE FROM ${moduleTable} WHERE name='${smokeModule}'`);
        sql(`INSERT INTO ${moduleTable} (name, description) VALUES ('${smokeModule}', 'smoke')`);
        const moduleId = sql(`SELECT id FROM ${moduleTable} WHERE name='${smokeModule}'`);
        await page.goto(config.manager + 'index.php?a=106');
        await waitForIdle(page);
        const modulePosts = [];
        const onModuleResponse = r => { if (r.request().method() === 'POST' && /[?&]a=110(&|$)/.test(r.url())) { modulePosts.push(r.status()); } };
        page.on('response', onModuleResponse);
        await page.evaluate(id => EvoCsrf.post('index.php?a=110&id=' + id), moduleId);
        await page.waitForURL(/a=106/, { timeout: 15000 }).catch(() => {});
        await waitForIdle(page);
        page.off('response', onModuleResponse);
        const moduleLeft = sql(`SELECT COUNT(*) FROM ${moduleTable} WHERE name='${smokeModule}'`);
        const moduleTables = await page.locator('#mainPane [data-table="modules"]').count();
        const moduleError = /Fatal error|Uncaught|Parse error/.test(await page.content());
        check('モジュール a=110: 削除してモジュール管理に戻る',
            moduleLeft === '0' && modulePosts.includes(302) && /a=106/.test(page.url()) && moduleTables === 1 && !moduleError,
            JSON.stringify({ moduleLeft, modulePosts, moduleTables, moduleError, url: page.url() }));
        sql(`DELETE FROM ${moduleTable} WHERE name='${smokeModule}'`);

        // 2-2g. リソースの削除・移動のあとの知らせの「元に戻す」（a=145）。親 2 件と子・孫を SQL で作り、子リソースの一覧（a=120）の
        // 行のメニューから削除 → 「元に戻す」で子孫ごと戻る、移動（a=52）→「元に戻す」で元の親と並び順に戻る、2 行を選んで一括の削除 → 「元に戻す」で戻る。
        // 「元に戻す」は続けて 2 回押し、POST が 1 本だけ出ることも見る（二度押しで「もう元に戻せません」にならない）。
        // シェルの移動と全体の読み込みの両方で行う
        const contentTable = `${config.tablePrefix}site_content`;
        const undoIds = '99901,99902,99903,99904,99905';
        const undoState = () => sql(`SELECT GROUP_CONCAT(CONCAT(id,':',parent,':',menuindex,':',deleted) ORDER BY id SEPARATOR ' ') FROM ${contentTable} WHERE id IN (${undoIds})`);
        const undoStart = '99901:0:90:0 99902:99901:3:0 99903:99902:0:0 99904:0:91:0 99905:99901:5:0';
        // ボタンを持つ知らせは 10 秒で消える。通信が落ち着くのを待つ間に消えないよう、出たらすぐにマウスを乗せた状態にする
        const holdUndoNotice = async () => {
            await page.waitForSelector('#evoNotice .evo-notice-action', { timeout: 15000 }).catch(() => {});
            await page.evaluate(() => document.querySelectorAll('#evoNotice .evo-notice').forEach(n => n.dispatchEvent(new MouseEvent('mouseenter'))));
        };
        const pressUndo = async () => {
            const posts = [];
            const onUndo = r => { if (r.request().method() === 'POST' && /[?&]a=145(&|$)/.test(r.url())) { posts.push(r.status()); } };
            page.on('response', onUndo);
            await holdUndoNotice();
            await waitForIdle(page);
            const label = await page.locator('#evoNotice .evo-notice-action').last().textContent().catch(() => '');
            await page.evaluate(() => {
                const buttons = document.querySelectorAll('#evoNotice .evo-notice-action');
                const button = buttons[buttons.length - 1];
                if (button) {
                    button.click();
                    button.click();
                }
            });
            await page.waitForFunction(() => Array.from(document.querySelectorAll('#evoNotice .evo-notice-message')).length > 0 && !document.querySelector('#evoNotice .evo-notice-action'), null, { timeout: 15000 }).catch(() => {});
            await page.waitForSelector('#mainPane tbody button[data-row-menu="99902"]', { timeout: 15000 }).catch(() => {});
            await waitForIdle(page);
            page.off('response', onUndo);
            return { label, posts };
        };
        for (const full of [false, true]) {
            sql(`DELETE FROM ${contentTable} WHERE id IN (${undoIds})`);
            sql(`INSERT INTO ${contentTable} (id, type, contentType, pagetitle, parent, isfolder, menuindex, published, alias, content) VALUES
                (99901, 'document', 'text/html', 'smoke undo A', 0, 1, 90, 0, 'smoke-undo-a', ''),
                (99902, 'document', 'text/html', 'smoke undo A-1', 99901, 1, 3, 0, 'smoke-undo-a-1', ''),
                (99903, 'document', 'text/html', 'smoke undo A-1-1', 99902, 0, 0, 0, 'smoke-undo-a-1-1', ''),
                (99904, 'document', 'text/html', 'smoke undo B', 0, 0, 91, 0, 'smoke-undo-b', ''),
                (99905, 'document', 'text/html', 'smoke undo A-2', 99901, 0, 5, 0, 'smoke-undo-a-2', '')`);
            const openList = async () => {
                if (full) {
                    await page.goto(config.manager + 'index.php?a=120&id=99901');
                } else {
                    await page.evaluate(() => EvoShell.navigate('index.php?a=120&id=99901'));
                }
                await page.waitForSelector('#mainPane tbody button[data-row-menu="99902"]', { timeout: 15000 }).catch(() => {});
                await waitForIdle(page);
                await page.evaluate(() => document.querySelectorAll('#evoNotice .evo-notice').forEach(n => n.remove()));
            };
            const mode = full ? '全体の読み込み' : 'シェルの移動';

            await openList();
            await page.locator('#mainPane tbody button[data-row-menu="99902"]').click();
            await page.locator('#cntxm [data-menu-item="6"]').click();
            await page.waitForSelector('dialog.evo-dialog[open]', { timeout: 15000 }).catch(() => {});
            await clickAlertOk(page);
            await holdUndoNotice();
            const trashed = undoState();
            const undoneTrash = await pressUndo();
            check(`リソースの削除 → 知らせの「元に戻す」で子孫ごと戻る（${mode}）`,
                trashed === '99901:0:90:0 99902:99901:3:1 99903:99902:0:1 99904:0:91:0 99905:99901:5:0' && undoState() === undoStart
                && undoneTrash.label !== '' && undoneTrash.posts.join() === '302' && await page.locator('dialog.evo-dialog[open]').count() === 0 && /a=120&id=99901/.test(page.url())
                && !/Fatal error|Uncaught|Parse error|Warning:/.test(await page.content()),
                JSON.stringify({ trashed, after: undoState(), undoneTrash, url: page.url() }));

            await openList();
            await page.locator('#mainPane tbody button[data-row-menu="99902"]').click();
            await page.locator('#cntxm [data-menu-item="51"]').click();
            await page.waitForSelector('#mainPane [data-move-form]', { timeout: 15000 }).catch(() => {});
            await page.evaluate(() => { document.querySelector('[data-move-form]').elements.new_parent.value = '99904'; });
            await page.locator('#mainPane [data-move-action="save"]').click();
            await holdUndoNotice();
            await waitForIdle(page);
            const moved = undoState();
            const undoneMove = await pressUndo();
            check(`リソースの移動 → 知らせの「元に戻す」で元の親と並び順に戻る（${mode}）`,
                moved === '99901:0:90:0 99902:99904:1:0 99903:99902:0:0 99904:0:91:0 99905:99901:5:0' && undoState() === undoStart
                && undoneMove.label !== '' && undoneMove.posts.join() === '302' && /a=120&id=99901/.test(page.url())
                && !/Fatal error|Uncaught|Parse error|Warning:/.test(await page.content()),
                JSON.stringify({ moved, after: undoState(), undoneMove, url: page.url() }));

            await openList();
            for (const id of [99902, 99905]) {
                await page.locator(`#mainPane tbody input[name="batch[]"][value="${id}"]`).check();
            }
            await page.locator('button[data-batch-op="delete"]').click();
            await page.waitForSelector('dialog.evo-dialog[open]', { timeout: 15000 }).catch(() => {});
            await clickAlertOk(page);
            await holdUndoNotice();
            const batchTrashed = undoState();
            const undoneBatch = await pressUndo();
            check(`リソースの一括の削除 → 知らせの「元に戻す」で選んだ分と子孫が戻る（${mode}）`,
                batchTrashed === '99901:0:90:0 99902:99901:3:1 99903:99902:0:1 99904:0:91:0 99905:99901:5:1' && undoState() === undoStart
                && undoneBatch.label !== '' && undoneBatch.posts.join() === '302' && /a=120&id=99901/.test(page.url())
                && !/Fatal error|Uncaught|Parse error|Warning:/.test(await page.content()),
                JSON.stringify({ batchTrashed, after: undoState(), undoneBatch, url: page.url() }));
        }
        // 移動先にエイリアスが空の文書（URL は ID の 99905）があるとき、エイリアスが 99905 の文書だけを断り、数字で始まるだけの 99905-foo は移せる
        const moveWithAlias = async alias => {
            sql(`UPDATE ${contentTable} SET parent=99901, menuindex=3, alias='${alias}' WHERE id=99902`);
            sql(`UPDATE ${contentTable} SET parent=99904, alias='' WHERE id=99905`);
            await page.goto(config.manager + 'index.php?a=51&id=99902');
            await page.waitForSelector('#mainPane [data-move-form]', { timeout: 15000 }).catch(() => {});
            await waitForIdle(page);
            await page.evaluate(() => { document.querySelector('[data-move-form]').elements.new_parent.value = '99904'; });
            // 断る知らせはブラウザーの alert()
            let denied = false;
            const onDialog = d => { denied = true; d.accept(); };
            page.on('dialog', onDialog);
            await page.locator('#mainPane [data-move-action="save"]').click();
            for (let i = 0; i < 60 && !denied && !await page.locator('#evoNotice .evo-notice-action').count().catch(() => 0); i++) {
                await page.waitForTimeout(250);
            }
            await waitForIdle(page);
            page.off('dialog', onDialog);
            return `${denied ? '断る' : '移す'}:${sql(`SELECT parent FROM ${contentTable} WHERE id=99902`)}`;
        };
        const movedAliases = { '99905-foo': await moveWithAlias('99905-foo'), '99905': await moveWithAlias('99905') };
        check('リソースの移動: エイリアスが移動先の文書の ID で始まるだけなら移し、ID と同じなら断る',
            movedAliases['99905-foo'] === '移す:99904' && movedAliases['99905'] === '断る:99901', JSON.stringify(movedAliases));
        // 画面のスクリプトの読み込みが遅くても、準備が終わる前のクリックが捨てられない（.evo-pane-pending の間はクリックを受け付けず、
        // Playwright の click() は受け付けるまで待つ）
        sql(`UPDATE ${contentTable} SET parent=99901, menuindex=3, alias='smoke-undo-a-1' WHERE id=99902`);
        await page.goto(config.manager + 'index.php?a=120&id=99901');
        await waitForIdle(page);
        const slowScript = /\/move-document\.js/;
        await page.route(slowScript, async route => {
            await sleep(1500);
            await route.continue();
        });
        await page.evaluate(() => EvoShell.navigate('index.php?a=51&id=99902'));
        await page.waitForSelector('#mainPane [data-move-form]', { timeout: 15000 }).catch(() => {});
        const slowPending = await page.evaluate(() => {
            document.querySelector('[data-move-form]').elements.new_parent.value = '99904';
            return document.getElementById('mainPane').classList.contains('evo-pane-pending');
        });
        await page.locator('#mainPane [data-move-action="save"]').click();
        await page.waitForSelector('#evoNotice .evo-notice-action', { timeout: 15000 }).catch(() => {});
        await waitForIdle(page);
        await page.unroute(slowScript);
        const slowParent = sql(`SELECT parent FROM ${contentTable} WHERE id=99902`);
        check('シェル: 画面のスクリプトの読み込みが遅くても、準備が終わる前に押した「保存」が捨てられない（リソースの移動）',
            slowPending && slowParent === '99904', JSON.stringify({ slowPending, slowParent, url: page.url() }));
        sql(`DELETE FROM ${contentTable} WHERE id IN (${undoIds})`);

        // 2-2h. リソースツリーのドラッグでの移動（a=146）と、知らせの「元に戻す」（a=145 の format=json）。
        // 本文で別のリソースを書きかけのまま動かし、書きかけの入力・編集中の印（active_users）・開いているフォルダー・
        // ツリーのスクロールが変わらないことも見る
        const treeIds = '99911,99912,99913,99914,99915,99916,99917,99918';
        const treeState = () => sql(`SELECT GROUP_CONCAT(CONCAT(id,':',parent,':',menuindex,':',isfolder) ORDER BY id SEPARATOR ' ') FROM ${contentTable} WHERE id IN (${treeIds})`);
        const treeStart = '99911:0:90:1 99912:99911:3:0 99913:99911:4:1 99914:99913:0:0 99915:0:91:0 99916:0:92:1 99917:99916:0:0 99918:0:93:0';
        const treeRow = id => page.locator(`#node${id} > .tree-row`);
        const treeToggle = id => treeRow(id).locator('.tree-toggle');
        const activeUser = () => sql(`SELECT CONCAT(action,':',id) FROM ${config.tablePrefix}active_users WHERE username='${config.adminUser}'`);
        const treeView = () => page.evaluate(() => ({
            opened: [...document.querySelectorAll('#treeRoot .tree-row[aria-expanded="true"]')].map(r => r.parentNode.id).join(','),
            scroll: document.getElementById('treePane').scrollTop,
            input: document.querySelector('#mainPane [name="pagetitle"]').value,
            dirty: window.documentDirty,
        }));
        // 行の名前をつかみ、落とす先の行の中の縦の位置 at（上端 0 〜 下端 1。真ん中は「子にする」）まで動かす
        // フォルダーの開閉の動き（.treeSlide）のあいだは下の行が動くので、終わってから位置を測る
        const holdTreeRow = async (id, toId, at = 0.5) => {
            await page.waitForFunction(() => !document.querySelector('#treeHolder .treeSlide'), null, { timeout: 5000 });
            // 縦の狭い画面では、つかむ行・落とす先の行が欄の外や端に来る。端の近くではドラッグ中に欄が自動でスクロールして
            // 落とす位置がずれるので、落とす先の行を欄の中ほどへスクロールしておく
            await treeRow(id).scrollIntoViewIfNeeded();
            await treeRow(toId).evaluate(row => row.scrollIntoView({ block: 'center' }));
            const from = await treeRow(id).locator(':scope > span:not([aria-hidden])').boundingBox();
            const to = await treeRow(toId).boundingBox();
            const x = (await treeRow(toId).locator(':scope > span:not([aria-hidden])').boundingBox()).x + 12;
            const y = to.y + to.height * at;
            await page.mouse.move(from.x + 12, from.y + from.height / 2);
            await page.mouse.down();
            await page.mouse.move(from.x + 18, from.y + from.height / 2, { steps: 3 });
            await page.mouse.move(x, y, { steps: 6 });
            // dragover は間を空けて届くので、最後の位置の印になるまで待つ
            await page.waitForTimeout(300);
            await page.mouse.move(x + 2, y);
            await page.waitForTimeout(100);
        };
        // 動かして離す。離す直前の印（is-drop-into・before・after）の付いた行を返す。settle: false なら、応答を待たずに戻る
        const treeMark = () => page.evaluate(() => [...document.querySelectorAll('#treeHolder :is(.is-drop-into, .is-drop-before, .is-drop-after)')]
            .map(r => r.parentNode.id + (/is-drop-(before|after)/.exec(r.className) || ['', ''])[1].replace(/^./, ':$&')).join(','));
        const dragTreeRow = async (id, toId, { settle = true, at = 0.5 } = {}) => {
            await holdTreeRow(id, toId, at);
            const dragging = await page.evaluate(() => document.querySelectorAll('#treeHolder .is-dragging').length);
            const mark = await treeMark();
            await page.mouse.up();
            if (settle) {
                await waitForIdle(page);
            }
            return { dragging, mark };
        };
        const treeNotice = () => page.evaluate(() => [...document.querySelectorAll('#evoNotice .evo-notice:not(.is-leaving) .evo-notice-message')].map(n => n.textContent).join('/'));
        const clearTreeNotice = () => page.evaluate(() => document.querySelectorAll('#evoNotice .evo-notice').forEach(n => n.remove()));
        const treePosts = [];
        const onTreePost = r => { const m = /[?&]a=(145|146)(&|$)/.exec(r.url()); if (r.request().method() === 'POST' && m) { treePosts.push(`${m[1]}:${r.status()}`); } };
        sql(`DELETE FROM ${contentTable} WHERE id IN (${treeIds})`);
        sql(`INSERT INTO ${contentTable} (id, type, contentType, pagetitle, parent, isfolder, menuindex, published, alias, content) VALUES
            (99911, 'document', 'text/html', 'smoke tree A', 0, 1, 90, 1, 'smoke-tree-a', ''),
            (99912, 'document', 'text/html', 'smoke tree A-1', 99911, 0, 3, 1, 'smoke-tree-a-1', ''),
            (99913, 'document', 'text/html', 'smoke tree A-2', 99911, 1, 4, 1, 'smoke-tree-a-2', ''),
            (99914, 'document', 'text/html', 'smoke tree A-2-1', 99913, 0, 0, 1, 'smoke-tree-a-2-1', ''),
            (99915, 'document', 'text/html', 'smoke tree B', 0, 0, 91, 1, 'smoke-tree-b', ''),
            (99916, 'document', 'text/html', 'smoke tree C', 0, 1, 92, 1, 'smoke-tree-c', ''),
            (99917, 'document', 'text/html', 'smoke tree C-1', 99916, 0, 0, 1, 'smoke-tree-c-1', ''),
            (99918, 'document', 'text/html', 'smoke tree D', 0, 0, 93, 1, 'smoke-tree-d', '')`);
        const treeViewport = page.viewportSize();
        await page.setViewportSize({ width: 1280, height: 380 });
        await page.goto(config.manager + 'index.php?a=27&id=99918');
        await waitForIdle(page);
        for (const id of [99911, 99913, 99916]) {
            await treeToggle(id).click();
            await page.waitForSelector(`#c${id} .tree-row`, { timeout: 15000 }).catch(() => {});
        }
        await waitForIdle(page);
        await page.evaluate(() => {
            document.getElementById('treePane').scrollTop = 100000;
            const title = document.querySelector('#mainPane [name="pagetitle"]');
            title.value = 'smoke tree D edited';
            title.dispatchEvent(new Event('change', { bubbles: true }));
        });
        const treeBefore = await treeView();
        page.on('response', onTreePost);

        const dropInto = await dragTreeRow(99912, 99916);
        const treeAfter = await treeView();
        const treeMoved = treeState();
        check('ツリーのドラッグ: 開いたフォルダーの上に落とすと、その子の末尾に入る',
            dropInto.dragging === 1 && dropInto.mark === 'node99916' && treePosts.join() === '146:200'
            && treeMoved === treeStart.replace('99912:99911:3:0', '99912:99916:1:0')
            && await page.locator('#c99916 > #node99912').isVisible() && await treeNotice() === '移動しました。URL が変わりました。',
            JSON.stringify({ dropInto, treePosts, treeMoved, notice: await treeNotice() }));
        check('ツリーのドラッグ: 開いているフォルダー・スクロール・本文の書きかけ・編集中の印が変わらない',
            treeBefore.opened.split(',').length >= 3 && treeBefore.scroll > 0 && treeBefore.dirty === true
            && JSON.stringify(treeAfter) === JSON.stringify(treeBefore) && activeUser() === '27:99918',
            JSON.stringify({ treeBefore, treeAfter, activeUser: activeUser() }));

        treePosts.length = 0;
        await page.locator('#evoNotice .evo-notice-action').last().click();
        await waitForIdle(page);
        const treeUndone = await treeView();
        check('ツリーのドラッグ: 「元に戻す」で元の親と並び順に戻り、本文は移らない',
            treePosts.join() === '145:200' && treeState() === treeStart && (await treeNotice()).endsWith('元に戻しました。')
            && JSON.stringify(treeUndone) === JSON.stringify(treeBefore) && /a=27&id=99918/.test(page.url()) && activeUser() === '27:99918'
            && await page.locator('#c99911 > #node99912').isVisible(),
            JSON.stringify({ treePosts, state: treeState(), notice: await treeNotice(), treeUndone, url: page.url(), activeUser: activeUser() }));

        treePosts.length = 0;
        await clearTreeNotice();
        await dragTreeRow(99917, 99915);
        check('ツリーのドラッグ: 子のないページの上に落とすと、フォルダーになって開き、落とした先と元の親の URL も知らせる',
            treeState() === treeStart.replace('99915:0:91:0', '99915:0:91:1').replace('99916:0:92:1', '99916:0:92:0').replace('99917:99916:0:0', '99917:99915:1:0')
            && await page.locator('#c99915 > #node99917').isVisible()
            && await treeNotice() === '移動しました。URL が変わりました。「smoke tree C」の URL も変わりました。「smoke tree B」の URL も変わりました。',
            JSON.stringify({ state: treeState(), notice: await treeNotice() }));
        await page.locator('#evoNotice .evo-notice-action').last().click();
        await waitForIdle(page);

        treePosts.length = 0;
        const dropChild = await dragTreeRow(99911, 99914);
        check('ツリーのドラッグ: 自分の子孫の上では印が出ず、落としても何も起きない',
            dropChild.dragging === 1 && dropChild.mark === '' && treePosts.length === 0 && treeState() === treeStart,
            JSON.stringify({ dropChild, treePosts, state: treeState() }));

        sql(`REPLACE INTO ${config.tablePrefix}active_users (internalKey, username, lasthit, id, action, ip) VALUES (99990, 'smoke-other', UNIX_TIMESTAMP(), 99912, '27', '127.0.0.1')`);
        await clearTreeNotice();
        await dragTreeRow(99912, 99916);
        const lockedText = await page.locator('dialog.evo-dialog[open] .evo-dialog-message').textContent({ timeout: 5000 }).catch(() => '');
        check('ツリーのドラッグ: ほかの人が編集中のリソースは断る',
            treePosts.join() === '146:200' && /smoke-other さんが編集中です/.test(lockedText) && treeState() === treeStart && await treeNotice() === '',
            JSON.stringify({ treePosts, lockedText, state: treeState() }));
        await clickAlertOk(page);
        const beforeRefused = activeUser();
        const refusedEdit = await page.evaluate(async () => (await fetch('index.php?a=27&id=99912')).text());
        check('編集中のリソースを開こうとして断られても、断られた人の編集中の印は開く前のまま',
            /smoke-other さんが /.test(refusedEdit) && beforeRefused === '27:99918' && activeUser() === beforeRefused,
            JSON.stringify({ beforeRefused, after: activeUser() }));
        sql(`DELETE FROM ${config.tablePrefix}active_users WHERE internalKey=99990`);

        // 画面の印に頼らない、サーバーの確かめ
        const placeDirect = await page.evaluate(async () => {
            const post = async data => (await Evo.post('index.php?a=146', data)).json();
            const undo = await Evo.post('index.php?a=145&format=json&token=' + '0'.repeat(32));
            return {
                get: (await fetch('index.php?a=146&id=99912&parent=99916&from=99911')).status,
                undoGet: (await fetch('index.php?a=145&format=json')).status,
                undoUnknown: (await undo.json()).ok,
                noToken: (await fetch('index.php?a=146', { method: 'POST', headers: { 'X-CSRF-Token': 'x' }, body: new URLSearchParams({ id: 99912, parent: 99916, from: 99911 }) })).status,
                unreadable: await post({ id: 99912, parent: 'x', from: 99911 }),
                outdated: await post({ id: 99912, parent: 99916, from: 99915 }),
                loop: await post({ id: 99911, parent: 99914, from: 0 }),
                gone: await post({ id: 99912, parent: 99919, from: 99911 }),
            };
        });
        check('ツリーのドラッグ: GET・トークンなし・読めない値・古い親・循環を断り、何も変えない',
            placeDirect.get === 405 && placeDirect.undoGet === 405 && placeDirect.undoUnknown === false && placeDirect.noToken === 403
            && !placeDirect.unreadable.ok && !placeDirect.outdated.ok && placeDirect.outdated.reload === true && !placeDirect.loop.ok
            && !placeDirect.gone.ok && placeDirect.gone.reload === true
            && treeState() === treeStart,
            JSON.stringify({ placeDirect, state: treeState() }));
        page.off('response', onTreePost);
        await page.evaluate(() => { window.documentDirty = false; });

        // 置く処理の応答が届く前後の、本文の操作。応答を止めておき、順を決めてから届ける。
        // reply を渡すと、サーバーへ送らずにその応答を返す
        const holdResponse = async (pattern, reply) => {
            let release;
            let arrived;
            const gate = new Promise(resolve => { release = resolve; });
            const reached = new Promise(resolve => { arrived = resolve; });
            // 受けるのは 1 回だけ。times: 1 で外すと、Chromium では外す瞬間に出たほかの要求がサーバーへ届かないまま残るので、外さずに素通しする
            let held = false;
            await page.route(pattern, async route => {
                if (held) {
                    await route.fallback();
                    return;
                }
                held = true;
                const answer = reply || { response: await route.fetch() };
                arrived();
                await gate;
                await route.fulfill(answer);
            });
            return { release, reached };
        };
        const openTreeDocument = async id => {
            await page.goto(config.manager + 'index.php?a=27&id=' + id);
            await waitForIdle(page);
            await clearTreeNotice();
        };
        const treeForm = () => page.evaluate(() => {
            const f = document.querySelector('#mainPane form[data-tree-document]').elements;
            return {
                title: f.pagetitle.value, parent: f.parent.value, label: document.getElementById('parentName').textContent.trim(),
                menuindex: f.menuindex.value, isfolder: f.isfolder.value, folderChecked: f.isfoldercheck.checked,
                folderFixed: f.isfoldercheck.disabled, dirty: window.documentDirty,
            };
        });
        const saveTreeDocument = async () => {
            await page.locator('#save a').click();
            await waitForIdle(page);
        };

        await openTreeDocument(99912);
        const heldPlace = await holdResponse(/[?&]a=146(&|$)/);
        const heldScreen = await holdResponse(/[?&]a=27&id=99918(&|$)/);
        await dragTreeRow(99912, 99916, { settle: false });
        await heldPlace.reached;
        await treeRow(99918).locator(':scope > span:not([aria-hidden])').click();
        await heldScreen.reached;
        const placedWhileOpening = page.waitForSelector('#evoNotice .evo-notice-action', { timeout: 10000 }).catch(() => null);
        heldPlace.release();
        await placedWhileOpening;
        await page.waitForTimeout(200);
        heldScreen.release();
        await waitForIdle(page);
        const openedNext = { url: page.url(), title: (await treeForm()).title };
        check('ツリーのドラッグ: 応答を待つあいだに押した別の行の画面が開く',
            /a=27&id=99918/.test(openedNext.url) && openedNext.title === 'smoke tree D' && treeState() === treeStart.replace('99912:99911:3:0', '99912:99916:1:0'),
            JSON.stringify({ openedNext, state: treeState() }));
        await page.locator('#evoNotice .evo-notice-action').last().click();
        await waitForIdle(page);

        await openTreeDocument(99912);
        const heldTyping = await holdResponse(/[?&]a=146(&|$)/);
        await dragTreeRow(99912, 99916, { settle: false });
        await heldTyping.reached;
        await page.locator('#mainPane [name="pagetitle"]').fill('smoke tree A-1 edited');
        heldTyping.release();
        await waitForIdle(page);
        const typedForm = await treeForm();
        await saveTreeDocument();
        check('ツリーのドラッグ: 応答を待つあいだに入力を始めたら、入力を残して親と並び順の欄を合わせ、更新しても元へ戻らない',
            typedForm.title === 'smoke tree A-1 edited' && typedForm.dirty === true && typedForm.parent === '99916'
            && typedForm.label === '99916 (smoke tree C)' && typedForm.menuindex === '1'
            && treeState() === treeStart.replace('99912:99911:3:0', '99912:99916:1:0')
            && sql(`SELECT pagetitle FROM ${contentTable} WHERE id=99912`) === 'smoke tree A-1 edited',
            JSON.stringify({ typedForm, state: treeState() }));
        sql(`UPDATE ${contentTable} SET parent=99911, menuindex=3 WHERE id=99912`);

        // 「アクセスログを記録」（donthit の逆）は、触らずに保存しても変わらず、チェックを外して保存したときだけ変わる
        const settingsTable = `${config.tablePrefix}system_settings`;
        const visitorsBefore = sql(`SELECT setting_value FROM ${settingsTable} WHERE setting_name='track_visitors'`);
        const donthitSaves = [];
        try {
            sql(`REPLACE INTO ${settingsTable} (setting_name, setting_value) VALUES ('track_visitors', '1')`);
            await refreshCache(page);
            for (const click of [false, false, true, false]) {
                await openTreeDocument(99912);
                const logVisits = page.locator('#mainPane [name="donthitcheck"]');
                if (click) {
                    await logVisits.evaluate(field => field.click()); // 開いていないタブの中にある
                }
                const checked = await logVisits.isChecked();
                await saveTreeDocument();
                donthitSaves.push(`${checked}:${sql(`SELECT donthit FROM ${contentTable} WHERE id=99912`)}`);
            }
        } finally {
            sql(visitorsBefore === ''
                ? `DELETE FROM ${settingsTable} WHERE setting_name='track_visitors'`
                : `UPDATE ${settingsTable} SET setting_value='${visitorsBefore}' WHERE setting_name='track_visitors'`);
            sql(`UPDATE ${contentTable} SET donthit=0 WHERE id=99912`);
            await refreshCache(page);
        }
        check('「アクセスログを記録」は、変えずに保存しても反転せず、チェックを外すと記録しない設定で保存される',
            donthitSaves.join() === 'true:0,true:0,false:1,false:1', donthitSaves.join());

        // 応答が届く前に「更新」を押す。欄を合わせてから 1 回だけ送る。断られた・失敗したときも送り、
        // 待つあいだに別の行を押したら、確認のあと、移れば送らず、とどまれば送る
        const treeSaves = [];
        const onTreeSave = r => {
            if (r.method() === 'POST' && !/[?&]a=14[56](&|$)/.test(r.url()) && /name="pagetitle"/.test(r.postData() || '')) {
                treeSaves.push(r.url());
            }
        };
        const heldSave = () => page.evaluate(() => ({
            loading: EvoShell.isPaneLoading(), dirty: window.documentDirty,
            busy: !!document.querySelector('#mainPane form[data-tree-document].evo-submitting'),
        }));
        const treeTitle = () => sql(`SELECT pagetitle FROM ${contentTable} WHERE id=99912`);
        const saveWhileHeld = async held => {
            await held.reached;
            await page.locator('#save a').click();
            await page.waitForTimeout(200);
            const state = { ...await heldSave(), sent: treeSaves.length };
            held.release();
            await waitForIdle(page);
            return { ...state, total: treeSaves.length, title: treeTitle(), tree: treeState() };
        };
        const isHeldOnce = s => s.loading && s.dirty && s.busy && s.sent === 0 && s.total === 1;
        const treeMovedState = treeStart.replace('99912:99911:3:0', '99912:99916:1:0');
        page.on('request', onTreeSave);

        await openTreeDocument(99912);
        const heldSaving = await holdResponse(/[?&]a=146(&|$)/);
        await dragTreeRow(99912, 99916, { settle: false });
        await heldSaving.reached;
        await page.locator('#mainPane [name="pagetitle"]').fill('smoke tree held 1');
        const savedOnMove = await saveWhileHeld(heldSaving);
        check('ツリーのドラッグ: 応答の前に「更新」を押すと、欄を合わせてから 1 回だけ送り、元の場所へ戻らない',
            isHeldOnce(savedOnMove) && savedOnMove.title === 'smoke tree held 1' && savedOnMove.tree === treeMovedState,
            JSON.stringify(savedOnMove));

        sql(`UPDATE ${contentTable} SET parent=99911, menuindex=3 WHERE id=99912`);
        await openTreeDocument(99912);
        await dragTreeRow(99912, 99916);
        treeSaves.length = 0;
        const heldUndo = await holdResponse(/[?&]a=145(&|$)/);
        await page.locator('#evoNotice .evo-notice-action').last().click();
        const savedOnUndo = await saveWhileHeld(heldUndo);
        check('ツリーのドラッグ: 「元に戻す」の応答の前に「更新」を押しても、戻した場所のまま保存する',
            isHeldOnce(savedOnUndo) && savedOnUndo.tree === treeStart, JSON.stringify(savedOnUndo));

        const savedOnFailure = [];
        for (const [title, reply] of [
            ['smoke tree held 2', { status: 200, contentType: 'application/json', body: '{"ok":false,"message":"refused"}' }],
            ['smoke tree held 3', { status: 500, contentType: 'text/html', body: 'error' }],
        ]) {
            await openTreeDocument(99912);
            treeSaves.length = 0;
            const heldFailure = await holdResponse(/[?&]a=146(&|$)/, reply);
            await dragTreeRow(99912, 99916, { settle: false });
            await heldFailure.reached;
            await page.locator('#mainPane [name="pagetitle"]').fill(title);
            savedOnFailure.push(await saveWhileHeld(heldFailure));
            await clickAlertOk(page);
        }
        check('ツリーのドラッグ: 移動が断られた・失敗したときも、待たせた「更新」を送る',
            savedOnFailure.every((s, i) => isHeldOnce(s) && s.title === `smoke tree held ${i + 2}` && s.tree === treeStart),
            JSON.stringify(savedOnFailure));

        const leftWhileHeld = {};
        for (const leave of [false, true]) {
            await openTreeDocument(99912);
            treeSaves.length = 0;
            const heldLeaving = await holdResponse(/[?&]a=146(&|$)/);
            await dragTreeRow(99912, 99916, { settle: false });
            await heldLeaving.reached;
            await page.locator('#mainPane [name="pagetitle"]').fill(`smoke tree leave ${leave}`);
            // 2 回押すと、画面の側が未保存の印を消す。そのあとでも確認が出る
            await page.evaluate(() => { document.querySelector('#save a').click(); document.querySelector('#save a').click(); });
            let asked = 0;
            page.once('dialog', dialog => { asked++; return leave ? dialog.accept() : dialog.dismiss(); });
            await treeRow(99918).locator(':scope > span:not([aria-hidden])').click();
            await page.waitForTimeout(200);
            heldLeaving.release();
            await waitForIdle(page);
            leftWhileHeld[leave] = { asked, total: treeSaves.length, title: treeTitle(), tree: treeState(), url: page.url() };
            sql(`UPDATE ${contentTable} SET parent=99911, menuindex=3 WHERE id=99912`);
        }
        page.off('request', onTreeSave);
        check('ツリーのドラッグ: 「更新」を待たせているあいだに別の行を押すと確認が出る。とどまれば 1 回だけ送り、移れば送らない',
            leftWhileHeld.false.asked === 1 && leftWhileHeld.false.total === 1 && leftWhileHeld.false.title === 'smoke tree leave false'
            && leftWhileHeld.true.asked === 1 && leftWhileHeld.true.total === 0 && leftWhileHeld.true.title === 'smoke tree leave false'
            && /a=27&id=99918/.test(leftWhileHeld.true.url)
            && [leftWhileHeld.false, leftWhileHeld.true].every(s => s.tree === treeMovedState),
            JSON.stringify(leftWhileHeld));

        // 元の親を開いたまま、最後の子を外へ出す。書きかけなら欄だけを合わせ、書きかけでなければ取り直す
        const emptied = treeStart.replace('99915:0:91:0', '99915:0:91:1').replace('99916:0:92:1', '99916:0:92:0').replace('99917:99916:0:0', '99917:99915:1:0');
        await openTreeDocument(99916);
        // 前の節で最後に開いた文書（99918）に合わせて、99916 が閉じていることがある
        if (!await treeRow(99917).isVisible()) {
            await treeToggle(99916).click();
            await treeRow(99917).waitFor({ timeout: 15000 });
        }
        await page.locator('#mainPane [name="pagetitle"]').fill('smoke tree C edited');
        await dragTreeRow(99917, 99915);
        const emptiedForm = await treeForm();
        await page.locator('#evoNotice .evo-notice-action').last().click();
        await waitForIdle(page);
        const refilledForm = await treeForm();
        await clearTreeNotice();
        await dragTreeRow(99917, 99915);
        await saveTreeDocument();
        const emptiedState = treeState();
        await openTreeDocument(99915);
        await page.evaluate(() => { document.querySelector('#mainPane form[data-tree-document]').dataset.smokeOld = '1'; });
        await dragTreeRow(99917, 99916);
        const reloadedForm = await treeForm();
        const paneReloaded = await page.locator('#mainPane form[data-smoke-old]').count() === 0;
        await saveTreeDocument();
        check('ツリーのドラッグ: 元の親の投稿画面も、子がなくなったことに合わせ、更新してもフォルダーに戻らない',
            emptiedForm.title === 'smoke tree C edited' && emptiedForm.dirty === true
            && emptiedForm.isfolder === '0' && !emptiedForm.folderChecked && !emptiedForm.folderFixed
            && refilledForm.title === 'smoke tree C edited' && refilledForm.isfolder === '1' && refilledForm.folderChecked && refilledForm.folderFixed
            && emptiedState === emptied
            && paneReloaded && reloadedForm.dirty === false && reloadedForm.isfolder === '0' && !reloadedForm.folderFixed
            && treeState().replace('99917:99916:1:0', '99917:99916:0:0') === treeStart,
            JSON.stringify({ emptiedForm, refilledForm, emptiedState, paneReloaded, reloadedForm, state: treeState() }));
        await page.evaluate(() => { window.documentDirty = false; });

        // 続けて開閉したとき、先の保存がサーバーに遅れて届いても、最後の開閉が残る（#2381）。
        // 文書の画面を開くとその文書に合わせて閉じるので、文書でない画面で見る
        await page.goto(config.manager + 'index.php?a=2');
        await waitForIdle(page);
        const openedTreeRows = () => page.evaluate(() => [...document.querySelectorAll('#treeRoot .tree-row[aria-expanded="true"]')].map(r => r.parentNode.id).join(','));
        for (const id of (await openedTreeRows()).split(',').filter(Boolean).reverse()) {
            await page.locator(`#${id} > .tree-row .tree-toggle`).click();
            await waitForIdle(page);
        }
        let lateSaves = 0;
        const isTreeSave = url => /[?&]a=1&f=nodes/.test(url.href);
        await page.route(isTreeSave, async route => {
            if (/savestateonly/.test(route.request().postData() || '') && lateSaves++ === 0) {
                await sleep(1500);
            }
            await route.continue();
        });
        for (const id of [99911, 99916]) {
            await treeToggle(id).click();
            await page.locator(`#c${id} .tree-row`).first().waitFor({ timeout: 15000 });
        }
        const openedBefore = await openedTreeRows();
        await waitForIdle(page);
        await page.unroute(isTreeSave);
        await page.goto(config.manager + 'index.php?a=2');
        await waitForIdle(page);
        check('ツリーの開閉: 先の保存が遅れて届いても、読み直したあとに最後の開閉が残る',
            lateSaves > 0 && openedBefore === 'node99911,node99916' && await openedTreeRows() === openedBefore,
            JSON.stringify({ lateSaves, openedBefore, openedAfter: await openedTreeRows() }));

        // ツリーを押して、投稿画面の親・移動の画面の移動先を選ぶ。自分と子孫は断り、ほかは入る
        const pickTreeRow = async id => {
            if (!await treeRow(id).isVisible()) {
                await treeToggle(99911).click();
                await treeRow(id).waitFor({ timeout: 15000 });
            }
            await treeRow(id).locator(':scope > span:not([aria-hidden])').click();
            await page.waitForTimeout(200);
        };
        await openTreeDocument(99911);
        const refusals = [];
        const onRefusal = dialog => { refusals.push(dialog.message()); return dialog.accept(); };
        page.on('dialog', onRefusal);
        await page.evaluate(() => enableParentSelection(true));
        for (const id of [99911, 99912]) {
            await pickTreeRow(id);
        }
        const refusedParent = (await treeForm()).parent;
        await pickTreeRow(99916);
        page.off('dialog', onRefusal);
        const pickedParent = await treeForm();
        await page.evaluate(() => { window.documentDirty = false; });
        await page.goto(config.manager + 'index.php?a=51&id=99911');
        await waitForIdle(page);
        const moveRefusals = [];
        for (const id of [99911, 99912]) {
            await pickTreeRow(id);
            moveRefusals.push(await page.locator('dialog.evo-dialog[open] .evo-dialog-message').textContent({ timeout: 5000 }).catch(() => ''));
            await clickAlertOk(page);
        }
        const moveTarget = () => page.evaluate(() => document.querySelector('[data-move-form]').elements.new_parent.value);
        const refusedTarget = await moveTarget();
        await pickTreeRow(99916);
        const pickedTarget = await moveTarget();
        check('ツリーで親・移動先を選ぶ: 自分と子孫は断り、ほかのリソースは入る',
            refusals.length === 2 && refusals[0] !== refusals[1] && refusedParent === '0'
            && pickedParent.parent === '99916' && pickedParent.label === '99916 (smoke tree C edited)' && pickedParent.dirty === true
            && moveRefusals.every(Boolean) && moveRefusals[0] !== moveRefusals[1] && refusedTarget === '' && pickedTarget === '99916',
            JSON.stringify({ refusals, refusedParent, pickedParent, moveRefusals, refusedTarget, pickedTarget }));
        await page.evaluate(() => { window.documentDirty = false; });

        // 2-2h-2. フォルダーの開閉の復元。A（99911）の中の A-2（99913）で見る。本文が文書の画面だと親が自動で開くので、トップ（a=2）で確かめる
        const rootRequest = r => r.method() === 'POST' && /[?&]f=nodes/.test(r.url()) && !/savestateonly/.test(r.postData() || '');
        const savedUrls = [];
        const onFolderSave = r => { if (/[?&]f=nodes/.test(r.url()) && /savestateonly/.test(r.url() + r.postData())) { savedUrls.push(r.method() + ' ' + new URL(r.url()).search); } };
        page.on('request', onFolderSave);
        const reloadTop = async () => {
            await page.goto(config.manager + 'index.php?a=2');
            await page.waitForSelector('#node99911', { timeout: 15000 });
            await waitForIdle(page);
        };
        const toggleTree = async id => { await treeToggle(id).click(); await page.waitForTimeout(400); await waitForIdle(page); };
        // 開いているフォルダーのうち、中が見えているもの
        const openFolders = () => page.evaluate(() => [99911, 99913].filter(id => document.querySelector(`#node${id} > .tree-row[aria-expanded="true"]`)
            && document.getElementById('c' + id).offsetParent && document.querySelector(`#c${id} .tree-row`)).join());
        await page.evaluate(() => { tree.collapseTree(); });
        await waitForIdle(page);
        await reloadTop();
        savedUrls.length = 0;
        const restored = { collapsed: await openFolders() };
        await toggleTree(99911);
        await toggleTree(99913);
        await reloadTop();
        restored.reloaded = await openFolders();
        await toggleTree(99911);
        restored.closed = await openFolders();
        await toggleTree(99911);
        restored.reopened = await openFolders();
        check('ツリーの開閉: 読み直しても開いたまま。閉じてすぐ開くと、中のフォルダーも開いている',
            restored.collapsed === '' && restored.reloaded === '99911,99913' && restored.closed === '' && restored.reopened === '99911,99913'
            && savedUrls.length === 4 && savedUrls.every(u => u === 'POST ?a=1&f=nodes'),
            JSON.stringify({ restored, savedUrls }));
        // 根の応答を止める・失敗させる。そのあいだの保存と画面の移動で、覚えてある開閉を消さない
        const kept = {};
        const nodesUrl = u => /f=nodes/.test(u.href);
        for (const [name, reply] of [['遅い', null], ['失敗', { status: 500, body: 'error' }]]) {
            let held = 0;
            const holdOnce = async route => {
                if (held || !rootRequest(route.request())) {
                    await route.fallback();
                    return;
                }
                held++;
                if (reply) {
                    await route.fulfill(reply);
                }
            };
            await page.route(nodesUrl, holdOnce);
            await page.goto(config.manager + 'index.php?a=2');
            await page.waitForFunction(() => window.tree && window.EvoShell && document.readyState === 'complete');
            await page.waitForTimeout(300);
            await page.evaluate(() => { tree.saveFolderState(); EvoShell.navigate('index.php?a=27&id=99918'); });
            await page.waitForURL(/a=27/, { timeout: 15000 });
            await page.waitForTimeout(500);
            const rows = await page.locator('#treeRoot .tree-row').count();
            // 止めた要求は、画面を移ると取り消される。そのあとで外す（先に外すと、止めた応答が届いてしまう）
            await reloadTop();
            await page.unroute(nodesUrl, holdOnce);
            kept[name] = [held, rows, await openFolders()].join(' ');
        }
        check('ツリーの開閉: 描き終える前・読み込みの失敗のあとに画面を移っても、開閉が消えない',
            Object.values(kept).every(v => v === '1 0 99911,99913'), JSON.stringify(kept));
        await toggleTree(99911);
        await reloadTop();
        await toggleTree(99911);
        const afterReopen = await openFolders();
        await reloadTop();
        check('ツリーの開閉: 閉じたフォルダーの中で開いていたものは、読み直すと忘れる（もう一度読み直しても、見えていたとおり）',
            afterReopen === '99911' && await openFolders() === '99911', JSON.stringify({ afterReopen, after: await openFolders() }));
        page.off('request', onFolderSave);

        // 根の応答を 1 回だけ止める（サーバーには届けて、応答を返すのを release() まで待たせる）
        const holdRoot = async () => {
            let release;
            let reached;
            const gate = new Promise(resolve => { release = resolve; });
            const arrived = new Promise(resolve => { reached = resolve; });
            let held = false;
            const handler = async route => {
                if (held || !rootRequest(route.request())) {
                    await route.fallback();
                    return;
                }
                held = true;
                reached();
                const response = await route.fetch();
                await gate;
                await route.fulfill({ response });
            };
            await page.route(nodesUrl, handler);
            return {
                arrived,
                release: async () => {
                    release();
                    await page.waitForTimeout(400);
                    await waitForIdle(page);
                    await page.unroute(nodesUrl, handler);
                },
            };
        };
        const rootPosts = [];
        const onRootPost = r => { if (rootRequest(r)) { rootPosts.push(r.postData()); } };
        page.on('request', onRootPost);
        // 描き直しを待つあいだに開いたフォルダーは、届いた（古い）行で閉じず、今の開閉で取り直す
        let hold = await holdRoot();
        rootPosts.length = 0;
        await page.evaluate(() => { tree.restoreTree(); });
        await hold.arrived;
        await treeToggle(99913).click();
        await hold.release();
        const whileHeld = { posts: rootPosts.length, open: await openFolders() };
        await reloadTop();
        whileHeld.reloaded = await openFolders();
        check('ツリーの開閉: 根の描き直しを待つあいだに開いたフォルダーは、取り直して開いたまま残る',
            whileHeld.posts === 2 && whileHeld.open === '99911,99913' && whileHeld.reloaded === '99911,99913', JSON.stringify(whileHeld));
        const rootParams = () => rootPosts.map(body => Object.fromEntries(new URLSearchParams(body || '')));
        // 「すべて展開」の応答を待つあいだに閉じても、取り直しでも展開を送り、全部開いて保存する
        hold = await holdRoot();
        rootPosts.length = 0;
        await page.evaluate(() => { tree.expandTree(); });
        await hold.arrived;
        await treeToggle(99911).click();
        await hold.release();
        const expanded = { posts: rootParams().map(p => p.expandAll || ''), open: await openFolders() };
        await reloadTop();
        expanded.reloaded = await openFolders();
        check('ツリーの開閉: 「すべて展開」の応答を待つあいだに開閉しても、全部開いて、保存も全部',
            expanded.posts.join() === '1,1' && expanded.open === '99911,99913' && expanded.reloaded === '99911,99913', JSON.stringify(expanded));
        // 「すべて折りたたむ」は、描き直さずにその場で閉じて保存する
        const collapseSaves = [];
        const onCollapseSave = r => { if (/[?&]f=nodes/.test(r.url()) && /savestateonly/.test(r.postData() || '')) { collapseSaves.push(r.postData()); } };
        page.on('request', onCollapseSave);
        rootPosts.length = 0;
        await page.evaluate(() => { tree.collapseTree(); });
        const collapsed = { now: await openFolders() };
        await page.waitForTimeout(400);
        await waitForIdle(page);
        page.off('request', onCollapseSave);
        Object.assign(collapsed, { roots: rootPosts.length, saves: collapseSaves });
        await reloadTop();
        collapsed.reloaded = await openFolders();
        check('ツリーの開閉: 「すべて折りたたむ」は、その場で閉じて保存する（根を描き直さない）',
            collapsed.now === '' && collapsed.roots === 0 && collapseSaves.join() === 'savestateonly=1&opened=' && collapsed.reloaded === '', JSON.stringify(collapsed));
        const sortBefore = await page.evaluate(() => [document.sortFrm.sortby.value, document.sortFrm.sortdir.value]);
        const startSort = (by, dir) => page.evaluate(([b, d]) => {
            document.sortFrm.sortby.value = b;
            document.sortFrm.sortdir.value = d;
            tree.updateTree();
        }, [by, dir]);
        const drawnSort = () => page.evaluate(() => document.querySelector('#treeRoot [data-tree-state]').dataset.sort);
        // 並べ替えの応答を待つあいだに開閉すると、今の開閉で取り直す。取り直しの要求は並べ替えを送り直さない（サーバーが覚えている）
        hold = await holdRoot();
        rootPosts.length = 0;
        await startSort('pagetitle', 'DESC');
        await hold.arrived;
        await treeToggle(99911).click();
        await hold.release();
        const resorted = { posts: rootParams().map(p => p.tree_sortby || ''), drawn: await drawnSort(), open: await openFolders() };
        await reloadTop();
        Object.assign(resorted, { reloaded: await drawnSort(), reopened: await openFolders() });
        check('ツリーの並べ替え: 応答を待つあいだに開閉すると、並べ替えを送り直さずに取り直し、並びと開閉が残る',
            resorted.posts.join() === 'pagetitle,' && resorted.drawn === 'pagetitle DESC' && resorted.reloaded === 'pagetitle DESC'
            && resorted.open === '99911' && resorted.reopened === '99911', JSON.stringify(resorted));
        // 続けて 2 回変え、先の要求の応答を、あとの要求の行を描いてから届ける。先の応答は描かない
        hold = await holdRoot();
        await startSort('id', 'DESC');
        await hold.arrived;
        await startSort('pagetitle', 'ASC');
        await page.waitForFunction(() => document.querySelector('#treeRoot [data-tree-state]').dataset.sort === 'pagetitle ASC', null, { timeout: 10000 }).catch(() => {});
        await hold.release();
        const sorted = { drawn: await drawnSort() };
        await reloadTop();
        sorted.reloaded = await drawnSort();
        sorted.form = await page.evaluate(() => document.sortFrm.sortby.value + ' ' + document.sortFrm.sortdir.value);
        check('ツリーの並べ替え: 続けて 2 回変えると、遅れて届いた先の応答は描かず、あとの並びで描いて覚える',
            [sorted.drawn, sorted.reloaded, sorted.form].every(v => v === 'pagetitle ASC'), JSON.stringify(sorted));
        page.off('request', onRootPost);
        await startSort(...sortBefore);
        await page.waitForTimeout(400);
        await waitForIdle(page);

        // 許可するリソース（allowed_parents）のある利用者。開閉を覚えていなければ範囲までの祖先を開く。
        // すべて閉じた（空の）開閉は、部品や画面を読み直しても閉じたまま（覚えていないのと同じに扱わない）
        const scopedId = 99991;
        const dropScoped = () => sql(`DELETE FROM ${config.tablePrefix}manager_users WHERE id=${scopedId}; DELETE FROM ${config.tablePrefix}user_attributes WHERE internalKey=${scopedId}; DELETE FROM ${config.tablePrefix}user_settings WHERE user=${scopedId}`);
        dropScoped();
        sql(`INSERT INTO ${config.tablePrefix}manager_users (id, username, password) VALUES (${scopedId}, 'smoke-scoped', '${passwordHash(config.adminPassword)}');
            INSERT INTO ${config.tablePrefix}user_attributes (internalKey, fullname, role, email) VALUES (${scopedId}, 'smoke scoped', 1, 'smoke-scoped@example.com');
            INSERT INTO ${config.tablePrefix}user_settings (user, setting_name, setting_value) VALUES (${scopedId}, 'allowed_parents', '99913')`);
        const scopedPage = await login(browser, 'smoke-scoped', config.adminPassword);
        const scopedOpen = () => scopedPage.evaluate(() => [...document.querySelectorAll('#treeRoot .tree-row[aria-expanded="true"]')].map(r => r.parentNode.dataset.id).join());
        const scopedTop = async () => {
            await scopedPage.goto(config.manager + 'index.php?a=2');
            await scopedPage.waitForSelector('#treeRoot [data-tree-state]', { state: 'attached', timeout: 15000 });
            await waitForIdle(scopedPage);
        };
        await scopedTop();
        const scoped = { first: await scopedOpen() };
        await scopedPage.evaluate(() => { tree.collapseTree(); });
        await scopedPage.waitForTimeout(400);
        await waitForIdle(scopedPage);
        await scopedPage.evaluate(() => { EvoShell.reloadTree(); });
        await scopedPage.waitForTimeout(1000);
        await waitForIdle(scopedPage);
        scoped.partial = await scopedOpen();
        await scopedTop();
        scoped.reloaded = await scopedOpen();
        const scopedFound = await scopedPage.evaluate(() => Promise.all([99913, 99911].map(id => fetch(`index.php?a=1&f=search_results&q=id:${id}`)
            .then(r => r.json()).then(r => (r.html.match(/search-result__id">\[(\d+)\]/) || [])[1] || ''))));
        check('検索の区画: 許可するリソースのある利用者には、範囲の外のリソースを出さない', scopedFound.join() === '99913,', JSON.stringify(scopedFound));
        await scopedPage.context().close();
        dropScoped();
        check('ツリーの開閉: 許可するリソースのある利用者が「すべて折りたたむ」と、部品や画面を読み直しても祖先が閉じたまま',
            scoped.first === '99911' && scoped.partial === '' && scoped.reloaded === '', JSON.stringify(scoped));

        // 未公開のリソースを見る権限（view_unpublished）の無い利用者。ほかの人が最後に編集した未公開のリソースは、
        // 編集画面と同じく、表示画面（a=3）・保存（a=5）・ドラッグでの移動（a=146）・移動の画面（a=52）・移動の「元に戻す」（a=145）・複製（a=94）・下書き（a=128〜134）でも断る
        const limitedId = 99992;
        const limitedIds = '99951,99952,99953,99954,99955';
        const dropLimited = () => sql(`DELETE FROM ${config.tablePrefix}manager_users WHERE id=${limitedId}; DELETE FROM ${config.tablePrefix}user_attributes WHERE internalKey=${limitedId};
            DELETE FROM ${config.tablePrefix}user_roles WHERE id=${limitedId}; DELETE FROM ${contentTable} WHERE id IN (${limitedIds}) OR createdby=${limitedId};
            DELETE FROM ${config.tablePrefix}site_drafts WHERE docid IN (${limitedIds})`);
        dropLimited();
        sql(`INSERT INTO ${config.tablePrefix}manager_users (id, username, password) VALUES (${limitedId}, 'smoke-limited', '${passwordHash(config.adminPassword)}');
            INSERT INTO ${config.tablePrefix}user_attributes (internalKey, fullname, role, email) VALUES (${limitedId}, 'smoke limited', ${limitedId}, 'smoke-limited@example.com');
            INSERT INTO ${config.tablePrefix}user_roles (id, name, description, frames, home, view_document, new_document, edit_document, save_document, move_document, publish_document, view_unpublished)
                VALUES (${limitedId}, 'smoke limited', '', 1, 1, 1, 1, 1, 1, 1, 1, 0);
            INSERT INTO ${contentTable} (id, type, contentType, pagetitle, parent, isfolder, menuindex, published, createdon, editedon, editedby, template, alias, content) VALUES
                (99951, 'document', 'text/html', 'smoke from', 0, 1, 97, 1, 1000, 1000, 1, 0, 'smoke-from', ''),
                (99952, 'document', 'text/html', 'smoke others', 99951, 0, 0, 0, 1000, 1000, 1, 0, 'smoke-others', ''),
                (99953, 'document', 'text/html', 'smoke own', 99951, 0, 1, 0, 1000, 1000, ${limitedId}, 0, 'smoke-own', ''),
                (99954, 'document', 'text/html', 'smoke public', 99951, 0, 2, 1, 1000, 1000, 1, 0, 'smoke-public', ''),
                (99955, 'document', 'text/html', 'smoke to', 0, 1, 98, 1, 1000, 1000, 1, 0, 'smoke-to', '')`);
        const limitedState = () => sql(`SELECT GROUP_CONCAT(CONCAT(id,':',parent,':',pagetitle) ORDER BY id SEPARATOR ' ') FROM ${contentTable} WHERE id IN (99952,99953,99954)`);
        const limitedPage = await login(browser, 'smoke-limited', config.adminPassword);
        const limited = {};
        await limitedPage.goto(config.manager + 'index.php?a=27&id=99952');
        limited.othersForm = await limitedPage.locator('form#mutate').count();
        await limitedPage.goto(config.manager + 'index.php?a=27&id=99953');
        limited.ownForm = await limitedPage.locator('form#mutate').count();
        const limitedSave = (id, title, more = {}) => limitedPage.evaluate(async ([id, title, more]) => {
            const data = new FormData(document.querySelector('form#mutate'));
            data.set('id', id);
            data.set('pagetitle', title);
            // 流用したフォームのエイリアスのままだと、重なりで断られて、権限の確かめまで見られない
            data.set('alias', 'smoke-saved-' + id);
            Object.keys(more).forEach(name => data.set(name, more[name]));
            return (await fetch('index.php', { method: 'POST', body: data })).status;
        }, [id, title, more]);
        await limitedSave(99952, 'changed others');
        await limitedSave(99953, 'changed own');
        limited.saved = limitedState();
        const limitedPost = (url, data) => limitedPage.evaluate(async ([url, data]) => {
            const text = await (await Evo.post(url, data)).text();
            try { return JSON.parse(text); } catch (e) { return null; }
        }, [url, data]);
        // 表示画面（a=3）も、編集画面と同じ条件で開く
        limited.views = (await limitedPage.evaluate(() => Promise.all([99952, 99953, 99954].map(async id => (await (await fetch('index.php?a=3&id=' + id)).text()).includes('id="docInfo"'))))).join();
        // 下書き: 画面・保存・採用・採用の画面・削除・予約の取り消しも、開けないものは断る。自分が編集したものは、下書きを保存して採用できる
        const limitedDrafts = () => sql(`SELECT COALESCE(GROUP_CONCAT(CONCAT(docid,':',status) ORDER BY docid), '') FROM ${config.tablePrefix}site_drafts WHERE docid IN (${limitedIds})`);
        const limitedOpens = url => limitedPage.evaluate(async url => (await (await fetch(url)).text()).includes('id="mutate"'), url);
        const limitedDraft = (id, title) => limitedPost('index.php?a=128', { id, pagetitle: title, content: 'draft', stay: '' });
        limited.draftForms = [await limitedOpens('index.php?a=131&id=99952'), await limitedOpens('index.php?a=133&id=99952'),
            await limitedOpens('index.php?a=131&id=99953'), await limitedOpens('index.php?a=133&id=99953')].join();
        await limitedDraft(99952, 'draft others');
        await limitedDraft(99953, 'draft own');
        limited.drafts = limitedDrafts();
        // ほかの人が作った下書き（予約中）
        sql(`REPLACE INTO ${config.tablePrefix}site_drafts (docid, status, content, pub_date) SELECT 99952, 'scheduled', content, 2000000000 FROM ${config.tablePrefix}site_drafts WHERE docid=99953`);
        // 保存済みの下書きのプレビューは、公開中のものだけ出る（未公開のものは、公開側では自分が編集したものも view_unpublished が要る）
        await limitedDraft(99954, 'draft public');
        const limitedPreview = id => limitedPage.evaluate(async url => (await (await fetch(url)).text()).slice(0, 4000), `${config.base}/index.php?id=${id}&mgr_preview=draft`);
        limited.previews = [(await limitedPreview(99952)) === 'Can not preview', (await limitedPreview(99953)) === 'Can not preview', (await limitedPreview(99954)).includes('draft')].join();
        sql(`DELETE FROM ${config.tablePrefix}site_drafts WHERE docid=99954`);
        await limitedPost('index.php?a=134&id=99952', {});
        await limitedPost('index.php?a=129', { id: 99952, publishoption: 'now' });
        await limitedPost('index.php?a=130', { id: 99952 });
        await limitedPost('index.php?a=129', { id: 99953, publishoption: 'now' });
        limited.adopted = limitedDrafts() + ' ' + limitedState();
        // すでに未公開のものを「非公開」にしても、最後に編集した人は変わらない（変わると、開けるようになる）。公開中のものは非公開になる
        await limitedPost('index.php?a=62&id=99952', {});
        await limitedPost('index.php?a=62&id=99954', {});
        limited.editor = sql(`SELECT GROUP_CONCAT(CONCAT(published,':',editedby) ORDER BY id) FROM ${contentTable} WHERE id IN (99952,99954)`);
        sql(`UPDATE ${contentTable} SET published=1, editedby=1 WHERE id=99954`);
        // 新規作成の画面に ID を付けても、開けないものの中身は出ない
        limited.newForms = [await limitedOpens('index.php?a=4&id=99952'), await limitedOpens('index.php?a=4&id=99953'), await limitedOpens('index.php?a=4')].join();
        sql(`UPDATE ${contentTable} SET pagetitle='changed own' WHERE id=99953`);
        // 複製: 開けないもの（子も含む）は断る。自分が開けるものは複製でき、すぐに開ける
        const limitedCopies = () => sql(`SELECT COUNT(*) FROM ${contentTable} WHERE createdby=${limitedId}`);
        await limitedPage.evaluate(async () => { for (const id of [99952, 99951]) { await Evo.post('index.php?a=94&id=' + id, {}); } });
        limited.copiedOthers = limitedCopies();
        await limitedPage.evaluate(async () => { await Evo.post('index.php?a=94&id=99953', {}); });
        limited.copiedOwn = limitedCopies();
        const limitedCopy = sql(`SELECT MAX(id) FROM ${contentTable} WHERE createdby=${limitedId}`);
        limited.copyOpens = await limitedPage.evaluate(async id => (await (await fetch('index.php?a=27&id=' + id)).text()).includes('id="mutate"'), limitedCopy);
        // 公開中のものを、自分で非公開にして保存したあとも、続けて保存できる
        await limitedSave(99955, 'smoke to', { parent: 0, published: 0 });
        await limitedSave(99955, 'changed to', { parent: 0, published: 0 });
        limited.closed = sql(`SELECT CONCAT(pagetitle,':',published,':',editedby) FROM ${contentTable} WHERE id=99955`);
        // 公開中のものを非公開にする保存が、エイリアスの重なりで差し戻されても、編集画面に戻れる
        await limitedSave(99954, 'rejected', { published: 0, alias: 'smoke-others' });
        limited.rejected = await limitedPage.evaluate(async () => (await (await fetch('index.php?a=27&id=99954')).text()).includes('id="mutate"'));
        await limitedPost('index.php?a=52', { id: '99953,99952', new_parent: 99955 });
        limited.movedTogether = limitedState();
        limited.others = (await limitedPost('index.php?a=146', { id: 99952, parent: 99955, from: 99951 })).ok;
        limited.own = (await limitedPost('index.php?a=146', { id: 99953, parent: 99955, from: 99951 })).ok;
        const limitedMove = await limitedPost('index.php?a=146', { id: 99954, parent: 99955, from: 99951 });
        limited.moved = limitedState();
        // 動かしたあとで、ほかの人が非公開にして保存した
        sql(`UPDATE ${contentTable} SET published=0, editedby=1 WHERE id=99954`);
        limited.undo = (await limitedPost(limitedMove.undo, {})).ok;
        limited.undone = limitedState();
        await limitedPage.context().close();
        dropLimited();
        const limitedSaved = '99952:99951:smoke others 99953:99951:changed own 99954:99951:smoke public';
        const limitedMoved = '99952:99951:smoke others 99953:99955:changed own 99954:99955:smoke public';
        check('未公開のリソース: 見る権限の無い利用者は、ほかの人が最後に編集したものを表示も編集もできず、保存も移動も複製も、下書きの保存や採用もできない。自分が編集したものと公開中のものはできる',
            limited.othersForm === 0 && limited.ownForm === 1 && limited.views === 'false,true,true' && limited.saved === limitedSaved && limited.movedTogether === limitedSaved
            && limited.copiedOthers === '0' && limited.copiedOwn === '1' && limited.copyOpens && limited.closed === `changed to:0:${limitedId}` && limited.rejected
            && limited.draftForms === 'false,false,true,true' && limited.drafts === '99953:draft' && limited.previews === 'true,true,true' && limited.editor === `0:1,0:${limitedId}`
            && limited.newForms === 'false,true,true'
            && limited.adopted === '99952:scheduled 99952:99951:smoke others 99953:99951:draft own 99954:99951:smoke public'
            && limited.others === false && limited.own === true && limited.moved === limitedMoved && limited.undo === false && limited.undone === limitedMoved,
            JSON.stringify(limited));

        // 全角の ＜ ＞ は、ツリーでは半角で出る。[+children+] は、行のひな形で題名より後ろにあるタグ（前にあるタグは、エスケープが無くても化けない）。
        // 接続の文字コードに左右されないよう、16 進で入れる
        sql(`UPDATE ${contentTable} SET pagetitle=CONVERT(0x${Buffer.from('＜b＞[+id+][+children+]').toString('hex')} USING utf8mb4) WHERE id=99918`);
        await page.goto(config.manager + 'index.php?a=2');
        await waitForIdle(page);
        const trickyTitle = await page.evaluate(() => {
            const node = document.getElementById('node99918');
            const title = node.querySelector('.tree-node-title');
            return { text: title.textContent, elements: title.children.length, data: node.dataset.title };
        });
        check('ツリーの題名: 全角の記号やひな形のタグを含む題名が、文字のまま出る',
            trickyTitle.text === '<b>[+id+][+children+]' && trickyTitle.elements === 0 && trickyTitle.data === '＜b＞[+id+][+children+]', JSON.stringify(trickyTitle));

        // 2-2h-3. リソースツリーのキー操作と読み上げ（evo-tree.js）。矢印キーではフォーカスだけが動き、Enter で行を押したのと同じになる。
        // 開いたあとも、フォーカスはツリーに残る。Tab で止まる行は 1 つ。描き直し・ドラッグ・続きの読み込み・閉じたあとも、同じ行（無ければ親）に残る
        const isFirefox = browser.browserType().name() === 'firefox';
        // フォーカスのある行（番号。サイト名の行は root、「残り N 件を表示」は more）と、開いていれば +、閉じていれば -
        const treeFocus = () => page.evaluate(() => {
            const el = document.activeElement;
            const name = el.matches('.tree-root-row') ? 'root' : el.matches('.moreNode') ? 'more' : el.parentNode.dataset.id || el.id || el.tagName;
            return name + ({ true: '+', false: '-' }[el.getAttribute('aria-expanded')] || '');
        });
        const treeKey = async key => {
            await page.keyboard.press(key);
            await page.waitForTimeout(250);
            await waitForIdle(page);
        };
        // フォーカスのある行が、ボタンの帯の下に見えているか
        const focusShown = () => page.evaluate(() => {
            const pane = document.getElementById('treePane').getBoundingClientRect();
            const bar = document.querySelector('.tree-toolbar').getBoundingClientRect();
            const row = document.activeElement.getBoundingClientRect();
            return row.top >= bar.bottom - 1 && row.bottom <= pane.bottom + 1;
        });
        const tabStops = () => page.evaluate(() => document.querySelectorAll('[role="tree"] [tabindex="0"]').length);
        // ブラウザーの読み上げの木の、tree と treeitem の行（role "名前" level=深さ expanded=開閉、フォーカスのある行に *）。深さは aria-level でなく入れ子から決まる
        const axTree = async () => {
            const snap = await page.accessibility.snapshot({ root: await page.$('[role="tree"]'), interestingOnly: false });
            const lines = [];
            const walk = n => {
                if (['tree', 'treeitem'].includes(n.role)) {
                    lines.push(`${n.role} "${(n.name || '').trim()}"${n.level ? ` level=${n.level}` : ''}${n.expanded !== undefined ? ` expanded=${n.expanded}` : ''}${n.focused ? ' *' : ''}`);
                }
                (n.children || []).forEach(walk);
            };
            walk(snap);
            return lines;
        };
        await page.goto(config.manager + 'index.php?a=2');
        await waitForIdle(page);
        await page.evaluate(() => { tree.collapseTree(); });
        await waitForIdle(page);
        await page.locator('#treeHide').focus();
        await treeKey('Tab');
        const keyWalk = { tab: await treeFocus(), stops: await tabStops(), path: [] };
        for (const key of ['End', 'ArrowUp', 'ArrowUp', 'ArrowUp', 'ArrowRight', 'ArrowRight', 'ArrowDown', 'ArrowRight', 'ArrowRight',
            'ArrowLeft', 'ArrowLeft', 'ArrowLeft', 'ArrowLeft', 'ArrowLeft', 'End', 'Home']) {
            await treeKey(key);
            keyWalk.path.push(await treeFocus() + (await focusShown() ? '' : '(hidden)'));
        }
        keyWalk.stopsAfter = await tabStops();
        check('ツリーのキー操作: Tab でサイト名の行に入り、上下・左右・Home・End で表のとおりに移る。行はボタンの帯の下に見える',
            keyWalk.tab === 'root+' && keyWalk.stops === 1 && keyWalk.stopsAfter === 1
            && keyWalk.path.join() === '99918,99916-,99915,99911-,99911+,99912,99913-,99913+,99914,99913+,99913-,99911+,99911-,root+,99918,root+',
            JSON.stringify(keyWalk));

        // 読み上げ: tree の中に、深さ・開閉の付いた treeitem が出る。本文に開いている文書の行だけが aria-current="page"
        await page.evaluate(() => { tree.collapseTree(); });
        await openTreeDocument(99914);
        const ax = await axTree().catch(e => [String(e)]);
        const axLine = name => ax.find(line => line.startsWith(`treeitem "${name}`)) || '';
        const siteName = sql(`SELECT setting_value FROM ${config.tablePrefix}system_settings WHERE setting_name='site_name'`);
        const ariaRows = {
            tree: ax[0], root: ax[1], a: axLine('smoke tree A ['), a2: axLine('smoke tree A-2 ['), a21: axLine('smoke tree A-2-1 ['), c: axLine('smoke tree C'),
            current: await page.evaluate(() => [...document.querySelectorAll('[role="tree"] [aria-current]')].map(r => r.parentNode.id + '=' + r.getAttribute('aria-current')).join()),
        };
        check('ツリーの読み上げ: tree の中に、深さ・開閉の付いた treeitem が出て（名前に子やアイコンの説明が混ざらない）、本文の文書の行だけが aria-current',
            /^tree "[^"]+"$/.test(ariaRows.tree) && ariaRows.tree !== `tree "${siteName}"` && ariaRows.root === `treeitem "${siteName}" level=1 expanded=true`
            && ariaRows.a === 'treeitem "smoke tree A [99911]" level=2 expanded=true' && ariaRows.a2 === 'treeitem "smoke tree A-2 [99913]" level=3 expanded=true'
            && ariaRows.a21 === 'treeitem "smoke tree A-2-1 [99914]" level=4' && /^treeitem "smoke tree C[^"]* \[99916\]" level=2( expanded=false)?$/.test(ariaRows.c)
            && ariaRows.current === 'node99914=page',
            JSON.stringify({ ariaRows, siteName }));

        // Enter は行を押したのと同じ。開いたあともフォーカスは行に残り、続けて下で次の行へ移る
        await page.locator('#node99913 > .tree-row').focus();
        await treeKey('ArrowUp');
        await treeKey('Enter');
        const entered = { url: page.url(), at: await treeFocus(), current: await page.locator('#node99912 > .tree-row').getAttribute('aria-current') };
        await treeKey('ArrowDown');
        entered.next = await treeFocus();
        check('ツリーのキー操作: Enter で行の画面が開き、フォーカスは行に残る。続けて下で次の行へ移る',
            /a=27&id=99912(&|$)/.test(entered.url) && entered.at === '99912' && entered.current === 'page' && entered.next === '99913-',
            JSON.stringify(entered));

        // 書きかけの画面で Enter: 今の確認が出て、取りやめるとフォーカスは行に残る
        await page.locator('#mainPane [name="pagetitle"]').fill('smoke tree A-1 typed');
        await page.locator('#node99915 > .tree-row').focus();
        const asked = [];
        page.once('dialog', dialog => { asked.push(dialog.type()); return dialog.dismiss(); });
        await treeKey('Enter');
        const stayed = { asked, url: page.url(), at: await treeFocus(), title: await page.locator('#mainPane [name="pagetitle"]').inputValue() };
        await page.evaluate(() => { window.documentDirty = false; });
        check('ツリーのキー操作: 書きかけの画面で Enter を押すと確認が出て、取りやめるとフォーカスは行に残る',
            stayed.asked.join() === 'confirm' && /a=27&id=99912(&|$)/.test(stayed.url) && stayed.at === '99915' && stayed.title === 'smoke tree A-1 typed',
            JSON.stringify(stayed));

        // メニューキー・Shift+F10 で、その行のメニューが名前の下に出る（はみ出す分は上へ戻るので、横の位置で見る）。Esc で閉じると行に戻り、開いたフォルダーは開いたまま。
        // Playwright の Firefox はキーから contextmenu を出さないので、Firefox が出すもの（button 0）を行に送る
        const treeMenuByKey = async key => {
            if (isFirefox) {
                await page.evaluate(() => document.activeElement.dispatchEvent(new MouseEvent('contextmenu', { bubbles: true, cancelable: true, button: 0 })));
            } else {
                await page.keyboard.press(key);
            }
            await page.waitForTimeout(200);
            const opened = await page.evaluate(() => {
                const menu = document.getElementById('mx_contextmenu');
                const label = document.querySelector('#node99911 > .tree-row > span:not([aria-hidden])').getBoundingClientRect();
                return {
                    open: menu.matches(':popover-open'), title: menu.querySelector('.cntxMnuTitle').textContent,
                    inMenu: menu.contains(document.activeElement), atLabel: Math.abs(menu.getBoundingClientRect().left - label.left) < 2,
                };
            });
            await page.keyboard.press('Escape');
            return { ...opened, back: await treeFocus(), closed: await page.evaluate(() => !document.getElementById('mx_contextmenu').matches(':popover-open')) };
        };
        await page.locator('#node99911 > .tree-row').focus();
        const keyMenus = [await treeMenuByKey('ContextMenu'), await treeMenuByKey('Shift+F10')];
        check('ツリーのキー操作: メニューキー・Shift+F10 で行のメニューが名前の位置に出て、Esc で閉じると行に戻る（開閉は変わらない）',
            keyMenus.every(m => m.open && m.title === 'smoke tree A' && m.inMenu && m.atLabel && m.back === '99911+' && m.closed),
            JSON.stringify(keyMenus));

        // メニューを Tab・項目の Enter・項目のマウスのクリックで閉じても、行に戻る（項目は「リソース情報」。本文が替わるだけ）
        const openKeyMenu = async () => {
            if (isFirefox) {
                await page.evaluate(() => document.activeElement.dispatchEvent(new MouseEvent('contextmenu', { bubbles: true, cancelable: true, button: 0 })));
            } else {
                await page.keyboard.press('Shift+F10');
            }
            await page.waitForTimeout(200);
        };
        const menuItem = key => page.locator(`#mx_contextmenu [data-menu-item="${key}"]`);
        const menuCloses = {};
        await page.locator('#node99912 > .tree-row').focus();
        await openKeyMenu();
        await treeKey('Tab');
        menuCloses.tab = await treeFocus();
        await openKeyMenu();
        await menuItem('3').focus();
        await treeKey('Enter');
        menuCloses.enter = [await treeFocus(), /a=3&id=99912(&|$)/.test(page.url())];
        await openKeyMenu();
        await menuItem('3').click();
        await page.waitForTimeout(250);
        await waitForIdle(page);
        menuCloses.click = await treeFocus();
        check('ツリーのキー操作: メニューを Tab・項目の Enter・項目のクリックで閉じても、フォーカスは開いた行に戻る',
            menuCloses.tab === '99912' && menuCloses.enter.join() === '99912,true' && menuCloses.click === '99912', JSON.stringify(menuCloses));

        // メニューの公開・非公開は、応答（refresh=tree）でツリーの部品ごと読み直す。読み直したあとも、フォーカスは同じ行に戻る
        await page.locator('#node99918 > .tree-row').focus();
        const wasPublished = await page.locator('#node99918').getAttribute('data-published');
        await openKeyMenu();
        await menuItem(wasPublished === '1' ? '62' : '61').focus();
        await page.keyboard.press('Enter');
        await page.locator('dialog[open] .evo-dialog-ok').click();
        await page.waitForFunction(p => document.getElementById('node99918')?.dataset.published !== p, wasPublished, { timeout: 10000 }).catch(() => {});
        await page.waitForTimeout(300);
        await waitForIdle(page);
        const reloadedFocus = { at: await treeFocus(), published: await page.locator('#node99918').getAttribute('data-published'), stops: await tabStops() };
        sql(`UPDATE ${contentTable} SET published=${wasPublished === '1' ? 1 : 0} WHERE id=99918`);
        check('ツリーのキー操作: メニューキーから公開・非公開を実行し、ツリーが読み直されても、フォーカスは同じ行に戻る',
            reloadedFocus.at === '99918' && reloadedFocus.published !== wasPublished && reloadedFocus.stops === 1, JSON.stringify({ wasPublished, reloadedFocus }));

        // 逆向き: 行からフォーカスを外して（本文の空いた所を押したのと同じ）body にいるときは、ツリーを読み直しても行へ引き戻さない
        await page.locator('#node99918 > .tree-row').focus();
        await page.evaluate(() => document.activeElement.blur());
        await page.waitForTimeout(100);
        await page.evaluate(() => { EvoShell.reloadTree(); });
        await page.waitForFunction(() => !!document.querySelector('#node99918 > .tree-row'), null, { timeout: 10000 }).catch(() => {});
        await page.waitForTimeout(500);
        await waitForIdle(page);
        const blurredFocus = await page.evaluate(() => document.activeElement === document.body ? 'BODY' : (document.activeElement.parentNode.id || document.activeElement.tagName));
        check('ツリーのキー操作: 行からフォーカスが外れて body にいるときは、ツリーを読み直しても行へ引き戻さない', blurredFocus === 'BODY', blurredFocus);

        // マウスでメニューの項目を押して確認（EvoDialog）を開き、取りやめると、メニューを開いた要素へフォーカスが戻る（ツリーの行・一覧の行のボタン）。
        // 右上のユーザーのメニューのリンクを押したあとも、メニューのボタンに戻る
        const focusName = () => page.evaluate(() => {
            const el = document.activeElement;
            return el === document.body ? 'BODY' : el.matches('.tree-row') ? 'tree:' + el.parentNode.dataset.id : el.dataset.rowMenu ? 'list:' + el.dataset.rowMenu : el.dataset.menuButton ? 'menu-button' : el.tagName;
        });
        const mouseMenus = {};
        await treeRow(99918).locator('.tree-node-icon').click();
        await page.waitForTimeout(200);
        await menuItem('6').click();
        await page.locator('dialog[open] .evo-dialog-message').waitFor({ timeout: 5000 });
        await page.keyboard.press('Escape');
        await page.waitForTimeout(300);
        mouseMenus.tree = await focusName();
        await page.goto(config.manager + 'index.php?a=120&id=99911');
        await waitForIdle(page);
        await page.locator('button[data-row-menu="99912"]').click();
        await page.waitForTimeout(200);
        await page.locator('[role="menu"]:popover-open [data-menu-item="6"]').click();
        await page.locator('dialog[open] .evo-dialog-message').waitFor({ timeout: 5000 });
        await page.keyboard.press('Escape');
        await page.waitForTimeout(300);
        mouseMenus.list = await focusName();
        await page.locator('[data-menu-button="evoUserMenu"]').click();
        await page.waitForTimeout(200);
        await page.locator('[role="menu"]:popover-open a[href*="a=9"]').click();
        await page.waitForTimeout(300);
        await waitForIdle(page);
        mouseMenus.user = [await focusName(), /a=9(&|$)/.test(page.url())];
        check('メニュー: マウスで項目を押したあと、フォーカスはメニューを開いた要素に戻る（確認を取りやめたとき・リンクで移ったとき）',
            mouseMenus.tree === 'tree:99918' && mouseMenus.list === 'list:99912' && mouseMenus.user.join() === 'menu-button,true', JSON.stringify(mouseMenus));

        // 描き直し・まとめて閉じる・ドラッグのあとも、フォーカスは同じ行（閉じたら、見えている親）に残る
        await page.locator('#node99912 > .tree-row').focus();
        await page.evaluate(() => { tree.restoreTree(); });
        await page.waitForTimeout(300);
        await waitForIdle(page);
        const focusKept = { redrawn: await treeFocus() };
        await page.evaluate(() => { tree.collapseTree(); });
        focusKept.collapsed = await treeFocus();
        await page.locator('#node99918 > .tree-row').focus();
        const beforeDrop = treeState();
        const keptDrop = await dragTreeRow(99918, 99916);
        focusKept.dropped = await treeFocus();
        focusKept.inside = await page.locator('#c99916 > #node99918').count();
        focusKept.stops = await tabStops();
        await page.locator('#evoNotice .evo-notice-action').last().click();
        await waitForIdle(page);
        await clearTreeNotice();
        check('ツリーのキー操作: 描き直し・まとめて閉じる・ドラッグのあとも、同じ行（閉じたら見えている親）にフォーカスが残る',
            focusKept.redrawn === '99912' && focusKept.collapsed === '99911-' && keptDrop.mark === 'node99916' && focusKept.dropped === '99918'
            && focusKept.inside === 1 && focusKept.stops === 1 && treeState() === beforeDrop,
            JSON.stringify({ focusKept, keptDrop, state: treeState() }));

        // 「残り N 件を表示」の行も移れて、Enter で読み込むと、増えた最初の行へ移る
        const moreWalk = [];
        let moreLevel = null;
        const limitBefore = sql(`SELECT setting_value FROM ${config.tablePrefix}system_settings WHERE setting_name='limit_by_container'`);
        try {
            sql(`UPDATE ${config.tablePrefix}system_settings SET setting_value='1' WHERE setting_name='limit_by_container'`);
            await refreshCache(page);
            await page.goto(config.manager + 'index.php?a=2');
            await waitForIdle(page);
            await page.locator('#node99911 > .tree-row').focus();
            for (const key of ['ArrowRight', 'ArrowDown', 'ArrowDown', 'Enter']) {
                await treeKey(key);
                moreWalk.push(await treeFocus());
            }
            moreLevel = (await axTree()).find(line => line.endsWith(' *')) || '';
        } finally {
            sql(`UPDATE ${config.tablePrefix}system_settings SET setting_value='${limitBefore.replace(/'/g, "''")}' WHERE setting_name='limit_by_container'`);
            await refreshCache(page);
        }
        check('ツリーのキー操作: 「残り N 件を表示」の行へ移れ、Enter で読み込むと増えた最初の行へ移る',
            moreWalk.join() === '99911+,99913-,more,99912' && /^treeitem "[^"]*\[99912\]" level=3 \*$/.test(moreLevel), JSON.stringify({ moreWalk, moreLevel }));

        // マウスで押した行にもフォーカスが移るが、:focus-visible にはならない（枠が出ない）。キーで移ると枠が出る
        await page.goto(config.manager + 'index.php?a=2');
        await waitForIdle(page);
        await treeRow(99915).locator(':scope > span:not([aria-hidden])').click();
        await waitForIdle(page);
        const clicked = await page.evaluate(() => [document.activeElement.parentNode.id, document.activeElement.matches(':focus-visible')]);
        await treeKey('ArrowUp');
        const keyed = await page.evaluate(() => [document.activeElement.parentNode.id, document.activeElement.matches(':focus-visible')]);
        check('ツリーのキー操作: マウスで押した行は枠が出ず、キーで移ると枠が出る',
            clicked.join() === 'node99915,false' && keyed.join() === 'node99911,true', JSON.stringify({ clicked, keyed }));
        // ツリーの空いた所を押すと、フォーカスが Tab で止まる行へ移り、続けて矢印キーで動ける。ボタンの帯では移らない
        const smokeViewport = page.viewportSize();
        await page.setViewportSize({ width: smokeViewport.width, height: 1200 });
        const treeSpace = await page.evaluate(() => {
            const pane = document.getElementById('treePane').getBoundingClientRect();
            return { x: pane.left + pane.width / 2, y: pane.bottom - 30, last: [...document.querySelectorAll('#treeHolder .tree-row')].pop().getBoundingClientRect().bottom };
        });
        const focusedRow = () => page.evaluate(() => document.activeElement.closest('#treePane [role="treeitem"]')?.parentNode.id || document.activeElement.tagName);
        const blurRow = () => page.evaluate(() => document.activeElement.blur());
        await blurRow();
        await page.evaluate(() => document.querySelector('#treePane .tree-toolbar').click());
        const fromBar = await focusedRow();
        await blurRow();
        await page.mouse.click(treeSpace.x, treeSpace.y);
        const fromSpace = await focusedRow();
        await treeKey('ArrowDown');
        const spaceThenDown = await focusedRow();
        await page.setViewportSize(smokeViewport);
        check('ツリーのキー操作: 空いた所を押すと行にフォーカスが移り、矢印キーで動ける。ボタンの帯では移らない',
            treeSpace.y > treeSpace.last && fromBar === 'BODY' && fromSpace === 'node99911' && spaceThenDown !== fromSpace && spaceThenDown.startsWith('node'),
            JSON.stringify({ treeSpace, fromBar, fromSpace, spaceThenDown }));
        sql(`DELETE FROM ${contentTable} WHERE id IN (${treeIds})`);

        // 2-2i. リソースツリーの行の間に落とす並べ替え。99920 は、ツリーに出ないゴミ箱の兄弟
        const orderIds = '99911,99912,99913,99914,99915,99916,99917,99918,99919,99920';
        const orderState = () => sql(`SELECT GROUP_CONCAT(CONCAT(id,':',parent,':',menuindex) ORDER BY id SEPARATOR ' ') FROM ${contentTable} WHERE id IN (${orderIds}) AND parent>0`);
        const orderStart = '99912:99911:0 99913:99911:1 99914:99911:1 99915:99911:9 99917:99916:0 99918:99916:0 99919:99916:0 99920:99916:0';
        const childRows = id => page.evaluate(i => [...document.querySelectorAll(`#c${i} > [id^="node"]`)].map(n => n.id.slice(4)).join(','), id);
        const resetOrder = () => sql(`REPLACE INTO ${contentTable} (id, type, contentType, pagetitle, parent, isfolder, menuindex, published, deleted, alias, content) VALUES
            (99911, 'document', 'text/html', 'smoke order P', 0, 1, 90, 1, 0, 'smoke-order-p', ''),
            (99912, 'document', 'text/html', 'smoke order A', 99911, 0, 0, 1, 0, 'smoke-order-a', ''),
            (99913, 'document', 'text/html', 'smoke order B', 99911, 0, 1, 1, 0, 'smoke-order-b', ''),
            (99914, 'document', 'text/html', 'smoke order C', 99911, 0, 1, 1, 0, 'smoke-order-c', ''),
            (99915, 'document', 'text/html', 'smoke order D', 99911, 0, 9, 1, 0, 'smoke-order-d', ''),
            (99916, 'document', 'text/html', 'smoke order Q', 0, 1, 91, 1, 0, 'smoke-order-q', ''),
            (99917, 'document', 'text/html', 'smoke order Q-1', 99916, 0, 0, 1, 0, 'smoke-order-q-1', ''),
            (99918, 'document', 'text/html', 'smoke order Q-2', 99916, 0, 0, 1, 0, 'smoke-order-q-2', ''),
            (99919, 'document', 'text/html', 'smoke order Q-3', 99916, 0, 0, 1, 0, 'smoke-order-q-3', ''),
            (99920, 'document', 'text/html', 'smoke order Q-4', 99916, 0, 0, 1, 1, 'smoke-order-q-4', '')`);
        const sortTree = async (by, dir) => {
            await page.evaluate(([by, dir]) => {
                document.sortFrm.sortby.value = by;
                document.sortFrm.sortdir.value = dir;
                tree.updateTree();
            }, [by, dir]);
            await waitForIdle(page);
        };
        const pressTreeUndo = async which => {
            await page.locator('#evoNotice .evo-notice-action')[which]().click();
            await waitForIdle(page);
        };
        // 番号を初めに戻して投稿画面を開き、2 つのフォルダーを開く（画面を開くと、ほかのフォルダーは閉じる）
        const openOrder = async id => {
            resetOrder();
            await openTreeDocument(id);
            for (const folder of [99911, 99916]) {
                if (!await page.locator(`#c${folder}`).isVisible()) {
                    await treeToggle(folder).click();
                    await page.waitForSelector(`#c${folder} .tree-row`, { timeout: 15000 }).catch(() => {});
                }
            }
            await waitForIdle(page);
        };
        await page.setViewportSize({ width: 1280, height: 900 });
        await openOrder(99913);

        // 指した場所でマウスを止めているあいだ、印と避けた行が付いたり消えたりしない。Esc で元に戻る
        await holdTreeRow(99915, 99913, 0.1);
        const gapOpen = await page.evaluate(() => {
            const row = id => document.querySelector(`#node${id} > .tree-row`);
            const shift = id => new DOMMatrix(getComputedStyle(row(id)).transform).m42;
            return { above: shift(99912), below: shift(99913), mark: row(99913).className };
        });
        const gapFlips = [];
        for (const at of [0.02, 0.2, 0.24, 0.27, 0.74, 0.77, 0.98]) {
            const box = await page.evaluate(() => {
                const row = document.querySelector('#node99913 > .tree-row');
                const rect = row.getBoundingClientRect();
                return { x: rect.x + 60, y: rect.y - new DOMMatrix(getComputedStyle(row).transform).m42, height: rect.height };
            });
            await page.mouse.move(box.x, box.y + box.height * at, { steps: 2 });
            await page.waitForTimeout(250);
            await page.evaluate(() => {
                window.smokeFlips = 0;
                window.smokeObserver = new MutationObserver(list => { window.smokeFlips += list.length; });
                window.smokeObserver.observe(document.getElementById('treeRoot'), { subtree: true, attributes: true, attributeFilter: ['class'] });
            });
            for (let i = 0; i < 8; i++) {
                await page.mouse.move(box.x + i % 2, box.y + box.height * at);
                await page.waitForTimeout(40);
            }
            gapFlips.push(await page.evaluate(() => { window.smokeObserver.disconnect(); return window.smokeFlips; }));
        }
        await page.keyboard.press('Escape');
        await page.waitForTimeout(300);
        const gapClosed = await page.evaluate(() => ({
            marks: document.querySelectorAll('#treeHolder :is(.is-drop-into, .is-drop-before, .is-drop-after, .is-drop-shift, .is-dragging)').length,
            moved: [...document.querySelectorAll('#treeHolder .tree-row')].filter(r => getComputedStyle(r).transform !== 'none').length,
        }));
        await page.mouse.up();
        await waitForIdle(page);
        check('ツリーの並べ替え: 行の間を指すと前後の行が避け、止めても揺れず、Esc で元に戻る',
            gapOpen.above < -3 && gapOpen.below > 3 && /is-drop-before/.test(gapOpen.mark) && gapFlips.every(n => n === 0)
            && gapClosed.marks === 0 && gapClosed.moved === 0 && orderState() === orderStart,
            JSON.stringify({ gapOpen, gapFlips, gapClosed, state: orderState() }));

        // サイト名の行と最初の行の間の余白では、最初の行の前になる
        const firstNode = await page.evaluate(() => document.querySelector('#treeRoot > [id^="node"]').id.slice(4));
        await holdTreeRow(99917, firstNode, -0.1);
        const topMark = await treeMark();
        await page.keyboard.press('Escape');
        await page.mouse.up();
        check('ツリーの並べ替え: サイト名の行と最初の行の間の余白でも、最初の行の前の線が出る', topMark === `node${firstNode}:before`, JSON.stringify({ topMark, firstNode }));

        // プラグインが行の HTML を替えて .tree-row が無くなった行（C）の隣と上を指しても、あとのドラッグが動く
        const treeErrors = [];
        const onTreeError = e => treeErrors.push(e.message);
        page.on('pageerror', onTreeError);
        await page.evaluate(() => {
            document.getElementById('node99914').innerHTML = '<div style="height: 18px">custom</div>';
        });
        await holdTreeRow(99915, 99913, 0.9);
        const besideCustom = await treeMark();
        const customBox = await page.locator('#node99914').boundingBox();
        await page.mouse.move(customBox.x + 40, customBox.y + 5, { steps: 2 });
        await page.waitForTimeout(200);
        const onCustom = await treeMark();
        await page.keyboard.press('Escape');
        await page.mouse.up();
        await holdTreeRow(99915, 99913, 0.1);
        const afterCustom = await treeMark();
        await page.keyboard.press('Escape');
        await page.mouse.up();
        page.off('pageerror', onTreeError);
        check('ツリーの並べ替え: .tree-row の無い行の隣を指しても例外にならず、次のドラッグができる',
            besideCustom === '' && onCustom === '' && afterCustom === 'node99913:before' && treeErrors.length === 0 && orderState() === orderStart,
            JSON.stringify({ besideCustom, onCustom, afterCustom, treeErrors, state: orderState() }));
        await openOrder(99913);

        // 本文で、番号がずれる兄弟（B）を書きかけのまま並べ替える
        await page.locator('#mainPane [name="pagetitle"]').fill('smoke order B edited');
        sql(`UPDATE ${contentTable} SET editedon=1000000000, editedby=7 WHERE parent=99911`);
        const reordered = await dragTreeRow(99915, 99912, { at: 0.9 });
        const placedRow = await page.locator('#node99915 > .tree-row.is-placed').count();
        const reorderedState = orderStart.replace('99913:99911:1', '99913:99911:2').replace('99914:99911:1', '99914:99911:2').replace('99915:99911:9', '99915:99911:1');
        const siblingEdits = sql(`SELECT GROUP_CONCAT(DISTINCT CONCAT(editedon,':',editedby)) FROM ${contentTable} WHERE id IN (99912,99913,99914)`);
        const shiftedForm = await treeForm();
        check('ツリーの並べ替え: 同じ親の行の間に落とすと、その位置に入る。同じ番号の兄弟は一緒にずれ、兄弟の更新日時と編集者は変わらない',
            reordered.mark === 'node99913:before' && orderState() === reorderedState && await childRows(99911) === '99912,99915,99913,99914'
            && await treeNotice() === '並べ替えました。' && placedRow === 1
            && siblingEdits === '1000000000:7',
            JSON.stringify({ reordered, placedRow, siblingEdits, state: orderState(), rows: await childRows(99911), notice: await treeNotice() }));
        await pressTreeUndo('last');
        const unshiftedForm = await treeForm();
        const reorderUndone = orderState();
        await dragTreeRow(99915, 99913, { at: 0.1 });
        await saveTreeDocument();
        check('ツリーの並べ替え: 番号がずれた兄弟の投稿画面も合わせ、更新しても並びが戻らない。「元に戻す」で全部の番号が戻る',
            shiftedForm.menuindex === '2' && shiftedForm.title === 'smoke order B edited' && shiftedForm.dirty === true
            && reorderUndone === orderStart && unshiftedForm.menuindex === '1'
            && orderState() === reorderedState && sql(`SELECT pagetitle FROM ${contentTable} WHERE id=99913`) === 'smoke order B edited',
            JSON.stringify({ shiftedForm, unshiftedForm, reorderUndone, state: orderState() }));

        // 並べ替えの応答が届く前に、番号がずれる兄弟（B）の「更新」を押す
        await openOrder(99913);
        treeSaves.length = 0;
        page.on('request', onTreeSave);
        const heldOrder = await holdResponse(/[?&]a=146(&|$)/);
        await dragTreeRow(99915, 99913, { at: 0.1, settle: false });
        await heldOrder.reached;
        await page.locator('#mainPane [name="pagetitle"]').fill('smoke order B held');
        const savedOnReorder = await saveWhileHeld(heldOrder);
        page.off('request', onTreeSave);
        check('ツリーの並べ替え: 応答の前に、番号がずれる兄弟の「更新」を押しても、前の番号に戻らない',
            isHeldOnce(savedOnReorder) && orderState() === reorderedState
            && sql(`SELECT pagetitle FROM ${contentTable} WHERE id=99913`) === 'smoke order B held',
            JSON.stringify({ savedOnReorder, state: orderState() }));

        await openOrder(99917);
        const crossed = await dragTreeRow(99914, 99918, { at: 0.1 });
        const crossedState = orderState();
        const crossedRows = await childRows(99916);
        const crossedNotice = await treeNotice();
        await pressTreeUndo('last');
        check('ツリーの並べ替え: 別の親の、番号がすべて 0 の行の間に落とすと、親と位置が変わる。「元に戻す」で、見えない兄弟の番号も戻る',
            crossed.mark === 'node99918:before'
            && crossedState === '99912:99911:0 99913:99911:1 99914:99916:1 99915:99911:9 99917:99916:0 99918:99916:2 99919:99916:2 99920:99916:2'
            && crossedRows === '99917,99914,99918,99919' && crossedNotice === '移動しました。URL が変わりました。' && orderState() === orderStart,
            JSON.stringify({ crossed, crossedState, crossedRows, crossedNotice, state: orderState() }));

        // 続けて 2 回。古いほうは先には戻せないがボタンは残り、新しいほうを戻したあとで戻せる
        await clearTreeNotice();
        await dragTreeRow(99915, 99913, { at: 0.1 });
        await dragTreeRow(99914, 99912, { at: 0.1 });
        const twiceState = orderState();
        await pressTreeUndo('first');
        const olderText = await page.locator('dialog.evo-dialog[open] .evo-dialog-message').textContent({ timeout: 5000 }).catch(() => '');
        await clickAlertOk(page);
        const olderState = orderState();
        const keptUndo = await page.locator('#evoNotice .evo-notice:not(.is-leaving) .evo-notice-action:enabled').count();
        await pressTreeUndo('last');
        const newerState = orderState();
        await pressTreeUndo('first');
        const bothState = orderState();
        // 兄弟をずらさない並べ替えでも、あとから番号が変わっていたら戻さない
        await openOrder(99917);
        await dragTreeRow(99912, 99915, { at: 0.1 });
        const unshiftedState = orderState();
        sql(`UPDATE ${contentTable} SET menuindex=5 WHERE id=99912`);
        await pressTreeUndo('last');
        await clickAlertOk(page);
        check('ツリーの並べ替え: 2 回並べ替えたあと、古いほうは先に戻せず、新しいほうを戻したあとなら戻せる',
            /変更されています/.test(olderText) && olderState === twiceState && twiceState !== reorderedState && newerState === reorderedState && keptUndo === 2 && bothState === orderStart
            && unshiftedState === orderStart.replace('99912:99911:0', '99912:99911:2') && orderState() === orderStart.replace('99912:99911:0', '99912:99911:5'),
            JSON.stringify({ twiceState, olderText, olderState, keptUndo, newerState, bothState, unshiftedState, state: orderState() }));

        resetOrder();
        await sortTree('menuindex', 'DESC');
        const descRows = await childRows(99911);
        const descDrop = await dragTreeRow(99915, 99914, { at: 0.1 });
        const descState = orderState();
        check('ツリーの並べ替え: 降順の表示でも、落とした位置に入る',
            descRows === '99915,99913,99914,99912' && descDrop.mark === 'node99914:before' && await childRows(99911) === '99913,99915,99914,99912'
            && descState === orderStart.replace('99913:99911:1', '99913:99911:3').replace('99915:99911:9', '99915:99911:2'),
            JSON.stringify({ descRows, descDrop, descState, rows: await childRows(99911) }));

        resetOrder();
        // 向きだけが違う並びからの要求（画面は昇順のまま、別のタブで降順に変えた）
        const otherDirection = await page.evaluate(async () => (await Evo.post('index.php?a=146',
            { id: 99915, parent: 99911, from: 99911, ref: 99913, side: 'before', sort: 'menuindex ASC' })).json());
        await sortTree('pagetitle', 'ASC');
        await holdTreeRow(99915, 99913, 0.1);
        const titleMark = await treeMark();
        await page.keyboard.press('Escape');
        await page.mouse.up();
        const placeBesideDirect = await page.evaluate(async () => {
            const post = async data => (await Evo.post('index.php?a=146', data)).json();
            const data = { id: 99915, parent: 99911, from: 99911, ref: 99913, side: 'before', sort: 'menuindex ASC' };
            const stale = await post(data);
            return { stale, title: await post({ ...data, sort: 'pagetitle ASC' }) };
        });
        await sortTree('menuindex', 'ASC');
        Object.assign(placeBesideDirect, await page.evaluate(async () => {
            const post = async data => (await Evo.post('index.php?a=146', data)).json();
            const data = { id: 99915, parent: 99911, from: 99911, ref: 99913, side: 'before', sort: 'menuindex ASC' };
            return {
                noSide: await post({ ...data, side: '' }), badRef: await post({ ...data, ref: 'x' }),
                otherParent: await post({ ...data, ref: 99917 }), itself: await post({ ...data, ref: 99915 }),
            };
        }));
        check('ツリーの並べ替え: タイトル順では線が出ず「子にする」になる。画面と違う並び・読めない値・別の親の隣は断り、何も変えない',
            titleMark === 'node99913' && placeBesideDirect.stale.reload === true && otherDirection.ok === false && otherDirection.reload === true && Object.values(placeBesideDirect).every(r => r.ok === false)
            && orderState() === orderStart,
            JSON.stringify({ titleMark, otherDirection, placeBesideDirect, state: orderState() }));
        await clearTreeNotice();
        await page.evaluate(() => { window.documentDirty = false; });
        sql(`DELETE FROM ${contentTable} WHERE id IN (${orderIds})`);
        await page.setViewportSize(treeViewport);

        // 2-2j. リソースツリーでの名前の変更（a=147）。99932 は開いたフォルダー（99931）の中のページ
        {
            const table = config.tablePrefix + 'site_content';
            const renameIds = '99931,99932,99933';
            const row = id => page.locator(`#node${id} > .tree-row`);
            const label = id => row(id).locator(':scope > span:not([aria-hidden])');
            const input = page.locator('#treePane input.tree-rename');
            const saved = (id, columns) => sql(`SELECT CONCAT_WS('|',${columns}) FROM ${table} WHERE id=${id}`);
            const notice = () => page.evaluate(() => [...document.querySelectorAll('#evoNotice .evo-notice:not(.is-leaving) .evo-notice-message')].map(n => n.textContent).join('/'));
            const clearNotice = () => page.evaluate(() => document.querySelectorAll('#evoNotice .evo-notice').forEach(n => n.remove()));
            const alertText = () => page.locator('dialog.evo-dialog[open] .evo-dialog-message').textContent({ timeout: 5000 }).catch(() => '');
            const posts = [];
            const onPost = r => { if (/[?&]a=147(&|$)/.test(r.url()) && r.method() === 'POST') { posts.push(1); } };
            // 行にフォーカスを置いて F2 を押し、入力欄が出たら今の値を返す（出なければ null）
            const startRename = async id => {
                await row(id).focus();
                await page.keyboard.press('F2');
                return input.waitFor({ timeout: 5000 }).then(() => input.inputValue(), () => null);
            };
            const submit = async (value, key = 'Enter') => {
                await input.fill(value);
                await page.keyboard.press(key);
                await waitForIdle(page);
            };
            // ツリーに出す名前の設定を変えて開き直す
            const nameBy = async column => {
                sql(`REPLACE INTO ${config.tablePrefix}system_settings (setting_name, setting_value) VALUES ('resource_tree_node_name', '${column}')`);
                await refreshCache(page);
                await open(99933);
            };
            const open = async id => {
                await page.goto(config.manager + 'index.php?a=3&id=' + id);
                await waitForIdle(page);
                if (await row(99931).getAttribute('aria-expanded') === 'false') {
                    await row(99931).locator('.tree-toggle').click();
                }
                await row(99932).waitFor({ timeout: 15000 });
                await waitForIdle(page);
            };
            const nodeNameBefore = sql(`SELECT setting_value FROM ${config.tablePrefix}system_settings WHERE setting_name='resource_tree_node_name'`) || 'pagetitle';
            sql(`DELETE FROM ${table} WHERE id IN (${renameIds})`);
            sql(`INSERT INTO ${table} (id, type, contentType, pagetitle, menutitle, parent, isfolder, menuindex, published, publishedon, editedon, editedby, alias, content) VALUES
                (99931, 'document', 'text/html', 'smoke rename A', '', 0, 1, 95, 1, 1000, 1000, 0, 'smoke-rename-a', ''),
                (99932, 'document', 'text/html', CONVERT(0x${Buffer.from('smoke rename ＡＢＣ').toString('hex')} USING utf8mb4), 'smoke menu', 99931, 0, 0, 1, 1000, 1000, 0, 'smoke-rename-a-1', ''),
                (99933, 'document', 'text/html', 'smoke rename B', '', 0, 0, 96, 1, 1000, 1000, 0, 'smoke-rename-b', '')`);
            page.on('request', onPost);
            try {
                await nameBy('pagetitle');
                const rowHeight = () => row(99932).evaluate(el => el.offsetHeight);
                const heightBefore = await rowHeight();
                const titleShown = await startRename(99932);
                const looks = { sameHeight: await rowHeight() === heightBefore, labelHidden: !await label(99932).isVisible() };
                await submit('  smoke renamed & <b>1</b> ');
                check('ツリーの名前の変更: F2 で保存されている題名（全角のまま）が入り、Enter で保存して知らせる。編集日時と編集者は今の操作、公開日はそのまま',
                    titleShown === 'smoke rename ＡＢＣ' && looks.sameHeight && looks.labelHidden && posts.length === 1
                    && saved(99932, 'pagetitle,menutitle,alias,publishedon,editedon>1000,editedby>0') === 'smoke renamed & <b>1</b>|smoke menu|smoke-rename-a-1|1000|1|1'
                    && (await label(99932).textContent()).includes('smoke renamed & <b>1</b>') && await notice() === '名前を変更しました。'
                    && await input.count() === 0 && await row(99932).evaluate(el => el === document.activeElement),
                    JSON.stringify({ titleShown, looks, posts: posts.length, row: saved(99932, 'pagetitle,menutitle,alias,publishedon,editedon,editedby'), notice: await notice() }));

                posts.length = 0;
                await clearNotice();
                await startRename(99932);
                await submit('smoke cancelled', 'Escape');
                await startRename(99932);
                await submit('smoke renamed & <b>1</b>');
                await startRename(99932);
                await submit('   ');
                await startRename(99932);
                await page.evaluate(() => document.querySelector('.tree-rename').dispatchEvent(new KeyboardEvent('keydown', { key: 'Enter', isComposing: true, bubbles: true })));
                const composing = await input.count();
                await page.keyboard.press('Escape');
                check('ツリーの名前の変更: Esc・同じ名前・空では何も送らず、日本語の変換を確定する Enter では欄を閉じない',
                    posts.length === 0 && composing === 1 && await input.count() === 0 && await label(99932).isVisible()
                    && saved(99932, 'pagetitle') === 'smoke renamed & <b>1</b>' && await notice() === '',
                    JSON.stringify({ posts: posts.length, composing, title: saved(99932, 'pagetitle') }));

                // 右クリックの「名前を変更」と、欄の外を押したときの確定
                await label(99933).click({ button: 'right' });
                await page.locator('#mx_contextmenu [data-menu-item="rename"]').click();
                await input.waitFor({ timeout: 5000 });
                await input.click();
                const kept = await input.count();
                await input.fill('smoke renamed B');
                await page.locator('#mainPane').click({ position: { x: 300, y: 5 } });
                await waitForIdle(page);
                check('ツリーの名前の変更: 右クリックの「名前を変更」で始まり、欄の中のクリックでは閉じず、外を押すと保存して本文の画面も新しくなる',
                    kept === 1 && saved(99933, 'pagetitle') === 'smoke renamed B' && (await page.locator('#mainPane').textContent()).includes('smoke renamed B') && /a=3&id=99933/.test(page.url()),
                    JSON.stringify({ kept, title: saved(99933, 'pagetitle'), url: page.url() }));

                // 選んでいる行のクリック（リソースとフォルダー）。ほかの行のダブルクリックと、選んでいる行での Enter は開くだけ
                const clickShown = async id => {
                    // 前のクリックとまとめてダブルクリックと数えられないように、間を空ける
                    await page.waitForTimeout(700);
                    await label(id).click();
                    const value = await input.waitFor({ timeout: 5000 }).then(() => input.inputValue(), () => null);
                    await page.keyboard.press('Escape');
                    return value;
                };
                await label(99932).dblclick();
                await waitForIdle(page);
                await row(99932).focus();
                await page.keyboard.press('Enter');
                await waitForIdle(page);
                await page.waitForTimeout(500);
                const openedOnly = await input.count() === 0;
                const clickUrl = page.url();
                const byClick = await clickShown(99932);
                await page.waitForTimeout(700);
                await label(99931).click();
                await waitForIdle(page);
                const folderOpened = /a=120&id=99931/.test(page.url()) && await input.count() === 0;
                const folderByClick = await clickShown(99931);
                check('ツリーの名前の変更: 選んでいる行のクリックで始まり（フォルダーも）、ほかの行のダブルクリックと Enter では開くだけ',
                    openedOnly && /a=27&id=99932/.test(clickUrl) && byClick === 'smoke renamed & <b>1</b>' && folderOpened && folderByClick === 'smoke rename A',
                    JSON.stringify({ openedOnly, clickUrl, byClick, folderOpened, folderByClick, url: page.url() }));

                // 本文の欄にフォーカスがあるときの F2 と、未保存・編集中・ゴミ箱
                await page.goto(config.manager + 'index.php?a=27&id=99933');
                await waitForIdle(page);
                await page.locator('#mainPane [name="pagetitle"]').focus();
                await page.keyboard.press('F2');
                await page.waitForTimeout(500);
                const fromPane = await input.count();
                await page.locator('#mainPane [name="pagetitle"]').fill('smoke unsaved');
                await row(99933).focus();
                await page.keyboard.press('F2');
                const unsavedText = await alertText();
                await clickAlertOk(page);
                await page.evaluate(() => { window.documentDirty = false; });
                sql(`REPLACE INTO ${config.tablePrefix}active_users (internalKey, username, lasthit, id, action, ip) VALUES (99990, 'smoke-other', UNIX_TIMESTAMP(), 99931, '27', '127.0.0.1')`);
                await row(99931).focus();
                await page.keyboard.press('F2');
                const lockedText = await alertText();
                await clickAlertOk(page);
                sql(`DELETE FROM ${config.tablePrefix}active_users WHERE internalKey=99990`);
                check('ツリーの名前の変更: 本文の欄の F2 では始まらず、保存していない変更があるとき・ほかの人が編集中のときは断る',
                    fromPane === 0 && /保存していない変更があります/.test(unsavedText) && /smoke-other さんが編集中です/.test(lockedText) && await input.count() === 0,
                    JSON.stringify({ fromPane, unsavedText, lockedText }));

                // 応答を待つあいだに投稿画面へ書き始めても、欄の名前が新しくなり、続けて押した保存で前の名前へ戻らない
                await page.goto(config.manager + 'index.php?a=27&id=99932');
                await waitForIdle(page);
                await page.route(/[?&]a=147$/, async route => { await sleep(1200); await route.continue(); });
                await startRename(99932);
                await input.fill('smoke renamed late');
                await page.keyboard.press('Enter');
                await page.evaluate(() => {
                    const field = document.querySelector('#mainPane [name="longtitle"]');
                    field.value = 'smoke long';
                    field.dispatchEvent(new Event('change', { bubbles: true }));
                });
                await page.evaluate(() => document.querySelector('#mainPane form[data-tree-document]').requestSubmit());
                await waitForIdle(page);
                await page.waitForFunction(() => !window.documentDirty, null, { timeout: 15000 }).catch(() => {});
                await waitForIdle(page);
                await page.unroute(/[?&]a=147$/);
                check('ツリーの名前の変更: 応答を待つあいだに投稿画面を書いて保存しても、前の名前へ戻らない',
                    saved(99932, 'pagetitle,longtitle') === 'smoke renamed late|smoke long', saved(99932, 'pagetitle,longtitle'));
                sql(`UPDATE ${table} SET pagetitle='smoke renamed & <b>1</b>' WHERE id=99932`);

                // 入力中にツリーが描き直されたら、書きかけの名前を送らない
                const postsBeforeRedraw = posts.length;
                await startRename(99932);
                await input.fill('smoke half');
                await page.evaluate(() => EvoShell.reloadTree());
                await page.waitForTimeout(800);
                check('ツリーの名前の変更: 入力中にツリーが描き直されても、書きかけの名前を保存しない',
                    posts.length === postsBeforeRedraw && await input.count() === 0 && saved(99932, 'pagetitle') === 'smoke renamed & <b>1</b>');

                // 下書きの画面を開いているときは、下書きの題名の欄を変えない
                const draft = 'a:1:{s:9:"pagetitle";s:11:"smoke draft";}';
                sql(`INSERT INTO ${config.tablePrefix}site_drafts (docid, status, content) VALUES (99932, 'draft', '${draft}')`);
                await page.goto(config.manager + 'index.php?a=131&id=99932');
                await waitForIdle(page);
                const draftTitle = () => page.locator('#mainPane [name="pagetitle"]').inputValue();
                const draftBefore = await draftTitle();
                await startRename(99932);
                await submit('smoke renamed & <b>1</b>!');
                check('ツリーの名前の変更: 下書きの画面を開いたまま変えても、下書きの題名の欄は変わらない',
                    draftBefore === 'smoke draft' && await draftTitle() === draftBefore && saved(99932, 'pagetitle') === 'smoke renamed & <b>1</b>!',
                    JSON.stringify({ draftBefore, after: await draftTitle() }));
                sql(`DELETE FROM ${config.tablePrefix}site_drafts WHERE docid=99932; UPDATE ${table} SET pagetitle='smoke renamed & <b>1</b>' WHERE id=99932`);

                await nameBy('alias');
                await clearNotice();
                const aliasShown = await startRename(99932);
                await submit('smoke-renamed.css');
                const aliasNotice = await notice();
                const aliasSaved = saved(99932, 'alias,contentType,pagetitle');
                await startRename(99933);
                await submit('smoke-rename-a');
                const duplicateText = await alertText();
                await clickAlertOk(page);
                const refocused = await input.evaluate(el => el === document.activeElement && el.value).catch(() => null);
                // 断られた値のまま欄の外を押すと、もう一度送らずに取りやめる
                const postsBefore = posts.length;
                await input.evaluate(el => el.blur());
                await page.waitForTimeout(300);
                const givenUp = await input.count() === 0 && posts.length === postsBefore;
                await startRename(99933);
                await submit('smoke-rename-b');
                await startRename(99933);
                await submit('smoke-rename-b/');
                const slashOnly = saved(99933, 'alias,isfolder');
                await startRename(99933);
                await submit('smoke-renamed-b/');
                check('ツリーの名前の変更: エイリアスの表示では .html のない値が入り、編集画面と同じ整形で保存して URL の変化を知らせる。重なるエイリアスは断って欄へ戻る',
                    aliasShown === 'smoke-rename-a-1' && aliasSaved === 'smoke-renamed.css|text/css|smoke renamed & <b>1</b>' && aliasNotice === '名前を変更しました。URL が変わりました。'
                    && /smoke-rename-a/.test(duplicateText) && refocused === 'smoke-rename-a' && givenUp && slashOnly === 'smoke-rename-b|1' && saved(99933, 'alias,isfolder') === 'smoke-renamed-b|1',
                    JSON.stringify({ aliasShown, aliasSaved, aliasNotice, duplicateText, refocused, givenUp, slashOnly, b: saved(99933, 'alias,isfolder') }));

                await nameBy('menutitle');
                const menuShown = await startRename(99932);
                await submit('smoke menu 2');
                const emptyMenuShown = await startRename(99933);
                await submit('smoke title B2');
                check('ツリーの名前の変更: メニュータイトルの表示では、出ているほう（空なら題名）が変わる',
                    menuShown === 'smoke menu' && saved(99932, 'menutitle,pagetitle') === 'smoke menu 2|smoke renamed & <b>1</b>'
                    && emptyMenuShown === 'smoke renamed B' && saved(99933, 'menutitle,pagetitle') === '|smoke title B2',
                    JSON.stringify({ menuShown, a: saved(99932, 'menutitle,pagetitle'), emptyMenuShown, b: saved(99933, 'menutitle,pagetitle') }));

                await nameBy('editedon');
                await row(99933).focus();
                await page.keyboard.press('F2');
                await page.waitForTimeout(500);
                const dateInput = await input.count();
                const dateMenu = await page.locator('#mx_contextmenu [data-menu-item="rename"]').count();
                await nameBy('pagetitle');
                const treeMenu = await page.locator('#mx_contextmenu [data-menu-item="rename"]').count();
                sql(`UPDATE ${table} SET deleted=1 WHERE id=99933`);
                const direct = await page.evaluate(async () => {
                    const post = async (data, headers) => {
                        const r = await fetch('index.php?a=147', { method: 'POST', headers: headers || { 'X-CSRF-Token': document.querySelector('meta[name="csrf-token"]').content }, body: new URLSearchParams(data) });
                        return r.status === 200 ? (await r.json()).ok : r.status;
                    };
                    const data = { op: 'save', id: 99932, field: 'pagetitle', value: 'smoke direct' };
                    return [
                        (await fetch('index.php?a=147&op=save&id=99932&field=pagetitle&value=x')).status,
                        await post(data, { 'X-CSRF-Token': 'x' }), await post({ ...data, field: 'alias' }), await post({ ...data, field: 'content' }),
                        await post({ ...data, id: 99933 }), await post({ ...data, id: 999999 }), await post({ ...data, value: 'x'.repeat(256) }),
                    ];
                });
                await page.goto(config.manager + 'index.php?a=120&id=99931');
                await waitForIdle(page);
                const listMenu = await page.locator('#mainPane [data-menu-item="rename"]').count();
                check('ツリーの名前の変更: 日付の表示では始まらず項目もない。子リソースの一覧のメニューには出ない。GET での保存・トークン違い・違う項目・ゴミ箱・無い ID・長すぎる名前は断る',
                    dateInput === 0 && dateMenu === 0 && treeMenu === 1 && listMenu === 0
                    && direct.join() === '405,403,false,false,false,false,false' && saved(99932, 'pagetitle') === 'smoke renamed & <b>1</b>',
                    JSON.stringify({ dateInput, dateMenu, treeMenu, listMenu, direct }));
            } finally {
                page.off('request', onPost);
                sql(`UPDATE ${config.tablePrefix}system_settings SET setting_value='${nodeNameBefore}' WHERE setting_name='resource_tree_node_name'`);
                sql(`DELETE FROM ${table} WHERE id IN (${renameIds})`);
                await refreshCache(page);
            }
        }

        // 2-2j1. 検索の画面（search.static.php・ResourceSearch・resource-search.js）
        {
            const table = `${config.tablePrefix}site_content`;
            const ids = '99941,99942,99943';
            const pane = () => page.evaluate(() => ({
                shown: [...document.querySelectorAll('#evoSidebar > [data-sidebar-view]')].filter(el => !el.hidden).map(el => el.dataset.sidebarView).join(),
                closed: document.body.classList.contains('tree-hidden'),
                focus: document.activeElement === document.querySelector('#searchPane .search-box__input'),
                screen: location.search,
                ids: [...document.querySelectorAll('.search-result')].map(el => new URL(el.href).searchParams.get('id')).join(),
                current: [...document.querySelectorAll('.search-result[aria-current]')].map(el => new URL(el.href).searchParams.get('id')).join(),
                excerpt: (document.querySelector('.search-result__excerpt') || {}).innerHTML || '',
            }));
            const paneInput = '#searchPane .search-box__input';
            const type = async text => {
                await page.fill(paneInput, text);
                await page.waitForTimeout(500);
                await waitForIdle(page);
                return pane();
            };
            const result = () => page.evaluate(() => ({
                ids: [...document.querySelectorAll('[data-table="search-results"] tbody tr')].map(row => row.cells[0].textContent.trim()).join(),
                snippet: (document.querySelector('.search-hit-snippet') || {}).innerHTML || '',
                filters: !document.querySelector('#mainPane .search-filters').hidden,
                marked: document.querySelector('#mainPane [data-search-filters]').classList.contains('is-active'),
                content: document.querySelector('#mainPane [name="also_content"]').checked,
            }));
            const submit = async text => {
                await page.fill('#mainPane .search-box__input', text);
                await page.press('#mainPane .search-box__input', 'Enter');
                await waitForIdle(page);
                return result();
            };
            sql(`REPLACE INTO ${table} (id,type,contentType,pagetitle,description,alias,content,published,deleted,parent) VALUES
                (99941,'document','text/html','smokefind A','','smokefind-a','<p>smokebody &amp; text smokefind B</p>',1,0,0),
                (99942,'document','text/html','smokefind B','','smokefind-b','',0,0,0),
                (99943,'document','text/html','smokefind C','','smokefind-c','smokebody',1,1,0)`);
            try {
                await page.goto(config.manager + 'index.php?a=71');
                await waitForIdle(page);
                const blank = await result();
                const byName = await submit('smokefind');
                const byBody = await submit('smokebody');
                await page.click('#mainPane label.search-box__toggle');
                await waitForIdle(page);
                const nameOnly = await result();
                await page.click('#mainPane label.search-box__toggle');
                await waitForIdle(page);
                const withBody = await result();
                await page.click('#mainPane [data-search-filters]');
                await page.selectOption('#mainPane .search-filters [name="status"]', 'with_deleted');
                await page.click('#mainPane .search-filters button[type="submit"]');
                await waitForIdle(page);
                const filtered = await result();
                check('検索: 語・本文・絞り込みで探せる。削除済みは既定で除き、抜粋は語を太字にする。絞り込みを閉じても印が残る',
                    blank.ids === '' && !blank.filters && !blank.marked && blank.content && byName.ids === '99941,99942' && byBody.ids === '99941' && nameOnly.ids === '' && !nameOnly.content && withBody.content && withBody.ids === '99941'
                    && withBody.snippet === '<b>smokebody</b> &amp; text smokefind B' && filtered.ids === '99941,99943' && !filtered.filters && filtered.marked,
                    JSON.stringify({ blank, byName, byBody, nameOnly, withBody, filtered }));

                // サイドバーの区画（search.php・search_results.php）。本文の画面はそのままで、入力が止まると結果が出る
                await page.evaluate(() => localStorage.removeItem('evo.search.alsoContent'));
                await page.goto(config.manager + 'index.php?a=2');
                await waitForIdle(page);
                await page.click('#evoActivityBar [data-sidebar-show="search"]');
                const opened = await pane();
                const typed = await type('smokefind');
                await page.click('.search-result >> nth=1');
                await waitForIdle(page);
                const picked = await pane();
                const inBody = await type('smokebody');
                await page.click('#searchPane [data-search-filters]');
                await page.click('#searchPane [data-search-syntax]');
                const syntax = await page.evaluate(() => document.querySelectorAll('dialog[open] .search-syntax dt').length);
                await page.click('dialog[open] .evo-dialog-ok');
                // 見本の文書の更新日は 0 なので、今日からに絞ると外れ、消すと戻る
                const pickDate = async action => {
                    await page.click('#searchPane [name="edited_from"]');
                    await page.click(`#searchPane .evo-datepicker [data-action="${action}"]`);
                    await waitForIdle(page);
                    return {
                        ids: (await pane()).ids,
                        value: await page.inputValue('#searchPane [name="edited_from"]'),
                        dirty: await page.evaluate(() => !!window.documentDirty),
                    };
                };
                await page.fill('#searchPane [name="edited_from"]', await page.evaluate(() => document.querySelector('#searchPane [name="edited_from"]').placeholder.replace('yyyy', '2027').replace('mm', '02').replace('dd', '30')));
                await page.press('#searchPane [name="edited_from"]', 'Tab');
                await waitForIdle(page);
                const noSuchDay = { ids: (await pane()).ids, message: await page.evaluate(() => document.querySelector('#searchPane [name="edited_from"]').validationMessage) };
                check('検索の区画: 存在しない日付では探さず、その欄で知らせる', noSuchDay.ids === inBody.ids && noSuchDay.message !== '', JSON.stringify(noSuchDay));
                const fromToday = await pickDate('today');
                const anyDate = await pickDate('clear');
                check('検索の区画: 更新日をカレンダーで選ぶとすぐ絞り込み、消すと戻る。本文の画面に未保存の印を付けない',
                    fromToday.ids === '' && /^\d+\D\d+\D\d+$/.test(fromToday.value) && !fromToday.dirty && anyDate.ids === '99941' && anyDate.value === '' && !anyDate.dirty,
                    JSON.stringify({ fromToday, anyDate }));
                await page.click('#searchPane [data-search-filters]');
                check('検索の区画: 書き方の説明をダイアログで出す', syntax === 8, String(syntax));
                check('検索の区画: 本文の画面を変えずに結果を出し、結果を開いても一覧が残る',
                    opened.shown === 'search' && opened.focus && typed.screen === opened.screen && typed.ids === '99941,99942'
                    && picked.screen === '?a=27&id=99942' && picked.ids === typed.ids && picked.current === '99942'
                    && inBody.ids === '99941' && inBody.excerpt === '<b>smokebody</b> &amp; text smokefind B',
                    JSON.stringify({ opened, typed, picked, inBody }));

                // 遅れて届いた前の応答は描かない。変換の途中では探さない
                const slow = async route => {
                    await new Promise(resolve => setTimeout(resolve, 1500));
                    await route.continue();
                };
                await page.route(/f=search_results&.*q=smokefind(&|$)/, slow);
                await page.fill(paneInput, 'smokefind');
                await page.press(paneInput, 'Enter');
                await type('"smokefind B"');
                await page.waitForTimeout(1500);
                await waitForIdle(page);
                const latest = await pane();
                await page.unroute(/f=search_results&.*q=smokefind(&|$)/, slow);
                const composing = await page.evaluate(async selector => {
                    const input = document.querySelector(selector);
                    let asked = 0;
                    const before = window.fetch;
                    window.fetch = function (url) {
                        asked += /search_results/.test(url) ? 1 : 0;
                        return before.apply(this, arguments);
                    };
                    const wait = () => new Promise(resolve => setTimeout(resolve, 500));
                    input.value = 'smokefind C';
                    input.dispatchEvent(new InputEvent('input', { bubbles: true, isComposing: true }));
                    await wait();
                    const during = asked;
                    input.dispatchEvent(new CompositionEvent('compositionend', { bubbles: true }));
                    await wait();
                    window.fetch = before;
                    return [during, asked].join();
                }, paneInput);
                await waitForIdle(page);
                check('検索の区画: 題名に語を含むものを先に並べる。遅れて届いた前の応答は描かず、日本語の変換の途中では探さない', latest.ids === '99942,99941' && composing === '0,1', JSON.stringify({ latest, composing }));

                // 狭い幅では引き出しに出し、結果を開くと閉じる。表で見るときは、同じ条件の検索の画面を開く
                await page.setViewportSize({ width: 600, height: 720 });
                await page.waitForFunction(() => document.body?.classList.contains('sidebar-drawer'));
                // この幅では縦の帯も隠れている。ヘッダーのボタンで、最後に選んだ検索の区画のまま開く
                await page.click('#topMenu [data-sidebar-toggle]');
                const drawer = await type('smokefind');
                await page.click('.search-result >> nth=0');
                await waitForIdle(page);
                const afterPick = await pane();
                await page.setViewportSize({ width: 1280, height: 720 });
                await page.waitForFunction(() => document.body && !document.body.classList.contains('sidebar-drawer'));
                await page.click('.search-pane__table');
                await waitForIdle(page);
                const inTable = await result();
                check('検索の区画: 狭い幅では結果を開くと引き出しを閉じる。「検索画面で開く」は、同じ条件で検索の画面を開く',
                    !drawer.closed && drawer.ids === '99941,99942' && afterPick.closed && afterPick.screen === '?a=27&id=99941' && inTable.ids === '99941,99942' && inTable.content,
                    JSON.stringify({ drawer, afterPick, inTable }));
            } finally {
                await page.setViewportSize({ width: 1280, height: 720 });
                await page.evaluate(() => { localStorage.removeItem('evo.search.alsoContent'); localStorage.removeItem('evo.shell.sidebarView'); });
                sql(`DELETE FROM ${table} WHERE id IN (${ids})`);
            }
        }

        // 2-2j2. ファイルの区画（files.php・js/sidebarTree.js）。帯のボタンで、ツリーをサイドバーに、ファイルマネージャーを本文に出す（#2437）
        {
            const folders = '/var/www/html/temp/smoke-files';
            const state = () => page.evaluate(() => ({
                shown: [...document.querySelectorAll('#evoSidebar > [data-sidebar-view]')].filter(el => !el.hidden).map(el => el.dataset.sidebarView).join(),
                closed: document.body.classList.contains('tree-hidden'),
                screen: new URL(location.href).searchParams.get('a') || '',
                files: !!document.querySelector('#mainPane #evoFileBrowser'),
                inPane: document.querySelectorAll('#mainPane .evo-fb-tree').length,
                selected: [...document.querySelectorAll('#fileTree .treeNodeSelected')].map(el => el.closest('.tree-node').dataset.id).join(),
                path: [...document.querySelectorAll('#mainPane .evo-fb-path .evo-fb-crumb')].slice(-1)[0]?.textContent || '',
            }));
            const pressFiles = () => page.click('#evoActivityBar [data-sidebar-show="files"]');
            const row = path => `#fileTree [data-id="${path}"] > .tree-row`;
            try {
                appExec(['sh', '-c', `mkdir -p ${folders}/a/b ${folders}/c && echo smoke > ${folders}/a/move.txt && chmod -R 777 ${folders}`]);
                await page.goto(config.manager);
                await waitForIdle(page);
                await page.evaluate(() => { localStorage.removeItem('evo.shell.fileTreeOpen'); });
                await pressFiles();
                await waitForIdle(page);
                const opened = await state();
                await pressFiles();
                const folded = await state();
                await pressFiles();
                const unfolded = await state();
                check('ファイルの区画: 帯のボタンで、サイドバーのツリーと本文のファイルマネージャーが出る。もう一度押すと閉じ、また押すと開く',
                    opened.shown === 'files' && opened.screen === '31' && opened.files && opened.inPane === 0 && opened.selected === '/' && !opened.closed
                        && folded.closed && folded.files && !unfolded.closed && unfolded.shown === 'files', JSON.stringify({ opened, folded, unfolded }));

                // ツリー → 本文、本文 → ツリー、ドロップでの移動
                await page.click(row('/temp') + ' .tree-toggle');
                // 開く動き（.treeSlide）のあいだは、下のほうの行がまだ隠れていて、押しても効かないことがある
                await page.waitForSelector(row('/temp/smoke-files'), { state: 'attached' });
                await page.waitForFunction(() => !document.querySelector('#fileTree .treeSlide'));
                await page.click(row('/temp/smoke-files') + ' .treeNode');
                await waitForIdle(page);
                const byTree = await state();
                await page.locator('.evo-fb-item[data-name="a"] button').first().click();
                await waitForIdle(page);
                const byList = await state();
                await page.dragAndDrop('.evo-fb-item[data-name="move.txt"] button', row('/temp/smoke-files/c'));
                await waitForIdle(page);
                const moved = appExec(['ls', `${folders}/c`]);
                check('ファイルの区画: ツリーと本文のフォルダーがそろい、ツリーへのドロップでファイルが移る',
                    byTree.selected === '/temp/smoke-files' && byTree.path === 'smoke-files' && byList.selected === '/temp/smoke-files/a' && byList.path === 'a' && moved === 'move.txt',
                    JSON.stringify({ byTree, byList, moved }));

                // ほかの画面へ移ってもツリーは残り、フォルダーを押すとそのフォルダーで開く
                await page.evaluate(() => EvoShell.navigate('index.php?a=71'));
                await waitForIdle(page);
                const away = await state();
                await page.click(row('/temp/smoke-files/a') + ' .treeNode');
                await waitForIdle(page);
                const back = await state();
                check('ファイルの区画: ほかの画面へ移ってもツリーは残り、フォルダーを押すとファイルマネージャーがそのフォルダーで開く',
                    away.shown === 'files' && away.screen === '71' && away.selected === '' && back.screen === '31' && back.path === 'a' && back.selected === '/temp/smoke-files/a',
                    JSON.stringify({ away, back }));

                // 開いていたフォルダーは、画面ごと読み直しても開く。帯のほかから開いたときも区画が切り替わる
                await page.click('#evoActivityBar [data-sidebar-show="resources"]');
                await page.goto(config.manager);
                await waitForIdle(page);
                const start = await state();
                await page.evaluate(() => EvoShell.navigate('index.php?a=31'));
                await waitForIdle(page);
                const other = await state();
                const kept = await page.locator(row('/temp/smoke-files/a')).isVisible();
                check('ファイルの区画: 帯のほかから開いても区画が切り替わり、前に開いていたフォルダーが開いている', start.shown === 'resources' && other.shown === 'files' && kept, JSON.stringify({ start, other, kept }));

                // 未保存の確認で取りやめたら、区画も本文も変わらない
                await page.click('#evoActivityBar [data-sidebar-show="resources"]');
                await page.evaluate(() => EvoShell.navigate('index.php?a=4'));
                await waitForIdle(page);
                await page.evaluate(() => { window.documentDirty = true; });
                const answer = accept => page.once('dialog', dialog => (accept ? dialog.accept() : dialog.dismiss()));
                answer(false);
                await pressFiles();
                await waitForIdle(page);
                const refused = await state();
                await page.evaluate(() => { window.documentDirty = false; });
                check('ファイルの区画: 未保存の確認で取りやめると、区画も本文も変わらない', refused.shown === 'resources' && refused.screen === '4', JSON.stringify(refused));

                // 狭い幅: 帯のボタンでは本文を移らず引き出しだけを開き、フォルダーを選ぶと本文が開いて引き出しが閉じる
                await page.setViewportSize({ width: 800, height: 720 });
                await pressFiles();
                await waitForIdle(page);
                const drawer = await state();
                await page.click(row('/temp') + ' .treeNode');
                await waitForIdle(page);
                const picked = await state();
                await pressFiles();
                await page.click(row('/temp/smoke-files') + ' .treeNode');
                await waitForIdle(page);
                const again = await state();
                check('ファイルの区画: 狭い幅では引き出しにツリーだけを出し、フォルダーを選ぶと本文が開いて引き出しが閉じる',
                    drawer.shown === 'files' && !drawer.closed && drawer.screen === '4' && picked.screen === '31' && picked.closed && picked.path === 'temp' && again.closed && again.path === 'smoke-files',
                    JSON.stringify({ drawer, picked, again }));
            } finally {
                appExec(['rm', '-rf', folders]);
                await page.setViewportSize({ width: 1280, height: 720 });
                await page.evaluate(() => { window.documentDirty = false; localStorage.removeItem('evo.shell.sidebarView'); localStorage.removeItem('evo.shell.fileTreeOpen'); });
            }
        }

        // 2-2k. 左の縦の帯とサイドバーの切り替え（activity_bar.php・modules.php・sidebar.js）
        {
            const moduleId = 99971;
            const modules = `${config.tablePrefix}site_modules`;
            const bar = () => page.evaluate(() => ({
                bar: document.getElementById('evoActivityBar').getClientRects().length > 0,
                shown: [...document.querySelectorAll('#evoSidebar > [data-sidebar-view]')].filter(el => !el.hidden).map(el => el.dataset.sidebarView).join(),
                pressed: [...document.querySelectorAll('#evoActivityBar [aria-pressed="true"]')].map(el => el.dataset.sidebarShow).join(),
                closed: document.body.classList.contains('tree-hidden'),
                views: [...document.querySelectorAll('#evoActivityBar [data-sidebar-show]')].map(el => el.dataset.sidebarShow).join(),
            }));
            const show = name => page.click(`#evoActivityBar [data-sidebar-show="${name}"]`);
            sql(`REPLACE INTO ${modules} (id,name,description,modulecode,disabled,properties,guid,resourcefile,icon) VALUES (${moduleId},'smoke <b>module</b>','','echo 1;',0,'','','','')`);
            try {
                await page.goto(config.manager);
                await waitForIdle(page);
                const first = await bar();
                check('縦の帯: 管理者には、リソースが出ていて、区画の切り替えが並ぶ', first.bar && first.shown === 'resources' && first.pressed === 'resources' && first.views === 'resources,search,elements,modules,files', JSON.stringify(first));

                // 開いたフォルダーとスクロールの位置は、切り替えて戻しても同じ
                await page.setViewportSize({ width: 1280, height: 200 });
                const tree = () => page.evaluate(() => ({ top: document.getElementById('treePane').scrollTop, open: document.querySelectorAll('#treeRoot [aria-expanded="true"]').length }));
                await page.evaluate(() => { document.querySelector('#treeRoot [aria-expanded="false"] .tree-toggle').click(); });
                await page.waitForFunction(() => document.querySelector('#treeRoot [aria-expanded="true"] + .tree-children .tree-node'));
                await page.waitForTimeout(400);
                await page.evaluate(() => { document.getElementById('treePane').scrollTop = 40; });
                const before = await tree();
                await show('modules');
                const modulesShown = await bar();
                const item = await page.evaluate(id => document.querySelector(`#modulePane a[href="index.php?a=112&id=${id}"]`)?.textContent.trim(), moduleId);
                await show('resources');
                const after = await tree();
                check('縦の帯: モジュールに切り替えて戻しても、ツリーの開閉とスクロールの位置が同じ', modulesShown.shown === 'modules' && modulesShown.pressed === 'modules' && item === 'smoke <b>module</b>' && before.top > 0 && before.open > 0 && JSON.stringify(before) === JSON.stringify(after), JSON.stringify({ modulesShown, item, before, after }));
                await page.setViewportSize({ width: 1280, height: 720 });

                await show('resources');
                const closed = await bar();
                await show('modules');
                const reopened = await bar();
                check('縦の帯: 出している区画のボタンで閉じ、ほかのボタンで開く', closed.closed && closed.pressed === '' && !reopened.closed && reopened.shown === 'modules', JSON.stringify({ closed, reopened }));

                // メニューの読み直しで消えた項目は区画からも消え、区画は切り替わらない。全体を読み直しても同じ区画から始まる
                sql(`UPDATE ${modules} SET disabled=1 WHERE id=${moduleId}`);
                await page.evaluate(() => EvoShell.reloadMenu());
                await page.waitForFunction(id => !document.querySelector(`#modulePane a[href$="id=${id}"]`), moduleId);
                await waitForIdle(page);
                const reloaded = await bar();
                await page.reload();
                await waitForIdle(page);
                const kept = await bar();
                check('縦の帯: 部品の読み直しでも全体の読み直しでも、選んだ区画のまま', reloaded.shown === 'modules' && reloaded.pressed === 'modules' && kept.shown === 'modules', JSON.stringify({ reloaded, kept }));

                await page.evaluate(() => { window.tree.ca = 'move'; });
                const picking = await bar();
                await page.evaluate(() => { window.tree.ca = 'open'; });
                check('縦の帯: ツリーで移動先を選び始めると、リソースに切り替わる', picking.shown === 'resources', JSON.stringify(picking));

                await page.focus('#evoActivityBar [data-sidebar-show="resources"]');
                await page.keyboard.press('ArrowDown');
                await page.keyboard.press('ArrowDown');
                await page.keyboard.press('Enter');
                const byKey = await bar();
                check('縦の帯: キーボードで切り替えられる', byKey.shown === 'elements', JSON.stringify(byKey));

                // 幅の下限は、モジュールを出していてもツリーと同じ（ツリーの上のボタンの並びが切れない幅）
                const dragMin = async () => {
                    const grip = await page.locator('#evoTreeResizer').boundingBox();
                    await page.mouse.move(grip.x + 4, 400);
                    await page.mouse.down();
                    await page.mouse.move(grip.x - 40, 400, { steps: 3 });
                    await page.mouse.move(44 + 140, 400, { steps: 3 });
                    await page.mouse.up();
                    await page.waitForTimeout(300);
                    const width = await page.evaluate(() => document.getElementById('evoSidebar').getBoundingClientRect().width);
                    await page.dblclick('#evoTreeResizer');
                    await page.waitForTimeout(300);
                    return width;
                };
                await show('modules');
                const minModules = await dragMin();
                await show('resources');
                const minTree = await dragMin();
                check('縦の帯: サイドバーの幅の下限が、どちらの区画でも同じ', minModules === minTree && minTree >= 160, JSON.stringify({ minModules, minTree }));

                // 右から左に書く言語では、帯とサイドバーが右に並び、つまみが本文との境目に重なる
                const rtl = await page.evaluate(() => {
                    document.documentElement.dir = 'rtl';
                    const box = id => document.getElementById(id).getBoundingClientRect();
                    const result = { bar: innerWidth - box('evoActivityBar').right, grip: box('evoTreeResizer').left + 4 - box('evoSidebar').left, side: box('evoSidebar').right - box('evoActivityBar').left };
                    document.documentElement.dir = 'ltr';
                    return result;
                });
                check('縦の帯: 右から左に書く言語でも、つまみが境目にある', Object.values(rtl).every(v => Math.abs(v) <= 1), JSON.stringify(rtl));

                // モジュールを出しているあいだに開いた文書は、リソースに戻すとツリーの見える所にある
                const last = await page.evaluate(() => [...document.querySelectorAll('#treeRoot > .tree-node[id^="node"]')].pop().id.slice(4));
                await show('modules');
                await page.setViewportSize({ width: 1280, height: 200 });
                await page.goto(config.manager + 'index.php?a=27&id=' + last);
                await waitForIdle(page);
                await show('resources');
                const seen = await page.evaluate(id => {
                    const pane = document.getElementById('treePane');
                    const row = document.querySelector(`#node${id} > .tree-row`).getBoundingClientRect();
                    return { top: pane.scrollTop, inside: row.bottom <= pane.getBoundingClientRect().bottom + 1 && row.top >= pane.querySelector('.tree-toolbar').getBoundingClientRect().bottom - 1 };
                }, last);
                check('縦の帯: モジュールを出しているあいだに開いた文書の行が、リソースに戻すと見える', seen.inside && seen.top > 0, JSON.stringify({ last, seen }));
                await page.setViewportSize({ width: 1280, height: 720 });
            } finally {
                sql(`DELETE FROM ${modules} WHERE id=${moduleId}`);
                await page.evaluate(() => localStorage.removeItem('evo.shell.sidebarView'));
                await page.goto(config.manager);
                await waitForIdle(page);
            }
        }

        // 2-2l. エレメントツリー（elements.php・element_nodes.php・element-tree.js）。チャンク 2 件（カテゴリーの中・なし）とカテゴリーを SQL で作る
        {
            const [catId, inCat, loose] = [99961, 99962, 99963];
            const chunks = `${config.tablePrefix}site_htmlsnippets`;
            const categories = `${config.tablePrefix}categories`;
            const keyOf = id => `#elementRoot [data-id="chunk:${id}"]`;
            const state = () => page.evaluate(() => ({
                open: [...document.querySelectorAll('#elementRoot [aria-expanded="true"]')].map(el => el.parentNode.dataset.id).join(),
                current: document.querySelector('#elementRoot [aria-current]')?.parentNode.dataset.id || '',
                selected: [...document.querySelectorAll('#elementRoot .treeNodeSelected')].map(el => el.closest('.tree-node').dataset.id).join(),
                action: new URLSearchParams(location.search).get('a'),
            }));
            sql(`REPLACE INTO ${categories} (id,category) VALUES (${catId},'smoke <i>cat</i>')`);
            sql(`REPLACE INTO ${chunks} (id,name,description,snippet,published,category) VALUES (${inCat},'smoke_el <b>in</b>','','a',1,${catId}),(${loose},'smoke_el_loose','','b',0,0)`);
            try {
                await page.goto(config.manager);
                await waitForIdle(page);
                await page.click('#evoActivityBar [data-sidebar-show="elements"]');
                await page.waitForSelector('#elementRoot [data-id="chunk"]');
                const types = await page.evaluate(() => [...document.querySelectorAll('#elementRoot > .tree-node')].map(el => el.dataset.id).join());
                await page.click('#elementRoot [data-id="chunk"] .tree-toggle');
                await page.waitForSelector(keyOf(loose));
                const drawn = await page.evaluate(([cat, inside, outside]) => {
                    const node = id => document.querySelector(`#elementRoot [data-id="chunk:${id}"]`);
                    return {
                        cat: node('c' + cat).querySelector('.tree-node-title').textContent,
                        inside: node('c' + cat).contains(node(inside)) && node(inside).querySelector('.tree-node-title').textContent,
                        outside: node(outside).parentNode.id,
                        dimmed: !!node(outside).querySelector('.unpublishedNode'),
                    };
                }, [catId, inCat, loose]);
                check('エレメントツリー: 種類を開くと、カテゴリーとその中のエレメントが並ぶ', types === 'template,tmplvar,chunk,snippet,plugin' && drawn.cat === 'smoke <i>cat</i>' && drawn.inside === 'smoke_el <b>in</b>' && drawn.outside === 'elementNodes-chunk' && drawn.dimmed, JSON.stringify({ types, drawn }));

                await page.click(`${keyOf(loose)} .treeNode`);
                await page.waitForFunction(id => new URLSearchParams(location.search).get('id') === String(id), loose);
                await waitForIdle(page);
                const opened = await state();
                check('エレメントツリー: 名前を押すと編集画面を開き、その行を選ぶ', opened.action === '78' && opened.current === `chunk:${loose}` && opened.selected === `chunk:${loose}`, JSON.stringify(opened));

                // カテゴリーを開け閉めしても、種類を閉じて取り直しても、開いている画面の行を選んだまま
                await page.click(`#elementRoot [data-id="chunk:c${catId}"] > .tree-row .treeNode`);
                const afterCategory = await state();
                await page.click('#elementRoot [data-id="chunk"] > .tree-row > .tree-toggle');
                await page.waitForTimeout(400);
                await page.click('#elementRefresh');
                await page.waitForFunction(() => !document.querySelector('#elementRoot [data-id^="chunk:"]'));
                await page.click('#elementRoot [data-id="chunk"] > .tree-row > .tree-toggle');
                await page.waitForSelector(keyOf(loose));
                const afterReopen = await state();
                await page.click(`#elementRoot [data-id="chunk:c${catId}"] > .tree-row .treeNode`);
                check('エレメントツリー: 開け閉めしても、開いている画面の行を選んだまま', [afterCategory, afterReopen].every(s => s.selected === `chunk:${loose}`) && afterCategory.open === `chunk,chunk:c${catId}`, JSON.stringify({ afterCategory, afterReopen }));

                // 保存すると、新しい名前になる
                await page.evaluate(() => {
                    const form = document.querySelector('#mainPane form[name="mutate"]');
                    form.elements.name.value = 'smoke_el_saved';
                    EvoShell.submit(form);
                });
                const renamed = await page.waitForFunction(id => document.querySelector(`#elementRoot [data-id="chunk:${id}"] .tree-node-title`)?.textContent === 'smoke_el_saved', loose, { timeout: 15000 }).then(() => true, () => false);
                await waitForIdle(page);
                check('エレメントツリー: 保存すると、行の名前も変わる', renamed, JSON.stringify(await state()));

                // 閉じたカテゴリーの中のエレメントの画面を全体の読み込みで開くと、上の行を開いて見せる
                await page.goto(config.manager + 'index.php?a=78&id=' + inCat);
                await page.waitForSelector(keyOf(inCat));
                await waitForIdle(page);
                const revealed = await state();
                check('エレメントツリー: 開いている画面のエレメントを、上の行を開いて見せる', revealed.open === `chunk,chunk:c${catId}` && revealed.current === `chunk:${inCat}`, JSON.stringify(revealed));

                // キーボード: 左で親へ移り、もう一度で閉じる
                await page.focus(`${keyOf(inCat)} > .tree-row`);
                await page.keyboard.press('ArrowLeft');
                await page.keyboard.press('ArrowLeft');
                await page.waitForTimeout(400);
                const byKeys = await state();
                await page.goto(config.manager);
                await page.waitForSelector(keyOf(loose));
                await waitForIdle(page);
                const kept = await state();
                check('エレメントツリー: キーボードで閉じられ、読み直しても開閉を覚えている', byKeys.open === 'chunk' && kept.open === 'chunk', JSON.stringify({ byKeys, kept }));
            } finally {
                sql(`DELETE FROM ${chunks} WHERE id IN (${inCat},${loose})`);
                sql(`DELETE FROM ${categories} WHERE id=${catId}`);
                await page.evaluate(() => ['evo.shell.sidebarView', 'evo.shell.elementTreeOpen'].forEach(key => localStorage.removeItem(key)));
                await page.goto(config.manager);
                await waitForIdle(page);
            }
        }

        // 2-2m. エレメントツリーの行のメニュー（複製・カテゴリーの変更・状態の切り替え・削除）。チャンク・プラグイン・カテゴリーを SQL で作る
        {
            const [catId, chunkId, pluginId] = [99964, 99965, 99966];
            const chunks = `${config.tablePrefix}site_htmlsnippets`;
            const plugins = `${config.tablePrefix}site_plugins`;
            const categories = `${config.tablePrefix}categories`;
            const row = `#elementRoot [data-id="chunk:${chunkId}"] > .tree-row`;
            const pluginRow = `#elementRoot [data-id="plugin:${pluginId}"] > .tree-row`;
            const openMenu = () => page.evaluate(() => {
                const menu = document.querySelector('.contextMenu:popover-open');
                return menu && {
                    title: menu.querySelector('.cntxMnuTitle').textContent,
                    items: [...menu.querySelectorAll('[data-menu-item]')].filter(el => el.style.display !== 'none').map(el => el.dataset.menuItem).join(),
                };
            });
            const pick = async (target, item) => {
                await page.click(`${target} .treeNode, ${target} .treeNodeSelected`, { button: 'right' });
                await page.click(`.contextMenu:popover-open [data-menu-item="${item}"]`);
                await page.waitForSelector('dialog[open]');
            };
            const accept = async () => {
                await page.click('dialog[open] .evo-dialog-ok');
                await page.waitForTimeout(200);
                await waitForIdle(page);
            };
            const chunk = () => sql(`SELECT CONCAT(published,'/',category) FROM ${chunks} WHERE id=${chunkId}`);
            sql(`REPLACE INTO ${categories} (id,category) VALUES (${catId},'smoke <i>menu</i>')`);
            sql(`REPLACE INTO ${chunks} (id,name,description,snippet,published,category) VALUES (${chunkId},'smoke_menu <b>x</b>','','a',0,0)`);
            sql(`REPLACE INTO ${plugins} (id,name,description,plugincode,disabled,category) VALUES (${pluginId},'smoke_menu_plugin','','',1,0)`);
            try {
                await page.goto(config.manager);
                await waitForIdle(page);
                await page.click('#evoActivityBar [data-sidebar-show="elements"]');
                await page.click('#elementRoot [data-id="chunk"] .tree-toggle');
                await page.waitForSelector(row);

                await page.click(`${row} .tree-node-icon`);
                const byIcon = await openMenu();
                await page.keyboard.press('Escape');
                await page.click('#elementRoot [data-id="chunk"] > .tree-row .treeNode', { button: 'right' });
                const onType = await openMenu();
                check('エレメントツリーのメニュー: エレメントの行だけに、状態に合う項目が並ぶ', byIcon?.title === 'smoke_menu <b>x</b>' && byIcon.items === 'edit,rename,duplicate,category,publish,delete' && onType === null, JSON.stringify({ byIcon, onType }));

                await page.click('#elementPane [aria-controls="evoElementMenu"]');
                await page.click('#evoElementMenu a[href="index.php?a=100"]');
                const orderShown = await page.waitForSelector('#evoShellModal form[name="sortableListForm"]', { state: 'attached', timeout: 10000 }).then(() => true, () => false);
                await page.keyboard.press('Escape');
                await page.waitForFunction(() => document.getElementById('evoShellModalOverlay').classList.contains('hidden'), null, { timeout: 5000 });
                check('エレメントツリーの「…」: プラグインの実行順の画面を、本文を移らずにモーダルで開く', orderShown && page.url() === config.manager, JSON.stringify({ orderShown, url: page.url() }));

                const before = page.url();
                await pick(row, 'publish');
                await accept();
                const published = await page.evaluate(sel => !document.querySelector(sel + ' .unpublishedNode'), row);
                check('エレメントツリーのメニュー: 公開すると、本文の画面はそのままで行が変わる', chunk() === '1/0' && published && page.url() === before, JSON.stringify({ db: chunk(), published, url: page.url() }));

                await pick(row, 'category');
                await page.selectOption('dialog[open] select', String(catId));
                await accept();
                const moved = await page.evaluate(([cat, id]) => {
                    const box = document.querySelector(`#elementRoot [data-id="chunk:c${cat}"]`);
                    return !!box && box.contains(document.querySelector(`[data-id="chunk:${id}"]`)) && box.querySelector('.tree-row').getAttribute('aria-expanded') === 'true';
                }, [catId, chunkId]);
                // カテゴリーの名前を変える。同じ名前は断る。続けて、新しいカテゴリーを作って移し、元のカテゴリーへ戻す
                const categoryRow = `#elementRoot [data-id="chunk:c${catId}"] > .tree-row`;
                const categoryNames = () => sql(`SELECT GROUP_CONCAT(category ORDER BY id SEPARATOR '|') FROM ${categories} WHERE category LIKE 'smoke%'`);
                sql(`REPLACE INTO ${categories} (id,category) VALUES (${catId + 3},'smoke taken')`);
                await page.focus(categoryRow);
                await page.keyboard.press('F2');
                await page.fill('#elementPane input.tree-rename', 'smoke taken');
                await page.keyboard.press('Enter');
                await page.waitForSelector('dialog[open].evo-dialog-alert');
                await accept();
                await page.fill('#elementPane input.tree-rename', 'smoke <i>renamed</i>');
                await page.keyboard.press('Enter');
                await page.waitForTimeout(400);
                await waitForIdle(page);
                const categoryRenamed = { db: categoryNames(), label: await page.locator(`${categoryRow} .tree-node-title`).textContent(), focused: await page.evaluate(() => document.activeElement.closest('.tree-node')?.dataset.id) };
                await page.click(`${categoryRow} .treeNode`, { button: 'right' });
                const categoryMenu = await openMenu();
                await page.keyboard.press('Escape');
                check('エレメントツリーのカテゴリー: F2 で名前を変え、同じ名前は断る。メニューは「名前を変更」だけ',
                    categoryRenamed.db === 'smoke <i>renamed</i>|smoke taken' && categoryRenamed.label === 'smoke <i>renamed</i>' && categoryRenamed.focused === `chunk:c${catId}`
                    && categoryMenu?.items === 'rename', JSON.stringify({ categoryRenamed, categoryMenu }));
                await pick(row, 'category');
                await page.fill('dialog[open] input[name="created"]', 'smoke created');
                await accept();
                const createdId = Number(sql(`SELECT id FROM ${categories} WHERE category='smoke created'`) || 0);
                const createdMove = { db: chunk(), inside: await page.locator(`#elementRoot [data-id="chunk:c${createdId}"] [data-id="chunk:${chunkId}"]`).count() };
                await pick(row, 'category');
                await page.fill('dialog[open] input[name="created"]', 'smoke <i>renamed</i>');
                await accept();
                check('エレメントツリーのカテゴリー: 「カテゴリーを変更」で名前を入力すると作って移し、同じ名前があればそこへ移す',
                    createdId > 0 && createdMove.db === `1/${createdId}` && createdMove.inside === 1 && chunk() === `1/${catId}`
                    && sql(`SELECT COUNT(*) FROM ${categories} WHERE category='smoke <i>renamed</i>'`) === '1', JSON.stringify({ createdId, createdMove, back: chunk() }));
                // ドラッグでのカテゴリーの変更。種類の行に落とすとカテゴリーが外れ、カテゴリーの行に落とすと入る。どちらも「元に戻す」で戻る
                const drag = async (from, to) => {
                    await page.evaluate(() => document.querySelectorAll('#evoNotice .evo-notice').forEach(n => n.remove()));
                    await page.hover(`${from} .treeNode, ${from} .treeNodeSelected`);
                    await page.mouse.down();
                    const box = await page.locator(to).boundingBox();
                    await page.mouse.move(box.x + 60, box.y + box.height / 2 - 2, { steps: 4 });
                    await page.mouse.move(box.x + 60, box.y + box.height / 2, { steps: 2 });
                    const seen = await page.evaluate(() => document.querySelector('#elementRoot .is-drop-into')?.closest('.tree-node').dataset.id || '');
                    await page.mouse.up();
                    await page.waitForTimeout(500);
                    await waitForIdle(page);
                    return { seen, db: chunk() };
                };
                const undoDrag = async () => {
                    await page.click('#evoNotice .evo-notice-action');
                    await page.waitForTimeout(500);
                    await waitForIdle(page);
                    return chunk();
                };
                const dragged = { out: await drag(row, '#elementRoot [data-id="chunk"] > .tree-row') };
                dragged.outUndo = await undoDrag();
                dragged.same = await drag(row, categoryRow);
                dragged.otherType = await drag(row, '#elementRoot [data-id="snippet"] > .tree-row');
                sql(`UPDATE ${chunks} SET category=0 WHERE id=${chunkId}`);
                sql(`REPLACE INTO ${chunks} (id,name,description,snippet,published,category) VALUES (${chunkId + 4},'smoke_menu_stay','','',1,${catId})`);
                await page.click('#elementRefresh');
                await page.waitForSelector(`#elementRoot > [data-id="chunk"] > .tree-children > [data-id="chunk:${chunkId}"]`);
                dragged.into = await drag(row, `#elementRoot [data-id="chunk:${chunkId + 4}"] > .tree-row`);
                dragged.intoUndo = await undoDrag();
                dragged.again = await drag(row, categoryRow);
                sql(`DELETE FROM ${chunks} WHERE id=${chunkId + 4}`);
                check('エレメントツリーのドラッグ: カテゴリーか中の行に落とすと入り、種類の行に落とすと外れ、「元に戻す」で戻る',
                    dragged.out.seen === 'chunk' && dragged.out.db === '1/0' && dragged.outUndo === `1/${catId}`
                    && dragged.into.seen === `chunk:c${catId}` && dragged.into.db === `1/${catId}` && dragged.intoUndo === '1/0'
                    && dragged.again.db === `1/${catId}`, JSON.stringify(dragged));
                check('エレメントツリーのドラッグ: 今のカテゴリーとほかの種類には落とせない',
                    [dragged.same, dragged.otherType].every(result => result.seen === '' && result.db === `1/${catId}`), JSON.stringify(dragged));
                check('エレメントツリーのメニュー: カテゴリーを変えると、移した先を開いて見せる', chunk() === `1/${catId}` && moved, JSON.stringify({ db: chunk(), moved }));

                await pick(row, 'duplicate');
                await accept();
                const copyId = sql(`SELECT id FROM ${chunks} WHERE id<>${chunkId} AND name LIKE '%smoke_menu%'`);
                const copyShown = await page.locator(`#elementRoot [data-id="chunk:${copyId}"] > .tree-row`).isVisible();
                check('エレメントツリーのメニュー: 複製すると、できた行を見せる', /^\d+$/.test(copyId) && copyShown && page.url() === before, JSON.stringify({ copyId, copyShown }));

                // 編集画面に保存していない変更があるあいだは、状態を変えない
                await page.click(`${row} .treeNode`);
                await page.waitForFunction(id => new URLSearchParams(location.search).get('id') === String(id), chunkId);
                await waitForIdle(page);
                await page.fill('#mainPane form[name="mutate"] [name="name"]', 'typing');
                await pick(row, 'unpublish');
                const warned = await page.locator('dialog[open].evo-dialog-alert').count();
                await page.click('dialog[open] .evo-dialog-ok');
                const typed = await page.inputValue('#mainPane form[name="mutate"] [name="name"]');
                check('エレメントツリーのメニュー: 編集中のエレメントの状態は変えず、入力を残す', warned === 1 && typed === 'typing' && chunk() === `1/${catId}`, JSON.stringify({ warned, typed, db: chunk() }));
                await page.evaluate(() => { window.documentDirty = false; });

                // 応答を待つあいだに別の画面へ移っても、その画面を捨てない
                await page.route(/a=144/, async route => {
                    await new Promise(resolve => setTimeout(resolve, 700));
                    await route.continue();
                });
                await page.route(/a=78.*id=|id=.*a=78/, async route => {
                    await new Promise(resolve => setTimeout(resolve, 1200));
                    await route.continue();
                });
                await pick(row, 'unpublish');
                await page.click('dialog[open] .evo-dialog-ok');
                await page.click(`#elementRoot [data-id="chunk:${copyId}"] .treeNode`);
                await page.waitForTimeout(2200);
                await waitForIdle(page);
                await page.unroute(/a=144/);
                await page.unroute(/a=78.*id=|id=.*a=78/);
                const landed = await page.evaluate(() => document.querySelector('#mainPane form[name="mutate"]').elements.id.value);
                check('エレメントツリーのメニュー: 応答を待つあいだに開いた画面を残す', landed === copyId && chunk() === `0/${catId}`, JSON.stringify({ landed, copyId, db: chunk() }));

                // 保存のエラーで差し戻された入力を重ねた編集画面では、documentDirty が true
                await page.evaluate(() => {
                    window.smokeOldPage = true;
                    const form = document.querySelector('#mainPane form[name="mutate"]');
                    form.elements.name.value = 'smoke_menu <b>x</b>';
                    EvoShell.submit(form);
                });
                await page.waitForFunction(() => !window.smokeOldPage && !!document.querySelector('#mainPane form[name="mutate"]'));
                await waitForIdle(page);
                const returned = await page.evaluate(() => ({ dirty: window.documentDirty, name: document.querySelector('#mainPane form[name="mutate"]').elements.name.value }));
                check('エレメントの編集: 保存のエラーで差し戻された入力があると、documentDirty が true になる', returned.dirty === true && returned.name === 'smoke_menu <b>x</b>', JSON.stringify(returned));
                await page.evaluate(() => { window.documentDirty = false; });

                // できない操作は理由を出し、閉じると行へフォーカスが戻る
                sql(`REPLACE INTO ${plugins} (id,name,description,plugincode,disabled,category) VALUES (${pluginId + 1},'smoke_menu_plugin','','',0,0)`);
                await page.click('#elementRoot [data-id="plugin"] .tree-toggle');
                await page.waitForSelector(pluginRow);
                await pick(pluginRow, 'enable');
                await accept();
                const refused = await page.locator('dialog[open].evo-dialog-alert').count();
                await accept();
                const focused = await page.evaluate(() => document.activeElement.closest('.tree-node')?.dataset.id);
                const still = sql(`SELECT disabled FROM ${plugins} WHERE id=${pluginId}`);
                check('エレメントツリーのメニュー: できない操作は何も変えず、閉じると行へ戻る', refused === 1 && still === '1' && focused === `plugin:${pluginId}`, JSON.stringify({ refused, still, focused }));
                sql(`DELETE FROM ${plugins} WHERE id=${pluginId + 1}`);

                // 削除は本文の画面を移らず、知らせの「元に戻す」で戻る。開いている編集画面のエレメントを消すと、一覧へ移る
                const trash = `${config.tablePrefix}element_trash`;
                const alive = () => sql(`SELECT COUNT(*) FROM ${chunks} WHERE id=${chunkId}`);
                const undo = async () => {
                    await page.click('#evoNotice .evo-notice-action');
                    await page.waitForSelector(row);
                    await waitForIdle(page);
                };
                await page.click(`${row} .treeNode, ${row} .treeNodeSelected`);
                await page.waitForFunction(id => new URLSearchParams(location.search).get('id') === String(id), chunkId);
                await waitForIdle(page);
                await pick(row, 'delete');
                await accept();
                await page.waitForSelector(row, { state: 'detached' });
                const removed = { db: alive(), action: new URL(page.url()).searchParams.get('a') };
                await undo();
                check('エレメントツリーのメニュー: 編集中でないエレメントを削除すると一覧へ移り、「元に戻す」で戻る', removed.db === '0' && removed.action === '140' && alive() === '1' && new URL(page.url()).searchParams.get('a') === '140', JSON.stringify(removed));
                sql(`DELETE FROM ${trash} WHERE type='chunk' AND element_id=${chunkId}`);

                // プラグインの切り替えは、画面ごと読み直してから知らせる
                await pick(pluginRow, 'enable');
                await page.evaluate(() => { window.smokeOldPage = true; });
                await page.click('dialog[open] .evo-dialog-ok');
                await page.waitForFunction(() => !window.smokeOldPage && !!document.querySelector('#evoNotice > *'), null, { timeout: 15000 }).catch(() => {});
                await waitForIdle(page);
                const disabled = sql(`SELECT disabled FROM ${plugins} WHERE id=${pluginId}`);
                const reloaded = await page.evaluate(sel => ({ page: !window.smokeOldPage, dimmed: !!document.querySelector(sel + ' .unpublishedNode') }), pluginRow);
                check('エレメントツリーのメニュー: プラグインを有効にすると、読み直した画面で知らせる', disabled === '0' && reloaded.page && !reloaded.dimmed, JSON.stringify({ disabled, reloaded }));

                // 応答を待つあいだに移ったら、移った先を読み直す
                await page.route(/a=144/, async route => {
                    await new Promise(resolve => setTimeout(resolve, 500));
                    await route.continue();
                });
                await page.route(/a=78/, async route => {
                    await new Promise(resolve => setTimeout(resolve, 1500));
                    await route.continue();
                });
                await pick(pluginRow, 'disable');
                await page.evaluate(() => { window.smokeOldPage = true; });
                await page.click('dialog[open] .evo-dialog-ok');
                await page.click(`${row} .treeNode, ${row} .treeNodeSelected`);
                await page.waitForFunction(() => !window.smokeOldPage && !!document.querySelector('#evoNotice > *'), null, { timeout: 15000 }).catch(() => {});
                await waitForIdle(page);
                await page.unroute(/a=144/);
                await page.unroute(/a=78/);
                const moving = await page.evaluate(() => ({ page: !window.smokeOldPage, id: new URLSearchParams(location.search).get('id'), notice: document.querySelectorAll('#evoNotice > *').length }));
                check('エレメントツリーのメニュー: 移っている途中でプラグインを切り替えると、移った先を読み直して知らせる', moving.page && moving.id === String(chunkId) && moving.notice === 1, JSON.stringify(moving));

                // プラグインの削除と「元に戻す」は、画面ごと読み直してから知らせる。「元に戻す」は読み直したあとも使える
                const reloadBy = async selector => {
                    await page.evaluate(() => { window.smokeOldPage = true; });
                    await page.click(selector);
                    await page.waitForFunction(() => !window.smokeOldPage && !!document.querySelector('#evoNotice > *'), null, { timeout: 15000 }).catch(() => {});
                    await waitForIdle(page);
                    return sql(`SELECT COUNT(*) FROM ${plugins} WHERE id=${pluginId}`);
                };
                await pick(pluginRow, 'delete');
                const deleted = await reloadBy('dialog[open] .evo-dialog-ok');
                const restored = await reloadBy('#evoNotice .evo-notice-action');
                check('エレメントツリーのメニュー: プラグインは削除しても「元に戻す」で戻せる', deleted === '0' && restored === '1' && await page.locator(pluginRow).isVisible(), JSON.stringify({ deleted, restored }));
                sql(`DELETE FROM ${trash} WHERE type='plugin' AND element_id=${pluginId}`);
            } finally {
                sql(`DELETE FROM ${chunks} WHERE id=${chunkId} OR name LIKE '%smoke_menu%'`);
                sql(`DELETE FROM ${plugins} WHERE id IN (${pluginId},${pluginId + 1})`);
                sql(`DELETE FROM ${categories} WHERE id IN (${catId},${catId + 3}) OR category='smoke created'`);
                await page.evaluate(() => {
                    window.documentDirty = false;
                    ['evo.shell.sidebarView', 'evo.shell.elementTreeOpen'].forEach(key => localStorage.removeItem(key));
                });
                await page.goto(config.manager);
                await waitForIdle(page);
            }
        }

        // 2-2m2. エレメントツリーでの名前の変更。チャンク 2 件（片方がもう片方を呼び出す）と、スニペットを SQL で作る
        {
            const [chunkId, callerId, snippetId] = [99967, 99968, 99969];
            const chunks = `${config.tablePrefix}site_htmlsnippets`;
            const snippets = `${config.tablePrefix}site_snippets`;
            const row = key => `#elementRoot [data-id="${key}"] > .tree-row`;
            const input = '#elementPane input.tree-rename';
            const names = () => sql(`SELECT GROUP_CONCAT(name ORDER BY id) FROM ${chunks} WHERE id IN (${chunkId},${callerId})`);
            const caller = () => sql(`SELECT snippet FROM ${chunks} WHERE id=${callerId}`);
            const label = key => page.locator(`${row(key)} .tree-node-title`).textContent();
            const fieldValue = name => page.inputValue(`#mainPane form[name="mutate"] [name="${name}"]`);
            const settle = async () => {
                await page.waitForTimeout(400);
                await waitForIdle(page);
            };
            sql(`REPLACE INTO ${chunks} (id,name,description,snippet,published,category) VALUES (${chunkId},'smoke_rename_a','','a',1,0),(${callerId},'smoke_rename_b','','{{smoke_rename_a}}/{{smoke_rename_a:nl2br}}/{{smoke_rename_ab}}',1,0)`);
            sql(`REPLACE INTO ${snippets} (id,name,description,snippet,category) VALUES (${snippetId},'smoke_rename_s','','return 1;',0)`);
            try {
                await page.goto(config.manager);
                await waitForIdle(page);
                await page.click('#evoActivityBar [data-sidebar-show="elements"]');
                await page.click('#elementRoot [data-id="chunk"] .tree-toggle');
                await page.click(`${row(`chunk:${callerId}`)} .treeNode`);
                await page.waitForFunction(id => new URLSearchParams(location.search).get('id') === String(id), callerId);
                await waitForIdle(page);

                // F2 で始め、Enter で保存する。本文に開いている、呼び出しのある画面も新しくなる
                await page.focus(row(`chunk:${chunkId}`));
                await page.keyboard.press('F2');
                await page.waitForSelector(input);
                const initial = await page.inputValue(input);
                await page.fill(input, 'smoke_rename_c');
                await page.keyboard.press('Enter');
                await settle();
                const renamed = { db: names(), caller: caller(), label: await label(`chunk:${chunkId}`), pane: await fieldValue('post'), focused: await page.evaluate(() => document.activeElement.closest('.tree-node')?.dataset.id) };
                const tags = '{{smoke_rename_c}}/{{smoke_rename_c:nl2br}}/{{smoke_rename_ab}}';
                check('エレメントツリーの名前の変更: F2 で変えると、呼び出しのタグと、開いている本文の画面も新しくなる', initial === 'smoke_rename_a' && renamed.db === 'smoke_rename_c,smoke_rename_b' && renamed.caller === tags && renamed.label === 'smoke_rename_c' && renamed.pane === tags && renamed.focused === `chunk:${chunkId}`, JSON.stringify({ initial, renamed }));

                // 同じ名前があれば理由を出して入力欄に戻り、Esc で取りやめる
                await page.keyboard.press('F2');
                await page.waitForSelector(input);
                await page.fill(input, 'smoke_rename_b');
                await page.keyboard.press('Enter');
                await page.waitForSelector('dialog[open].evo-dialog-alert');
                await page.click('dialog[open] .evo-dialog-ok');
                await page.waitForTimeout(200);
                const back = await page.evaluate(sel => document.activeElement === document.querySelector(sel), input);
                await page.keyboard.press('Escape');
                check('エレメントツリーの名前の変更: 同じ名前は断って入力欄へ戻り、Esc で取りやめる', back && await page.locator(input).count() === 0 && names() === 'smoke_rename_c,smoke_rename_b' && await label(`chunk:${chunkId}`) === 'smoke_rename_c', JSON.stringify({ back, db: names() }));

                // 選んでいる行をクリックして始め、別の行を押して確定する。移った先の画面も書き換えたあとの中身になる
                await page.click(`${row(`chunk:${chunkId}`)} .treeNode`);
                await page.waitForFunction(id => new URLSearchParams(location.search).get('id') === String(id), chunkId);
                await waitForIdle(page);
                await page.click(`${row(`chunk:${chunkId}`)} .treeNodeSelected`);
                await page.waitForSelector(input);
                await page.fill(input, 'smoke_rename_d');
                await page.click(`${row(`chunk:${callerId}`)} .treeNode`);
                await page.waitForFunction(id => new URLSearchParams(location.search).get('id') === String(id), callerId);
                await settle();
                const moved = { db: names(), pane: await fieldValue('post') };
                check('エレメントツリーの名前の変更: 別の行を押して確定しても、移った先の画面は書き換えたあとの中身になる', moved.db === 'smoke_rename_d,smoke_rename_b' && moved.pane.startsWith('{{smoke_rename_d}}/'), JSON.stringify(moved));

                // 本文の欄を押して確定したときは、終わるまで本文に入力できず、書き換えたあとの中身になる
                await page.route(/a=148/, async route => {
                    await new Promise(resolve => setTimeout(resolve, 700));
                    await route.continue();
                });
                await page.focus(row(`chunk:${chunkId}`));
                await page.keyboard.press('F2');
                await page.waitForSelector(input);
                await page.fill(input, 'smoke_rename_e');
                await page.click('#mainPane form[name="mutate"] [name="name"]');
                await page.waitForTimeout(100);
                await page.keyboard.type('zz');
                const locked = await page.evaluate(() => document.getElementById('mainPane').inert);
                await page.waitForTimeout(900);
                await settle();
                await page.unroute(/a=148/);
                const held = { db: names(), name: await fieldValue('name'), pane: await fieldValue('post'), inert: await page.evaluate(() => document.getElementById('mainPane').inert) };
                check('エレメントツリーの名前の変更: 応答を待つあいだは本文に入力できず、終わると書き換えたあとの中身になる', locked && !held.inert && held.db === 'smoke_rename_e,smoke_rename_b' && held.name === 'smoke_rename_b' && held.pane.startsWith('{{smoke_rename_e}}/'), JSON.stringify({ locked, held }));

                // 書きかけの画面があるあいだは始めない
                await page.fill('#mainPane form[name="mutate"] [name="name"]', 'typing');
                await page.focus(row(`chunk:${chunkId}`));
                await page.keyboard.press('F2');
                await page.waitForSelector('dialog[open].evo-dialog-alert');
                await page.click('dialog[open] .evo-dialog-ok');
                const kept = { typed: await fieldValue('name'), inputs: await page.locator(input).count() };
                check('エレメントツリーの名前の変更: 書きかけの画面があるあいだは始めず、入力を残す', kept.typed === 'typing' && kept.inputs === 0, JSON.stringify(kept));
                await page.evaluate(() => { window.documentDirty = false; });

                // スニペットは、呼び出しが書き換わらないことを知らせる
                await page.click('#elementRoot [data-id="snippet"] .tree-toggle');
                await page.click(`${row(`snippet:${snippetId}`)} .treeNode`, { button: 'right' });
                await page.click('.contextMenu:popover-open [data-menu-item="rename"]');
                await page.waitForSelector(input);
                await page.fill(input, 'smoke_rename_t');
                await page.keyboard.press('Enter');
                await settle();
                const notice = await page.locator('#evoNotice').textContent();
                const snippet = sql(`SELECT name FROM ${snippets} WHERE id=${snippetId}`);
                check('エレメントツリーの名前の変更: メニューからスニペットの名前を変えると、呼び出しが残ることを知らせる', snippet === 'smoke_rename_t' && notice.includes('[[smoke_rename_s]]'), JSON.stringify({ snippet, notice }));
            } finally {
                sql(`DELETE FROM ${chunks} WHERE id IN (${chunkId},${callerId})`);
                sql(`DELETE FROM ${snippets} WHERE id=${snippetId}`);
                await page.evaluate(() => {
                    window.documentDirty = false;
                    ['evo.shell.sidebarView', 'evo.shell.elementTreeOpen'].forEach(key => localStorage.removeItem(key));
                });
                await page.goto(config.manager);
                await waitForIdle(page);
            }
        }

        // 2-2m2d. ダッシュボードのカード（dashboard.class.php）。ほかの人が編集したリソースと、差し替えたテンプレートを SQL で作る
        {
            const [docId, chunkId, otherUser] = [99971, 99973, 99970];
            const docs = `${config.tablePrefix}site_content`;
            const chunks = `${config.tablePrefix}site_htmlsnippets`;
            const online = `${config.tablePrefix}active_users`;
            const settings = `${config.tablePrefix}system_settings`;
            const title = 'smokedash [[nosuch]] [+dashboard.account+] <b>';
            const now = Math.floor(Date.now() / 1000);
            const open = async () => {
                await page.goto(config.manager + 'index.php?a=2');
                await waitForIdle(page);
                return page.evaluate(() => ({
                    cards: [...document.querySelectorAll('[data-dashboard-card]')].map(el => el.dataset.dashboardCard),
                    buttons: document.querySelectorAll('#mainPane .dashboard-button').length,
                    tabs: document.querySelectorAll('#mainPane .tab-page').length,
                }));
            };
            sql(`REPLACE INTO ${docs} (id,type,contentType,pagetitle,longtitle,alias,parent,published,deleted,content,editedby,editedon) VALUES (${docId},'document','text/html','${title}','','smokedash',0,1,0,'',${otherUser},${now})`);
            sql(`REPLACE INTO ${online} (internalKey,username,lasthit,id,action,ip) VALUES (${otherUser},'smokedash',${now},0,'2','')`);
            try {
                const withOthers = await open();
                await page.check('input[name="dashboardRecent"][value="everyone"]');
                const everyone = await page.locator('[data-panel="everyone"]').innerText();
                check('ダッシュボード: カードが並び、ほかの人の編集に切り替えられる。題名はタグとして解析しない', ['welcome', 'recent', 'online', 'account'].every(name => withOthers.cards.includes(name))
                    && withOthers.tabs === 0 && everyone.includes(title), JSON.stringify({ withOthers, everyone }));
                // ほかの検査でログインした利用者も、時間がたったことにする
                sql(`UPDATE ${online} SET lasthit=lasthit-3600 WHERE username!='${config.adminUser}'`);
                const alone = await open();
                check('ダッシュボード: ほかに使っている人がいなければ、オンラインのカードを出さない', !alone.cards.includes('online') && alone.cards.includes('recent'), JSON.stringify(alone));

                sql(`REPLACE INTO ${chunks} (id,name,description,snippet,published,category) VALUES (${chunkId},'smokedash','','<script>var tpPane={addTabPage(){}}</script>[+dashboard.account+][+iconSearch+][+tabYourInfo+]',1,0)`);
                sql(`REPLACE INTO ${settings} VALUES ('manager_welcome_tpl','smokedash')`);
                await refreshCache(page);
                const replaced = await open();
                check('ダッシュボード: 差し替えたテンプレートで、前からのプレースホルダと 1 枚のカードを使える', replaced.cards.join() === 'account' && replaced.buttons === 1 && replaced.tabs === 1, JSON.stringify(replaced));
            } finally {
                sql(`DELETE FROM ${docs} WHERE id=${docId}`);
                sql(`DELETE FROM ${online} WHERE internalKey=${otherUser}`);
                sql(`DELETE FROM ${chunks} WHERE id=${chunkId}`);
                sql(`DELETE FROM ${settings} WHERE setting_name='manager_welcome_tpl'`);
                await refreshCache(page);
            }
        }

        // 2-2m2e. ダッシュボードの集計のカード。30 日前までの保存と、公開の予定を SQL で作る
        {
            const [folder, first] = [99974, 99975];
            const docs = `${config.tablePrefix}site_content`;
            const logs = `${config.tablePrefix}manager_log`;
            const now = Math.floor(Date.now() / 1000);
            const me = sql(`SELECT id FROM ${config.tablePrefix}manager_users WHERE username='${config.adminUser}'`).trim();
            const open = async () => {
                await page.goto(config.manager + 'index.php?a=2');
                await waitForIdle(page);
                return page.evaluate(() => {
                    const text = name => (document.querySelector(`[data-dashboard-card="${name}"]`) || {}).innerText || '';
                    return {
                        legend: [...document.querySelectorAll('[data-dashboard-card="status"] .dashboard-list__note')].map(el => Number(el.textContent.replace(/,/g, ''))),
                        rings: document.querySelectorAll('[data-dashboard-card="status"] circle').length,
                        bars: document.querySelectorAll('[data-dashboard-card="trend"] .chart-bar').length,
                        days: [...document.querySelectorAll('[data-dashboard-card="trend"] tbody td')].map(el => Number(el.textContent)),
                        schedule: text('schedule'),
                        folders: text('folders'),
                        operations: text('operations'),
                        failed: document.querySelectorAll('.dashboard-card .fail').length,
                    };
                });
            };
            const row = (id, title, parent, published, deleted, unpubDate) => `(${id},'document','text/html','${title}','','smokestat${id}',${parent},${id === folder ? 1 : 0},${published},${deleted},'',${unpubDate})`;
            try {
                const before = await open();
                sql(`REPLACE INTO ${docs} (id,type,contentType,pagetitle,longtitle,alias,parent,isfolder,published,deleted,content,unpub_date) VALUES `
                    + [row(folder, 'smokestat folder', 0, 1, 0, 0), row(first, 'smokestat ends', folder, 1, 0, now + 3600), row(first + 1, 'smokestat hidden', folder, 0, 0, now + 1800), row(first + 2, 'smokestat trash', folder, 1, 1, 0)].join(','));
                sql(`INSERT INTO ${logs} (timestamp,internalKey,username,action,itemid,itemname,message) VALUES `
                    + [...Array(300)].map((_, i) => `(${now - 86400 * (i < 299 ? 10 : 29)},${me},'smokestat',5,'${first}','-','smokestat')`).concat(`(${now},${me},'smokestat',61,'${first}','-','smokestat')`).join(','));
                // 公開日が公開終了日より後の予定は、反映されない
                sql(`UPDATE ${docs} SET pub_date=${now + 3000} WHERE id=${first + 1}`);
                const after = await open();
                check('ダッシュボード: 公開・非公開・ゴミ箱の件数が、増やした分だけ増える', after.failed === 0 && after.rings === 3
                    && [2, 1, 1].every((added, i) => after.legend[i] === before.legend[i] + added), JSON.stringify({ before, after }));
                check('ダッシュボード: 更新の推移は 30 日分で、10 日前の保存が棒と表に出る', after.bars === 30 && after.days.length === 30 && after.days[0] >= 1 && after.days[19] >= 299, JSON.stringify(after));
                check('ダッシュボード: 公開の予定・よく使うフォルダー・最近の管理操作に出る', after.schedule.includes('smokestat ends') && !after.schedule.includes('smokestat hidden') && after.folders.includes('smokestat folder') && after.operations.includes('smokestat ends'), JSON.stringify(after));
            } finally {
                sql(`DELETE FROM ${docs} WHERE id BETWEEN ${folder} AND ${first + 2}`);
                sql(`DELETE FROM ${logs} WHERE message='smokestat'`);
            }
        }

        // 2-2m2f. ダッシュボードに出すカードを選ぶ・隠す、プラグインからカードを足す
        {
            const pluginId = 99976;
            const tables = ['site_plugins', 'site_plugin_events', 'user_settings'].map(name => config.tablePrefix + name);
            const [plugins, events, userSettings] = tables;
            const code = `$dashboard->add('smokecard', ['title' => 'smoke <b>card</b>', 'body' => function () { return '<p>smoke body [[nosuch]]</p>'; }]);`
                + ` $dashboard->add('smokebroken', ['title' => 'smoke broken', 'body' => function () { throw new Exception('smoke dashboard'); }]);`;
            const cards = () => page.evaluate(() => [...document.querySelectorAll('[data-dashboard-card]')].map(el => el.dataset.dashboardCard));
            const saved = () => sql(`SELECT setting_value FROM ${userSettings} WHERE setting_name='dashboard_hidden'`).trim();
            const reloaded = action => Promise.all([page.waitForResponse(r => /[?&]a=2(&|$)/.test(r.url()) && r.status() === 200), action()]).then(() => waitForIdle(page));
            sql(`REPLACE INTO ${plugins} (id,name,description,plugincode,disabled) VALUES (${pluginId},'smokecard','',UNHEX('${Buffer.from(code).toString('hex')}'),0)`);
            sql(`REPLACE INTO ${events} (pluginid,evtid,priority) VALUES (${pluginId},201,0)`);
            await refreshCache(page);
            try {
                await page.goto(config.manager + 'index.php?a=2');
                await waitForIdle(page);
                const before = await cards();
                const text = await page.locator('[data-dashboard-card="smokecard"]').innerText();
                const broken = await page.locator('[data-dashboard-card="smokebroken"] .fail').count();
                check('ダッシュボード: プラグインが足したカードが出て、1 枚が失敗してもほかは出る', text.includes('smoke <b>card</b>') && text.includes('[[nosuch]]')
                    && broken === 1 && before.includes('account'), JSON.stringify({ before, text, broken }));

                await reloaded(() => page.click('.dashboard-card__close button'));
                const closed = await cards();
                await page.click('.dashboard-options summary');
                const fixed = await page.locator('.dashboard-options [value="attention"]').count();
                await page.uncheck('.dashboard-options [name="shown[]"][value="smokecard"]');
                await reloaded(() => page.click('.dashboard-options button'));
                const hidden = await cards();
                check('ダッシュボード: × と「表示設定」で隠したカードが出ず、ほかは残る', before.includes('welcome') && !closed.includes('welcome') && closed.includes('shortcuts') && !hidden.includes('welcome') && !hidden.includes('smokecard')
                    && hidden.includes('account') && saved() === 'welcome,smokecard' && fixed === 0, JSON.stringify({ closed, hidden, saved: saved(), fixed }));

                await page.click('.dashboard-options summary');
                await page.check('.dashboard-options [name="shown[]"][value="welcome"]');
                await page.check('.dashboard-options [name="shown[]"][value="smokecard"]');
                await reloaded(() => page.click('.dashboard-options button'));
                check('ダッシュボード: 隠したカードを戻すと、個人の設定も残らない', JSON.stringify(await cards()) === JSON.stringify(before) && saved() === '', JSON.stringify({ after: await cards(), saved: saved() }));
            } finally {
                sql(`DELETE FROM ${plugins} WHERE id=${pluginId}`);
                sql(`DELETE FROM ${events} WHERE pluginid=${pluginId}`);
                sql(`DELETE FROM ${userSettings} WHERE setting_name='dashboard_hidden'`);
                await refreshCache(page);
            }
        }

        // 2-2m2g. 新しいバージョンの知らせ。× で閉じた行は次のバージョンまで出ない。設定の権限が無ければ出ず、確認もできない
        {
            const userId = 99983;
            const [users, attributes, userSettings] = ['manager_users', 'user_attributes', 'user_settings'].map(name => config.tablePrefix + name);
            const dropUser = () => sql(`DELETE FROM ${users} WHERE id=${userId}; DELETE FROM ${attributes} WHERE internalKey=${userId}`);
            const card = target => target.locator('[data-dashboard-card="update"]');
            const text = async () => (await card(page).count()) ? card(page).innerText() : '';
            const closed = () => sql(`SELECT setting_value FROM ${userSettings} WHERE setting_name='dashboard_update_closed'`);
            const open = async target => {
                await target.goto(config.manager + 'index.php?a=2');
                await waitForIdle(target);
            };
            const post = async (target, action = 310) => {
                const token = await target.locator('meta[name="csrf-token"]').getAttribute('content');
                return target.request.post(config.manager + 'index.php?a=' + action, { form: { csrf_token: token } });
            };
            dropUser();
            sql(`INSERT INTO ${users} (id, username, password) VALUES (${userId}, 'smoke-update', '${passwordHash(config.adminPassword)}');
                INSERT INTO ${attributes} (internalKey, fullname, role, email) VALUES (${userId}, 'smoke update', 3, 'smoke-update@example.com')`);
            try {
                updateRecord(['release-1.4.99', 'release-1.99.0']);
                await open(page);
                const shown = await text();
                const links = await card(page).locator('a[target="_blank"]').count();
                const response = await post(page);
                const answer = response.ok() ? await response.json() : {};
                const got = (await page.request.get(config.manager + 'index.php?a=310')).status();
                const updateLinks = await card(page).locator('a[href="index.php?a=311"]').count();
                await page.goto(config.manager + 'index.php?a=311');
                await waitForIdle(page);
                const runButtons = await page.locator('[data-check-run]').count();
                check('システムアップデート: 同じ系列の知らせから開け、始めるボタンがある', updateLinks === 1 && runButtons === 1, JSON.stringify({ updateLinks, runButtons }));
                await open(page);
                check('ダッシュボード: 新しいバージョンの知らせが、同じ系列と別の系列の 2 行で出る', shown.includes('1.4.99') && shown.includes('1.99.0') && links === 4
                    && answer.state === 'fresh' && answer.html.includes('1.4.99') && got === 405, JSON.stringify({ shown, links, answer, got }));

                await Promise.all([
                    page.waitForResponse(r => /[?&]a=2(&|$)/.test(r.url()) && r.status() === 200),
                    card(page).locator('button[aria-label*="1.4.99"]').click(),
                ]);
                await waitForIdle(page);
                const rest = await text();
                await open(page);
                const reopened = await text();
                updateRecord(['release-1.4.100', 'release-1.99.0']);
                await open(page);
                const next = await text();
                check('ダッシュボード: × で閉じた知らせの行だけが、次のバージョンまで出ない', !rest.includes('1.4.99') && rest.includes('1.99.0') && !reopened.includes('1.4.99')
                    && closed() === 'release-1.4.99' && next.includes('1.4.100'), JSON.stringify({ rest, reopened, next, closed: closed() }));

                const other = await login(browser, 'smoke-update', config.adminPassword);
                await open(other);
                const otherCards = await card(other).count();
                const denied = (await post(other)).status();
                const updateDenied = (await post(other, 312)).status();
                await other.context().close();
                check('ダッシュボード: 設定の権限が無い利用者には知らせを出さず、確認も断る', otherCards === 0 && denied === 403 && updateDenied === 403, JSON.stringify({ otherCards, denied, updateDenied }));
            } finally {
                updateRecord([]);
                sql(`DELETE FROM ${userSettings} WHERE setting_name='dashboard_update_closed'`);
                dropUser();
                await refreshCache(page);
            }
        }

        // 2-2m3. コマンドパレット（palette.php・command-palette.js）。リソース・チャンクを SQL で作る
        {
            const [docId, trashedId, chunkId] = [99971, 99972, 99973];
            const docs = `${config.tablePrefix}site_content`;
            const chunks = `${config.tablePrefix}site_htmlsnippets`;
            const field = '#evoCommandPalette .command-palette__input';
            const state = () => page.evaluate(() => ({
                open: document.getElementById('evoCommandPalette').open,
                message: document.querySelector('.command-palette__message').textContent,
                items: [...document.querySelectorAll('.command-palette__item')].map(el => `${new URL(el.href).search}|${el.querySelector('.command-palette__name').textContent}`),
                active: document.querySelector('.command-palette__item[aria-selected="true"]')?.id || '',
                described: document.querySelector('.command-palette__input').getAttribute('aria-activedescendant') || '',
            }));
            // 結果を描くと必ず文言が入るので、入力と同時に空にして、描かれるまで待つ（前の入力の応答は、入力した後には描かれない）
            const search = async text => {
                await page.evaluate(value => {
                    const input = document.querySelector('.command-palette__input');
                    input.value = value;
                    input.dispatchEvent(new Event('input', { bubbles: true }));
                    document.querySelector('.command-palette__message').textContent = '';
                }, text);
                await page.waitForFunction(() => document.querySelector('.command-palette__message').textContent !== '', null, { timeout: 15000 });
                return state();
            };
            const param = name => page.evaluate(key => new URLSearchParams(location.search).get(key), name);
            sql(`REPLACE INTO ${docs} (id,type,contentType,pagetitle,longtitle,alias,parent,published,deleted,content) VALUES (${docId},'document','text/html','smokepal <b>doc</b>','','smokepal-alias',0,1,0,''),(${trashedId},'document','text/html','smokepal trashed','','',0,1,1,'')`);
            sql(`REPLACE INTO ${chunks} (id,name,description,snippet,published,category) VALUES (${chunkId},'smokepal','','smokepal_body',1,0)`);
            try {
                await page.goto(config.manager);
                await waitForIdle(page);
                await page.evaluate(() => Object.keys(localStorage).filter(key => key.startsWith('evo.shell.recentScreens')).forEach(key => localStorage.removeItem(key)));
                await page.keyboard.press('Control+k');
                await page.waitForFunction(() => document.querySelector('.command-palette__message')?.textContent !== '');
                const empty = await state();
                const found = await search('smokepal');
                check('コマンドパレット: Ctrl+K で開き、名前の近い順に、ゴミ箱の外のものだけを出す', empty.open && empty.items.length === 0
                    && found.items.join() === `?id=${chunkId}&a=78|smokepal,?a=27&id=${docId}|smokepal <b>doc</b>` && found.active === 'commandPaletteItem0' && found.described === found.active, JSON.stringify({ empty, found }));
                const none = await search('smokepal_body');
                const byId = await search(String(docId));
                check('コマンドパレット: 本文は探さず、ID では探せる', none.items.length === 0 && none.message !== '' && byId.items[0]?.startsWith(`?a=27&id=${docId}|`), JSON.stringify({ none, byId }));

                const byWord = await search('file');
                const byKey = await search('login_history');
                const backup = await search('backup');
                check('コマンドパレット: 画面は、日本語の表示でも、言語ファイルのキーで探せる', byWord.items.some(item => item.startsWith('?a=31|')) && byKey.items[0]?.startsWith('?a=136|') && backup.items.some(item => item.startsWith('?a=93|')), JSON.stringify({ byWord, byKey, backup }));

                await search('smokepal');
                await page.keyboard.press('ArrowDown');
                await page.keyboard.press('Enter');
                await page.waitForFunction(id => new URLSearchParams(location.search).get('id') === String(id), docId);
                await waitForIdle(page);
                check('コマンドパレット: ↓ と Enter で、選んだものを開いて閉じる', !(await state()).open && await param('a') === '27', page.url());

                // 候補が届く前の Enter は、届いてから先頭を開く
                await page.keyboard.press('Control+k');
                await page.waitForFunction(() => document.getElementById('evoCommandPalette').open);
                await page.fill(field, 'smokepal');
                await page.keyboard.press('Enter');
                await page.waitForFunction(id => new URLSearchParams(location.search).get('id') === String(id), chunkId, { timeout: 10000 });
                await waitForIdle(page);
                check('コマンドパレット: 打ってすぐの Enter は、届いた候補の先頭を開く', await param('a') === '78', page.url());

                // 遅れて届いた前の入力の応答で、Enter が前の候補を開かない
                await page.keyboard.press('Control+k');
                await page.waitForSelector('.command-palette__item');
                let release;
                const late = new Promise(resolve => { release = resolve; });
                await page.route('**/index.php?a=1&f=palette', async route => {
                    if (route.request().postData().includes('smokepal-alias')) {
                        return route.continue();
                    }
                    const response = await route.fetch();
                    await late;
                    await route.fulfill({ response });
                });
                await page.fill(field, 'smokepal');
                await page.waitForTimeout(250);
                await page.fill(field, 'smokepal-alias');
                await page.keyboard.press('Enter');
                release();
                await page.waitForFunction(id => new URLSearchParams(location.search).get('id') === String(id), docId, { timeout: 10000 });
                await waitForIdle(page);
                await page.unroute('**/index.php?a=1&f=palette');
                check('コマンドパレット: 前の入力の応答が遅れて届いても、今の入力の候補を開く', await param('a') === '27', page.url());

                await page.click('[data-command-palette-open]');
                await page.waitForSelector('.command-palette__item');
                const recent = await state();
                await page.keyboard.press('Escape');
                const closed = await page.evaluate(() => ({ open: document.getElementById('evoCommandPalette').open, back: document.activeElement.hasAttribute('data-command-palette-open') }));
                check('コマンドパレット: 最近開いたものに今の画面は出ず、Esc で閉じて元の所へ戻る', recent.items.join() === `?id=${chunkId}&a=78|smokepal` && !closed.open && closed.back, JSON.stringify({ recent, closed }));

                // 帯から開く画面も候補に出る
                await page.keyboard.press('Control+k');
                await page.waitForFunction(() => document.getElementById('evoCommandPalette').open);
                const screens = [];
                for (const name of ['files', 'search']) {
                    screens.push((await search(await page.getAttribute(`#evoActivityBar [data-sidebar-show="${name}"]`, 'aria-label'))).items.map(item => item.split('|')[0]));
                }
                await page.keyboard.press('Escape');
                check('コマンドパレット: ファイルマネージャーと検索の画面も開ける', screens[0].includes('?a=31') && screens[1].includes('?a=71'), JSON.stringify(screens));

                // POST で送るもの（確認つき）は、メニューと同じ確認を出す
                await page.keyboard.press('Control+k');
                await page.waitForFunction(() => document.getElementById('evoCommandPalette').open);
                const label = await page.evaluate(() => document.querySelector('#evoSystemMenu [href="index.php?a=67"]').textContent.trim());
                await search(label);
                await page.keyboard.press('Enter');
                await page.waitForSelector('dialog.evo-dialog-confirm[open]');
                const asking = await state();
                await page.click('dialog[open] .evo-dialog-cancel');
                check('コマンドパレット: 確認の要る操作は、閉じてから確認を出す', !asking.open, JSON.stringify(asking));
            } finally {
                sql(`DELETE FROM ${docs} WHERE id IN (${docId},${trashedId})`);
                sql(`DELETE FROM ${chunks} WHERE id=${chunkId}`);
                await page.evaluate(() => {
                    window.documentDirty = false;
                    Object.keys(localStorage).filter(key => key.startsWith('evo.shell.recentScreens')).forEach(key => localStorage.removeItem(key));
                });
                await page.goto(config.manager);
                await waitForIdle(page);
            }
        }

        // 2-2n. 保存のエラーで入力を戻した画面は、documentDirty が true になる
        {
            const screens = [
                ['リソース', 'index.php?a=4', 'mutate', { pagetitle: 'smoke dirty', pub_date: 'xx' }],
                ['管理ユーザー', 'index.php?a=11', 'userform', { fullname: 'smoke dirty', email: 'xx' }],
                ['Web ユーザー', 'index.php?a=87', 'userform', { fullname: 'smoke dirty', email: 'xx' }],
                ['プロフィール', 'index.php?a=74', 'userform', { fullname: 'smoke dirty', email: 'xx' }],
            ];
            const state = (form, field) => page.evaluate(([name, key]) => [window.documentDirty, document.forms[name].elements[key].value], [form, field]);
            const wrong = [];
            for (const [label, url, form, values] of screens) {
                const field = Object.keys(values)[0];
                await page.goto(config.manager + url);
                await waitForIdle(page);
                const [clean] = await state(form, field);
                await page.evaluate(([name, input]) => {
                    window.smokeOldPage = true;
                    Object.entries(input).forEach(([key, value]) => { document.forms[name].elements[key].value = value; });
                    window.documentDirty = false;
                    HTMLFormElement.prototype.submit.call(document.forms[name]);
                }, [form, values]);
                await page.waitForFunction(name => !window.smokeOldPage && window.EvoShell && !!document.forms[name], form);
                await waitForIdle(page);
                const [dirty, kept] = await state(form, field);
                if (clean !== false || dirty !== true || kept !== values[field]) {
                    wrong.push({ label, clean, dirty, kept });
                }
                await page.evaluate(() => { window.documentDirty = false; });
            }
            check('保存のエラーで入力を戻した画面（リソース・ユーザー）は、documentDirty が true になる', wrong.length === 0, JSON.stringify(wrong));
            await page.goto(config.manager);
            await waitForIdle(page);
        }

        // 2-3. ヘッダーは 1 段で、管理者は、どの画面にもヘッダー・帯・サイドバーのどれかから行ける。名前ではなく URL で見る
        // エレメントの各一覧（a=138〜142）は、エレメントツリーの種類の行（data-url）から開く
        await page.locator('#evoActivityBar [data-sidebar-show="elements"]').click();
        await page.locator('#elementRoot [data-id="plugin"]').waitFor({ timeout: 10000 });
        const entries = await page.evaluate(() => {
            const urls = [...document.querySelectorAll('#topMenu a[href], #evoActivityBar a[href], #evoSidebar a[href]')].map(a => a.getAttribute('href'))
                .concat([...document.querySelectorAll('#elementRoot [data-url], #treePane [data-screen], #evoActivityBar [data-sidebar-url]')].map(el => el.dataset.url || el.dataset.sidebarUrl || 'index.php?a=' + el.dataset.screen));
            const actions = urls.map(url => Number(new URL(url, location.href).searchParams.get('a')));
            const wanted = [26, 70, 71, 120, 31, 138, 139, 140, 141, 142, 143, 106, 75, 99, 86, 93, 83, 67, 17, 114, 13, 136, 53, 74, 28, 9, 8];
            return {
                missing: wanted.filter(a => !actions.includes(a)),
                home: !!document.querySelector('#topMenu a[href="./"]'),
                site: !!document.querySelector('#topMenu a[target="_blank"]'),
                add: ['treeNewResource', 'treeNewWeblink'].every(id => !!document.getElementById(id)),
            };
        });
        check('ヘッダー: 管理者は、すべての画面にヘッダー・帯・サイドバーから行ける', entries.missing.length === 0 && entries.home && entries.site && entries.add, JSON.stringify(entries));
        await page.evaluate(() => { localStorage.removeItem('evo.shell.sidebarView'); });
        await page.goto(config.manager);
        await waitForIdle(page);
        const headerRow = await page.evaluate(() => {
            const bottom = document.getElementById('topMenu').getBoundingClientRect().bottom;
            const tops = [...document.querySelectorAll('#topMenu .top-menu__item')].filter(el => el.getClientRects().length > 0).map(el => Math.round(el.getBoundingClientRect().top));
            return { bottom, main: document.getElementById('mainPane').getBoundingClientRect().top, rows: new Set(tops).size, items: tops.length };
        });
        check('ヘッダー: 項目が 1 段に並び、本文と重ならない', headerRow.rows === 1 && headerRow.items === 5 && headerRow.bottom <= headerRow.main, JSON.stringify(headerRow));
        // ヘッダーを読み直したあとも、「システム」から画面を開くと、その項目に aria-current が付く。ロックの解除は確認が出て、取りやめると何も送らない
        const systemBtn = page.locator('#topMenu [data-menu-button="evoSystemMenu"]');
        await page.evaluate(() => {
            window.smokeOldHeader = document.getElementById('topMenu');
            EvoShell.reloadMenu();
        });
        await page.waitForFunction(() => document.getElementById('topMenu') && document.getElementById('topMenu') !== window.smokeOldHeader);
        await waitForIdle(page);
        await systemBtn.click();
        await page.locator('#evoSystemMenu a[href="index.php?a=53"]').click();
        await page.waitForURL(/a=53/);
        await waitForIdle(page);
        const systemCurrent = await page.evaluate(() => [...document.querySelectorAll('#evoSystemMenu [aria-current="page"]')].map(a => a.getAttribute('href')).join());
        const lockPosts = [];
        const onLockPost = request => { if (request.method() === 'POST' && /a=67/.test(request.url())) { lockPosts.push(request.url()); } };
        page.on('request', onLockPost);
        await systemBtn.click();
        await page.locator('#evoSystemMenu a[href="index.php?a=67"]').click();
        await page.locator('dialog[open] .evo-dialog-message').waitFor({ timeout: 5000 });
        await page.keyboard.press('Escape');
        await page.waitForTimeout(300);
        page.off('request', onLockPost);
        check('ヘッダーの「システム」: 開いた画面の項目に aria-current が付き、ロックの解除は取りやめられる',
            systemCurrent === 'index.php?a=53' && lockPosts.length === 0, JSON.stringify({ systemCurrent, lockPosts }));
        // 狭い幅では、サイドバーは閉じた状態から始まり、開いても本文の位置は変わらない。外側・Esc・画面の移動で閉じ、広げると元の開閉に戻る
        const drawerViewport = page.viewportSize();
        const drawerState = async () => {
            await page.waitForFunction(() => document.body && !document.body.classList.contains('tree-animating'));
            return page.evaluate(() => {
                const side = document.getElementById('evoSidebar');
                const main = document.getElementById('mainPane').getBoundingClientRect();
                const open = getComputedStyle(side).visibility === 'visible';
                return `${open ? 'open' : 'closed'}:${open && side.getBoundingClientRect().right > main.left + 50 ? 'over' : 'apart'}:${Math.round(main.left)}`;
            });
        };
        const drawerBtn = page.locator('#evoActivityBar [data-sidebar-show="resources"]');
        await page.goto(config.manager + 'index.php?a=53');
        await waitForIdle(page);
        // 本文の左は、縦の帯（44px）のすぐ隣。閉じているときのつまみの帯は、縦の帯があれば出さない
        const drawer = { wide: await drawerState() };
        await page.setViewportSize({ width: 900, height: 700 });
        await page.waitForFunction(() => document.body?.classList.contains('sidebar-drawer'));
        drawer.start = await drawerState();
        await drawerBtn.click();
        drawer.open = await drawerState();
        await page.mouse.click(700, 400);
        drawer.outside = await drawerState();
        await drawerBtn.click();
        await drawerState();
        await page.keyboard.press('Escape');
        drawer.escape = await drawerState();
        await drawerBtn.click();
        await drawerState();
        await page.locator('#treePane .tree-node .treeNode').first().click();
        await page.waitForURL(/a=(3|27)&/);
        await waitForIdle(page);
        drawer.moved = await drawerState();
        // 移動先を選ぶ画面では開いて始まり、選べない行（自分自身）では閉じず、選ぶと閉じる
        const drawerIds = await page.evaluate(() => [...document.querySelectorAll('#treeRoot .tree-node')].slice(0, 2).map(node => node.dataset.id));
        await page.goto(config.manager + 'index.php?a=51&id=' + drawerIds[0]);
        await waitForIdle(page);
        drawer.pick = await drawerState();
        await page.locator(`#node${drawerIds[0]} > .tree-row .treeNode, #node${drawerIds[0]} > .tree-row .treeNodeSelected`).first().click();
        await page.locator('dialog[open]').waitFor({ timeout: 5000 });
        await page.keyboard.press('Escape');
        drawer.refused = await drawerState();
        await page.locator(`#node${drawerIds[1]} > .tree-row .treeNode`).click();
        drawer.picked = await drawerState();
        await page.goto(config.manager + 'index.php?a=53');
        await waitForIdle(page);
        await page.setViewportSize(drawerViewport);
        await page.waitForFunction(() => document.body && !document.body.classList.contains('sidebar-drawer'));
        drawer.back = await drawerState();
        check('狭い幅のサイドバー: 本文に重ねて開き、外側・Esc・画面の移動で閉じ、広げると元に戻る',
            drawer.start === 'closed:apart:44' && drawer.open === 'open:over:44'
            && [drawer.outside, drawer.escape, drawer.moved, drawer.picked].every(state => state === drawer.start)
            && drawer.pick === drawer.open && drawer.refused === drawer.open
            && drawer.wide.startsWith('open:apart') && drawer.back === drawer.wide, JSON.stringify(drawer));
        // スマートフォンの幅では、縦の帯も隠れて本文が画面の幅になり、ヘッダーのボタンで帯とサイドバーがまとめて開く
        const phoneState = async () => {
            await page.waitForFunction(() => document.body && !document.body.classList.contains('tree-animating'));
            return page.evaluate(() => {
                const shown = id => getComputedStyle(document.getElementById(id)).visibility === 'visible';
                const main = document.getElementById('mainPane').getBoundingClientRect();
                const side = document.getElementById('evoSidebar').getBoundingClientRect();
                return {
                    open: [shown('evoActivityBar'), shown('evoSidebar'), document.querySelector('[data-sidebar-toggle]').getAttribute('aria-expanded')].join(),
                    full: main.left === 0 && main.width === innerWidth,
                    wide: side.right > innerWidth * .84 && side.right < innerWidth * .91,
                };
            });
        };
        const phoneToggle = page.locator('#topMenu [data-sidebar-toggle]');
        const phone = { toggleOnWide: await phoneToggle.isVisible() };
        await page.setViewportSize({ width: 402, height: 780 });
        await page.waitForFunction(() => document.body?.classList.contains('is-phone'));
        phone.start = await phoneState();
        await phoneToggle.click();
        phone.opened = await phoneState();
        await page.mouse.click(395, 500);
        phone.outside = await phoneState();
        await phoneToggle.click();
        await phoneState();
        await page.locator('#evoActivityBar [data-sidebar-show="resources"]').focus();
        await page.keyboard.press('Escape');
        phone.escape = await phoneState();
        phone.focus = await phoneToggle.evaluate(el => el === document.activeElement);
        await page.setViewportSize(drawerViewport);
        await page.waitForFunction(() => document.body && !document.body.classList.contains('sidebar-drawer'));
        check('スマートフォンの幅のサイドバー: 縦の帯も隠れ、ヘッダーのボタンでまとめて開き、外側・Esc で閉じる',
            !phone.toggleOnWide && phone.opened.open === 'true,true,true' && phone.opened.wide && phone.focus
            && [phone.start, phone.outside, phone.escape].every(state => state.open === 'false,false,false' && state.full), JSON.stringify(phone));
        // 見出しとボタンの列が 1 行に並ばない幅では、ボタンの列を見出しの下に置き、スクロールするとボタンの列の下にタブの行が貼り付く
        const titleRow = () => page.evaluate(() => {
            const pane = document.getElementById('mainPane');
            const range = document.createRange();
            range.selectNodeContents(pane.querySelector('h1'));
            const title = range.getBoundingClientRect();
            const actions = pane.querySelector('#actions').getBoundingClientRect();
            const tabs = pane.querySelector('.tab-row').getBoundingClientRect();
            const box = pane.getBoundingClientRect();
            return {
                below: pane.classList.contains('is-actions-below'),
                overlap: title.right > actions.left && title.left < actions.right && title.bottom > actions.top && title.top < actions.bottom,
                inside: actions.left >= box.left && actions.right <= box.right,
                order: actions.top >= box.top && tabs.top >= actions.bottom,
            };
        });
        await page.goto(config.manager + 'index.php?a=27&id=' + drawerIds[0]);
        await waitForIdle(page);
        const titleRows = { wide: await titleRow() };
        // スマートフォンの幅（640px 未満）では別の並べ方になるので、その手前の幅で、見出しを長くして確かめる
        const shortTitle = await page.evaluate(() => {
            const title = document.querySelector('#mainPane h1');
            const before = title.textContent;
            title.textContent = before.trim() + '見出し'.repeat(12);
            return before;
        });
        await page.setViewportSize({ width: 700, height: 560 });
        await page.waitForFunction(() => document.getElementById('mainPane').classList.contains('is-actions-below'), null, { timeout: 5000 }).catch(() => {});
        titleRows.narrow = await titleRow();
        await page.evaluate(() => { document.getElementById('mainPane').scrollTop = 250; });
        await page.waitForFunction(() => document.querySelector('#mainPane .tab-row.is-stuck'), null, { timeout: 5000 }).catch(() => {});
        titleRows.scrolled = await titleRow();
        await page.evaluate(text => { document.querySelector('#mainPane h1').textContent = text; }, shortTitle);
        await page.setViewportSize(drawerViewport);
        await page.waitForFunction(() => !document.getElementById('mainPane').classList.contains('is-actions-below'), null, { timeout: 5000 }).catch(() => {});
        titleRows.back = (await titleRow()).below;
        check('狭い幅の見出し: 操作ボタンが見出しに重ならず下に並び、スクロールしても上に残り、広げると元に戻る',
            !titleRows.wide.below && !titleRows.wide.overlap && titleRows.back === false
            && [titleRows.narrow, titleRows.scrolled].every(row => row.below && !row.overlap && row.inside && row.order), JSON.stringify(titleRows));
        // スマートフォンの幅では、見出しと操作ボタンが 1 本の帯になり、入らないボタンは「…」から押せる
        await page.goto(config.manager + 'index.php?a=27&id=1');
        await waitForIdle(page);
        await page.setViewportSize({ width: 402, height: 780 });
        await page.waitForFunction(() => document.getElementById('mainPane').classList.contains('is-actions-folded'), null, { timeout: 5000 }).catch(() => {});
        const phoneBar = { };
        const phoneMenuItem = page.locator('.contextMenu:popover-open [role="menuitem"]');
        phoneBar.row = await page.evaluate(() => {
            const title = document.querySelector('#mainPane h1').getBoundingClientRect();
            const actions = document.querySelector('#mainPane #actions').getBoundingClientRect();
            return actions.top >= title.top && actions.bottom <= title.bottom && actions.right <= innerWidth;
        });
        await page.locator('#actions .actions-more button').click();
        phoneBar.items = await phoneMenuItem.count();
        phoneBar.hidden = await page.evaluate(() => [...document.querySelectorAll('#actions .actionButtons > li')].filter(li => getComputedStyle(li).visibility === 'hidden').length);
        await page.locator('#actions .actions-more button').click();
        phoneBar.closed = await phoneMenuItem.count() === 0;
        await page.locator('#actions .actions-more button').click();
        await phoneMenuItem.last().click();
        await page.waitForFunction(() => new URLSearchParams(location.search).get('a') !== '27', null, { timeout: 10000 }).catch(() => {});
        phoneBar.moved = new URL(page.url()).searchParams.get('a') !== '27';
        await page.goto(config.manager + 'index.php?a=11');
        await waitForIdle(page);
        phoneBar.fits = await page.evaluate(() => !document.getElementById('mainPane').classList.contains('is-actions-folded'));
        // タブが 1 段に入らない画面では、開いているタブの名前のボタンから切り替える。広げるとタブの行に戻る
        const phoneTabs = {};
        const tabMenu = page.locator('#mainPane .tab-menu:visible');
        const shownTab = () => page.evaluate(() => document.querySelector('#mainPane .tab-row > .tab.selected').textContent.trim());
        await page.goto(config.manager + 'index.php?a=11');
        await waitForIdle(page);
        await tabMenu.waitFor({ timeout: 5000 }).catch(() => {});
        phoneTabs.rowHidden = !await page.locator('#mainPane .tab-row').first().isVisible();
        phoneTabs.before = [await tabMenu.textContent(), await shownTab()];
        await tabMenu.click();
        phoneTabs.items = await phoneMenuItem.count();
        phoneTabs.tabs = await page.locator('#mainPane .tab-row > .tab').count();
        await phoneMenuItem.last().click();
        phoneTabs.after = [await tabMenu.textContent(), await shownTab()];
        phoneTabs.page = await page.locator('#mainPane .tab-page:visible').count();
        phoneTabs.dirty = await page.evaluate(() => Boolean(window.documentDirty));
        await page.setViewportSize(drawerViewport);
        await page.locator('#mainPane .tab-row').first().waitFor({ timeout: 5000 }).catch(() => {});
        phoneTabs.back = await page.locator('#mainPane .tab-row').first().isVisible() && await tabMenu.count() === 0;
        await page.locator('#mainPane .tab-row > .tab').first().click();
        check('スマートフォンの幅のタブ: 1 段に入らないときはボタンのメニューで切り替え、広げるとタブの行に戻る',
            phoneTabs.rowHidden && phoneTabs.before[0] === phoneTabs.before[1] && phoneTabs.after[0] === phoneTabs.after[1] && phoneTabs.before[0] !== phoneTabs.after[0]
            && phoneTabs.items === phoneTabs.tabs && phoneTabs.page === 1 && !phoneTabs.dirty && phoneTabs.back, JSON.stringify(phoneTabs));
        await page.waitForFunction(() => !document.body.classList.contains('is-phone') && !document.querySelector('.actions-more'), null, { timeout: 5000 }).catch(() => {});
        phoneBar.back = await page.evaluate(() => document.querySelector('.actions-more') === null);
        check('スマートフォンの幅の操作ボタン: 見出しと 1 行に並び、入らないボタンは「…」のメニューから押せる',
            phoneBar.row && phoneBar.items > 1 && phoneBar.items === phoneBar.hidden && phoneBar.closed && phoneBar.moved && phoneBar.fits && phoneBar.back, JSON.stringify(phoneBar));
        // 狭い幅では、一覧は 1 行ずつのカード、フォームは見出しが欄の上になり、本文は横にはみ出さない。カードのままでも、並べ替え・選択・行のメニューが使える
        const narrowPane = async query => {
            await page.goto(config.manager + 'index.php?' + query);
            await waitForIdle(page);
            return page.evaluate(() => {
                const pane = document.getElementById('mainPane');
                const row = pane.querySelector('.has-cards tbody tr');
                const field = [...pane.querySelectorAll('.field-row')].find(r => r.getClientRects().length > 0);
                return {
                    narrow: pane.classList.contains('is-narrow'),
                    overflow: pane.scrollWidth - pane.clientWidth,
                    card: row ? getComputedStyle(row).display === 'flex' : null,
                    stacked: field ? field.children[1].getBoundingClientRect().top >= field.children[0].getBoundingClientRect().bottom - 1 : null,
                };
            });
        };
        await page.setViewportSize({ width: 480, height: 800 });
        const narrow = { form: await narrowPane('a=74'), list: await narrowPane('a=120&id=0') };
        // スマートフォンは viewport の指定が無いと約 980px の幅で描くので、狭い幅の規則が効かない。窓を狭めるだけの検査では気づけない
        narrow.viewport = await page.locator('head meta[name="viewport"][content*="width=device-width"]').count();
        await page.locator('.has-cards tbody [data-row-menu]').first().click({ button: 'right' });
        narrow.menu = await page.locator('.contextMenu:visible').count();
        await page.keyboard.press('Escape');
        await page.locator('.has-cards input[data-select-all]').check();
        narrow.selected = await page.evaluate(() => {
            const dock = document.querySelector('.data-table-selection-dock');
            const box = dock.getBoundingClientRect();
            return !dock.classList.contains('is-empty') && box.bottom <= innerHeight && box.top > 0
                && [...document.querySelectorAll('.has-cards tbody input[type=checkbox]')].every(c => c.checked);
        });
        await page.locator('.has-cards input[data-select-all]').uncheck();
        await page.locator('.has-cards thead a[href*="orderby=pagetitle"]').click();
        await page.waitForFunction(() => document.querySelector('.has-cards th[aria-sort] a[href*="orderby=pagetitle"]'), null, { timeout: 10000 }).catch(() => {});
        narrow.sorted = await page.locator('.has-cards th[aria-sort] a[href*="orderby=pagetitle"]').count();
        await page.setViewportSize(drawerViewport);
        await page.waitForFunction(() => !document.getElementById('mainPane').classList.contains('is-narrow'), null, { timeout: 5000 }).catch(() => {});
        narrow.back = await page.evaluate(() => getComputedStyle(document.querySelector('.has-cards tbody tr')).display);
        check('狭い幅の表とフォーム: はみ出さずにカードと縦積みになり、カードでも行のメニュー・選択・並べ替えが使え、広げると表に戻る',
            narrow.form.narrow && narrow.form.overflow <= 0 && narrow.form.stacked === true
            && narrow.list.narrow && narrow.list.overflow <= 0 && narrow.list.card === true
            && narrow.viewport === 1 && narrow.menu === 1 && narrow.selected && narrow.sorted === 1 && narrow.back === 'table-row', JSON.stringify(narrow));
        // 帯の位置を「サイドバーの上」にすると、サイドバーの上に横に並び、閉じると左端の縦に戻る。設定はプロフィールで選んで保存する
        const saveBarPosition = async value => {
            await page.goto(config.manager + 'index.php?a=74');
            await waitForIdle(page);
            await page.locator('[name="manager_activity_bar"]').evaluate((el, v) => { el.value = v; el.dispatchEvent(new Event('change', { bubbles: true })); }, value);
            await page.locator('#actions .primary a').click();
            // 保存すると、管理画面ごと読み直してその場で反映する
            await page.waitForFunction(top => document.body?.classList.contains('activity-bar-top') === top, value === 'top', { timeout: 15000 });
            await waitForIdle(page);
        };
        const barShape = async () => {
            await page.waitForFunction(() => document.body && !document.body.classList.contains('tree-animating'));
            return page.evaluate(() => {
                const bar = document.getElementById('evoActivityBar').getBoundingClientRect();
                const side = document.getElementById('evoSidebar').getBoundingClientRect();
                const main = document.getElementById('mainPane').getBoundingClientRect();
                return bar.width > bar.height
                    ? `row:${Math.abs(bar.bottom - side.top) < 1 && Math.abs(bar.right - main.left) < 1}`
                    : `column:${Math.abs(bar.right - side.left) < 1}`;
            });
        };
        const barAt = { before: await barShape() };
        await saveBarPosition('top');
        barAt.top = await barShape();
        await drawerBtn.click();
        barAt.closed = await barShape();
        await saveBarPosition('');
        barAt.after = await barShape();
        check('帯の位置: プロフィールで「サイドバーの上」にすると横に並び、閉じると左端に縦に戻る',
            barAt.before === 'column:true' && barAt.top === 'row:true' && barAt.closed === 'column:true' && barAt.after === 'column:true', JSON.stringify(barAt));
        await page.goto(config.manager);
        await waitForIdle(page);
        // 右上のユーザーのメニュー（共通のメニュー EvoContextMenu のボタン版）: 開く・もう一度押すと閉じる・Esc・Tab で閉じる。項目は a=74・a=28・ログアウト(a=8)
        const userBtn = page.locator('#topMenu [data-menu-button="evoUserMenu"]');
        const userMenuOpen = () => page.evaluate(() => document.getElementById('evoUserMenu').matches(':popover-open'));
        await userBtn.click();
        const um = await page.evaluate(() => ({
            expanded: document.querySelector('[data-menu-button="evoUserMenu"]').getAttribute('aria-expanded'),
            hrefs: [...document.querySelectorAll('#evoUserMenu [role="menuitem"]')].map(a => a.getAttribute('href')),
            label: document.querySelector('#evoUserMenu .cntxMnuLabel').textContent,
        }));
        check('右上のユーザーのメニュー: 開くと a=74・a=28・ログアウト(a=8)が並ぶ', await userMenuOpen() && um.expanded === 'true' && ['index.php?a=74', 'index.php?a=28', 'index.php?a=8'].every(h => um.hrefs.includes(h)), JSON.stringify(um));
        check('右上のユーザーのメニュー: 製品名とバージョンが出る', /^MODX \S+ \d+\.\d+/.test(um.label), um.label);
        await userBtn.click();
        check('右上のユーザーのメニュー: ボタンをもう一度押すと閉じる', !(await userMenuOpen()) && await userBtn.getAttribute('aria-expanded') === 'false');
        await userBtn.click();
        await page.keyboard.press('Escape');
        check('右上のユーザーのメニュー: Esc で閉じてボタンに戻る', !(await userMenuOpen()) && await page.evaluate(() => document.activeElement.dataset.menuButton === 'evoUserMenu'));
        await userBtn.click();
        await page.keyboard.press('Tab');
        check('右上のユーザーのメニュー: Tab で閉じる', !(await userMenuOpen()));
        // ↑ で開くと、末尾の項目にフォーカスが移る（開いたあとのフォーカスの移動で上書きされない）
        await page.locator('#topMenu [data-menu-button="evoUserMenu"]').focus();
        await page.keyboard.press('ArrowUp');
        await page.waitForTimeout(200);
        check('右上のユーザーのメニュー: ↑ で開くと末尾の項目にフォーカス', await page.evaluate(() => {
            const items = [...document.querySelectorAll('#evoUserMenu [role="menuitem"]')];
            return document.activeElement === items[items.length - 1];
        }));
        await page.keyboard.press('ArrowUp');
        check('右上のユーザーのメニュー: ↑ で 1 つ前の項目へ動く', await page.evaluate(() => {
            // 「配色」は、配色を持たないテーマでは隠れている
            const items = [...document.querySelectorAll('#evoUserMenu [role="menuitem"]:not([hidden])')];
            return document.activeElement === items[items.length - 2];
        }));
        await page.keyboard.press('Escape');
        // 右上のユーザーのメニューの「テーマ」: 横に開き、選ぶとページを読み直さずに変わって、自分の設定に残る。サイトの既定を選ぶと、自分の設定が消える
        const ownTheme = () => sql(`SELECT s.setting_value FROM ${config.tablePrefix}user_settings s JOIN ${config.tablePrefix}manager_users u ON u.id=s.user WHERE u.username='${config.adminUser}' AND s.setting_name='manager_theme'`).trim();
        const themeState = () => page.evaluate(() => ({
            css: [...document.querySelectorAll('link[data-manager-theme]')].map(l => l.href.split('/').slice(-2)[0]).join(),
            checked: [...document.querySelectorAll('[data-theme-choice][aria-checked="true"]')].map(el => el.dataset.themeChoice).join(),
            menu: document.getElementById('evoUserMenu').matches(':popover-open'),
            sub: document.getElementById('evoThemeMenu').matches(':popover-open'),
            kept: window.__smokeTheme === true,
        }));
        const pickTheme = async name => {
            const [res] = await Promise.all([
                page.waitForResponse(r => /[?&]a=1&f=theme$/.test(r.url()), { timeout: 15000 }),
                page.locator(`[data-theme-choice="${name}"]`).click(),
            ]);
            return JSON.stringify(await res.json());
        };
        const themeBefore = (await themeState()).css;
        const siteTheme = sql(`SELECT setting_value FROM ${config.tablePrefix}system_settings WHERE setting_name='manager_theme'`).trim();
        const otherTheme = ['AuroraFlow', 'SoftSlate', 'RubberWhite'].find(name => name !== themeBefore && name !== siteTheme);
        await page.evaluate(() => { window.__smokeTheme = true; });
        await userBtn.click();
        await page.locator('#evoUserMenu [aria-controls="evoThemeMenu"]').click();
        const themePicked = { saved: await pickTheme(otherTheme), state: await themeState(), own: ownTheme() };
        check('テーマ: 選ぶとページを読み直さずに変わり、メニューを開いたまま、自分の設定に残る',
            themePicked.saved === '{"ok":true}' && themePicked.own === otherTheme
            && JSON.stringify(themePicked.state) === JSON.stringify({ css: otherTheme, checked: otherTheme, menu: true, sub: true, kept: true }), JSON.stringify(themePicked));
        await page.keyboard.press('Escape');
        const themeEsc = await themeState();
        await page.keyboard.press('ArrowRight');
        const themeKey = await themeState();
        check('テーマ: Esc で横のメニューだけが閉じ、矢印キーで開き直す', themeEsc.menu && !themeEsc.sub && themeKey.sub, JSON.stringify({ themeEsc, themeKey }));
        const themeBad = await page.evaluate(async () => (await Evo.post('index.php?a=1&f=theme', { theme: '../common' })).json());
        const themeKept = ownTheme();
        const themeBack = { saved: await pickTheme(siteTheme), state: await themeState(), own: ownTheme() };
        check('テーマ: 無い名前は保存せず、サイトの既定を選ぶと自分の設定が消える',
            themeBad.ok === false && themeKept === otherTheme && themeBack.saved === '{"ok":true}' && themeBack.own === '' && themeBack.state.css === siteTheme, JSON.stringify({ themeBad, themeKept, themeBack }));
        if (themeBefore !== siteTheme) {
            await pickTheme(themeBefore);
        }
        await page.keyboard.press('Escape');
        await page.keyboard.press('Escape');
        // ツリーの右クリックメニュー（共通のメニュー）: 右クリックで開き、項目に見出しがあり、Esc で閉じる
        await page.locator('#treeRoot .treeNode').first().click({ button: 'right' });
        await page.waitForTimeout(300);
        check('ツリーの右クリックメニューが開く（popover・見出し・項目）', await page.evaluate(() => {
            const m = document.getElementById('mx_contextmenu');
            return m.matches(':popover-open') && !!m.querySelector('.cntxMnuTitle') && m.querySelectorAll('[data-menu-item]').length > 0;
        }));
        await page.keyboard.press('Escape');
        check('ツリーの右クリックメニュー: Esc で閉じる', await page.evaluate(() => !document.getElementById('mx_contextmenu').matches(':popover-open')));
        // 行のどこでも（＋－の上でも）右クリックで開き、フォルダーは開閉しない
        const treeMenuTitle = () => page.evaluate(() => {
            const m = document.getElementById('mx_contextmenu');
            return m.matches(':popover-open') ? m.querySelector('.cntxMnuTitle').textContent : '';
        });
        const firstFolder = page.locator('#treeRoot > .tree-node:has(> .tree-children)').first();
        const folderTitle = await firstFolder.getAttribute('data-title');
        const folderExpanded = () => firstFolder.locator(':scope > .tree-row').getAttribute('aria-expanded');
        const folderBefore = await folderExpanded();
        await firstFolder.locator(':scope > .tree-row > .tree-toggle').click({ button: 'right' });
        const toggleMenu = await treeMenuTitle();
        await page.keyboard.press('Escape');
        const folderRow = await firstFolder.locator(':scope > .tree-row').boundingBox();
        await page.mouse.click(folderRow.x + folderRow.width - 3, folderRow.y + folderRow.height / 2, { button: 'right' });
        const blankMenu = await treeMenuTitle();
        await page.keyboard.press('Escape');
        check('ツリーの右クリックメニュー: ＋－や行の空いた所でも、その行のメニューが開き、開閉は変わらない',
            folderTitle !== '' && toggleMenu === folderTitle && blankMenu === folderTitle && await folderExpanded() === folderBefore,
            JSON.stringify({ folderTitle, toggleMenu, blankMenu }));
        // 並べ替えの小窓の「並べ替え」は、ツリーだけを取り直す
        const sortUrl = page.url();
        const sortRequests = [];
        const onSortRequest = request => { if (/index\.php/.test(request.url())) { sortRequests.push(new URL(request.url()).searchParams.get('f')); } };
        page.on('request', onSortRequest);
        await page.locator('#treeSort').click();
        await page.locator('#button7').click();
        await waitForIdle(page);
        page.off('request', onSortRequest);
        check('ツリーの並べ替えの小窓: 「並べ替え」で小窓が閉じ、URL と本文は変わらない',
            page.url() === sortUrl && sortRequests.join() === 'nodes' && !(await page.locator('#floater').isVisible()),
            JSON.stringify({ url: page.url(), sortRequests }));
        // ファイルブラウザー（ファイル管理 a=31）の右クリックメニュー: 共通のメニューで開き、Esc で閉じる
        await page.goto(config.manager + 'index.php?a=31');
        await waitForIdle(page);
        await page.locator('.evo-fb-item').first().click({ button: 'right' });
        await page.waitForTimeout(300);
        check('ファイルブラウザーの右クリックメニューが開く（共通のメニュー）', await page.evaluate(() => {
            const m = document.querySelector('.contextMenu[data-menu-items]');
            return !!m && m.matches(':popover-open') && m.querySelectorAll('[role="menuitem"]').length > 0 && m.contains(document.activeElement);
        }));
        await page.keyboard.press('Escape');
        const fbMenuOpen = () => page.evaluate(() => document.querySelector('.contextMenu[data-menu-items]').matches(':popover-open'));
        check('ファイルブラウザーの右クリックメニュー: Esc で閉じる', !(await fbMenuOpen()));
        // click を止める部品（フォルダーの木の開閉・行の操作）や中クリックでも閉じる。押し下げだけで確かめる
        await page.locator('.evo-fb-item').first().click({ button: 'right' });
        // 押すのは同じ行の左端（メニューは押した位置の右に出る）。一覧がスクロールすると、別の理由で閉じてしまう
        await page.locator('.evo-fb-item').first().hover({ position: { x: 5, y: 5 } });
        const fbReopened = await fbMenuOpen();
        await page.mouse.down({ button: 'middle' });
        const fbClosed = !(await fbMenuOpen());
        await page.mouse.up({ button: 'middle' });
        check('ファイルブラウザーの右クリックメニュー: 外を押し下げると閉じる', fbReopened && fbClosed, JSON.stringify({ fbReopened, fbClosed }));
        // システム設定の「ベースURL」は、今の設置場所の表示だけ。保存しても DB の行はそのまま
        const baseUrlRow = `${config.tablePrefix}system_settings WHERE setting_name='base_url'`;
        const oldBaseUrl = sql(`SELECT COUNT(*), MAX(setting_value) FROM ${baseUrlRow}`).trim().split('\t');
        const baseUrlState = {};
        let sloganBefore = null;
        try {
            sql(`REPLACE INTO ${config.tablePrefix}system_settings (setting_name, setting_value) VALUES ('base_url', '/smoke-old')`);
            await refreshCache(page);
            await openSystemSettings(page);
            baseUrlState.inputs = await page.locator('[name="base_url"]').count();
            sloganBefore = await page.$eval('[name="site_slogan"]', el => { const before = el.value; el.value = 'smoke base url'; return before; });
            baseUrlState.shown = await page.locator('[data-field="base_url"] code').textContent({ timeout: 3000 }).catch(() => null);
            await Promise.all([
                page.waitForResponse(r => r.request().method() === 'POST' && r.url().includes('index.php'), { timeout: 15000 }),
                page.click('#evoShellModalFooter li.primary a'),
            ]);
            await waitForIdle(page);
            baseUrlState.saved = sql(`SELECT setting_value FROM ${config.tablePrefix}system_settings WHERE setting_name='site_slogan'`).trim();
            baseUrlState.stored = sql(`SELECT setting_value FROM ${baseUrlRow}`).trim();
            baseUrlState.basicConfig = appExec(['sh', '-c', "grep -c '^.base_url' /var/www/html/temp/cache/basicConfig.php || true"]).toString().trim();
        } finally {
            if (sloganBefore !== null) {
                sql(`UPDATE ${config.tablePrefix}system_settings SET setting_value=CONVERT(0x${Buffer.from(sloganBefore).toString('hex') || '20'} USING utf8mb4) WHERE setting_name='site_slogan'`);
            }
            sql(`DELETE FROM ${baseUrlRow}`);
            if (oldBaseUrl[0] !== '0') {
                sql(`INSERT INTO ${config.tablePrefix}system_settings (setting_name, setting_value) VALUES ('base_url', '${oldBaseUrl[1]}')`);
            }
            await refreshCache(page);
        }
        check('システム設定の「ベースURL」: 設置場所を表示するだけで、保存しても DB の行を書き換えない',
            baseUrlState.inputs === 0 && baseUrlState.shown === new URL(config.base).pathname && baseUrlState.saved === 'smoke base url' && baseUrlState.stored === '/smoke-old' && baseUrlState.basicConfig === '0',
            JSON.stringify(baseUrlState));

        // モジュールの作成日時・更新日時: 保存は更新日時だけを変え、複製は元の日時を写さず、編集画面に両方の行が出る
        const dropModules = `DELETE FROM ${moduleTable} WHERE name LIKE '%smoke_module_ts%'`;
        const moduleStamps = {};
        try {
            sql(`${dropModules}; INSERT INTO ${moduleTable} (name, description, modulecode, createdon, editedon) VALUES ('smoke_module_ts', '', '', 1600000000, 1600000001)`);
            const moduleId = sql(`SELECT id FROM ${moduleTable} WHERE name='smoke_module_ts'`).trim();
            const started = Math.floor(Date.now() / 1000) - 60;
            const openModule = async () => {
                await page.goto(config.manager + 'index.php?a=108&id=' + moduleId);
                await waitForIdle(page);
            };
            await openModule();
            moduleStamps.rows = await page.locator('[data-field="createdon"], [data-field="editedon"]').count();
            page.once('dialog', dialog => dialog.accept());
            await Promise.all([
                page.waitForResponse(r => r.request().method() === 'POST' && /[?&]a=111(&|$)/.test(r.url()), { timeout: 15000 }),
                page.evaluate(() => duplicaterecord()),
            ]);
            await waitForIdle(page);
            const [copyCreated, copyEdited] = sql(`SELECT createdon, editedon FROM ${moduleTable} WHERE name LIKE '%smoke_module_ts%' AND id<>${moduleId}`).trim().split('\t').map(Number);
            moduleStamps.copied = copyCreated > started && copyEdited === copyCreated;
            await openModule();
            await Promise.all([
                page.waitForResponse(r => r.request().method() === 'POST' && r.url().includes('index.php'), { timeout: 15000 }),
                page.click('li.primary a'),
            ]);
            await waitForIdle(page);
            const [savedCreated, savedEdited] = sql(`SELECT createdon, editedon FROM ${moduleTable} WHERE id=${moduleId}`).trim().split('\t').map(Number);
            moduleStamps.saved = savedCreated === 1600000000 && savedEdited > started;
        } finally {
            sql(dropModules);
        }
        check('モジュールの作成日時・更新日時: 編集画面に出し、複製では今の時刻、保存では更新日時だけを記録する',
            moduleStamps.rows === 2 && moduleStamps.copied && moduleStamps.saved, JSON.stringify(moduleStamps));

        // ファイルピッカーの単独のページ（シェルの外）: フォルダーのツリーが共通の部品（EvoTree）で動く
        const pickerFolders = '/var/www/html/content/images/smoke-tree';
        try {
            appExec(['sh', '-c', `mkdir -p ${pickerFolders}/a/b && chmod -R 777 ${pickerFolders}`]);
            await page.goto(config.manager + 'media/browser/evo/browser.php?type=images&folder=smoke-tree/a');
            await waitForIdle(page);
            const pickerTree = () => page.evaluate(() => ({
                selected: [...document.querySelectorAll('.evo-fb-tree .treeNodeSelected')].map(el => el.closest('.tree-node').dataset.id).join(),
                open: [...document.querySelectorAll('.evo-fb-tree [aria-expanded="true"]')].map(el => el.parentNode.dataset.id).join(),
                focus: document.activeElement.closest('.tree-node')?.dataset.id || '',
            }));
            const opened = await pickerTree();
            await page.focus('.evo-fb-tree [data-id="/smoke-tree/a"] > .tree-row');
            await page.keyboard.press('ArrowRight');
            await page.keyboard.press('Enter');
            await waitForIdle(page);
            const moved = await pickerTree();
            const crumb = await page.locator('.evo-fb-path').first().innerText();
            check('ファイルピッカーの単独のページ: 開いたフォルダーをツリーで選び、キーで移ると一覧も移る',
                opened.selected === '/smoke-tree/a' && opened.open === '/,/smoke-tree,/smoke-tree/a'
                    && moved.selected === '/smoke-tree/a/b' && moved.focus === '/smoke-tree/a/b' && /b\s*$/.test(crumb),
                JSON.stringify({ opened, moved, crumb }));
        } finally {
            appExec(['rm', '-rf', pickerFolders]);
        }
        // ファイルピッカーの API: 処理の途中の警告（読めないサムネイル）と SQL の失敗（プラグイン）は、JSON の 500 になり、画面に理由が出て、システムログに残る
        const errorDir = '/var/www/html/content/images/smoke-error';
        const pluginTables = ['site_plugins WHERE id', 'site_plugin_events WHERE pluginid'].map(where => `DELETE FROM ${config.tablePrefix}${where}=99931;`).join(' ');
        const apiErrors = {};
        try {
            appExec(['sh', '-c', `mkdir -p ${errorDir} && php -r '$i=imagecreatetruecolor(4,4);imagepng($i,"${errorDir}/a.png");' && chmod -R 777 ${errorDir}`]);
            const thumb = async () => {
                const res = await page.request.get(config.manager + 'media/browser/evo/api.php?type=images&action=thumb&folder=smoke-error&file=a.png');
                const type = res.headers()['content-type'];
                return { status: res.status(), type, code: type.includes('json') ? (await res.json()).error.code : '' };
            };
            apiErrors.image = await thumb();
            const logRows = () => Number(appExec(['sh', '-c', 'cat $(find /var/www/html/temp/logs/system -name "system-*.php") /dev/null | grep -c smoke-error || true']).toString());
            const logged = logRows();
            const cached = appExec(['sh', '-c', `php -r 'echo md5(realpath("${errorDir}/a.png"));'`]).toString().trim();
            appExec(['sh', '-c', `find /var/www/html/temp/thumbs -name '${cached}_*' -exec chmod 000 {} +`]);
            apiErrors.warning = await thumb();
            apiErrors.warningLogged = logRows() > logged;

            sql(`${pluginTables} INSERT INTO ${config.tablePrefix}site_plugins (id, name, plugincode) VALUES (99931, 'smoke_upload', 'db()->query("SELECT smoke FROM smoke_missing_table");');
                INSERT INTO ${config.tablePrefix}site_plugin_events (pluginid, evtid) SELECT 99931, id FROM ${config.tablePrefix}system_eventnames WHERE name='OnFileBrowserUpload'`);
            await refreshCache(page);
            await page.goto(config.manager + 'media/browser/evo/browser.php?type=images&folder=smoke-error');
            await waitForIdle(page);
            const uploaded = page.waitForResponse(r => r.request().method() === 'POST' && r.url().includes('evo/api.php'), { timeout: 15000 });
            await page.locator('input[type="file"]').first().setInputFiles({ name: 'b.png', mimeType: 'image/png', buffer: Buffer.from('iVBORw0KGgoAAAANSUhEUgAAAAEAAAABCAYAAAAfFcSJAAAADUlEQVR42mNk+M9QDwADhgGAWjR9awAAAABJRU5ErkJggg==', 'base64') });
            const failed = await uploaded;
            apiErrors.sql = { status: failed.status(), type: failed.headers()['content-type'] };
            await waitForIdle(page);
            apiErrors.row = await page.locator('.evo-fb-upload-row').first().innerText({ timeout: 5000 }).catch(() => '');
        } finally {
            sql(pluginTables);
            appExec(['rm', '-rf', errorDir]);
            await refreshCache(page);
        }
        const jsonError = result => result.status === 500 && result.type === 'application/json; charset=utf-8';
        check('ファイルピッカーの API: 処理の途中の警告と SQL の失敗は、JSON の 500 で返り、画面に理由が出て、システムログに残る',
            apiErrors.image.status === 200 && apiErrors.image.type === 'image/png' && jsonError(apiErrors.warning) && apiErrors.warning.code === 'internal_error'
                && apiErrors.warningLogged && jsonError(apiErrors.sql) && /サーバーでエラーが起きました/.test(apiErrors.row),
            JSON.stringify(apiErrors));

        // ファイルピッカーの権限: ファイルを増やす操作は file_upload、今あるファイルを変える操作は file_edit。
        // 権限はロールの行を書き換えて切り替える（要求のたびに読み直されるので、ログインし直さない）。ウェブユーザーの扱いは画面から作れないので見ない
        {
            const fileRoleId = 99881;
            const permDir = '/var/www/html/content/images/smoke-perm';
            const dropFileRole = () => {
                sql(`DELETE FROM ${config.tablePrefix}user_attributes WHERE internalKey=${fileRoleId};
                    DELETE FROM ${config.tablePrefix}manager_users WHERE id=${fileRoleId};
                    DELETE FROM ${config.tablePrefix}user_roles WHERE id=${fileRoleId}`);
                appExec(['rm', '-rf', permDir]);
            };
            dropFileRole();
            try {
                appExec(['sh', '-c', `mkdir -p ${permDir}/sub && php -r '$i=imagecreatetruecolor(4,4);imagepng($i,"${permDir}/a.png");' && chmod -R 777 ${permDir}`]);
                sql(`CREATE TEMPORARY TABLE smoke_role AS SELECT * FROM ${config.tablePrefix}user_roles WHERE id=3;
                    UPDATE smoke_role SET id=${fileRoleId}, name='smoke file';
                    INSERT INTO ${config.tablePrefix}user_roles SELECT * FROM smoke_role; DROP TEMPORARY TABLE smoke_role;
                    INSERT INTO ${config.tablePrefix}manager_users (id, username, password) VALUES (${fileRoleId}, 'smoke-file', '${passwordHash(config.adminPassword)}');
                    INSERT INTO ${config.tablePrefix}user_attributes (internalKey, fullname, role, email) VALUES (${fileRoleId}, 'smoke file', ${fileRoleId}, 'smoke-file@example.com')`);
                const fp = await login(browser, 'smoke-file', config.adminPassword);
                const token = await fp.locator('meta[name="csrf-token"]').getAttribute('content');
                // 操作ごとの HTTP のコード。成り立たない対象を送るので、権限があるときも（copy・mkdir のほかは）ファイルは変わらない
                const statuses = async () => {
                    const requests = {
                        mkdir: { name: 'made' }, copy: { 'files[]': 'a.png', dest: 'smoke-perm/sub' }, upload: {}, saveCopy: { mode: 'copy' },
                        rename: { target: 'none.png', newName: 'x.png' }, move: { 'files[]': 'none.png', dest: 'smoke-perm/sub' },
                        delete: { 'files[]': 'none.png' }, overwrite: { mode: 'overwrite' },
                    };
                    const result = {};
                    for (const [name, form] of Object.entries(requests)) {
                        const action = { saveCopy: 'saveImage', overwrite: 'saveImage' }[name] || name;
                        const res = await fp.request.post(config.manager + 'media/browser/evo/api.php', { form: { type: 'images', folder: 'smoke-perm', action, csrf_token: token, ...form } });
                        result[name] = res.status() === 403 ? 'x' : 'o';
                    }
                    return Object.values(result).join('');
                };
                const screen = async () => {
                    await fp.goto(config.manager + 'media/browser/evo/browser.php?type=images&folder=smoke-perm');
                    await waitForIdle(fp);
                    const file = fp.locator('.evo-fb-item-file[data-name="a.png"]');
                    await file.locator('[data-role="name"]').click();
                    const bar = await fp.locator('[data-role="selection-actions"] li:not([hidden]) button').evaluateAll(els => els.map(el => el.dataset.action.replace('selection-', '')));
                    await file.locator('[data-role="name"]').press('F2');
                    const renaming = await fp.locator('.evo-fb-rename-input').count();
                    if (renaming) {
                        await fp.keyboard.press('Escape');
                    }
                    const state = await fp.evaluate(() => {
                        const enabled = selector => !document.querySelector(selector).disabled;
                        return {
                            mkdir: enabled('[data-action="mkdir"]'), upload: enabled('[data-action="upload"]'),
                            drag: document.querySelector('.evo-fb-item-file').draggable,
                            icons: document.querySelectorAll('.evo-fb-item [data-role="rename"], .evo-fb-item [data-role="delete"]').length > 0,
                            save: ['copy', 'overwrite'].filter(mode => enabled(`[data-role="edit-mode"][value="${mode}"]`)).join(),
                        };
                    });
                    return { ...state, renaming: renaming > 0, bar: ['edit', 'copy', 'cut', 'rename', 'move', 'delete'].filter(id => bar.includes(id)).join() };
                };
                const expected = {
                    '1/1': ['oooooooo', { mkdir: true, upload: true, drag: true, icons: true, save: 'copy,overwrite', renaming: true, bar: 'edit,copy,cut,rename,move,delete' }],
                    '1/0': ['ooooxxxx', { mkdir: true, upload: true, drag: false, icons: false, save: 'copy', renaming: false, bar: 'edit,copy' }],
                    '0/1': ['xxxxoooo', { mkdir: false, upload: false, drag: true, icons: true, save: 'overwrite', renaming: true, bar: 'edit,cut,rename,move,delete' }],
                    '0/0': ['xxxxxxxx', { mkdir: false, upload: false, drag: false, icons: false, save: '', renaming: false, bar: '' }],
                };
                for (const [perms, [api, view]] of Object.entries(expected)) {
                    const [upload, edit] = perms.split('/');
                    sql(`UPDATE ${config.tablePrefix}user_roles SET file_upload=${upload}, file_edit=${edit} WHERE id=${fileRoleId}`);
                    const gotApi = await statuses();
                    const gotView = await screen();
                    check(`ファイルピッカーの権限: アップロード ${upload}・変更と削除 ${edit} のロールは、できる操作だけが通り、画面にもその操作だけが出る`,
                        gotApi === api && JSON.stringify(gotView) === JSON.stringify(view), JSON.stringify({ gotApi, gotView }));
                }
                await fp.context().close();
            } finally {
                dropFileRole();
            }
        }
        // popover="manual" の行メニュー（子リソースの一覧）: 行のアイコンを押すと開き、別の行では開いたまま動き、外を押すと閉じる
        await page.goto(config.manager + 'index.php?a=120&id=0');
        await waitForIdle(page);
        const rowIcons = page.locator('[data-table="children"] button[data-row-menu]');
        const rowMenuState = () => page.evaluate(() => {
            const m = document.getElementById('cntxm');
            const r = m.getBoundingClientRect();
            return { open: m.matches(':popover-open'), top: Math.round(r.top) };
        });
        await rowIcons.nth(0).click();
        const first = await rowMenuState();
        await rowIcons.nth(1).click();
        const second = await rowMenuState();
        await page.mouse.click(900, 700);
        const after = await rowMenuState();
        check('行メニュー（子リソースの一覧）: 開き、別の行で開いたまま動き、外を押すと閉じる',
            first.open && second.open && second.top !== first.top && !after.open, JSON.stringify({ first, second, after }));
        const pfRes = await page.goto(config.manager + 'index.php?a=74');
        await waitForIdle(page);
        check('プロフィール(a=74): パスワード変更(a=28)のボタンがある', pfRes.status() === 200 && await page.locator('#mainPane #actions a[href="index.php?a=28"]').count() === 1);

        // 2-4. フレンドリー URL で、エイリアスを使わない（friendly_alias_urls=0）とき、エイリアスのパス（use_alias_path）の 1・0 のどちらでも、
        // ページのキャッシュ（表 page_cache。#535）。値はリクエストごとに変わる uniqid() で、同じなら前の表示のキャッシュから返っている
        const cacheIds = '99931,99932,99933,99934,99935';
        const pageCacheTable = `${config.tablePrefix}page_cache`;
        const cacheGet = async (url, headers = {}) => {
            const res = await fetch(config.base + url, { headers: { 'Accept-Language': 'ja', ...headers }, redirect: 'manual' });
            return `${res.status} ${(await res.text()).match(/smoke-cache:[^<]*|$/)[0]}`;
        };
        const cacheRows = where => Number(sql(`SELECT COUNT(*) FROM ${pageCacheTable} WHERE ${where}`));
        const cacheResult = {};
        try {
            sql(`DELETE FROM ${contentTable} WHERE id IN (${cacheIds})`);
            sql(`INSERT INTO ${config.tablePrefix}site_snippets (name, snippet) VALUES ('smoke_cache', 'return "smoke-cache:" . hsc(getv("q", "-")) . ":" . uniqid();')`);
            // ヘッダーの値で、トップページ（ホスト名や言語で切り替えるサイトの形）とログイン中の会員を変えるプラグイン
            sql(`INSERT INTO ${config.tablePrefix}site_plugins (id, name, plugincode) VALUES (99931, 'smoke_cache',
                'if (serverv("HTTP_X_SMOKE_START")) { evo()->config["site_start"] = serverv("HTTP_X_SMOKE_START"); } if (serverv("HTTP_X_SMOKE_MEMBER")) { sessionv("*webValidated", 1); sessionv("*webInternalKey", (int) serverv("HTTP_X_SMOKE_MEMBER")); } if (serverv("HTTP_X_SMOKE_LAZY")) { evo()->snippetCache["smoke_lazy"] = "return 7;"; evo()->snippetCache["smoke_lazyProps"] = ""; header("X-Smoke-Lazy: " . implode(",", [evo()->runSnippet("smoke_lazy"), (int) isset(evo()->snippetCache["smoke_cache"]), evo()->site_start ?? "none"])); }')`);
            sql(`INSERT INTO ${config.tablePrefix}site_plugin_events (pluginid, evtid) SELECT 99931, id FROM ${config.tablePrefix}system_eventnames WHERE name='OnGetConfig'`);
            sql(`INSERT INTO ${contentTable} (id, type, contentType, pagetitle, parent, published, alias, template, content, cacheable, privateweb) VALUES
                (99931, 'document', 'text/html', 'smoke cache', 0, 1, 'smoke-cache', 0, '[[smoke_cache]]', 1, 0),
                (99932, 'document', 'text/html', 'smoke cache off', 0, 1, 'smoke-cache-off', 0, '[[smoke_cache]]', 0, 0),
                (99933, 'document', 'text/html', 'smoke cache private', 0, 1, 'smoke-cache-private', 0, 'smoke-cache:private', 1, 1)`);
            // 本文に書いたトップページの URL（<サイトのURL>index.html の形）は、サイトの URL に直して出す。[!…!] のあるページは出すときに直す
            const startAlias = sql(`SELECT alias FROM ${contentTable} WHERE id=(SELECT setting_value FROM ${config.tablePrefix}system_settings WHERE setting_name='site_start')`);
            sql(`INSERT INTO ${contentTable} (id, type, contentType, pagetitle, parent, published, alias, template, content, cacheable) VALUES
                (99934, 'document', 'text/html', 'smoke start url', 0, 1, 'smoke-start-url', 0, 'smoke-cache:"[(site_url)]${startAlias}.html"', 1),
                (99935, 'document', 'text/html', 'smoke start url 2', 0, 1, 'smoke-start-url-2', 0, 'smoke-cache:"[(site_url)]${startAlias}.html"[!smoke_cache!]', 1)`);
            sql(`INSERT INTO ${config.tablePrefix}document_groups (document_group, document) VALUES (99931, 99933)`);
            await refreshCache(page);
            const url = id => `/index.php?id=${id}`;
            const first = await cacheGet(url(99931));
            cacheResult.same = first === await cacheGet(url(99931)) && first === await cacheGet(url(99931) + '&utm_source=smoke');
            const queries = ['a%26b%3D1', 'a&b=1'].map(q => `${url(99931)}&q=${q}`);
            const byQuery = [await cacheGet(queries[0]), await cacheGet(queries[1])];
            cacheResult.queries = byQuery[0].startsWith('200 smoke-cache:a&amp;b=1:') && byQuery[1].startsWith('200 smoke-cache:a:')
                && byQuery[0] === await cacheGet(queries[0]) && byQuery[1] === await cacheGet(queries[1]);
            const tops = [await cacheGet('/'), await cacheGet('/', { 'X-Smoke-Start': '99931' }), await cacheGet('/')];
            cacheResult.siteStart = tops[1].includes('smoke-cache:') && !tops[0].includes('smoke-cache:') && !tops[2].includes('smoke-cache:');
            const path = '/smoke-cache.html';
            const byMember = [await cacheGet(path), await cacheGet(path, { 'X-Smoke-Member': '99931' }), await cacheGet(path, { 'X-Smoke-Member': '99932' })];
            cacheResult.member = byMember.every(text => text.startsWith('200 smoke-cache:')) && new Set(byMember).size === 3
                && byMember[0] === await cacheGet(path) && byMember[1] === await cacheGet(path, { 'X-Smoke-Member': '99931' });
            const startUrls = [];
            for (const id of [99934, 99934, 99935, 99935]) {
                startUrls.push(await cacheGet(url(id)));
            }
            cacheResult.startUrl = startUrls.every(text => /^200 smoke-cache:"https?:\/\/[^"]+\/"/.test(text) && !text.includes('.html'));
            // スニペットは最初に使うときに読む。外のコードが読み込みの前に $modx->snippetCache へ書いても残り、$modx->設定名 も読める
            const lazy = await fetch(config.base + path, { headers: { 'Accept-Language': 'ja', 'X-Smoke-Lazy': '1' } });
            cacheResult.lazySnippets = lazy.headers.get('x-smoke-lazy') === `7,1,${sql(`SELECT setting_value FROM ${config.tablePrefix}system_settings WHERE setting_name='site_start'`)}`;
            cacheResult.off = await cacheGet(url(99932)) !== await cacheGet(url(99932)) && cacheRows('document_id=99932 AND content IS NOT NULL') === 0;
            const refused = [await cacheGet(url(99933)), await cacheGet(url(99933))];
            cacheResult.private = refused.every(text => !text.includes('private')) && cacheRows('document_id=99933') === 0;
            await cacheGet('/smoke-cache-none-0.html');
            const before = cacheRows('1=1');
            const missing = [await cacheGet('/smoke-cache-none-1.html'), await cacheGet('/smoke-cache-none-2.html')];
            cacheResult.missing = missing.every(text => text.startsWith('404')) && cacheRows('1=1') === before;
            await refreshCache(page);
            cacheResult.cleared = cacheRows('document_id IN (99931, 99932)') === 0 && first !== await cacheGet(url(99931));
        } finally {
            sql(`DELETE FROM ${contentTable} WHERE id IN (${cacheIds})`);
            sql(`DELETE FROM ${config.tablePrefix}document_groups WHERE document_group=99931`);
            sql(`DELETE FROM ${config.tablePrefix}site_snippets WHERE name='smoke_cache'`);
            sql(`DELETE FROM ${config.tablePrefix}site_plugins WHERE id=99931`);
            sql(`DELETE FROM ${config.tablePrefix}site_plugin_events WHERE pluginid=99931`);
            await refreshCache(page);
        }
        check('ページのキャッシュ: 2 回目は同じ内容、クエリ・トップページの切り替え・会員を取り違えない、キャッシュしないページと非公開のページは残さない、404 で行が増えない、トップページの URL を直す、スニペットは使うときに読む、消すと作り直す',
            Object.keys(cacheResult).length === 10 && Object.values(cacheResult).every(Boolean), JSON.stringify(cacheResult));

        // キャッシュを作り直したあとのイベントでも、ユーザーの設定が残る（#2612）。OnSiteRefresh は a=26 の作り直しのあとに動く
        const adminId = sql(`SELECT id FROM ${config.tablePrefix}manager_users WHERE username='${config.adminUser}'`).trim();
        let seenSettings = '';
        try {
            sql(`INSERT INTO ${settingsTable} (setting_name, setting_value) VALUES ('smoke_2612', 'site')`);
            sql(`INSERT INTO ${config.tablePrefix}user_settings (user, setting_name, setting_value) VALUES (${adminId}, 'smoke_2612', 'user')`);
            sql(`INSERT INTO ${config.tablePrefix}site_plugins (id, name, plugincode) VALUES (99931, 'smoke_settings',
                'db()->run("REPLACE INTO [+prefix+]system_settings (setting_name, setting_value) VALUES (?, ?)", ["smoke_2612_seen", evo()->config("smoke_2612") . "|" . evo()->systemConfig("smoke_2612")]);')`);
            sql(`INSERT INTO ${config.tablePrefix}site_plugin_events (pluginid, evtid) SELECT 99931, id FROM ${config.tablePrefix}system_eventnames WHERE name='OnSiteRefresh'`);
            appExec(['php', 'evo.php', 'cache:clear']);
            await refreshCache(page);
            seenSettings = sql(`SELECT setting_value FROM ${settingsTable} WHERE setting_name='smoke_2612_seen'`).trim();
        } finally {
            sql(`DELETE FROM ${settingsTable} WHERE setting_name IN ('smoke_2612', 'smoke_2612_seen')`);
            sql(`DELETE FROM ${config.tablePrefix}user_settings WHERE setting_name='smoke_2612'`);
            sql(`DELETE FROM ${config.tablePrefix}site_plugins WHERE id=99931`);
            sql(`DELETE FROM ${config.tablePrefix}site_plugin_events WHERE pluginid=99931`);
            appExec(['php', 'evo.php', 'cache:clear']);
        }
        check('キャッシュを作り直したあとも、ユーザーの設定が残る', seenSettings === 'user|site', seenSettings);

        // [~id~] の URL（<ID>.html・フォルダーは <ID>/）が、親のある文書でもその文書を開く（#2379）。削除した文書と存在しない ID は 404。
        // 最上位の文書のエイリアスが別の文書の ID と同じでも、[~id~] の URL はその ID の文書を開く。
        // エイリアスを使い、接頭辞（friendly_url_prefix）を付けたときも、最上位の文書・フォルダー・その中の文書を開く（#2382）
        const urlIds = '99921,99922,99923,99924,99925,99926';
        const urlSettings = {
            friendly_urls: '1', friendly_alias_urls: '0', use_alias_path: '',
            make_folders: '1', friendly_url_prefix: '', friendly_url_suffix: '.html', link_tag_url: 'abs',
        };
        const setSetting = (name, value) => sql(`UPDATE ${config.tablePrefix}system_settings SET setting_value='${value.replace(/'/g, "''")}' WHERE setting_name='${name}'`);
        const urlSettingsBefore = Object.keys(urlSettings).map(name => [name, sql(`SELECT setting_value FROM ${config.tablePrefix}system_settings WHERE setting_name='${name}'`)]);
        const idUrls = {};
        try {
            sql(`DELETE FROM ${contentTable} WHERE id IN (${urlIds})`);
            sql(`INSERT INTO ${contentTable} (id, type, contentType, pagetitle, parent, isfolder, published, deleted, alias, template, content) VALUES
                (99921, 'document', 'text/html', 'smoke url top', 0, 1, 1, 0, 'smoke-url-top', 0, 'smoke-url:99921'),
                (99922, 'document', 'text/html', 'smoke url mid', 99921, 1, 1, 0, 'smoke-url-mid', 0, 'smoke-url:99922'),
                (99923, 'document', 'text/html', 'smoke url leaf', 99922, 0, 1, 0, 'smoke-url-leaf', 0, 'smoke-url:99923'),
                (99924, 'document', 'text/html', 'smoke url deleted', 99922, 0, 1, 1, 'smoke-url-deleted', 0, 'smoke-url:99924'),
                (99925, 'document', 'text/html', 'smoke url numeric alias', 0, 0, 1, 0, '99923', 0, 'smoke-url:99925'),
                (99926, 'document', 'text/html', 'smoke url links', 0, 0, 1, 0, 'smoke-url-links', 0,
                    '<i>99921=[~99921~]</i><i>99922=[~99922~]</i><i>99923=[~99923~]</i><i>99924=[~99924~]</i><i>99925=[~99925~]</i><i>99929=[~99929~]</i>')`);
            for (const [name, change] of Object.entries({
                1: { use_alias_path: '1' },
                0: { use_alias_path: '0' },
                prefix: { friendly_alias_urls: '1', use_alias_path: '1', friendly_url_prefix: 'smoke-' },
            })) {
                Object.entries({ ...urlSettings, ...change }).forEach(([key, value]) => setSetting(key, value));
                await refreshCache(page);
                const links = await (await fetch(config.base + '/index.php?id=99926', { headers: { 'Accept-Language': 'ja' } })).text();
                idUrls[name] = {};
                for (const [, id, url] of links.matchAll(/<i>(\d+)=([^<]*)<\/i>/g)) {
                    // 2 回開き、2 回めはページのキャッシュの表（page_cache）から引く
                    const opened = [];
                    for (let n = 0; n < 2; n++) {
                        const res = await fetch(new URL(url, config.base), { headers: { 'Accept-Language': 'ja' }, redirect: 'manual' });
                        const text = await res.text();
                        opened.push(`${res.status}:${(text.match(/smoke-url:\d+/) || ['-'])[0]}`);
                    }
                    idUrls[name][id] = `${url} ${opened.join(',')}`;
                }
            }
        } finally {
            sql(`DELETE FROM ${contentTable} WHERE id IN (${urlIds})`);
            urlSettingsBefore.forEach(([name, value]) => setSetting(name, value));
            await refreshCache(page);
        }
        const expectedIdUrls = {
            99921: '/99921/ 200:smoke-url:99921,200:smoke-url:99921',
            99922: '/99922/ 200:smoke-url:99922,200:smoke-url:99922',
            99923: '/99923.html 200:smoke-url:99923,200:smoke-url:99923',
            99924: '/99924.html 404:-,404:-',
            99925: '/99925.html 200:smoke-url:99925,200:smoke-url:99925',
            99929: '/99929.html 404:-,404:-',
        };
        check('フレンドリー URL（エイリアスを使わない。エイリアスのパスは 1・0）: [~id~] の URL が、親のある文書でもその文書を開く。削除・存在しない ID は 404',
            ['1', '0'].every(aliasPath => JSON.stringify(idUrls[aliasPath]) === JSON.stringify(expectedIdUrls)), JSON.stringify(idUrls));

        const prefixUrls = {
            99921: '/smoke-smoke-url-top/ 200:smoke-url:99921,200:smoke-url:99921',
            99922: '/smoke-url-top/smoke-smoke-url-mid/ 200:smoke-url:99922,200:smoke-url:99922',
            99923: '/smoke-url-top/smoke-url-mid/smoke-smoke-url-leaf.html 200:smoke-url:99923,200:smoke-url:99923',
            99925: '/smoke-99923.html 200:smoke-url:99925,200:smoke-url:99925',
        };
        check('フレンドリー URL（接頭辞つき）: [~id~] の URL が、最上位の文書・フォルダー・その中の文書を開く',
            Object.entries(prefixUrls).every(([id, expected]) => idUrls.prefix[id] === expected), JSON.stringify(idUrls.prefix));

        // 2-5. 「フォルダ内の連番」（automatic_alias=2）で新しい文書に入る番号が、エイリアスの重複の範囲（use_alias_path が 1 なら同じ親、
        // 0 ならサイト全体）で、ほかの文書のエイリアスにも、エイリアスが空の文書の ID にも重ならない（#2378）
        const aliasSettings = { friendly_urls: '1', automatic_alias: '2', use_alias_path: '' };
        const aliasSettingsBefore = Object.keys(aliasSettings).map(name => [name, sql(`SELECT setting_value FROM ${config.tablePrefix}system_settings WHERE setting_name='${name}'`)]);
        const aliasNumbers = {};
        try {
            sql(`DELETE FROM ${contentTable} WHERE id IN (${urlIds})`);
            sql(`INSERT INTO ${contentTable} (id, type, contentType, pagetitle, parent, isfolder, published, alias, template, content) VALUES
                (99921, 'document', 'text/html', 'smoke alias A', 0, 1, 1, 'smoke-alias-a', 0, ''),
                (99922, 'document', 'text/html', 'smoke alias A-1', 99921, 0, 1, '99924', 0, ''),
                (99923, 'document', 'text/html', 'smoke alias B', 0, 1, 1, 'smoke-alias-b', 0, ''),
                (99924, 'document', 'text/html', 'smoke alias B-1', 99923, 0, 1, '99923', 0, ''),
                (99925, 'document', 'text/html', 'smoke alias empty', 0, 0, 1, '', 0, ''),
                (99926, 'document', 'text/html', 'smoke alias A-2', 99921, 0, 1, '', 0, '')`);
            Object.entries(aliasSettings).forEach(([name, value]) => setSetting(name, value));
            for (const aliasPath of ['1', '0']) {
                setSetting('use_alias_path', aliasPath);
                await refreshCache(page);
                aliasNumbers[aliasPath] = {};
                for (const parent of [99921, 99923]) {
                    await page.goto(config.manager + 'index.php?a=4&pid=' + parent);
                    aliasNumbers[aliasPath][parent] = await page.locator('#mainPane [name="alias"]').inputValue();
                }
            }
        } finally {
            sql(`DELETE FROM ${contentTable} WHERE id IN (${urlIds})`);
            aliasSettingsBefore.forEach(([name, value]) => setSetting(name, value));
            await refreshCache(page);
        }
        check('フォルダ内の連番のエイリアス: 重複の範囲で、ほかの文書のエイリアスとも、エイリアスが空の文書の ID とも重ならない',
            JSON.stringify(aliasNumbers) === JSON.stringify({ 1: { 99921: '99925', 99923: '99924' }, 0: { 99921: '99927', 99923: '99927' } }),
            JSON.stringify(aliasNumbers));

        // 2-9. エレメントのゴミ箱（a=149・150）。チャンクを一覧で削除 → 知らせの「元に戻す」→ もう一度削除 → ゴミ箱に出る → 元に戻す →
        // もう一度削除して完全に削除する。削除の権限の無い利用者には、入口を出さず、画面も処理も断る
        {
            const trashChunkId = 99980;
            const trashUserId = 99993;
            const trashChunks = `${config.tablePrefix}site_htmlsnippets`;
            const trashEntries = () => sql(`SELECT COUNT(*) FROM ${config.tablePrefix}element_trash WHERE type='chunk' AND element_id=${trashChunkId}`);
            const trashLive = () => sql(`SELECT COUNT(*) FROM ${trashChunks} WHERE id=${trashChunkId}`);
            const dropTrashFixtures = () => sql(`DELETE FROM ${trashChunks} WHERE id=${trashChunkId};
            DELETE FROM ${config.tablePrefix}manager_users WHERE id=${trashUserId}; DELETE FROM ${config.tablePrefix}user_attributes WHERE internalKey=${trashUserId};
            DELETE FROM ${config.tablePrefix}user_roles WHERE id=${trashUserId}`);
            dropTrashFixtures();
            sql(`INSERT INTO ${trashChunks} (id, name, description, snippet, published, category) VALUES (${trashChunkId}, 'smoke_trash', 'smoke', 'x', 1, 0)`);
            const confirmAndWait = async () => {
                await page.waitForSelector('dialog.evo-dialog[open]', { timeout: 15000 }).catch(() => {});
                await clickAlertOk(page);
                await waitForIdle(page);
            };
            const deleteTrashChunk = async () => {
                await page.goto(config.manager + 'index.php?a=140&q=smoke_trash');
                await waitForIdle(page);
                await page.locator(`#mainPane button[data-row-menu="${trashChunkId}"]`).click();
                await page.locator('#element-menu [data-menu-item="delete"]').click();
                await confirmAndWait();
            };
            const openTrash = async () => {
                await page.goto(config.manager + 'index.php?a=149&type=chunk&q=smoke_trash');
                await waitForIdle(page);
                return page.locator('#mainPane [data-element-trash="chunk"] tbody input[name="batch[]"]');
            };
            await deleteTrashChunk();
            await page.locator('#evoNotice .evo-notice-action').last().click();
            await page.waitForSelector(`#mainPane button[data-row-menu="${trashChunkId}"]`, { timeout: 15000 }).catch(() => {});
            await waitForIdle(page);
            const trashUndone = `${trashLive()}/${trashEntries()}`;
            const trashBack = new URL(page.url()).search;
            check('エレメントのゴミ箱: 削除の知らせの「元に戻す」で戻り、同じ絞り込みの一覧に帰る',
                trashUndone === '1/0' && trashBack.includes('a=140') && trashBack.includes('q=smoke_trash'),
                JSON.stringify({ trashUndone, trashBack }));
            await deleteTrashChunk();
            const trashLink = await page.locator('#mainPane #actions a[href*="a=149"][href*="type=chunk"]').count();
            const trashListed = await (await openTrash()).count();
            await page.locator('#mainPane [data-element-trash] tbody button[data-row-menu]').click();
            await page.locator('#element-trash-menu [data-menu-item="restore"]').click();
            await confirmAndWait();
            const trashRestored = `${trashLive()}/${trashEntries()}`;
            await deleteTrashChunk();
            await (await openTrash()).check();
            await page.locator('#mainPane button[data-element-op="purge"]').click();
            await confirmAndWait();
            const trashPurged = `${trashLive()}/${trashEntries()}`;
            check('エレメントのゴミ箱: 削除したチャンクを元に戻し、完全に削除できる',
                trashLink === 1 && trashListed === 1 && trashRestored === '1/0' && trashPurged === '0/0',
                JSON.stringify({ trashLink, trashListed, trashRestored, trashPurged }));

            sql(`INSERT INTO ${config.tablePrefix}element_trash (type, element_id, name, data, deletedon) VALUES ('chunk', ${trashChunkId}, 'smoke_trash', '{}', 1);
            INSERT INTO ${config.tablePrefix}manager_users (id, username, password) VALUES (${trashUserId}, 'smoke-trash', '${passwordHash(config.adminPassword)}');
            INSERT INTO ${config.tablePrefix}user_attributes (internalKey, fullname, role, email) VALUES (${trashUserId}, 'smoke trash', ${trashUserId}, 'smoke-trash@example.com');
            INSERT INTO ${config.tablePrefix}user_roles (id, name, description, frames, home, view_document, edit_chunk)
                    VALUES (${trashUserId}, 'smoke trash', '', 1, 1, 1, 1)`);
            const trashPage = await login(browser, 'smoke-trash', config.adminPassword);
            await trashPage.goto(config.manager + 'index.php?a=140');
            const deniedLink = await trashPage.locator('a[href*="a=149"]:visible').count();
            const deniedScreen = !(await (await trashPage.request.get(config.manager + 'index.php?a=149&type=chunk')).text()).includes('data-element-trash="chunk"');
            const trashToken = await trashPage.locator('meta[name="csrf-token"]').getAttribute('content');
            await trashPage.request.post(config.manager + 'index.php?a=150&type=chunk&op=empty', { form: { csrf_token: trashToken } });
            const kept = trashEntries();
            await trashPage.context().close();
            check('エレメントのゴミ箱: 削除の権限の無い利用者には、入口を出さず、画面も処理も断る',
                deniedLink === 0 && deniedScreen && kept === '1', JSON.stringify({ deniedLink, deniedScreen, kept }));
            dropTrashFixtures();
        }

        // 2-10. 権限を渡せる範囲と、文書グループの絞り込みを受けない人。管理者でない利用者は、自分の権限に収まるロールだけを扱え、
        // 文書グループで絞られる。管理者が 1 人もいなくなる変更は断る。ロール・利用者・グループ・文書は SQL で作り、最後に消す
        // （role のロール・利用者の管理、設定だけの 3 人と、管理者のロールの 1 人。ロール 1 の行は写しから戻す）
        {
            const t = name => `${config.tablePrefix}${name}`;
            const R = { saverole: 99861, saveuser: 99862, settings: 99863, grantable: 99864, beyond: 99865 };
            const U = { saverole: 99861, saveuser: 99862, settings: 99863, manager: 99866, webmaster: 99867, editor: 99868, none: 99869, peer: 99870, protected: 99871 };
            const G = { a: 99861, b: 99862 };
            const D = { group: 99861, doc: 99861 };
            const userHash = passwordHash(config.adminPassword);
            const userIds = `SELECT id FROM ${t('manager_users')} WHERE username LIKE 'smoke-grant%'`;
            const dropGrantFixtures = () => sql(`DELETE FROM ${t('user_attributes')} WHERE internalKey IN (${userIds});
                DELETE FROM ${t('user_settings')} WHERE user IN (${userIds});
                DELETE FROM ${t('member_groups')} WHERE member IN (${userIds}) OR user_group IN (${G.a},${G.b});
                DELETE FROM ${t('manager_users')} WHERE username LIKE 'smoke-grant%';
                DELETE FROM ${t('user_roles')} WHERE name LIKE 'smoke grant%';
                DELETE FROM ${t('membergroup_names')} WHERE id IN (${G.a},${G.b});
                DELETE FROM ${t('membergroup_access')} WHERE documentgroup=${D.group};
                DELETE FROM ${t('document_groups')} WHERE document_group=${D.group};
                DELETE FROM ${t('documentgroup_names')} WHERE id=${D.group};
                DELETE FROM ${t('site_content')} WHERE id=${D.doc}`);
            // ロールとブロックを、写し（smoke_users）の値に戻す
            const restoreUsers = () => sql(`UPDATE ${t('user_attributes')} ua INNER JOIN ${t('smoke_users')} s ON s.internalKey=ua.internalKey
                SET ua.role=s.role, ua.blocked=s.blocked`);
            dropGrantFixtures();
            // 投稿担当者（ID 3）の写しに、権限を足したロール
            const addRole = (id, name, perms) => sql(`CREATE TEMPORARY TABLE smoke_role AS SELECT * FROM ${t('user_roles')} WHERE id=3;
                UPDATE smoke_role SET id=${id}, name='smoke grant ${name}'${perms.map(p => `, ${p}=1`).join('')};
                INSERT INTO ${t('user_roles')} SELECT * FROM smoke_role; DROP TEMPORARY TABLE smoke_role`);
            addRole(R.saverole, 'saverole', ['edit_role', 'save_role', 'new_role', 'delete_role']);
            addRole(R.saveuser, 'saveuser', ['edit_user', 'save_user', 'new_user', 'delete_user', 'change_password', 'save_password']);
            addRole(R.settings, 'settings', ['settings']);
            addRole(R.grantable, 'grantable', []);
            addRole(R.beyond, 'beyond', ['edit_user']);
            const addUser = (id, name, role) => sql(`INSERT INTO ${t('manager_users')} (id, username, password) VALUES (${id}, 'smoke-grant-${name}', '${userHash}');
                INSERT INTO ${t('user_attributes')} (internalKey, fullname, role, email) VALUES (${id}, 'smoke grant ${name}', ${role}, 'smoke-grant-${name}@example.com')`);
            addUser(U.saverole, 'saverole', R.saverole);
            addUser(U.saveuser, 'saveuser', R.saveuser);
            addUser(U.settings, 'settings', R.settings);
            addUser(U.manager, 'manager', 2);
            addUser(U.webmaster, 'webmaster', 2);
            addUser(U.editor, 'editor', 3);
            addUser(U.none, 'none', 0);
            sql(`INSERT INTO ${t('membergroup_names')} (id, name) VALUES (${G.a}, 'smoke grant A'), (${G.b}, 'smoke grant B')`);

            const settingValue = name => sql(`SELECT setting_value FROM ${t('system_settings')} WHERE setting_name='${name}'`);
            sql(`CREATE TABLE ${t('smoke_settings')} AS SELECT * FROM ${t('system_settings')}`);
            const useUdperms = async value => {
                sql(`REPLACE INTO ${t('system_settings')} (setting_name, setting_value) VALUES ('use_udperms', '${value}')`);
                await refreshCache(page);
            };

            const open = async (p, query) => {
                if (query === 'a=17') {
                    await openSystemSettings(p);
                    return;
                }
                await p.goto(config.manager + 'index.php?' + query);
                await waitForIdle(p);
            };
            // 画面のフォームを読み、[名前, 値] の並びにする。差し戻しで残った入力は、1 回目の表示で使い切る
            const formPairs = async (p, query, form) => {
                await open(p, query);
                await open(p, query);
                return p.evaluate(form => Array.from(new FormData(document.querySelector(form)))
                    .filter(([, value]) => typeof value === 'string'), form);
            };
            const change = (pairs, values) => pairs.filter(([name]) => !(name in values) && !(name.replace(/\[\]$/, '') in values))
                .concat(Object.entries(values).flatMap(([name, value]) => Array.isArray(value)
                    ? value.map(v => [name + '[]', String(v)]) : [[name, String(value)]]));
            const send = async (p, url, pairs = []) => {
                await open(p, 'a=2');
                const token = await p.locator('meta[name="csrf-token"]').getAttribute('content');
                const res = await p.request.post(config.manager + url, {
                    data: new URLSearchParams(change(pairs, { csrf_token: token })).toString(),
                    headers: { 'content-type': 'application/x-www-form-urlencoded' },
                    maxRedirects: 0,
                });
                return { status: res.status(), body: await res.text() };
            };
            // 断って一覧（a=75）へ戻す応答か
            const backToUsers = res => res.status === 200 && res.body.includes('__alertQuit') && res.body.includes('a=75');
            const roleRow = id => sql(`SELECT * FROM ${t('user_roles')} WHERE id=${id}`);
            const rolePerm = (id, name) => sql(`SELECT ${name} FROM ${t('user_roles')} WHERE id=${id}`);
            const roleForm = (p, id) => formPairs(p, id ? `a=35&id=${id}` : 'a=38', 'form.role-form');
            const roleButtons = async (p, id) => {
                await open(p, `a=35&id=${id}`);
                return p.evaluate(() => ({
                    save: document.querySelectorAll('#mainPane #actions li.primary, #mainPane form.role-form input[name="save"]').length,
                    remove: document.querySelectorAll('#mainPane #actions [onclick*="deletedocument"]').length,
                    note: document.querySelectorAll('#mainPane [data-readonly-note]').length,
                }));
            };
            const userState = id => sql(`SELECT * FROM ${t('manager_users')} WHERE id=${id};
                SELECT * FROM ${t('user_attributes')} WHERE internalKey=${id};
                SELECT * FROM ${t('user_settings')} WHERE user=${id} ORDER BY setting_name;
                SELECT user_group FROM ${t('member_groups')} WHERE member=${id} ORDER BY user_group`);
            const userForm = (p, id) => formPairs(p, id ? `a=12&id=${id}` : 'a=11', 'form[name="userform"]');
            const saveUser = async (p, id, values) => send(p, 'index.php?a=32', change(await userForm(p, id), values));
            const attr = (id, column) => sql(`SELECT ${column} FROM ${t('user_attributes')} WHERE internalKey=${id}`);
            const groupsOf = id => sql(`SELECT COALESCE(GROUP_CONCAT(user_group ORDER BY user_group), '') FROM ${t('member_groups')} WHERE member=${id}`);
            const allowedOf = id => sql(`SELECT COALESCE(GROUP_CONCAT(setting_value), '') FROM ${t('user_settings')} WHERE user=${id} AND setting_name='allowed_parents'`);
            const newUser = name => ({
                newusername: `smoke-grant-${name}`, email: `smoke-grant-${name}@example.com`, fullname: `smoke grant ${name}`,
                newpassword: 1, userpassword: 'Sm0ke!grant#2026',
            });
            const exists = name => sql(`SELECT COUNT(*) FROM ${t('manager_users')} WHERE username='smoke-grant-${name}'`);

            try {
                // ロール
                const rp = await login(browser, 'smoke-grant-saverole', config.adminPassword);
                await open(rp, `a=35&id=${R.grantable}`);
                const locked = await rp.evaluate(() => {
                    const box = name => document.querySelector(`form.role-form input.click[data-permission="${name}"]`);
                    const value = name => document.querySelector(`form.role-form input[type="hidden"][name="${name}"]`).value;
                    const before = { beyond: box('edit_user').disabled, held: box('new_document').disabled };
                    document.getElementById('allcheck').click();
                    return { ...before, afterAll: value('edit_user'), heldAll: value('new_document') };
                });
                check('権限を渡せる範囲: 渡せるロールの画面は、持たない権限を押せず「Select all」でも付かない。持つ権限は付けられる',
                    locked.beyond && !locked.held && locked.afterAll === '0' && locked.heldAll === '1', JSON.stringify(locked));
                const grantableSaved = await send(rp, 'index.php?a=36', change(await roleForm(rp, R.grantable), { edit_user: 1, new_document: 0, description: 'smoke' }));
                await open(rp, 'a=86');
                const notice = await rp.locator('dialog.evo-dialog[open]').allInnerTexts();
                const grantableRole = `${rolePerm(R.grantable, 'edit_user')}/${rolePerm(R.grantable, 'new_document')}/${rolePerm(R.grantable, 'description')}`;
                check('権限を渡せる範囲: 渡せるロールの保存は、持たない権限を付けずに保存し、ダイアログで知らせる',
                    grantableRole === '0/0/smoke' && notice.join(' ').includes('edit_user'), JSON.stringify({ grantableRole, notice, status: grantableSaved.status }));
                await send(rp, 'index.php?a=36', change(await roleForm(rp, 0), { name: 'smoke grant new', new_document: 1, edit_document: 1, edit_user: 1 }));
                const made = sql(`SELECT CONCAT(id, '/', edit_user, '/', new_document) FROM ${t('user_roles')} WHERE name='smoke grant new'`);
                const madeId = Number(made.split('/')[0] || 0);
                check('権限を渡せる範囲: 新しいロールは、持つ権限だけが付く', made.endsWith('/0/1'), made);
                const grantableButtons = await roleButtons(rp, R.grantable);
                await send(rp, `index.php?a=37&id=${madeId}`);
                check('権限を渡せる範囲: 渡せるロールには保存・削除のボタンがあり、削除できる',
                    grantableButtons.save === 2 && grantableButtons.remove === 1 && madeId > 0 && roleRow(madeId) === '',
                    JSON.stringify({ grantableButtons, madeId, rest: roleRow(madeId) }));
                for (const [label, id] of [['渡せないロール', R.beyond], ['自分のロール', R.saverole]]) {
                    const buttons = await roleButtons(rp, id);
                    const before = roleRow(id);
                    await send(rp, 'index.php?a=36', change(await roleForm(rp, id), { description: 'changed' }));
                    const afterSave = roleRow(id);
                    await send(rp, `index.php?a=37&id=${id}`);
                    check(`権限を渡せる範囲: ${label}の画面には保存・削除のボタンが無く、理由が 1 行出る`,
                        buttons.save === 0 && buttons.remove === 0 && buttons.note === 1, JSON.stringify(buttons));
                    check(`権限を渡せる範囲: ${label}の保存と削除の送信は断り、行は変わらない`,
                        afterSave === before && roleRow(id) === before, JSON.stringify({ before, afterSave, after: roleRow(id) }));
                }
                await open(rp, 'a=2');
                await rp.context().close();

                // 利用者のロール
                const up = await login(browser, 'smoke-grant-saveuser', config.adminPassword);
                const roleOptions = async query => {
                    await open(up, query);
                    await open(up, query);
                    return up.$$eval('form[name="userform"] select[name="role"] option[value]:not([value=""])', els => els.map(el => Number(el.value)));
                };
                const newOptions = await roleOptions('a=11');
                const editorOptions = await roleOptions(`a=12&id=${U.editor}`);
                const webmasterOptions = await roleOptions(`a=12&id=${U.webmaster}`);
                const selfOptions = await roleOptions(`a=12&id=${U.saveuser}`);
                const offered = list => [1, 2, R.saverole].every(id => !list.includes(id)) && [3, R.saveuser, R.grantable].every(id => list.includes(id));
                check('権限を渡せる範囲: ロールの選択肢は、渡せるロールと、その人の今のロールだけ。自分は今のロールだけ',
                    offered(newOptions) && offered(editorOptions) && webmasterOptions.includes(2) && !webmasterOptions.includes(1)
                    && selfOptions.join() === String(R.saveuser),
                    JSON.stringify({ newOptions, editorOptions, webmasterOptions, selfOptions }));
                const editorBefore = userState(U.editor);
                const denied = await saveUser(up, U.editor, { role: 2 });
                await saveUser(up, 0, { ...newUser('denied'), role: 2 });
                check('権限を渡せる範囲: 渡せないロールを付ける送信は断り、利用者は変わらない・作られない',
                    denied.body.includes('__alertQuit') && userState(U.editor) === editorBefore && exists('denied') === '0',
                    JSON.stringify({ role: attr(U.editor, 'role'), made: exists('denied') }));

                // 渡せないロールの利用者
                await open(up, 'a=75&search=smoke-grant&listmode=1');
                const listed = await up.$$eval('#mainPane [data-table="users"] [data-row-menu]', els => els.map(el => [Number(el.dataset.rowMenu), el.dataset.canDelete ?? '']));
                const canDelete = Object.fromEntries(listed);
                check('権限を渡せる範囲: 一覧では、渡せないロールの利用者は削除できず、ほかは削除できる',
                    canDelete[U.webmaster] === '0' && canDelete[U.saveuser] === '0' && canDelete[U.editor] === '1' && canDelete[U.none] === '1',
                    JSON.stringify(listed));
                await open(up, `a=12&id=${U.webmaster}`);
                const webmasterScreen = await up.evaluate(() => ({
                    save: document.querySelectorAll('#mainPane #actions li.primary, #mainPane form[name="userform"] input[name="save"]').length,
                    remove: document.querySelectorAll('#mainPane #actions [onclick*="deleteuser"]').length,
                    note: document.querySelectorAll('#mainPane [data-readonly-note]').length,
                }));
                check('権限を渡せる範囲: 渡せないロールの利用者の画面は開けて、保存・削除のボタンが無く、理由が 1 行出る',
                    webmasterScreen.save === 0 && webmasterScreen.remove === 0 && webmasterScreen.note === 1, JSON.stringify(webmasterScreen));
                const webmasterBefore = userState(U.webmaster);
                const refused = [];
                for (const values of [{ fullname: 'changed' }, { newpassword: 1, userpassword: 'Sm0ke!changed#2026' }, { blocked: 1 }, { blocked: 0, blockedmode: 1 }]) {
                    refused.push(backToUsers(await saveUser(up, U.webmaster, values)));
                }
                refused.push(backToUsers(await send(up, `index.php?a=33&id=${U.webmaster}`)));
                check('権限を渡せる範囲: 渡せないロールの利用者の保存・削除の送信は断り、一覧へ戻る。行は変わらない',
                    refused.every(Boolean) && userState(U.webmaster) === webmasterBefore, JSON.stringify(refused));
                for (const [label, id] of [['渡せるロール', U.editor], ['ロールの無い', U.none]]) {
                    sql(`UPDATE ${t('user_attributes')} SET blocked=1 WHERE internalKey=${id}`);
                    await saveUser(up, id, { fullname: 'changed', blocked: 0 });
                    const saved = `${attr(id, 'fullname')}/${attr(id, 'blocked')}`;
                    await send(up, `index.php?a=33&id=${id}`);
                    check(`権限を渡せる範囲: ${label}利用者は、保存・ブロックの解除・削除ができる`,
                        saved === 'changed/0' && userState(id) === '', JSON.stringify({ saved, rest: userState(id) }));
                }
                addUser(U.editor, 'editor', 3);
                await saveUser(up, U.saveuser, { role: 3 });
                const ownRole = attr(U.saveuser, 'role');
                // 次の確かめのために、ロールを戻しておく
                sql(`UPDATE ${t('user_attributes')} SET role=${R.saveuser} WHERE internalKey=${U.saveuser}`);
                await saveUser(up, U.saveuser, { fullname: 'smoke grant own' });
                check('権限を渡せる範囲: 自分のロールは変えられない。自分の氏名は保存できる',
                    ownRole === String(R.saveuser) && attr(U.saveuser, 'fullname') === 'smoke grant own',
                    JSON.stringify({ ownRole, fullname: attr(U.saveuser, 'fullname') }));

                // 自分の所属と「許可するリソース」
                await useUdperms(1);
                sql(`INSERT INTO ${t('member_groups')} (user_group, member) VALUES (${G.a}, ${U.saveuser});
                    INSERT INTO ${t('user_settings')} (user, setting_name, setting_value) VALUES (${U.saveuser}, 'allowed_parents', '1')`);
                await open(up, `a=12&id=${U.saveuser}`);
                const ownScreen = await up.evaluate(() => {
                    const boxes = Array.from(document.querySelectorAll('#mainPane input[name="user_groups[]"]'));
                    return {
                        groups: boxes.length > 0 && boxes.every(el => el.disabled),
                        allowed: document.querySelector('#mainPane input[name="allowed_parents"]').disabled,
                        notes: document.querySelectorAll('#mainPane [data-own-access-note]').length,
                    };
                });
                check('権限を渡せる範囲: 自分の画面では、所属と「許可するリソース」の欄が押せず、説明が出る',
                    ownScreen.groups && ownScreen.allowed && ownScreen.notes === 2, JSON.stringify(ownScreen));
                const own = [];
                for (const changed of [{ changed_settings: JSON.stringify(['allowed_parents']) }, {}]) {
                    const pairs = change(await userForm(up, U.saveuser), { user_groups: [G.b], allowed_parents: '2', fullname: 'smoke grant access', ...changed })
                        .filter(([name]) => name !== 'changed_settings' || 'changed_settings' in changed);
                    await send(up, 'index.php?a=32', pairs);
                    own.push(`${groupsOf(U.saveuser)}/${allowedOf(U.saveuser)}/${attr(U.saveuser, 'fullname')}`);
                    sql(`UPDATE ${t('user_attributes')} SET fullname='x' WHERE internalKey=${U.saveuser}`);
                }
                check('権限を渡せる範囲: 自分の所属と「許可するリソース」は送っても変わらず、氏名は保存される',
                    own.join() === Array(2).fill(`${G.a}/1/smoke grant access`).join(), JSON.stringify(own));
                await saveUser(up, U.editor, { user_groups: [G.b], allowed_parents: '2', changed_settings: JSON.stringify(['allowed_parents']) });
                check('権限を渡せる範囲: ほかの利用者の所属と「許可するリソース」は変えられる',
                    groupsOf(U.editor) === String(G.b) && allowedOf(U.editor) === '2', `${groupsOf(U.editor)}/${allowedOf(U.editor)}`);
                await useUdperms(0);
                const profile = await formPairs(up, 'a=74', 'form[name="userform"]');
                await send(up, 'index.php?a=32', change(profile, { fullname: 'smoke grant profile' }));
                await send(up, 'index.php?a=34', [['userpassword', 'Sm0ke!grant#2027']]);
                const hashed = sql(`SELECT password<>'${userHash}' FROM ${t('manager_users')} WHERE id=${U.saveuser}`);
                check('権限を渡せる範囲: プロフィールの保存とパスワードの変更はできる',
                    attr(U.saveuser, 'fullname') === 'smoke grant profile' && hashed === '1', JSON.stringify({ fullname: attr(U.saveuser, 'fullname'), hashed }));
                await up.context().close();

                // 文書グループの機能の切り替え
                const sp = await login(browser, 'smoke-grant-settings', config.adminPassword);
                const switched = [];
                for (const value of [1, 0]) {
                    await useUdperms(value);
                    const pairs = await formPairs(sp, 'a=17', 'form[name="settings"]');
                    const disabled = await sp.$$eval('#evoShellModalBody input[name="use_udperms"]', els => els.length === 2 && els.every(el => el.disabled));
                    await send(sp, 'index.php', change(pairs, { site_name: 'smoke grant site' }));
                    const omitted = settingValue('use_udperms');
                    // 前の保存で設定が変わったので、読み直してから送る
                    await send(sp, 'index.php', change(await formPairs(sp, 'a=17', 'form[name="settings"]'), { use_udperms: 1 - value }));
                    switched.push({ disabled, omitted, sent: settingValue('use_udperms'), expected: String(value) });
                    check(`権限を渡せる範囲: 管理者でない人の設定の保存は、文書グループの機能（${value}）を変えない`,
                        disabled && omitted === String(value) && settingValue('use_udperms') === String(value), JSON.stringify(switched));
                }
                const siteName = settingValue('site_name');
                await send(sp, 'index.php', change(await formPairs(sp, 'a=17', 'form[name="settings"]'), { site_name: 'smoke grant other' }));
                check('権限を渡せる範囲: 管理者でない人も、ほかの設定は保存できる',
                    settingValue('site_name') === 'smoke grant other', `${siteName} -> ${settingValue('site_name')}`);
                // サイドバーのモジュールの区画。実行の権限が無くても、管理できれば「…」から開ける
                const moduleEntrance = async (execute, manage) => {
                    sql(`UPDATE ${t('user_roles')} SET exec_module=${execute}, new_module=${manage}, edit_module=${manage} WHERE id=${R.settings}`);
                    await open(sp, 'a=2');
                    return sp.evaluate(() => [
                        !!document.querySelector('[data-sidebar-show="modules"]'),
                        !!document.querySelector('#modulePane a[href="index.php?a=106"]'),
                    ].join('/'));
                };
                const entrances = [await moduleEntrance(0, 1), await moduleEntrance(0, 0)];
                check('モジュールの入口: 管理の権限だけのロールにも出て、管理も実行もできないロールには出ない',
                    entrances.join(' ') === 'true/true false/false', JSON.stringify(entrances));
                await sp.context().close();

                // 管理者は今のまま
                const ap = await login(browser, 'smoke-grant-manager', config.adminPassword);
                await send(ap, 'index.php?a=36', change(await roleForm(ap, R.grantable), { edit_user: 1 }));
                await send(ap, 'index.php?a=36', change(await roleForm(ap, 0), { name: 'smoke grant admin', edit_user: 1 }));
                const adminRole = sql(`SELECT CONCAT(id, '/', edit_user) FROM ${t('user_roles')} WHERE name='smoke grant admin'`);
                await send(ap, `index.php?a=37&id=${Number(adminRole.split('/')[0] || 0)}`);
                check('権限を渡せる範囲: 管理者は、ロールの保存・作成・削除ができる',
                    rolePerm(R.grantable, 'edit_user') === '1' && adminRole.endsWith('/1')
                    && sql(`SELECT COUNT(*) FROM ${t('user_roles')} WHERE name='smoke grant admin'`) === '0', adminRole);
                await saveUser(ap, 0, { ...newUser('admin1'), role: 1 });
                const admin1 = Number(sql(`SELECT id FROM ${t('manager_users')} WHERE username='smoke-grant-admin1'`) || 0);
                const granted = attr(admin1, 'role');
                await saveUser(ap, admin1, { fullname: 'changed' });
                const altered = attr(admin1, 'fullname');
                await send(ap, `index.php?a=33&id=${admin1}`);
                check('権限を渡せる範囲: 管理者は、ロール 1 を付け、その利用者を保存・削除できる',
                    granted === '1' && altered === 'changed' && userState(admin1) === '', JSON.stringify({ granted, altered }));
                await useUdperms(1);
                await saveUser(ap, U.manager, { user_groups: [G.a], allowed_parents: '1', changed_settings: JSON.stringify(['allowed_parents']) });
                const adminOwn = `${groupsOf(U.manager)}/${allowedOf(U.manager)}`;
                await send(ap, 'index.php', change(await formPairs(ap, 'a=17', 'form[name="settings"]'), { use_udperms: 0 }));
                const adminSwitch = settingValue('use_udperms');
                await saveUser(ap, U.manager, { role: 1 });
                check('権限を渡せる範囲: 管理者は、自分の所属・「許可するリソース」・ロールと、文書グループの機能を変えられる',
                    adminOwn === `${G.a}/1` && adminSwitch === '0' && attr(U.manager, 'role') === '1',
                    JSON.stringify({ adminOwn, adminSwitch, role: attr(U.manager, 'role') }));
                await open(ap, 'a=99');
                const webMenu = await ap.evaluate(() => document.querySelectorAll('#mainPane [data-can-delete]').length);
                check('権限を渡せる範囲: ウェブユーザーの一覧の右クリックは変わらない', webMenu === 0, String(webMenu));
                await open(ap, 'a=2');
                await ap.context().close();

                // 管理者のロールは、ID でなく権限で決まる。ロール 1 の行を書き換えるので、写しを取って戻す
                sql(`CREATE TABLE ${t('smoke_role1')} AS SELECT * FROM ${t('user_roles')} WHERE id=1`);
                const restoreRole1 = () => sql(`DELETE FROM ${t('user_roles')} WHERE id=1;
                    INSERT INTO ${t('user_roles')} SELECT * FROM ${t('smoke_role1')}`);
                addUser(U.protected, 'protected', 1);
                sql(`CREATE TABLE ${t('smoke_users')} AS SELECT internalKey, role, blocked FROM ${t('user_attributes')}`);
                const asName = {};
                for (const name of ['webmaster', 'saveuser', 'saverole', 'protected']) {
                    // saveuser は上の確かめでパスワードを変えている
                    asName[name] = await login(browser, `smoke-grant-${name}`, name === 'saveuser' ? 'Sm0ke!grant#2027' : config.adminPassword);
                }
                const listedUsers = async p => {
                    await open(p, 'a=75&search=smoke-grant&listmode=1');
                    return Object.fromEntries(await p.$$eval('#mainPane [data-table="users"] [data-row-menu]',
                        els => els.map(el => [Number(el.dataset.rowMenu), el.dataset.canDelete ?? ''])));
                };
                const webmasterList = await listedUsers(asName.webmaster);
                const saveuserList = await listedUsers(asName.saveuser);
                check('管理者のロール: 利用者の一覧にはロール 1 の利用者も出て、削除できるのは管理者だけ',
                    webmasterList[U.protected] === '1' && saveuserList[U.protected] === '0' && saveuserList[U.webmaster] === '0' && saveuserList[U.editor] === '1',
                    JSON.stringify({ webmasterList, saveuserList }));
                const userBefore = userState(U.protected);
                await saveUser(asName.saveuser, U.protected, { fullname: 'changed' });
                await send(asName.saveuser, `index.php?a=33&id=${U.protected}`);
                check('管理者のロール: 管理者でない人は、ロール 1 の利用者を保存・削除できない', userBefore !== '' && userState(U.protected) === userBefore);
                const buttons = await roleButtons(asName.saverole, 1);
                const roleBefore = roleRow(1);
                await send(asName.saverole, 'index.php?a=36', change(await roleForm(asName.saverole, 1), { description: 'smoke changed' }));
                check('管理者のロール: 管理者でない人は、ロール 1 を保存できず、ボタンも出ない',
                    buttons.save === 0 && buttons.remove === 0 && buttons.note === 1 && roleBefore !== '' && roleRow(1) === roleBefore, JSON.stringify(buttons));
                restoreRole1();
                sql(`REPLACE INTO ${t('system_settings')} (setting_name, setting_value) VALUES ('warning_visibility', '1')`);
                await refreshCache(page);
                await open(asName.protected, 'a=86');
                const roleLink = await asName.protected.locator('#mainPane a[href="index.php?id=1&a=35"]').count();
                await open(asName.protected, 'a=17');
                const defaults = await asName.protected.$$eval('#evoShellModalBody select[name="default_role"] option', els => els.map(el => el.value));
                await open(asName.protected, 'a=2');
                const warned = (await asName.protected.locator('#mainPane').innerHTML()).includes('特権ロールでログインしています');
                check('管理者のロール: ロール 1 も一覧から編集でき、ロールの初期値に選べ、ログインしても警告は出ない',
                    roleLink === 1 && defaults.includes('1') && !warned, JSON.stringify({ roleLink, defaults, warned }));
                await send(asName.webmaster, 'index.php?a=36', change(await roleForm(asName.webmaster, 1), { description: 'smoke protected' }));
                const adminSaved = rolePerm(1, 'description');
                await send(asName.webmaster, 'index.php?a=37&id=1');
                const usedKept = roleRow(1) !== '';
                sql(`UPDATE ${t('user_attributes')} SET role=2 WHERE role=1`);
                await send(asName.webmaster, 'index.php?a=37&id=1');
                const unusedGone = roleRow(1) === '';
                restoreRole1();
                restoreUsers();
                check('管理者のロール: 管理者は、ロール 1 を保存でき、利用者がいなければ削除できる',
                    adminSaved === 'smoke protected' && usedKept && unusedGone, JSON.stringify({ adminSaved, usedKept, unusedGone }));

                // 管理者が 1 人もいなくなる変更。ほかの管理者は、この間だけブロックする
                const lastState = () => `${attr(U.protected, 'role')}/${attr(U.protected, 'blocked')}/${rolePerm(1, 'access_permissions')}`;
                const adminForm = await userForm(asName.protected, U.protected);
                const adminRoleForm = await roleForm(asName.protected, 1);
                sql(`UPDATE ${t('user_attributes')} SET blocked=1 WHERE internalKey<>${U.protected}`);
                const lastTries = {};
                try {
                    await send(asName.protected, 'index.php?a=32', change(adminForm, { role: 3 }));
                    lastTries.role = lastState();
                    await send(asName.protected, 'index.php?a=32', change(adminForm, { blocked: 1 }));
                    lastTries.blocked = lastState();
                    await send(asName.protected, 'index.php?a=36', change(adminRoleForm, { access_permissions: 0 }));
                    lastTries.permission = lastState();
                    await send(asName.protected, 'index.php?a=32', change(adminForm, { fullname: 'last admin' }));
                    lastTries.fullname = attr(U.protected, 'fullname');
                } finally {
                    restoreUsers();
                }
                check('最後の管理者: ロールの変更・ブロック・ロールの権限を外す保存は断り、ほかの項目は保存できる',
                    lastTries.role === '1/0/1' && lastTries.blocked === '1/0/1' && lastTries.permission === '1/0/1' && lastTries.fullname === 'last admin', JSON.stringify(lastTries));
                await send(asName.protected, 'index.php?a=32', change(adminForm, { role: 3 }));
                check('最後の管理者: ほかに管理者がいれば、自分を管理者でないロールに変えられる', attr(U.protected, 'role') === '3', attr(U.protected, 'role'));
                restoreRole1();
                for (const p of Object.values(asName)) {
                    await open(p, 'a=2');
                    await p.context().close();
                }

                // 文書グループの絞り込み。どのユーザーグループからも届かない文書グループに入れた非公開の文書を使う
                await useUdperms(0);
                sql(`DELETE FROM ${t('member_groups')} WHERE member IN (${U.saverole},${U.editor})`);
                addUser(U.peer, 'peer', 3);
                sql(`INSERT INTO ${t('documentgroup_names')} (id, name, private_memgroup, private_webgroup) VALUES (${D.group}, 'smoke grant docs', 0, 0);
                    CREATE TEMPORARY TABLE smoke_doc AS SELECT * FROM ${t('site_content')} ORDER BY id LIMIT 1;
                    UPDATE smoke_doc SET id=${D.doc}, pagetitle='smoke grant secret', alias='smoke-grant-secret', parent=0, isfolder=0, template=0,
                        published=1, deleted=0, cacheable=1, privateweb=1, privatemgr=1, content='smoke-grant-secret-body';
                    INSERT INTO ${t('site_content')} SELECT * FROM smoke_doc; DROP TEMPORARY TABLE smoke_doc;
                    INSERT INTO ${t('document_groups')} (document_group, document) VALUES (${D.group}, ${D.doc})`);
                sql(`REPLACE INTO ${t('system_settings')} (setting_name, setting_value) VALUES
                    ('tree_show_protected', '0'), ('allow_mgr2web', '0'), ('cache_type', '1'), ('disable_cache_at_login', '0')`);
                await refreshCache(page);
                const sessions = {};
                for (const name of ['saverole', 'peer', 'webmaster']) {
                    sessions[name] = await login(browser, `smoke-grant-${name}`, config.adminPassword);
                }
                const guest = await newPage(browser);
                const publicView = async p => {
                    const res = await p.request.get(`${config.base}/index.php?id=${D.doc}`);
                    return { status: res.status(), secret: (await res.text()).includes('smoke-grant-secret-body') };
                };
                const denied403 = view => !view.secret && view.status === guestView.status;
                await refreshCache(page);
                const guestView = await publicView(guest);
                const bySaverole = await publicView(sessions.saverole);
                const byPeer = await publicView(sessions.peer);
                const byAdmin = await publicView(sessions.webmaster);
                check('文書グループ: 公開側の非公開の文書は、管理者でない人にはログインしていない人と同じ応答で、管理者には出る',
                    !guestView.secret && denied403(bySaverole) && denied403(byPeer) && byAdmin.secret && byAdmin.status === 200,
                    JSON.stringify({ guestView, bySaverole, byPeer, byAdmin }));
                const afterAdmin = [await publicView(guest), await publicView(sessions.saverole), await publicView(sessions.peer)];
                check('文書グループ: 管理者が開いたあとのページキャッシュは、ほかの人には出ない',
                    afterAdmin.every(denied403), JSON.stringify(afterAdmin));
                const toWeb = [];
                sql(`INSERT INTO ${t('member_groups')} (user_group, member) VALUES (${G.a}, ${U.saverole});
                    INSERT INTO ${t('membergroup_access')} (membergroup, documentgroup) VALUES (${G.a}, ${D.group})`);
                for (const value of [1, 0]) {
                    sql(`REPLACE INTO ${t('system_settings')} (setting_name, setting_value) VALUES ('allow_mgr2web', '${value}')`);
                    await refreshCache(page);
                    await open(sessions.saverole, 'a=2');
                    toWeb.push(await publicView(sessions.saverole));
                }
                check('文書グループ: 管理側の所属で届く文書は、allow_mgr2web が有効なときだけ公開側で見える',
                    toWeb[0].secret && denied403(toWeb[1]), JSON.stringify(toWeb));
                sql(`DELETE FROM ${t('member_groups')} WHERE member=${U.saverole};
                    DELETE FROM ${t('membergroup_access')} WHERE documentgroup=${D.group}`);

                const title = () => sql(`SELECT pagetitle FROM ${t('site_content')} WHERE id=${D.doc}`);
                const editForm = await formPairs(sessions.webmaster, `a=27&id=${D.doc}`, 'form#mutate');
                await open(sessions.webmaster, 'a=2');
                const reach = async p => {
                    await open(p, 'a=2');
                    const tree = await p.locator(`#node${D.doc}`).count() > 0;
                    await open(p, 'a=120&id=0');
                    const list = (await p.locator('#mainPane').innerText()).includes('smoke grant secret');
                    await open(p, 'a=71&submitok=1&q=smoke+grant+secret');
                    const search = await p.locator('#mainPane .search-hit-title').count() > 0;
                    await open(p, `a=27&id=${D.doc}`);
                    const edit = await p.locator('#mainPane input[name="pagetitle"]').count() > 0;
                    await send(p, 'index.php', change(editForm, { pagetitle: 'smoke grant saved' }));
                    const save = title() === 'smoke grant saved';
                    // 保存で変わった題名・非公開の印・文書グループを戻す
                    sql(`UPDATE ${t('site_content')} SET pagetitle='smoke grant secret', privateweb=1, privatemgr=1 WHERE id=${D.doc};
                        DELETE FROM ${t('document_groups')} WHERE document=${D.doc};
                        INSERT INTO ${t('document_groups')} (document_group, document) VALUES (${D.group}, ${D.doc})`);
                    await refreshCache(page);
                    await open(p, 'a=2');
                    return [tree, list, search, edit, save].map(Number).join('');
                };
                for (const [value, expected, label] of [[1, { saverole: '00000', peer: '00000', webmaster: '11111' },
                    '管理者でない人は、所属の無い文書グループの文書をツリー・一覧・検索・編集・保存で扱えない'],
                    [0, { saverole: '11111', peer: '11111', webmaster: '11111' }, '機能が無効なら、管理画面ではだれでも扱える']]) {
                    await useUdperms(value);
                    const got = {};
                    for (const name of Object.keys(expected)) {
                        got[name] = await reach(sessions[name]);
                    }
                    check(`文書グループ: ${label}`, JSON.stringify(got) === JSON.stringify(expected), JSON.stringify(got));
                }
                const offView = [await publicView(sessions.saverole), await publicView(sessions.peer), await publicView(sessions.webmaster)];
                check('文書グループ: 機能が無効でも、公開側の非公開の文書は管理者にだけ出る',
                    denied403(offView[0]) && denied403(offView[1]) && offView[2].secret, JSON.stringify(offView));
                for (const p of [...Object.values(sessions), guest]) {
                    await p.context().close();
                }
            } finally {
                sql(`DELETE FROM ${t('system_settings')}; INSERT INTO ${t('system_settings')} SELECT * FROM ${t('smoke_settings')};
                    DROP TABLE ${t('smoke_settings')}`);
                if (sql(`SHOW TABLES LIKE '${t('smoke_users')}'`)) {
                    restoreUsers();
                    sql(`DROP TABLE ${t('smoke_users')}`);
                }
                if (sql(`SHOW TABLES LIKE '${t('smoke_role1')}'`)) {
                    sql(`DELETE FROM ${t('user_roles')} WHERE id=1; INSERT INTO ${t('user_roles')} SELECT * FROM ${t('smoke_role1')};
                        DROP TABLE ${t('smoke_role1')}`);
                }
                dropGrantFixtures();
                await refreshCache(page);
            }
        }

        // 2-11. DB に直接書いた仮パスワード（SQL の SHA2(…,256) と、計算済みの MD5）。違うパスワードは断り、
        // 正しいパスワードでログインでき、保存の値は password_hash() の形に作り直される。失敗は 1 回だけなので、ブロックされない
        {
            const t = name => `${config.tablePrefix}${name}`;
            const tempId = 99880;
            const tempName = 'smoke-temp';
            const dropTemp = () => sql(`DELETE FROM ${t('manager_users')} WHERE id=${tempId};
                DELETE FROM ${t('user_attributes')} WHERE internalKey=${tempId};
                DELETE FROM ${t('user_settings')} WHERE user=${tempId};
                DELETE FROM ${t('manager_login_log')} WHERE username='${tempName}'`);
            const saved = () => sql(`SELECT password FROM ${t('manager_users')} WHERE id=${tempId}`);
            // ログイン画面の送信（login.js）と同じ要求。成功の応答は "Location: …"
            const tryLogin = async password => {
                const loginPage = await newPage(browser);
                try {
                    await loginPage.goto(config.manager);
                    const res = await loginPage.request.post(config.manager + 'processors/login.processor.php', {
                        form: { username: tempName, password, ajax: '1' },
                    });
                    return (await res.text()).startsWith('Location:');
                } finally {
                    await loginPage.context().close();
                }
            };
            // md5 は password の MD5（計算済みの値を貼る手順と同じ形）
            const temp = { password: 'Sm0ke-temp!2026', md5: '41d4164b912d2d90b6937d2319c04232' };
            try {
                for (const [label, value] of [['SQL の SHA2()', `SHA2('${temp.password}', 256)`], ['計算済みの MD5', `'${temp.md5}'`]]) {
                    dropTemp();
                    sql(`INSERT INTO ${t('manager_users')} (id, username, password) VALUES (${tempId}, '${tempName}', ${value});
                        INSERT INTO ${t('user_attributes')} (internalKey, fullname, role, email) VALUES (${tempId}, 'smoke temp', 3, 'smoke-temp@example.com')`);
                    const written = saved();
                    const wrong = await tryLogin(temp.password + 'x');
                    const kept = saved() === written;
                    const right = await tryLogin(temp.password);
                    const rehashed = /^\$(2y|argon2)/.test(saved());
                    const again = await tryLogin(temp.password);
                    check(`仮パスワード（${label}）: 違うパスワードは断り、正しいパスワードでログインでき、今の形のハッシュに作り直す`,
                        !wrong && kept && right && rehashed && again, JSON.stringify({ wrong, kept, right, rehashed, again }));
                }
            } finally {
                dropTemp();
            }
        }

        // 2-12. API トークン。管理画面で発行した値で /api/v1/me と管理画面のユーザー向けのリソースの API を呼べて、セッションは始めず、取り消すと 401
        {
            const t = name => `${config.tablePrefix}${name}`;
            const tokenName = 'smoke api';
            const draftId = 99980;
            const before = sql(`SELECT setting_value FROM ${t('system_settings')} WHERE setting_name='api_enabled'`);
            const me = async token => {
                const res = await fetch(config.base + '/api/v1/me', { headers: { 'X-Api-Token': token } });
                return { status: res.status, cookie: res.headers.get('set-cookie'), body: await res.json() };
            };
            try {
                sql(`REPLACE INTO ${t('system_settings')} (setting_name, setting_value) VALUES ('api_enabled', '1')`);
                await refreshCache(page);
                await page.goto(config.manager + 'index.php?a=151');
                await waitForIdle(page);
                await page.fill('form[data-api-token-issue] input[name="name"]', tokenName);
                await page.click('form[data-api-token-issue] input[type="submit"]');
                const issued = page.locator('dialog.evo-dialog[open]');
                await issued.locator('input[readonly]').waitFor();
                const token = await issued.locator('input[readonly]').inputValue();
                const accepted = await me(token);
                check('API トークン: 発行した値で /api/v1/me が 200 を返し、Set-Cookie を出さない',
                    accepted.status === 200 && accepted.cookie === null && accepted.body.username === config.adminUser,
                    JSON.stringify(accepted));

                sql(`INSERT INTO ${t('site_content')} (id, pagetitle, alias, published, template, content) VALUES
                    (${draftId}, 'smoke api manager', 'smoke-api-manager', 0, 0, '<p>[*pagetitle*]</p>')`);
                const read = async (path, headers) => {
                    const res = await fetch(config.base + '/api/v1/manager/documents' + path, { headers });
                    return {
                        status: res.status, cookie: res.headers.get('set-cookie'), cache: res.headers.get('cache-control'),
                        cors: res.headers.get('access-control-allow-origin'), body: await res.json(),
                    };
                };
                const one = await read(`/${draftId}`, { 'X-Api-Token': token });
                const list = await read('?published=0&sort=-id&per_page=100', { 'X-Api-Token': token });
                check('管理画面のユーザー向けの API: 未公開の文書を、タグを展開せずに 1 件と一覧で読める',
                    one.status === 200 && one.body.content === '<p>[*pagetitle*]</p>' && one.body.published === false
                    && list.status === 200 && (list.body.items || []).some(item => item.id === draftId)
                    && [one, list].every(res => res.cookie === null && res.cache === 'no-store' && res.cors === null),
                    JSON.stringify({ one, list }));
                const anonymous = [await read('', {}), await read(`/${draftId}`, {})];
                check('管理画面のユーザー向けの API: トークンが無ければ 401',
                    anonymous.every(res => res.status === 401 && res.body.error.code === 'unauthorized'),
                    JSON.stringify(anonymous));

                sql(`INSERT INTO ${t('user_settings')} (user, setting_name, setting_value)
                    SELECT id, 'allow_manager_access', '0' FROM ${t('manager_users')} WHERE username='${config.adminUser}'`);
                const locked = [await me(token), await read(`/${draftId}`, { 'X-Api-Token': token })];
                sql(`DELETE FROM ${t('user_settings')} WHERE setting_name='allow_manager_access'
                    AND user=(SELECT id FROM ${t('manager_users')} WHERE username='${config.adminUser}')`);
                const unlocked = await me(token);
                check('API トークン: ユーザーの設定で管理画面へのアクセスを止めると 401、戻すと 200',
                    locked.every(res => res.status === 401 && res.body.error.code === 'unauthorized') && unlocked.status === 200,
                    JSON.stringify({ locked, unlocked }));

                await issued.locator('.evo-dialog-ok').click();
                await waitForIdle(page);
                await page.locator('[data-table="api-tokens"] tr', { hasText: tokenName }).locator('a[data-evo-post]').click();
                await clickAlertOk(page);
                await page.locator('[data-table="api-tokens"] tr', { hasText: tokenName }).waitFor({ state: 'detached' });
                const revoked = await me(token);
                check('API トークン: 取り消すと 401', revoked.status === 401 && revoked.body.error.code === 'unauthorized',
                    JSON.stringify(revoked));
            } finally {
                sql(`DELETE FROM ${t('user_settings')} WHERE setting_name='allow_manager_access'
                        AND user=(SELECT id FROM ${t('manager_users')} WHERE username='${config.adminUser}');
                    DELETE FROM ${t('site_content')} WHERE id=${draftId};
                    DELETE FROM ${t('manager_api_tokens')} WHERE name='${tokenName}';
                    UPDATE ${t('system_settings')} SET setting_value='${before === '1' ? '1' : '0'}' WHERE setting_name='api_enabled'`);
                await refreshCache(page);
            }
        }

        // 2-12b. 状態を変える API（公開・非公開・ゴミ箱・復元）と、管理画面のユーザー向けの API の権限。
        // 絞られる利用者は、許可するリソースがフォルダーの下だけで、文書グループに所属せず、view_unpublished が無い。
        // サイトの設定の allowed_parents（0 = 全体）は、途中のキャッシュの作り直しで利用者の設定が上書きされないことを見るために置く
        {
            const t = name => `${config.tablePrefix}${name}`;
            const ID = { folder: 98200, open: 98201, draft: 98202, secret: 98203, outside: 98204, mixed: 98205, mixedChild: 98206,
                due: 98207, stop: 98208, none: 98299 };
            const limitedId = 98200;
            const names = ['api_enabled', 'use_udperms', 'allowed_parents'];
            const before = names.map(name => [name,
                sql(`SELECT COUNT(*) FROM ${t('system_settings')} WHERE setting_name='${name}'`),
                sql(`SELECT setting_value FROM ${t('system_settings')} WHERE setting_name='${name}'`)]);
            const drop = () => sql(`DELETE FROM ${t('site_content')} WHERE id BETWEEN 98200 AND 98299;
                DELETE FROM ${t('document_groups')} WHERE document_group=${limitedId};
                DELETE FROM ${t('documentgroup_names')} WHERE id=${limitedId};
                DELETE FROM ${t('manager_api_tokens')} WHERE name='smoke state';
                DELETE FROM ${t('user_settings')} WHERE user=${limitedId};
                DELETE FROM ${t('user_attributes')} WHERE internalKey=${limitedId};
                DELETE FROM ${t('manager_users')} WHERE id=${limitedId};
                DELETE FROM ${t('user_roles')} WHERE id=${limitedId};
                DELETE FROM ${t('site_plugin_events')} WHERE pluginid=${limitedId};
                DELETE FROM ${t('site_plugins')} WHERE id=${limitedId}`);
            const rows = () => sql(`SELECT id, published, deleted, publishedby, editedby, editedon FROM ${t('site_content')}
                WHERE id BETWEEN 98200 AND 98299 ORDER BY id`);
            const state = id => sql(`SELECT CONCAT(published, ',', deleted) FROM ${t('site_content')} WHERE id=${id}`);
            let token = {};
            const call = async (user, method, path) => {
                const res = await fetch(`${config.base}/api/v1/manager/documents${path}`, { method, headers: { 'X-Api-Token': token[user] } });
                const text = await res.text();
                let body = null;
                try { body = JSON.parse(text); } catch (e) { body = { raw: text.slice(0, 200) }; }
                return { status: res.status, code: body.error ? body.error.code : '', body, allow: res.headers.get('allow') };
            };
            const is = (res, status, code = '') => res.status === status && res.code === code;
            const operations = id => [['POST', `/${id}/publish`], ['POST', `/${id}/unpublish`], ['DELETE', `/${id}`], ['POST', `/${id}/restore`]];
            try {
                drop();
                sql(`REPLACE INTO ${t('system_settings')} (setting_name, setting_value)
                    VALUES ('api_enabled', '1'), ('use_udperms', '1'), ('allowed_parents', '0')`);
                sql(`CREATE TEMPORARY TABLE smoke_role AS SELECT * FROM ${t('user_roles')} WHERE id=3;
                    UPDATE smoke_role SET id=${limitedId}, name='smoke state', issue_api_token=1, view_unpublished=0;
                    INSERT INTO ${t('user_roles')} SELECT * FROM smoke_role; DROP TEMPORARY TABLE smoke_role`);
                sql(`INSERT INTO ${t('manager_users')} (id, username, password) VALUES (${limitedId}, 'smoke-state', '${passwordHash(config.adminPassword)}');
                    INSERT INTO ${t('user_attributes')} (internalKey, fullname, role, email) VALUES (${limitedId}, 'smoke state', ${limitedId}, 'smoke-state@example.com');
                    INSERT INTO ${t('user_settings')} (user, setting_name, setting_value) VALUES (${limitedId}, 'allowed_parents', '${ID.folder}');
                    INSERT INTO ${t('documentgroup_names')} (id, name, private_memgroup, private_webgroup) VALUES (${limitedId}, 'smoke state', 1, 0);
                    INSERT INTO ${t('document_groups')} (document_group, document) VALUES (${limitedId}, ${ID.secret}), (${limitedId}, ${ID.mixedChild})`);
                const dueAt = Math.floor(Date.now() / 1000) + 12;
                const row = (id, parent, title, { published = 1, privatemgr = 0, pubDate = 0 } = {}) =>
                    `(${id}, ${parent}, '${title}', 'smoke-state-${id}', ${published}, ${published}, 1, ${privatemgr}, ${pubDate}, 0, '')`;
                sql(`INSERT INTO ${t('site_content')} (id, parent, pagetitle, alias, published, publishedby, editedby, privatemgr, pub_date, template, content) VALUES
                    ${[
                        row(ID.folder, 0, 'folder'), row(ID.open, ID.folder, 'open'), row(ID.draft, ID.folder, 'draft', { published: 0 }),
                        row(ID.secret, ID.folder, 'secret', { privatemgr: 1 }), row(ID.outside, 0, 'outside'),
                        row(ID.mixed, ID.folder, 'mixed'), row(ID.mixedChild, ID.mixed, 'child', { privatemgr: 1 }),
                        row(ID.due, 0, 'due', { published: 0, pubDate: dueAt }), row(ID.stop, 0, 'alert'),
                    ].join(',')}`);
                for (const [user, id] of [['admin', sql(`SELECT id FROM ${t('manager_users')} WHERE username='${config.adminUser}'`)], ['limited', limitedId]]) {
                    token[user] = appExec(['sh', '-c', 'php evo.php api-token:issue --user="$1" --name="smoke state" 2>/dev/null', 'sh', String(id)]).split('\n')[0].trim();
                }
                await refreshCache(page);
                await sleep(Math.max(0, (dueAt + 2) * 1000 - Date.now()));

                // 予約を反映する要求でも、利用者の設定で絞る
                const first = await call('limited', 'GET', `/${ID.outside}`);
                const list = await call('limited', 'GET', '?per_page=100');
                const listed = (list.body.items || []).map(item => item.id).sort();
                const readable = [];
                for (const id of [ID.open, ID.draft, ID.secret, ID.outside, ID.none]) {
                    readable.push((await call('limited', 'GET', `/${id}`)).status);
                }
                check('管理画面の API: 許可するリソース・文書グループ・view_unpublished で絞る（予約を反映する要求も。無い ID は開けない文書と同じ 403）',
                    is(first, 403, 'forbidden') && state(ID.due) === '1,0'
                    && JSON.stringify(listed) === JSON.stringify([ID.folder, ID.open, ID.mixed])
                    && JSON.stringify(readable) === JSON.stringify([200, 403, 403, 403, 403]),
                    JSON.stringify({ first, listed, readable, due: state(ID.due) }));

                const untouched = rows();
                const denied = [];
                for (const [method, path] of [...operations(ID.secret), ...operations(ID.outside), ...operations(ID.none),
                    ['POST', `/${ID.draft}/publish`], ['DELETE', `/${ID.mixed}`], ['DELETE', `/${ID.mixed}?with_children=1`]]) {
                    denied.push([method + path, await call('limited', method, path)]);
                }
                check('状態を変える API: 範囲の外の文書・子孫と、無い ID は 403 で、何も変わらない',
                    denied.every(([, res]) => is(res, 403, 'forbidden')) && rows() === untouched,
                    JSON.stringify(denied.filter(([, res]) => !is(res, 403, 'forbidden'))));

                const unpublished = await call('limited', 'POST', `/${ID.open}/unpublish`);
                const republish = await call('limited', 'POST', `/${ID.open}/publish`);
                check('状態を変える API: 非公開にした応答は 1 件の内容を返し、view_unpublished が無ければ公開し直せない',
                    is(unpublished, 200) && unpublished.body.pagetitle === 'open' && unpublished.body.published === false
                    && is(republish, 403, 'forbidden') && state(ID.open) === '0,0',
                    JSON.stringify({ unpublished, republish }));

                const role = set => sql(`UPDATE ${t('user_roles')} SET ${set} WHERE id=${limitedId}`);
                const beforeRole = rows();
                role('publish_document=0, delete_document=0');
                const noRole = [await call('limited', 'POST', `/${ID.folder}/publish`), await call('limited', 'DELETE', `/${ID.folder}`)];
                check('状態を変える API: ロールに権限が無ければ 403',
                    noRole.every(res => is(res, 403, 'forbidden')) && rows() === beforeRole, JSON.stringify(noRole));
                role('publish_document=1, view_document=0');
                const blind = await call('limited', 'POST', `/${ID.folder}/unpublish`);
                check('状態を変える API: view_document が無ければ、応答は ID だけ',
                    is(blind, 200) && JSON.stringify(blind.body) === JSON.stringify({ id: ID.folder }) && state(ID.folder) === '0,0',
                    JSON.stringify(blind));

                // 管理者の 1 巡。ID.mixed は子を 1 つ持つ
                const logId = Number(sql(`SELECT COALESCE(MAX(id), 0) FROM ${t('manager_log')}`));
                const steps = [];
                const step = async (method, path, status, code = '') => {
                    const res = await call('admin', method, path);
                    steps.push({ path: method + path, ok: is(res, status, code), res });
                    return res;
                };
                await step('POST', `/${ID.draft}/publish`, 200);
                const published = rows();
                await step('POST', `/${ID.draft}/publish`, 200);
                const unchanged = rows() === published;
                await step('POST', `/${ID.draft}/unpublish`, 200);
                await step('DELETE', `/${ID.mixed}`, 409, 'has_children');
                await step('DELETE', `/${ID.mixed}?with_children=yes`, 400, 'invalid_parameter');
                const trashed = await step('DELETE', `/${ID.mixed}?with_children=1`, 200);
                await step('DELETE', `/${ID.mixed}`, 409, 'document_deleted');
                await step('POST', `/${ID.mixed}/publish`, 409, 'document_deleted');
                await step('POST', `/${ID.mixed}/unpublish`, 409, 'document_deleted');
                const restored = await step('POST', `/${ID.mixed}/restore`, 200);
                await step('POST', `/${ID.mixed}/restore`, 409, 'document_not_deleted');
                for (const [method, path] of operations(ID.none)) {
                    await step(method, path, 404, 'document_not_found');
                }
                const siteStart = sql(`SELECT setting_value FROM ${t('system_settings')} WHERE setting_name='site_start'`);
                await step('POST', `/${siteStart}/unpublish`, 409, 'protected_page');
                await step('DELETE', `/${siteStart}?with_children=1`, 409, 'protected_page');
                // 子がゴミ箱の中にしか無ければ、with_children は要らない（画面と同じ）
                sql(`UPDATE ${t('site_content')} SET deleted=1, deletedon=1 WHERE id=${ID.mixedChild}`);
                await step('DELETE', `/${ID.mixed}`, 200);
                const logged = sql(`SELECT action, itemid, message FROM ${t('manager_log')} WHERE id>${logId} AND itemid='${ID.mixed}' ORDER BY id`);
                const both = JSON.stringify([ID.mixed, ID.mixedChild]);
                check('状態を変える API: 公開・非公開・削除・復元の 1 巡と、状態が合わないときのエラー',
                    steps.every(s => s.ok) && unchanged && JSON.stringify(trashed.body.trashed) === both
                    && JSON.stringify(restored.body.restored) === both
                    && logged === [['6', 'Deleting resource'], ['63', 'Un-deleting a resource'], ['6', 'Deleting resource']]
                        .map(([action, message]) => `${action}\t${ID.mixed}\t${message} (API)`).join('\n'),
                    JSON.stringify({ failed: steps.filter(s => !s.ok), unchanged, trashed, restored, logged }));

                const wrongMethod = [await call('admin', 'GET', `/${ID.open}/publish`), await call('admin', 'GET', `/${ID.open}/restore`)];
                const head = await fetch(`${config.base}/api/v1/manager/documents/${ID.open}/publish`, { method: 'HEAD', headers: { 'X-Api-Token': token.admin } });
                check('状態を変える API: GET と HEAD は 405',
                    wrongMethod.every(res => is(res, 405, 'method_not_allowed')) && head.status === 405 && state(ID.open) === '0,0',
                    JSON.stringify({ wrongMethod, head: head.status }));

                // 応答を返さずに終わる・画面の警告で止める・例外を投げるプラグイン。止め方は、削除する文書の題名で選ぶ
                const code = `$stop = db()->getValue(db()->select('pagetitle', '[+prefix+]site_content', 'id=' . (int)$id));
                    if ($stop === 'alert') evo()->webAlertAndQuit('smoke stop');
                    if ($stop === 'dump') { alert()->setError(3); alert()->dumpError(); }
                    if ($stop === 'exit') { echo 'smoke'; exit('smoke'); }
                    if ($stop === 'redirect') { header('Location: /'); exit; }
                    if ($stop === 'throw') throw new RuntimeException('smoke stop');
                    if ($stop === 'echo') echo 'smoke';`;
                sql(`INSERT INTO ${t('site_plugins')} (id, name, plugincode) VALUES (${limitedId}, 'smoke_state', '${code.replace(/'/g, "''")}');
                    INSERT INTO ${t('site_plugin_events')} (pluginid, evtid) SELECT ${limitedId}, id FROM ${t('system_eventnames')} WHERE name='OnBeforeDocFormDelete'`);
                await refreshCache(page);
                const stops = [];
                for (const [mode, status, errorCode] of [['alert', 422, 'rejected'], ['dump', 422, 'rejected'], ['exit', 500, 'internal_error'],
                    ['redirect', 500, 'internal_error'], ['throw', 500, 'internal_error']]) {
                    sql(`UPDATE ${t('site_content')} SET pagetitle='${mode}' WHERE id=${ID.stop}`);
                    const res = await call('admin', 'DELETE', `/${ID.stop}`);
                    stops.push({ mode, ok: is(res, status, errorCode) && state(ID.stop) === '1,0' && (mode !== 'alert' || res.body.error.message === 'smoke stop'), res });
                }
                // 管理画面の同じ操作は、今までどおり警告の画面を返す
                sql(`UPDATE ${t('site_content')} SET pagetitle='alert' WHERE id=${ID.stop}`);
                const csrf = await page.evaluate(() => document.querySelector('meta[name="csrf-token"]').getAttribute('content'));
                const screen = await (await page.request.post(`${config.manager}index.php?a=6&id=${ID.stop}`, { form: { csrf_token: csrf } })).text();
                const screenStops = screen.includes('smoke stop') && screen.includes('__alertQuit') && state(ID.stop) === '1,0';
                sql(`UPDATE ${t('site_content')} SET pagetitle='echo' WHERE id=${ID.stop}`);
                const echoed = await call('admin', 'DELETE', `/${ID.stop}`);
                check('状態を変える API: プラグインが止めたら JSON のエラーで何も変えず、echo は応答に混ざらない',
                    stops.every(s => s.ok) && screenStops && is(echoed, 200) && state(ID.stop) === '1,1',
                    JSON.stringify({ failed: stops.filter(s => !s.ok), screenStops, echoed }));

                // キャッシュを書けないとき（削除は書けたあと）も、成功にしない
                // ディレクトリだけを閉じると、今あるファイルは上書きできるので、ファイルも閉じる
                let unwritable;
                try {
                    appExec(['sh', '-c', 'chmod 444 temp/cache/*.php && chmod 555 temp/cache']);
                    unwritable = await call('admin', 'POST', `/${ID.stop}/restore`);
                } finally {
                    appExec(['sh', '-c', 'chmod 777 temp/cache && chmod 666 temp/cache/*.php']);
                }
                check('状態を変える API: キャッシュを書けなければ 500', is(unwritable, 500, 'internal_error'), JSON.stringify(unwritable));
            } finally {
                drop();
                for (const [name, count, value] of before) {
                    sql(count === '0'
                        ? `DELETE FROM ${t('system_settings')} WHERE setting_name='${name}'`
                        : `UPDATE ${t('system_settings')} SET setting_value='${value}' WHERE setting_name='${name}'`);
                }
                await refreshCache(page);
            }
        }

        // 2-13. 公開中のリソースの API。返すのは、ログインしていない人が開ける文書だけ
        {
            const t = name => `${config.tablePrefix}${name}`;
            const ids = { published: 99981, unpublished: 99982, restricted: 99983, expiring: 99984 };
            // 別のフォルダーに同じ別名の文書がある木。別名のパスを使わないと、パスと別名では見分けられない
            const tree = { root: 99985, shopA: 99986, shopB: 99987, newsA: 99988, newsB: 99989 };
            // 開くとスニペットが処理を止める文書。止め方 => [文書の ID, スニペットのコード, 期待するステータス, code]
            const stops = {
                redirect: [99990, "header('Location: /'); exit;", 500, 'internal_error'],
                alert: [99991, "evo()->webAlertAndQuit('smoke stop');", 422, 'rejected'],
            };
            const idList = [...Object.values(ids), ...Object.values(tree), ...Object.values(stops).map(([id]) => id)].join(',');
            const names = ['api_enabled', 'api_public_documents', 'use_alias_path'];
            const before = names.map(name => [name, sql(`SELECT setting_value FROM ${t('system_settings')} WHERE setting_name='${name}'`)]);
            const get = async url => {
                const res = await fetch(config.base + url);
                return { status: res.status, body: await res.json() };
            };
            try {
                sql(`INSERT INTO ${t('site_content')} (id, pagetitle, alias, published, privateweb, template, content) VALUES
                    (${ids.published}, 'smoke api published', 'smoke-api-published', 1, 0, 0, '<p>[*pagetitle*]</p>'),
                    (${ids.unpublished}, 'smoke api unpublished', 'smoke-api-unpublished', 0, 0, 0, ''),
                    (${ids.restricted}, 'smoke api restricted', 'smoke-api-restricted', 1, 1, 0, '')`);
                sql(`INSERT INTO ${t('site_content')} (id, parent, isfolder, pagetitle, alias, published, template, content) VALUES
                    (${tree.root}, 0, 1, 'smoke api tree', 'smoke-api-tree', 1, 0, ''),
                    (${tree.shopA}, ${tree.root}, 1, 'smoke api shop a', 'smoke-api-shop-a', 1, 0, ''),
                    (${tree.shopB}, ${tree.root}, 1, 'smoke api shop b', 'smoke-api-shop-b', 1, 0, ''),
                    (${tree.newsA}, ${tree.shopA}, 0, 'smoke api news a', 'smoke-api-news', 1, 0, ''),
                    (${tree.newsB}, ${tree.shopB}, 0, 'smoke api news b', 'smoke-api-news', 1, 0, '')`);
                const expiresAt = Math.floor(Date.now() / 1000) + 15;
                sql(`INSERT INTO ${t('site_content')} (id, pagetitle, alias, published, unpub_date, template, content) VALUES
                    (${ids.expiring}, 'smoke api expiring', 'smoke-api-expiring', 1, ${expiresAt}, 0, '')`);
                for (const [mode, [id, code]] of Object.entries(stops)) {
                    sql(`INSERT INTO ${t('site_snippets')} (name, snippet) VALUES ('smoke_api_${mode}', '${code.replace(/'/g, "''")}');
                        INSERT INTO ${t('site_content')} (id, pagetitle, alias, published, template, content) VALUES
                        (${id}, 'smoke api ${mode}', 'smoke-api-${mode}', 1, 0, '[!smoke_api_${mode}!]')`);
                }
                sql(`REPLACE INTO ${t('system_settings')} (setting_name, setting_value) VALUES ('api_enabled', '1'), ('api_public_documents', '1'), ('use_alias_path', '0')`);
                await refreshCache(page);
                // 公開終了日を過ぎたあと、公開側のページを開く前に API を読む
                await sleep(Math.max(0, (expiresAt + 2) * 1000 - Date.now()));

                const list = await get('/api/v1/documents?per_page=100&sort=-id');
                const listed = (list.body.items || []).map(item => item.id).filter(id => Object.values(ids).includes(id));
                const total = Number(sql(`SELECT COUNT(*) FROM ${t('site_content')} WHERE published=1 AND deleted=0 AND privateweb=0`));
                check('公開の読み取り API: 一覧と total は、公開中で閲覧を制限していない文書だけ（公開終了日を過ぎた文書も含まない）',
                    list.status === 200 && list.body.total === total && JSON.stringify(listed) === JSON.stringify([ids.published]),
                    JSON.stringify({ status: list.status, total: list.body.total, expected: total, listed }));

                const one = await get(`/api/v1/documents/${ids.published}`);
                const hidden = [await get(`/api/v1/documents/${ids.unpublished}`), await get(`/api/v1/documents/${ids.restricted}`)];
                check('公開の読み取り API: 1 件は本文を展開して返し、未公開と閲覧制限は同じ 404',
                    one.status === 200 && one.body.content === '<p>smoke api published</p>'
                    && hidden.every(res => res.status === 404 && res.body.error.code === 'document_not_found'),
                    JSON.stringify({ one, hidden }));

                const stopped = [];
                for (const [mode, [id, , status, errorCode]] of Object.entries(stops)) {
                    const res = await get(`/api/v1/documents/${id}`);
                    stopped.push({ mode, ok: res.status === status && res.body.error?.code === errorCode, res });
                }
                check('公開の読み取り API: スニペットが転送すると 500、画面の警告で止めると 422',
                    stopped.every(s => s.ok), JSON.stringify(stopped));

                const below = await get(`/api/v1/documents?parent=${tree.root}&depth=2&sort=id`);
                const belowIds = (below.body.items || []).map(item => item.id);
                check('公開の読み取り API: depth の一覧は、別のフォルダーに同じ別名の文書があっても両方返す',
                    below.status === 200 && below.body.total === 4
                    && JSON.stringify(belowIds) === JSON.stringify([tree.shopA, tree.shopB, tree.newsA, tree.newsB]),
                    JSON.stringify({ status: below.status, total: below.body.total, belowIds }));
            } finally {
                sql(`DELETE FROM ${t('site_content')} WHERE id IN (${idList});
                    DELETE FROM ${t('site_snippets')} WHERE name LIKE 'smoke\\_api\\_%'`);
                for (const [name, value] of before) {
                    sql(value === ''
                        ? `DELETE FROM ${t('system_settings')} WHERE setting_name='${name}'`
                        : `UPDATE ${t('system_settings')} SET setting_value='${value}' WHERE setting_name='${name}'`);
                }
                await refreshCache(page);
            }
        }

        await page.context().close();

        // 2-98. サイトのキャッシュの作り直しと同時の要求
        await checkCache(check);

        // 2-99. 下書き（保存・採用・予約・失敗・削除）
        await checkDrafts(browser, check);
        await checkRevisions(browser, check);
        await checkRestore(browser, check);
        await checkManagerManager(browser, check);
        await checkUsers(browser, check);
        await checkPrivateDocs(browser, check);
        await checkDocumentGroups(browser, check);
        await checkManagerUrl(browser, check);
        await checkSettings(browser, check);
        await checkQuickManager(browser, check);
        await checkDbDown(check);
        await checkMissingRow(browser, check);
        await checkDuplicate(browser, check);
        await checkDocManager(browser, check);
        await checkExport(browser, check);
        await checkLogClear(browser, check);
        await checkUnchecked(browser, check);

        // 3. パスワード変更リクエストのメール（mailpit で受け取る）
        await clearMail();
        const anon = await newPage(browser);
        await anon.goto(config.manager + 'index.php?action=send_email&email=' + encodeURIComponent(config.adminEmail));
        const mail = await latestMail();
        check('メール: mailpit に届く', !!mail);
        if (mail) {
            const ct = (mail.headers.match(/^Content-Type:\s*(.*)$/mi) || [])[1] || '';
            check('メール: UTF-8 で、件名と本文が読める', /utf-8/i.test(ct) && /パスワード/.test(mail.msg.Subject) && /パスワード/.test(mail.msg.Text || ''), ct);

            // 4. 再設定リンクをログインしていない状態で開く
            // fmpkey は URL 向けの base64 なので - と _ も含む
            const m = (mail.msg.Text || '').match(/https?:\/\/\S*fmpkey=[A-Za-z0-9_-]+/);
            if (m) {
                const linkPage = await newPage(browser);
                const dialogs = [];
                linkPage.on('dialog', d => { dialogs.push(d.message()); d.accept(); });
                await linkPage.goto(m[0].replace(/^https?:\/\/[^/]+/, config.base));
                await waitForIdle(linkPage);
                const safe = await isSafeModeLogin(linkPage);
                check('再設定リンク: パスワード変更画面(a=28)へ進む', /a=28/.test(linkPage.url()) && dialogs.length === 0 && !safe, `url=${linkPage.url()} dialogs=${dialogs.join('/')}`);
                await linkPage.context().close();
            } else {
                check('再設定リンク: 本文から取り出せる', false);
            }
        }
        await anon.context().close();
    } catch (e) {
        recordFailure('スモークが途中で止まった', e.stack);
        throw e;
    } finally {
        // このスモークが削除した一時のエレメント（id 99900 番台か、名前が smoke で始まる）は、ゴミ箱に残さない
        const smokeTrash = `element_id BETWEEN 99900 AND 99999 OR name LIKE 'smoke%'`;
        sql(`DELETE FROM ${config.tablePrefix}element_trash_relations WHERE trash_id IN (SELECT id FROM ${config.tablePrefix}element_trash WHERE ${smokeTrash});
            DELETE FROM ${config.tablePrefix}element_trash WHERE ${smokeTrash}`);
        await flushFailures();
        await browser.close();
        appExec(['rm', '-f', 'temp/update_check.json', 'temp/update_check.lock']);
    }
    const failed = results.filter(x => !x).length;
    if (failed) {
        reportNetworkChange();
    }
    console.log(`\n${results.length - failed}/${results.length} PASS`);
    process.exit(failed ? 1 : 0);
})().catch(e => {
    console.error('FAIL', e.message);
    reportNetworkChange();
    process.exit(1);
});
