// 古い版の DB を再現し、アップグレード後のスキーマを今の新規インストールと比べるための道具。
//   [EVO_WORK_DIR=<作業用>] node .github/validation/upgrade-fixture.js <副コマンド> ...
//
//   build <tag> [--out <file>] [--charset utf8mb3|utf8mb4]
//                               リリースタグの CREATE TABLE と最小のデータから、フィクスチャの SQL を作る
//                               （既定の出力先は $EVO_WORK_DIR/fixture-<tag>.sql。utf8mb4 は -utf8mb4 が付く）
//   load <file>                 検証用 DB の接頭辞つきの表をすべて消してから、フィクスチャを流し込む
//                               （EVO_VALIDATE_NAME か EVO_DB_CONTAINER が必須）
//   migrate                     作業ツリーのランナーだけを流す（EvoSetup::upgrade() のほかの手順は通さない）
//   record-migrations <tag>     release-<tag> のマイグレーションのファイルを、適用済みとして記録の表に入れる
//                               （1.3.0J 以降のサイトの再現。ランナーが無いタグは何もせず終了コード 2）
//   verify-upgrade <label>      php evo.php migrate のあとの DB と公開側を確かめる（落ちた確認は ::error::<label>: ... で出す）
//   verify-utf8mb4 <label>      --convert-utf8mb4 のあと、表・列の照合順序と config.inc.php の接続の文字セットを確かめる
//   overlay <ref>               app コンテナがマウントしている作業ツリー（古い版）に、<ref> を配布 zip と同じ形で上書きする
//   create-tables               manager/includes/setup/create_tables.sql を、インストーラと同じ置き換えで流す
//   snapshot <out>              列と索引の定義を TSV に書く
//   data-snapshot <out> [--since <UNIX 秒>]
//                               接頭辞つきの表の行の中身を TSV に書く（毎回変わる値は伏せる。インストールの結果を版どうしで比べる）
//   diff <ref> <target>         2 つの snapshot を比べる（違いがあれば終了コード 1）
//
// 使い方と、比べる項目・比べない項目は references/upgrade-fixtures.md を見る。
// リポジトリのルート（git のタグを読める作業ツリー）で実行する。playwright は使わないので NODE_PATH は要らない。
const fs = require('fs');
const path = require('path');
const { execFileSync, spawnSync } = require('child_process');
const { config, sql, dbClient, mountedRoot, waitForCodeReload } = require('./lib');

const PREFIX = config.tablePrefix;
const DATA_FILE = path.join(__dirname, 'upgrade-fixture-data.sql');
const DB_ARGS = ['-uuser', '-ppassword', '--default-character-set=utf8mb4', 'evodb'];

function fail(message) {
    console.error('FAIL ' + message);
    process.exit(1);
}

