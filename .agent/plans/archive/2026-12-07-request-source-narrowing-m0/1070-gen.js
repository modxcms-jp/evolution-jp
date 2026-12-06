// 1070-scenarios.json を作る（シナリオの表を JS で書いて JSON に落とす）。node 1070-gen.js
const fs = require('fs');
const out = [];
// add(名前, 段階, 判定表の番号, {user, method, path, query, body, narrow, setup, drop, pane, fs, fresh, ...})
function add(name, stage, rows, o) {
    if (out.some(s => s.name === name)) throw new Error('重複: ' + name);
    out.push(Object.assign({ name, stage, rows, user: 'admin', method: 'GET', query: {}, body: {}, narrow: {} }, o));
}
const post = (name, stage, rows, o) => add(name, stage, rows, Object.assign({ method: 'POST' }, o));

// ================= M2 入口と共通の処理 =================
add('m2-entry-id-query', 'M2', ['M2-01', 'M2-06', 'M2-10', 'M2-11'], {
    query: { a: '3', id: '5' }, narrow: { a: 'any', id: 'get' }, note: 'a と id がクエリ。manager_log・active_users に a・id が残る。a は M2-01（any）、id は a=3 の画面（M3-13）が get。accesscontrol の id（M2-06）は any' });
post('m2-entry-id-body', 'M2', ['M2-01', 'M2-06'], {
    query: { id: '5' }, body: { a: '3' }, narrow: { a: 'any', id: 'get' }, note: 'a を本文、id をクエリで送る形（EvoCsrf.post やフォームの action のクエリと同じ。a=3 の画面は id をクエリで読む）' });
add('m2-shell-menu', 'M2', ['M2-03'], { query: { a: '1', f: 'menu' }, narrow: { f: 'any' } });
add('m2-shell-tree', 'M2', ['M2-03', 'M2-20', 'M2-21'], { dirtySession: true,
    query: { a: '1', f: 'tree', dt: 'editedon' }, narrow: { f: 'any', dt: 'get' }, note: 'プローブのプラグインが OnManagerTree* のイベントの配列を HTML コメントで出す（M2-20）' });
add('m2-shell-nodes-sort', 'M2', ['M2-03', 'M2-22', 'M2-23'], { dirtySession: true,
    query: { a: '1', f: 'nodes', indent: '1', parent: '0', expandAll: '2', dt: 'editedon', tree_sortby: 'pagetitle', tree_sortdir: 'DESC' },
    narrow: { f: 'any', tree_sortby: 'get', tree_sortdir: 'get' } });
add('m2-shell-nodes-trash', 'M2', ['M2-24'], { dirtySession: true,
    query: { a: '1', f: 'nodes', indent: '1', parent: '0', expandAll: '2', tree_trash_open: '1' }, narrow: { tree_trash_open: 'get' } });
add('m2-ajax-template-use', 'M2', ['M2-04', 'M2-05', 'M4-13'], {
    query: { a: '1', ajaxa: '16', target: 'use_resources', id: '2' }, narrow: { ajaxa: 'get', id: 'get' }, pane: true });
post('m2-safemode-toggle', 'M2', ['M2-02', 'M2-03', 'M2-26'], {
    dirtySession: true, body: { a: '1', f: 'menu', manager_safe_mode: '1', manager_safe_mode_redirect: '1' },
    narrow: { manager_safe_mode_redirect: 'post', a: 'post', f: 'post' }, note: 'a・f は M2-26（helpers.php）では post（M2-03 の f の any は m2-shell-menu）。セッションのセーフモードが変わるので、あと始末に入り直す' });
add('m2-quickmanager-header', 'M2', ['M2-25'], {
    pane: false, query: { a: '27', id: '5', quickmanager: '1' }, narrow: { quickmanager: 'any' }, note: 'header.inc.php は全画面の要求でだけ動く（断片の要求では読まない）' });
post('m2-quickmanager-header-body', 'M2', ['M2-25'], {
    pane: false, body: { a: '27', id: '5', quickmanager: '1' }, narrow: { quickmanager: 'any' } });
add('m2-notmgr-return', 'M2', ['M2-07'], {
    user: 'none', pane: false, query: { a: '27', id: '5' }, narrow: { a: 'get' }, fresh: true, note: '未ログインで GET。ログイン後に戻る画面をクエリから決める' });
post('m2-module-resources-csrf', 'M2', ['M2-08'], {
    query: {}, body: { a: '113', id: '1', op: 'add', type: 'snippet', newids: '1' }, narrow: { op: 'any' },
    note: '守りの判定（K3）は op を any で読む。V2a で op をクエリへ移しても守られる（トークン無しの要求は 403）' });
post('m2-csrf-missing-token', 'M2', ['M2-08'], {
    csrf: false, body: { a: '113', id: '1', op: 'del', depid: '1' }, narrow: { op: 'any' },
    note: 'トークン無し。V1 は 403 を期待。V2a（op をクエリ）でも同じ' });
