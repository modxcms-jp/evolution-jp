<?php

EvoInstallLog::registerErrorHandlers();

$logPath = EvoInstallLog::path();
log_install_event('Installation processor invoked', ['log_path' => $logPath]);

// インストールに必要な値がセッションに無いときは、何もせずに中断する（結果画面は install.php が出し分ける）
if (!sessionv('database_server')) {
    log_install_event('Installation aborted: missing database_server in session');
    $install_aborted = true;
    printf('<p>%s</p>', lang('install_session_missing'));
    return;
}

if (!validateSessionValues()) {
    log_install_event('Installation aborted: session values validation failed');
    $install_aborted = true;
    printf('<p>%s</p>', lang('install_session_missing'));
    return;
}

log_install_event('Session validation succeeded', [
    'is_upgradeable' => (int) sessionv('is_upgradeable', 0),
    'installdata' => (int) sessionv('installdata', 0),
    'table_prefix' => sessionv('table_prefix')
]);

require_once MODX_BASE_PATH . 'manager/includes/default.config.php';

echo "<p>" . lang('setup_database') . "</p>\n";
log_install_event('Database setup started');

$setup = new EvoSetup('log_install_event');

// 手順の並びは EvoSetup::upgrade()（アップデート）と EvoSetup::install()（新規インストール）にある。
// ここでは、画面で選んだ値を渡し、返った出来事を順に出す
$selectedElements = [];
foreach (EvoElementInstaller::TYPES as $type) {
    $selectedNames = sessionv($type);
    $selectedElements[$type] = is_array($selectedNames) ? $selectedNames : [];
}
$htaccessOption = ['base_url' => MODX_BASE_URL, 'server_software' => serverv('SERVER_SOFTWARE', '')];

if (sessionv('is_upgradeable')) {
    $result = $setup->upgrade([
        'convert_utf8mb4' => (bool) sessionv('convert_to_utf8mb4', 1),
        'offset_timezone_choice' => (string) sessionv('offset_timezone_choice', ''),
        // オプションの画面で聞いたサイトだけ値がある。聞いていなければ切り替えない
        'switch_revostyle' => (bool) sessionv('switch_revostyle', 0),
        'elements' => $selectedElements,
        'manager_language' => (string) sessionv('managerlanguage', ''),
        'htaccess' => $htaccessOption,
    ]);
    $install_aborted = $result['aborted'];
} else {
    $result = $setup->install([
        'charset' => (string) sessionv('database_charset'),
        'collation' => (string) sessionv('database_collation'),
        'admin' => [
            'username' => (string) sessionv('adminname', ''),
            'email' => (string) sessionv('adminemail', ''),
            'password_hash' => (string) sessionv('adminpass_hash'),
        ],
        'manager_language' => (string) sessionv('managerlanguage', ''),
        'config' => [
            'database_server' => sessionv('database_server'),
            'database_user' => sessionv('database_user'),
            'database_password' => sessionv('database_password'),
            'dbase' => trim(sessionv('dbase', ''), '`'),
            'table_prefix' => sessionv('table_prefix'),
        ],
        'sample_data' => sessionv('installdata') == 1,
        'elements' => $selectedElements,
        // サイトの URL：インストールしたときの URL（.env で決めている場合は書かない）
        'site_url' => init::request_host() !== '' && !init::env_site_url()
            ? init::normalize_site_url(MODX_SITE_URL, MODX_BASE_URL)
            : null,
        'htaccess' => $htaccessOption,
    ]);
}
$errors += $result['errors'];
$htaccessEvent = null;
foreach ($result['events'] as $event) {
    echo render_setup_event($event);
    if ($event['step'] === 'htaccess') {
        $htaccessEvent = $event;
    }
}
if (!$result['finished']) {
    // 何も変えずに中断したとき（InnoDB でない表が残る）と、SQL の失敗のあと作った表を片付けたとき
    // （片付けの出来事が結果を出している）のほかは、途中まで変えている
    if (!$install_aborted && !in_array('cleanup_tables', array_column($result['events'], 'step'), true)) {
        printf('<p>%s</p>', lang('some_tables_not_updated'));
    }
    return;
}

log_install_event('Installation processor finished');

// 途中でエラーがあったときは、成功の案内を出さない（見出しは install.php が出し分ける）
if ($errors > 0) {
    log_install_event('Installation finished with errors', ['errors' => $errors]);
    printf('<p><b>%s</b></p>', lang('installation_finished_with_errors'));
    return;
}

