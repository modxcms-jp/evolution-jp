<?php
// アップデーターの変換の段。InnoDB でない本体の表を、画面の JS が 1 表ずつ convert.innodb.php に送って変換する
require_once MODX_SETUP_PATH . 'convert2innodb.php';

$converter = new convert2innodb();
$tables = sessionv('is_upgradeable') ? $converter->getTablesToConvert((string) db()->table_prefix) : [];

$convertPh = ph();
$convertPh['title'] = lang('convert_title');
$convertPh['intro'] = lang('convert_intro');
$convertPh['done_heading'] = lang('convert_done_heading');
$convertPh['remaining_heading'] = lang('convert_remaining_heading');
$convertPh['failed_title'] = lang('convert_failed_title');
$convertPh['failed_table'] = lang('convert_failed_table');
$convertPh['failed_error'] = lang('convert_failed_error');
$convertPh['retry'] = lang('convert_retry');
$convertPh['login_link'] = lang('convert_login_link');
$convertPh['manager_url'] = MODX_MANAGER_URL;
$convertPh['data'] = js_value([
    'tables' => $tables ?: [],
    'unreadable' => $tables === null,
    'labels' => [
        'current' => lang('convert_current'),
        'tableProgress' => lang('convert_table_progress'),
        'waitingBusy' => lang('convert_waiting_busy'),
        'waitingResponse' => lang('convert_waiting_response'),
        'finished' => lang('convert_finished'),
        'unexpected' => lang('convert_failed_unexpected'),
        'authLogin' => lang('convert_auth_login'),
        'authForbidden' => lang('convert_auth_forbidden'),
        'seconds' => lang('convert_seconds'),
    ],
]);

echo evo()->parseText(
    file_get_contents(MODX_SETUP_PATH . 'tpl/convert.tpl'),
    $convertPh
);