add('m2-element-open-template', 'M2', ['M2-13', 'M4-05'], { query: { a: '16', id: '2' }, narrow: { id: 'any' } });
add('m2-element-open-snippet', 'M2', ['M2-13', 'M4-04'], { query: { a: '22', id: '1' }, narrow: { id: 'any' } });
add('m2-element-open-plugin', 'M2', ['M2-13', 'M4-03'], { query: { a: '102', id: '1' }, narrow: { id: 'any' } });
add('m2-element-open-module', 'M2', ['M2-13', 'M4-02'], { query: { a: '108', id: '1' }, narrow: { id: 'any' } });
add('m2-element-open-tv', 'M2', ['M2-13', 'M4-06'], { query: { a: '301', id: '1' }, narrow: { id: 'any' } });
add('m2-element-open-chunk', 'M2', ['M2-13', 'M4-01', 'M7-10'], { query: { a: '78', id: '1' }, narrow: { id: 'any' } });
post('m2-element-open-chunk-rte', 'M2', ['M2-13', 'M4-01', 'M7-10'], {
    body: { a: '78', id: '1', mode: '78', which_editor: 'none' }, narrow: { id: 'any' }, note: 'チャンクのエディター切り替え（changeRTE）。id は本文で届く（K2）' });
add('m2-element-open-noid', 'M2', ['M2-13'], { query: { a: '16' }, narrow: {}, note: 'id が無い（abort_if_invalid_id のエラー）' });
add('m2-docedit-after-save', 'M2', ['M2-12'], { query: { a: '27', id: '5', after_save: '2' }, narrow: { id: 'any', after_save: 'any' } });
post('m2-docedit-after-save-body', 'M2', ['M2-12'], { body: { a: '27', id: '5', mode: '27', after_save: '2' }, narrow: { id: 'any', after_save: 'any' } });
add('m2-inherit-newdoc', 'M2', ['M2-19', 'M3-02'], {
    query: { a: '4', pid: '2' }, narrow: { pid: 'any' }, note: 'TV p1070inh（@INHERIT）が親の値を受け継ぐ' });
post('m2-inherit-newdoc-body', 'M2', ['M2-19', 'M3-02'], { body: { a: '4', pid: '2', mode: '4' }, narrow: { pid: 'any' } });
add('m2-lockout-editor', 'M2', ['M2-09'], {
    user: 'editor', pane: false, query: { a: '27', id: '5' }, narrow: {},
    setup: ["REPLACE INTO modx_user_settings (user,setting_name,setting_value) VALUES (2,'allow_manager_access','0')"],
    note: 'allow_manager_access=0 のユーザー。a=27 は締め出しの画面' });
post('m2-lockout-editor-logout', 'M2', ['M2-09'], {
    user: 'editor', dirtySession: true, pane: false, query: { a: '8' }, narrow: {},
    setup: ["REPLACE INTO modx_user_settings (user,setting_name,setting_value) VALUES (2,'allow_manager_access','0')"],
    note: 'a=8（ログアウト）だけは締め出しを通る' });
// 公開側
add('m2-front-request-tag', 'M2', ['M2-16'], { path: 'index.php', query: { id: '24', p1070: 'hello' }, narrow: { p1070: 'any' }, fresh: true });
post('m2-front-request-tag-body', 'M2', ['M2-16'], { path: 'index.php', csrf: false, query: { id: '24' }, body: { p1070: 'hello' }, narrow: { p1070: 'any' }, fresh: true });
add('m2-front-basetime', 'M2', ['M2-17'], { fresh: false, path: 'index.php', query: { id: '26', baseTime: '1700000050' }, narrow: { baseTime: 'any' },
    note: 'ログイン中（管理者の cookie）だけ baseTime が効く。id=26 は unpub_date=1700000100' });
post('m2-front-basetime-body', 'M2', ['M2-17'], { path: 'index.php', csrf: false, query: { id: '26' }, body: { baseTime: '1700000050' }, narrow: { baseTime: 'any' } });
add('m2-front-basetime-anon', 'M2', ['M2-17'], { user: 'none', fresh: true, path: 'index.php', query: { id: '26', baseTime: '1700000050' }, narrow: { baseTime: 'any' },
    note: '未ログインでは baseTime が効かない' });
add('m2-front-err-count', 'M2', ['M2-18'], { user: 'none', fresh: true, path: 'index.php', query: { id: '29', err: '2' }, narrow: { err: 'get' },
    note: 'スニペット p1070redir が sendRedirect($url, 1) を呼ぶ（id=29）。転送先の URL に err を数え上げて付ける' });
add('m2-front-token-auth', 'M2', ['M2-15'], { user: 'none', fresh: true, path: 'index.php', query: { auth_token: 'p1070tokenp1070token', rememberme: '1' }, narrow: { rememberme: 'get' },
    note: '自動ログイン。Set-Cookie の modx_remember_manager の expires（rememberme の有無）を setcookie 列に残す' });

