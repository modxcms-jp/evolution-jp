// 検証環境のサイトを新規インストールし、すぐ確認に使える状態にする。
//   NODE_PATH=<作業用>/node_modules node .github/validation/setup-site.js [--sample] [--editor] [--reinstall] [--no-settings] [--web]
//
// 1. php evo.php install で入れる（--sample でサンプルサイトも入れる）。管理者のパスワードは環境変数で渡す。
//    サイトの URL は検証環境のアドレス、設置場所は /（.htaccess を置く）
//    --web のときは、install/install-config.php を一時的に置いて Web のインストーラーを最後まで進め、終わったら消す。
//    php evo.php install が無い版（古い版を比べるために入れるとき）は、黙って Web に切り替えず、--web を付けるよう案内して止まる
// 2. 管理者でログインし、システム設定(a=17)を一度保存する。保存するまで settings_version が 0 のままで、
//    管理画面がシステム設定へ誘導される（#484 より前の版では、表側もメンテナンス画面(503)になる）
// 3. --editor で、権限の弱いユーザー editor（ロール3 投稿担当者、パスワードは管理者と同じ）を作る
//
// --no-settings は 1 だけを行って終える（2・3 と公開側の確かめをしない）。インストール済みのサイトでは止まり、--editor とは一緒に使えない。インストール直後の DB とファイルを、
// 別の版のインストールと比べるときに使う（upgrade-fixture.js data-snapshot。保存すると settings_version などが変わる）
//
// インストール済みかどうかは DB のテーブルで判定する。manager/includes/config.inc.php が残っていて DB が空のとき
// （down -v で DB だけ消した場合など）は止める。--reinstall を付けると config.inc.php を退避して入れ直す。
// config.inc.php の確認と sample.htaccess の書き戻しは、カレントディレクトリやスクリプトの場所でなく、
// app コンテナが /var/www/html にマウントしている作業ツリーに対して行う。どのディレクトリから実行してもよい
// sample.htaccess は、インストール（CLI・Web）とシステム設定の保存のどちらでも .htaccess へ名前が変わる
// (EvoHtaccess::ensure())。開始時に中身と git status を控え、終わりに書き戻して、git status が開始時と同じか確かめる
const fs = require('fs');
const path = require('path');
const { execFileSync } = require('child_process');
const { chromium } = require('playwright');
const { config, sleep, sql, passwordHash, dbClient, appExec, mountedRoot, newPage, login, refreshCache } = require('./lib');

const withSample = process.argv.includes('--sample');
const withEditor = process.argv.includes('--editor');
const reinstall = process.argv.includes('--reinstall');
const noSettings = process.argv.includes('--no-settings');
const viaWeb = process.argv.includes('--web');
if (noSettings && withEditor) {
    console.error('使い方: --no-settings と --editor は一緒に使えない（--no-settings はインストールだけで終える）');
    process.exit(1);
}
// 対象の作業ツリー（app コンテナのマウント元）。main の先頭で resolveRoot() が決める
let ROOT;
let CONFIG_INC;
let SAMPLE_HTACCESS;

function resolveRoot() {
    ROOT = mountedRoot();
    CONFIG_INC = path.join(ROOT, 'manager/includes/config.inc.php');
    SAMPLE_HTACCESS = path.join(ROOT, 'sample.htaccess');
}

// git の作業ツリーでない場所（配布 zip を展開したディレクトリ）では git status が無いので、null を返す
function sampleStatus() {
    try {
        execFileSync('git', ['rev-parse', '--is-inside-work-tree'], { cwd: ROOT, stdio: 'ignore' });
    } catch (e) {
        return null;
    }
    return execFileSync('git', ['status', '--porcelain', '--', 'sample.htaccess'], { cwd: ROOT }).toString().trim();
}

