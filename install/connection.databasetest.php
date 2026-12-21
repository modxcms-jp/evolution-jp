<?php
include '../define-path.php';
define('MODX_API_MODE', true);
define('MODX_SETUP_PATH', MODX_BASE_PATH . 'install/');
include_once(MODX_BASE_PATH . 'manager/includes/document.parser.class.inc.php');
$modx = new DocumentParser;

require_once(MODX_BASE_PATH . 'manager/includes/default.config.php');
require_once(MODX_BASE_PATH . 'install/functions.php');

includeLang(post_choicevar('language', get_langs(), getOption('install_language')));
guardInstallerRequest();

// AJAXリクエストで送信された接続情報を使用
// JavaScriptは 'host', 'uid', 'pwd' という名前で送信している
$database_server = post_textvar('host', '');
$database_user = post_textvar('uid', '');
$database_password = post_textvar('pwd', '');

// POSTデータが送信されていない場合はエラー
if (!$database_server && !post_textvar('dbase')) {
    exit(databaseTestResult(false, 'データベース接続情報を入力してください'));
}

// 接続情報をセッションに保存
sessionv('*database_server', $database_server);
sessionv('*database_user', $database_user);
sessionv('*database_password', $database_password);

// 空の欄は空のまま使い、保存済みの接続情報に戻さない
if (!EvoInstallPreflight::connect((string) $database_server, (string) $database_user, (string) $database_password)) {
    exit(databaseTestResult(false, lang('status_failed')));
}

$db_name = trim(post_textvar('dbase', ''), '`');
$table_prefix = EvoInstallPreflight::normalizePrefix(post_textvar('table_prefix', ''));
$db_collation = trim(post_textvar('database_collation', ''));
$db_charset = EvoSetup::charsetOf($db_collation);

$problem = EvoInstallPreflight::inputProblem($db_name, $db_collation, $table_prefix);
if ($problem !== '') {
    exit(databaseTestResult(false, lang(
        $problem === 'prefix' ? 'status_failed_invalid_table_prefix' : 'status_failed_could_not_create_database'
    )));
}

$state = EvoInstallPreflight::databaseState($db_name, $table_prefix);
if ($state === 'in_use') {
    exit(databaseTestResult(false, lang('status_failed_table_prefix_already_in_use')));
}
if ($state === 'missing' && !EvoInstallPreflight::createDatabase($db_name, $db_charset, $db_collation)) {
    exit(databaseTestResult(false, lang('status_failed_could_not_create_database')));
}

sessionv('*dbase', $db_name);
sessionv('*table_prefix', $table_prefix);
sessionv('*database_collation', $db_collation);
sessionv('*database_charset', $db_charset);

echo databaseTestResult(true, lang($state === 'missing' ? 'status_passed_database_created' : 'status_passed'));

/**
 * DB のテストの結果。接続のテスト（connection.servertest.php）と同じく、見出しと結果を 1 つの枠に入れる。
 * 画面の JS は、id の database_pass で成否を見る
 */
function databaseTestResult($passed, $message)
{
    return sprintf(
        '<div style="background: %s;padding:8px;border-radius:5px;">%s<span id="%s" style="color:%s;">%s</span></div>',
        $passed ? '#e6ffeb' : '#ffe6eb',
        lang('status_checking_database'),
        $passed ? 'database_pass' : 'database_fail',
        $passed ? '#388000' : '#FF0000',
        $message
    );
}
