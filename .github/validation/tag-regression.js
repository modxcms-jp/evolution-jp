// タグの展開の回帰テスト。フィクスチャ（tag-regression/*.json）の文書・テンプレート・チャンク・スニペット・
// テンプレート変数・設定を検証環境の DB に入れ、公開側を HTTP で取り、目印で囲んだ断片を期待値と比べる。
//   node .github/validation/tag-regression.js [--update] [--filter=<ケース名の一部>] [--clean]
//
//   --update  期待値（各ケースの expect）を今の出力で書き直す
//   --filter  名前（<ファイル名>/<name>）に文字列を含むケースだけ流す
//   --clean   入れたデータを DB から消して終わる
//
// フィクスチャの形・流し方・期待値の直し方は assets/docs/testing.md の「タグの展開の回帰テスト」。
// playwright は使わない（NODE_PATH は要らない）。失敗が 1 件でもあれば終了コード 1 を返す
const fs = require('fs');
const path = require('path');
const { config, sleep, sql, appExec, mountedRoot } = require('./lib');

const FIXTURE_DIR = path.join(__dirname, 'tag-regression');
const PREFIX = config.tablePrefix;
// 入れる要素の名前は、すべてこの接頭辞で始める（入れ直すとき・消すときに、この接頭辞のものだけを消す）
const NAME_PREFIX = 'tr_';
// その接頭辞で始まる名前に当たる LIKE のパターン（_ は LIKE の記号なのでエスケープする）
const NAME_LIKE = `'${NAME_PREFIX.replace(/[_%]/g, '\\$&')}%'`;
// 入れる文書の id の範囲（ケースの文書は、ファイルと並びの順に ID_BASE から振る）
const ID_BASE = 920000;
const ID_END = 929999;
// 比べる断片を囲む目印。テンプレートに書く（パーサーが触らない HTML のコメント）
const MARK_BEGIN = '<!--tr:begin-->';
const MARK_END = '<!--tr:end-->';
const DEFAULT_TEMPLATE = `${NAME_PREFIX}default`;
// 文書の作成・更新・公開の日時（固定。公開の日時が 0 の文書は、id 修飾子で読めない）
const DOC_TIME = 1767225600;
// ケースの文書に書ける項目（ほかの列は seed() が決める）
const DOC_FIELDS = ['pagetitle', 'longtitle', 'description', 'introtext', 'content', 'menuindex'];

