<?php
if (!defined('IN_MANAGER_MODE') || IN_MANAGER_MODE != 'true') {
    exit();
}

if (!serverv('HTTP_ACCEPT_LANGUAGE')) {
    header('HTTP/1.0 404 Not Found');
    exit;
}

if (sessionv('mgrValidated') && sessionv('usertype') !== 'manager') {
    @session_destroy();
}

// ログイン画面は、開こうとした画面の URL のままで出る。ログイン後にその画面へ戻れるよう、
// 画面のクエリをログインフォームに持たせる（行き先は login.processor.functions.php の loginRedirectUri()）。
// POST と状態を変える操作は、開き直しても同じ画面にならないので持たせない
$loginReturn = '';
if (is_get() && getv('a') && !isCsrfProtectedAction(manager()->action)) {
    $loginReturn = serverv('QUERY_STRING', '');
}
// 言語は manager/index.php の loadLexicon() で読み込み済み

$theme_path = MODX_MANAGER_PATH . sprintf('media/style/%s/', evo()->config('manager_theme'));
if (is_file($theme_path)) {
    include_once($theme_path);
}

set_manager_style_placeholders();

evo()->setPlaceholder('modx_charset', $modx_manager_charset);
evo()->setPlaceholder('lang_attribute', hsc(lang('lang_attribute', 'en')));
evo()->setPlaceholder('theme', evo()->config('manager_theme'));
evo()->setPlaceholder('manager_theme', evo()->config('manager_theme'));
evo()->setPlaceholder('manager_theme_url',
    sprintf(
        '%smedia/style/%s/',
        MODX_MANAGER_ASSET_URL,
        evo()->config('manager_theme')
    )
);

evo()->setPlaceholder('theme_stylesheets', manager_theme_stylesheets());
evo()->setPlaceholder('evo_dialog_js_ver', asset_version(MODX_MANAGER_PATH . 'media/script/evo-dialog.js'));
evo()->setPlaceholder('login_js_ver', asset_version(MODX_MANAGER_PATH . 'media/script/login.js'));

global $tpl;

if (manager_login_guard_active()) {
    $modx->safeMode = 1;
    evo()->addLog(lang('logtitle_login_disp_warning'), lang('logmsg_login_disp_warning'), 2);
    $tpl = file_get_contents(MODX_MANAGER_PATH . 'media/style/common/login.tpl');
} else {
    touch($touch_path);
}

// invoke OnManagerLoginFormPrerender event
$modx->event->vars = [];
$modx->event->vars['tpl'] = &$tpl;
$evtOut = evo()->invokeEvent('OnManagerLoginFormPrerender');
$modx->event->vars = [];
$html = is_array($evtOut) ? implode('', $evtOut) : '';
evo()->setPlaceholder('OnManagerLoginFormPrerender', $html);

evo()->setPlaceholder('site_name', hsc(evo()->config('site_name')));
evo()->setPlaceholder('login_title', hsc(manager_title(lang('login_screen_title'))));
evo()->setPlaceholder('logo_slogan', lang("logo_slogan"));
evo()->setPlaceholder('year', date('Y'));

// インストール・アップデートの作業中の案内。
// login_message は案内に続けて操作の説明を出す。login_notice は案内だけを出す（操作の説明を出さないテーマ用）
$installState = installGoingOn();
$loginNotice = $installState
    ? sprintf('<span class="fail">%s</span>', lang($installState === 1 ? 'login_cancelled_install_in_progress' : 'login_cancelled_site_was_updated'))
    : '';
evo()->setPlaceholder('login_message', ($loginNotice === '' ? '' : $loginNotice . '<br>') . lang('login_message'));
evo()->setPlaceholder('login_notice', $loginNotice === '' ? '' : sprintf('<p class="loginNotice">%s</p>', $loginNotice));

if (evo()->config('use_captcha') == 1) {
    evo()->setPlaceholder(
        'login_captcha_message',
        sprintf(
            '<p class="loginCaptchaMessage">%s</p>',
            lang("login_captcha_message")
        )
    );
    $captcha_image = sprintf(
        '<img id="captcha_image" class="loginCaptcha" src="../index.php?get=captcha" alt="%s" />',
        lang("captcha_code")
    );
    $captcha_image = sprintf(
        '<a href="%s" class="loginCaptchaLink">%s</a>',
        MODX_MANAGER_URL,
        $captcha_image
    );
    evo()->setPlaceholder('captcha_image', "<div>" . $captcha_image . "</div>");
    evo()->setPlaceholder(
        'captcha_input',
        sprintf(
            '<label for="captcha_code">%s</label><input type="text" class="text" id="captcha_code" name="captcha_code" tabindex="3" value="" autocomplete="off" style="margin-bottom:8px;" />',
            lang("captcha_code")
        )
    );
}

// login info
evo()->setPlaceholder(
    'uid',
    preg_replace(
        '/[^a-zA-Z0-9\-_@.]*/',
        '',
        to_strvar(cookiev('modx_remember_manager'))
    )
);
evo()->setPlaceholder('username', lang("username"));
evo()->setPlaceholder('password', lang("password"));
evo()->setPlaceholder('show_password', lang('show_password'));
// 目のアイコン（伏せ字・表示）。ユーザーの編集画面のパスワードの欄と同じもの
evo()->setPlaceholder('password_toggle_icons', file_get_contents(MODX_MANAGER_PATH . 'media/style/common/password_toggle_icons.tpl'));

// remember me
evo()->setPlaceholder(
    'remember_me',
    cookiev('modx_remember_manager') ? 'checked="checked"' : ''
);
require_once MODX_CORE_PATH . 'remember_login.class.inc.php';
evo()->setPlaceholder(
    'remember_username',
    EvoRememberLogin::enabled() ? lang('remember_login') : lang('remember_username')
);
evo()->setPlaceholder('login_button', lang("login_button"));
// login.js が、ログインの処理が失敗したとき（500 など）に出す文。<script> の data- 属性に入れる
evo()->setPlaceholder('login_request_failed', hsc(lang('login_request_failed')));
// ログイン画面は下の parseDocumentSource() で解析し直すため、hsc_for_tpl() で出す
evo()->setPlaceholder(
    'login_return',
    hsc_for_tpl($loginReturn)
);

$loginTplOutput = loadLoginTpl($tpl);
$evtOut = evo()->invokeEvent('OnManagerLoginFormRender');
evo()->setPlaceholder(
    'OnManagerLoginFormRender',
    is_array($evtOut)
    ? sprintf(
        '<div id="onManagerLoginFormRender">%s</div>',
        implode('', $evtOut)
    )
    : ''
);

$loginTplOutput = evo()->parseDocumentSource($loginTplOutput);
clearstatcache(true, $touch_path);
if (is_file($touch_path) && $loginTplOutput) {
    @unlink($touch_path);
}

// little tweak for newer parsers
$regx = strpos($loginTplOutput, '[[+') !== false ? '~\[\[\+(.*?)\]\]~' : '~\[\+(.*?)\+\]~';
echo preg_replace($regx, '', $loginTplOutput); //cleanup