// ================= M3 文書の画面 =================
const docNarrow = { id: 'any', pid: 'any', newtemplate: 'any' };
add('m3-doc-edit-link', 'M3', ['M3-01', 'M3-07', 'M3-09', 'M7-05', 'M7-10'], { query: { a: '27', id: '5' }, narrow: { id: 'any' } });
post('m3-doc-edit-body', 'M3', ['M3-01', 'M3-07', 'M3-09', 'M7-05', 'M7-10'], { body: { a: '27', id: '5', mode: '27' }, narrow: { id: 'any' }, note: 'id が本文（hidden）で届く形' });
add('m3-doc-new-pid', 'M3', ['M3-02', 'M3-08'], { query: { a: '4', pid: '2' }, narrow: { pid: 'any' } });
add('m3-doc-new-newtemplate', 'M3', ['M3-02', 'M3-03', 'M3-08'], { query: { a: '4', pid: '2', newtemplate: '1' }, narrow: { pid: 'any', newtemplate: 'any' } });
post('m3-doc-template-switch', 'M3', ['M3-01', 'M3-03', 'M3-08'], {
    body: { a: '27', id: '5', mode: '27', pid: '2', newtemplate: '1', pagetitle: 'tmp-title' }, narrow: { id: 'any', pid: 'any', newtemplate: 'any' },
    note: 'テンプレートの切り替えで画面自身へ送るフォーム（setMutateValue + submitMutate）' });
add('m3-doc-error-return', 'M3', ['M3-01', 'M3-03'], { query: { a: '27', id: '5', newtemplate: '1' }, narrow: { id: 'any', newtemplate: 'any' }, note: '保存に失敗して戻る形（formReturnUrl）。差し戻した入力はセッション' });
add('m3-weblink-new', 'M3', ['M3-02', 'M3-08'], { query: { a: '72', pid: '2' }, narrow: { pid: 'any' } });
add('m3-weblink-edit', 'M3', ['M3-01', 'M3-07'], { query: { a: '27', id: '25' }, narrow: { id: 'any' } });
add('m3-draft-edit-131', 'M3', ['M3-04', 'M3-05', 'M3-06'], { query: { a: '131', id: '5' }, narrow: { id: 'any' } });
add('m3-draft-new-132', 'M3', ['M3-04', 'M3-05', 'M3-06'], { query: { a: '132', id: '5', pid: '2', newtemplate: '1' }, narrow: { id: 'any', pid: 'any', newtemplate: 'any' } });
post('m3-draft-template-switch', 'M3', ['M3-04', 'M3-06'], { body: { a: '131', id: '5', mode: '131', newtemplate: '1', pid: '2' }, narrow: { id: 'any', pid: 'any', newtemplate: 'any' } });
add('m3-move-link', 'M3', ['M3-10', 'M3-11'], { query: { a: '51', id: '27' }, narrow: { id: 'get', batch: 'any' } });
post('m3-move-batch', 'M3', ['M3-10', 'M3-11'], { query: { a: '51' }, body: { 'batch[]': ['27', '28'] }, narrow: { id: 'get', 'batch[]': 'any' }, note: '一覧のフォームの formaction="index.php?a=51"（本文の batch）' });
add('m3-move-return', 'M3', ['M3-11'], { query: { a: '51', 'batch[]': ['27', '28'] }, narrow: { 'batch[]': 'any' }, note: '移動を断ったあとの戻り（クエリの batch）' });
add('m3-parent-picker', 'M3', ['M3-12'], { query: { a: '135', id: '27' }, narrow: { id: 'get' } });
add('m3-doc-data', 'M3', ['M3-13'], { query: { a: '3', id: '5' }, narrow: { id: 'get' } });


add('m2-entry-a-invalid', 'M2', ['M2-01', 'M2-10'], { query: { a: 'abc' }, narrow: { a: 'any' }, note: '数字でない a（振り分けは未実装の画面へ）' });
add('m2-entry-a-leadzero', 'M2', ['M2-01', 'M2-10'], { query: { a: '012' }, narrow: { a: 'any' }, note: '先頭が 0 の a（正の整数として読まない）' });

// ================= M4 エレメントとユーザー・権限の画面 =================
add('m4-element-new-template', 'M4', ['M4-05'], { query: { a: '19' } });
add('m4-element-new-snippet', 'M4', ['M4-04'], { query: { a: '23' } });
add('m4-element-new-chunk', 'M4', ['M4-01'], { query: { a: '77' } });
add('m4-element-new-plugin', 'M4', ['M4-03'], { query: { a: '101' } });
add('m4-element-new-module', 'M4', ['M4-02'], { query: { a: '107' } });
add('m4-element-new-tv', 'M4', ['M4-06'], { query: { a: '300' } });
add('m4-module-resources-view', 'M4', ['M4-07'], { query: { a: '113', id: '1' }, narrow: { id: 'any' } });
post('m4-module-resources-view-body', 'M4', ['M4-07'], { body: { a: '113', id: '1' }, narrow: { id: 'any' }, note: '画面自身へ送るフォームの hidden id（本文）' });
post('m4-module-resources-add', 'M4', ['M4-07', 'M4-08', 'M4-09', 'M4-10'], {
    body: { a: '113', id: '1', op: 'add', type: 'snippet', newids: '2,3' }, narrow: { id: 'any', op: 'post', type: 'post', newids: 'post' } });