// setup completed!
echo "<p><b>" . lang('installation_successful') . "</b></p>";
// .htaccess に規則を足したことは知らせ、置けない・足せないときはリンクが 404 になるので警告する
$htaccessResult = $htaccessEvent['data']['result'] ?? '';
if ($htaccessEvent !== null && $htaccessEvent['status'] === 'warning') {
    printf(
        '<p><span class="notok"><b>%s</b></span></p>',
        lang($htaccessResult === EvoHtaccess::NO_REWRITE ? 'htaccess_no_rewrite' : 'htaccess_not_placed')
    );
}
if ($htaccessResult === EvoHtaccess::ADDED) {
    printf('<p>%s</p>', lang('htaccess_rules_added'));
}
// ログインを保つか（$keep_login）は install.php が処理の前に決め、セッションの後始末も install.php が行う
echo "<p>" . lang($keep_login ? 'to_log_into_content_manager_keep_login' : 'to_log_into_content_manager') . "</p>";
echo '<p><img src="img/ico_info.png" align="left" style="margin-right:10px;" />';

if (sessionv('is_upgradeable') == 0) {
    echo lang('installation_note');
} else {
    echo lang($keep_login ? 'upgrade_note_keep_login' : 'upgrade_note');
}

echo '</p>';

/**
 * EvoSetup の出来事を、結果の画面の HTML にする。画面に出すものが無い出来事は空文字
 */
