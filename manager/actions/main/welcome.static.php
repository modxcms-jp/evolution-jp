<?php
if (!isset($modx) || !evo()->isLoggedin()) {
    exit;
}

set_manager_style_placeholders();

unset($_SESSION['itemname']); // clear this, because it's only set for logging purposes

$settings_version = db()->getValue(
    'setting_value',
    evo()->getFullTableName('system_settings'),
    'setting_name="settings_version"'
);
// open=<画面の名前> は、ダッシュボードの上にその画面のモーダルを開く指定（画面の URL を直接開いたとき）。開けるのはシステム設定だけ
$openSettings = get_choicevar('open', ['settings'], '') === 'settings' && evo()->hasPermission('settings');
// settings_version は「システム設定を保存した版、またはアップデーターで上げた版」。'0' か空は、一度も保存していない新規インストール
if (!$openSettings && evo()->hasPermission('settings') && in_array((string) $settings_version, ['', '0'], true)) {
    // seems to be a new install - send the user to the configuration page
    echo '<script>document.location.href="index.php?a=2&open=settings";</script>';
    exit;
}
if ($openSettings) {
    $modx->regClientScript(
        '<script>Evo.ready(function () { EvoShell.navigate('
        . js_literal('index.php?a=' . ManagerAPI::MODAL_SCREENS['settings']) . '); });</script>'
    );
}

$modx->regClientScript(
    '<script src="' . hsc(manager_asset('media/script/config-check.js')) . '"></script>'
);

// set placeholders
$modx->setPlaceholder('theme', config('manager_theme') ?: '');
$modx->setPlaceholder('home', lang("home"));
$modx->setPlaceholder('logo_slogan', lang("logo_slogan"));
$modx->setPlaceholder('site_name', hsc(config('site_name')));
$modx->setPlaceholder('welcome_title', lang('welcome_title'));
$modx->setPlaceholder('site', lang('site'));
$modx->setPlaceholder('info', lang('info'));

// setup icons
if (manager()->canCreateDocumentUnder(0)) {
    $src = get_icon(lang('new_resource'), 4, style('icons_newdoc_large'), lang('new_resource'));
    $modx->setPlaceholder('NewDocIcon', $src);
}
if (evo()->hasPermission('view_document')) {
    $src = get_icon(
        lang('view_child_resources_in_container'),
        120,
        style('icons_resources_large'),
        lang('view_child_resources_in_container')
    );
    $modx->setPlaceholder('iconResources', $src);
}
if (manager()->can('user.edit')) {
    $src = get_icon(lang('security'), 75, style('icons_security_large'), lang('manager_users'));
    $modx->setPlaceholder('SecurityIcon', $src);
}
if (manager()->can('webuser.edit')) {
    $src = get_icon(lang('web_users'), 99, style('icons_webusers_large'), lang('web_users'));
    $modx->setPlaceholder('WebUserIcon', $src);
}
if (manager()->canManageElement('module')) {
    $src = get_icon(lang('modules'), 106, style('icons_modules_large'), lang('manage_modules'));
    $modx->setPlaceholder('ModulesIcon', $src);
}
// 開ける一覧の画面（種類ごとの一覧とエレメント一覧）のアイコンを並べる
require_once MODX_CORE_PATH . 'element_list.class.inc.php';
$src = '';
foreach (EvoElementList::entrances() as $entrance) {
    $src .= get_icon(
        hsc($entrance['title']),
        hsc($entrance['url']),
        hsc($entrance['icon']),
        hsc($entrance['title'])
    );
}
if ($src !== '') {
    $modx->setPlaceholder('ResourcesIcon', $src);
}
if (evo()->hasPermission('bk_manager')) {
    $src = get_icon(lang('backup'), 93, style('icons_backup_large'), lang('backup_restore'));
    $modx->setPlaceholder('BackupIcon', $src);
}
if (evo()->hasPermission('help')) {
    $src = get_icon(lang('help'), 9, style('icons_help_large'), lang('help'));
    $modx->setPlaceholder('HelpIcon', $src);
}