// DB コンテナは起動直後に接続を受け付けないことがあるため、つながるまで待つ（MySQL 5.7 は最初の初期化に 1 分ほどかかることがある）。
// 初期化のあいだは、終わると止まる一時的なサーバーがソケットだけで応答するので、TCP でつながるかを見る
async function waitForDb(timeoutMs = 120000) {
    const until = Date.now() + timeoutMs;
    for (;;) {
        try {
            execFileSync('docker', [
                'exec', config.dbContainer,
                dbClient(), '-h127.0.0.1', '-uuser', '-ppassword', 'evodb', '-e', 'select 1',
            ], { stdio: 'ignore' });
            return;
        } catch (e) {
            if (Date.now() > until) {
                throw new Error(`DB に接続できない（${config.dbContainer} が起動しているか確かめる）`);
            }
            await sleep(2000);
        }
    }
}

function hasTables() {
    return sql(`show tables like '${config.tablePrefix}system_settings'`) !== '';
}

// 戻り値: true ならインストール済み
function checkInstallState() {
    if (hasTables()) {
        return true;
    }
    if (!fs.existsSync(CONFIG_INC)) {
        return false;
    }
    if (!reinstall) {
        throw new Error(`${CONFIG_INC} があるのに DB が空です。検証用に作られたものなら --reinstall を付けて実行してください（退避してから入れ直します）`);
    }
    const backup = `${CONFIG_INC}.bak-${Date.now()}`;
    fs.renameSync(CONFIG_INC, backup);
    console.log(`${CONFIG_INC}: ${backup} へ退避した`);
    return false;
}

// php evo.php install で入れる。DB の値は app コンテナの環境変数（DB_HOST など）から入る。
// 管理者のパスワードは docker exec -e に名前だけを渡し、値はこのプロセスの環境から渡す（コマンドの行に値を書かない）
function runCliInstaller() {
    try {
        appExec(['test', '-f', 'manager/includes/cli/commands/install.php']);
    } catch (e) {
        throw new Error('この版には php evo.php install が無い。Web のインストーラーで入れるときは --web を付ける');
    }
    const args = [
        'exec', '-w', '/var/www/html', '-e', 'EVO_ADMIN_PASSWORD', config.appContainer,
        'php', 'evo.php', 'install',
        `--admin-user=${config.adminUser}`,
        `--admin-email=${config.adminEmail}`,
        `--table-prefix=${config.tablePrefix}`,
        '--language=ja',
        `--site-url=${config.base}/`,
        '--base-url=/',
    ];
    if (withSample) {
        args.push('--sample-data');
    }
    try {
        const out = execFileSync('docker', args, {
            env: { ...process.env, EVO_ADMIN_PASSWORD: config.adminPassword },
            stdio: ['ignore', 'pipe', 'pipe'],
        }).toString();
        process.stdout.write(out.replace(/^/gm, '  '));
    } catch (e) {
        const out = `${e.stdout || ''}${e.stderr || ''}`.trim();
        throw new Error(`php evo.php install が失敗した（終了コード ${e.status}）:\n${out}`);
    }
    if (!hasTables()) {
        throw new Error('php evo.php install は成功したが、テーブルが作られていない');
    }
    console.log('installer (CLI): 完了');
}