function render_setup_event(array $event)
{
    $data = $event['data'];
    $failed = $event['status'] === 'failed';
    $alert = sprintf('<p><span class="notok"><b>%s</b></span></p>', lang('database_alerts'));

    switch ($event['step']) {
        case 'innodb':
            if (!$failed) {
                return '';
            }
            return sprintf('<p><span class="notok"><b>%s</b></span></p>', lang('innodb_conversion_required'))
                . sprintf('<p class="mono">%s</p>', hsc(implode(', ', $data['tables'])));

        case 'migrations':
            if (!$failed) {
                return '';
            }
            // 失敗した ID が無いとき（ロックを取れない、記録の表を作れない、ID が長すぎるなど）は、ID を含まない文にする
            return $alert
                . sprintf('<p>%s</p>', hsc(
                    $data['failed'] !== null
                        ? sprintf(lang('migration_failed'), $data['failed'])
                        : lang('migration_runner_failed')
                ))
                . sprintf('<p class="mono">%s</p>', nl2br(hsc($data['error'])))
                . ($data['offset_retry'] ? sprintf('<p>%s</p>', hsc(lang('offset_timezone_retry'))) : '');

        // 「テーブルの作成」の段落は、database の出来事（ここまでの SQL の結果）で閉じる
        case 'create_tables':
            return '<p>' . lang('setup_database_creating_tables');

        case 'database':
            return $failed ? render_sql_errors($data['errors']) : sprintf('<span class="ok">%s</span></p>', lang('ok'));

        // サンプルサイトの段落は、この出来事の中で閉じる
        case 'sample_data':
            return '<p>' . lang('installing_demo_site')
                . ($failed ? render_sql_errors($data['errors']) : sprintf('<span class="ok">%s</span></p>', lang('ok')));

        // SQL の失敗のあと、この実行で作った表を消した結果
        case 'cleanup_tables':
            if ($data['skipped']) {
                return sprintf('<p>%s</p>', lang('some_tables_not_updated'));
            }
            if ($data['left']) {
                return sprintf(
                    '<p>%s<br /><span class="mono">%s</span></p>',
                    lang('install_failed_tables_left'),
                    hsc(implode(', ', $data['left']))
                );
            }
            return sprintf('<p>%s</p>', lang('install_failed_tables_removed'));

        case 'database_default':
            if (!$failed) {
                return '';
            }
            return sprintf(
                '<p><span class="notok">%s</span></p>',
                sprintf(lang('database_default_charset_failed'), hsc($data['database']), hsc($data['collation']))
            );

        case 'convert_utf8mb4':
            if ($event['status'] === 'skipped') {
                return $data['reason'] === 'utf8mb4_unavailable'
                    ? "<p>'utf8mb4 is not available.'</p>"
                    : "<p>'Database default charset is not available.'</p>";
            }
            $html = '<p>' . lang('utf8mb4_converting') . '</p>';
            if ($data['database_default'] !== null) {
                $html .= render_setup_event($data['database_default']);
            }
            foreach ($data['tables'] as $tableName) {
                $html .= sprintf(lang('utf8mb4_converting_table'), hsc($tableName)) . '<br>';
            }
            $html .= $data['tables']
                ? sprintf(
                    '<p>%s collation have been changed to utf8mb4_general_ci. %d tables have been converted.</p>',
                    // DB の既定は、表を 1 つでも変え、既定が utf8mb4_general_ci でないときだけ変える（database_default が null なら変えていない）
                    $data['database_default'] !== null && $data['database_converted'] ? 'Database and tables' : 'Tables',
                    count($data['tables'])
                )
                : '<p>' . lang('utf8mb4_converted_none') . '</p>';
            return $html . '<p>config.inc.php has been updated.</p>';

        case 'write_config':
            $html = '<p>' . lang('writing_config_file');
            if (!$failed) {
                return $html . sprintf('<span class="ok">%s</span></p>', lang('ok'));
            }
            return $html . sprintf('<span class="notok">%s</span></p>', lang('failed'))
                . sprintf(
                    '<p>%s<br /><span class="mono">manager/includes/config.inc.php</span></p>',
                    lang('cant_write_config_file')
                )
                . '<textarea style="width:100%; height:200px;font-size:inherit;font-family:\'Courier New\',\'Courier\', monospace;">'
                . hsc($data['content'])
                . '</textarea>'
                . '<p>' . lang('cant_write_config_file_note') . '</p>';

        case 'elements':
            $html = '';
            foreach (installElementHeadings() as $type => $heading) {
                if (!isset($data['types'][$type])) {
                    continue;
                }
                $html .= sprintf("<h3>%s:</h3>\n", lang($heading));
                // manifest.json・旧い雛形を読めない、本体が無い、で外した要素。入らないことを出す
                foreach ($data['types'][$type]['skipped'] as $skipped) {
                    $html .= ng(
                        hsc($skipped['path']),
                        hsc($skipped['message'] . ($skipped['reasons'] ? '（' . implode(' / ', $skipped['reasons']) . '）' : ''))
                    );
                }
                foreach ($data['types'][$type]['items'] as $item) {
                    if ($item['status'] === 'failed') {
                        $html .= sprintf('<p>%s</p>', hsc($item['message']));
                    } elseif ($item['status'] === 'body_missing') {
                        $html .= ng(hsc($item['name']), hsc($item['message']));
                    } elseif ($item['status'] === 'not_restored') {
                        $html .= ng(hsc($item['name']), hsc(lang('not_restored_from_trash') . $item['message']));
                    } else {
                        $html .= ok(hsc($item['name']), lang($item['restored'] ? 'restored_from_trash' : $item['status']));
                    }
                    foreach ($item['notes'] as $note) {
                        $html .= sprintf('<p>&nbsp;&nbsp;%s</p>', hsc($note)) . "\n";
                    }
                }
            }
            if ($data['modified']) {
                $html .= sprintf("<h3>%s:</h3>\n", lang('elements_modified_in_site'));
                foreach ($data['modified'] as $modified) {
                    $html .= sprintf('<p>&nbsp;&nbsp;%s</p>', hsc($modified['name'])) . "\n";
                }
            }
            return $html;

        case 'manager_theme':
            if ($event['status'] === 'warning') {
                return sprintf('<p><span class="notok">%s</span></p>', hsc(lang(
                    $data['result'] === 'missing' ? 'revostyle_switch_missing' : 'revostyle_switch_failed'
                )));
            }
            if ($event['status'] !== 'ok' || $data['result'] !== 'switched') {
                return '';
            }
            $html = $data['system'] ? sprintf('<p>%s</p>', hsc(lang('revostyle_switched'))) : '';
            if ($data['users'] > 0) {
                $html .= sprintf('<p>%s</p>', hsc(sprintf(lang('revostyle_switched_users'), $data['users'])));
            }
            return $html;

        case 'settings_version':
        case 'record_migrations':
            if (!$failed) {
                return '';
            }
            return $alert . sprintf('<p class="mono">%s</p>', nl2br(hsc($data['error'])));
    }
    return '';
}

/**
 * SQL の失敗の知らせ。開いている段落（「テーブルの作成」・「サンプルサイト」）を閉じ、エラーと SQL の組を並べる
 */
function render_sql_errors(array $errors)
{
    $html = sprintf('<span class="notok"><b>%s</b></span></p>', lang('database_alerts'))
        . sprintf('<p>%s</p>', lang('setup_couldnt_install'))
        . sprintf('<p>%s<br /><br />', lang('installation_error_occured'));
    foreach ($errors as $err) {
        $html .= sprintf(
            '<em>%s</em>%s<span class="mono">%s</span>.<hr />',
            hsc($err['error']),
            lang('during_execution_of_sql'),
            hsc(strip_tags($err['sql'] ?? ''))
        );
    }
    return $html . '</p>';
}

function ok($name, $msg)
{
    return sprintf('<p>&nbsp;&nbsp;%s: <span class="ok">%s</span></p>', $name, $msg) . "\n";
}

function ng($name, $msg)
{
    return sprintf('<p>&nbsp;&nbsp;%s: <span class="notok">%s</span></p>', $name, $msg) . "\n";
}
