// タグの展開の回帰テスト。フィクスチャ（tag-regression/*.json）の文書・テンプレート・チャンク・スニペット・
// プラグイン・テンプレート変数・設定を検証環境の DB に入れ、公開側を HTTP で取り、目印で囲んだ断片を期待値と比べる。
//   node .github/validation/tag-regression.js [--update] [--filter=<ケース名の一部>] [--keep] [--clean]
//
//   --update  期待値（各ケースの expect）を今の出力で書き直す
//   --filter  名前（<ファイル名>/<name>）に文字列を含むケースだけ流す
//   --keep    流したあと、入れたデータを DB に残す（出力を手で調べるとき。既定では消す）
//   --clean   入れたデータを DB から消して終わる（--keep で残したものの片付け）
//
// フィクスチャの形・流し方・期待値の直し方は assets/docs/testing.md の「タグの展開の回帰テスト」。
// playwright は使わない（NODE_PATH は要らない）。失敗が 1 件でもあれば終了コード 1 を返す
const fs = require('fs');
const path = require('path');
const { config, sleep, sql, appExec, mountedRoot } = require('./lib');

const FIXTURE_DIR = path.join(__dirname, 'tag-regression');
const PREFIX = config.tablePrefix;
// 入れる要素の名前は、すべてこの接頭辞で始める（入れ直すとき・消すときに、この接頭辞のものだけを消す）
const NAME_PREFIX = 'tagreg_';
// その接頭辞で始まる名前に当たる LIKE のパターン（\ と、LIKE の記号の _・% をエスケープする）
const NAME_LIKE = `'${NAME_PREFIX.replace(/[\\_%]/g, '\\$&')}%'`;
// 入れる文書の id の範囲（ケースの文書は、ファイルと並びの順に ID_BASE から振る）と、alias の接頭辞。
// 消すのは、id がこの範囲にあり、alias がこの接頭辞で始まる文書だけ
const ID_BASE = 920000;
const ID_END = 929999;
const ALIAS_PREFIX = 'tagreg-';
const ALIAS_LIKE = `'${ALIAS_PREFIX.replace(/[\\_%]/g, '\\$&')}%'`;
// 比べる断片を囲む目印。テンプレートに書く（パーサーが触らない HTML のコメント）
const MARK_BEGIN = '<!--tagreg:begin-->';
const MARK_END = '<!--tagreg:end-->';
const DEFAULT_TEMPLATE = `${NAME_PREFIX}default`;
// 文書の作成・更新・公開の日時（固定。公開の日時が 0 の文書は、id 修飾子で読めない）
const DOC_TIME = 1767225600;

// キャッシュを作り直したあと、公開側に新しい内容が見えるかを確かめる文書（範囲の最後の id）
const PROBE_ID = ID_END;
const PROBE_TEMPLATE = `${NAME_PREFIX}probe`;
const PROBE_SETTING = `${NAME_PREFIX}probe_token`;
const PROBE_WAIT_MS = 5000;
const PROBE_INTERVAL_MS = 250;
// ケースの文書に書ける項目（ほかの列は seed() が決める）。menuindex は整数、ほかは文字列
const DOC_FIELDS = ['pagetitle', 'longtitle', 'description', 'introtext', 'content', 'menuindex'];
const DOC_KEYS = [...DOC_FIELDS, 'template', 'tv', 'cacheable'];
// テンプレート変数をオブジェクトで書くときの項目（文字列で書くと、型 text の既定値）
const TV_KEYS = ['type', 'default_text', 'display', 'display_params'];
// 本体が古いログを自動で消したときの記録（1 日 1 回、たまたま当たった要求に付く）。ケースの出力ではないので数えない
const LOG_IGNORED_MESSAGE = 'Automatically cleared old system logs';

const args = process.argv.slice(2);
const update = args.includes('--update');
const keep = args.includes('--keep');
const clean = args.includes('--clean');
const filter = (args.find(a => a.startsWith('--filter=')) || '').slice('--filter='.length);

class FixtureError extends Error {}

