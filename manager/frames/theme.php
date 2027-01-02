<?php
// 利用者が自分の管理画面のテーマと配色を選ぶ（ヘッダーのユーザーのメニュー。user-theme.js が送る）。
// POST: theme（テーマの名前）か color_scheme（manager_color_schemes() の値）のどちらか。{ok} の JSON で返す。CSRF は csrfProtectedActions()、権限は ManagerAPI::ROUTE_OPERATIONS で確かめ済み
if (empty($modx) || !evo()->isLoggedin()) {
    exit;
}

require_once MODX_CORE_PATH . 'settings_form.class.inc.php';

$scheme = post_strvar('color_scheme');
if ($scheme !== '') {
    [$name, $value, $ok] = ['manager_color_scheme', $scheme, isset(manager_color_schemes()[$scheme])];
} else {
    $theme = post_strvar('theme');
    [$name, $value, $ok] = ['manager_theme', $theme, EvoSettingsForm::isTheme($theme)];
}
if ($ok) {
    // サイトの設定と同じなら個人の設定を持たず、サイトの設定に従う（プロフィールの保存 saveUserSettings() と同じ）
    $ok = save_own_setting($name, $value === (string)evo()->systemConfig($name) ? null : $value);
}
header('Content-Type: application/json; charset=UTF-8');
echo js_value(['ok' => $ok]);
