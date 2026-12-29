// 公開側の表示とキャッシュの消去にかかる時間を測る。改善の前後で同じものを測り、表にして比べる。
//   node .github/validation/benchmark.js [--pages=100,10000] [--runs=40] [--save=<ファイル>] [--compare=<ファイル>] [--keep]
//
//   --pages    1 つのフォルダーに置くページの数。並べた順に測る
//   --runs     表示の時間を測る回数（速いほうから 4 分の 1 の値を取る。キャッシュなしは、毎回違うページを開く）
//   --save     結果を JSON で書き出す
//   --compare  前に --save で書き出した結果と並べた表を出す
//   --keep     入れたページを消さずに終える
//
// サンプルサイトを入れた検証環境に流す（playwright は使わない）。測り方と読み方は assets/docs/testing.md の「表示の速さの計測」。
// 時間は環境で変わるので、CI では流さない。比べる 2 回は、同じパソコンで続けて流す
const fs = require('fs');
const http = require('http');
const path = require('path');
const { execFileSync } = require('child_process');
const { config, sql, dbClient, mountedRoot } = require('./lib');

const CONTENT = `${config.tablePrefix}site_content`;
// 入れる文書の id。FOLDER_ID がフォルダーで、ページはその次から振る
const FOLDER_ID = 700000;
const ID_END = 799999;
const FOLDER_ALIAS = 'evo-bench';
const PROBE = 'evo-bench-probe.php';
const FILL_CONCURRENCY = 8;
const WARM_UP = 10;

function option(name, fallback) {
    const arg = process.argv.slice(2).find(a => a.startsWith(`--${name}=`));
    return arg ? arg.slice(name.length + 3) : fallback;
}
const sizes = option('pages', '100,10000').split(',').map(Number);
const runs = Number(option('runs', '40'));
const saveTo = option('save', '');
const compareWith = option('compare', '');
const keep = process.argv.includes('--keep');
if (!(runs > 0) || sizes.some(n => !Number.isInteger(n) || n < runs + 1 + WARM_UP || n > ID_END - FOLDER_ID)) {
    console.error(`--pages は ${runs + 1 + WARM_UP}（--runs の値 + ${1 + WARM_UP}）から ${ID_END - FOLDER_ID} までの整数を、カンマで区切って渡す`);
    process.exit(1);
}

// 問い合わせの記録（slow_log）は、DB の管理者でないと切り替えられない
function rootSql(query) {
    return execFileSync('docker', [
        'exec', config.dbContainer, dbClient(), '-uroot', '-ppassword', 'evodb', '-N', '-e', query,
    ], { stdio: ['ignore', 'pipe', 'pipe'] }).toString().trim();
}

// 速いほうから 4 分の 1 の値。ほかの処理が重なって遅くなった回の影響を受けにくい（中央値では、流すたびに倍近くずれることがあった）
const typical = values => [...values].sort((a, b) => a - b)[Math.floor(values.length / 4)];

// 接続は毎回新しく開く（使い回すと、DB の操作で間が空いたときに、サーバーが閉じた接続へ送って失敗する）
function get(url) {
    return new Promise((resolve, reject) => {
        const start = process.hrtime.bigint();
        http.get(config.base + url, { agent: false }, res => {
            const chunks = [];
            res.on('data', chunk => chunks.push(chunk));
            res.on('error', reject);
            res.on('end', () => {
                const ms = Number(process.hrtime.bigint() - start) / 1e6;
                if (res.statusCode !== 200) {
                    reject(new Error(`${url} が ${res.statusCode} を返した`));
                    return;
                }
                resolve({ ms, body: Buffer.concat(chunks).toString() });
            });
        }).on('error', reject);
    });
}

async function typicalOf(urls) {
    const times = [];
    for (const url of urls) {
        times.push((await get(url)).ms);
    }
    return typical(times);
}

const setting = name => sql(`SELECT setting_value FROM ${config.tablePrefix}system_settings WHERE setting_name='${name}'`);

function removePages() {
    sql(`DELETE FROM ${CONTENT} WHERE id BETWEEN ${FOLDER_ID} AND ${ID_END} AND (alias='${FOLDER_ALIAS}' OR parent=${FOLDER_ID})`);
}

// メニューには出さない（すべて出すと、メニューを作る時間を測ることになる）
function addPages(count) {
    const template = sql(`SELECT template FROM ${CONTENT} WHERE id=${Number(setting('site_start'))}`);
    const columns = 'id,type,contentType,pagetitle,alias,published,parent,isfolder,content,template,menuindex,cacheable,hidemenu';
    const row = (id, alias, parent, isfolder, index) => `(${id},'document','text/html','${alias}','${alias}',1,${parent},${isfolder},REPEAT('<p>benchmark</p>',300),${template},${index},1,1)`;
    const rows = [row(FOLDER_ID, FOLDER_ALIAS, 0, 1, 999)];
    for (let i = 1; i <= count; i++) {
        rows.push(row(FOLDER_ID + i, `p${i}`, FOLDER_ID, 0, i));
    }
    while (rows.length) {
        sql(`INSERT INTO ${CONTENT} (${columns}) VALUES ${rows.splice(0, 500).join(',')}`);
    }
    rootSql(`ANALYZE TABLE ${CONTENT}`);
}