post('m4-module-resources-del', 'M4', ['M4-07', 'M4-08', 'M4-11'], {
    body: { a: '113', id: '1', op: 'del', 'depid[]': ['1'] }, narrow: { id: 'any', op: 'post', 'depid[]': 'post' } });
add('m4-tv-rank-view', 'M4', ['M4-12'], { query: { a: '117', id: '2' }, narrow: { id: 'get' } });
post('m4-tv-rank-save', 'M4', ['M4-12'], { query: { a: '117', id: '2' }, body: { listSubmitted: 'true', list: 'item_2;item_1;' }, narrow: { id: 'get' },
    note: 'フォームの action="index.php?a=117&id=2"（POST でも id はクエリ）' });
add('m4-selector-open', 'M4', ['M4-14', 'M4-15', 'M4-16', 'M4-19'], { pane: false, query: { a: '84', select: 'multiple', type: 'snippet', callback: 'setResource' },
    narrow: { callback: 'get', type: 'get', select: 'get' }, note: '完全な HTML を返す画面（window.open）' });
add('m4-selector-search', 'M4', ['M4-14', 'M4-15', 'M4-16', 'M4-17', 'M4-18', 'M4-19', 'M4-20'], { pane: false,
    query: { a: '84', select: 'multiple', type: 'snippet', callback: 'setResource', id: '1', search: 'Ditto', listmode: '1' },
    narrow: { callback: 'get', type: 'get', select: 'get', search: 'get', id: 'get', listmode: 'get' } });
add('m4-user-edit', 'M4', ['M4-21', 'M4-22'], { query: { a: '12', id: '2' }, narrow: { id: 'get' } });
add('m4-user-new', 'M4', ['M4-21'], { query: { a: '11' } });
add('m4-user-profile', 'M4', ['M4-23'], { query: { a: '74' } });
add('m4-webuser-edit', 'M4', ['M4-24', 'M4-25'], { query: { a: '88', id: '1' }, narrow: { id: 'get' } });
add('m4-webuser-new', 'M4', ['M4-24'], { query: { a: '87' } });
add('m4-role-edit', 'M4', ['M4-26', 'M4-27'], { query: { a: '35', id: '2' }, narrow: { id: 'get' } });
add('m4-role-new', 'M4', ['M4-26'], { query: { a: '38' } });

// ================= M5 処理 =================
post('m5-publish', 'M5', ['M5-01'], { query: { a: '61', id: '23' }, narrow: { id: 'get' }, note: 'EvoCsrf.post(url): id はクエリ、本文はトークンだけ' });
post('m5-unpublish', 'M5', ['M5-02'], { query: { a: '62', id: '27' }, narrow: { id: 'get' } });
post('m5-undelete', 'M5', ['M5-03'], { query: { a: '63', id: '20' }, narrow: { id: 'get' } });
post('m5-remove-one', 'M5', ['M5-04'], { query: { a: '64', id: '20' }, narrow: { id: 'any' }, drop: ['id'],
    note: 'ゴミ箱に 3 件（20・21・22）。id を除くと全件の削除（V0）。K3 に決定（any のまま）' });