const args = process.argv.slice(2);
const update = args.includes('--update');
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
    const elements = { templates: {}, chunks: {}, snippets: {}, tvs: {}, settings: {} };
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
                if (typeof value !== 'string') {
                    throw new FixtureError(`${file}: ${kind} の ${name} が文字列でない`);
                }
                elements[kind][name] = value;
            }
        }
    }
    return elements;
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
    return [
        `DELETE FROM ${PREFIX}site_tmplvar_contentvalues WHERE contentid BETWEEN ${ID_BASE} AND ${ID_END}`,
        `DELETE FROM ${PREFIX}site_content WHERE id BETWEEN ${ID_BASE} AND ${ID_END}`,
        `DELETE FROM ${PREFIX}site_tmplvar_templates WHERE templateid IN (SELECT id FROM (${templateIds}) t) OR tmplvarid IN (SELECT id FROM (${tvIds}) v)`,
        `DELETE FROM ${PREFIX}site_templates WHERE templatename LIKE ${NAME_LIKE}`,
        `DELETE FROM ${PREFIX}site_tmplvars WHERE name LIKE ${NAME_LIKE}`,
        `DELETE FROM ${PREFIX}site_htmlsnippets WHERE name LIKE ${NAME_LIKE}`,
        `DELETE FROM ${PREFIX}site_snippets WHERE name LIKE ${NAME_LIKE}`,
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

function seed(elements, cases) {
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
    for (const [name, defaultText] of Object.entries(elements.tvs)) {
        statements.push(insert('site_tmplvars', { name, caption: name, type: 'text', default_text: defaultText }));
    }
    for (const [name, value] of Object.entries(elements.settings)) {
        statements.push(insert('system_settings', { setting_name: name, setting_value: value }));
    }
    runStatements(statements);

    const templateIds = idsByName('site_templates', 'templatename');
    const tvIds = idsByName('site_tmplvars', 'name');
    const rows = [];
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
                alias: `tr-${id}`,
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
    runStatements(rows);
}

// --- システムログ ---

function logFiles(root) {
    const dir = path.join(root, 'temp/logs/system');
    const found = [];
    const walk = current => {
        let entries = [];
        try {
            entries = fs.readdirSync(current, { withFileTypes: true });
        } catch (e) {
            return;
        }
        for (const entry of entries) {
            const full = path.join(current, entry.name);
            if (entry.isDirectory()) {
                walk(full);
            } else if (entry.name.endsWith('.log')) {
                found.push(full);
            }
        }
    };
    walk(dir);
    return found;
}

function logSizes(root) {
    const sizes = {};
    for (const file of logFiles(root)) {
        sizes[file] = fs.statSync(file).size;
    }
    return sizes;
}

// 開始時より後ろに足された行を、リクエストの User-Agent ごとに { レベル: 件数 } で数える。
// 応答を返したあとに書かれる行を取りこぼさないよう、ファイルの大きさが落ち着くまで待ってから読む
async function logCountsByAgent(root, before) {
    let last = JSON.stringify(logSizes(root));
    for (let i = 0; i < 20; i++) {
        await sleep(300);
        const now = JSON.stringify(logSizes(root));
        if (now === last) {
            break;
        }
        last = now;
    }
    const counts = {};
    for (const file of logFiles(root)) {
        const text = fs.readFileSync(file).subarray(before[file] || 0).toString('utf8');
        for (const line of text.split('\n')) {
            if (line.trim() === '') {
                continue;
            }
            let entry;
            try {
                entry = JSON.parse(line);
            } catch (e) {
                continue;
            }
            const agent = (((entry.context || {}).request || {}).ua) || '';
            counts[agent] = counts[agent] || {};
            counts[agent][entry.level] = (counts[agent][entry.level] || 0) + 1;
        }
    }
    return counts;
}

// --- 取得と比較 ---

function agentOf(runId, testCase, pass) {
    return `evo-tag-regression/${runId} ${testCase.name} pass${pass}`;
}

async function fetchCase(runId, testCase, pass) {
    const res = await fetch(`${config.base}/index.php?id=${testCase.ids.self}`, {
        headers: { 'Accept-Language': 'ja', 'User-Agent': agentOf(runId, testCase, pass) },
        redirect: 'manual',
        signal: AbortSignal.timeout(120000),
    });
    return { status: res.status, text: await res.text() };
}

// 応答から、比べる値を作る。目印が両方あれば、その間（body）。どちらかが無ければ本文の全体（unmarked）。
// 500 番台は、本文を比べない（エラー画面にはパスや行番号が入る）。
// 出力に入った文書の id は %id:self% などに戻す（ケースを足して id がずれても、期待値が変わらない）
function observe(response, testCase) {
    const idKeys = Object.fromEntries(Object.entries(testCase.ids).map(([key, id]) => [String(id), key]));
    const text = response.text.replace(/\d+/g, digits => (digits in idKeys ? `%id:${idKeys[digits]}%` : digits));
    const observed = { status: response.status };
    if (response.status >= 500) {
        return observed;
    }
    const begin = text.indexOf(MARK_BEGIN);
    const end = text.lastIndexOf(MARK_END);
    if (begin !== -1 && end !== -1 && begin + MARK_BEGIN.length <= end) {
        observed.body = text.slice(begin + MARK_BEGIN.length, end);
    } else {
        observed.unmarked = text;
    }
    return observed;
}

// 期待値（expect）の形にまとめる。
//   status   HTTP のステータス
//   body     目印の間の断片（unmarked: 目印が出力に無いときの本文の全体）
//   cached   2 回めの取得（ページキャッシュから読む）が 1 回めと違うときだけ、2 回めの値
//   log      1 回めの取得でシステムログに足された行の、レベルごとの件数（無ければ書かない）
function actualOf(testCase, first, second, logCounts) {
    const actual = observe(first, testCase);
    const again = observe(second, testCase);
    if (JSON.stringify(again) !== JSON.stringify(actual)) {
        actual.cached = again;
    }
    if (logCounts && Object.keys(logCounts).length) {
        actual.log = Object.fromEntries(Object.entries(logCounts).sort(([a], [b]) => a.localeCompare(b)));
    }
    return actual;
}

function sameExpect(a, b) {
    const sorted = value => (value && typeof value === 'object' && !Array.isArray(value)
        ? Object.fromEntries(Object.keys(value).sort().map(key => [key, sorted(value[key])]))
        : value);
    return JSON.stringify(sorted(a)) === JSON.stringify(sorted(b));
}

function printDiff(testCase, expected, actual) {
    console.log(`FAIL ${testCase.name}${testCase.spec.title ? ' -- ' + testCase.spec.title : ''}`);
    for (const doc of testCase.docs) {
        for (const field of DOC_FIELDS) {
            if (field in doc) {
                console.log(`    入力 ${doc.key}.${field}: ${JSON.stringify(doc[field])}`);
            }
        }
    }
    if (expected === undefined) {
        console.log('    expect が無い（--update で今の出力を書き込む）');
        console.log(`    実際: ${JSON.stringify(actual)}`);
        return;
    }
    for (const key of [...new Set([...Object.keys(expected), ...Object.keys(actual)])].sort()) {
        if (!sameExpect(expected[key], actual[key])) {
            console.log(`    ${key}`);
            console.log(`      期待: ${JSON.stringify(expected[key])}`);
            console.log(`      実際: ${JSON.stringify(actual[key])}`);
        }
    }
}

(async () => {
    const fixtures = loadFixtures();
    const elements = collectElements(fixtures);
    const allCases = collectCases(fixtures, elements);

    if (clean) {
        runStatements(deleteStatements());
        appExec(['php', 'evo.php', 'cache:clear']);
        console.log('入れたデータを消した');
        return;
    }

    const cases = allCases.filter(c => c.name.includes(filter));
    if (!cases.length) {
        throw new FixtureError(`--filter=${filter} に当たるケースが無い`);
    }

    const root = mountedRoot();
    seed(elements, allCases);
    // 入れた要素と文書を読ませ、前の実行のページキャッシュを捨てる
    appExec(['php', 'evo.php', 'cache:clear']);

    const runId = Date.now().toString(36);
    const sizesBefore = logSizes(root);
    const responses = new Map();
    // 1 回めはページキャッシュを作る取得、2 回めは（キャッシュする文書では）キャッシュから読む取得
    for (const pass of [1, 2]) {
        for (const testCase of cases) {
            const response = await fetchCase(runId, testCase, pass);
            responses.set(`${testCase.name} ${pass}`, response);
        }
    }
    const logCounts = await logCountsByAgent(root, sizesBefore);

    let failed = 0;
    let changed = 0;
    for (const testCase of cases) {
        const actual = actualOf(
            testCase,
            responses.get(`${testCase.name} 1`),
            responses.get(`${testCase.name} 2`),
            logCounts[agentOf(runId, testCase, 1)]
        );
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
            printDiff(testCase, expected, actual);
        }
    }

    if (update) {
        for (const fixture of fixtures.filter(f => f.changed)) {
            fs.writeFileSync(fixture.full, JSON.stringify(fixture.data, null, 2) + '\n');
        }
        console.log(`\n${cases.length} ケース中 ${changed} 件の期待値を書き直した`);
        return;
    }
    console.log(`\n${cases.length - failed}/${cases.length} PASS`);
    if (failed) {
        console.log('意図した仕様の変更なら、--update で期待値を書き直し、同じ PR に含める（assets/docs/testing.md）');
        process.exit(1);
    }
})().catch(e => {
    console.error('FAIL', e instanceof FixtureError ? e.message : (e.stack || e.message));
    if (e.stderr && e.stderr.length) {
        console.error(e.stderr.toString());
    }
    process.exit(1);
});
