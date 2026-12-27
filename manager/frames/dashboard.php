<?php
// 利用者が自分のダッシュボードに出すカードを選ぶ（ManagerDashboard の「表示する項目」とカードの × が送る）。
// POST: cards[]（選べるカードの名前）・shown[]（そのうち出すもの）。cards[] に無いカードの選択は変えない。
// CSRF は csrfProtectedActions() で確かめ済み
if (empty($modx) || !evo()->isLoggedin()) {
    exit;
}

require_once MODX_CORE_PATH . 'controls/dashboard.class.php';

$names = static function (string $key): array {
    return array_filter((array)postv($key, []), 'is_string');
};
$hidden = ManagerDashboard::parseNames((string)config(ManagerDashboard::HIDDEN_SETTING, ''));
$hidden = array_merge(array_diff($hidden, $names('cards')), array_diff($names('cards'), $names('shown')));
$value = implode(',', ManagerDashboard::parseNames(implode(',', $hidden)));
if (!save_own_setting(ManagerDashboard::HIDDEN_SETTING, $value === '' ? null : $value)) {
    evo()->webAlertAndQuit(lang('dashboard_options_failed'), 'index.php?a=2');
}
header('Location: index.php?a=2');