if (evo()->hasPermission('file_manager')) {
    $src = get_icon(lang('file_manager'), 31, style('icons_files_large'), lang('file_manager'));
    $modx->setPlaceholder('FileManagerIcon', $src);
}
if (manager()->can('user.edit')) {
    $src = get_icon(lang('security'), 75, style('icons_security_large'), lang('manager_users'));
    $modx->setPlaceholder('UserManagerIcon', $src);
}
if (manager()->can('webuser.edit')) {
    $src = get_icon(lang('web_users'), 99, style('icons_webusers_large'), lang('web_users'));
    $modx->setPlaceholder('WebUserManagerIcon', $src);
}
if (evo()->hasPermission('view_eventlog')) {
    $src = get_icon(lang('eventlog'), 114, style('icons_log_large'), lang('eventlog'));
    $modx->setPlaceholder('EventLogIcon', $src);
}
if (evo()->hasPermission('logs')) {
    $src = get_icon(lang('system_info'), 53, style('icons_sysinfo_large'), lang('system_info'));
    $modx->setPlaceholder('SysInfoIcon', $src);
}
if (manager()->canOpenRoute(71)) {
    $src = get_icon(lang('search_resource'), 71, style('icons_search_large'), lang('search_resource'));
    $modx->setPlaceholder('SearchIcon', $src);
}

if (evo()->hasPermission('settings')) {
    $src = get_icon(lang('system_settings'), 17, style('icons_settings_large'), lang('system_settings'));
    $modx->setPlaceholder('SettingsIcon', $src);
}

// setup modules
$modulemenu = [];
// 実行してよいモジュールだけ（判定は ManagerAPI::canExecuteModule()。実行の処理と同じ）
foreach (manager()->getExecutableModules() as $content) {
    if (empty($content['icon'])) {
        $content['icon'] = style('icons_modules');
    }
    $action = 'index.php?a=112&amp;id=' . (int)$content['id'];
    $modulemenu[] = get_icon(hsc($content['name']), $action, hsc(manager_stored_asset_url($content['icon'])), hsc($content['name']));
}
$modules = '';
if (0 < count($modulemenu)) {
    $modules = implode("\n", $modulemenu);
}
$modx->setPlaceholder('Modules', $modules);

// do some config checks
if (
    (config('warning_visibility') == 0 && manager()->isAdmin())
    || (config('warning_visibility') == 2 && evo()->hasPermission('save_role') == 1)
    || config('warning_visibility') == 1
) {
    require_once MODX_CORE_PATH . 'config_check.inc.php';
    $config_check_results = '';
    $configWarnings = (new EvoConfigCheck())->warnings();
    foreach ($configWarnings as $warning) {
        // システムログには、ログインのあと初めて見つけたときだけ残す
        if (isset($warning['log']) && !sessionv('mgrConfigCheck')) {
            evo()->logEvent(0, $warning['log'], $warning['message'], $warning['title']);
        }
        $config_check_results .= sprintf(
            '<fieldset style="padding:0;">
    <p><strong>%s</strong></p>
    <p style="padding-left:1em">%s%s</p>
</fieldset>
',
            $warning['title'],
            $warning['message'],
            !manager()->isAdmin() ? '<br />' . lang('configcheck_admin') : ''
        );
    }
    if ($configWarnings) {
        sessionv('*mgrConfigCheck', true);
        $config_check_results = '<h3>' . lang('configcheck_notok') . '</h3>' . $config_check_results;
    }

    $modx->setPlaceholder('settings_config', lang('warning'));
    $modx->setPlaceholder('configcheck_title', lang('configcheck_title'));
    $modx->setPlaceholder('configcheck_icon', manager_style_image_file('icons/warning.svg'));
    if ($config_check_results) {
        $modx->setPlaceholder('config_check_results', $config_check_results);
        $modx->setPlaceholder('config_display', 'block');
    } else {
        $modx->setPlaceholder('config_display', 'none');
    }
} else {
    $modx->setPlaceholder('config_display', 'none');
}

// load template file
global $tpl;
require_once MODX_CORE_PATH . 'controls/dashboard_cards.class.php';
$dashboard = new ManagerDashboard((string)config(ManagerDashboard::HIDDEN_SETTING, ''));
ManagerDashboardCards::register($dashboard, $config_check_results ?? '');

// 新しいバージョンの確認は、画面を待たせないように、表示のあとで取りに行く
if (
    evo()->hasPermission('settings')
    && request_time() - (int)sessionv('update_checked_at', 0) >= EvoUpdateCheck::INTERVAL
    && (new EvoUpdateCheck())->due(request_time())
) {
    evo()->regClientScript(
        '<script src="' . hsc(manager_asset('media/script/update-check.js')) . '"></script>'
    );
}

