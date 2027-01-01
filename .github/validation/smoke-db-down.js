// DB に接続できないときの応答のスモーク（#2687）。smoke.js から呼ばれる。これだけを流すとき:
//   node .github/validation/smoke-db-down.js
// 設定ファイルを、末尾に違うパスワードを足したものに差し替えて接続を失敗させ、終わったら元に戻す（ファイルは読み取り専用なので、書き換えずに名前を変える）
const { config, appExec, waitForCodeReload } = require('./lib');

const FILE = 'manager/includes/config.inc.php';
const ORIGINAL = `${FILE}.smoke.php`;
const URLS = [`${config.base}/`, config.manager, `${config.base}/api/v1/documents`];

async function checkDbDown(check) {
    const seen = [];
    appExec(['mv', FILE, ORIGINAL]);
    try {
        appExec(['sh', '-c', `{ cat ${ORIGINAL}; printf '\\n$database_password = "smoke-wrong";\\n'; } > ${FILE}`]);
        await waitForCodeReload();
        for (const url of URLS) {
            const res = await fetch(url, { headers: { 'Accept-Language': 'ja' } });
            seen.push({ url, status: res.status, body: (await res.text()).slice(0, 80) });
        }
    } finally {
        appExec(['mv', '-f', ORIGINAL, FILE]);
        await waitForCodeReload();
    }
    check('DB に接続できないとき: 公開側・管理画面・API は 503 で止まる',
        seen.every(({ status, body }) => status === 503 && body.startsWith('Cannot access db')), JSON.stringify(seen));
}

module.exports = { checkDbDown };

if (require.main === module) {
    let failed = 0;
    checkDbDown((name, ok, detail = '') => {
        failed += ok ? 0 : 1;
        console.log(`${ok ? 'PASS' : 'FAIL'} ${name}${ok ? '' : ` (${detail})`}`);
    }).then(() => process.exit(failed ? 1 : 0), e => {
        console.error('FAIL', e.message);
        process.exit(1);
    });
}
