// リソースの保存（a=5）の前後比較。管理画面にログインして保存を送り、残ったもの（行・TV・文書グループ・イベントと渡った値・
// キャッシュ・管理操作ログ・システムログ・変更履歴・応答・差し戻した画面の値）を JSON に書き出す。
// 保存の処理を作り替える前後で流して、差が無いことを確かめる。日時と CSRF トークンは記号に置き換える。
//   NODE_PATH=<作業用>/node_modules node .github/validation/document-save-regression.js <出力.json> [比べる控え.json]
// 検証用の環境だけで動かす。リソース・TV・利用者・プラグインを ID 9000 台で作り、システム設定を書き換え、終わったら消して戻す
// （ID 9000 以上の文書は消すので、検証用でない題名の行があるときは何もせずに止まる）。DSR_ONLY=<名前の一部> で、流すシナリオを絞る。
// Ctrl+C（SIGINT・SIGTERM）で止めても後片付けをする。強制終了（SIGKILL）や端末の切断で残ったときは、検証環境を作り直す
const fs = require('fs');
const path = require('path');
const { execFileSync } = require('child_process');
const { config, passwordHash, login } = require('./lib');

const [, , outFile, baselineFile] = process.argv;
const HELPER = '/tmp/document-save-regression.php';
const t = name => config.tablePrefix + name;
const run = command => JSON.parse(execFileSync('docker', ['exec', '-i', '-w', '/var/www/html', config.appContainer, 'php', HELPER], {
    input: JSON.stringify(command), stdio: ['pipe', 'pipe', 'pipe'], maxBuffer: 64 * 1024 * 1024,
}).toString());
const q = (...sql) => run({ op: 'sql', sql });
const str = value => value === null ? 'NULL' : `'${String(value).replace(/\\/g, '\\\\').replace(/'/g, "\\'")}'`;
const insert = (table, row) => `REPLACE INTO ${t(table)} (${Object.keys(row).join(',')}) VALUES (${Object.values(row).map(str).join(',')})`;

const PNG = 'data:image/png;base64,iVBORw0KGgoAAAANSUhEUgAAAAEAAAABCAYAAAAfFcSJAAAADUlEQVR42mNk+M9QDwADhgGAWjR9awAAAABJRU5ErkJggg==';
const PAST = '2020/01/01 00:00:00';
const FUTURE = '2037/01/01 00:00:00';
const FIXED = 1577836800;

// ---- 1 回だけ作るもの（利用者・テンプレート・TV・文書グループ・記録用のプラグイン） ----
const PLUGIN = `
$dir = MODX_BASE_PATH . 'temp/dsr/';
$e = evo()->event;
if (!is_file($dir . 'mode.json')) {
    return;
}
$actions = json_decode(file_get_contents($dir . 'mode.json'), true);
$all = static function ($sql) {
    $rs = db()->query(str_replace('[+prefix+]', db()->table_prefix, $sql));
    $rows = [];
    while ($row = db()->getRow($rs)) {
        $rows[] = $row;
    }
    return $rows;
};
$post = $_POST;
unset($post['csrf_token']);
$record = ['event' => $e->name, 'params' => $e->params, 'vars' => $e->vars ?? null, 'post' => $post,
    'docid' => docid(), 'globalId' => $GLOBALS['id'] ?? null,
    'db' => [
        $all('SELECT * FROM [+prefix+]site_content WHERE id>=9000 ORDER BY id'),
        $all('SELECT contentid, tmplvarid, value FROM [+prefix+]site_tmplvar_contentvalues WHERE contentid>=9000 ORDER BY contentid, tmplvarid'),
        $all('SELECT document, document_group FROM [+prefix+]document_groups WHERE document>=9000 ORDER BY document, document_group'),
        $all("SELECT target_id, source, createdby FROM [+prefix+]site_revisions WHERE type='document' AND target_id>=9000 ORDER BY id"),
    ]];
file_put_contents($dir . 'events.jsonl', json_encode($record, JSON_PARTIAL_OUTPUT_ON_ERROR) . "\\n", FILE_APPEND);
foreach ($actions as $action) {
    if ($action['event'] !== $e->name) {
        continue;
    }
    if ($action['type'] === 'stop') {
        evo()->webAlertAndQuit('dsr stop');
    }
    if ($action['type'] === 'set') {
        $e->cm->setParam($action['key'], array_replace($e->params[$action['key']], $action['values']));
    }
    if ($action['type'] === 'createDoc') {
        db()->insert(['id' => (int)$e->params['doc_vars']['id'], 'pagetitle' => 'dsr by plugin', 'parent' => 0], '[+prefix+]site_content');
    }
}
`;
const EVENTS = ['OnBeforeDocFormSave', 'OnDocFormSave', 'OnBeforeCacheUpdate', 'OnCacheUpdate', 'OnFileBrowserUpload'];

