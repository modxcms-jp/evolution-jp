// サイトのキャッシュの作り直しが、同時の要求とぶつかっても壊れないことの検査。smoke.js から呼ばれる。これだけを流すとき:
//   NODE_PATH=<作業用>/node_modules node .claude/skills/adaptive-validation-runner/scripts/smoke-cache.js
const { config, sql, appExec, sleep } = require('./lib');

const t = name => config.tablePrefix + name;

// 消去を 5 回くり返すあいだ、サイトのキャッシュのファイルが無い瞬間を数える（コンテナの中で動かす）
const WATCH_FILES = `
$dir = 'temp/cache/';
$names = ['siteCache.idx.php', 'config.siteCache.idx.php', 'plugin.siteCache.idx.php', 'basicConfig.php', '.htaccess'];
$process = proc_open('for i in 1 2 3 4 5; do php evo.php cache:clear >/dev/null || exit 1; done', [], $pipes);
$missing = [];
do {
    $running = proc_get_status($process);
    foreach ($names as $name) {
        clearstatcache(true, $dir . $name);
        if (!file_exists($dir . $name)) {
            $missing[$name] = ($missing[$name] ?? 0) + 1;
        }
    }
} while ($running['running']);
echo json_encode(['exit' => $running['exitcode'], 'missing' => $missing]);
`;

async function checkCache(check) {
    const content = t('site_content');
    const pluginId = 99971;
    const eventLog = 'temp/smoke-cache-events.log';
    const publish = [99971, 99972, 99973];
    const unpublish = [99974, 99975, 99976];
    const all = [...publish, ...unpublish];
    const writing = 'temp/cache/tmpSmokeWriting';
    const backups = ['temp/cache/bktempSmoke', 'temp/cache/dumpSmoke'];
    const abandoned = 'temp/cache/tmpSmokeAbandoned';
    const plugin = 'temp/cache/smokeCache.php';
    const clear = () => appExec(['php', 'evo.php', 'cache:clear']);
    const drop = () => {
        sql(`DELETE FROM ${content} WHERE id IN (${all}); DELETE FROM ${t('site_plugins')} WHERE id=${pluginId};
            DELETE FROM ${t('site_plugin_events')} WHERE pluginid=${pluginId}`);
        appExec(['rm', '-f', eventLog, writing, ...backups, abandoned, plugin]);
    };

    try {
        drop();
        clear();

        // 別の要求が書いている途中の一時ファイルと、途中で落ちた要求が残した古い一時ファイル
        appExec(['touch', writing, ...backups, plugin]);
        appExec(['touch', '-d', '2 hours ago', abandoned]);
        clear();
        const left = appExec(['sh', '-c', `ls ${writing} ${backups.join(' ')} ${abandoned} ${plugin} 2>/dev/null || true`]).split('\n').sort().join();
        check('キャッシュ: 消去は、書いている途中の一時ファイルを残し、古い一時ファイルとほかのファイルを消す', left === [...backups, writing].join(), left);

        const watched = JSON.parse(appExec(['php', '-r', WATCH_FILES]));
        check('キャッシュ: 消去のあいだも、サイトのキャッシュのファイルが無くなる瞬間が無い',
            watched.exit === 0 && Object.keys(watched.missing).length === 0, JSON.stringify(watched));

        // 予約の時刻が来た直後に、同時に要求を送る。どの要求もページを返し、文書ごとにイベントがちょうど 1 回出る
        const template = sql(`SELECT template FROM ${content} WHERE id=1`);
        const code = `foreach ((array) evo()->event->params['docid'] as $id) {
            file_put_contents(MODX_BASE_PATH . '${eventLog}', evo()->event->name . ':' . $id . "\\n", FILE_APPEND | LOCK_EX); }`;
        sql(`INSERT INTO ${t('site_plugins')} (id, name, moduleguid, version, plugincode) VALUES (${pluginId}, 'smokeCacheEvents', '', '', '${code.replace(/\\/g, '\\\\').replace(/'/g, "''")}');
            INSERT INTO ${t('site_plugin_events')} (pluginid, evtid, priority) SELECT ${pluginId}, id, 0 FROM ${t('system_eventnames')} WHERE name IN ('OnDocPublished', 'OnDocUnPublished')`);
        const now = () => Number(appExec(['date', '+%s']));
        const rounds = Number(process.env.EVO_CACHE_ROUNDS || 3);
        const problems = [];
        for (let round = 1; round <= rounds; round++) {
            const at = now() + 10; // このあとの clear() より後の時刻にする
            sql(`REPLACE INTO ${content} (id, type, contentType, pagetitle, parent, published, pub_date, unpub_date, createdon, template, alias, content) VALUES
                ${all.map(id => `(${id}, 'document', 'text/html', 'smoke ${id}', 0, ${publish.includes(id) ? `0, ${at}, 0` : `1, 0, ${at}`}, 1000, ${template}, 'smoke-cache-${id}', 'body')`).join()}`);
            appExec(['rm', '-f', eventLog]);
            clear();
            while (now() <= at) {
                await sleep(200);
            }
            const pages = await Promise.all(Array.from({ length: 10 }, async () => {
                const res = await fetch(config.base + '/', { headers: { 'Accept-Language': 'ja', Connection: 'close' } }); // 前の回の接続は Apache が閉じているので使い回さない
                return { status: res.status, body: await res.text() };
            }));
            const broken = pages.filter(page => page.status !== 200 || !/<\/html>/i.test(page.body)).map(page => `${page.status} ${page.body.slice(0, 120)}`);
            const events = appExec(['sh', '-c', `sort ${eventLog} 2>/dev/null || true`]);
            const wrong = all.filter(id => events.split('\n').filter(line => line === `${publish.includes(id) ? 'OnDocPublished' : 'OnDocUnPublished'}:${id}`).length !== 1);
            if (broken.length || wrong.length) {
                problems.push({ round, broken, wrong, events });
            }
        }
        check('キャッシュ: 予約の時刻に同時に 10 本の要求が来ても、どれもページを返し、イベントが文書ごとにちょうど 1 回出る', problems.length === 0, JSON.stringify(problems));
    } finally {
        drop();
        clear();
    }
}

module.exports = { checkCache };

if (require.main === module) {
    let failed = 0;
    checkCache((name, ok, detail = '') => {
        failed += ok ? 0 : 1;
        console.log(`${ok ? 'PASS' : 'FAIL'} ${name}${detail ? ' -- ' + detail : ''}`);
    }).then(() => process.exit(failed ? 1 : 0)).catch(e => {
        console.error('FAIL', e.message, e.cause || '', e.stderr ? String(e.stderr) : '');
        process.exit(1);
    });
}