post('m5-remove-all', 'M5', ['M5-04'], { query: { a: '64' }, narrow: {}, note: 'id なし = ゴミ箱を空にする（tree.php のボタン）' });
post('m5-unpublish-draft', 'M5', ['M5-05'], { query: { a: '134', id: '7', back: 'publist' }, narrow: { id: 'get' }, note: '文書 7 に公開予約中の下書き（standby）' });
post('m5-publish-draft', 'M5', ['M5-06'], { body: { a: '129', id: '5', publishoption: 'now' }, narrow: { id: 'post' }, note: '文書 5 の下書きを採用する' });
post('m5-move', 'M5', ['M5-07', 'M5-08'], { body: { a: '52', id: '27', new_parent: '2' }, narrow: { id: 'post', new_parent: 'post' } });
post('m5-batch-publish', 'M5', ['M5-09'], { query: { a: '121', op: 'publish' }, body: { 'batch[]': ['23'] }, narrow: { op: 'get' }, note: '一覧のボタンの formaction="index.php?a=121&op=publish"' });
post('m5-batch-unpublish', 'M5', ['M5-09'], { query: { a: '121', op: 'unpublish' }, body: { 'batch[]': ['27', '28'] }, narrow: { op: 'get' } });
post('m5-optimize-table', 'M5', ['M5-30', 'M5-32'], { query: { a: '54', from: 'sysinfo', table: 'modx_system_cache' }, narrow: { table: 'get', from: 'get' } });
post('m5-truncate-managerlog', 'M5', ['M5-31', 'M5-32'], { query: { a: '54', from: 'bkmanager', truncate: 'modx_manager_log' }, narrow: { truncate: 'get', from: 'get' } });
add('m5-module-execute', 'M5', ['M5-33'], { query: { a: '112', id: '1' }, narrow: { id: 'any' } });
post('m5-module-execute-body', 'M5', ['M5-33'], { body: { a: '112', id: '1' }, narrow: { id: 'any' }, note: 'モジュールのフォームが本文で送る形' });
post('m5-login-remember', 'M5', ['M5-34'], { user: 'none', fresh: true, csrf: false, path: 'manager/processors/login.processor.php',
    body: { username: 'editor', password: 'Passw0rd!2026', rememberme: '1', ajax: '1', captcha_code: '', 'return': '' }, narrow: { rememberme: 'post' },
    note: 'ログインの画面の fetch の本文。Set-Cookie の modx_remember_manager の expires を setcookie 列に残す' });
post('m5-login-noremember', 'M5', ['M5-34'], { user: 'none', fresh: true, csrf: false, path: 'manager/processors/login.processor.php',
    body: { username: 'editor', password: 'Passw0rd!2026', rememberme: '0', ajax: '1', captcha_code: '', 'return': '' }, narrow: { rememberme: 'post' } });
// アクセス権の処理（a=41 ユーザーグループ・リソースグループ、a=92 Web）
for (const [a, tag, rowBase] of [['41', 'm', 10], ['92', 'w', 20]]) {
    const R = (...n) => n.map(i => 'M5-' + (rowBase + i));
    const nm = (x) => `m5-acc${a}-${x}`;
    post(nm('add-usergroup'), 'M5', a === '41' ? ['M5-10', 'M5-11'] : ['M5-20', 'M5-21'], { body: { a, operation: 'add_user_group', newusergroup: 'p1070newug' }, narrow: { operation: 'any', newusergroup: 'post' } });
    post(nm('add-docgroup'), 'M5', a === '41' ? ['M5-10', 'M5-12'] : ['M5-20', 'M5-22'], { body: { a, operation: 'add_document_group', newdocgroup: 'p1070newdg' }, narrow: { operation: 'any', newdocgroup: 'post' } });
    post(nm('delete-usergroup'), 'M5', a === '41' ? ['M5-10', 'M5-13'] : ['M5-20', 'M5-23'], { query: { a, user_group: '1', operation: 'delete_user_group' }, narrow: { operation: 'any', user_group: 'get' }, note: 'data-evo-post のクエリ' });
    post(nm('delete-docgroup'), 'M5', a === '41' ? ['M5-10', 'M5-14'] : ['M5-20', 'M5-24'], { query: { a, document_group: '1', operation: 'delete_document_group' }, narrow: { operation: 'any', document_group: 'get' } });
    post(nm('rename-usergroup'), 'M5', a === '41' ? ['M5-10', 'M5-15', 'M5-16'] : ['M5-20', 'M5-25', 'M5-26'], { body: { a, user_group: '1', operation: 'rename_user_group', newgroupname: 'p1070renamed' }, narrow: { operation: 'any', user_group: 'post', newgroupname: 'post' } });
    post(nm('rename-docgroup'), 'M5', a === '41' ? ['M5-10', 'M5-15', 'M5-17'] : ['M5-20', 'M5-25', 'M5-27'], { body: { a, document_group: '1', operation: 'rename_document_group', newgroupname: 'p1070renamed' }, narrow: { operation: 'any', document_group: 'post', newgroupname: 'post' } });
    post(nm('link'), 'M5', a === '41' ? ['M5-10', 'M5-18'] : ['M5-20', 'M5-28'], {
        setup: [a === '41' ? 'DELETE FROM modx_membergroup_access' : 'DELETE FROM modx_webgroup_access'],
        body: { a, operation: 'add_document_group_to_user_group', user_group: '1', document_group: '1' }, narrow: { operation: 'any', user_group: 'post', document_group: 'post' } });
    post(nm('unlink'), 'M5', a === '41' ? ['M5-10', 'M5-19'] : ['M5-20', 'M5-29'], { query: { a, coupling: '1', operation: 'remove_document_group_from_user_group' }, narrow: { operation: 'any', coupling: 'get' } });
}
add('m5-acc-screen-41', 'M5', ['M5-10'], { query: { a: '40' }, narrow: {}, note: 'アクセス権の画面（フォームの形）' });