// 値を SQL のリテラルにする。文字列は 16 進のリテラルで渡す（バッククォート・引用符・改行・接続の文字コードに左右されない）
function lit(value) {
    if (typeof value === 'number') {
        return String(value);
    }
    const hex = Buffer.from(String(value), 'utf8').toString('hex');
    return hex === '' ? "''" : `0x${hex}`;
}

// 文を、コマンドの引数の長さの上限に収まる大きさに分けて流す
function runStatements(statements) {
    let batch = '';
    const flush = () => {
        if (batch !== '') {
            sql(batch);
            batch = '';
        }
    };
    for (const statement of statements) {
        if (batch.length + statement.length > 60000) {
            flush();
        }
        batch += statement + ';';
    }
    flush();
}

function insert(table, row) {
    const columns = Object.keys(row);
    return `INSERT INTO ${PREFIX}${table} (${columns.map(c => '`' + c + '`').join(',')}) VALUES (${columns.map(c => lit(row[c])).join(',')})`;
}

// --- フィクスチャ ---

function loadFixtures() {
    const files = fs.readdirSync(FIXTURE_DIR).filter(f => f.endsWith('.json')).sort();
    if (!files.length) {
        throw new FixtureError(`${FIXTURE_DIR} にフィクスチャが無い`);
    }
    return files.map(file => {
        const full = path.join(FIXTURE_DIR, file);
        let data;
        try {
            data = JSON.parse(fs.readFileSync(full, 'utf8'));
        } catch (e) {
            throw new FixtureError(`${file}: JSON として読めない（${e.message}）`);
        }
        return { file, full, group: file.replace(/\.json$/, ''), data };
    });
}

// 要素を種類ごとに 1 つの表へ集める。名前の接頭辞と、ファイルをまたいだ重複を確かめる
function collectElements(fixtures) {
    const elements = { templates: {}, chunks: {}, snippets: {}, plugins: {}, tvs: {}, settings: {} };
    elements.templates[DEFAULT_TEMPLATE] = `${MARK_BEGIN}[*content*]${MARK_END}`;
    for (const { file, data } of fixtures) {
        for (const kind of Object.keys(elements)) {
            for (const [name, value] of Object.entries(data[kind] || {})) {
                if (!name.startsWith(NAME_PREFIX)) {
                    throw new FixtureError(`${file}: ${kind} の名前 ${name} が ${NAME_PREFIX} で始まっていない`);
                }
                if (name in elements[kind]) {
                    throw new FixtureError(`${file}: ${kind} の名前 ${name} が重複している`);
                }
                if (kind === 'tvs' && typeof value === 'object') {
                    checkTv(`${file}: tvs の ${name}`, value);
                } else if (kind === 'plugins') {
                    checkPlugin(`${file}: plugins の ${name}`, value);
                } else if (typeof value !== 'string') {
                    throw new FixtureError(`${file}: ${kind} の ${name} が文字列でない`);
                }
                elements[kind][name] = value;
            }
        }
    }
    return elements;
}

// テンプレート変数をオブジェクトで書くときは、決まった項目の文字列だけを許す
function checkTv(label, tv) {
    const ok = tv !== null && !Array.isArray(tv)
        && Object.entries(tv).every(([key, value]) => TV_KEYS.includes(key) && typeof value === 'string');
    if (!ok) {
        throw new FixtureError(`${label} に書けるのは ${TV_KEYS.join('・')}（値は文字列）`);
    }
}

// プラグインは、登録するイベントの名前の配列とコードを書く
function checkPlugin(label, plugin) {
    const ok = plugin !== null && typeof plugin === 'object' && typeof plugin.code === 'string'
        && Array.isArray(plugin.events) && plugin.events.length > 0
        && plugin.events.every(event => typeof event === 'string');
    if (!ok) {
        throw new FixtureError(`${label} は events（イベント名の配列）と code（文字列）で書く`);
    }
}