// 'abc' のような値を SQL の文字列リテラルにする（LIKE のパターンにも使うので _ と % はここでは触らない）
function quote(value) {
    return "'" + String(value).replace(/\\/g, '\\\\').replace(/'/g, "''") + "'";
}

// --- build ---

const CREATE_TABLES = 'manager/includes/setup/create_tables.sql';

// そのタグの CREATE TABLE を持つファイル（1.0.0J〜1.0.6J / 1.0.7J〜1.0.16J / 1.0.17J〜1.3.x / 1.4.0 以降）
function ddlPath(tag) {
    const m = /^(\d+)\.(\d+)\.(\d+)/.exec(tag);
    if (!m) {
        fail(`タグの形が読めない: ${tag}（例: 1.0.0J、1.0.14J.r9）`);
    }
    const [major, minor, patch] = [Number(m[1]), Number(m[2]), Number(m[3])];
    if (major === 1 && minor === 0 && patch <= 6) {
        return 'install/setup.sql';
    }
    if (major === 1 && minor === 0 && patch <= 16) {
        return 'install/sql/both_createtables.sql';
    }
    return gitHas(`release-${tag}`, CREATE_TABLES) ? CREATE_TABLES : 'install/sql/create_tables.sql';
}

function gitHas(ref, file) {
    return spawnSync('git', ['cat-file', '-e', `${ref}:${file}`], { stdio: 'ignore' }).status === 0;
}

function gitShow(ref, file) {
    try {
        return execFileSync('git', ['show', `${ref}:${file}`], {
            stdio: ['ignore', 'pipe', 'pipe'],
            maxBuffer: 64 * 1024 * 1024,
        }).toString();
    } catch (e) {
        fail(`git show ${ref}:${file} に失敗した（タグがあるか、リポジトリのルートで実行しているか確かめる）`);
    }
}

// CREATE TABLE の文だけを取り出す（コメントと、アップグレード用の ALTER・INSERT は捨てる）。
// 同じ表の定義が 2 回あれば、最初のものだけ使う（IF NOT EXISTS の動きと同じ）
// 文字セットは tableOption（'DEFAULT CHARSET=utf8mb3' など）。取り出せなかった CREATE TABLE があれば止める
function createTables(text, tableOption) {
    const seen = new Set();
    const out = [];
    const stripComments = s => s
        .split(/\r?\n/)
        .filter(line => !/^\s*(#|--)/.test(line))
        .join('\n');
    // 元の文の中にあるすべての CREATE TABLE の表名（読み飛ばしの検出用）
    const expected = new Set();
    const nameRe = /CREATE TABLE\s+(?:IF NOT EXISTS\s+)?`([^`]+)`/gi;
    let nm;
    while ((nm = nameRe.exec(stripComments(text))) !== null) {
        expected.add(nm[1]);
    }
    for (const raw of text.split(/;[ \t]*\r?\n/)) {
        const stmt = stripComments(raw).trim();
        const m = /^CREATE TABLE\s+(?:IF NOT EXISTS\s+)?`([^`]+)`/i.exec(stmt);
        if (!m || seen.has(m[1])) {
            continue;
        }
        seen.add(m[1]);
        let ddl = stmt
            .split('{PREFIX}').join(PREFIX)
            // 古い版は TYPE=MyISAM。今の MariaDB は ENGINE= だけ受け付ける
            .replace(/\bTYPE\s*=\s*(\w+)/gi, 'ENGINE=$1')
            // 古いサイトの文字セットを再現する（インストーラの utf8mb4 への変換より前の状態）
            .split('{TABLE_OPTION}').join(tableOption);
        // 1.0.16J までは文字セットを書かない（インストーラが ENGINE=MyISAM のあとに足していた）。ここで足す
        if (!/\bCHARSET\s*=/i.test(ddl)) {
            if (!/\bENGINE\s*=/i.test(ddl)) {
                fail(`ENGINE も CHARSET も無い CREATE TABLE があり、文字セットを足せない: ${m[1]}`);
            }
            ddl = ddl.replace(/\bENGINE\s*=\s*(\w+)/i, `ENGINE=$1 ${tableOption}`);
        }
        out.push(ddl);
    }
    const missing = [...expected].filter(t => !seen.has(t));
    if (missing.length) {
        fail(`CREATE TABLE を取り出せなかった表がある（文の区切りの読み違いなど）: ${missing.join(', ')}`);
    }
    return out;
}

// CREATE TABLE の文から { 表名: Set(列名) } を作る（列の行は「`名前` 型 ...」で始まる）
function tableColumns(statements) {
    const columns = new Map();
    for (const ddl of statements) {
        const m = /^CREATE TABLE\s+(?:IF NOT EXISTS\s+)?`([^`]+)`/i.exec(ddl);
        const names = new Set();
        for (const line of ddl.split(/\r?\n/).slice(1)) {
            const c = /^\s*`([^`]+)`\s+\w/.exec(line);
            if (c) {
                names.add(c[1]);
            }
        }
        columns.set(m[1], names);
    }
    return columns;
}

// VALUES のあとの (…), (…) を、値の並びの配列にする。値は数・NULL・'…'（'' は ' の書き方）だけを想定する
function splitTuples(text) {
    const tuples = [];
    let depth = 0;
    let quoted = false;
    let current = [];
    let token = '';
    for (let i = 0; i < text.length; i++) {
        const ch = text[i];
        if (quoted) {
            token += ch;
            if (ch === "'") {
                if (text[i + 1] === "'") {
                    token += text[++i];
                } else {
                    quoted = false;
                }
            }
            continue;
        }
        if (ch === "'") {
            quoted = true;
            token += ch;
        } else if (ch === '(') {
            depth++;
            if (depth === 1) {
                current = [];
                token = '';
                continue;
            }
            token += ch;
        } else if (ch === ')') {
            depth--;
            if (depth === 0) {
                current.push(token.trim());
                tuples.push(current);
                continue;
            }
            token += ch;
        } else if (ch === ',' && depth === 1) {
            current.push(token.trim());
            token = '';
        } else if (depth >= 1) {
            token += ch;
        }
    }
    if (quoted || depth !== 0) {
        fail('フィクスチャのデータの VALUES を読めない（引用符か括弧が閉じていない）');
    }
    return tuples;
}

// フィクスチャのデータを、そのタグの表の形に合わせる。正本はそのタグの CREATE TABLE で、
// INSERT の列のうち、その表に無い列（後の版で足された列・消された列）を値ごと外す。版ごとのデータの写しは作らない。
// 外した列は返して表示する（黙って捨てない）。表そのものが無ければ止める
function adaptData(data, columns) {
    const dropped = [];
    const re = /INSERT( IGNORE)? INTO `([^`]+)`\s*\(([^)]*)\)\s*VALUES\s*([\s\S]*?);/g;
    const adapted = data.replace(re, (whole, ignore, table, colText, valuesText) => {
        const known = columns.get(table);
        if (!known) {
            fail(`フィクスチャのデータが、このタグに無い表へ入れている: ${table}`);
        }
        const cols = colText.split(',').map(c => c.trim().replace(/^`|`$/g, ''));
        const keep = cols.map(c => known.has(c));
        if (keep.every(Boolean)) {
            return whole;
        }
        cols.forEach((c, i) => {
            if (!keep[i]) {
                dropped.push(`${table}.${c}`);
            }
        });
        const tuples = splitTuples(valuesText);
        for (const t of tuples) {
            if (t.length !== cols.length) {
                fail(`フィクスチャのデータの ${table} の値の数が列の数と合わない`);
            }
        }
        const pick = list => list.filter((_, i) => keep[i]);
        return `INSERT${ignore || ''} INTO \`${table}\` (${pick(cols).map(c => `\`${c}\``).join(', ')}) VALUES\n    `
            + tuples.map(t => `(${pick(t).join(', ')})`).join(',\n    ') + ';';
    });
    return { data: adapted, dropped: [...new Set(dropped)] };
}

// 文字セット。utf8mb3 は古いサイトのまま、utf8mb4 はアップデートの utf8mb4 への変換（EvoUtf8mb4Converter）で変換済みのサイト
// （照合順序は EvoSetup::convertToUtf8mb4() と同じ utf8mb4_general_ci）。
// 照合順序は両方とも書く。古いサイトは MySQL 5.x の utf8 の既定 utf8_general_ci で作られている。
// 書かないと DB の既定になり、MariaDB 11 では utf8mb3_uca1400_ai_ci という古いサイトに無い形になる
const CHARSET_OPTIONS = {
    utf8mb3: 'DEFAULT CHARSET=utf8mb3 COLLATE utf8mb3_general_ci',
    utf8mb4: 'DEFAULT CHARSET=utf8mb4 COLLATE utf8mb4_general_ci',
};

// args から `--name value` を取り除いて値を返す（無ければ null）
function takeOption(args, name) {
    const i = args.indexOf(name);
    if (i === -1) {
        return null;
    }
    const value = args[i + 1];
    args.splice(i, 2);
    return value === undefined ? '' : value;
}

function cmdBuild(args) {
    let out = takeOption(args, '--out');
    const charsetOpt = takeOption(args, '--charset');
    const tag = args[0];
    const usage = '使い方: build <tag> [--out <file>] [--charset utf8mb3|utf8mb4]（例: build 1.0.0J）';
    // 値が無い・空の指定は、黙って既定に戻さず止める
    if (!tag || out === '' || charsetOpt === '') {
        fail(usage);
    }
    const charset = charsetOpt === null ? 'utf8mb3' : charsetOpt;
    if (!Object.prototype.hasOwnProperty.call(CHARSET_OPTIONS, charset)) {
        fail(`--charset は utf8mb3 か utf8mb4 だけ: ${charset}\n${usage}`);
    }
    if (!out) {
        if (!process.env.EVO_WORK_DIR) {
            fail('出力先を決められない。EVO_WORK_DIR（作業用ディレクトリ）か --out <file> を指定する');
        }
        const suffix = charset === 'utf8mb3' ? '' : `-${charset}`;
        out = path.join(process.env.EVO_WORK_DIR, `fixture-${tag}${suffix}.sql`);
    }

    const ref = `release-${tag}`;
    const file = ddlPath(tag);
    let text = gitShow(ref, file);
    // 1.0.0J の setup.sql は、CREATE TABLE のあとに「upgrade-able[[」の ALTER の塊が続く（CREATE TABLE だけ使う）
    const marker = text.search(/^#\s*upgrade-able\[\[/m);
    if (marker !== -1) {
        text = text.slice(0, marker);
    }
    const tables = createTables(text, CHARSET_OPTIONS[charset]);
    if (!tables.length) {
        fail(`${ref}:${file} から CREATE TABLE を取り出せなかった`);
    }

    const { data, dropped } = adaptData(
        fs.readFileSync(DATA_FILE, 'utf8')
            .split('{PREFIX}').join(PREFIX)
            .split('{SETTINGS_VERSION}').join(tag)
            .split('{ADMIN_USER}').join(config.adminUser)
            .split('{ADMIN_EMAIL}').join(config.adminEmail),
        tableColumns(tables)
    );
    if (dropped.length) {
        console.log(`build: ${tag} の表に無い列を、データから外した: ${dropped.join(', ')}`);
    }

    const header = [
        `-- ${ref}:${file} の CREATE TABLE (${tables.length} 表) と ${path.basename(DATA_FILE)} から作ったフィクスチャ`,
        '-- upgrade-fixture.js build で作る。手で編集しない',
        'SET NAMES utf8mb4;',
        "SET SESSION sql_mode = '';",
        '',
    ].join('\n');
    fs.mkdirSync(path.dirname(out), { recursive: true });
    fs.writeFileSync(out, header + tables.join(';\n\n') + ';\n\n' + data);
    console.log(`build: ${tag} -> ${out}（${tables.length} 表、定義は ${file}、文字セット ${charset}）`);
}

// --- DB を流す補助 ---

// SQL のファイル（または文字列）を DB へ流す。失敗したら標準エラーを出して終了する
function runSql(input, label) {
    const res = spawnSync('docker', ['exec', '-i', config.dbContainer, dbClient(), ...DB_ARGS], {
        input,
        maxBuffer: 64 * 1024 * 1024,
    });
    if (res.status !== 0) {
        process.stderr.write(res.stderr);
        fail(`${label} に失敗した（${dbClient()} の終了コード ${res.status}）`);
    }
}

function prefixedTables() {
    const like = PREFIX.replace(/[_%\\]/g, '\\$&') + '%';
    const out = sql(
        `SELECT TABLE_NAME FROM information_schema.TABLES WHERE TABLE_SCHEMA=DATABASE() AND TABLE_NAME LIKE ${quote(like)}`
    );
    return out ? out.split('\n') : [];
}

// --- load ---

function cmdLoad(args) {
    const file = args[0];
    if (!file) {
        fail('使い方: load <file>');
    }
    if (!fs.existsSync(file)) {
        fail(`ファイルが無い: ${file}`);
    }
    // 既定のコンテナ名（evo-validate-db）のまま別のセッションの表を消さないよう、対象を明示させる
    if (!process.env.EVO_VALIDATE_NAME && !process.env.EVO_DB_CONTAINER) {
        fail('load は表を消す。EVO_VALIDATE_NAME（か EVO_DB_CONTAINER）で対象の環境を明示する');
    }
    const tables = prefixedTables();
    console.log(`load: 対象 ${config.dbContainer} の ${tables.length} 表（接頭辞 ${PREFIX}）を消して置き換える`);

    // 管理者のパスワードは、流し込む前の DB（setup-site.js で入れた今の版）の値を引き継ぐ。
    // 前の load が途中で失敗しても使えるよう、読めた値は $EVO_WORK_DIR/admin-password.hex に控える
    const hexFile = process.env.EVO_WORK_DIR ? path.join(process.env.EVO_WORK_DIR, 'admin-password.hex') : null;
    let hex = '';
    try {
        hex = sql(`SELECT HEX(password) FROM ${PREFIX}manager_users WHERE id=1`);
    } catch (e) {
        hex = '';
    }
    // フィクスチャのパスワードは 'x'（1 文字）。それが残っているのは、前の load が途中で失敗したとき
    if (hex.length >= 20) {
        if (hexFile) {
            fs.mkdirSync(path.dirname(hexFile), { recursive: true });
            fs.writeFileSync(hexFile, hex + '\n');
        }
    } else if (hexFile && fs.existsSync(hexFile)) {
        hex = fs.readFileSync(hexFile, 'utf8').trim();
        console.log(`load: 管理者のパスワードは DB から読めないので、${hexFile} の控えを使う`);
    } else {
        fail(
            hex
                ? '管理者のパスワードがフィクスチャの仮の値のまま（前の load が途中で失敗した）で、控え（EVO_WORK_DIR の admin-password.hex）も無い。setup-site.js --reinstall で今の版を入れ直す'
                : `${PREFIX}manager_users の ID 1 が読めない。先に setup-site.js で今の版を入れる`
        );
    }
    if (!/^[0-9A-Fa-f]{20,}$/.test(hex)) {
        fail('管理者のパスワードの控えの形が正しくない。setup-site.js --reinstall で今の版を入れ直し、控えを消す');
    }

    if (tables.length) {
        runSql(
            'SET FOREIGN_KEY_CHECKS=0;\n'
            + tables.map(t => `DROP TABLE IF EXISTS \`${t}\`;`).join('\n') + '\n',
            '表の削除'
        );
    }
    runSql(fs.readFileSync(file), `${file} の流し込み`);
    const updated = sql(
        `UPDATE ${PREFIX}manager_users SET password=CONVERT(UNHEX('${hex}') USING utf8mb4) WHERE id=1; `
        + `SELECT COUNT(*) FROM ${PREFIX}manager_users WHERE id=1 AND HEX(password)='${hex}'`
    );
    if (updated !== '1') {
        fail('管理者（ID 1）のパスワードを置き換えられなかった。フィクスチャに ID 1 の管理者があるか確かめる');
    }
    console.log(`load: ${path.basename(file)}（${tables.length} 表を消して流し込み、管理者のパスワードは引き継いだ）`);
}

