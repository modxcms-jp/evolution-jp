<?php
/**
 * WebLogin スニペットの処理（snippet.php から読み込まれる）
 *
 * manifest.json の version は、WebLogin の版（1.3.0）。
 */

/* --------------------------------
 * Manager 内では何もしない
 * -------------------------------- */
if (evo()->isBackend()) {
    return '';
}

// 引数の既定値は manifest.json の default が渡す。渡っていなければ、manifest.json に結びつかない行から読んでいる
if (!array_key_exists('expireTime', (array) event()->params)) {
    evo()->logEvent(
        0,
        3,
        '同梱の WebLogin の既定値が渡っていません。manifest_path の無い行から同梱のファイルを読んでいるか、runSnippet() を通さずに呼んでいます。evo()->runSnippet(\'WebLogin\', $params) で呼んでください。',
        'WebLogin'
    );
    return '';
}

$snipPath = base_path() . 'assets/snippets/';

/* --------------------------------
 * 後方互換パラメータ
 * -------------------------------- */
if (isset($loginid)) {
    $loginhomeid = $loginid;
}
if (isset($logoutid)) {
    $logouthomeid = $logoutid;
}
if (isset($template)) {
    $tpl = $template;
}

/* --------------------------------
 * スニペット設定値
 * -------------------------------- */
$defaultLoginHome = config('login_home', evo()->documentIdentifier);

$liHomeId = !empty($loginhomeid)
    ? explode(',', $loginhomeid)
    : [$defaultLoginHome, evo()->documentIdentifier];

$loHomeId   = $logouthomeid ?? evo()->documentIdentifier;
$pwdReqId   = $pwdreqid    ?? 0;
$pwdActId   = $pwdactid    ?? 0;
$loginText  = $logintext;
$logoutText = $logouttext;
$tpl        = $tpl         ?? '';

/* --------------------------------
 * システム状態判定
 * -------------------------------- */
$webLoginMode  = anyv('webloginmode', '');
$isLogOut      = ($webLoginMode === 'lo');
$isPWDActivate = ($webLoginMode === 'actp');

$isPostBack =
    is_post() &&
    (postv('cmdweblogin') !== null || postv('cmdweblogin_x') !== null);

$txtPwdRem     = anyv('txtpwdrem', 0);
$isPWDReminder = $isPostBack && $txtPwdRem === '1';

/* --------------------------------
 * Cookie key
 * -------------------------------- */
$site_id   = $site_id ?? '';
$cookieKey = substr(md5($site_id . 'Web-User'), 0, 15);

/* --------------------------------
 * 共通処理
 * -------------------------------- */
require_once $snipPath . 'weblogin/weblogin.common.inc.php';

/* --------------------------------
 * 状態に応じた処理（1 回の要求で 1 度だけ。1 ページに複数あっても、メールなどを 2 度送らない）
 * -------------------------------- */
if ($isPWDActivate || $isPWDReminder || $isLogOut || $isPostBack) {
    require_once MODX_CORE_PATH . 'log.class.inc.php';
    require_once $snipPath . 'weblogin/weblogin.processor.inc.php';
}

/* --------------------------------
 * 表示処理（呼ぶたびに出力する）
 * -------------------------------- */
include $snipPath . 'weblogin/weblogin.inc.php';

return $output;
