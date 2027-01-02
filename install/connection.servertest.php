<?php
include '../define-path.php';
define('MODX_API_MODE', true);
define('MODX_SETUP_PATH', MODX_BASE_PATH . 'install/');
include_once MODX_BASE_PATH . 'manager/includes/document.parser.class.inc.php';
$modx = new DocumentParser;
require_once MODX_BASE_PATH . 'install/functions.php';
$_lang = includeLang(sessionv('install_language', 'en'));
guardInstallerRequest();

// POSTデータを取得
$host = post_textvar('host', '');
$username = post_textvar('uid', '');
$password = post_textvar('pwd', '');

// POSTデータが送信されていない場合はエラー
if (!$host) {
    exit(sprintf(
        '<div style="background: #ffe6eb;padding:8px;border-radius:5px;"><span style="color:#FF0000;">%s</span></div>',
        lang('status_enter_host')
    ));
}

// 空の欄は空のまま使い、保存済みの接続情報に戻さない
$connected = EvoInstallPreflight::connect((string) $host, (string) $username, (string) $password);

// connect() の戻り値をチェック（isConnected() ではなく）
if (!$connected) {
    exit(sprintf(
        '<div style="background: #ffe6eb;padding:8px;border-radius:5px;"><span id="server_fail" style="color:#FF0000;">%s (host: %s, user: %s)</span></div>',
        lang('status_failed'),
        htmlspecialchars($host),
        htmlspecialchars($username)
    ));
}
$output = sprintf(
    '<span id="server_pass" style="color:#388000;">%s</span>',
    lang('status_passed_server')
);
sessionv('*database_server', db()->hostname);
sessionv('*database_user', db()->username);
sessionv('*database_password', db()->password);

echo sprintf(
    '<div style="background: #e6ffeb;padding:8px;border-radius:5px;">%s</div>',
    lang('status_connecting') . $output
);

?>
<script>
(function() {
    const collations = <?= js_value(EvoInstallPreflight::installableCollations()) ?>;
    const sel = document.getElementById('collation');

    for (const value of collations) {
        const opt = document.createElement('option');
        opt.value = value;
        opt.text = value;
        opt.selected = (value === 'utf8mb4_general_ci');
        sel.appendChild(opt);
    }
})();
</script>
