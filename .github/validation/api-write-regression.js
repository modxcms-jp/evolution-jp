// 書き込み API（POST・PATCH /v1/manager/documents）の回帰テスト。次を確かめる。
//   - 送っていない項目（列・TV・文書グループ・下書き）が変わらないこと
//   - 同じ内容の画面の保存（a=5）と、残るもの（行・TV・文書グループ・イベントと渡った値・キャッシュ・ログ・変更履歴）が同じこと
//   - 権限が画面の保存と同じで、値の確かめより先に断ること
//   - 編集中の印・プラグインの止め方・DB の失敗のときの応答
//   NODE_PATH=<作業用>/node_modules node .github/validation/api-write-regression.js
// 検証用の環境だけで動かす。場面の道具（ID 9000 台のデータ・記録用のプラグイン）は document-save-regression.js のものを使い、
// 終わったら消して、システム設定を戻す
const path = require('path');
const { execFileSync } = require('child_process');
const { config, login, appExec } = require('./lib');
const dsr = require('./document-save-regression');

const {
    BASE_SETTINGS, FIXTURES, FIXTURE_SQL, PASSWORD, USERS, EDIT, NEW, PNG, PAST, FUTURE, HELPER,
    assertOnlyTestDocuments, assign, cleanupSql, documentRow, insert, onceCleanup, q, run, save, setup, str, t,
} = dsr;

const API = () => config.base + '/api/v1/manager/documents';
const TOKEN_NAME = 'api write regression';
const SETTINGS = { ...BASE_SETTINGS, api_enabled: 1 };
const PAST_ISO = '2020-01-01T00:00:00+09:00';
const FUTURE_ISO = '2037-01-01T00:00:00+09:00';

Object.assign(USERS, {
    nodel: { id: 9906, role: { delete_document: 0 } },
    nopublish: { id: 9907, role: { publish_document: 0 } },
    noview: { id: 9908, role: { view_unpublished: 0 } },
    noread: { id: 9909, role: { view_document: 0 } },
});

// ddAutoFolders（9002 の下の年・月のフォルダーへ移す）と、編集画面の関数を呼ぶプラグイン。mode.json の指示があるときだけ動く
const EXTRA_PLUGIN = `
$file = MODX_BASE_PATH . 'temp/dsr/mode.json';
if (!is_file($file)) {
    return;
}
// 指示の event は、記録用のプラグインが読むキー。このプラグインの指示は空にする
foreach (json_decode(file_get_contents($file), true) as $action) {
    if ($action['type'] === 'autofolders') {
        require_once MODX_BASE_PATH . 'assets/plugins/managermanager/utilities.inc.php';
        require_once MODX_BASE_PATH . 'assets/plugins/managermanager/widgets/ddautofolders/ddautofolders.php';
        mm_ddAutoFolders('', '', 9002, 'pub_date', 9001, 9001, '1', '1');
    }
    if ($action['type'] === 'screenFunctions') {
        getTmplvars(9003, 9001);
        default_value(9001, 0);
    }
    if ($action['type'] === 'end') {
        if ($action['how'] === 'echo') echo 'noise';
        if ($action['how'] === 'alert') evo()->webAlertAndQuit('api stop');
        if ($action['how'] === 'dump') { alert()->setError(3); alert()->dumpError(); }
        if ($action['how'] === 'exit') exit('noise');
        if ($action['how'] === 'throw') throw new RuntimeException('api stop');
    }
}
`;

// ---- 見る値 ----
const tables = () => {
    const [content, tv, groups, drafts, revisions] = q(
        `SELECT * FROM ${t('site_content')} WHERE id>=9000 ORDER BY id`,
        `SELECT contentid, tmplvarid, value FROM ${t('site_tmplvar_contentvalues')} WHERE contentid>=9000 ORDER BY contentid, tmplvarid`,
        `SELECT document, document_group FROM ${t('document_groups')} WHERE document>=9000 ORDER BY document, document_group`,
        `SELECT * FROM ${t('site_drafts')} WHERE docid>=9000 ORDER BY docid`,
        `SELECT target_id, source, createdby FROM ${t('site_revisions')} WHERE type='document' AND target_id>=9000 ORDER BY id`,
    );
    return { content, tv, groups, drafts, revisions };
};
const same = (a, b) => JSON.stringify(a) === JSON.stringify(b);
// 保存のイベントより後で止まった更新は、変更履歴の変更前の記録を残す（画面と同じ）
const withoutRevisions = state => ({ ...state, revisions: undefined });
const rowOf = (state, id) => state.content.find(row => Number(row.id) === id);
const changedColumns = (before, after) => Object.keys(before).filter(key => before[key] !== after[key]);

// 型（"1" と 1、null と ""）の違いと、実行のたびに変わる時刻をそろえる
function comparable(value, from, to) {
    if (Array.isArray(value)) {
        return value.map(item => comparable(item, from, to));
    }
    if (value && typeof value === 'object') {
        return Object.fromEntries(Object.keys(value).sort().map(key => [key, comparable(value[key], from, to)]));
    }
    if (value === null) {
        return '';
    }
    if (value === false || value === true) {
        return value;
    }
    return String(value)
        .replace(/\b1\d{9}\b/g, n => (Number(n) >= from - 30 && Number(n) <= to + 30 ? '<now>' : n))
        .replace(/\/\d{4}\/\d{2}\/pasted-doc-/g, '/Y/m/pasted-doc-');
}

