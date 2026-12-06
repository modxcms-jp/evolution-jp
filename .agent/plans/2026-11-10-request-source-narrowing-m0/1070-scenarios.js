// #1070 M0: 修正前の動きの記録（段階 M2〜M8 でそのまま流し直せる）。使い方は 1070-README.md。
//   <env> NODE_PATH=<pw>/node_modules node <work>/1070-scenarios.js [--stage M2,M3] [--scenario a,b] [--variants V1,V2,V2a,V3,V0]
//                                                                   [--out <tsv>] [--detail <dir>] [--show] [--list]
// 型:
//   V1  今の画面と同じ形（シナリオの method / query / body）
//   V2  narrow が get の値を本文へ、post の値をクエリへ移した形（絞ったあとは「値が無い」と同じになる）
//   V2a narrow が any の値をもう一方の場所へ移した形（絞らないので V1 と同じになる）
//   V3  V1 にシナリオのすべてのキーと同じ名前の cookie（値 'c0okie'）を足した形
//   V0  narrow が get / post の値を取り除いた形（値が無いとき）
const fs = require('fs');
const path = require('path');
const crypto = require('crypto');
const { spawnSync } = require('child_process');
const { chromium } = require('playwright');

const WORK = __dirname;
const LIB = process.env.EVO_LIB || path.resolve(process.cwd(), '.claude/skills/adaptive-validation-runner/scripts/lib.js');
const lib = require(LIB);
const { config, login, newPage } = lib;

function parseArgs(argv) {
    const o = { variants: 'V1,V2,V2a,V3,V0', scenarios: path.join(WORK, '1070-scenarios.json'), fixture: path.join(WORK, '1070-fixture.sql') };
    const flags = ['show', 'list', 'keep-going'];
    for (let i = 0; i < argv.length; i++) {
        const m = /^--(.+)$/.exec(argv[i]);
        if (!m) throw new Error(`不明な引数: ${argv[i]}`);
        if (flags.includes(m[1])) { o[m[1]] = true; continue; }
        o[m[1]] = argv[++i];
    }
    return o;
}
const opts = parseArgs(process.argv.slice(2));

const sha = s => crypto.createHash('sha1').update(s).digest('hex').slice(0, 12);

// ---- DB・ファイル ----
function dbRun(sqlText, input) {
    const r = spawnSync('docker', ['exec', '-i', config.dbContainer, lib.dbClient(), '-uuser', '-ppassword', 'evodb'],
        { input: input !== undefined ? input : sqlText, maxBuffer: 1 << 28 });
    if (r.status !== 0) throw new Error('DB: ' + r.stderr.toString().slice(0, 500));
    return r.stdout.toString();
}
// fixture の固定の URL（fixed_site_url など）は、記録したときのアドレスのまま。今の検証環境のアドレスに合わせて流し込む
function restoreFixture() {
    dbRun(null, fs.readFileSync(opts.fixture, 'utf8').replace(/http:\/\/(127\.0\.0\.\d+|localhost)(:\d+)?\//g, config.base + '/'));
}
function runSetupSql(list) {
    if (!list || !list.length) return;
    dbRun(null, "SET sql_mode='';\n" + list.join(';\n') + ';\n');
}
function dumpDb() {
    const bin = lib.dbClient() === 'mariadb' ? 'mariadb-dump' : 'mysqldump';
    const r = spawnSync('docker', ['exec', config.dbContainer, bin, '-uuser', '-ppassword', 'evodb', '--skip-extended-insert',
        '--no-create-info', '--skip-comments', '--order-by-primary', '--skip-add-locks', '--skip-disable-keys', '--skip-triggers',
        '--skip-add-drop-table', '--skip-set-charset'], { maxBuffer: 1 << 28 });
    if (r.status !== 0) throw new Error('dump: ' + r.stderr.toString().slice(0, 300));
    const perTable = {};
    for (const line of r.stdout.toString().split('\n')) {
        const m = /^INSERT INTO `([^`]+)` VALUES/.exec(line);
        if (m) (perTable[m[1]] = perTable[m[1]] || []).push(normalize(line));
    }
    return perTable;
}
function appSh(cmd) {
    const r = spawnSync('docker', ['exec', '-w', '/var/www/html', config.appContainer, 'sh', '-c', cmd], { maxBuffer: 1 << 26 });
    return r.stdout.toString() + (r.status ? '\n[exit ' + r.status + '] ' + r.stderr.toString() : '');
}
function clearCache() { appSh("find temp/cache -type f -name '*.php' -delete; rm -rf temp/export/* 2>/dev/null; true"); }
// ファイルブラウザ用の標準の状態（content/files 以下）
function resetFiles(extra) {
    appSh("find content/files content/images content/media -mindepth 1 ! -name index.html -delete 2>/dev/null; "
        + "mkdir -p content/files/sub content/files/dest content/images/sub; "
        + "printf 'hello' > content/files/a.txt; printf 'bravo' > content/files/b.txt; printf 'sub-a' > content/files/sub/a.txt; "
        + "printf 'root-only-b' > content/files/same.txt; printf 'sub-same' > content/files/sub/same.txt; printf 'sub-only' > content/files/sub/only.txt; "
        + "printf 'dest-file' > content/files/dest/d.txt; "
        + "printf '\\211PNG\\r\\n\\032\\n\\000\\000\\000\\rIHDR\\000\\000\\000\\001\\000\\000\\000\\001\\010\\006\\000\\000\\000\\037\\025\\304\\211\\000\\000\\000\\rIDATx\\234c\\370\\377\\377?\\000\\005\\376\\002\\376\\247\\065\\201\\204\\000\\000\\000\\000IEND\\256B`\\202' > content/images/p.png; "
        + "printf 'img' > content/images/sub/q.txt; chmod -R a+rwX content/files content/images content/media");
    if (extra && extra.length) appSh(extra.join('; '));
}
function filesSnapshot(paths) {
    const dirs = (paths && paths.length ? paths : ['content']).join(' ');
    return appSh(`find ${dirs} -type f ! -name index.html ! -name .gitignore -exec md5sum {} + 2>/dev/null | sort -k2; find ${dirs} -type d | sort`);
}