async function runInstaller(browser) {
    appExec(['cp', 'install/install-config.sample.php', 'install/install-config.php']);
    try {
        const page = await newPage(browser);
        page.on('dialog', d => { console.log('  [dialog]', d.message()); d.accept(); });

        // 言語選択
        await page.goto(config.base + '/install/index.php?action=mode');
        await Promise.all([page.waitForNavigation(), page.click('a.next')]);

        // DB 接続。照合順序の選択肢は「接続テスト」を押したときに読み込まれる
        await page.fill('#database_server', 'db');
        await page.fill('#database_user', 'user');
        await page.fill('#database_password', 'password');
        await page.click('#servertest');
        await page.waitForTimeout(2000);
        await page.fill('#dbase', 'evodb');
        await page.fill('#table_prefix', config.tablePrefix);
        if (await page.$('#databasetest')) {
            await page.click('#databasetest');
            await page.waitForTimeout(2000);
        }
        await page.fill('#adminname', config.adminUser);
        await page.fill('#adminemail', config.adminEmail);
        await page.fill('#adminpass', config.adminPassword);
        await page.fill('#adminpassconfirm', config.adminPassword);
        await Promise.all([page.waitForNavigation(), page.click('a.next')]);

        // インストールオプション → 最終確認（ライセンス同意が必須）→ インストール
        for (let i = 0; i < 5; i++) {
            const sample = await page.$('#installdata_field');
            if (sample && withSample && !(await sample.isChecked())) {
                await sample.check();
            }
            const agree = await page.$('#chkagree');
            if (agree && !(await agree.isChecked())) {
                await agree.check();
            }
            const next = await page.$('a.next');
            if (!next || !(await next.isVisible())) {
                break;
            }
            await Promise.all([page.waitForNavigation({ timeout: 120000 }), next.click()]);
        }
        // #533 より前の版では、結果画面の見出し「インストールを実行しました」(install_results) が成否に関係なく出る。
        // 比較用に古い版を入れるときも正しく判定できるよう、成功したときだけ出る文言 (installation_successful) と、
        // テーブルが実際に作られたことで判定する
        const text = (await page.textContent('body')).replace(/\s+/g, ' ');
        if (!/インストールが完了しました|インストールは無事に成功しました|Installation was successful/i.test(text)) {
            throw new Error('インストールが完了しなかった: ' + text.slice(0, 300));
        }
        if (!hasTables()) {
            throw new Error('インストーラーは成功と表示したが、テーブルが作られていない');
        }
        console.log('installer: 完了');
        await page.context().close();
    } finally {
        appExec(['rm', '-f', 'install/install-config.php']);
    }
}

function settingsVersion() {
    return sql(`select setting_value from ${config.tablePrefix}system_settings where setting_name='settings_version'`);
}

async function saveSystemSettings(browser) {
    const page = await login(browser);
    const ctx = page.context();
    try {
        page.on('dialog', d => d.accept());
        await page.goto(config.manager + 'index.php?a=17', { waitUntil: 'domcontentloaded' });
        // 保存ボタン: 1.4 以降は li.primary（画面はダッシュボードに重ねたモーダル）、1.2・1.3 系の画面は #Button1
        await page.waitForSelector('#evoShellModalFooter li.primary a, #Button1 a');
        // 1.4 は画面を移らずに保存するので、保存の POST の応答を待つ。応答待ちとクリックを同時に待つ
        // （クリックが失敗しても、応答待ちの拒否が未処理のまま残らない）
        await Promise.all([
            page.waitForResponse(res => res.request().method() === 'POST' && /index\.php/.test(res.url()), { timeout: 60000 }),
            page.click('#evoShellModalFooter li.primary a, #Button1 a'),
        ]);
        // 保存の完了は DB で確かめる（保存されると settings_version が現在の版になる）
        const until = Date.now() + 30000;
        let version = settingsVersion();
        while ((!version || version === '0') && Date.now() < until) {
            await sleep(500);
            version = settingsVersion();
        }
        console.log('settings_version:', version);
        if (!version || version === '0') {
            throw new Error('システム設定の保存後も settings_version が更新されていない');
        }
        // 保存のあとに画面が自動で移る版があるため、同じページで次へ進むと割り込まれる。
        // 設定画面のページを閉じ、同じログイン状態（コンテキスト）の新しいページでキャッシュを作り直す
        await page.close();
        await refreshCache(await ctx.newPage());
    } finally {
        await ctx.close();
    }
}