async function checkApiWrite(browser, check) {
    execFileSync('docker', ['cp', path.join(__dirname, 'document-save-regression.php'), `${config.appContainer}:${HELPER}`]);
    assertOnlyTestDocuments();
    const [settingRows] = q(`SELECT setting_name, setting_value FROM ${t('system_settings')} WHERE setting_name IN (${Object.keys(SETTINGS).map(str).join(',')})`);
    const restoreSettings = [
        `DELETE FROM ${t('system_settings')} WHERE setting_name IN (${Object.keys(SETTINGS).map(str).join(',')})`,
        ...settingRows.map(row => insert('system_settings', row)),
    ];
    const settingsSql = settings => Object.entries({ ...SETTINGS, ...settings })
        .map(([setting_name, setting_value]) => insert('system_settings', { setting_name, setting_value }));
    const tokens = {};
    const sessions = {};
    const extraCleanup = [
        `DELETE FROM ${t('site_drafts')} WHERE docid>=9000`,
        `DELETE FROM ${t('manager_api_tokens')} WHERE name='${TOKEN_NAME}'`,
    ];

    // 場面を作り直す。options は { settings, sql, mode }
    const reset = async (options = {}) => {
        run({
            op: 'reset', mode: options.mode || [],
            sql: [...cleanupSql, `DELETE FROM ${t('site_drafts')} WHERE docid>=9000`,
                `UPDATE ${t('documentgroup_names')} SET private_memgroup=0, private_webgroup=0 WHERE id>=9000`,
                ...FIXTURES().map(row => insert('site_content', row)), `ALTER TABLE ${t('site_content')} AUTO_INCREMENT=1`,
                ...FIXTURE_SQL, ...settingsSql(options.settings), ...(options.sql || [])],
        });
    };

    const call = async (user, method, urlPath, body, headers = {}) => {
        const res = await fetch(API() + urlPath, {
            method,
            // 場面の作り直しの間にサーバーが閉じた接続を使い回さない
            headers: { 'X-Api-Token': tokens[user], Connection: 'close', ...headers },
            body: body === undefined || typeof body === 'string' || Buffer.isBuffer(body) ? body : JSON.stringify(body),
        });
        const text = await res.text();
        let json = null;
        try { json = JSON.parse(text); } catch (e) { json = { raw: text.slice(0, 200) }; }
        return {
            status: res.status, code: json.error ? json.error.code : '', body: json, text,
            cookie: res.headers.get('set-cookie'), cache: res.headers.get('cache-control'),
        };
    };

    const screenSave = async (user, values) => {
        if (!sessions[user]) {
            const page = user === 'admin' ? await login(browser) : await login(browser, `dsr_${user}`, PASSWORD);
            await page.goto(config.manager);
            sessions[user] = { page, token: await page.getAttribute('meta[name="csrf-token"]', 'content') };
        }
        return save(sessions[user].page, sessions[user].token, values);
    };

    try {
        setup();
        q(insert('site_plugins', { id: 9001, name: 'api write extra', plugincode: EXTRA_PLUGIN, moduleguid: '', version: '' }),
            `INSERT INTO ${t('site_plugin_events')} (pluginid, evtid, priority) SELECT 9001, id, 1 FROM ${t('system_eventnames')} WHERE name='OnBeforeDocFormSave'`,
            `UPDATE ${t('user_roles')} SET issue_api_token=1 WHERE id>=9900`, ...extraCleanup, ...settingsSql({}));
        const [admins] = q(`SELECT id FROM ${t('manager_users')} WHERE username=${str(config.adminUser)}`);
        for (const [name, user] of Object.entries(USERS)) {
            const id = user ? user.id : admins[0].id;
            tokens[name] = appExec(['sh', '-c', 'php evo.php api-token:issue --user="$1" --name="$2" 2>/dev/null', 'sh', String(id), TOKEN_NAME])
                .split('\n')[0].trim();
        }
        // CLI の cache:clear のあと、Web の OPcache が basicConfig.php を読み直すまで待つ
        await new Promise(resolve => setTimeout(resolve, 3000));

        await checkUntouched(check, reset, call);
        await checkParity(check, reset, call, screenSave);
        await checkPermissions(check, reset, call, screenSave);
        await checkOthers(check, reset, call);
    } finally {
        run({
            op: 'cleanup',
            sql: [...cleanupSql, ...extraCleanup, ...onceCleanup, ...restoreSettings, `ALTER TABLE ${t('site_content')} AUTO_INCREMENT=1`],
        });
        for (const { page } of Object.values(sessions)) {
            await page.context().close();
        }
    }
}

// ---- 送っていない項目が変わらないこと ----
// 9003 を、送っていない項目が変わると分かる状態にする（前後の空白・画面の保存なら直る値・ほかの文書と重なる別名・既定値と同じ TV）
const RICH = (extra = {}) => ({
    settings: extra.settings,
    mode: extra.mode,
    sql: [
        insert('site_content', documentRow(9003, {
            parent: 9001, alias: 'child', pagetitle: 'dsr rich ', longtitle: ' long ', description: 'desc', introtext: 'intro',
            menutitle: 'menu', link_attributes: 'rel="x"', content: `<p><img src="${PNG}">[*content*]</p>\n`, menuindex: 5,
            editedby: 9901, hidemenu: 1, searchable: 1, cacheable: 1, richtext: 1, contentType: 'text/html', ...extra.row,
        })),
        insert('site_content', documentRow(9010, { parent: 9001, alias: 'child' })),
        ...[[9001, 'def'], [9006, 'other template'], [9004, 'https://example.com/']]
            .map(([tmplvarid, value]) => insert('site_tmplvar_contentvalues', { contentid: 9003, tmplvarid, value })),
        ...(extra.sql || []),
    ],
});