// ---- 正規化 ----
// 検証環境のアドレス（並走で変わる）
function normalizeHost(s) {
    return s
        .replace(/https?:\/\/(127\.0\.0\.\d+|localhost)(:\d+)?/g, 'http://<HOST>')
        .replace(/\b127\.0\.0\.\d+\b/g, '<HOST>');
}
function normalize(s) {
    return normalizeHost(s)
        .replace(/[0-9a-f]{32,64}/g, '<HEX>')                                         // csrf_token・hash 類
        .replace(/\b20\d\d[-/]\d\d[-/]\d\d[ T]\d\d:\d\d:\d\d(\.\d+)?/g, '<DT>')           // 日時
        .replace(/'(?=[a-z0-9]*[0-9])(?=[a-z0-9]*[a-z])[a-z0-9]{26,40}'/g, "'<SID>'")
        .replace(/'[A-Za-z0-9]{8}\|[A-Za-z0-9]{8}\|/g, "'<PW>|<KEY>|")
        .replace(/\b1[6-9]\d{8}\b/g, '<TS>')                                          // UNIX 時刻（10 桁）
        .replace(/\b1[6-9]\d{11}\b/g, '<TSMS>')                                       // ミリ秒
        .replace(/(sessToken|PHPSESSID)([=:"' ]+)[A-Za-z0-9._%-]{6,}/g, '$1$2<TOKEN>')
        .replace(/(\?|&amp;|&)v=[A-Za-z0-9._-]+/g, '$1v=<V>')                          // 静的ファイルのキャッシュ対策
        .replace(/\b\d+(\.\d+)? ?(ms|秒)\b/g, '<TIME>')
        .replace(/Request time[^<\n]*/g, 'Request time <T>');
}
function stripHeadNoise(html) {
    return html;
}

// ---- フォームの欄の一覧（form-snapshot.js と同じ考え方。DOM の順に 1 件 1 行）----
function formSnapshot(html) {
    const out = [];
    const re = /<(form)\b([^>]*)>|<\/form>|<(input)\b([^>]*)>|<(select)\b([^>]*)>|<(textarea)\b([^>]*)>([\s\S]*?)<\/textarea>|<option\b([^>]*)>/gi;
    const attr = (s, n) => { const m = new RegExp('\\b' + n + '\\s*=\\s*("([^"]*)"|\'([^\']*)\'|([^\\s>]+))', 'i').exec(s || ''); return m ? (m[2] ?? m[3] ?? m[4] ?? '') : null; };
    const has = (s, n) => new RegExp('\\b' + n + '(\\s|=|$)', 'i').test(s || '');
    let m, sel = null;
    const decode = v => v === null ? '' : v.replace(/&quot;/g, '"').replace(/&#0?39;/g, "'").replace(/&amp;/g, '&');
    while ((m = re.exec(html))) {
        if (m[1]) out.push(`FORM method=${attr(m[2], 'method') || 'get'} action=${decode(attr(m[2], 'action') || '')} id=${attr(m[2], 'id') || ''}`);
        else if (m[0].toLowerCase() === '</form>') out.push('/FORM');
        else if (m[3]) {
            const n = attr(m[4], 'name'); if (n === null) continue;
            const t = (attr(m[4], 'type') || 'text').toLowerCase();
            out.push(`INPUT ${n} type=${t} value=${normalize(decode(attr(m[4], 'value')))} ${has(m[4], 'checked') ? 'checked' : ''}`.trimEnd());
        } else if (m[5]) { sel = attr(m[6], 'name'); out.push(`SELECT ${sel}`); }
        else if (m[7]) { const n = attr(m[8], 'name'); if (n !== null) out.push(`TEXTAREA ${n} len=${m[9].length}`); }
        else if (m[10] !== undefined && sel !== null) {
            if (has(m[10], 'selected')) out.push(`  OPTION-SELECTED ${decode(attr(m[10], 'value'))}`);
        }
    }
    return out.join('\n');
}

// ---- リクエストの組み立て ----
const enc = s => encodeURIComponent(s).replace(/%20/g, '+');
function pairs(obj) {
    const list = [];
    for (const [k, v] of Object.entries(obj || {})) {
        if (Array.isArray(v)) v.forEach(x => list.push([k, String(x)]));
        else if (v !== null && v !== undefined) list.push([k, String(v)]);
    }
    return list;
}
const toQs = obj => pairs(obj).map(([k, v]) => `${enc(k)}=${enc(v)}`).join('&');

// variant → {method, query, body}
function build(sc, variant) {
    const q = JSON.parse(JSON.stringify(sc.query || {}));
    const b = JSON.parse(JSON.stringify(sc.body || {}));
    const narrow = sc.narrow || {};
    const keysOf = kind => Object.keys(narrow).filter(k => narrow[k] === kind && (k in q || k in b));
    let method = sc.method || 'GET';
    const move = (from, to, k) => { if (k in from) { to[k] = from[k]; delete from[k]; } };
    if (variant === 'V2') {
        const g = keysOf('get'), p = keysOf('post');
        if (!g.length && !p.length) return null;
        g.forEach(k => move(q, b, k));
        p.forEach(k => move(b, q, k));
        if (Object.keys(b).length) method = 'POST';
    } else if (variant === 'V2a') {
        const a = keysOf('any');
        if (!a.length) return null;
        a.forEach(k => { if (k in q) move(q, b, k); else move(b, q, k); });
        if (Object.keys(b).length) method = 'POST';
    } else if (variant === 'V0') {
        const g = keysOf('get').concat(keysOf('post'), (sc.drop || []).filter(k => k in q || k in b));
        if (!g.length) return null;
        g.forEach(k => { delete q[k]; delete b[k]; });
    } else if (variant !== 'V1' && variant !== 'V3') throw new Error('型が不明: ' + variant);
    return { method, query: q, body: b };
}

function noDup(a) { return Array.from(new Set(a)); }

async function main() {
    let scenarios = JSON.parse(fs.readFileSync(opts.scenarios, 'utf8'));
    if (opts.stage) { const st = opts.stage.split(','); scenarios = scenarios.filter(s => st.includes(s.stage)); }
    if (opts.scenario) { const nm = opts.scenario.split(','); scenarios = scenarios.filter(s => nm.some(n => s.name === n || (n.endsWith('*') && s.name.startsWith(n.slice(0, -1))))); }
    if (opts.list) {
        for (const s of scenarios) console.log(`${s.stage}\t${s.name}\t${s.user || 'admin'}\t${s.method || 'GET'} ${s.path || 'manager/index.php'}?${toQs(s.query)}\t${(s.rows || []).join(',')}`);
        console.log(`# ${scenarios.length} scenarios`);
        return;
    }
    const variants = opts.variants.split(',');
    // 出力は大きいので、リポジトリの外（ジョブの一時領域など）を必ず指定する
    if (!opts.out || !opts.detail) {
        console.error('--out と --detail に、リポジトリの外の出力先を指定してください');
        process.exit(2);
    }
    const detailDir = opts.detail;
    fs.mkdirSync(detailDir, { recursive: true });
    const outPath = opts.out;
    const tsv = [['scenario', 'variant', 'status', 'location', 'body_hash', 'body_len', 'forms_hash', 'db_hash', 'files_hash', 'setcookie', 'note'].join('\t')];

    const browser = await chromium.launch();
    const sessions = {};
    const need = noDup(scenarios.map(s => s.user || 'admin'));
    for (const u of need) {
        if (u === 'none') {
            const ctx = await browser.newContext({ locale: 'ja-JP', extraHTTPHeaders: { 'Accept-Language': 'ja' } });
            sessions[u] = { ctx, page: await ctx.newPage(), token: '' };
        } else {
            const page = await login(browser, u, config.adminPassword);
            const r = await page.request.get(config.manager + 'index.php?a=2');
            const m = /name="csrf-token" content="([^"]+)"/.exec(await r.text());
            sessions[u] = { ctx: page.context(), page, token: m ? m[1] : '' };
        }
    }
    async function relogin(u) {
        try { await sessions[u].ctx.close(); } catch (e) {}
        const page = await login(browser, u, config.adminPassword);
        const r = await page.request.get(config.manager + 'index.php?a=2');
        const m = /name="csrf-token" content="([^"]+)"/.exec(await r.text());
        sessions[u] = { ctx: page.context(), page, token: m ? m[1] : '' };
    }
    const needRelogin = {};
    const t0 = Date.now();
    let n = 0;
    for (const sc of scenarios) {
        for (const variant of variants) {
            const req = build(sc, variant);
            if (!req) continue;
            n++;
            let note = '';
            try {
                restoreFixture();
                if (needRelogin[sc.user || 'admin']) { await relogin(sc.user || 'admin'); needRelogin[sc.user || 'admin'] = false; restoreFixture(); }
                const S = sessions[sc.user || 'admin'];
                clearCache();
                if (sc.fs) resetFiles(sc.fsSetup);
                runSetupSql(sc.setup);
                if (sc.shell) appSh(sc.shell.join('; '));
                const pathUrl = sc.path || 'manager/index.php';
                const qs = toQs(req.query);
                const url = config.base + '/' + pathUrl + (qs ? '?' + qs : '');
                const pathIsMgr = pathUrl === 'manager/index.php';
                const headers = Object.assign(pathIsMgr && sc.pane !== false ? { 'X-Requested-With': 'XMLHttpRequest', 'X-Evo-Shell': '1' } : {}, sc.headers || {});
                const body = Object.assign({}, req.body);
                let fetchOpts = { method: req.method, maxRedirects: 0, failOnStatusCode: false, headers };
                if (req.method === 'POST') {
                    if (sc.csrf !== false && S.token && !('csrf_token' in body)) body.csrf_token = S.token;
                    if (sc.multipart) {
                        const mp = {};
                        for (const [k, v] of Object.entries(body)) {
                            if (v && typeof v === 'object' && !Array.isArray(v)) mp[k] = { name: v.name, mimeType: v.mime || 'application/octet-stream', buffer: v.b64 ? Buffer.from(v.b64, 'base64') : Buffer.from(v.text || '') };
                            else mp[k] = String(v);
                        }
                        fetchOpts.multipart = mp;
                    } else {
                        headers['Content-Type'] = 'application/x-www-form-urlencoded';
                        fetchOpts.data = toQs(body);
                    }
                }
                let ctxUse = S.ctx;
                if (sc.fresh) ctxUse = await browser.newContext({ locale: 'ja-JP', extraHTTPHeaders: { 'Accept-Language': 'ja' } });
                const cookieNames = noDup(Object.keys(sc.query || {}).concat(Object.keys(sc.body || {})).map(k => k.replace(/\[\]$/, '')));
                if (variant === 'V3') {
                    const host = new URL(config.base).hostname;
                    await ctxUse.addCookies(cookieNames.map(name => ({ name, value: 'c0okie', domain: host, path: '/' })));
                }
                if (sc.user !== 'none' && sc.prime !== false && !sc.fresh) {
                    // セッションに残る「前の画面の URL」（previous_request_uri）が前のシナリオの要求で変わらないよう、毎回同じ画面を 1 回開く
                    await ctxUse.request.get(config.manager + 'index.php?a=76', { headers: { 'X-Requested-With': 'XMLHttpRequest', 'X-Evo-Shell': '1' }, maxRedirects: 0, failOnStatusCode: false });
                }
                for (const pre of (sc.pre || [])) {
                    const pq = toQs(pre.query);
                    const popts = { method: pre.method || 'GET', maxRedirects: 0, failOnStatusCode: false };
                    if (popts.method === 'POST') { popts.headers = { 'Content-Type': 'application/x-www-form-urlencoded' }; popts.data = toQs(pre.body); }
                    await ctxUse.request.fetch(config.base + '/' + (pre.path || 'index.php') + (pq ? '?' + pq : ''), popts);
                }
                const res = await ctxUse.request.fetch(url, fetchOpts);
                const setCookies = res.headersArray().filter(h => h.name.toLowerCase() === 'set-cookie').map(h => {
                    const [nv, ...attrs] = h.value.split(/;\s*/);
                    const name = nv.split('=')[0];
                    const exp = attrs.map(a => /^expires=(.*)$/i.exec(a)).filter(Boolean).map(m => (Date.parse(m[1]) > Date.now() ? 'future' : 'past'))[0] || 'none';
                    return `${name}(expires=${exp})`;
                }).filter(c => !/^(PHPSESSID|evo)/i.test(c)).sort().join(' ');
                if (variant === 'V3') {
                    for (const name of cookieNames) await ctxUse.clearCookies({ name });
                }
                const bodyBuf = await res.body();
                if (sc.fresh) await ctxUse.close();
                const status = res.status();
                const hd = res.headers();
                const loc = normalize(hd['location'] || '');
                const ctype = hd['content-type'] || '';
                const buf = bodyBuf;
                const text = buf.toString('utf8');
                const normBody = normalize(text);
                const forms = /html/.test(ctype) ? normalizeHost(formSnapshot(text)) : '';
                const tables = dumpDb();
                const dbLines = Object.keys(tables).sort().map(t => `## ${t}\n${tables[t].join('\n')}`).join('\n');
                const files = sc.fs ? filesSnapshot(sc.fsPaths) : '';
                const row = [sc.name, variant, status, loc, sha(normBody), normBody.length, sha(forms), sha(dbLines), sha(files), setCookies, note];
                tsv.push(row.join('\t'));
                const per = Object.keys(tables).sort().map(t => `${t}\t${sha(tables[t].join('\n'))}`).join('\n');
                fs.writeFileSync(path.join(detailDir, `${sc.name}__${variant}.txt`),
                    `# ${sc.name} ${variant} ${req.method} ${url}\n# body: ${toQs(body)}\n# status ${status} location ${loc} type ${ctype}\n\n=== forms\n${forms}\n\n=== files\n${files}\n\n=== db-per-table\n${per}\n\n=== db\n${dbLines}\n\n=== body\n${normBody}\n`);
                if (sc.after) appSh(sc.after.join('; '));
                if (sc.dirtySession && sc.user !== 'none') needRelogin[sc.user || 'admin'] = true;
                if (opts.show) console.log(`${sc.name} ${variant} ${req.method} ${url}\n  -> ${status} ${loc} ${ctype} len=${normBody.length}\n  ${normBody.replace(/\s+/g, ' ').replace(/<script[\s\S]*?<\/script>/g, '').slice(0, 300)}`);
            } catch (e) {
                tsv.push([sc.name, variant, 'ERR', '', '', '', '', '', '', '', String(e.message).replace(/\s+/g, ' ').slice(0, 200)].join('\t'));
                console.log(`ERR ${sc.name} ${variant}: ${e.message}`);
                if (!opts['keep-going'] && false) throw e;
            }
        }
    }
    fs.writeFileSync(outPath, tsv.join('\n') + '\n');
    console.log(`done: ${n} runs, ${((Date.now() - t0) / 1000).toFixed(1)} s -> ${outPath}`);
    await browser.close();
}
main().catch(e => { console.error(e); process.exit(1); });
