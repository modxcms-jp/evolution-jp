// アップデート前のスナップショットのリストアのスモーク。smoke.js から呼ばれる。これだけを流すとき:
//   NODE_PATH=<作業用>/node_modules node .claude/skills/adaptive-validation-runner/scripts/smoke-restore.js
// リストアするとサイトがアップデート待ちになる。リストアが済んでいるのに「保存できませんでした」と出さないことと、
// アップデート待ちで断られた保存では、入力を残して知らせることを確かめる
const { config, sql, appExec, login } = require('./lib');

const migrations = config.tablePrefix + 'migrations';
// アップデート待ちの状態にする・戻す（いちばん新しいマイグレーションの記録の id を変える）
const HELD = 'smoke-';
const setPending = pending => {
    sql(`UPDATE ${migrations} SET id=SUBSTRING(id, ${HELD.length + 1}) WHERE id LIKE '${HELD}%'`);
    if (pending) {
        sql(`UPDATE ${migrations} SET id=CONCAT('${HELD}', id) ORDER BY id DESC LIMIT 1`);
    }
};
const isPending = () => sql(`SELECT COUNT(*) FROM ${migrations} WHERE id LIKE '${HELD}%'`) === '1';
const waitForIdle = page => page.waitForLoadState('networkidle').catch(() => {});

async function checkRestore(browser, check) {
    const backups = () => appExec(['sh', '-c', 'ls temp/backup/*.sql 2>/dev/null || true']).split('\n').map(line => line.trim()).filter(Boolean);
    const before = backups();
    const restore = path => page.evaluate(name => {
        document.restore2.filename.value = name;
        document.restore2.save.click();
    }, path.split('/').pop());
    const page = await login(browser);
    try {
        setPending(true);
        const snapshot = appExec(['php', 'evo.php', 'db:backup', '--driver=php']).match(/Backup written: (.+)/)[1].trim();
        setPending(false);

        await page.goto(config.manager + 'index.php?a=93');
        await waitForIdle(page);
        await Promise.all([
            page.waitForURL(/\/install\//, { timeout: 60000 }).catch(() => {}),
            restore(snapshot),
        ]);
        const restored = isPending();
        check('リストア: アップデート前のスナップショットに戻すと、失敗と知らせずにアップデーターを開く', restored && /\/install\//.test(page.url()), `pending=${restored} url=${page.url()}`);

        setPending(false);
        appExec(['sh', '-c', 'echo "SELECT * FROM $1;" >> "$2"', 'sh', `${config.tablePrefix}smoke_missing`, snapshot]);
        await page.goto(config.manager + 'index.php?a=93');
        await waitForIdle(page);
        await restore(snapshot);
        const failure = await page.waitForSelector('.errmsg:has-text("番目の文で失敗しました")', { state: 'attached', timeout: 60000 }).then(() => true, () => false);
        const halfway = isPending();
        check('リストア: 途中で失敗し、アップデート待ちになったときは、失敗したことを知らせる', failure && halfway, `pending=${halfway} url=${page.url()}`);

        setPending(false);
        const editor = await login(browser);
        await editor.goto(config.manager + 'index.php?a=4');
        await waitForIdle(editor);
        await editor.fill('[name="pagetitle"]', 'smoke restore');
        setPending(true);
        await editor.evaluate(() => document.querySelector('form[name="mutate"]').requestSubmit());
        const told = await editor.waitForSelector('dialog[open]', { timeout: 15000 }).then(() => true, () => false);
        const kept = await editor.inputValue('[name="pagetitle"]').catch(() => '');
        const saved = Number(sql(`SELECT COUNT(*) FROM ${config.tablePrefix}site_content WHERE pagetitle='smoke restore'`));
        check('アップデート待ち: 断られた保存は、入力を残して知らせる', told && kept === 'smoke restore' && saved === 0, JSON.stringify({ told, kept, saved, url: editor.url() }));
        await editor.context().close();
    } finally {
        setPending(false);
        // このスモークのスナップショットと、リストアの前に自動で取られた控えを消す
        const added = backups().filter(path => !before.includes(path));
        if (added.length) {
            appExec(['rm', '-f', ...added]);
        }
        await page.context().close();
    }
}

module.exports = { checkRestore };

if (require.main === module) {
    const { chromium } = require('playwright');
    (async () => {
        const browser = await chromium.launch();
        let failed = 0;
        try {
            await checkRestore(browser, (label, ok, detail = '') => {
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
