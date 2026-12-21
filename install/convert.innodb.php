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
    $tables = EvoMigrator::nonInnodbCoreTables($prefix);
    if ($tables === null) {
        convertInnodbRespond(['status' => 'failed', 'table' => $table, 'error' => db()->getLastError(), 'cause' => 'other'], 500);
    }

    $names = array_column($tables, 'name');
    if (!in_array($table, $names, true)) {
        // 本体の表で、もう InnoDB なら、時間切れのあとのやり直しなので変換済みとして返す
        if ($converter->isCoreTable($prefix, $table)) {
            convertInnodbRespond(['status' => 'converted', 'table' => $table, 'seconds' => 0, 'already' => true]);
        }
        convertInnodbRespond(['status' => 'invalid', 'table' => $table, 'error' => 'Not a core table.'], 400);
    }

    ignore_user_abort(true);
    @set_time_limit(0);

    // 変換を 1 本に限る。取れなければ、ほかの変換が動いている
    $lockName = db()->escape(EvoInnodbConverter::lockName());
    // 1 = 取れた / 0 = ほかが持っている / NULL・問い合わせの失敗 = 判定できない（busy にせず失敗として返す）
    $locked = db()->query("SELECT GET_LOCK('{$lockName}', 0)", false);
    $got = $locked ? db()->getValue($locked) : null;
    if ($got === null || $got === false) {
        convertInnodbRespond([
            'status' => 'failed',
            'table' => $table,
            'error' => db()->getLastError() ?: 'GET_LOCK returned NULL.',
            'cause' => 'other',
            'hint' => lang('innodb_cause_other'),
        ]);
    }
    if ((int) $got !== 1) {
        $running = $converter->findRunning($prefix);
        convertInnodbRespond(['status' => 'busy', 'table' => $table, 'converting' => $running ? $running['table'] : null]);
    }

    // ロックを待つあいだに、ほかの変換が済ませていることがある
    $current = EvoMigrator::nonInnodbCoreTables($prefix);
    if ($current !== null && !in_array($table, array_column($current, 'name'), true)) {
        db()->query("SELECT RELEASE_LOCK('{$lockName}')", false);
        convertInnodbRespond(['status' => 'converted', 'table' => $table, 'seconds' => 0, 'already' => true]);
    }

    // セッションを放す（放さないと、同じセッションの status が変換の終わりまで待たされる）
    session_write_close();

    log_install_event('Converting table to InnoDB', ['table' => $table]);
    $result = $converter->convertTable($table);
    db()->query("SELECT RELEASE_LOCK('{$lockName}')", false);

    if ($result['ok']) {
        log_install_event('Converted table to InnoDB', ['table' => $table, 'seconds' => $result['seconds']]);
        convertInnodbRespond(['status' => 'converted', 'table' => $table, 'seconds' => $result['seconds']]);
    }

    log_install_event('Failed to convert table to InnoDB', [
        'table' => $table,
        'seconds' => $result['seconds'],
        'error' => $result['error'],
        'cause' => $result['cause'],
        'hint' => lang('innodb_cause_' . $result['cause'])
    ]);
    convertInnodbRespond([
        'status' => 'failed',
        'table' => $table,
        'seconds' => $result['seconds'],
        'error' => $result['error'],
        'cause' => $result['cause'],
        'hint' => lang('innodb_cause_' . $result['cause'])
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
