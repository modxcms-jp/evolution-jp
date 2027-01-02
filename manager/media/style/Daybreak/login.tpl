<!DOCTYPE html>
<html lang="[+lang_attribute+]">
<head>
    <meta charset="[+modx_charset+]">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <meta name="robots" content="noindex, nofollow">
    <title>[+login_title+]</title>
    [+theme_stylesheets+]
    <style>
        body { display: grid; place-content: center; min-height: 100vh; font-size: 14px; }
        #mx_loginbox { width: min(400px, calc(100vw - 32px)); background: var(--color-surface); }
        #mx_loginbox .d-card-body { gap: 12px; }
        #mx_loginbox label { display: block; }
        #mx_loginbox h1 { margin: 0; padding: 0; border: 0; background: none; }
        #mx_loginbox :is(.text, .login, #FMP-email) { width: 100%; }
        .password-wrapper { position: relative; }
        .password-wrapper .text { padding-right: 36px; }
        .toggle-password { position: absolute; top: 0; right: 4px; height: 100%; margin: 0; border: 0; background: none; color: inherit; }
        .toggle-password svg { display: block; width: 18px; height: 18px; }
        .toggle-password[aria-pressed="true"] .icon-hidden,
        .toggle-password[aria-pressed="false"] .icon-visible { display: none; }
        .loginLicense { margin-top: 16px; color: var(--color-text-muted); font-size: 12px; text-align: center; }
    </style>
    <script src="[+manager_asset_url+]media/script/evo-dialog.js?[+evo_dialog_js_ver+]"></script>
    <script src="[+manager_asset_url+]media/script/login.js?[+login_js_ver+]" data-error-message="[+login_request_failed+]"></script>
</head>
<body id="login">
<div id="mx_loginbox" class="d-card d-card-border">
    <form method="post" name="loginfrm" id="loginfrm" class="d-card-body" action="processors/login.processor.php">
        <input type="hidden" name="return" value="[+login_return+]">
        [+OnManagerLoginFormPrerender+]
        <h1 class="d-card-title"><a href="../">[+site_name+]</a></h1>
        <p class="loginMessage">[+login_message+]</p>
        <label for="username">[+username+]</label>
        <input type="text" class="text d-input" name="username" id="username" tabindex="1" value="[+uid+]" autocomplete="username">
        <label for="password">[+password+]</label>
        <div class="password-wrapper">
            <input type="password" class="text d-input" name="password" id="password" tabindex="2" value="" autocomplete="current-password">
            <button type="button" class="toggle-password" tabindex="2" aria-controls="password" aria-pressed="false" aria-label="[+show_password+]" title="[+show_password+]">[+password_toggle_icons+]</button>
        </div>
        [+login_captcha_message+]
        [+captcha_image+]
        [+captcha_input+]
        <label for="rememberme"><input type="checkbox" id="rememberme" name="rememberme" tabindex="4" value="1" class="d-checkbox d-checkbox-sm" [+remember_me+]> [+remember_username+]</label>
        <input type="submit" class="login d-btn d-btn-primary" id="submitButton" value="[+login_button+]">
        [+OnManagerLoginFormRender+]
    </form>
</div>
<p class="loginLicense">
    &copy; 2005-[[$_SERVER['REQUEST_TIME']:date(Y)]] by the <a href="http://modx.com/" target="_blank">MODX</a>.
    <strong>MODX</strong>&trade; is licensed under the GPL.
</p>
</body>
</html>