// --- migrate ---

// CLI の起動処理（manager/includes/cli/bootstrap.php）を読み込み、ランナーだけを流す
// （php evo.php migrate が行う確かめと残りの手順は通さない。baseline などを直すときの手作業の確かめに使う）。
// キャッシュは消さない。
// 出力は Applied <ID> / Nothing to migrate.、失敗は終了コード 1
const MIGRATE_PHP = `
define('EVO_CLI', true);
define('MODX_API_MODE', true);
require 'manager/includes/cli/bootstrap.php';
require_once MODX_CORE_PATH . 'migrator.class.inc.php';
$result = (new EvoMigrator())->run();
foreach ($result['applied'] as $id) {
    echo "Applied {$id}\\n";
}
if ($result['error'] !== null) {
    $target = $result['failed'] !== null ? "Migration {$result['failed']} failed" : 'Migration failed';
    fwrite(STDERR, "{$target}: {$result['error']}\\n");
    exit(1);
}
if (!$result['applied']) {
    echo "Nothing to migrate.\\n";
}
`;

function cmdMigrate() {
    const res = spawnSync(
        'docker',
        ['exec', '-w', '/var/www/html', config.appContainer, 'php', '-r', MIGRATE_PHP],
        { maxBuffer: 64 * 1024 * 1024 }
    );
    if (res.error) {
        fail(`docker を起動できない: ${res.error.message}`);
    }
    process.stdout.write(res.stdout);
    process.stderr.write(res.stderr);
    process.exit(res.status === null ? 1 : res.status);
}