async function checkUntouched(check, reset, call) {
    const patch = async (options, body, user = 'admin') => {
        await reset(options);
        const before = tables();
        const response = await call(user, 'PATCH', '/9003', body);
        return { before, response, after: tables() };
    };
    const onlyTitle = ({ before, response, after }) => response.status === 200
        && changedColumns(rowOf(before, 9003), rowOf(after, 9003)).every(key => ['pagetitle', 'editedon', 'editedby'].includes(key))
        && rowOf(after, 9003).pagetitle === 'x'
        && same(before.content.filter(row => Number(row.id) !== 9003), after.content.filter(row => Number(row.id) !== 9003))
        && same(before.tv, after.tv) && same(before.groups, after.groups) && same(before.drafts, after.drafts);
    const detail = result => JSON.stringify({
        status: result.response.status, body: result.response.body.error,
        columns: changedColumns(rowOf(result.before, 9003), rowOf(result.after, 9003)),
        tv: [result.before.tv, result.after.tv], groups: [result.before.groups, result.after.groups],
    });

    const grouped = [...assign([9003, 9001], [9003, 9003]), `UPDATE ${t('site_content')} SET privatemgr=1 WHERE id=9003`];
    const draft = insert('site_drafts', { docid: 9003, status: 'draft', content: '{"pagetitle":"draft"}', failure_code: '', failure_field: '', editedon: 1, editedby: 1 });
    const cases = [
        ['エイリアスが空（automatic_alias=1）', { row: { alias: '', pagetitle: 'p'.repeat(250) }, settings: { automatic_alias: 1 } }],
        ['エイリアスが空（automatic_alias=2）', { row: { alias: '' }, settings: { automatic_alias: 2 } }],
        ['エイリアスが重なる・TV・下書き', { sql: [draft] }],
        ['変えられない TV', { settings: { use_udperms: 1 }, sql: grouped }, 'full'],
        ['予約中', { row: { published: 0, pub_date: 2114348400, publishedon: 0, publishedby: 0 }, settings: { auto_pub_date: 1 } }],
        ['公開中（auto_pub_date）', { row: { pub_date: 0 }, settings: { auto_pub_date: 1 } }],
        ['非公開', { row: { published: 0, publishedon: 0, publishedby: 0 } }],
        ['公開の権限が無い', { row: { published: 1 }, settings: { auto_pub_date: 1 } }, 'nopublish'],
        ['文書グループ（use_udperms 有効）', { settings: { use_udperms: 1 }, sql: grouped }],
        ['文書グループ（use_udperms 無効）', { sql: grouped }],
        ['サイトのトップ', { settings: { site_start: 9003 } }],
        ['ウェブリンク', { row: { type: 'reference', content: ' 9002\n' } }],
        ['拡張子のエイリアス', { row: { alias: 'style.css', contentType: 'text/html', richtext: 1 } }],
    ];
    const failed = [];
    for (const [name, extra, user] of cases) {
        const result = await patch(RICH(extra), { pagetitle: 'x' }, user);
        if (!onlyTitle(result)) {
            failed.push(`${name}: ${detail(result)}`);
        }
    }
    check(`書き込み API: 題名だけの更新で、ほかの列・TV・文書グループ・下書きが変わらない（${cases.length} 件）`, !failed.length, failed.join(' / '));

    // 1 項目ずつ。[送る値, 一緒に変わってよい列, 場面]
    const derived = ['published', 'pub_date', 'unpub_date', 'publishedon', 'publishedby'];
    const fields = {
        pagetitle: ['x'], longtitle: ['x'], menutitle: ['x'], description: ['x'], introtext: ['x'],
        alias: ['renamed', ['contentType', 'isfolder', 'richtext']], link_attributes: ['x'],
        contentType: ['text/plain', ['richtext']], content: ['<p>x</p>'], type: ['reference', ['content', 'richtext']],
        parent: [9002], template: [9002], menuindex: [7], published: [false, derived], isfolder: [true], hidemenu: [false],
        searchable: [false], cacheable: [false], richtext: [false], donthit: [true], content_dispo: [1],
        pub_date: [FUTURE_ISO, derived], unpub_date: [FUTURE_ISO, derived], tvs: [{ dsr9002: ['c'], dsr9001: null }],
    };
    const wrong = [];
    for (const [field, [value, also = []]] of Object.entries(fields)) {
        const { before, response, after } = await patch(RICH({ sql: grouped, settings: { use_udperms: 1 } }), { [field]: value });
        const columns = changedColumns(rowOf(before, 9003), rowOf(after, 9003));
        const allowed = [field, ...also, 'editedon', 'editedby'];
        const tvChanged = after.tv.filter(row => !before.tv.some(old => same(old, row)))
            .concat(before.tv.filter(row => !after.tv.some(next => same(next, row)))).map(row => Number(row.tmplvarid));
        const tvOk = field === 'tvs' ? tvChanged.every(id => [9001, 9002].includes(id)) && tvChanged.includes(9002) : !tvChanged.length;
        const changed = field === 'tvs' || columns.includes(field);
        if (response.status !== 200 || !changed || !columns.every(column => allowed.includes(column)) || !tvOk || !same(before.groups, after.groups)) {
            wrong.push(`${field}: ${response.status} ${response.code} 列=${columns} TV=${tvChanged}`);
        }
    }
    check(`書き込み API: 1 項目の更新で、送った項目と一緒に変わる項目だけが変わる（${Object.keys(fields).length} 項目）`, !wrong.length, wrong.join(' / '));

    const url = await patch(RICH({ settings: { allow_duplicate_alias: 0 } }), { alias: 'moved', parent: 9002 });
    check('書き込み API: 応答の url は、変えたあとのエイリアスと親のもの',
        url.response.status === 200 && /\/d9002\/moved\.html$/.test(url.response.body.url), JSON.stringify(url.response.body));
    const dup = await patch(RICH(), { parent: 9001, alias: 'child' });
    const other = await patch(RICH({ row: { alias: 'dup' } }), { parent: 9002 });
    check('書き込み API: alias か parent を送ったときは、エイリアスの重なりで 409',
        dup.response.status === 409 && dup.response.code === 'duplicate_alias' && same(dup.before, dup.after)
        && other.response.status === 409 && other.response.code === 'duplicate_alias' && same(other.before, other.after),
        JSON.stringify([dup.response.body, other.response.body]));

    // 今のエイリアスが空の文書の移動は、エイリアスを決めない
    const moved = [];
    for (const automatic of [1, 2]) {
        const { before, response, after } = await patch(
            RICH({ row: { alias: '', pagetitle: 'p'.repeat(250) }, settings: { automatic_alias: automatic } }), { parent: 9002 });
        const columns = changedColumns(rowOf(before, 9003), rowOf(after, 9003));
        if (response.status !== 200 || rowOf(after, 9003).alias !== ''
            || !columns.every(column => ['parent', 'editedon', 'editedby'].includes(column))) {
            moved.push(`automatic_alias=${automatic}: ${response.status} ${response.code} 列=${columns}`);
        }
    }
    check('書き込み API: エイリアスが空の文書の移動は、エイリアスを決めない', !moved.length, moved.join(' / '));

    // プラグインが、送っていない項目と TV を変えると保存される
    const plugin = await patch({ ...RICH(), mode: [
        { event: 'OnBeforeDocFormSave', type: 'set', key: 'doc_vars', values: { longtitle: 'by plugin' } },
        { event: 'OnBeforeDocFormSave', type: 'set', key: 'tv_vars', values: { 9007: 'by plugin' } },
    ] }, { pagetitle: 'x' });
    check('書き込み API: プラグインが doc_vars・tv_vars で変えた値は、送っていない項目も保存する',
        plugin.response.status === 200 && rowOf(plugin.after, 9003).longtitle === 'by plugin'
        && plugin.after.tv.some(row => Number(row.tmplvarid) === 9007 && row.value === 'by plugin')
        && rowOf(plugin.after, 9003).description === 'desc', JSON.stringify(plugin.response.body));
}

