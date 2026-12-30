<?php
/**
 * 新しいバージョンの確認の JSON の窓口（a=310）。POST のみ。ダッシュボードが、表示のあとに呼ぶ（media/script/update-check.js）。
 *
 * 応答: {"state":"checked|fresh|busy|failed|off|invalid","html":"知らせのカード（出すものが無ければ空）"}
 * 失敗の理由は画面に出さず、EvoUpdateCheck がシステムログに残す。
 * 確かめた時刻はセッションにも残す（記録を書けないサイトで、開くたびに呼ばれないようにする）
 */
if (!isset($modx) || !evo()->isLoggedin()) {
    exit;
}

if (!is_post()) {
    http_response_code(405);
    exit;
}
if (!evo()->hasPermission('settings')) {
    http_response_code(403);
    exit;
}

require_once MODX_CORE_PATH . 'controls/dashboard_cards.class.php';

sessionv('*update_checked_at', request_time());
// 通信している間、同じ利用者のほかの画面の要求を待たせない
session_write_close();
$result = (new EvoUpdateCheck())->run(request_time());

$dashboard = new ManagerDashboard();
ManagerDashboardCards::register($dashboard, '');

header('Content-Type: application/json; charset=UTF-8');
echo json_encode([
    'state' => $result['state'],
    'html' => $dashboard->mergeInto('[+dashboard.update+]'),
]);