// 文書の項目の型を確かめる（違う型のまま DB に入れると、意図と違う値で流れる）
function checkDoc(name, doc) {
    for (const [field, value] of Object.entries(doc)) {
        if (field === 'key') {
            continue;
        }
        if (!DOC_KEYS.includes(field)) {
            throw new FixtureError(`${name}: 文書（${doc.key}）に書けない項目 ${field}`);
        }
        let ok = typeof value === 'string';
        if (field === 'menuindex') {
            ok = Number.isInteger(value);
        } else if (field === 'cacheable') {
            ok = value === 0 || value === 1;
        } else if (field === 'tv') {
            ok = value !== null && typeof value === 'object' && !Array.isArray(value)
                && Object.values(value).every(v => typeof v === 'string');
        }
        if (!ok) {
            throw new FixtureError(`${name}: 文書（${doc.key}）の ${field} の型が違う（menuindex は整数、cacheable は 0 か 1、tv は名前と文字列の組、ほかは文字列）`);
        }
    }
}

// ケースに文書の id を振る。id は全ファイルの全ケースに振る（--filter で絞っても、ケースの id は変わらない）
function collectCases(fixtures, elements) {
    const cases = [];
    const names = new Set();
    let nextId = ID_BASE;
    for (const fixture of fixtures) {
        const { file, group, data } = fixture;
        if (!Array.isArray(data.cases) || !data.cases.length) {
            throw new FixtureError(`${file}: cases が無い`);
        }
        for (const spec of data.cases) {
            const name = `${group}/${spec.name}`;
            // name はリクエストの User-Agent に入れて、システムログの行と突き合わせる
            if (!/^[a-z0-9-]+$/.test(spec.name || '')) {
                throw new FixtureError(`${file}: ケースの name は英小文字・数字・ハイフンで書く（${spec.name}）`);
            }
            if (names.has(name)) {
                throw new FixtureError(`${file}: ケースの name が重複している（${spec.name}）`);
            }
            names.add(name);
            if (!spec.doc || typeof spec.doc !== 'object') {
                throw new FixtureError(`${name}: doc が無い`);
            }
            const ids = { self: nextId++ };
            for (const key of Object.keys(spec.docs || {})) {
                if (key === 'self') {
                    throw new FixtureError(`${name}: docs のキーに self は使えない`);
                }
                ids[key] = nextId++;
            }
            if (nextId > ID_END) {
                throw new FixtureError(`文書の id が範囲（${ID_BASE}〜${ID_END}）を超えた`);
            }
            const docs = [{ key: 'self', ...spec.doc }, ...Object.entries(spec.docs || {}).map(([key, doc]) => ({ key, ...doc }))];
            for (const doc of docs) {
                checkDoc(name, doc);
                const template = doc.template || DEFAULT_TEMPLATE;
                if (!(template in elements.templates)) {
                    throw new FixtureError(`${name}: テンプレート ${template} がフィクスチャに無い`);
                }
                for (const tv of Object.keys(doc.tv || {})) {
                    if (!(tv in elements.tvs)) {
                        throw new FixtureError(`${name}: テンプレート変数 ${tv} がフィクスチャに無い`);
                    }
                }
            }
            cases.push({ name, spec, ids, docs, fixture });
        }
    }
    return cases;
}

// --- DB ---