// --- record-migrations ---

// そのタグのコードが記録していたマイグレーション（release-<tag> の manager/includes/migrations/ のファイル）を、記録の表に入れる。
// baseline を通した古いサイト（1.3.0J 以降）の再現。CLI の php evo.php migrate は、baseline を記録していない DB では止まる。
// 記録の表は、今のコードの EvoMigrator::ensureTable() で作る（アップデーターが作るのと同じ表）。
// そのタグにマイグレーションのランナー（manager/includes/migrator.class.inc.php）が無ければ（1.2 系以前）、何もせず終了コード 2 で終わる
// （呼び出し側が分岐に使う）。ランナーがあるのにファイルが 0 本なら失敗
const RECORD_PHP = `
define('EVO_CLI', true);
define('MODX_API_MODE', true);
require 'manager/includes/cli/bootstrap.php';
require_once MODX_CORE_PATH . 'migrator.class.inc.php';
$migrator = new EvoMigrator();
$ids = array_filter(explode(',', $argv[1] ?? ''));
$migrator->recordApplied($ids);
echo count($ids) . "\\n";
`;

function releaseMigrationIds(tag) {
    const ref = `release-${tag}`;
    // ランナーを持たない版（1.2 系以前）は、ファイルが 0 本でも失敗ではない。ランナーがあるのに 0 本なら呼び出し側が失敗にする
    let hasRunner = true;
    try {
        execFileSync('git', ['cat-file', '-e', `${ref}:manager/includes/migrator.class.inc.php`], { stdio: 'ignore' });
    } catch (e) {
        hasRunner = false;
    }
    let out = '';
    try {
        out = execFileSync('git', ['ls-tree', '--full-tree', '--name-only', ref, 'manager/includes/migrations/'], {
            stdio: ['ignore', 'pipe', 'pipe'],
        }).toString();
    } catch (e) {
        fail(`git ls-tree ${ref} に失敗した（タグがあるか、リポジトリのルートで実行しているか確かめる）`);
    }
    const ids = out.split('\n')
        .map(f => path.basename(f))
        .filter(f => /^\d{8}_\d{6}_.+\.php$|^00000000_baseline\.php$/.test(f))
        .map(f => f.slice(0, -4));
    return { hasRunner, ids };
}

function cmdRecordMigrations(args) {
    const tag = args[0];
    if (!tag) {
        fail('使い方: record-migrations <tag>');
    }
    const { hasRunner, ids } = releaseMigrationIds(tag);
    if (!hasRunner) {
        console.log(`record-migrations: release-${tag} にマイグレーションのランナーは無い（記録しない）`);
        process.exit(2);
    }
    if (!ids.length) {
        fail(`release-${tag} にランナーはあるが、マイグレーションのファイルを 1 本も読めなかった`);
    }
    const res = spawnSync(
        'docker',
        ['exec', '-w', '/var/www/html', config.appContainer, 'php', '-r', RECORD_PHP, '--', ids.join(',')],
        { maxBuffer: 64 * 1024 * 1024 }
    );
    if (res.error) {
        fail(`docker を起動できない: ${res.error.message}`);
    }
    if (res.status !== 0) {
        process.stdout.write(res.stdout);
        process.stderr.write(res.stderr);
        fail(`マイグレーションの記録に失敗した（終了コード ${res.status}）`);
    }
    console.log(`record-migrations: release-${tag} の ${ids.length} 本を適用済みとして記録した`);
}

// --- verify-upgrade ---

// php evo.php migrate（EvoSetup::upgrade()）のあとの DB と公開側を確かめる。落ちた確認は、すべて
// ::error::<label>: <確認の名前> の形で出し（label は「タグ 文字セット」など、呼び出し側が決める）、1 つでもあれば終了コード 1。
// 確かめる項目:
// - settings_version が、本体の版（manager/includes/version.inc.php の $modx_version）になっている
// - manager_login_log の表がある（アップグレード前に無かった表を create_tables.sql が作った）
// - manager_api_tokens の表があり、user_roles.issue_api_token が管理者のロールだけ 1（#674）
// - 同梱のプラグイン・スニペット・モジュールが、assets/ の manifest.json の版で登録されている（新規も、古い版からの更新も）。
//   フィクスチャで本体を手直しした要素（MODIFIED_SNIPPET）は、更新されずに元のまま
// - 同梱の要素と WebLogin の複製は、同梱のファイルを実行する（body_source が file）。手直しした要素は db
// - 行の無かった、言語ごとに文面が違う設定に、日本語の文面が入っている（#2709）
// - WebLogin の空だった logintext・logouttext が未設定で、変えた値は残っている（#2556）
// - 同梱のプラグインは同じ行（同じ ID）が更新され、行が増えない。設定値と実行順が残り、無効な控えは元のまま
// - system_eventnames が manager/includes/setup/system_eventnames.sql と同じ（旧名の行が今の名前になっている）
// - 廃止した設定 topmenu_*（管理画面のメニュー）の行が残っていない（#2287）
// - 公開側のトップが 200
const ELEMENT_TABLES = { plugin: 'site_plugins', snippet: 'site_snippets', module: 'site_modules' };
// upgrade-fixture-data.sql の、本体を手直しした同梱のスニペット（アップデートで上書きしない）
const MODIFIED_SNIPPET = { name: 'TopicPath', body: 'return "fixture";', version: '1.0.0' };