function createEditor() {
    const p = config.tablePrefix;
    if (sql(`select count(*) from ${p}manager_users where username='editor'`) !== '0') {
        console.log('editor: 作成済み');
        return;
    }
    sql(`insert into ${p}manager_users (username,password) values ('editor', '${passwordHash(config.adminPassword)}'); `
        + `insert into ${p}user_attributes (internalKey,fullname,role,email) values (LAST_INSERT_ID(),'Editor',3,'editor@example.com');`);
    console.log('editor: 作成した（ロール3 投稿担当者）');
}

// sample.htaccess は名前が変わって作業ツリーに削除差分が残るので、開始時の中身で書き戻す
// （git から戻すと、作業中の未コミットの変更が失われる）
// 開始時に手元の変更があっても失敗しないよう、終わりの git status は開始時と同じかで比べる
function restoreSampleHtaccess(before, statusBefore) {
    if (before === null) {
        console.warn('警告: 開始時に sample.htaccess が無かったため、書き戻さない（git status で削除になっていれば、git restore sample.htaccess で戻す）');
        return;
    }
    if (!fs.existsSync(SAMPLE_HTACCESS)) {
        fs.writeFileSync(SAMPLE_HTACCESS, before);
        console.log('sample.htaccess: 開始時の中身で書き戻した（.htaccess は残す）');
    }
    const status = sampleStatus();
    if (status !== statusBefore) {
        throw new Error(`sample.htaccess の差分が開始時と違う（開始時: '${statusBefore}' / 終了時: '${status}'）`);
    }
}

// 元のエラーがあればそれを投げ、後始末の失敗は見出しを付けて出す。無ければ書き戻し側を優先して投げ、閉じる側は出すだけにする
function settle(mainError, closeError, restoreError) {
    if (mainError) {
        if (restoreError) {
            console.error('書き戻し側のエラー:', restoreError.message);
        }
        if (closeError) {
            console.error('ブラウザを閉じるときのエラー:', closeError.message);
        }
        throw mainError;
    }
    if (restoreError) {
        if (closeError) {
            console.error('ブラウザを閉じるときのエラー:', closeError.message);
        }
        throw restoreError;
    }
    if (closeError) {
        throw closeError;
    }
}

(async () => {
    resolveRoot();
    // インストーラーより前に読む（インストーラーが名前を変える）
    const sampleBefore = fs.existsSync(SAMPLE_HTACCESS) ? fs.readFileSync(SAMPLE_HTACCESS) : null;
    const statusBefore = sampleStatus();
    const browser = await chromium.launch({ headless: true });
    let mainError = null;
    try {
        await waitForDb();
        if (checkInstallState()) {
            if (noSettings) {
                // インストール直後の状態を比べるための指定なので、入れ済みのサイトをそのまま使わない
                throw new Error('--no-settings はインストール済みのサイトでは使えない（DB を空にしてから流す）');
            }
            console.log('installer: インストール済みのため省略');
        } else {
            if (viaWeb) {
                await runInstaller(browser);
            } else {
                runCliInstaller();
            }
        }
        if (noSettings) {
            console.log('settings: --no-settings のため保存しない');
        } else {
            await saveSystemSettings(browser);
            if (withEditor) {
                createEditor();
            }
            const front = await fetch(config.base + '/', { headers: { 'Accept-Language': 'ja' } });
            console.log('front:', front.status);
            console.log(`\n管理画面: ${config.manager}  ${config.adminUser} / ${config.adminPassword}`);
            console.log(`mailpit: ${config.mailpit}/`);
        }
    } catch (e) {
        mainError = e;
    }
    // 後始末の失敗が元のエラーを隠さないよう、ここで受けてから出す
    let closeError = null;
    let restoreError = null;
    try {
        await browser.close();
    } catch (e) {
        closeError = e;
    }
    try {
        restoreSampleHtaccess(sampleBefore, statusBefore);
    } catch (e) {
        restoreError = e;
    }
    settle(mainError, closeError, restoreError);
})().catch(e => {
    console.error('FAIL', e.message);
    process.exit(1);
});