// ---- 画面の保存と API の一致 ----
const NEW_TVS = { tv9001: 'def', tv9004: '', tv9004_prefix: '--', tv9005: '', tv9007: '' };
const NEW_BODY = { parent: 9001, template: 9001, pagetitle: 'dsr new', menuindex: 1, content: '<p>new</p>', published: true };

async function checkParity(check, reset, call, screenSave) {
    let scheduled = false;
    const snapshot = async (options, act) => {
        await reset(options);
        if (scheduled) {
            // 前の場面の予約の時刻を書いた basicConfig.php を、Web の OPcache が持っていることがある
            await new Promise(resolve => setTimeout(resolve, 2500));
        }
        const from = Math.floor(Date.now() / 1000);
        const state = run({ op: 'before' });
        await act();
        const after = run({ op: 'after', state });
        const to = Math.floor(Date.now() / 1000);
        scheduled = Number(after.cache.refreshTime) > 0;
        return comparable({
            content: after.content, tv: after.tv, groups: after.groups, files: after.files, cache: after.cache,
            revisions: after.revisions.map(row => ({ ...row, content: undefined })),
            log: after.managerLog.map(row => ({ action: row.action, message: row.message.replace(/ \(API\)$/, '') })),
            events: after.events.map(({ event, params, docid, globalId }) => ({ event, params, docid, globalId })),
        }, from, to);
    };
    const folders = { mode: [{ event: '', type: 'autofolders' }] };
    const ud = { settings: { use_udperms: 1 }, sql: assign([9001, 9001], [9001, 9003], [9003, 9001]) };
    const set = (key, values) => ({ mode: [{ event: 'OnBeforeDocFormSave', type: 'set', key, values }] });
    const create = (screen, body, options = {}) => [
        { ...NEW_TVS, ...screen }, ['POST', '', { ...NEW_BODY, ...body }], options,
    ];
    const update = (screen, body, options = {}) => [EDIT(screen), ['PATCH', '/9003', body], options];
    const cases = [
        ['作成: フォルダーの下', ...create(NEW({}), {})],
        ['作成: 公開（auto_pub_date）', ...create(NEW({}), {}, { settings: { auto_pub_date: 1 } })],
        ['作成: 最上位', ...create(NEW({ parent: '0' }), { parent: 0 })],
        ['作成: 文書グループのある親の下', ...create(NEW({ 'document_groups[]': ['9001,0', '9003,0'] }), {}, ud)],
        ['作成: ウェブリンク', ...create(NEW({ type: 'reference', ta: undefined, content: 'https://example.com/' }),
            { type: 'reference', content: 'https://example.com/' })],
        ['作成: .css のエイリアス', ...create(NEW({ alias: 'style.css' }), { alias: 'style.css' })],
        ['作成: data: の画像', ...create(NEW({ ta: `<p><img src="${PNG}"></p>` }), { content: `<p><img src="${PNG}"></p>` })],
        ['作成: [*content*] を含む本文', ...create(NEW({ ta: '<p>[*content*]</p>' }), { content: '<p>[*content*]</p>' })],
        ['作成: TV', ...create({ ...NEW({}), tv9001: 'one', 'tv9002[]': ['a', 'c'], tv9004: 'https://example.com/x' },
            { tvs: { dsr9001: 'one', dsr9002: ['a', 'c'], dsr9004: 'https://example.com/x' } })],
        ['作成: 公開日が未来', ...create(NEW({ pub_date: FUTURE, published: '0' }), { pub_date: FUTURE_ISO, published: false })],
        ['作成: ddAutoFolders', ...create(NEW({ pub_date: PAST }), { pub_date: PAST_ISO }, folders)],
        ['更新: 題名', ...update({ pagetitle: 'dsr changed' }, { pagetitle: 'dsr changed' })],
        ['更新: 本文', ...update({ ta: '<p>changed</p>' }, { content: '<p>changed</p>' })],
        ['更新: エイリアス', ...update({ alias: 'renamed' }, { alias: 'renamed' })],
        ['更新: 親', ...update({ parent: '9002' }, { parent: 9002 })],
        ['更新: テンプレート', ...update({ template: '9002', tv9006: '' }, { template: 9002 })],
        ['更新: TV', ...update({ tv9001: 'z', 'tv9002[]': ['c'] }, { tvs: { dsr9001: 'z', dsr9002: ['c'] } })],
        ['更新: 公開日が未来', ...update({ pub_date: FUTURE }, { pub_date: FUTURE_ISO })],
        ['更新: 公開日が過去', ...update({ pub_date: PAST }, { pub_date: PAST_ISO })],
        ['更新: 公開終了日が過去', ...update({ unpub_date: PAST }, { unpub_date: PAST_ISO })],
        ['更新: 非公開', ...update({ published: '0' }, { published: false })],
        ['更新: 文書グループのある文書', ...update({ pagetitle: 'x', 'document_groups[]': ['9001,0'] }, { pagetitle: 'x' }, ud)],
        ['プラグイン: 題名を変える（作成）', ...create(NEW({}), {}, set('doc_vars', { pagetitle: 'by plugin' }))],
        ['プラグイン: 親を変える（作成）', ...create(NEW({}), {}, set('doc_vars', { parent: 9002 }))],
        ['プラグイン: TV を変える（作成）', ...create(NEW({}), {}, set('tv_vars', { 9001: 'by plugin' }))],
        ['プラグイン: 題名を変える（更新）', ...update({}, {}, set('doc_vars', { pagetitle: 'by plugin' }))],
        ['プラグイン: 親を変える（更新）', ...update({ pagetitle: 'x' }, { pagetitle: 'x' }, set('doc_vars', { parent: 9002 }))],
        ['プラグイン: TV を変える（更新）', ...update({}, {}, set('tv_vars', { 9001: false, 9007: 'by plugin' }))],
        ['プラグイン: ddAutoFolders（更新）', ...update({ pub_date: PAST }, { pub_date: PAST_ISO }, folders)],
        ['プラグイン: 編集画面の関数を呼ぶ', ...update({ pagetitle: 'x' }, { pagetitle: 'x' }, { mode: [{ event: '', type: 'screenFunctions' }] })],
    ];
    // ログインの記録が、比べる管理操作ログに入らないように、先にログインする
    await reset({});
    await screenSave('admin', EDIT({}));
    const failed = [];
    for (const [name, screen, [method, urlPath, body], options] of cases) {
        const byScreen = await snapshot(options, () => screenSave('admin', screen));
        let response;
        const byApi = await snapshot(options, async () => { response = await call('admin', method, urlPath, body); });
        // 画面の保存が何も書かない場面は、比べても意味がないので失敗にする
        const saved = byScreen.events.some(event => event.event === 'OnDocFormSave');
        if (response.status !== (method === 'POST' ? 201 : 200) || !saved || !same(byScreen, byApi)) {
            const keys = Object.keys(byScreen).filter(key => !same(byScreen[key], byApi[key]));
            failed.push(`${name}: ${response.status} ${response.code} 違い=${keys} ${keys.length ? firstDifference(byScreen[keys[0]], byApi[keys[0]], keys[0]) : ''}`);
        }
    }
    check(`書き込み API: 画面の保存と残るものが同じ（${cases.length} 件）`, !failed.length, failed.join(' / '));
}

