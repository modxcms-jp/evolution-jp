// 公開側で、Web 側の非公開（privateweb）の文書が誰に見えるかのスモーク（#2664）。smoke.js から呼ばれる。これだけを流すとき:
//   NODE_PATH=<作業用>/node_modules node .claude/skills/adaptive-validation-runner/scripts/smoke-private-docs.js
// 管理画面にログイン中の管理者には、開いたページだけが見え、一覧・メニュー・埋め込みは訪問者と同じこと、
// グループに所属する会員には今までどおり見えることを確かめる
const { config, sql, login, newPage, refreshCache } = require('./lib');

const t = name => config.tablePrefix + name;
const [FOLDER, SECRET, OPEN, GROUP, TV, INHERIT_TV, CODE] = [99941, 99942, 99943, 99941, 99941, 99942, 99941];
const TITLE = 'smoke-private-title';
const SETTINGS = ['cache_type', 'disable_cache_at_login', 'allow_mgr2web', 'enable_bindings'];
// 取得の関数ごとに、非公開の文書が取れたか
const SNIPPET = `$id = ${SECRET}; $evo = evo(); $has = function ($rows) use ($id) { return in_array($id, array_column((array) $rows, 'id')); };
return 'result:' . json_encode([
    'getDocumentObject' => (bool) $evo->getDocumentObject('id', $id),
    'getDocument' => (bool) $evo->getDocument($id),
    'getDocuments' => $has($evo->getDocuments([${OPEN}, $id])),
    'getField' => (bool) $evo->getField('pagetitle', $id),
    'getPageInfo' => (bool) $evo->getPageInfo($id),
    'getAllChildren' => $has($evo->getAllChildren(${FOLDER})),
    'getActiveChildren' => $has($evo->getActiveChildren(${FOLDER})),
    'getDocumentChildren' => $has($evo->getDocumentChildren(${FOLDER})),
]) . ':end';`;
// X-Smoke-Group を送った人を、そのグループの会員にする
const PLUGIN = `if (serverv('HTTP_X_SMOKE_GROUP')) { sessionv('*webValidated', 1); sessionv('*webInternalKey', 1); sessionv('*webDocgroups', [(int) serverv('HTTP_X_SMOKE_GROUP')]); }`;
const hex = text => `UNHEX('${Buffer.from(text).toString('hex')}')`;