function deleteStatements() {
    const templateIds = `SELECT id FROM ${PREFIX}site_templates WHERE templatename LIKE ${NAME_LIKE}`;
    const tvIds = `SELECT id FROM ${PREFIX}site_tmplvars WHERE name LIKE ${NAME_LIKE}`;
    // 文書は、id の範囲と alias の接頭辞の両方に当たるものだけを消す（範囲の中に、利用者が作った文書があっても消さない）
    const docWhere = `id BETWEEN ${ID_BASE} AND ${ID_END} AND alias LIKE ${ALIAS_LIKE}`;
    return [
        `DELETE FROM ${PREFIX}site_tmplvar_contentvalues WHERE contentid IN (SELECT id FROM (SELECT id FROM ${PREFIX}site_content WHERE ${docWhere}) d)`,
        `DELETE FROM ${PREFIX}site_content WHERE ${docWhere}`,
        // id を指定して入れると、表の AUTO_INCREMENT が範囲の先まで進む。残っている最大の id の次に戻す
        // （戻さないと、あとで管理画面から作る文書の id が範囲の中に入る）
        `ALTER TABLE ${PREFIX}site_content AUTO_INCREMENT = 1`,
        `DELETE FROM ${PREFIX}site_tmplvar_templates WHERE templateid IN (SELECT id FROM (${templateIds}) t) OR tmplvarid IN (SELECT id FROM (${tvIds}) v)`,
        `DELETE FROM ${PREFIX}site_templates WHERE templatename LIKE ${NAME_LIKE}`,
        `DELETE FROM ${PREFIX}site_tmplvars WHERE name LIKE ${NAME_LIKE}`,
        `DELETE FROM ${PREFIX}site_htmlsnippets WHERE name LIKE ${NAME_LIKE}`,
        `DELETE FROM ${PREFIX}site_snippets WHERE name LIKE ${NAME_LIKE}`,
        `DELETE FROM ${PREFIX}site_plugin_events WHERE pluginid IN (SELECT id FROM (SELECT id FROM ${PREFIX}site_plugins WHERE name LIKE ${NAME_LIKE}) p)`,
        `DELETE FROM ${PREFIX}site_plugins WHERE name LIKE ${NAME_LIKE}`,
        `DELETE FROM ${PREFIX}system_settings WHERE setting_name LIKE ${NAME_LIKE}`,
    ];
}

function idsByName(table, column) {
    const map = {};
    for (const line of sql(`SELECT id, ${column} FROM ${PREFIX}${table} WHERE ${column} LIKE ${NAME_LIKE}`).split('\n')) {
        const [id, name] = line.split('\t');
        if (name) {
            map[name] = Number(id);
        }
    }
    return map;
}

// 文書の値の中の %id:self%・%id:<docs のキー>% を、振った id に置き換える
function withIds(value, testCase) {
    return String(value).replace(/%id:([A-Za-z0-9_]+)%/g, (whole, key) => {
        if (!(key in testCase.ids)) {
            throw new FixtureError(`${testCase.name}: %id:${key}% に当たる文書が無い`);
        }
        return String(testCase.ids[key]);
    });
}

// 入れたデータを消し、キャッシュを作り直す
function cleanUp() {
    runStatements(deleteStatements());
    appExec(['php', 'evo.php', 'cache:clear']);
}