const USERS = {
    admin: null,
    full: { id: 9901, role: {} },
    nosave: { id: 9902, role: { save_document: 0 } },
    nonew: { id: 9903, role: { new_document: 0 } },
    nopub: { id: 9904, role: { publish_document: 0, view_unpublished: 0 } },
    parents: { id: 9905, role: {}, settings: { allowed_parents: '9001' } },
};
const PASSWORD = config.adminPassword;
const TVS = [
    { id: 9001, type: 'text', default_text: 'def' },
    { id: 9002, type: 'checkbox', default_text: '', elements: 'a||b||c' },
    { id: 9003, type: 'listbox-multiple', default_text: 'a', elements: 'a||b||c' },
    { id: 9004, type: 'url', default_text: '' },
    { id: 9005, type: 'text', default_text: '' },
    { id: 9006, type: 'text', default_text: '' },
    { id: 9007, type: 'textarea', default_text: '' },
];

const cleanupSql = [
    `DELETE FROM ${t('site_content')} WHERE id>=9000`,
    `DELETE FROM ${t('site_tmplvar_contentvalues')} WHERE contentid>=9000`,
    `DELETE FROM ${t('document_groups')} WHERE document>=9000`,
    `DELETE FROM ${t('site_revisions')} WHERE type='document' AND target_id>=9000`,
    `DELETE FROM ${t('active_users')} WHERE internalKey>=9900`,
    'DROP TRIGGER IF EXISTS dsr_reject',
];
const onceCleanup = [
    `DELETE FROM ${t('site_templates')} WHERE id>=9000`,
    `DELETE FROM ${t('site_tmplvars')} WHERE id>=9000`,
    `DELETE FROM ${t('site_tmplvar_templates')} WHERE tmplvarid>=9000`,
    `DELETE FROM ${t('site_tmplvar_access')} WHERE tmplvarid>=9000`,
    `DELETE FROM ${t('site_plugins')} WHERE id>=9000`,
    `DELETE FROM ${t('site_plugin_events')} WHERE pluginid>=9000`,
    `DELETE FROM ${t('manager_users')} WHERE id>=9900`,
    `DELETE FROM ${t('user_attributes')} WHERE internalKey>=9900`,
    `DELETE FROM ${t('user_settings')} WHERE user>=9900`,
    `DELETE FROM ${t('user_roles')} WHERE id>=9900`,
    `DELETE FROM ${t('documentgroup_names')} WHERE id>=9000`,
    `DELETE FROM ${t('membergroup_names')} WHERE id>=9000`,
    `DELETE FROM ${t('member_groups')} WHERE user_group>=9000`,
    `DELETE FROM ${t('membergroup_access')} WHERE documentgroup>=9000`,
];

// 後片付けは ID 9000 以上の文書を消すので、このスクリプトが作ったのではない行があれば、何も変えずに止める
function assertOnlyTestDocuments() {
    const [rows] = q(`SELECT id, pagetitle FROM ${t('site_content')} WHERE id>=9000 ORDER BY id`);
    const others = rows.filter(row => !/^(dsr( |$)|Hello World$|by plugin$|x+$)/.test(row.pagetitle));
    if (others.length) {
        throw new Error(`ID 9000 以上に、検証用でない文書があります: ${others.slice(0, 10).map(row => `${row.id} ${row.pagetitle}`).join(', ')}`);
    }
}

function setup() {
    const [eventRows] = q(`SELECT id, name FROM ${t('system_eventnames')} WHERE name IN (${EVENTS.map(str).join(',')})`);
    const sql = [...cleanupSql, ...onceCleanup];
    for (const id of [9001, 9002]) {
        sql.push(insert('site_templates', { id, templatename: `dsr T${id}`, content: '[*content*]', version: '' }));
    }
    for (const tv of TVS) {
        sql.push(insert('site_tmplvars', { ...tv, name: `dsr${tv.id}`, caption: `dsr${tv.id}`, description: '', display: '', version: '' }));
    }
    for (const [tmplvarid, templateid] of [[9001, 9001], [9002, 9001], [9003, 9001], [9004, 9001], [9005, 9001], [9007, 9001], [9006, 9002], [9001, 9002]]) {
        sql.push(insert('site_tmplvar_templates', { tmplvarid, templateid }));
    }
    sql.push(insert('site_tmplvar_access', { tmplvarid: 9005, documentgroup: 9002 }));
    // 9001 は利用者の管理画面グループが開ける、9002 はほかのグループだけが開ける、9003 はだれでも開ける
    for (const [id, name] of [[9001, 'dsr mine'], [9002, 'dsr other'], [9003, 'dsr open']]) {
        sql.push(insert('documentgroup_names', { id, name }));
    }
    sql.push(insert('membergroup_names', { id: 9001, name: 'dsr members' }), insert('membergroup_names', { id: 9002, name: 'dsr others' }));
    sql.push(insert('membergroup_access', { membergroup: 9001, documentgroup: 9001 }), insert('membergroup_access', { membergroup: 9002, documentgroup: 9002 }));
    const hash = passwordHash(PASSWORD);
    for (const [name, user] of Object.entries(USERS)) {
        if (!user) {
            continue;
        }
        sql.push(`CREATE TEMPORARY TABLE dsr_role AS SELECT * FROM ${t('user_roles')} WHERE id=3`,
            `UPDATE dsr_role SET ${Object.entries({ id: user.id, name: `dsr ${name}`, ...user.role }).map(([k, v]) => `${k}=${str(v)}`).join(',')}`,
            `INSERT INTO ${t('user_roles')} SELECT * FROM dsr_role`, 'DROP TEMPORARY TABLE dsr_role',
            insert('manager_users', { id: user.id, username: `dsr_${name}`, password: hash }),
            insert('user_attributes', { internalKey: user.id, fullname: name, role: user.id, email: `dsr-${name}@example.com` }),
            insert('member_groups', { user_group: 9001, member: user.id }));
        for (const [setting_name, setting_value] of Object.entries(user.settings || {})) {
            sql.push(insert('user_settings', { user: user.id, setting_name, setting_value }));
        }
    }
    sql.push(insert('site_plugins', { id: 9000, name: 'dsr recorder', plugincode: PLUGIN, moduleguid: '', version: '' }));
    for (const row of eventRows) {
        sql.push(insert('site_plugin_events', { pluginid: 9000, evtid: row.id, priority: 9999 }));
    }
    q(...sql);
}