// 1 回の表示での、DB への問い合わせの回数と時間、時間のかかったもの
async function queriesOf(url) {
    rootSql("SET GLOBAL log_output='TABLE'; TRUNCATE mysql.slow_log; SET GLOBAL long_query_time=0; SET GLOBAL slow_query_log=1");
    try {
        await get(url);
    } finally {
        rootSql('SET GLOBAL slow_query_log=0; SET GLOBAL long_query_time=10');
    }
    // TIME_TO_SEC() は、MariaDB では 1 秒未満も含み、MySQL では含まない
    const ms = '(FLOOR(TIME_TO_SEC(query_time))*1000+MICROSECOND(query_time)/1000)';
    const where = "FROM mysql.slow_log WHERE user_host LIKE 'user%' AND sql_text REGEXP '^[[:space:]]*(SELECT|INSERT|UPDATE|DELETE|REPLACE|TRUNCATE)'";
    const [count, total] = rootSql(`SELECT COUNT(*),COALESCE(SUM(${ms}),0) ${where}`).split('\t').map(Number);
    const slowest = rootSql(`SELECT ROUND(${ms},1),rows_examined,LEFT(REPLACE(sql_text,'\\n',' '),160) ${where} ORDER BY query_time DESC LIMIT 3`);
    return { count, total, slowest: slowest.split('\n') };
}

// サーバーの中の時間を、public のメソッドの前後で測る。OPcache が効くように HTTP で動かす
const PROBE_CODE = `<?php
$start = microtime(true);
define('MODX_API_MODE', true);
require __DIR__ . '/index.php';
$ms = static function ($from) {
    return round((microtime(true) - $from) * 1000, 3);
};
$result = ['boot' => $ms($start)];
db()->connect();
$from = microtime(true);
evo()->getSettings();
$result['settings'] = $ms($from);
if (getv('clear')) {
    $from = microtime(true);
    evo()->clearCache();
    $result['clear'] = $ms($from);
}
echo json_encode($result);
`;

const probe = async query => JSON.parse((await get(`/${PROBE}${query}`)).body);

async function measure(count) {
    console.log(`${count} ページを入れて測っている`);
    removePages();
    addPages(count);
    const suffix = setting('friendly_url_suffix');
    const page = i => `/${FOLDER_ALIAS}/p${i}${suffix}`;
    await probe('?clear=1');
    // 消したあとの最初の表示は、ほかのキャッシュも作り直すので数えない。続けて数回開き、OPcache と DB のメモリを温める
    for (let i = 0; i < WARM_UP; i++) {
        await get(page(count - i));
    }
    const result = {};
    result['キャッシュなしの表示 (ms)'] = await typicalOf(Array.from({ length: runs }, (_, i) => page(i + 1)));
    result['キャッシュありの表示 (ms)'] = await typicalOf(Array(runs).fill(page(1)));

    const probes = [];
    for (let i = 0; i < runs; i++) {
        probes.push(await probe(''));
    }
    result['うち起動: クラスの読み込み (ms)'] = typical(probes.map(p => p.boot));
    result['うち設定とスニペットの読み込み (ms)'] = typical(probes.map(p => p.settings));

    const miss = await queriesOf(page(runs + 1));
    const hit = await queriesOf(page(1));
    result['キャッシュなしの問い合わせ (回)'] = miss.count;
    result['キャッシュなしの問い合わせの時間 (ms)'] = miss.total;
    result['キャッシュありの問い合わせ (回)'] = hit.count;
    result['キャッシュありの問い合わせの時間 (ms)'] = hit.total;

    // 実際に開いてキャッシュを作る（置き場所によらず測れるように、ファイルや表を直接作らない）
    const queue = Array.from({ length: count }, (_, i) => page(i + 1));
    await Promise.all(Array.from({ length: FILL_CONCURRENCY }, async () => {
        for (let url = queue.pop(); url; url = queue.pop()) {
            await get(url);
        }
    }));
    result['全ページのキャッシュがあるときの表示 (ms)'] = await typicalOf(Array.from({ length: runs }, (_, i) => page(i * Math.floor(count / runs) + 1)));
    result['全ページのキャッシュの消去 (ms)'] = (await probe('?clear=1')).clear;
    console.log(`  キャッシュなしで時間のかかった問い合わせ（ms・読んだ行・文）\n    ${miss.slowest.join('\n    ')}`);
    return result;
}

function report(results, before) {
    const number = value => (value === undefined ? '-' : String(Math.round(value * 10) / 10));
    for (const [count, result] of Object.entries(results)) {
        const old = before && before[count];
        console.log(`\n### ${count} ページ\n`);
        console.log(old ? '| 項目 | 前 | 後 |\n| --- | --- | --- |' : '| 項目 | 値 |\n| --- | --- |');
        for (const [name, value] of Object.entries(result)) {
            console.log(`| ${name} | ${old ? `${number(old[name])} | ` : ''}${number(value)} |`);
        }
    }
}

(async () => {
    const before = compareWith ? JSON.parse(fs.readFileSync(compareWith, 'utf8')) : null;
    const probeFile = path.join(mountedRoot(), PROBE);
    const taken = sql(`SELECT COUNT(*) FROM ${CONTENT} WHERE id BETWEEN ${FOLDER_ID} AND ${ID_END} AND alias<>'${FOLDER_ALIAS}' AND parent<>${FOLDER_ID}`);
    if (taken !== '0') {
        throw new Error(`id ${FOLDER_ID}〜${ID_END} に、このスクリプトが入れたのでない文書がある`);
    }
    const results = {};
    fs.writeFileSync(probeFile, PROBE_CODE);
    try {
        for (const count of sizes) {
            results[count] = await measure(count);
        }
        if (!keep) {
            removePages();
            await probe('?clear=1');
        }
    } finally {
        fs.unlinkSync(probeFile);
    }
    report(results, before);
    if (saveTo) {
        fs.writeFileSync(saveTo, JSON.stringify(results, null, 2) + '\n');
    }
})().catch(e => {
    console.error(e.stderr ? e.stderr.toString() : e.stack);
    process.exit(1);
});