async function cmdVerifyUpgrade(args) {
    const label = args[0];
    if (!label) {
        fail('使い方: verify-upgrade <label>（例: verify-upgrade "1.3.0J utf8mb3"）');
    }
    const failures = [];
    const check = (name, ok, detail) => {
        if (!ok) {
            failures.push(name);
            console.log(`::error::${label}: ${name}${detail ? '（' + detail + '）' : ''}`);
        }
    };

    // 本体の版
    const versionText = fs.readFileSync('manager/includes/version.inc.php', 'utf8');
    const vm = /\$modx_version\s*=\s*'([^']*)'/.exec(versionText);
    if (!vm) {
        fail('manager/includes/version.inc.php から $modx_version を読めない');
    }
    const settingsVersion = sql(`SELECT setting_value FROM ${PREFIX}system_settings WHERE setting_name='settings_version'`);
    check('settings_version が本体の版', settingsVersion === vm[1], `DB: ${settingsVersion || '行なし'}、本体: ${vm[1]}`);

    // 表
    const loginLog = sql(
        'SELECT COUNT(*) FROM information_schema.TABLES WHERE TABLE_SCHEMA=DATABASE() '
        + `AND TABLE_NAME=${quote(PREFIX + 'manager_login_log')}`
    );
    check('manager_login_log の表がある', loginLog === '1');
    const apiTokens = sql(
        'SELECT COUNT(*) FROM information_schema.TABLES WHERE TABLE_SCHEMA=DATABASE() '
        + `AND TABLE_NAME=${quote(PREFIX + 'manager_api_tokens')}`
    );
    check('manager_api_tokens の表がある', apiTokens === '1');

    // 管理者のロールは、所属グループ・ウェブアクセス許可・パスワードの変更を持つロール
    const wrongRoles = sql(
        `SELECT id FROM ${PREFIX}user_roles WHERE issue_api_token<>`
        + '(access_permissions=1 AND web_access_permissions=1 AND change_password=1)'
    ).split('\n').filter(Boolean);
    check('issue_api_token が管理者のロールだけ 1', wrongRoles.length === 0, `ロール ${wrongRoles.join(', ')}`);

    // 同梱の要素の版
    let elements = 0;
    for (const dir of fs.readdirSync('assets')) {
        const base = path.join('assets', dir);
        if (!fs.statSync(base).isDirectory()) {
            continue;
        }
        for (const name of fs.readdirSync(base)) {
            const file = path.join(base, name, 'manifest.json');
            if (!fs.existsSync(file)) {
                continue;
            }
            const manifest = JSON.parse(fs.readFileSync(file, 'utf8'));
            const table = ELEMENT_TABLES[manifest.type];
            if (!table) {
                continue;
            }
            elements++;
            if (manifest.type === 'snippet' && manifest.elementName === MODIFIED_SNIPPET.name) {
                const kept = sql(`SELECT version, snippet, body_source FROM ${PREFIX}site_snippets WHERE name=${quote(MODIFIED_SNIPPET.name)}`);
                check(
                    `手直しした ${MODIFIED_SNIPPET.name} が元のまま`,
                    kept === `${MODIFIED_SNIPPET.version}\t${MODIFIED_SNIPPET.body}\tdb`,
                    `DB: ${kept || '行なし'}`
                );
                continue;
            }
            // プラグインは、無効になっていない（アップデーターが入れ直した）行で見る
            const enabled = manifest.type === 'plugin' ? ' AND disabled=0' : '';
            const [got = '', source = ''] = sql(
                `SELECT version, body_source FROM ${PREFIX}${table} WHERE name=${quote(manifest.elementName)}${enabled}`
            ).split('\t');
            check(
                `同梱の要素 ${manifest.type} ${manifest.elementName} が同梱のファイルを実行する`,
                source === 'file',
                `body_source: ${source || '行なし'}`
            );
            check(
                `同梱の要素 ${manifest.type} ${manifest.elementName} の版が manifest と同じ`,
                got === String(manifest.version),
                `DB: ${got || '行なし'}、manifest: ${manifest.version}`
            );
        }
    }
    check('同梱の要素の manifest が 1 つ以上ある', elements > 0);

    // 言語ごとに文面が違う設定（EvoSettingsForm::LANGUAGE_TEXT_KEYS）。フィクスチャに行が無いので、サイトの言語（ja）の文面が入る
    for (const [name, want] of Object.entries({
        site_slogan: 'ここにサイトのスローガン文を表示します。',
        site_unavailable_message: 'サイトは現在メンテナンス中です。しばらくお待ちください。',
        emailsubject: 'サイトからのお知らせ',
    })) {
        const got = sql(`SELECT setting_value FROM ${PREFIX}system_settings WHERE setting_name='${name}'`);
        check(`${name} に日本語の文面が入った`, got === want, got || '行なし');
    }

    // WebLogin のボタンの文字（マイグレーション 20261230_110000_unset_empty_weblogin_texts が、空の設定値を未設定に戻す）
    for (const [name, want] of [['WebLogin', {}], ['WebLoginCopy', { logintext: 'Enter' }]]) {
        const [linked, source, stored = ''] = sql(
            `SELECT COALESCE(manifest_path, ''), body_source, properties FROM ${PREFIX}site_snippets WHERE name=${quote(name)}`
        ).split('\t');
        check(`${name} が同梱のファイルを実行する`, source === 'file', `body_source: ${source || '行なし'}`);
        const values = stored ? JSON.parse(stored).values || {} : {};
        check(
            `${name} の設定値が、変えた文字だけ`,
            linked === 'assets/snippets/weblogin/manifest.json' && JSON.stringify(values) === JSON.stringify(want),
            `manifest_path: ${linked || 'なし'}、properties: ${stored || '空'}`
        );
    }

    // ManagerManager（ID 5 が有効な行、ID 4 が無効な控え。OnDocFormRender の ID は 29）
    const mmRows = sql(`SELECT id, disabled FROM ${PREFIX}site_plugins WHERE name='ManagerManager' ORDER BY id`);
    check('ManagerManager は同じ行が更新され、行が増えない', mmRows === '4\t1\n5\t0', `id と disabled: ${mmRows}`);
    const mmProps = sql(`SELECT properties FROM ${PREFIX}site_plugins WHERE id=5`);
    check('ManagerManager の設定値が残る', ((mmProps ? JSON.parse(mmProps).values : {}) || {}).config_chunk === 'fixture_rules', mmProps);
    const mmPriority = sql(`SELECT priority FROM ${PREFIX}site_plugin_events WHERE pluginid=5 AND evtid=29`);
    check('ManagerManager の実行順が残る', mmPriority === '7', `priority: ${mmPriority || '行なし'}`);
    const mmCopy = sql(`SELECT plugincode, body_source FROM ${PREFIX}site_plugins WHERE id=4`);
    check('ManagerManager の無効な控えが元のまま', mmCopy === 'return;\tdb', mmCopy);

    // イベント名（同梱の一覧と同じ。1 行は ('id','name','service','groupname')）
    const eventSql = fs.readFileSync('manager/includes/setup/system_eventnames.sql', 'utf8');
    const expected = new Map();
    for (const m of eventSql.matchAll(/^\('(\d+)','([^']*)'/gm)) {
        expected.set(m[1], m[2]);
    }
    check('同梱のイベント名の一覧を読めた', expected.size > 0);
    const rows = new Map(sql(`SELECT id, name FROM ${PREFIX}system_eventnames`).split('\n').filter(Boolean).map(l => l.split('\t')));
    const wrong = [...expected].filter(([id, name]) => rows.get(id) !== name).map(([id, name]) => `${id}: ${rows.get(id) || '行なし'} → ${name}`);
    check('system_eventnames が同梱の一覧と同じ', wrong.length === 0, wrong.slice(0, 5).join(' / '));

    // 廃止した設定（マイグレーション 20261219_100000_retire_topmenu_settings が消す）
    const topmenu = sql(`SELECT COUNT(*) FROM ${PREFIX}system_settings WHERE setting_name LIKE 'topmenu\\_%'`);
    check('廃止した設定 topmenu_* の行が無い', topmenu === '0', `${topmenu} 行`);

    // 公開側
    let status = 0;
    try {
        status = (await fetch(config.base + '/', { redirect: 'manual' })).status;
    } catch (e) {
        status = e.message;
    }
    check('公開側のトップが 200', status === 200, `HTTP ${status}`);

    if (failures.length) {
        process.exit(1);
    }
    console.log(`verify-upgrade: ${label}: 確認 OK（要素 ${elements} 件、イベント名 ${expected.size} 件）`);
}

