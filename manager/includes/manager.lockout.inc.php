<?php
if (!defined('IN_MANAGER_MODE') || IN_MANAGER_MODE != 'true') {
    exit();
}

if ((int) manager()->action === 8 || !sessionv('mgrValidated')) {
    return;
}

set_manager_style_placeholders();

$theme = evo()->config('manager_theme');

evo()->toPlaceholders(
    [
        'modx_charset' => $modx_manager_charset,
        'lang_attribute' => hsc(lang('lang_attribute', 'en')),
        'theme' => $theme,
        'theme_stylesheets' => manager_theme_stylesheets(),
        'page_title' => hsc(manager_title()),
        'site_name' => hsc(evo()->config('site_name')),
        'logo_slogan' => lang('logo_slogan'),
        'manager_lockout_message' => lang('manager_lockout_message'),
        'home' => lang('home'),
        'logout' => lang('logout'),
        'logouturl' => './index.php?a=8',
        'csrf_token' => hsc(getCurrentCsrfToken()),
        'manager_theme_url' => sprintf('%smedia/style/%s/', MODX_MANAGER_ASSET_URL, evo()->config('manager_theme')),
        'year' => date('Y')
    ]
);

if (evo()->config('manager_login_startup')) {
    evo()->setPlaceholder('homeurl', hsc(evo()->makeUrl(evo()->config('manager_login_startup'))));
} else {
    evo()->setPlaceholder('homeurl', hsc(evo()->makeUrl(evo()->config('site_start'))));
}

// merge placeholders
echo preg_replace(
    '@\[\+(.*?)\+]@',
    '',
    evo()->mergePlaceholderContent(tpl_content())
);
exit;

function tpl_content()
{
    if (evo()->config('manager_lockout_tpl')) {
        $target = evo()->config('manager_lockout_tpl');
    } else {
        $target = MODX_MANAGER_PATH . 'media/style/common/manager.lockout.tpl';
    }

    if (strpos($target, '@') === 0) {
        if (strpos($target, '@CHUNK') === 0) {
            return evo()->getChunk(trim(substr($target, 7)));
        }

        if (strpos($target, '@FILE') === 0) {
            $file_path = lockout_tpl_path(trim(substr($target, 6)));
            if ($file_path !== false) {
                return file_get_contents($file_path);
            }
            // 読めない指定は、既定のテンプレートに戻す
            return file_get_contents(MODX_MANAGER_PATH . 'media/style/common/manager.lockout.tpl');
        }
        exit('error');
    }

    $chunk = evo()->getChunk($target);
    if ($chunk) {
        return $chunk;
    }

    if (is_file(MODX_BASE_PATH . $target)) {
        return file_get_contents(MODX_BASE_PATH . $target);
    }

    $style_path = MODX_MANAGER_PATH . sprintf('media/style/%s/', evo()->config('manager_theme'));
    if (is_file($style_path . 'manager.lockout.tpl')) {
        return file_get_contents($style_path . 'manager.lockout.tpl');
    }

    // ClipperCMS compatible
    if (is_file($style_path . 'html/manager.lockout.html')) {
        return file_get_contents($style_path . 'html/manager.lockout.html');
    }

    return file_get_contents(MODX_MANAGER_PATH . 'media/style/common/manager.lockout.tpl');
}

function lockout_tpl_path($path)
{
    if (strpos((string) $path, "\0") !== false) {
        return false;
    }

    $real = realpath(str_replace('\\', '/', $path));
    $base = realpath(MODX_BASE_PATH);
    if ($real === false || $base === false || !is_file($real)) {
        return false;
    }

    $real = str_replace('\\', '/', $real);
    $base = rtrim(str_replace('\\', '/', $base), '/') . '/';
    if (strpos($real, $base) !== 0) {
        return false;
    }

    if (strtolower(pathinfo($real, PATHINFO_EXTENSION)) === 'php') {
        return false;
    }

    // . で始まる区切りとバックアップの置き場所は、バインドと同じ判定で拒む（管理画面の下は許す）
    if (!evo() || evo()->isBindDeniedPath($real)) {
        return false;
    }

    return $real;
}
