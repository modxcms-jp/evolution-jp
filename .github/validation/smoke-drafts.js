// 下書き（a=128〜134・予約の採用・予定の一覧・完全な削除）のスモーク。smoke.js から呼ばれる。これだけを流すとき:
//   NODE_PATH=<作業用>/node_modules node .github/validation/smoke-drafts.js
// 画面の操作と同じ要求を送り、DB の行で結果を確かめる。下書きの表の形を知るのは draftTable のメソッドだけ
const path = require('path');
const { execFileSync } = require('child_process');
const { config, sql, appExec, refreshCache, sleep, login } = require('./lib');

const t = name => config.tablePrefix + name;
const quote = value => `'${String(value).replace(/\\/g, '\\\\').replace(/'/g, "''")}'`;

const draftTable = {
    // 「状態|理由のコード:項目名」。無ければ空文字
    state: id => sql(`SELECT CONCAT(status, '|', failure_code, IF(failure_field='', '', ':'), failure_field) FROM ${t('site_drafts')} WHERE docid=${id}`),
    count: id => Number(sql(`SELECT COUNT(*) FROM ${t('site_drafts')} WHERE docid=${id}`)),
    pubDate: id => Number(sql(`SELECT pub_date FROM ${t('site_drafts')} WHERE docid=${id}`)),
    content: id => sql(`SELECT content FROM ${t('site_drafts')} WHERE docid=${id}`),
    setContent: (id, content) => sql(`UPDATE ${t('site_drafts')} SET content=${quote(content)} WHERE docid=${id}`),
    // この文書の下書きの中身を変える UPDATE を、DB で失敗させる
    rejectSave: id => sql(`CREATE TRIGGER smoke_draft_reject BEFORE UPDATE ON ${t('site_drafts')} FOR EACH ROW
        BEGIN IF NEW.docid=${id} AND NEW.content<>OLD.content THEN SIGNAL SQLSTATE '45000' SET MESSAGE_TEXT='smoke reject'; END IF; END`.replace(/^/, 'DELIMITER //\n') + ' //'),
    acceptSave: () => sql('DROP TRIGGER IF EXISTS smoke_draft_reject'),
    remove: ids => sql(`DELETE FROM ${t('site_drafts')} WHERE docid IN (${ids})`),
};