// --- verify-utf8mb4 ---

// php evo.php migrate --convert-utf8mb4 のあとを確かめる。接頭辞つきの表と文字列の列に utf8mb4_general_ci 以外が 0 件で、
// config.inc.php の接続の文字セットが utf8mb4。落ちた確認は verify-upgrade と同じ書き方で出す
function cmdVerifyUtf8mb4(args) {
    const label = args[0];
    if (!label) {
        fail('使い方: verify-utf8mb4 <label>');
    }
    const like = quote(PREFIX.replace(/[_%\\]/g, '\\$&') + '%');
    const tables = sql(
        `SELECT TABLE_NAME, TABLE_COLLATION FROM information_schema.TABLES WHERE TABLE_SCHEMA=DATABASE() AND TABLE_NAME LIKE ${like} `
        + "AND (TABLE_COLLATION IS NULL OR TABLE_COLLATION <> 'utf8mb4_general_ci')"
    );
    const columns = sql(
        `SELECT CONCAT(TABLE_NAME, '.', COLUMN_NAME), COLLATION_NAME FROM information_schema.COLUMNS WHERE TABLE_SCHEMA=DATABASE() AND TABLE_NAME LIKE ${like} `
        + "AND COLLATION_NAME IS NOT NULL AND COLLATION_NAME <> 'utf8mb4_general_ci'"
    );
    const config_ = fs.readFileSync('manager/includes/config.inc.php', 'utf8');
    // 書き方は $database_connection_charset = env('DB_CHARSET', 'utf8mb4'); （既定の値を読む）
    const charset = /\$database_connection_charset\s*=\s*(?:env\([^,]*,\s*)?['"]([^'"]*)['"]/.exec(config_);
    const failures = [];
    const check = (name, ok, detail) => {
        if (!ok) {
            failures.push(name);
            console.log(`::error::${label}: ${name}${detail ? '（' + detail + '）' : ''}`);
        }
    };
    check('utf8mb4 以外の照合順序の表が 0 件', tables === '', tables.split('\n').slice(0, 5).join(' / '));
    check('utf8mb4 以外の照合順序の列が 0 件', columns === '', columns.split('\n').slice(0, 5).join(' / '));
    check('config.inc.php の接続の文字セットが utf8mb4', !!charset && charset[1] === 'utf8mb4', `値: ${charset ? charset[1] : '読めない'}`);
    if (failures.length) {
        process.exit(1);
    }
    console.log(`verify-utf8mb4: ${label}: 確認 OK`);
}

// --- overlay ---

// app コンテナがマウントしている作業ツリー（古い版を入れたもの）に、新しい版のファイルを上書きする。
// 利用者が配布 zip（release.yml と同じ git archive。export-ignore のものは入らない）を上書きで展開するのと同じ。
// 新しい版に無いファイルは消さない（利用者の上書きと同じく残る）。
// rsync -a のように「大きさと更新時刻が同じなら飛ばす」比べ方をしない（2 つの作業ツリーを同じ秒に作ると、
// version.inc.php のように大きさが変わらないファイルが飛ばされる）。tar は必ず書き、更新時刻はその版のコミットの時刻になる。
// 時刻が前のファイルと変わるので、OPcache（revalidate_freq=2）は数秒後に読み直す
async function cmdOverlay(args) {
    const ref = args[0];
    if (!ref) {
        fail('使い方: overlay <ref>（例: overlay origin/release/1.3.x。リポジトリのルートで実行する）');
    }
    let root;
    try {
        root = mountedRoot();
    } catch (e) {
        fail(e.message);
    }
    const top = execFileSync('git', ['rev-parse', '--show-toplevel']).toString().trim();
    if (fs.realpathSync(root) === fs.realpathSync(top)) {
        fail('マウントしている作業ツリーが、今いる作業ツリーと同じ。上書きすると作業中の変更が消える。'
            + 'git worktree add --detach <path> <古い版のタグ> で別の作業ツリーを作り、それをマウントした環境で行う');
    }
    let archive;
    try {
        archive = execFileSync('git', ['archive', '--format=tar', ref], {
            stdio: ['ignore', 'pipe', 'pipe'],
            maxBuffer: 512 * 1024 * 1024,
        });
    } catch (e) {
        fail(`git archive ${ref} に失敗した（ref があるか、リポジトリのルートで実行しているか確かめる）`);
    }
    const res = spawnSync('tar', ['-x', '-f', '-', '-C', root], { input: archive, maxBuffer: 64 * 1024 * 1024 });
    if (res.status !== 0) {
        process.stderr.write(res.stderr || '');
        fail(`${root} への展開に失敗した（tar の終了コード ${res.status}）`);
    }
    const versionFile = path.join(root, 'manager/includes/version.inc.php');
    const m = fs.existsSync(versionFile) ? /\$modx_version\s*=\s*'([^']*)'/.exec(fs.readFileSync(versionFile, 'utf8')) : null;
    await waitForCodeReload();
    console.log(`overlay: ${ref} を ${root} に上書きした（版 ${m ? m[1] : '不明'}。OPcache が読み直すのを待った）`);
}

// --- create-tables ---

function cmdCreateTables() {
    const file = CREATE_TABLES;
    if (!fs.existsSync(file)) {
        fail(`${file} が無い。リポジトリのルートで実行する`);
    }
    // インストーラ（EvoSqlParser）と同じ置き換え。文字セットは utf8mb4 / utf8mb4_general_ci
    const text = fs.readFileSync(file, 'utf8')
        .split('{TABLE_OPTION}').join('CHARSET=utf8mb4 COLLATE utf8mb4_general_ci')
        .split('{PREFIX}').join(PREFIX);
    runSql(text, 'create_tables.sql の実行');
    console.log(`create-tables: ${file} を流した`);
}

// --- snapshot ---