// ================= M6 ファイルブラウザ =================
const FB = 'manager/media/browser/evo/api.php';
const fbm = (name, rows, o) => add(name, 'M6', rows, Object.assign({ path: FB, pane: false, fs: true, fsPaths: ['content'] }, o));
const fbp = (name, rows, o) => post(name, 'M6', rows, Object.assign({ path: FB, pane: false, fs: true, fsPaths: ['content'] }, o));
fbm('m6-picker-list', ['M6-01', 'M6-02', 'M6-03', 'M6-04'], { query: { type: 'files', action: 'list', folder: 'sub', foldersOnly: '1' }, narrow: { foldersOnly: 'get', type: 'any', action: 'any' } });
fbm('m6-picker-list-files', ['M6-01', 'M6-02', 'M6-03'], { query: { type: 'files', action: 'list', folder: 'sub' }, narrow: { type: 'any', action: 'any' } });
fbm('m6-manage-list', ['M6-01', 'M6-02', 'M6-04'], { query: { scope: 'manage', action: 'list', folder: 'sub', foldersOnly: '1' }, narrow: { foldersOnly: 'get', scope: 'any', action: 'any' } });
fbm('m6-manage-list-files', ['M6-01', 'M6-02'], { query: { scope: 'manage', action: 'list', folder: 'sub' }, narrow: { scope: 'any', action: 'any' } });
fbp('m6-manage-mkdir', ['M6-01', 'M6-02', 'M6-05'], { query: { scope: 'manage' }, body: { scope: 'manage', action: 'mkdir', folder: 'sub', name: 'newdir' }, narrow: { folder: 'post', action: 'any', scope: 'any' } });
fbp('m6-manage-rename', ['M6-05'], { query: { scope: 'manage' }, body: { scope: 'manage', action: 'rename', folder: 'sub', target: 'only.txt', newName: 'renamed.txt' }, narrow: { folder: 'post' } });
fbp('m6-manage-rename-rootsame', ['M6-05'], { query: { scope: 'manage' }, body: { scope: 'manage', action: 'rename', folder: 'sub', target: 'same.txt', newName: 'renamed.txt' }, narrow: { folder: 'post' }, note: 'ルートにも same.txt がある' });
fbp('m6-manage-delete', ['M6-05'], { query: { scope: 'manage' }, body: { scope: 'manage', action: 'delete', folder: 'sub', 'files[]': ['only.txt'] }, narrow: { folder: 'post' } });
fbp('m6-manage-delete-rootsame', ['M6-05'], { query: { scope: 'manage' }, body: { scope: 'manage', action: 'delete', folder: 'sub', 'files[]': ['same.txt'] }, narrow: { folder: 'post' }, note: 'ルートにも same.txt がある' });
fbp('m6-manage-move', ['M6-05'], { query: { scope: 'manage' }, body: { scope: 'manage', action: 'move', folder: 'sub', dest: 'dest', 'files[]': ['same.txt'] }, narrow: { folder: 'post' } });
fbp('m6-manage-copy', ['M6-05'], { query: { scope: 'manage' }, body: { scope: 'manage', action: 'copy', folder: 'sub', dest: 'dest', 'files[]': ['same.txt'] }, narrow: { folder: 'post' } });
fbp('m6-manage-upload', ['M6-05'], { multipart: true, query: { scope: 'manage' }, body: { scope: 'manage', action: 'upload', folder: 'sub', overwrite: '0', 'files[]': { name: 'up.txt', mime: 'text/plain', text: 'uploaded' } }, narrow: { folder: 'post' }, note: '新しい名前。置かれる場所（sub かルート）を見る' });
fbp('m6-picker-upload', ['M6-05', 'M6-03'], { multipart: true, query: { type: 'files' }, body: { type: 'files', action: 'upload', folder: 'sub', 'files[]': { name: 'up.txt', mime: 'text/plain', text: 'uploaded' } }, narrow: { folder: 'post', type: 'any' } });
fbp('m6-picker-uploadpasted', ['M6-02', 'M6-03'], { multipart: true, query: {}, body: { action: 'uploadPasted', type: 'images', kind: 'doc', id: '5', 'files[]': { name: 'image.png', mime: 'image/png', b64: 'iVBORw0KGgoAAAANSUhEUgAAAAEAAAABCAYAAAAfFcSJAAAADUlEQVR42mP8z8BQDwAEhQGAhKmMIQAAAABJRU5ErkJggg==' } }, narrow: { type: 'any', action: 'any' },
    note: 'TinyMCE7 の貼り付け。action・type を本文だけで送り、URL に付けない' });