// invoke event OnManagerWelcomePrerender。プラグインは $dashboard->add() でカードを足せる
$dashboardParams = ['dashboard' => $dashboard];
$modx->event->vars = [];
$modx->event->vars['tpl'] = &$tpl;
$evtOut = evo()->invokeEvent('OnManagerWelcomePrerender', $dashboardParams);
if (is_array($evtOut)) {
    $output = implode('', $evtOut);
    $modx->setPlaceholder('OnManagerWelcomePrerender', $output);
}

// invoke event OnManagerWelcomeHome
$evtOut = evo()->invokeEvent('OnManagerWelcomeHome');
if (is_array($evtOut)) {
    $output = implode('', $evtOut);
    $modx->setPlaceholder('OnManagerWelcomeHome', $output);
}

// invoke event OnManagerWelcomeRender
$evtOut = evo()->invokeEvent('OnManagerWelcomeRender');
$modx->event->vars = [];
if (is_array($evtOut)) {
    $output = implode('', $evtOut);
    $modx->setPlaceholder('OnManagerWelcomeRender', $output);
}

$welcome_tpl = welcomeTpl($tpl);
if ($welcome_tpl !== file_get_contents(MODX_MANAGER_PATH . 'media/style/common/welcome.tpl')) {
    // 差し替えたテンプレートは、タブの中身のプレースホルダも使える
    foreach (style('welcome_tabs') ?: [] as $tab) {
        $tab();
    }
}
// プラグインが返した HTML を、テンプレートが自分で置いていなければカードにする
foreach (['OnManagerWelcomeHome', 'OnManagerWelcomeRender'] as $event) {
    $output = (string)$modx->getPlaceholder($event);
    if ($output === '' || strpos($welcome_tpl, "[+{$event}+]") !== false) {
        continue;
    }
    $dashboard->add('plugin-' . strtolower(substr($event, strlen('OnManagerWelcome'))), [
        'place' => 'bottom',
        'body' => static function () use ($output): string {
            return evo()->parseDocumentSource($output);
        },
    ]);
}

// merge placeholders
$welcome_tpl = $modx->parseDocumentSource($welcome_tpl);
// カード以外の、値の無いプレースホルダを消す
$welcome_tpl = preg_replace('~\[\+(?!dashboard(?:\.[a-z][a-z0-9_-]*)?\+])(.*?)\+]~', '', $welcome_tpl);
// 権限が無くてアイコンが 1 つも出なかった行は、空のまま残さない
$welcome_tpl = preg_replace('@<div class="dashboard-buttons">\s*</div>\s*@', '', $welcome_tpl);
// ダッシュボードだけツリーを今までの幅で出す（shell.css）。テンプレートは差し替えられるので、目印は中身と別に出す
echo '<span data-shell-tree="full" hidden></span>';
// 題名などをタグとして解析させないため、カードは解析と片付けの後に差し込む
echo $dashboard->mergeInto($welcome_tpl);
// カードの中のスニペットが登録したスクリプトも出すので、カードの後に書く
echo $modx->getRegisteredClientScripts();

function get_icon($title, $action, $icon_path, $alt = '')
{
    if (preg_match('@^[1-9][0-9]*$@', $action)) {
        $action = (int)$action === 2 ? './' : 'index.php?a=' . $action;
    }
    $icon = '<a class="dashboard-link" href="' . $action . '" alt="' . $alt . '"><img src="' . $icon_path . '" alt="" />' . $title . "</a>\n";
    return '<span class="dashboard-button">' . $icon . '</span>';
}

function welcomeTpl($tpl)
{
    if (!empty($tpl)) {
        return $tpl;
    }

    $style_path = MODX_MANAGER_PATH . 'media/style/';
    if (empty(evo()->config('manager_welcome_tpl'))) {
        if (is_file($style_path . evo()->config('manager_theme') . '/welcome.tpl')) {
            return file_get_contents(
                $style_path . evo()->config('manager_theme') . '/welcome.tpl'
            );
        }
        return file_get_contents($style_path . 'common/welcome.tpl');
    }


    $target = evo()->config('manager_welcome_tpl');
    if (strpos($target, '@') === 0) {
        $result = evo()->atBind($target);
        if ($result) {
            return $result;
        }
    }

    $chunk = evo()->getChunk($target);
    if (!empty($chunk)) {
        return $chunk;
    }
    if (is_file(MODX_BASE_PATH . $target)) {
        return file_get_contents(MODX_BASE_PATH . $target);
    }
    return file_get_contents($style_path . 'common/welcome.tpl');
}