function seed(elements, cases) {
    // 範囲の中に、このスクリプトのものでない文書があれば、id が重なるので止める
    const foreign = sql(`SELECT COUNT(*) FROM ${PREFIX}site_content WHERE id BETWEEN ${ID_BASE} AND ${ID_END} AND (alias IS NULL OR alias NOT LIKE ${ALIAS_LIKE})`);
    if (foreign !== '0') {
        throw new FixtureError(`id が ${ID_BASE}〜${ID_END} の範囲に、このスクリプトが入れたものでない文書が ${foreign} 件ある`);
    }
    const statements = deleteStatements();
    for (const [name, content] of Object.entries(elements.templates)) {
        statements.push(insert('site_templates', { templatename: name, content }));
    }
    for (const [name, snippet] of Object.entries(elements.chunks)) {
        statements.push(insert('site_htmlsnippets', { name, snippet, published: 1 }));
    }
    for (const [name, snippet] of Object.entries(elements.snippets)) {
        statements.push(insert('site_snippets', { name, snippet }));
    }
    for (const [name, plugin] of Object.entries(elements.plugins)) {
        statements.push(insert('site_plugins', { name, plugincode: plugin.code, moduleguid: '', version: '' }));
    }
    for (const [name, value] of Object.entries(elements.tvs)) {
        const tv = typeof value === 'string' ? { default_text: value } : value;
        statements.push(insert('site_tmplvars', { name, caption: name, type: 'text', ...tv }));
    }
    for (const [name, value] of Object.entries(elements.settings)) {
        statements.push(insert('system_settings', { setting_name: name, setting_value: value }));
    }
    const probeToken = `probe${Date.now().toString(36)}${Math.random().toString(36).slice(2, 8)}`;
    statements.push(insert('site_templates', { templatename: PROBE_TEMPLATE, content: `<!--tagreg:probe:[(${PROBE_SETTING})]-->` }));
    statements.push(insert('system_settings', { setting_name: PROBE_SETTING, setting_value: probeToken }));
    runStatements(statements);

    const templateIds = idsByName('site_templates', 'templatename');
    const tvIds = idsByName('site_tmplvars', 'name');
    const pluginIds = idsByName('site_plugins', 'name');
    const eventIds = {};
    for (const line of sql(`SELECT id, name FROM ${PREFIX}system_eventnames`).split('\n')) {
        const [id, name] = line.split('\t');
        eventIds[name] = Number(id);
    }
    const rows = [];
    for (const [name, plugin] of Object.entries(elements.plugins)) {
        for (const event of plugin.events) {
            if (!(event in eventIds)) {
                throw new FixtureError(`プラグイン ${name} のイベント ${event} が無い`);
            }
            rows.push(insert('site_plugin_events', { pluginid: pluginIds[name], evtid: eventIds[event] }));
        }
    }
    // テンプレート変数は、入れたすべてのテンプレートに割り当てる
    for (const templateId of Object.values(templateIds)) {
        for (const tvId of Object.values(tvIds)) {
            rows.push(insert('site_tmplvar_templates', { tmplvarid: tvId, templateid: templateId }));
        }
    }
    for (const testCase of cases) {
        for (const doc of testCase.docs) {
            const id = testCase.ids[doc.key];
            const row = {
                id,
                type: 'document',
                contentType: 'text/html',
                pagetitle: `${testCase.name} ${doc.key}`,
                alias: `${ALIAS_PREFIX}${id}`,
                published: 1,
                parent: 0,
                template: templateIds[doc.template || DEFAULT_TEMPLATE],
                cacheable: doc.cacheable === 0 ? 0 : 1,
                searchable: 0,
                hidemenu: 1,
                createdon: DOC_TIME,
                editedon: DOC_TIME,
                publishedon: DOC_TIME,
            };
            for (const field of DOC_FIELDS) {
                if (field in doc) {
                    row[field] = typeof doc[field] === 'number' ? doc[field] : withIds(doc[field], testCase);
                }
            }
            rows.push(insert('site_content', row));
            for (const [tv, value] of Object.entries(doc.tv || {})) {
                rows.push(insert('site_tmplvar_contentvalues', { tmplvarid: tvIds[tv], contentid: id, value: withIds(value, testCase) }));
            }
        }
    }
    rows.push(insert('site_content', {
        id: PROBE_ID,
        type: 'document',
        contentType: 'text/html',
        pagetitle: 'tagreg probe',
        alias: `${ALIAS_PREFIX}${PROBE_ID}`,
        published: 1,
        parent: 0,
        template: templateIds[PROBE_TEMPLATE],
        cacheable: 0,
        searchable: 0,
        hidemenu: 1,
        createdon: DOC_TIME,
        editedon: DOC_TIME,
        publishedon: DOC_TIME,
    }));
    runStatements(rows);
    return probeToken;
}

// CLI の cache:clear のあと、公開側（Apache の OPcache）が古い temp/cache のファイルを返すことがある
// （opcache.revalidate_freq の間）。seed() が入れた設定が公開側に出るまで待つ
async function waitForFreshCache(probeToken) {
    const expected = `<!--tagreg:probe:${probeToken}-->`;
    const deadline = Date.now() + PROBE_WAIT_MS;
    let last = '';
    do {
        try {
            const res = await fetch(`${config.base}/index.php?id=${PROBE_ID}`, {
                headers: { 'Accept-Language': 'ja', 'User-Agent': 'evo-tag-regression/probe' },
                redirect: 'manual',
                signal: AbortSignal.timeout(10000),
            });
            const text = await res.text();
            if (text.includes(expected)) {
                return;
            }
            last = `HTTP ${res.status}`;
        } catch (e) {
            last = e.message;
        }
        await sleep(PROBE_INTERVAL_MS);
    } while (Date.now() < deadline);
    throw new FixtureError(`cache:clear のあと ${PROBE_WAIT_MS / 1000} 秒待っても、公開側に入れたデータが見えない（${last}）。OPcache の古いキャッシュが残っている可能性がある`);
}