// ---- シナリオごとに作り直す文書 ----
function documentRow(id, values) {
    return {
        id, pagetitle: `dsr ${id}`, longtitle: '', description: '', alias: `d${id}`, link_attributes: '', introtext: '', menutitle: '',
        content: '<p>body</p>', type: 'document', contentType: 'text/html', published: 1, pub_date: 0, unpub_date: 0, parent: 0,
        isfolder: 0, richtext: 1, template: 9001, menuindex: 0, searchable: 1, cacheable: 1, createdby: 1, createdon: FIXED,
        editedby: 1, editedon: FIXED, publishedon: FIXED, publishedby: 1, hidemenu: 0, ...values,
    };
}
const FIXTURES = () => [
    documentRow(9001, { isfolder: 1 }),
    documentRow(9002, {}),
    documentRow(9003, { parent: 9001, alias: 'child' }),
    documentRow(9005, { alias: 'dup', parent: 9002 }),
];
const FIXTURE_SQL = [
    ...[[9003, 9001, 'custom'], [9003, 9002, 'a||b'], [9003, 9005, 'secret'], [9003, 9007, 'memo']]
        .map(([contentid, tmplvarid, value]) => insert('site_tmplvar_contentvalues', { contentid, tmplvarid, value })),
];

const BASE_SETTINGS = {
    use_udperms: 0, friendly_urls: 1, automatic_alias: 2, allow_duplicate_alias: 0, use_alias_path: 1, friendly_url_suffix: '.html',
    udperms_allowroot: 0, docid_incrmnt_method: 0, cache_type: 1, site_start: 1, auto_pub_date: 0, auto_menuindex: 1,
    convert_datauri_to_file: 1,
};

// ---- 送る値 ----
const NEW = values => ({
    mode: 'new', id: '0', pagetitle: 'dsr new', longtitle: '', description: '', alias: '', link_attributes: '', introtext: '',
    menutitle: '', parent: '9001', template: '9001', menuindex: '1', ta: '<p>new</p>', published: '1', pub_date: '', unpub_date: '',
    type: 'document', contentType: 'text/html', content_dispo: '0', isfolder: '0', richtext: '1', donthit: '0', searchable: '1',
    cacheable: '1', hidemenu: '0', syncsite: '1', after_save: 'stay', ...values,
});
const EDIT = values => NEW({
    mode: 'edit', id: '9003', pagetitle: 'dsr 9003', alias: 'child', ta: '<p>body</p>', menuindex: '0', published: '1',
    tv9001: 'custom', 'tv9002[]': ['a', 'b'], 'tv9003[]': ['a'], tv9004: '', tv9004_prefix: '--', tv9005: 'secret', tv9007: 'memo',
    ...values,
});
const tvs = { tv9001: 'def', 'tv9002[]': ['b', 'c'], 'tv9003[]': ['a'], tv9004: 'example.com/x', tv9004_prefix: 'https://', tv9005: 's', tv9007: '' };
const groups = (...ids) => ({ 'document_groups[]': ids.map(id => `${id},0`) });
const assign = (...pairs) => pairs.map(([document, document_group]) => insert('document_groups', { document, document_group }));
const before = (type, extra) => ({ event: 'OnBeforeDocFormSave', type, ...extra });
const docVars = values => before('set', { key: 'doc_vars', values });
const trigger = (timing, table, when = '1=1') => `CREATE TRIGGER dsr_reject BEFORE ${timing} ON ${t(table)} FOR EACH ROW BEGIN IF ${when} THEN SIGNAL SQLSTATE '45000' SET MESSAGE_TEXT='dsr reject'; END IF; END`;
const UD = { use_udperms: 1 };