async function checkPrivateDocs(browser, check) {
    const before = SETTINGS.map(name => [name, sql(`SELECT setting_value FROM ${t('system_settings')} WHERE setting_name='${name}'`).trim()]);
    const set = ([name, value]) => sql(`REPLACE INTO ${t('system_settings')} (setting_name, setting_value) VALUES ('${name}', '${value}')`);
    const clear = () => {
        sql(`DELETE FROM ${t('site_content')} WHERE id IN (${FOLDER}, ${SECRET}, ${OPEN});
            DELETE FROM ${t('document_groups')} WHERE document_group=${GROUP};
            DELETE FROM ${t('site_tmplvar_contentvalues')} WHERE tmplvarid IN (${TV}, ${INHERIT_TV});
            DELETE FROM ${t('site_tmplvar_templates')} WHERE tmplvarid IN (${TV}, ${INHERIT_TV});
            DELETE FROM ${t('site_tmplvars')} WHERE id IN (${TV}, ${INHERIT_TV});
            DELETE FROM ${t('site_templates')} WHERE id=${CODE};
            DELETE FROM ${t('site_snippets')} WHERE id=${CODE};
            DELETE FROM ${t('site_plugins')} WHERE id=${CODE};
            DELETE FROM ${t('site_plugin_events')} WHERE pluginid=${CODE}`);
    };
    // 1.3 系で文書グループの絞り込みを外すのは、ロール 1 だけ（インストールで作る管理者はロール 2）
    const role = sql(`SELECT role FROM ${t('user_attributes')} WHERE internalKey=1`).trim();
    sql(`UPDATE ${t('user_attributes')} SET role=1 WHERE internalKey=1`);
    const admin = await login(browser);
    const guest = await newPage(browser);
    const member = await newPage(browser);
    try {
        clear();
        const list = '<p class="ditto">[!Ditto?parents=' + FOLDER + '&display=all&tpl=@CODE:([+id+])!]</p><p class="menu">[!Wayfinder?startId=' + FOLDER + '!]</p>';
        sql(`INSERT INTO ${t('site_templates')} (id, templatename, description, content) VALUES (${CODE}, 'smoke_private', '', '[*content*]');
            INSERT INTO ${t('site_tmplvars')} (id, name, caption, description, type, elements, display) VALUES (${TV}, 'smoke_private_tv', '', '', 'text', '', '');
            INSERT INTO ${t('site_tmplvars')} (id, name, caption, description, type, elements, display) VALUES (${INHERIT_TV}, 'smoke_private_inherit', '', '', 'text', '', '');
            INSERT INTO ${t('site_tmplvar_templates')} (tmplvarid, templateid) VALUES (${TV}, ${CODE}), (${INHERIT_TV}, ${CODE});
            INSERT INTO ${t('site_tmplvar_contentvalues')} (tmplvarid, contentid, value) VALUES (${TV}, ${SECRET}, 'smoke-private-tv'),
                (${INHERIT_TV}, ${SECRET}, '@INHERIT'), (${INHERIT_TV}, ${FOLDER}, 'from-parent');
            INSERT INTO ${t('site_snippets')} (id, name, description, snippet) VALUES (${CODE}, 'smoke_private', '', ${hex(SNIPPET)});
            INSERT INTO ${t('site_plugins')} (id, name, description, plugincode) VALUES (${CODE}, 'smoke_private', '', ${hex(PLUGIN)});
            INSERT INTO ${t('site_plugin_events')} (pluginid, evtid) SELECT ${CODE}, id FROM ${t('system_eventnames')} WHERE name='OnGetConfig';
            INSERT INTO ${t('site_content')} (id, type, contentType, pagetitle, parent, isfolder, published, alias, template, content, cacheable, privateweb) VALUES
                (${FOLDER}, 'document', 'text/html', 'smoke private folder', 0, 1, 1, 'smoke-private-folder', ${CODE}, ${hex(`[!smoke_private!]${list}`)}, 0, 0),
                (${SECRET}, 'document', 'text/html', '${TITLE}', ${FOLDER}, 0, 1, 'smoke-private-secret', ${CODE}, ${hex(`[!smoke_private!]tv=[*smoke_private_tv*] self=[*pagetitle@${SECRET}*] inherit=[*smoke_private_inherit*]`)}, 1, 1),
                (${OPEN}, 'document', 'text/html', 'smoke private open', ${FOLDER}, 0, 1, 'smoke-private-open', ${CODE}, ${hex(`embed=[*pagetitle@${SECRET}*];`)}, 1, 0);
            INSERT INTO ${t('document_groups')} (document_group, document) VALUES (${GROUP}, ${SECRET})`);
        [['cache_type', '1'], ['disable_cache_at_login', '0'], ['allow_mgr2web', '0'], ['enable_bindings', '1']].forEach(set);
        await refreshCache(admin);

        const get = async (page, id, headers = {}) => {
            const res = await page.request.get(`${config.base}/index.php?id=${id}`, { headers });
            const text = await res.text();
            const found = JSON.parse((text.match(/result:(\{.*?\}):end/) || [0, '{}'])[1]);
            return { status: res.status(), text, found: Object.keys(found).filter(name => found[name]).join() };
        };
        const listed = view => [/class="ditto">[^<]*\(99942\)/.test(view.text), view.text.includes(TITLE)].map(Number).join('');
        const summary = view => `${view.found}|${listed(view)}`;

        const byGuest = await get(guest, FOLDER);
        const byAdmin = await get(admin, FOLDER);
        check('非公開の文書: ほかのページの取得の関数・一覧・メニューは、管理者にも訪問者と同じ結果になる',
            /class="ditto">[^<]*\(99943\)/.test(byGuest.text) && summary(byGuest) === '|00' && summary(byAdmin) === '|00', `${summary(byGuest)} / ${summary(byAdmin)}`);

        const own = await get(admin, SECRET);
        const refused = await get(guest, SECRET);
        check('非公開の文書: 管理者が開いたページは、内容・TV（@INHERIT も）・そのページ自身の値が出て、訪問者には出ない',
            own.status === 200 && own.text.includes(`tv=smoke-private-tv self=${TITLE} inherit=from-parent`) && own.found === 'getDocumentObject,getDocument,getField,getPageInfo'
            && !refused.text.includes('smoke-private-tv'), `${own.status} ${own.found} ${own.text.slice(-120)}`);

        // 管理者が先に開いて作ったページのキャッシュ
        const adminEmbed = (await get(admin, OPEN)).text.match(/embed=[^;]*;/)[0];
        const guestEmbed = (await get(guest, OPEN)).text.match(/embed=[^;]*;/)[0];
        check('非公開の文書: 管理者が開いたあとのページのキャッシュから、訪問者に埋め込みの値が出ない',
            adminEmbed === 'embed=;' && guestEmbed === 'embed=;', `${adminEmbed} ${guestEmbed}`);

        const byMember = await get(member, FOLDER, { 'X-Smoke-Group': String(GROUP) });
        check('非公開の文書: グループに所属する会員には、取得の関数と一覧（Ditto）に出る',
            byMember.found.split(',').length === 8 && listed(byMember)[0] === '1', summary(byMember));
    } finally {
        clear();
        sql(`UPDATE ${t('user_attributes')} SET role=${Number(role)} WHERE internalKey=1`);
        before.forEach(([name, value]) => (value === '' ? sql(`DELETE FROM ${t('system_settings')} WHERE setting_name='${name}'`) : set([name, value])));
        await refreshCache(admin);
        for (const page of [admin, guest, member]) {
            await page.context().close();
        }
    }
}

module.exports = { checkPrivateDocs };

if (require.main === module) {
    const { chromium } = require('playwright');
    (async () => {
        const browser = await chromium.launch();
        let failed = 0;
        try {
            await checkPrivateDocs(browser, (label, ok, detail = '') => {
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