function firstDifference(a, b, at) {
    if (a && b && typeof a === 'object' && typeof b === 'object') {
        for (const key of new Set([...Object.keys(a), ...Object.keys(b)])) {
            if (!same(a[key], b[key])) {
                return firstDifference(a[key], b[key], `${at}.${key}`);
            }
        }
    }
    return `${at}: 画面=${JSON.stringify(a)?.slice(0, 120)} API=${JSON.stringify(b)?.slice(0, 120)}`;
}

// ---- 権限 ----
async function checkPermissions(check, reset, call, screenSave) {
    const ud = { use_udperms: 1 };
    const hidden = [...assign([9003, 9002], [9002, 9002]), `UPDATE ${t('site_content')} SET privatemgr=1 WHERE id IN (9002, 9003)`];
    const unpublished = `UPDATE ${t('site_content')} SET published=0, publishedon=0, publishedby=0 WHERE id=9003`;
    const draft = insert('site_drafts', { docid: 9003, status: 'draft', content: '{"pagetitle":"draft"}', failure_code: '', failure_field: '', editedon: 1, editedby: 1 });
    const edit = { pagetitle: 'x' };
    const make = { parent: 9001, template: 9001, pagetitle: 'dsr new' };
    // [名前, 利用者, 場面, 画面の保存, API, 許すか]
    const cases = [
        ['管理者: 作成', 'admin', {}, NEW({}), ['POST', '', make], true],
        ['管理者: 更新', 'admin', {}, EDIT(edit), ['PATCH', '/9003', edit], true],
        ['save_document なし: 作成', 'nosave', {}, NEW({}), ['POST', '', make], false],
        ['save_document なし: 更新', 'nosave', {}, EDIT(edit), ['PATCH', '/9003', edit], false],
        ['new_document なし: 作成', 'nonew', {}, NEW({}), ['POST', '', make], false],
        ['new_document なし: 更新', 'nonew', {}, EDIT(edit), ['PATCH', '/9003', edit], true],
        ['publish_document なし: 作成', 'nopublish', {}, NEW({}), ['POST', '', make], true],
        ['publish_document なし: 更新', 'nopublish', {}, EDIT(edit), ['PATCH', '/9003', edit], true],
        ['view_unpublished なし: ほかの人の未公開', 'noview', { sql: [unpublished] }, EDIT(edit), ['PATCH', '/9003', edit], false],
        ['view_unpublished なし: 公開中', 'noview', {}, EDIT(edit), ['PATCH', '/9003', edit], true],
        ['文書グループの外の文書', 'full', { settings: ud, sql: hidden }, EDIT(edit), ['PATCH', '/9003', edit], false],
        ['文書グループの外の親への作成', 'full', { settings: ud, sql: hidden }, NEW({ parent: '9002' }), ['POST', '', { ...make, parent: 9002 }], false],
        ['文書グループの外の親への移動', 'full', { settings: ud, sql: assign([9002, 9002]).concat(`UPDATE ${t('site_content')} SET privatemgr=1 WHERE id=9002`) },
            EDIT({ parent: '9002' }), ['PATCH', '/9003', { parent: 9002 }], false],
        ['許可するリソースの中: 作成', 'parents', {}, NEW({}), ['POST', '', make], true],
        ['許可するリソースの外: 作成', 'parents', {}, NEW({ parent: '9002' }), ['POST', '', { ...make, parent: 9002 }], false],
        ['許可するリソースの外: 更新', 'parents', {}, EDIT({ id: '9005', alias: 'dup', parent: '9002' }), ['PATCH', '/9005', edit], false],
        ['許可するリソースの外: 移動', 'parents', {}, EDIT({ parent: '9002' }), ['PATCH', '/9003', { parent: 9002 }], false],
        ['最上位への作成（udperms_allowroot 無効）', 'full', { settings: ud }, NEW({ parent: '0' }), ['POST', '', { ...make, parent: 0 }], false],
        ['最上位への移動（udperms_allowroot 無効）', 'full', { settings: ud }, EDIT({ parent: '0' }), ['PATCH', '/9003', { parent: 0 }], false],
    ];
    const failed = [];
    for (const [name, user, options, screen, [method, urlPath, body], allowed] of cases) {
        const saved = async act => {
            await reset(options);
            const before = tables();
            const response = await act();
            return { response, changed: !same(before, tables()) };
        };
        const byScreen = await saved(() => screenSave(user, screen));
        const byApi = await saved(() => call(user, method, urlPath, body));
        const expected = allowed ? [200, 201].includes(byApi.response.status) : byApi.response.status === 403 && byApi.response.code === 'forbidden';
        if (byScreen.changed !== allowed || byApi.changed !== allowed || !expected) {
            failed.push(`${name}: 画面=${byScreen.changed} API=${byApi.response.status} ${byApi.response.code} ${byApi.changed}`);
        }
    }
    check(`書き込み API: 権限が画面の保存と同じで、断ったときは何も変わらない（${cases.length} 件）`, !failed.length, failed.join(' / '));

    const refused = async (user, options, method, urlPath, body) => {
        await reset(options);
        const before = tables();
        const response = await call(user, method, urlPath, body);
        return { response, unchanged: same(before, tables()) };
    };
    const forbidden = [];
    const long = 'x'.repeat(300);
    for (const [name, user, options, method, urlPath, body] of [
        ['公開の項目: 公開の作成', 'nopublish', {}, 'POST', '', { ...make, published: true }],
        ['公開の項目: 非公開の指定', 'nopublish', {}, 'PATCH', '/9003', { published: false }],
        ['公開の項目: 公開日', 'nopublish', {}, 'PATCH', '/9003', { pub_date: null }],
        ['公開の項目: 公開終了日と重なる別名', 'nopublish', {}, 'PATCH', '/9003', { unpub_date: FUTURE_ISO, alias: 'd9001', parent: 0 }],
        ['下書き: publish_document なし', 'nopublish', { sql: [draft] }, 'PATCH', '/9003', edit],
        ['開けない文書: 重なる別名', 'full', { settings: ud, sql: hidden }, 'PATCH', '/9003', { alias: 'd9001', parent: 0 }],
        ['開けない文書: 長すぎる値', 'full', { settings: ud, sql: hidden }, 'PATCH', '/9003', { pagetitle: long }],
        ['開けない文書: 型違い', 'full', { settings: ud, sql: hidden }, 'PATCH', '/9003', { pagetitle: 1 }],
        ['開けない文書: 壊れた JSON', 'full', { settings: ud, sql: hidden }, 'PATCH', '/9003', '{'],
        ['無い ID', 'full', { settings: ud }, 'PATCH', '/9099', edit],
        ['開けない親: 長すぎる値と重なる別名', 'full', { settings: ud, sql: hidden }, 'POST', '', { ...make, parent: 9002, alias: 'dup', pagetitle: long }],
        ['開けない親への移動: 重なる別名', 'parents', {}, 'PATCH', '/9003', { parent: 9002, alias: 'dup' }],
        ['view_unpublished なし: 無い ID', 'noview', {}, 'PATCH', '/9099', edit],
    ]) {
        const { response, unchanged } = await refused(user, options, method, urlPath, body);
        if (response.status !== 403 || response.code !== 'forbidden' || !unchanged) {
            forbidden.push(`${name}: ${response.status} ${response.code} ${unchanged}`);
        }
    }
    check('書き込み API: 扱えない文書・公開の項目は、値の確かめより先に 403', !forbidden.length, forbidden.join(' / '));

    await reset({ sql: [draft] });
    const before = tables();
    const withDraft = await call('admin', 'PATCH', '/9003', edit);
    check('書き込み API: 下書きのある文書は、公開の権限があれば更新でき、下書きは変わらない',
        withDraft.status === 200 && withDraft.body.has_draft === true && same(before.drafts, tables().drafts), JSON.stringify(withDraft.body));

    await reset({ settings: ud, sql: hidden.slice(0, 0) });
    const tvBefore = tables().tv;
    const read = await call('full', 'GET', '/9003');
    const write = await call('full', 'PATCH', '/9003', { tvs: { dsr9005: 'z' } });
    const kept = await call('full', 'PATCH', '/9003', { pagetitle: 'x', tvs: { dsr9001: 'z' } });
    check('書き込み API: 変えられない TV は応答に出ず、書くと 400 で、値は残る',
        read.status === 200 && !('dsr9005' in read.body.tvs) && write.status === 400 && write.code === 'invalid_parameter' && kept.status === 200
        && tables().tv.some(row => Number(row.tmplvarid) === 9005 && row.value === tvBefore.find(old => Number(old.tmplvarid) === 9005).value),
        JSON.stringify([read.body.tvs, write.body, kept.status]));
}

