<?php
// 利用者が自分の管理画面のテーマを選ぶ（ヘッダーのユーザーのメニュー。user-theme.js が送る）。
// POST: theme（テーマの名前）。{ok} の JSON で返す。CSRF は csrfProtectedActions()、権限は ManagerAPI::ROUTE_OPERATIONS で確かめ済み
if (empty($modx) || !evo()->isLoggedin()) {
    exit;
}

require_once MODX_CORE_PATH . 'settings_form.class.inc.php';

$theme = post_strvar('theme');
$ok = EvoSettingsForm::isTheme($theme);
if ($ok) {
    // サイトの設定と同じなら個人の設定を持たず、サイトの設定に従う（プロフィールの保存 saveUserSettings() と同じ）
    $ok = save_own_setting('manager_theme', $theme === (string)evo()->systemConfig('manager_theme') ? null : $theme);
}
header('Content-Type: application/json; charset=UTF-8');
echo js_value(['ok' => $ok]);