// 比べる項目: 列の型・NULL 可否・既定値・EXTRA、索引の名前・一意かどうか・種類（FULLTEXT か、そうでないか）・列の並び（前置き長を含む）。
// 種類を FULLTEXT かどうかだけにするのは、MariaDB が長い UNIQUE を HASH と報告するなど、サーバーの事情で変わるため。
// 比べない項目（列のコメント・列の順・表のコメント・文字セットと照合順序・エンジン）は references/upgrade-fixtures.md
function cmdSnapshot(args) {
    const out = args[0];
    if (!out) {
        fail('使い方: snapshot <out>');
    }
    const like = quote(PREFIX.replace(/[_%\\]/g, '\\$&') + '%');
    const strip = `SUBSTRING(TABLE_NAME, ${PREFIX.length + 1})`;
    const columns = sql(
        `SELECT 'column', ${strip}, COLUMN_NAME, COLUMN_TYPE, IS_NULLABLE, `
        // 空の値は、行末だと sql() の trim で消えて項目が減るので、空にならない表記にする
        + "IF(COLUMN_DEFAULT IS NULL, '<none>', IF(CHAR_LENGTH(COLUMN_DEFAULT) = 0, '<empty>', COLUMN_DEFAULT)), IF(EXTRA = '', '-', EXTRA) "
        + `FROM information_schema.COLUMNS WHERE TABLE_SCHEMA=DATABASE() AND TABLE_NAME LIKE ${like} `
        + 'ORDER BY TABLE_NAME, COLUMN_NAME'
    );
    const indexes = sql(
        `SELECT 'index', ${strip}, INDEX_NAME, IF(NON_UNIQUE=0, 'unique', 'nonunique'), IF(INDEX_TYPE='FULLTEXT', 'FULLTEXT', 'BTREE'), `
        + "GROUP_CONCAT(CONCAT(COLUMN_NAME, IF(SUB_PART IS NULL, '', CONCAT('(', SUB_PART, ')'))) ORDER BY SEQ_IN_INDEX SEPARATOR ',') "
        + `FROM information_schema.STATISTICS WHERE TABLE_SCHEMA=DATABASE() AND TABLE_NAME LIKE ${like} `
        + 'GROUP BY TABLE_NAME, INDEX_NAME, NON_UNIQUE, INDEX_TYPE ORDER BY TABLE_NAME, INDEX_NAME'
    );
    if (!columns) {
        fail(`接頭辞 ${PREFIX} の表が無い`);
    }
    fs.mkdirSync(path.dirname(path.resolve(out)), { recursive: true });
    fs.writeFileSync(out, columns + '\n' + indexes + '\n');
    console.log(`snapshot: ${out}（列 ${columns.split('\n').length} 行、索引 ${indexes ? indexes.split('\n').length : 0} 行）`);
}

// --- data-snapshot ---

// インストールのたびに変わる値を伏せる（表.列 => 値から伏せた値を返す関数。null を返したら伏せない）。
// 時刻の列は別に、--since から書き出すまでの値を <time> にする。
// 伏せても、形の違い（ハッシュの方式・コスト、空の値など）は残す。
// 足すときは、同じコードで 2 回入れて差が 0 になるかで確かめる（references/upgrade-fixtures.md）
const MASK_COLUMNS = {
    // ハッシュは塩で毎回変わる。方式とコスト（$2y$10 など）だけを残す。照合はスモークのログインで確かめる
    'manager_users.password': value => {
        const m = /^(\$2[abxy]\$\d+|\$argon2\w+\$v=\d+\$[^$]+)\$/.exec(String(value));
        return m ? `<hash:${m[1]}>` : null;
    },
};
// 特定の行の値を伏せる（[表, 行を見分ける列, その値, 伏せる列, 伏せる値の形, 伏せた値]）。形に合わない値は伏せない
const MASK_ROWS = [
    // uniqid('') の 13 桁の 16 進
    ['system_settings', 'setting_name', 'site_id', 'setting_value', /^[0-9a-f]{13}$/, '<id>'],
];

const INT_TYPES = new Set(['tinyint', 'smallint', 'mediumint', 'int', 'integer', 'bigint']);
const TIME_TYPES = new Set(['datetime', 'timestamp']);

// 値を 1 行の TSV に置ける形にする（\ とタブ・改行を書き換える。NULL は <null>）
function dataValue(value) {
    if (value === null) {
        return '<null>';
    }
    return String(value).replace(/\\/g, '\\\\').replace(/\t/g, '\\t').replace(/\n/g, '\\n').replace(/\r/g, '\\r');
}

// 比べる項目: 接頭辞つきの表のすべての行の、すべての列の値。表は名前順、行は主キーの順（無ければ全列の順）、列は名前順。
// 伏せる値: 整数・DATETIME・TIMESTAMP の列と、数字だけの文字列の値で、--since から書き出す時刻までのもの（<time>）、
// MASK_COLUMNS、MASK_ROWS
function cmdDataSnapshot(args) {
    // --since <秒> と --since=<秒> のどちらも受ける
    const eq = args.findIndex(a => a.startsWith('--since='));
    const sinceOpt = eq === -1 ? takeOption(args, '--since') : args.splice(eq, 1)[0].slice('--since='.length);
    const out = args[0];
    if (!out || args.length > 1 || (sinceOpt !== null && !/^\d+$/.test(sinceOpt))) {
        fail('使い方: data-snapshot <out> [--since <UNIX 秒>]');
    }
    const since = sinceOpt === null ? null : Number(sinceOpt);
    const until = Math.floor(Date.now() / 1000) + 1;
    const isRecent = n => since !== null && Number.isInteger(n) && n >= since && n <= until;
    const tables = prefixedTables().sort();
    if (!tables.length) {
        fail(`接頭辞 ${PREFIX} の表が無い`);
    }
    const lines = [];
    let rowCount = 0;
    for (const table of tables) {
        const name = table.slice(PREFIX.length);
        const cols = sql(
            'SELECT COLUMN_NAME, DATA_TYPE FROM information_schema.COLUMNS '
            + `WHERE TABLE_SCHEMA=DATABASE() AND TABLE_NAME=${quote(table)} ORDER BY COLUMN_NAME`
        ).split('\n').map(line => {
            const [column, type] = line.split('\t');
            return { column, type };
        });
        const pk = sql(
            'SELECT COLUMN_NAME FROM information_schema.KEY_COLUMN_USAGE '
            + `WHERE TABLE_SCHEMA=DATABASE() AND TABLE_NAME=${quote(table)} AND CONSTRAINT_NAME='PRIMARY' ORDER BY ORDINAL_POSITION`
        );
        const order = (pk ? pk.split('\n') : cols.map(c => c.column)).map(c => `\`${c}\``).join(', ');
        // 1 行を 1 つの JSON にする（値の改行やタブも 1 行に収まる）。時刻の列は UNIX 秒も添える
        const pairs = [];
        for (const c of cols) {
            pairs.push(quote(c.column), `\`${c.column}\``);
            if (TIME_TYPES.has(c.type)) {
                pairs.push(quote('#ts#' + c.column), `UNIX_TIMESTAMP(\`${c.column}\`)`);
            }
        }
        const res = spawnSync('docker', [
            'exec', config.dbContainer, dbClient(), ...DB_ARGS, '-N', '-r',
            '-e', `SELECT JSON_OBJECT(${pairs.join(', ')}) FROM \`${table}\` ORDER BY ${order}`,
        ], { maxBuffer: 256 * 1024 * 1024 });
        if (res.status !== 0) {
            process.stderr.write(res.stderr);
            fail(`${table} の行を読めなかった（${dbClient()} の終了コード ${res.status}）`);
        }
        const rows = res.stdout.toString('utf8').split('\n').filter(line => line !== '');
        for (const json of rows) {
            const row = JSON.parse(json);
            const fields = [name];
            for (const c of cols) {
                let value = row[c.column];
                const maskColumn = MASK_COLUMNS[`${name}.${c.column}`];
                const masked = maskColumn && value !== null ? maskColumn(value) : null;
                const rowMask = MASK_ROWS.find(m => m[0] === name && m[3] === c.column && row[m[1]] === m[2]
                    && typeof value === 'string' && m[4].test(value));
                if (masked !== null) {
                    value = masked;
                } else if (rowMask) {
                    value = rowMask[5];
                } else if (INT_TYPES.has(c.type) && isRecent(value)) {
                    value = '<time>';
                } else if (typeof value === 'string' && /^\d+$/.test(value) && isRecent(Number(value))) {
                    // 文字列の列に入れた UNIX 秒（system_settings の recent_update など）
                    value = '<time>';
                } else if (TIME_TYPES.has(c.type) && value !== null && isRecent(Math.floor(Number(row['#ts#' + c.column])))) {
                    value = '<time>';
                } else {
                    value = dataValue(value);
                }
                fields.push(`${c.column}=${value}`);
            }
            lines.push(fields.join('\t'));
        }
        rowCount += rows.length;
    }
    fs.mkdirSync(path.dirname(path.resolve(out)), { recursive: true });
    fs.writeFileSync(out, lines.join('\n') + '\n');
    console.log(`data-snapshot: ${out}（表 ${tables.length}、行 ${rowCount}${since === null ? '' : `、${since} 以降の時刻を伏せた`}）`);
}