async function checkDrafts(browser, check) {
    const ids = { save: 99981, now: 99982, reserve: 99983, due: 99984, tooLong: 99985, trashed: 99986, broken: 99987, purge: 99988, weblink: 99990, race1: 99991, race2: 99992, race3: 99993, race4: 99994, race5: 99995 };
    const all = Object.values(ids).join();
    const tvId = 99981;
    const pluginId = 99981;
    const eventLog = 'temp/smoke-draft-events.log';
    const content = t('site_content');
    const drop = () => {
        draftTable.acceptSave();
        draftTable.remove(all);
        sql(`DELETE FROM ${content} WHERE id IN (${all}); DELETE FROM ${t('site_tmplvar_contentvalues')} WHERE tmplvarid=${tvId};
            DELETE FROM ${t('site_tmplvar_templates')} WHERE tmplvarid=${tvId}; DELETE FROM ${t('site_tmplvars')} WHERE id=${tvId};
            DELETE FROM ${t('site_plugins')} WHERE id=${pluginId}; DELETE FROM ${t('site_plugin_events')} WHERE pluginid=${pluginId}`);
        appExec(['rm', '-f', eventLog]);
    };
    const enableDraft = sql(`SELECT setting_value FROM ${t('system_settings')} WHERE setting_name='enable_draft'`);
    const setEnableDraft = value => sql(`REPLACE INTO ${t('system_settings')} (setting_name, setting_value) VALUES ('enable_draft', ${quote(value)})`);

    const page = await login(browser);
    try {
        drop();
        setEnableDraft('1');
        const template = sql(`SELECT template FROM ${content} WHERE id=1`);
        sql(`INSERT INTO ${content} (id, type, contentType, pagetitle, longtitle, parent, published, createdon, editedon, editedby, template, alias, content) VALUES
            ${Object.entries(ids).map(([name, id]) => `(${id}, 'document', 'text/html', 'smoke ${name}', 'long ${name}', 0, 1, 1000, 1000, 1, ${template}, 'smoke-draft-${name.toLowerCase()}', 'body ${name}')`).join()};
            INSERT INTO ${t('site_tmplvars')} (id, type, name, caption, description, display, default_text, version) VALUES (${tvId}, 'text', 'smokeDraftTv', 'smoke', '', '', '', '');
            INSERT INTO ${t('site_tmplvar_templates')} (tmplvarid, templateid) VALUES (${tvId}, ${template});
            INSERT INTO ${t('site_tmplvar_contentvalues')} (tmplvarid, contentid, value) VALUES (${tvId}, ${ids.now}, 'tv before');
            INSERT INTO ${t('site_plugins')} (id, name, moduleguid, version, plugincode) VALUES (${pluginId}, 'smokeDraftEvents', '', '',
                ${quote("$p = evo()->event->params; foreach ((array)$p['docid'] as $id) { file_put_contents(MODX_BASE_PATH . '" + eventLog + "', $p['type'] . ':' . $id . \"\\n\", FILE_APPEND | LOCK_EX); }")});
            INSERT INTO ${t('site_plugin_events')} (pluginid, evtid, priority) SELECT ${pluginId}, id, 0 FROM ${t('system_eventnames')} WHERE name='OnDocPublished'`);
        await refreshCache(page);
        await page.goto(config.manager);

        const doc = (id, columns = 'pagetitle, longtitle, content') => sql(`SELECT CONCAT_WS('|', ${columns}) FROM ${content} WHERE id=${id}`);
        const tv = id => sql(`SELECT value FROM ${t('site_tmplvar_contentvalues')} WHERE tmplvarid=${tvId} AND contentid=${id}`);
        const events = () => appExec(['sh', '-c', `sort ${eventLog} 2>/dev/null || true`]).split('\n').filter(Boolean);
        const post = (url, data = {}) => page.evaluate(async ([url, data]) => {
            const res = await Evo.post(url, data);
            return res.url.replace(/^.*\//, '');
        }, [url, data]);
        const open = url => page.evaluate(async url => (await fetch(url)).text(), url);
        const save = (id, title, more = {}) => post('index.php?a=128', { id, pagetitle: title, content: 'draft body', after_save: 'close', ...more });
        // 日付の欄に入れる形（サイトの時刻）。UNIX 秒から作る
        const dateText = at => new Date((at + 9 * 3600) * 1000).toISOString().slice(0, 19).replace(/-/g, '/').replace('T', ' ');
        const serverNow = () => Number(appExec(['date', '+%s']));
        const reserve = (id, at) => post('index.php?a=129', { id, publishoption: 'reserve', pub_date: dateText(at) });
        const visit = () => fetch(config.base + '/', { headers: { 'Accept-Language': 'ja' } }).then(res => res.status);
        const later = serverNow() + 86400;

        // 保存
        await save(ids.save, 'draft one');
        const first = [draftTable.count(ids.save), draftTable.state(ids.save), doc(ids.save)].join();
        await save(ids.save, 'draft two');
        const form = await open(`index.php?a=131&id=${ids.save}`);
        check('下書き: 保存で 1 件でき、保存し直しても 1 件のままで、文書は変わらず、画面に保存した題名が出る',
            first === '1,draft|,smoke save|long save|body save' && draftTable.count(ids.save) === 1 && doc(ids.save) === 'smoke save|long save|body save'
            && form.includes('value="draft two"'), JSON.stringify({ first, count: draftTable.count(ids.save), shown: form.includes('value="draft two"') }));
        await post('index.php?a=130', { id: ids.save });
        check('下書き: 削除で行が消え、文書は変わらない', draftTable.count(ids.save) === 0 && doc(ids.save) === 'smoke save|long save|body save');

        // 今すぐ採用。送らなかった項目（longtitle）は変えない
        await save(ids.now, 'adopted now', { ['tv' + tvId]: 'tv after' });
        const tvBefore = tv(ids.now);
        await post('index.php?a=129', { id: ids.now, publishoption: 'now' });
        const adopted = { doc: doc(ids.now), tv: tv(ids.now), left: draftTable.count(ids.now), events: events().join() };
        check('下書き: 今すぐ採用で題名・本文・テンプレート変数が文書に入り、下書きが消えて、イベントが 1 回出る',
            tvBefore === 'tv before' && adopted.doc === 'adopted now|long now|draft body' && adopted.tv === 'tv after' && adopted.left === 0
            && adopted.events === `draftManual:${ids.now}`, JSON.stringify({ tvBefore, ...adopted }));
        await post('index.php?a=129', { id: ids.now, publishoption: 'now' });
        check('下書き: 下書きの無い文書を採用しても、イベントは出ない', events().length === 1, events().join());

        // 予約と取り消し
        await save(ids.reserve, 'reserved');
        await reserve(ids.reserve, later);
        const reserved = { state: draftTable.state(ids.reserve), date: draftTable.pubDate(ids.reserve) === later };
        const inSchedule = async id => (await open('index.php?a=70')).includes(`index.php?a=131&amp;id=${id}"`);
        reserved.listed = await inSchedule(ids.reserve);
        check('下書き: 予約すると予約中になり、指定した日時で予定の一覧に出る', reserved.state === 'scheduled|' && reserved.date && reserved.listed, JSON.stringify(reserved));
        const dashboard = await open('index.php?a=2');
        check('下書き: ダッシュボードの予定に、予約した下書きが出る', dashboard.includes(`index.php?a=131&amp;id=${ids.reserve}"`));
        const link = ((await open('index.php?a=70')).match(new RegExp(`href="([^"]*smoke-draft-reserve[^"]*mgr_preview=draft)"`)) || [])[1] || '';
        const previewed = link ? await open(link) : '';
        const published = await open(`${config.base}/smoke-draft-reserve.html`);
        check('下書き: 予定の一覧の「プレビュー」が、下書きの内容を出す', previewed.includes('reserved') && previewed.includes('draft body') && published.includes('body reserve'),
            JSON.stringify({ link, previewed: previewed.length, published: published.includes('body reserve') }));
        // ウェブリンクは、公開中のリンク先でなく、下書きのリンク先へ送る
        sql(`UPDATE ${content} SET type='reference', content='https://example.com/before' WHERE id=${ids.weblink}`);
        await refreshCache(page);
        await save(ids.weblink, 'link', { content: 'https://example.com/after' });
        await reserve(ids.weblink, later);
        const linkRow = (await open('index.php?a=70')).match(/href="([^"]*smoke-draft-weblink[^"]*mgr_preview=draft)"/) || [];
        const redirected = linkRow[1] ? await page.request.get(linkRow[1], { maxRedirects: 0 }) : null;
        check('下書き: 予定の一覧の「プレビュー」が、ウェブリンクでは下書きのリンク先へ送る',
            redirected && redirected.headers().location === 'https://example.com/after', JSON.stringify({ link: linkRow[1], to: redirected && redirected.headers().location }));
        draftTable.remove([ids.weblink]);
        const anonymous = await fetch(link || config.base, { redirect: 'manual', headers: { 'Accept-Language': 'ja' } });
        // 名前を変えたサイトでは、転送先で管理画面の URL が分かるので 404 にする
        check('下書き: ログインしていなければ、プレビューの URL はログイン画面へ送る（管理画面の URL を変えたサイトでは 404）',
            config.managerName === 'manager'
                ? anonymous.status === 302 && (anonymous.headers.get('location') || '').endsWith('/manager/')
                : anonymous.status === 404 && !anonymous.headers.get('location'), `${anonymous.status} ${anonymous.headers.get('location')}`);
        const reservedForm = await open(`index.php?a=133&id=${ids.reserve}`);
        check('下書き: 予約中の下書きの採用の画面に、予約した日時が出る', reservedForm.includes(`value="${dateText(later)}"`), (reservedForm.match(/name="pub_date"[^>]*/) || [''])[0]);
        await post(`index.php?a=134&id=${ids.reserve}&back=publist`);
        const cancelled = { state: draftTable.state(ids.reserve), date: draftTable.pubDate(ids.reserve) === later, listed: await inSchedule(ids.reserve) };
        check('下書き: 予約を取り消すとふつうの下書きに戻り、日時は残り、予定の一覧から消える',
            cancelled.state === 'draft|' && cancelled.date && !cancelled.listed, JSON.stringify(cancelled));
        const adoptForm = await open(`index.php?a=133&id=${ids.reserve}`);
        check('下書き: 採用の画面に、前に指定した日時が出る', adoptForm.includes(`value="${dateText(later)}"`), (adoptForm.match(/name="pub_date"[^>]*/) || [''])[0]);
        await reserve(ids.reserve, later);
        await save(ids.reserve, 'kept', { after_save: 'save_scheduled' });
        const kept = draftTable.state(ids.reserve);
        await save(ids.reserve, 'released');
        check('下書き: 予約中に「再指定」で保存すると予約が残り、ふつうに保存すると外れる',
            kept === 'scheduled|' && draftTable.state(ids.reserve) === 'draft|', JSON.stringify({ kept, after: draftTable.state(ids.reserve) }));

        // 予約を外したあとに保存が失敗したとき（中身を変える UPDATE を DB で失敗させる）
        await reserve(ids.reserve, later);
        const before = draftTable.content(ids.reserve);
        draftTable.rejectSave(ids.reserve);
        const rejected = await page.evaluate(async ([url, data]) => {
            const res = await Evo.post(url, data);
            return { url: res.url, text: await res.text() };
        }, ['index.php?a=128', { id: ids.reserve, pagetitle: 'lost', content: 'x', after_save: 'close' }]).catch(e => ({ url: 'a=128', text: String(e) }));
        draftTable.acceptSave();
        check('下書き: 保存に失敗すると保存の画面で止まり、予約は外れ、前の中身がふつうの下書きで残る',
            /a=128/.test(rejected.url) && draftTable.state(ids.reserve) === 'draft|' && draftTable.content(ids.reserve) === before,
            JSON.stringify({ url: rejected.url, text: rejected.text.slice(0, 200), state: draftTable.state(ids.reserve) }));

        // 予約の採用が済んだあとに「再指定」で保存しても、日時の無い予約にならない
        await save(ids.save, 'gone', { after_save: 'save_scheduled' });
        check('下書き: 下書きの行が無いときに「再指定」で保存すると、ふつうの下書きになる', draftTable.state(ids.save) === 'draft|', draftTable.state(ids.save));

        // 時刻の来た予約は、公開側の要求で採用する。採用できない 3 件も同じ時刻に予約する
        const waitUntil = async at => {
            while (serverNow() <= at) {
                await sleep(500);
            }
        };
        const scheduledEvents = () => events().filter(line => line.startsWith('draftScheduled:')).join();
        const due = [ids.due, ids.tooLong, ids.trashed, ids.broken];
        for (const id of due) {
            await save(id, 'adopted later');
        }
        const at = serverNow() + 15;
        for (const id of due) {
            await reserve(id, at);
        }
        const early = { reserved: due.every(id => draftTable.state(id) === 'scheduled|'), doc: doc(ids.due) };
        draftTable.setContent(ids.tooLong, `a:1:{s:9:"pagetitle";s:300:"${'x'.repeat(300)}";}`);
        draftTable.setContent(ids.broken, 'broken');
        sql(`UPDATE ${content} SET deleted=1 WHERE id=${ids.trashed}`);
        await waitUntil(at);
        const status = await visit();
        await visit();
        check('下書き: 時刻の来た予約は、公開側の要求で文書に入り、下書きが消えて、イベントが 1 回出る',
            early.reserved && early.doc.startsWith('smoke due|') && status === 200 && doc(ids.due) === 'adopted later|long due|draft body'
            && draftTable.count(ids.due) === 0 && scheduledEvents() === `draftScheduled:${ids.due}`,
            JSON.stringify({ early, status, doc: doc(ids.due), left: draftTable.count(ids.due), events: scheduledEvents() }));
        const failed = [ids.tooLong, ids.trashed, ids.broken].map(draftTable.state);
        check('下書き: 採用できない予約は、理由を付けて失敗になり、文書は変わらず、日時は残る',
            failed.join() === 'failed|too_long:pagetitle,failed|deleted,failed|unreadable'
            && [ids.tooLong, ids.trashed, ids.broken].every(id => /^smoke /.test(doc(id)) && draftTable.pubDate(id) === at), failed.join());
        const schedule = await open('index.php?a=70');
        const failedTable = schedule.slice(schedule.indexOf('id="lyr4"'));
        check('下書き: 失敗した予約が、予定の一覧の失敗の表に出る',
            schedule.includes('id="lyr4"') && [ids.tooLong, ids.trashed, ids.broken].every(id => failedTable.includes(`id=${id}"`)));
        const failedForm = await open(`index.php?a=131&id=${ids.tooLong}`);
        const tree = await open('index.php?a=1&f=nodes&parent=0&expandAll=0');
        check('下書き: 失敗した下書きの画面に理由が出る', /<p class="warning">[^<]*<\/p>/.test(failedForm), (failedForm.match(/<p class="warning">[^<]*/) || [''])[0]);
        const treeRow = id => {
            const row = (tree.match(new RegExp(`<div id="node${id}"[\\s\\S]*?class="treeNode"[\\s\\S]*?</div>`)) || [''])[0];
            return `${(row.match(/data-draft="."/) || ['行が無い'])[0]} ${row.includes('予約の採用に失敗した下書き') ? '失敗' : ''}`.trim();
        };
        const treeRows = [ids.tooLong, ids.reserve, ids.due].map(treeRow);
        check('下書き: ツリーの行が、下書きの有無と失敗を示す', treeRows.join() === 'data-draft="1" 失敗,data-draft="1",data-draft="0"', treeRows.join());

        await save(ids.tooLong, 'fixed');
        const afterSave = draftTable.state(ids.tooLong);
        await reserve(ids.tooLong, later);
        check('下書き: 失敗した下書きは、保存し直しても理由が残り、予約し直すと消える',
            afterSave === 'failed|too_long:pagetitle' && draftTable.state(ids.tooLong) === 'scheduled|', JSON.stringify({ afterSave, reserved: draftTable.state(ids.tooLong) }));

        // 同時の要求。二重に採用するとイベントも重なる。1 件では要求が重なりにくいので 5 件にする
        const race = [ids.race1, ids.race2, ids.race3, ids.race4, ids.race5];
        for (const id of race) {
            await save(id, 'adopted once');
        }
        const raceAt = serverNow() + 15;
        for (const id of race) {
            await reserve(id, raceAt);
        }
        const raceReserved = race.every(id => draftTable.state(id) === 'scheduled|');
        await waitUntil(raceAt);
        await Promise.all(Array.from({ length: 10 }, visit));
        const raceEvents = race.map(id => events().filter(line => line === `draftScheduled:${id}`).length);
        check('下書き: 時刻の来た予約は、公開側へ同時に 10 本の要求が来ても、1 回ずつ採用され、イベントも 1 回ずつ出る',
            raceReserved && race.every(id => doc(id).startsWith('adopted once|') && draftTable.count(id) === 0) && raceEvents.every(n => n === 1),
            JSON.stringify({ raceReserved, docs: race.map(id => doc(id)), events: raceEvents }));

        // 下書きの本文に残った Data URI の画像を、CLI でファイルにする。
        // SQL で入れるシリアライズは ASCII だけにする（MySQL 5.7 のクライアントは latin1 で送るので、長さが合わなくなる）
        const gif = 'data:image/gif;base64,R0lGODlhAQABAIAAAAAAAP///yH5BAEAAAAALAAAAAABAAEAAAIBRAA7';
        const withImage = `<p><img src="${gif}" alt=""></p>`;
        await save(ids.save, 'image');
        draftTable.setContent(ids.save, `a:1:{s:7:"content";s:${withImage.length}:"${withImage}";}`);
        appExec(['php', 'evo.php', 'content:extract-datauri', `--ids=${ids.save}`]);
        const extracted = draftTable.content(ids.save);
        const image = (extracted.match(/src="([^"]+)"/) || [])[1] || '';
        check('下書き: CLI の content:extract-datauri が、下書きの本文の画像をファイルにする',
            /^[^:]+\/pasted-doc-\d+-\d+\.gif$/.test(image) && (await open(`index.php?a=131&id=${ids.save}`)).includes(image.split('/').pop()), extracted);
        if (/^[\w./-]+pasted-doc-\d+-\d+\.gif$/.test(image) && !image.includes('..')) {
            appExec(['rm', '-f', image.replace(/^\//, '')]);
        }

        // 採用と編集がぶつかったときの行の結果
        const regression = (() => {
            try {
                // 配布 zip から入れたサイトには .github/ が無いので、コンテナへ写して動かす
                execFileSync('docker', ['cp', path.join(__dirname, 'draft-regression.php'), `${config.appContainer}:/tmp/draft-regression.php`], { stdio: ['ignore', 'pipe', 'pipe'] });
                return appExec(['php', '/tmp/draft-regression.php']);
            } catch (e) {
                return `${e.stdout || ''}\nFAIL 終了コード ${e.status} ${e.stderr || ''}`;
            }
        })();
        for (const line of regression.split('\n').filter(Boolean)) {
            check(`下書きの行: ${line.replace(/^(PASS|FAIL) /, '')}`, line.startsWith('PASS '));
        }

        // 完全な削除
        await save(ids.purge, 'purged');
        sql(`UPDATE ${content} SET deleted=1 WHERE id=${ids.purge}`);
        const beforePurge = draftTable.count(ids.purge);
        await post(`index.php?a=64&id=${ids.purge}`);
        check('下書き: 文書を完全に削除すると、その文書の下書きだけが消える',
            beforePurge === 1 && doc(ids.purge) === '' && draftTable.count(ids.purge) === 0 && draftTable.count(ids.reserve) === 1,
            JSON.stringify({ beforePurge, doc: doc(ids.purge), left: draftTable.count(ids.purge) }));
    } finally {
        drop();
        if (enableDraft === '') {
            sql(`DELETE FROM ${t('system_settings')} WHERE setting_name='enable_draft'`);
        } else {
            setEnableDraft(enableDraft);
        }
        await refreshCache(page);
        await page.context().close();
    }
}

module.exports = { checkDrafts };

if (require.main === module) {
    (async () => {
        const { chromium } = require('playwright');
        const browser = await chromium.launch({ headless: true });
        let failed = 0;
        let total = 0;
        try {
            await checkDrafts(browser, (name, ok, detail = '') => {
                total++;
                failed += ok ? 0 : 1;
                console.log(`${ok ? 'PASS' : 'FAIL'} ${name}${detail ? ' -- ' + detail : ''}`);
            });
        } finally {
            await browser.close();
        }
        console.log(`\n${total - failed}/${total} PASS`);
        process.exit(failed ? 1 : 0);
    })().catch(e => {
        console.error('FAIL', e.message, e.stderr ? String(e.stderr) : '');
        process.exit(1);
    });
}