// [名前, 送る値, { user, settings, sql, mode }]
const SCENARIOS = [
    ['new: 親の下・空のエイリアス', NEW({})],
    ['new: ルート', NEW({ parent: '0' })],
    ['new: 子の無い親の下（isfolder が付く）', NEW({ parent: '9002' })],
    ['new: TV（既定値・空・複数・URL）', NEW(tvs)],
    ['new: TV を変えられない利用者', NEW({ ...tvs }), { user: 'full', settings: UD }],
    ['new: ウェブリンク（URL）', NEW({ type: 'reference', ta: undefined, content: 'https://example.com/', after_save: 'new' })],
    ['new: ウェブリンク（ID と改行）', NEW({ type: 'reference', ta: undefined, content: '9002\n<b>' })],
    ['new: ウェブリンクの差し戻し（題名が長い）', NEW({ type: 'reference', ta: undefined, content: 'https://example.com/', pagetitle: 'x'.repeat(300) })],
    ['new: テンプレートなし', NEW({ template: '0', ...tvs })],
    ['new: 別のテンプレート', NEW({ template: '9002', tv9006: 'six', tv9001: 'x' })],
    ['new: エイリアス .css', NEW({ alias: 'style.css' })],
    ['new: エイリアスの末尾 /', NEW({ alias: 'folder/' })],
    ['new: エイリアスの末尾 .html', NEW({ alias: 'page.html' })],
    ['new: エイリアスの重複', NEW({ alias: 'child' })],
    ['new: エイリアスの重複を許す', NEW({ alias: 'child' }), { settings: { allow_duplicate_alias: 1 } }],
    ['new: 題名からのエイリアス', NEW({ pagetitle: 'Hello World' }), { settings: { automatic_alias: 1 } }],
    ['new: friendly_urls なし', NEW({ alias: 'child' }), { settings: { friendly_urls: 0 } }],
    ['new: 題名が空', NEW({ pagetitle: '' })],
    ['new: 題名が長い', NEW({ pagetitle: 'x'.repeat(300) })],
    ['new: 不正な日付', NEW({ pub_date: 'abc' })],
    ['new: 配列の題名', { ...NEW({}), pagetitle: undefined, 'pagetitle[]': ['x'] }],
    ['new: 公開日が過去', NEW({ published: '0', pub_date: PAST })],
    ['new: 公開日が未来', NEW({ pub_date: FUTURE })],
    ['new: 公開終了日が過去', NEW({ unpub_date: PAST })],
    ['new: 公開終了日が未来', NEW({ unpub_date: FUTURE })],
    ['new: 公開の権限なし', NEW({ pub_date: PAST }), { user: 'nopub' }],
    ['new: auto_pub_date', NEW({}), { settings: { auto_pub_date: 1 } }],
    ['new: auto_pub_date・公開しない', NEW({ published: '0' }), { settings: { auto_pub_date: 1 } }],
    ['new: auto_pub_date・公開の権限なし', NEW({}), { user: 'nopub', settings: { auto_pub_date: 1 } }],
    ['new: data: 画像', NEW({ ta: `<p><img src="${PNG}"></p>` })],
    ['new: data: 画像と DB の失敗', NEW({ ta: `<p><img src="${PNG}"></p>` }), { sql: [trigger('UPDATE', 'site_content', "NEW.pagetitle='dsr new'")] }],
    ['new: 文書グループを親から引き継ぐ', NEW({}), { settings: UD, sql: assign([9001, 9001], [9001, 9003]) }],
    ['new: 文書グループを選ぶ', NEW({ ...groups(9003) }), { settings: UD, sql: assign([9001, 9001]) }],
    ['new: 文書グループ chkalldocs', NEW({ chkalldocs: 'on', ...groups(9003) }), { settings: UD }],
    ['new: 変えられないグループを引き継ぐ', NEW({ ...groups(9001) }), { user: 'full', settings: UD, sql: [...assign([9001, 9001], [9001, 9002]), `UPDATE ${t('documentgroup_names')} SET private_memgroup=1 WHERE id=9002`] }],
    ['new: 自分が開けなくなる文書グループ', NEW({ ...groups(9002) }), { user: 'full', settings: UD }],
    ['new: 保存後 close（親あり）', NEW({ after_save: 'close' })],
    ['new: 保存後 close（ルート）', NEW({ parent: '0', after_save: 'close' })],
    ['new: 保存後 new（親あり）', NEW({ after_save: 'new' })],
    ['new: 保存後 new（ルート）', NEW({ parent: '0', after_save: 'new' })],
    ['new: 保存後 new（ルートに置けない）', NEW({ parent: '0', after_save: 'new' }), { user: 'full', settings: { ...UD, udperms_allowroot: 1 } }],
    ['new: 保存後が不正', NEW({ after_save: 'bogus' })],
    ['new: キャッシュを消さない', NEW({ syncsite: '0', pub_date: FUTURE })],
    ['new: 保存の権限なし', NEW({}), { user: 'nosave' }],
    ['new: 作成の権限なし', NEW({}), { user: 'nonew' }],
    ['new: ルートに置けない', NEW({ parent: '0' }), { user: 'full', settings: UD }],
    ['new: ルートに置ける', NEW({ parent: '0' }), { user: 'full', settings: { ...UD, udperms_allowroot: 1 } }],
    ['new: 開けない親の下', NEW({}), { user: 'full', settings: UD, sql: [...assign([9001, 9002]), `UPDATE ${t('site_content')} SET privatemgr=1 WHERE id=9001`] }],
    ['new: 許可するリソースの外', NEW({ parent: '9002' }), { user: 'parents' }],
    ['new: 許可するリソースの中', NEW({}), { user: 'parents' }],
    ['new: 無い親', NEW({ parent: '9999' })],
    ['new: mode が不正', NEW({ mode: 'x' })],
    ['new: id が不正', NEW({ id: 'abc' })],

    ['edit: 題名', EDIT({ pagetitle: 'dsr changed' })],
    ['edit: 変更なし', EDIT({})],
    ['edit: editedby を送る', EDIT({ editedby: '7' })],
    ['edit: 本文だけ（保存後 close）', EDIT({ ta: '<p>changed</p>', after_save: 'close' })],
    ['edit: エイリアス', EDIT({ alias: 'renamed' })],
    ['edit: エイリアスの .html', EDIT({ alias: 'child.html' })],
    ['edit: エイリアスを空に', EDIT({ alias: '' })],
    ['edit: エイリアスの重複（保存後 close）', EDIT({ parent: '9002', alias: 'dup', after_save: 'close' })],
    ['edit: 題名が長い', EDIT({ pagetitle: 'x'.repeat(300) })],
    ['edit: 親の付け替え', EDIT({ parent: '9002' })],
    ['edit: ルートへ', EDIT({ parent: '0' })],
    ['edit: テンプレート', EDIT({ template: '9002', tv9006: 'six' })],
    ['edit: TV', EDIT(tvs)],
    ['edit: TV を消す', EDIT({ tv9001: '', 'tv9002[]': undefined, 'tv9003[]': undefined, tv9005: '', tv9007: '' })],
    ['edit: TV を変えられない利用者', EDIT(tvs), { user: 'full', settings: UD }],
    ['edit: ウェブリンクに変える', EDIT({ type: 'reference', ta: undefined, content: 'https://example.com/', after_save: 'new' })],
    ['edit: フォルダーの保存', EDIT({ id: '9001', pagetitle: 'dsr folder', alias: 'd9001', parent: '0', isfolder: '0', after_save: 'close' })],
    ['edit: data: 画像', EDIT({ ta: `<p><img src="${PNG}"></p>` })],
    ['edit: data: 画像と DB の失敗', EDIT({ ta: `<p><img src="${PNG}"></p>` }), { sql: [trigger('UPDATE', 'site_content')] }],
    ['edit: 非公開に', EDIT({ published: '0' })],
    ['edit: 公開日が未来', EDIT({ pub_date: FUTURE })],
    ['edit: 公開終了日が過去', EDIT({ unpub_date: PAST })],
    ['edit: 公開の権限なし', EDIT({ published: '0', unpub_date: FUTURE }), { user: 'nopub' }],
    ['edit: 公開の権限なし・auto_pub_date', EDIT({}), { user: 'nopub', settings: { auto_pub_date: 1 } }],
    ['edit: auto_pub_date', EDIT({}), { settings: { auto_pub_date: 1 } }],
    ['edit: キャッシュを消さない', EDIT({ syncsite: '0', unpub_date: FUTURE })],
    ['edit: 文書グループを変える', EDIT({ ...groups(9003) }), { settings: UD, sql: assign([9003, 9001]) }],
    ['edit: 文書グループを外す', EDIT({}), { settings: UD, sql: assign([9003, 9001]) }],
    ['edit: 文書グループ use_udperms なし', EDIT({ ...groups(9003) }), { sql: assign([9003, 9001]) }],
    ['edit: 変えられないグループは残る', EDIT({ ...groups(9001) }), { user: 'full', settings: UD, sql: [...assign([9003, 9001], [9003, 9002]), `UPDATE ${t('documentgroup_names')} SET private_memgroup=1 WHERE id=9002`] }],
    ['edit: 自分が開けなくなる文書グループ', EDIT({ ...groups(9002) }), { user: 'full', settings: UD }],
    ['edit: 開けない文書', EDIT({}), { user: 'full', settings: UD, sql: [...assign([9003, 9002]), `UPDATE ${t('site_content')} SET privatemgr=1 WHERE id=9003`] }],
    ['edit: ほかの人の未公開', EDIT({}), { user: 'nopub', sql: [`UPDATE ${t('site_content')} SET published=0 WHERE id=9003`] }],
    ['edit: 開けない親へ', EDIT({ parent: '9002' }), { user: 'full', settings: UD, sql: [...assign([9002, 9002]), `UPDATE ${t('site_content')} SET privatemgr=1 WHERE id=9002`] }],
    ['edit: ルートへ置けない', EDIT({ parent: '0' }), { user: 'full', settings: UD }],
    ['edit: 許可するリソースの外の文書', EDIT({ id: '9005', alias: 'dup', parent: '9002' }), { user: 'parents' }],
    ['edit: 許可するリソースの外の親へ', EDIT({ parent: '9002' }), { user: 'parents' }],
    ['edit: 親が自分', EDIT({ parent: '9003' })],
    ['edit: 親が子孫', EDIT({ id: '9001', alias: 'd9001', parent: '9003' })],
    ['edit: 無い親', EDIT({ parent: '9999' })],
    ['edit: 設定で使うページの非公開', EDIT({ published: '0' }), { settings: { site_start: 9003 } }],
    ['edit: 設定で使うページの公開終了日', EDIT({ unpub_date: FUTURE }), { settings: { site_start: 9003 } }],
    ['edit: 保存の権限なし', EDIT({}), { user: 'nosave' }],
    ['edit: 作成の権限なしでも更新', EDIT({ pagetitle: 'dsr nonew' }), { user: 'nonew' }],
    ['edit: 無い文書', EDIT({ id: '9999', alias: 'none' })],
    ['edit: id なし', EDIT({ id: '0' })],
    ['edit: 変更履歴を残せない', EDIT({ pagetitle: 'dsr changed' }), { sql: [trigger('INSERT', 'site_revisions')] }],
    ['edit: 変更履歴の前の記録だけ残せない', EDIT({ pagetitle: 'dsr changed' }), { sql: [trigger('INSERT', 'site_revisions', "NEW.source='initial'")] }],

    ['plugin: 保存前に止める（新規）', NEW({}), { mode: [before('stop')] }],
    ['plugin: 保存前に止める（更新）', EDIT({ pagetitle: 'x', ta: `<p><img src="${PNG}"></p>` }), { mode: [before('stop')] }],
    ['plugin: 保存後に止める', EDIT({ pagetitle: 'dsr after' }), { mode: [{ event: 'OnDocFormSave', type: 'stop' }] }],
    ['plugin: 題名と本文を変える（新規）', NEW({}), { mode: [docVars({ pagetitle: 'by plugin', content: 'p' })] }],
    ['plugin: 題名を変える（更新）', EDIT({}), { mode: [docVars({ pagetitle: 'by plugin' })] }],
    ['plugin: 親を変える（新規・連番を振り直す）', NEW({}), { mode: [docVars({ parent: 9002 })] }],
    ['plugin: 親を変える（新規・別名の指定あり）', NEW({ alias: 'dup' }), { mode: [docVars({ parent: 9002 })] }],
    ['plugin: 親と別名を変える（新規）', NEW({}), { mode: [docVars({ parent: 9002, alias: 'byplugin' })] }],
    ['plugin: 親を変える（更新）', EDIT({}), { mode: [docVars({ parent: 9002 })] }],
    ['plugin: 親を変える（更新・重複）', EDIT({ alias: 'dup' }), { mode: [docVars({ parent: 9002 })] }],
    ['plugin: 親を変えて開けなくなる（新規）', NEW({}), { user: 'full', settings: UD, sql: assign([9002, 9002]), mode: [docVars({ parent: 9002 })] }],
    ['plugin: 親を変えて文書グループが変わる（新規）', NEW({}), { settings: UD, sql: assign([9002, 9003]), mode: [docVars({ parent: 9002 })] }],
    ['plugin: TV を変える（新規）', NEW(tvs), { mode: [before('set', { key: 'tv_vars', values: { 9001: 'by plugin' } })] }],
    ['plugin: TV を変える（更新）', EDIT({}), { mode: [before('set', { key: 'tv_vars', values: { 9001: false, 9007: 'by plugin' } })] }],
    ['plugin: 同じ ID の文書を作る', NEW({}), { settings: { docid_incrmnt_method: 2 }, mode: [before('createDoc')] }],

    ['fail: 新規の INSERT', NEW({}), { sql: [trigger('INSERT', 'site_content')] }],
    ['fail: 新規の TV', NEW(tvs), { sql: [trigger('INSERT', 'site_tmplvar_contentvalues')] }],
    ['fail: 新規の文書グループ', NEW({ ...groups(9003) }), { settings: UD, sql: [trigger('INSERT', 'document_groups')] }],
    ['fail: 新規の親の isfolder', NEW({ parent: '9002' }), { sql: [trigger('UPDATE', 'site_content', 'NEW.id=9002')] }],
    ['fail: 更新の UPDATE', EDIT({ pagetitle: 'x' }), { sql: [trigger('UPDATE', 'site_content')] }],
    ['fail: 更新の TV', EDIT(tvs), { sql: [trigger('INSERT', 'site_tmplvar_contentvalues')] }],
    ['fail: 更新の文書グループ', EDIT({ ...groups(9003) }), { settings: UD, sql: [trigger('INSERT', 'document_groups')] }],
    ['fail: 更新の親の isfolder', EDIT({ parent: '9002' }), { sql: [trigger('UPDATE', 'site_content', 'NEW.id=9002')] }],
    ['fail: 更新の前の親の isfolder', EDIT({ parent: '9002' }), { sql: [trigger('UPDATE', 'site_content', 'NEW.id=9001')] }],
];