// ---- そのほか ----
async function checkOthers(check, reset, call) {
    const edit = { pagetitle: 'x' };
    const make = { parent: 9001, template: 9001, pagetitle: 'dsr new' };
    const attempt = async (options, method, urlPath, body) => {
        await reset(options);
        const before = tables();
        const response = await call('admin', method, urlPath, body);
        const after = tables();
        return { response, unchanged: same(withoutRevisions(before), withoutRevisions(after)) };
    };
    const table = async (name, rows) => {
        const failed = [];
        for (const [label, status, code, options, method, urlPath, body] of rows) {
            const { response, unchanged } = await attempt(options, method, urlPath, body);
            const ok = response.status === status && response.code === code && response.cookie === null && response.cache === 'no-store'
                && (status < 400 || unchanged);
            if (!ok) {
                failed.push(`${label}: ${response.status} ${response.code} ${unchanged}`);
            }
        }
        check(`${name}（${rows.length} 件）`, !failed.length, failed.join(' / '));
    };

    await table('書き込み API: 入力の確かめ（空の本文・型・知らない項目・列に入らない値）', [
        ['空の本文', 400, 'invalid_json', {}, 'PATCH', '/9003', ''],
        ['配列', 400, 'invalid_json', {}, 'PATCH', '/9003', '[]'],
        ['深すぎる', 400, 'invalid_json', {}, 'PATCH', '/9003', '{"tvs":{"a":[[[[[[[[1]]]]]]]]}}'],
        ['UTF-8 でない', 400, 'invalid_json', {}, 'PATCH', '/9003', Buffer.from([0x7b, 0x22, 0x61, 0x22, 0x3a, 0x22, 0xff, 0x22, 0x7d])],
        ['知らない項目', 400, 'invalid_parameter', {}, 'PATCH', '/9003', { pagetitel: 'x' }],
        ['読むだけの項目', 400, 'invalid_parameter', {}, 'PATCH', '/9003', { editedby: 1 }],
        ['null', 400, 'invalid_parameter', {}, 'PATCH', '/9003', { content: null }],
        ['時差の無い日時', 400, 'invalid_parameter', {}, 'PATCH', '/9003', { pub_date: '2030-01-01T00:00:00' }],
        ['列に入らない日時', 400, 'invalid_parameter', {}, 'PATCH', '/9003', { pub_date: '2099-01-01T00:00:00+09:00' }],
        ['列に入らない数', 400, 'invalid_parameter', {}, 'PATCH', '/9003', { menuindex: 2147483648 }],
        ['改行を含む contentType', 400, 'invalid_parameter', {}, 'PATCH', '/9003', { contentType: 'text/html\n' }],
        ['無いテンプレート', 400, 'invalid_parameter', {}, 'PATCH', '/9003', { template: 9999 }],
        ['割り当てていない TV', 400, 'invalid_parameter', {}, 'PATCH', '/9003', { tvs: { dsr9006: 'x' } }],
        ['TV の型', 400, 'invalid_parameter', {}, 'PATCH', '/9003', { tvs: { dsr9002: 'a' } }],
        ['長い題名', 422, 'too_long', {}, 'PATCH', '/9003', { pagetitle: 'x'.repeat(256) }],
        ['長い contentType', 422, 'too_long', {}, 'PATCH', '/9003', { contentType: 'x'.repeat(51) }],
        ['長い introtext', 422, 'too_long', {}, 'PATCH', '/9003', { introtext: 'x'.repeat(65536) }],
        ['長い本文', 422, 'too_long', {}, 'PATCH', '/9003', { content: 'x'.repeat(16777216) }],
        ['公開日との食い違い', 422, 'publish_date_conflict', {}, 'PATCH', '/9003', { published: true, pub_date: FUTURE_ISO }],
        ['公開日との食い違い（作成）', 422, 'publish_date_conflict', {}, 'POST', '', { ...make, published: true, unpub_date: PAST_ISO }],
        ['公開日が過去で published を省いた作成', 422, 'publish_date_conflict', {}, 'POST', '', { ...make, pub_date: PAST_ISO }],
        ['長い小数秒の日時', 200, '', {}, 'PATCH', '/9003', { pub_date: '2037-01-01T00:00:00.123456789012+09:00' }],
        ['空のオブジェクト', 200, '', {}, 'PATCH', '/9003', {}],
    ]);

    const site = { settings: { site_start: 9003 } };
    await table('書き込み API: 状態と規則のエラー', [
        ['サイトのトップを非公開', 409, 'protected_page', site, 'PATCH', '/9003', { published: false }],
        ['サイトのトップに公開日', 409, 'protected_page', site, 'PATCH', '/9003', { pub_date: FUTURE_ISO }],
        ['サイトのトップに公開終了日', 409, 'protected_page', site, 'PATCH', '/9003', { unpub_date: FUTURE_ISO }],
        ['親が自分', 422, 'invalid_parent', {}, 'PATCH', '/9003', { parent: 9003 }],
        ['親が子孫', 422, 'invalid_parent', {}, 'PATCH', '/9001', { parent: 9003 }],
        ['無い親', 422, 'invalid_parent', {}, 'POST', '', { ...make, parent: 9999 }],
        ['重なる別名（作成）', 409, 'duplicate_alias', {}, 'POST', '', { ...make, alias: 'child' }],
        ['ゴミ箱の中', 409, 'document_deleted', { sql: [`UPDATE ${t('site_content')} SET deleted=1 WHERE id=9003`] }, 'PATCH', '/9003', edit],
        ['無い ID', 404, 'document_not_found', {}, 'PATCH', '/9099', edit],
    ]);

    const lock = (user, age) => ({ sql: [insert('active_users', {
        internalKey: user, username: 'other', lasthit: Math.floor(Date.now() / 1000) - age, action: '27', id: 9003, ip: '127.0.0.1',
    })] });
    const [admins] = q(`SELECT id FROM ${t('manager_users')} WHERE username=${str(config.adminUser)}`);
    await table('書き込み API: ほかの人が編集画面を開いていれば 409。自分の画面と、古い印では止まらない', [
        ['ほかの人', 409, 'document_locked', lock(9901, 0), 'PATCH', '/9003', edit],
        ['古い印', 200, '', lock(9901, 130), 'PATCH', '/9003', edit],
        ['自分', 200, '', lock(admins[0].id, 0), 'PATCH', '/9003', edit],
    ]);
    q(`DELETE FROM ${t('active_users')} WHERE username='other'`);

    const stops = [];
    for (const event of ['OnBeforeDocFormSave']) {
        for (const [how, status, code] of [['echo', 200, ''], ['alert', 422, 'rejected'], ['dump', 422, 'rejected'],
            ['exit', 500, 'internal_error'], ['throw', 500, 'internal_error']]) {
            for (const [method, urlPath, body] of [['PATCH', '/9003', edit], ['POST', '', make]]) {
                const { response, unchanged } = await attempt({ mode: [{ event, type: 'end', how }] }, method, urlPath, body);
                const expected = how === 'echo' && method === 'POST' ? 201 : status;
                if (response.status !== expected || response.code !== code || response.text.includes('noise') || (status >= 400 && !unchanged)) {
                    stops.push(`${how} ${method}: ${response.status} ${response.code} ${unchanged}`);
                }
            }
        }
    }
    check('書き込み API: プラグインがどう終わっても JSON で、止めたら成功にも変更にもしない', !stops.length, stops.join(' / '));

    // OnDocFormSave は書き込みのあとなので、止めても書いたものは残る
    const late = [];
    for (const [method, urlPath, body] of [['PATCH', '/9003', edit], ['POST', '', make]]) {
        await reset({ mode: [{ event: 'OnDocFormSave', type: 'stop' }] });
        const before = tables();
        const response = await call('admin', method, urlPath, body);
        const after = tables();
        const written = method === 'PATCH'
            ? rowOf(after, 9003).pagetitle === 'x'
            : after.content.length === before.content.length + 1;
        if (response.status !== 422 || response.code !== 'rejected' || !written) {
            late.push(`${method}: ${response.status} ${response.code} ${written}`);
        }
    }
    check('書き込み API: OnDocFormSave で止めると 422 で、書き込みは残る', !late.length, late.join(' / '));

    await reset({});
    const hiddenDoc = await call('noread', 'POST', '', make);
    check('書き込み API: view_document の無いユーザーの作成は、ID だけを返す',
        hiddenDoc.status === 201 && same(Object.keys(hiddenDoc.body), ['id']), JSON.stringify([hiddenDoc.status, hiddenDoc.body]));

    // プラグインが無い列を足して、DB の書き込みを失敗させる
    const logBefore = run({ op: 'before' });
    const broken = await attempt({ mode: [{ event: 'OnBeforeDocFormSave', type: 'set', key: 'doc_vars', values: { dsr_no_column: 1 } }] },
        'PATCH', '/9003', edit);
    const logged = run({ op: 'after', state: logBefore }).systemLog;
    check('書き込み API: 保存の失敗は 500 で、SQL を応答に出さず、システムログに残す',
        broken.response.status === 500 && broken.response.code === 'internal_error' && broken.unchanged
        && !/UPDATE|site_content|dsr_no_column/i.test(broken.response.text) && logged.length > 0,
        JSON.stringify([broken.response.body, logged]));

    await reset({});
    const page = async () => (await fetch(`${config.base}/d9002.html`)).text();
    const old = [await page(), await page()];
    const updated = await call('admin', 'PATCH', '/9002', { content: '<p>api updated</p>' });
    const next = await page();
    check('書き込み API: 更新のあと、公開側のページに新しい内容が出る',
        updated.status === 200 && old[1].includes('<p>body</p>') && next.includes('<p>api updated</p>'), JSON.stringify([updated.status, next.slice(0, 200)]));

    await reset({});
    const created = await call('admin', 'POST', '', { pagetitle: 'dsr new', parent: 9001 });
    const id = created.body.id;
    const first = tables().revisions.filter(row => Number(row.target_id) === id);
    const changed = await call('admin', 'PATCH', `/${id}`, { content: '<p>changed</p>' });
    const all = tables().revisions.filter(row => Number(row.target_id) === id);
    check('書き込み API: 省いた作成は非公開で、変更履歴は作成が create、更新が edit で 1 件ずつ',
        created.status === 201 && created.body.published === false && changed.status === 200
        && same(first.map(row => row.source), ['create']) && same(all.map(row => row.source), ['create', 'edit']),
        JSON.stringify([created.body, all]));

    // 公開開始日時の自動入力（auto_pub_date）は、新しく作ったときも、公開したものだけに働く
    await reset({ settings: { auto_pub_date: 1 } });
    const dates = {};
    for (const published of [true, false]) {
        const { body } = await call('admin', 'POST', '', { pagetitle: 'dsr new', parent: 9001, published });
        const [row] = q(`SELECT pub_date, publishedon FROM ${t('site_content')} WHERE id=${Number(body.id)}`).flat();
        dates[published] = [Number(row.pub_date), Number(row.publishedon)];
    }
    check('書き込み API: auto_pub_date が有効なら、公開した作成の公開開始日時に公開日時が入り、非公開の作成では空のまま',
        dates.true[0] > 0 && dates.true[0] === dates.true[1] && same(dates.false, [0, 0]), JSON.stringify(dates));
}

(async () => {
    const { chromium } = require('playwright');
    const browser = await chromium.launch({ headless: true });
    let failed = 0;
    let total = 0;
    try {
        await checkApiWrite(browser, (name, ok, detail = '') => {
            total++;
            failed += ok ? 0 : 1;
            console.log(`${ok ? 'PASS' : 'FAIL'} ${name}${!ok && detail ? ' -- ' + detail : ''}`);
        });
    } finally {
        await browser.close();
    }
    console.log(`\n${total - failed}/${total} PASS`);
    process.exit(failed ? 1 : 0);
})().catch(e => {
    console.error('FAIL', e.message, e.cause || '', e.stack, e.stderr ? String(e.stderr) : '');
    process.exit(1);
});