// --- diff ---

// TSV を { 'column\t表\t名前': '値...', ... } にする。表ごとの一覧も返す
function readSnapshot(file) {
    if (!fs.existsSync(file)) {
        fail(`ファイルが無い: ${file}`);
    }
    const items = new Map();
    const tables = new Set();
    for (const line of fs.readFileSync(file, 'utf8').split('\n')) {
        if (!line) {
            continue;
        }
        const f = line.split('\t');
        tables.add(f[1]);
        items.set(`${f[0]}\t${f[1]}\t${f[2]}`, f.slice(3).join(' | '));
    }
    return { items, tables };
}

function label(key) {
    const [kind, table, name] = key.split('\t');
    return kind === 'column' ? `${table}.${name}` : `${table} 索引 ${name}`;
}

// 新規インストールでは作らないが、上げたサイトでは 0 以外の値が入っていると残す列（表.列）。
// 20261207_120000_drop_retired_metatag_columns が、0 だけの列は消す（assets/docs/deprecations.md）
const KEEP_COLUMNS = [
    'site_content.haskeywords', 'site_content.hasmetatags',
];

// 新規インストールでは作らないが、古いサイトにあるものを残す索引（表 索引 名前）。
// 外部の処理が使っているかもしれないので消さない（assets/docs/migrations.md の value_ft_idx）
const KEEP_INDEXES = [
    'site_tmplvar_contentvalues 索引 value_ft_idx',
];

function cmdDiff(args) {
    const [refFile, targetFile] = args;
    if (!refFile || !targetFile) {
        fail('使い方: diff <ref> <target>');
    }
    const ref = readSnapshot(refFile);
    const target = readSnapshot(targetFile);
    const diffs = [];
    const keepColumns = [];
    const keepIndexes = [];

    // 表の単位で「ref にあって target に無い」は表ごと 1 行にまとめる
    const missingTables = [...ref.tables].filter(t => !target.tables.has(t)).sort();
    const keepTables = [...target.tables].filter(t => !ref.tables.has(t)).sort();
    for (const t of missingTables) {
        diffs.push(`表なし  ${t}（ref にあり、target に無い）`);
    }
    for (const [key, value] of ref.items) {
        const table = key.split('\t')[1];
        if (missingTables.includes(table)) {
            continue;
        }
        if (!target.items.has(key)) {
            diffs.push(`なし    ${label(key)}（ref: ${value}）`);
        } else if (target.items.get(key) !== value) {
            diffs.push(`相違    ${label(key)}\n          ref   : ${value}\n          target: ${target.items.get(key)}`);
        }
    }
    for (const [key, value] of target.items) {
        const table = key.split('\t')[1];
        if (keepTables.includes(table)) {
            continue;
        }
        if (!ref.items.has(key) && key.startsWith('column\t') && KEEP_COLUMNS.includes(label(key))) {
            keepColumns.push(label(key));
        } else if (!ref.items.has(key) && key.startsWith('index\t') && KEEP_INDEXES.includes(label(key))) {
            keepIndexes.push(label(key));
        } else if (!ref.items.has(key)) {
            diffs.push(`余分    ${label(key)}（target: ${value}）`);
        }
    }
    diffs.sort();

    console.log(`違い: ${diffs.length} 件`);
    for (const d of diffs) {
        console.log('  ' + d);
    }
    // ref に無い表は「残す表」（消えた表・サンプルの表など。利用者のデータがあるので消さない）。違いには数えない
    console.log(`残す表（ref に無い表）: ${keepTables.length} 件`);
    for (const t of keepTables) {
        console.log('  ' + t);
    }
    console.log(`残す列（ref に無い列のうち KEEP_COLUMNS）: ${keepColumns.length} 件`);
    for (const c of keepColumns.sort()) {
        console.log('  ' + c);
    }
    console.log(`残す索引（ref に無い索引のうち KEEP_INDEXES）: ${keepIndexes.length} 件`);
    for (const i of keepIndexes.sort()) {
        console.log('  ' + i);
    }
    process.exit(diffs.length ? 1 : 0);
}

// --- main ---

const [command, ...rest] = process.argv.slice(2);
const commands = {
    build: cmdBuild,
    load: cmdLoad,
    migrate: cmdMigrate,
    'record-migrations': cmdRecordMigrations,
    'verify-upgrade': cmdVerifyUpgrade,
    'verify-utf8mb4': cmdVerifyUtf8mb4,
    overlay: cmdOverlay,
    'create-tables': cmdCreateTables,
    snapshot: cmdSnapshot,
    'data-snapshot': cmdDataSnapshot,
    diff: cmdDiff,
};
if (!commands[command]) {
    fail('使い方: upgrade-fixture.js <build|load|migrate|record-migrations|verify-upgrade|verify-utf8mb4|overlay|create-tables|snapshot|data-snapshot|diff> ...（冒頭のコメントを見る）');
}
Promise.resolve(commands[command](rest)).catch(e => fail(e.message));