// --- システムログ ---

// システムログのファイルの先頭の行（manager/includes/guarded_file.class.inc.php の EvoGuardedFile::GUARD）。記録ではない
const LOG_GUARD = '<?php __halt_compiler(); ?>';

// システムログのファイル（今の形の .php と、以前の形の .log）の一覧。ディレクトリがまだ無ければ null（1 件も書かれていないサイト）。
// あるのに読めないときは止める（読めないまま「ログなし」と比べない）
function logFiles(root) {
    const dir = path.join(root, 'temp/logs/system');
    if (!fs.existsSync(dir)) {
        return null;
    }
    const found = [];
    const walk = current => {
        let entries;
        try {
            entries = fs.readdirSync(current, { withFileTypes: true });
        } catch (e) {
            throw new FixtureError(`システムログのディレクトリ ${current} を読めない（${e.code || e.message}）`);
        }
        for (const entry of entries) {
            const full = path.join(current, entry.name);
            if (entry.isDirectory()) {
                walk(full);
            } else if (/^system-\d{4}-\d{2}-\d{2}\.(?:[0-9a-f]{32}\.php|log)$/.test(entry.name)) {
                found.push(full);
            }
        }
    };
    walk(dir);
    return found;
}

function logSizes(root) {
    const sizes = {};
    for (const file of logFiles(root) || []) {
        sizes[file] = fs.statSync(file).size;
    }
    return sizes;
}

// ログの 1 行を、比べる形にする。
//   level    レベル
//   message  メッセージ（その要求の User-Agent は、実行ごとに変わるので %ua% に置き換える）
//   chain    循環を止めたときの展開の順（context.chain）
// PHP の例外の記録は、メッセージの代わりに例外のクラス（exception）を持つ（メッセージの言い回しが PHP の版で違う）
function logEntry(entry) {
    const context = entry.context || {};
    const shaped = { level: entry.level };
    if (context.exception && context.exception.class) {
        shaped.exception = context.exception.class;
    } else {
        const agent = (context.request || {}).ua;
        shaped.message = agent ? String(entry.message).split(agent).join('%ua%') : String(entry.message);
    }
    if (Array.isArray(context.chain)) {
        shaped.chain = context.chain;
    }
    return shaped;
}

// 開始時より後ろに足された行を、リクエストの User-Agent ごとに集める（起きた順）。
// 応答を返したあとに書かれる行を取りこぼさないよう、ファイルの大きさが落ち着くまで待ってから読む
async function logEntriesByAgent(root, before, expectsLog) {
    let last = JSON.stringify(logSizes(root));
    for (let i = 0; i < 20; i++) {
        await sleep(300);
        const now = JSON.stringify(logSizes(root));
        if (now === last) {
            break;
        }
        last = now;
    }
    const files = logFiles(root);
    if (files === null) {
        // 1 件もログを書かないケースだけを、ログの無いサイトで流したときは、無いのが正しい
        if (expectsLog) {
            throw new FixtureError(`システムログのディレクトリ ${path.join(root, 'temp/logs/system')} が無い（ログを比べられない）`);
        }
        return {};
    }
    const byAgent = {};
    for (const file of files.sort()) {
        let text;
        try {
            text = fs.readFileSync(file).subarray(before[file] || 0).toString('utf8');
        } catch (e) {
            throw new FixtureError(`システムログ ${file} を読めない（${e.code || e.message}）`);
        }
        for (const line of text.split('\n')) {
            if (line.trim() === '' || line.trim() === LOG_GUARD) {
                continue;
            }
            let entry;
            try {
                entry = JSON.parse(line);
            } catch (e) {
                throw new FixtureError(`システムログ ${file} に JSON として読めない行がある`);
            }
            if (entry.message === LOG_IGNORED_MESSAGE) {
                continue;
            }
            const agent = (((entry.context || {}).request || {}).ua) || '';
            (byAgent[agent] = byAgent[agent] || []).push(logEntry(entry));
        }
    }
    return byAgent;
}