fbp('m6-manage-saveimage', ['M6-05'], { multipart: true, query: { scope: 'manage' }, body: { scope: 'manage', action: 'saveImage', folder: 'sub', mode: 'copy', target: 'q.png', image: { name: 'q.png', mime: 'image/png', b64: 'iVBORw0KGgoAAAANSUhEUgAAAAEAAAABCAYAAAAfFcSJAAAADUlEQVR42mP8z8BQDwAEhQGAhKmMIQAAAABJRU5ErkJggg==' } }, narrow: { folder: 'post' }, fsSetup: ['cp content/images/p.png content/files/sub/q.png'] });
fbp('m6-manage-download', ['M6-05'], { query: { scope: 'manage' }, body: { scope: 'manage', action: 'download', folder: 'sub', 'files[]': ['same.txt'] }, narrow: { folder: 'post' } });
fbm('m6-manage-readtext', ['M6-06'], { query: { scope: 'manage', action: 'readText', folder: 'sub', file: 'a.txt' }, narrow: { folder: 'get', scope: 'any', action: 'any' } });
fbp('m6-manage-savetext', ['M6-06'], { query: { scope: 'manage' }, body: { scope: 'manage', action: 'saveText', folder: 'sub', target: 'same.txt', content: 'edited', hash: '02c06536d3ce3e7952767b73ab096d260728110d' }, narrow: { folder: 'post' }, note: 'hash は sub/same.txt（sub-same）の sha1 に合わせる（下で上書き）' });
fbp('m6-manage-newfile-new', ['M6-06'], { query: { scope: 'manage' }, body: { scope: 'manage', action: 'newfile', folder: 'sub', name: 'new.txt' }, narrow: { folder: 'post' } });
fbp('m6-manage-unzip', ['M6-06'], { query: { scope: 'manage' }, body: { scope: 'manage', action: 'unzip', folder: 'sub', target: 'z.zip' }, narrow: { folder: 'post' },
    fsSetup: ["php -r '$z=new ZipArchive();$z->open(\"content/files/sub/z.zip\",ZipArchive::CREATE);$z->addFromString(\"zipped.txt\",\"zz\");$z->setMtimeName(\"zipped.txt\",1700000000);$z->close();'", "cp content/files/sub/z.zip content/files/z.zip"] });

// ================= M7 同梱のプラグイン・スニペット・インストーラ =================
add('m7-mm-inherit-pid', 'M7', ['M7-01'], { query: { a: '4', pid: '2' }, narrow: { pid: 'any' },
    setup: ["UPDATE modx_site_htmlsnippets SET snippet=CONCAT(snippet, '\\nmm_inherit(\\'p1070inh\\');') WHERE name='mm_rules'"], note: 'ManagerManager のルールに mm_inherit を足す' });
post('m7-mm-inherit-parent-body', 'M7', ['M7-01', 'M7-02'], { body: { a: '4', parent: '2', mode: '4', newtemplate: '2' }, narrow: { parent: 'post' },
    setup: ["UPDATE modx_site_htmlsnippets SET snippet=CONCAT(snippet, '\\nmm_inherit(\\'p1070inh\\');') WHERE name='mm_rules'"], note: 'pid が無く、本文の parent（テンプレートの切り替え）' });
