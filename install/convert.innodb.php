<?php
/**
 * 本体の MyISAM の表を 1 表ずつ InnoDB に変換する JSON の入口（アップデーターの変換の段が呼ぶ）
 *
 *   op=convert（POST, table）: 指定した 1 表を変換する。{status: converted|busy|failed|invalid, table, seconds, error, cause, hint}
 *   op=status（GET）: {remaining: [{name, bytes}], converting: 表名|null, table_progress: {percent, unavailable_reason}}
 *
 * 認証の失敗は JSON ではなく HTML で返る（guardInstallerRequest()。未ログインは 200、権限なしは 403）
 */
include '../define-path.php';
define('MODX_API_MODE', true);
define('MODX_SETUP_PATH', MODX_BASE_PATH . 'install/');
include_once(MODX_BASE_PATH . 'manager/includes/document.parser.class.inc.php');
$modx = new DocumentParser;

require_once(MODX_BASE_PATH . 'manager/includes/default.config.php');
require_once(MODX_BASE_PATH . 'install/functions.php');

includeLang(post_choicevar('language', get_langs(), getOption('install_language')));

if (sessionv('database_server')) {
    db()->prop('*dbname', sessionv('dbase'));
    db()->prop('*table_prefix', sessionv('table_prefix', 'modx_'));
    db()->prop('*charset', sessionv('database_charset', 'utf8'));
    db()->connect(
        sessionv('database_server'),
        sessionv('database_user'),
        sessionv('database_password')
    );
}

guardInstallerRequest();

header('Content-Type: application/json; charset=utf-8');

if (!db()->isConnected()) {
    convertInnodbRespond(['status' => 'failed', 'error' => 'Database is not connected.', 'cause' => 'other'], 500);
}

$converter = new EvoInnodbConverter();
$prefix = db()->table_prefix;
$op = is_post() ? post_choicevar('op', ['convert'], '') : get_choicevar('op', ['status'], '');

if ($op === 'convert') {
    convertInnodbConvert($converter, $prefix);
} elseif ($op === 'status') {
    convertInnodbStatus($converter, $prefix);
}
convertInnodbRespond(['status' => 'invalid', 'error' => 'Unknown operation.'], 400);

function convertInnodbConvert(EvoInnodbConverter $converter, $prefix)
{
    $table = post_textvar('table', '');

    // セッションを放す（放さないと、同じセッションの status が変換の終わりまで待たされる）。セッションに書くものは無い
    session_write_close();

    $result = $converter->convertExclusive($prefix, $table, static function ($table) {
        log_install_event('Converting table to InnoDB', ['table' => $table]);
    });

    if ($result['status'] === 'converted') {
        if ($result['already']) {
            convertInnodbRespond(['status' => 'converted', 'table' => $table, 'seconds' => 0, 'already' => true]);
        }
        log_install_event('Converted table to InnoDB', ['table' => $table, 'seconds' => $result['seconds']]);
        convertInnodbRespond(['status' => 'converted', 'table' => $table, 'seconds' => $result['seconds']]);
    }
    if ($result['status'] === 'busy') {
        convertInnodbRespond(['status' => 'busy', 'table' => $table, 'converting' => $result['converting']]);
    }
    if ($result['status'] === 'invalid') {
        convertInnodbRespond(['status' => 'invalid', 'table' => $table, 'error' => $result['error']], 400);
    }

    $hint = lang('innodb_cause_' . $result['cause']);
    log_install_event('Failed to convert table to InnoDB', [
        'table' => $table,
        'seconds' => $result['seconds'],
        'error' => $result['error'],
        'cause' => $result['cause'],
        'hint' => $hint
    ]);
    convertInnodbRespond([
        'status' => 'failed',
        'table' => $table,
        'seconds' => $result['seconds'],
        'error' => $result['error'],
        'cause' => $result['cause'],
        'hint' => $hint
    ]);
}

function convertInnodbStatus(EvoInnodbConverter $converter, $prefix)
{
    $remaining = EvoMigrator::nonInnodbCoreTables($prefix);
    if ($remaining === null) {
        convertInnodbRespond(['status' => 'failed', 'error' => db()->getLastError(), 'cause' => 'other'], 500);
    }

    // 読み取りだけなので、セッションを放して変換のリクエストと並べる
    session_write_close();

    $running = $converter->findRunning($prefix);
    $progress = ['percent' => null, 'unavailable_reason' => ''];
    if ($running) {
        $progress = $converter->tableProgress($running);
        if ($progress['unavailable_reason'] !== '') {
            $progress['unavailable_reason'] = lang('innodb_progress_unavailable_' . $progress['unavailable_reason']);
        }
    }

    convertInnodbRespond([
        'remaining' => $remaining,
        'converting' => $running ? $running['table'] : null,
        'table_progress' => $progress,
    ]);
}

function convertInnodbRespond(array $data, $httpCode = 200)
{
    http_response_code($httpCode);
    // DB のエラーの文に不正な UTF-8 が混ざっても、json_encode が false を返して空の応答にならないようにする
    $flags = JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES;
    if (defined('JSON_INVALID_UTF8_SUBSTITUTE')) {
        $flags |= JSON_INVALID_UTF8_SUBSTITUTE;
    }
    echo json_encode($data, $flags);
    exit;
}