// --- 取得と比較 ---

function agentOf(runId, testCase, pass) {
    return `evo-tag-regression/${runId} ${testCase.name} pass${pass}`;
}

async function fetchCase(runId, testCase, pass) {
    const res = await fetch(`${config.base}/index.php?id=${testCase.ids.self}`, {
        headers: {
            'Accept-Language': 'ja',
            'User-Agent': agentOf(runId, testCase, pass),
            ...(testCase.spec.referer ? { Referer: testCase.spec.referer } : {}),
        },
        redirect: 'manual',
        signal: AbortSignal.timeout(120000),
    });
    return { status: res.status, text: await res.text() };
}

// 文字列の中の文書の id を %id:self% などに戻す（ケースを足して id がずれても、期待値が変わらない）
function withoutIds(value, testCase) {
    const idKeys = Object.fromEntries(Object.entries(testCase.ids).map(([key, id]) => [String(id), key]));
    return String(value).replace(/\d+/g, digits => (digits in idKeys ? `%id:${idKeys[digits]}%` : digits));
}

// 1 回の取得から、比べる値を作る。目印が両方あれば、その間（body）。どちらかが無ければ本文の全体（unmarked）。
// 500 番台は、本文を比べない（エラー画面にはパスや行番号が入る）
function observe(response, entries, testCase) {
    const observed = { status: response.status };
    if (response.status < 500) {
        const text = withoutIds(response.text, testCase);
        const begin = text.indexOf(MARK_BEGIN);
        const end = text.lastIndexOf(MARK_END);
        if (begin !== -1 && end !== -1 && begin + MARK_BEGIN.length <= end) {
            observed.body = text.slice(begin + MARK_BEGIN.length, end);
        } else {
            observed.unmarked = text;
        }
    }
    observed.log = (entries || []).map(entry => {
        const shaped = { ...entry };
        if ('message' in shaped) {
            shaped.message = withoutIds(shaped.message, testCase);
        }
        if ('chain' in shaped) {
            shaped.chain = shaped.chain.map(step => withoutIds(step, testCase));
        }
        return shaped;
    });
    return observed;
}

// 期待値（expect）の形にまとめる。
//   status   HTTP のステータス
//   body     目印の間の断片（unmarked: 目印が出力に無いときの本文の全体）
//   log      1 回めの取得でシステムログに足された行（logEntry() の形。無ければ書かない）
//   cached   2 回めの取得（ページキャッシュから読む）が 1 回めと違う項目だけ。log が違うときは、2 回めの行（無ければ空の配列）
function actualOf(testCase, first, second) {
    const actual = { ...first };
    if (!actual.log.length) {
        delete actual.log;
    }
    const cached = {};
    if (second.status !== first.status || second.body !== first.body || second.unmarked !== first.unmarked) {
        for (const key of ['status', 'body', 'unmarked']) {
            if (key in second) {
                cached[key] = second[key];
            }
        }
    }
    if (!sameExpect(second.log, first.log)) {
        cached.log = second.log;
    }
    if (Object.keys(cached).length) {
        actual.cached = cached;
    }
    return actual;
}

function sameExpect(a, b) {
    const sorted = value => (value && typeof value === 'object' && !Array.isArray(value)
        ? Object.fromEntries(Object.keys(value).sort().map(key => [key, sorted(value[key])]))
        : (Array.isArray(value) ? value.map(sorted) : value));
    return JSON.stringify(sorted(a)) === JSON.stringify(sorted(b));
}

