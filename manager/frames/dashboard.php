<?php
// 利用者が自分のダッシュボードに出すカードを選ぶ（ManagerDashboard の「表示設定」とカードの × が送る）。
// POST: cards[]（選べるカードの名前）・shown[]（そのうち出すもの）。cards[] に無いカードの選択は変えない。
//
// 新しいバージョンの知らせの × は、update_tag（閉じる知らせのタグ）を送る。
// CSRF は csrfProtectedActions() で確かめ済み
if (empty($modx) || !evo()->isLoggedin()) {
    exit;
}

require_once MODX_CORE_PATH . 'controls/dashboard.class.php';

if (postv('update_tag') !== null) {
    if (!evo()->hasPermission('settings')) {
        evo()->webAlertAndQuit(lang('error_no_privileges'), 'index.php?a=2');
    }
    require_once MODX_CORE_PATH . 'migrator.class.inc.php';
    require_once MODX_CORE_PATH . 'update_check.class.inc.php';
    $closed = (new EvoUpdateCheck())->close(
        post_strvar('update_tag'),
        (string)config(EvoUpdateCheck::CLOSED_SETTING, ''),
        EvoMigrator::codeVersion()
    );
    if (!save_own_setting(EvoUpdateCheck::CLOSED_SETTING, $closed === '' ? null : $closed)) {
        evo()->webAlertAndQuit(lang('dashboard_update_close_failed'), 'index.php?a=2');
    }
    header('Location: index.php?a=2');
    return;
}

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