add('m7-qm-edit', 'M7', ['M7-03', 'M7-05', 'M7-06'], { pane: false, query: { a: '27', id: '5', quickmanager: '1', qmrefresh: '7' }, narrow: { quickmanager: 'any', id: 'any', qmrefresh: 'any' } });
post('m7-qm-edit-body', 'M7', ['M7-03', 'M7-05', 'M7-06'], { pane: false, body: { a: '27', id: '5', mode: '27', quickmanager: '1', qmrefresh: '7' }, narrow: { quickmanager: 'any', id: 'any', qmrefresh: 'any' }, note: 'テンプレートの切り替え・保存エラーの再表示で本文に届く形' });
add('m7-qm-new', 'M7', ['M7-03', 'M7-04'], { pane: false, query: { a: '4', pid: '2', quickmanager: '1' }, narrow: { quickmanager: 'any', pid: 'any' } });
post('m7-qm-new-body', 'M7', ['M7-03', 'M7-04'], { pane: false, body: { a: '4', pid: '2', mode: '4', quickmanager: '1' }, narrow: { quickmanager: 'any', pid: 'any' } });
post('m7-qm-save', 'M7', ['M7-07'], { pane: false, body: { a: '5', id: '5', mode: 'edit', quickmanager: '1', pagetitle: 'qm-saved', template: '2', parent: '2', alias: 'qm-saved', content: 'qm body', published: '1', richtext: '1', searchable: '1', cacheable: '1', menuindex: '0', type: 'document', contentType: 'text/html', which_editor: 'none' }, narrow: { quickmanager: 'post' } });
post('m7-qm-logout', 'M7', ['M7-08', 'M7-09'], { pane: false, dirtySession: true, query: { a: '8', quickmanager: 'logout', logoutid: '5' }, narrow: { quickmanager: 'get', logoutid: 'get' }, note: 'ログアウトで管理者のセッションが消える。あと始末に入り直す' });
add('m7-ditto-request', 'M7', ['M7-11'], { user: 'none', fresh: true, path: 'index.php', query: { id: '30', ditto_display: '1' }, narrow: { ditto_display: 'any' } });
post('m7-ditto-request-body', 'M7', ['M7-11'], { user: 'none', fresh: true, csrf: false, path: 'index.php', query: { id: '30' }, body: { ditto_display: '1' }, narrow: { ditto_display: 'any' } });
add('m7-ditto-datefilter', 'M7', ['M7-12'], { user: 'none', fresh: true, path: 'index.php', query: { id: '31', dq: '2023-11-15' }, narrow: { dq: 'any' }, setup: ['UPDATE modx_site_content SET createdon=1700049600 WHERE id IN (5,7)'] });
post('m7-ditto-datefilter-body', 'M7', ['M7-12'], { user: 'none', fresh: true, csrf: false, path: 'index.php', query: { id: '31' }, body: { dq: '2023-11-15' }, narrow: { dq: 'any' }, setup: ['UPDATE modx_site_content SET createdon=1700049600 WHERE id IN (5,7)'] });
add('m7-ditto-jsonp', 'M7', ['M7-13'], { user: 'none', fresh: true, path: 'index.php', query: { id: '32', jsonp: 'cb' }, narrow: { jsonp: 'get' } });
add('m7-weblogin-form', 'M7', ['M7-16', 'M7-19', 'M7-20'], { user: 'none', fresh: true, path: 'index.php', query: { id: '33', refurl: '5' }, narrow: { refurl: 'any', id: 'get' } });
post('m7-weblogin-form-body', 'M7', ['M7-16'], { user: 'none', fresh: true, csrf: false, path: 'index.php', query: { id: '33' }, body: { refurl: '5' }, narrow: { refurl: 'any' } });
add('m7-weblogin-logout', 'M7', ['M7-14'], { user: 'none', fresh: true, path: 'index.php', query: { id: '33', webloginmode: 'lo' }, narrow: { webloginmode: 'any' } });
post('m7-weblogin-logout-body', 'M7', ['M7-14'], { user: 'none', fresh: true, csrf: false, path: 'index.php', query: { id: '33' }, body: { webloginmode: 'lo' }, narrow: { webloginmode: 'any' } });
add('m7-weblogin-activate', 'M7', ['M7-14', 'M7-17', 'M7-18'], { user: 'none', fresh: true, path: 'index.php', query: { id: '33', webloginmode: 'actp', uid: '1', token: 'p1070webtoken' }, narrow: { webloginmode: 'any', uid: 'get', token: 'get' },
    setup: ["UPDATE modx_web_users SET cachepwd='newpw|p1070webtoken|9999999999' WHERE id=1"] });
post('m7-weblogin-reminder', 'M7', ['M7-15'], { user: 'none', fresh: true, csrf: false, path: 'index.php', query: { id: '33' }, body: { cmdweblogin: '1', txtpwdrem: '1', txtwebemail: 'web@example.com' }, narrow: { txtpwdrem: 'any' },
    note: 'パスワードの再発行（メールを送る。cachepwd は乱数）' });
post('m7-weblogin-login', 'M7', ['M7-19', 'M7-20'], { user: 'none', fresh: true, csrf: false, path: 'index.php', query: { id: '33' }, body: { cmdweblogin: '1', username: 'p1070web', password: 'p1070pw', rememberme: '0' }, narrow: { id: 'get' },
    setup: ["UPDATE modx_web_users SET password=MD5('p1070pw') WHERE id=1"], note: 'ログイン成功（active_users の itemid は request_intvar(id)）' });
add('m7-weblogin-loggedin', 'M7', ['M7-20'], { user: 'none', fresh: true, path: 'index.php', query: { id: '33' }, narrow: { id: 'get' },
    setup: ["UPDATE modx_web_users SET password=MD5('p1070pw') WHERE id=1"],
    pre: [{ method: 'POST', path: 'index.php', query: { id: '33' }, body: { cmdweblogin: '1', username: 'p1070web', password: 'p1070pw', rememberme: '0' } }],
    note: 'ログイン済みの Web ユーザーが表示（active_users の itemid）' });
add('m7-install-mode-query', 'M7', ['M7-21'], { user: 'none', fresh: true, path: 'install/index.php', query: { action: 'mode' }, narrow: { action: 'any' },
    shell: ['cp install/install-config.sample.php install/install-config.php'], after: ['rm -f install/install-config.php'], note: '「最初からやり直す」のリンク' });
post('m7-install-mode-body', 'M7', ['M7-21'], { user: 'none', fresh: true, csrf: false, path: 'install/index.php', body: { action: 'mode' }, narrow: { action: 'any' },
    shell: ['cp install/install-config.sample.php install/install-config.php'], after: ['rm -f install/install-config.php'], note: 'hidden の action' });
fs.writeFileSync(__dirname + '/1070-scenarios.json', JSON.stringify(out, null, 1) + '\n');
console.log(out.length + ' scenarios');