function body(values) {
    const form = new URLSearchParams({ a: '5' });
    for (const [name, value] of Object.entries(values)) {
        for (const item of value === undefined ? [] : [].concat(value)) {
            form.append(name, item);
        }
    }
    return form.toString();
}

// 画面の中の知らせ・フォームの値・エラーの文を取り出す。エラーの画面は、開くたびに変わる計測値などを除いて文だけを控える
function readScreen(page, html) {
    return page.evaluate(html => {
        const doc = new DOMParser().parseFromString(html, 'text/html');
        const form = doc.querySelector('form[name="mutate"]');
        const values = form ? [...form.elements].filter(el => el.name && el.name !== 'csrf_token' && !['submit', 'button', 'file'].includes(el.type)
            && (!['checkbox', 'radio'].includes(el.type) || el.checked)).map(el => [el.name, el.value]) : null;
        const scripts = [...doc.querySelectorAll('script')].map(el => el.textContent.trim().replace(/\s+/g, ' '))
            .filter(text => /jAlert\(|EvoDialog\.alert\(/.test(text) && text.length < 3000);
        doc.querySelectorAll('script, style').forEach(el => el.remove());
        const body = (doc.body?.textContent || '').replace(/\s+/g, ' ').trim();
        const quit = body.match(/MODX encountered the following error.*?(?=Basic info)/);
        return {
            title: doc.title,
            notices: html.match(/Evo(Notice\.show|Dialog\.alert)\([^\n]*\);/g) || [],
            values,
            errors: quit ? [quit[0]] : scripts,
        };
    }, html);
}

async function save(page, token, values) {
    const res = await page.request.post(config.manager + 'index.php', {
        data: body(values), maxRedirects: 0,
        headers: { 'Content-Type': 'application/x-www-form-urlencoded', 'X-CSRF-Token': token },
    });
    return { status: res.status(), location: res.headers().location || '', html: await res.text() };
}

// 応答と、その行き先の画面
async function follow(page, response) {
    const { status, location, html } = response;
    const alert = html.match(/alert\(("(?:[^"\\]|\\.)*")\);/);
    const href = html.match(/window\.location\.href=("(?:[^"\\]|\\.)*");/);
    const result = { status, location };
    if (location) {
        // 行き先の画面からは、知らせだけを控える
        const screen = await readScreen(page, await (await page.request.get(new URL(location, config.manager).href)).text());
        result.next = { title: screen.title, notices: screen.notices, errors: screen.errors };
        result.body = html.trim().slice(0, 300);
    } else if (alert) {
        result.alert = JSON.parse(alert[1]);
        result.href = href ? JSON.parse(href[1]) : '';
        if (result.href) {
            result.next = await readScreen(page, await (await page.request.get(new URL(result.href, config.manager).href)).text());
        }
    } else {
        result.page = await readScreen(page, html);
    }
    return result;
}

// 実行のたびに変わる値（保存した時刻・CSRF トークン・ハッシュ）を記号にする
function normalize(value, from, to) {
    if (Array.isArray(value)) {
        return value.map(item => normalize(item, from, to));
    }
    if (value && typeof value === 'object') {
        return Object.fromEntries(Object.entries(value).map(([key, item]) => [key, normalize(item, from, to)]));
    }
    const isNow = n => Number(n) >= from - 30 && Number(n) <= to + 30;
    // 日時の文字列は、実行した年（前後 1 日を含む）のものだけを記号にする。検証用の固定の日付（過去・未来）は残す
    const years = [...new Set([from - 86400, to + 86400].map(time => new Date(time * 1000).getFullYear()))].join('|');
    if (typeof value === 'number') {
        return isNow(value) ? '<now>' : value;
    }
    if (typeof value !== 'string') {
        return value;
    }
    return value.replace(/\b1\d{9}\b/g, n => (isNow(n) ? '<now>' : n))
        .replace(new RegExp(`\\b(${years})-\\d\\d-\\d\\d[ T]\\d\\d:\\d\\d:\\d\\d(\\+\\d\\d:\\d\\d)?`, 'g'), '<date>')
        .replace(new RegExp(`\\b\\d\\d-\\d\\d-(${years}) \\d\\d:\\d\\d:\\d\\d`, 'g'), '<date>')
        .replace(/\b[0-9a-f]{32,64}\b/g, '<hash>');
}

function differences(a, b, at, out) {
    if (a === b) {
        return;
    }
    if (a && b && typeof a === 'object' && typeof b === 'object') {
        for (const key of new Set([...Object.keys(a), ...Object.keys(b)])) {
            differences(a[key], b[key], `${at}.${key}`, out);
        }
        return;
    }
    out.push(`${at}: ${JSON.stringify(a)?.slice(0, 200)} -> ${JSON.stringify(b)?.slice(0, 200)}`);
}

// api-write-regression.js が、同じ場面の道具を使う
module.exports = {
    BASE_SETTINGS, FIXTURES, FIXTURE_SQL, PASSWORD, USERS, EDIT, NEW, PNG, PAST, FUTURE, HELPER,
    assertOnlyTestDocuments, assign, cleanupSql, documentRow, insert, onceCleanup, q, run, save, setup, str, t,
};

if (require.main === module) (async () => {
    if (!outFile) {
        console.error('使い方: node document-save-regression.js <出力.json> [比べる控え.json]');
        process.exit(2);
    }
    const { chromium } = require('playwright');
    execFileSync('docker', ['cp', path.join(__dirname, 'document-save-regression.php'), `${config.appContainer}:${HELPER}`]);
    assertOnlyTestDocuments();
    const [settingRows] = q(`SELECT setting_name, setting_value FROM ${t('system_settings')} WHERE setting_name IN (${Object.keys(BASE_SETTINGS).map(str).join(',')})`);
    const restoreSettings = [
        `DELETE FROM ${t('system_settings')} WHERE setting_name IN (${Object.keys(BASE_SETTINGS).map(str).join(',')})`,
        ...settingRows.map(row => insert('system_settings', row)),
    ];
    const settingsSql = settings => Object.entries({ ...BASE_SETTINGS, ...settings })
        .map(([setting_name, setting_value]) => insert('system_settings', { setting_name, setting_value }));
    const results = {};
    let browser;
    // 止める指示を受けたら、次のシナリオに進まずに後片付けをする
    let interrupted = false;
    ['SIGINT', 'SIGTERM'].forEach(signal => process.on(signal, () => { interrupted = true; }));
    // 予約の時刻を書いた basicConfig.php を、Web 側の OPcache が持っていることがある
    let scheduled = false;
    try {
        setup();
        const only = process.env.DSR_ONLY;
        browser = await chromium.launch({ handleSIGINT: false, handleSIGTERM: false });
        const sessions = {};
        for (const [name, values, options = {}] of SCENARIOS) {
            if (interrupted) {
                break;
            }
            if (only && !name.includes(only)) {
                continue;
            }
            const userName = options.user || 'admin';
            run({
                op: 'reset', mode: [],
                sql: [...cleanupSql, `UPDATE ${t('documentgroup_names')} SET private_memgroup=0, private_webgroup=0 WHERE id>=9000`, ...settingsSql({})],
            });
            if (!sessions[userName]) {
                const page = userName === 'admin' ? await login(browser) : await login(browser, `dsr_${userName}`, PASSWORD);
                await page.goto(config.manager);
                sessions[userName] = { page, token: await page.getAttribute('meta[name="csrf-token"]', 'content') };
            }
            const { page, token } = sessions[userName];
            run({
                op: 'reset', mode: options.mode || [],
                sql: [...FIXTURES().map(row => insert('site_content', row)), `ALTER TABLE ${t('site_content')} AUTO_INCREMENT=1`,
                    ...FIXTURE_SQL, ...settingsSql(options.settings), ...(options.sql || [])],
            });
            if (scheduled) {
                // reset の cache:clear（CLI）は Web 側の OPcache を無効にしないので、確認の間隔（revalidate_freq=2 秒）を待つ。
                // 待たないと前のシナリオの予約の時刻が使われ、キャッシュを消さない保存で basicConfig.php が書き換わらないことがある
                await new Promise(resolve => setTimeout(resolve, 2500));
            }
            const from = Math.floor(Date.now() / 1000);
            const state = run({ op: 'before' });
            const response = await save(page, token, values);
            const after = run({ op: 'after', state });
            const screen = await follow(page, response);
            scheduled = Number(after.cache.refreshTime) > 0;
            results[name] = normalize({ response: screen, ...after }, from, Math.floor(Date.now() / 1000));
            q('DROP TRIGGER IF EXISTS dsr_reject');
            process.stdout.write('.');
        }
    } catch (error) {
        // Ctrl+C は docker とブラウザーにも届いて先に失敗するので、止める指示が届くのを待ってから見分ける
        await new Promise(resolve => setTimeout(resolve, 100));
        if (!interrupted) {
            throw error;
        }
    } finally {
        run({ op: 'cleanup', sql: [...cleanupSql, ...onceCleanup, ...restoreSettings, `ALTER TABLE ${t('site_content')} AUTO_INCREMENT=1`] });
        if (browser) {
            await browser.close();
        }
    }
    if (interrupted) {
        console.log('\n途中で止めたので、後片付けだけをしました');
        process.exit(130);
    }
    fs.writeFileSync(outFile, JSON.stringify(results, null, 1));
    console.log(`\n${Object.keys(results).length} 件を ${outFile} に書き出した`);
    if (baselineFile) {
        const out = [];
        differences(JSON.parse(fs.readFileSync(baselineFile, 'utf8')), results, '', out);
        out.slice(0, 80).forEach(line => console.log(line));
        console.log(`差: ${out.length} 件`);
        process.exitCode = out.length ? 1 : 0;
    }
})();