function printDiff(testCase, expected, actual, observed) {
    console.log(`FAIL ${testCase.name}${testCase.spec.title ? ' -- ' + testCase.spec.title : ''}`);
    for (const doc of testCase.docs) {
        for (const field of DOC_KEYS) {
            if (field in doc) {
                console.log(`    入力 ${doc.key}.${field}: ${JSON.stringify(doc[field])}`);
            }
        }
    }
    if (expected === undefined) {
        console.log('    expect が無い（--update で今の出力を書き込む）');
        console.log(`    実際: ${JSON.stringify(actual)}`);
    } else {
        for (const key of [...new Set([...Object.keys(expected), ...Object.keys(actual)])].sort()) {
            if (!sameExpect(expected[key], actual[key])) {
                console.log(`    ${key}`);
                console.log(`      期待: ${JSON.stringify(expected[key])}`);
                console.log(`      実際: ${JSON.stringify(actual[key])}`);
            }
        }
    }
    observed.forEach((pass, i) => {
        for (const entry of pass.log) {
            console.log(`    ログ（${i + 1} 回め） ${entry.level}: ${entry.message || entry.exception}`);
        }
    });
}

async function run(cases, fixtures, root) {
    const runId = Date.now().toString(36);
    const sizesBefore = logSizes(root);
    const responses = new Map();
    // 1 回めはページキャッシュを作る取得、2 回めは（キャッシュする文書では）キャッシュから読む取得
    for (const pass of [1, 2]) {
        for (const testCase of cases) {
            responses.set(agentOf(runId, testCase, pass), await fetchCase(runId, testCase, pass));
        }
    }
    const expectsLog = cases.some(c => c.spec.expect && ((c.spec.expect.log || []).length || ((c.spec.expect.cached || {}).log || []).length));
    const logs = await logEntriesByAgent(root, sizesBefore, expectsLog);

    let failed = 0;
    let changed = 0;
    for (const testCase of cases) {
        const observed = [1, 2].map(pass => {
            const agent = agentOf(runId, testCase, pass);
            return observe(responses.get(agent), logs[agent], testCase);
        });
        const actual = actualOf(testCase, observed[0], observed[1]);
        const expected = testCase.spec.expect;
        if (expected !== undefined && sameExpect(expected, actual)) {
            continue;
        }
        if (update) {
            testCase.spec.expect = actual;
            testCase.fixture.changed = true;
            changed++;
            console.log(`UPDATE ${testCase.name}`);
        } else {
            failed++;
            printDiff(testCase, expected, actual, observed);
        }
    }

    if (update) {
        for (const fixture of fixtures.filter(f => f.changed)) {
            fs.writeFileSync(fixture.full, JSON.stringify(fixture.data, null, 2) + '\n');
        }
        console.log(`\n${cases.length} ケース中 ${changed} 件の期待値を書き直した`);
        return true;
    }
    console.log(`\n${cases.length - failed}/${cases.length} PASS`);
    if (failed) {
        console.log('意図した仕様の変更なら、--update で期待値を書き直し、同じ PR に含める（assets/docs/testing.md）');
    }
    return failed === 0;
}

(async () => {
    const fixtures = loadFixtures();
    const elements = collectElements(fixtures);
    const allCases = collectCases(fixtures, elements);

    if (clean) {
        cleanUp();
        console.log('入れたデータを消した');
        return;
    }

    const cases = allCases.filter(c => c.name.includes(filter));
    if (!cases.length) {
        throw new FixtureError(`--filter=${filter} に当たるケースが無い`);
    }

    const root = mountedRoot();
    let ok;
    try {
        const probeToken = seed(elements, allCases);
        // 入れた要素と文書を読ませ、前の実行のページキャッシュを捨てる
        appExec(['php', 'evo.php', 'cache:clear']);
        await waitForFreshCache(probeToken);
        ok = await run(cases, fixtures, root);
    } finally {
        // 途中で失敗しても、入れたデータは残さない（--keep のときだけ残す）
        if (keep) {
            console.log('入れたデータを残した（--clean で消す）');
        } else {
            cleanUp();
        }
    }
    if (!ok) {
        process.exit(1);
    }
})().catch(e => {
    console.error('FAIL', e instanceof FixtureError ? e.message : (e.stack || e.message));
    if (e.stderr && e.stderr.length) {
        console.error(e.stderr.toString());
    }
    process.exit(1);
});
