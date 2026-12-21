<?php

if (!function_exists('install_error_level_name')) {
    function install_error_level_name($severity)
    {
        $map = [
            E_ERROR => 'E_ERROR',
            E_WARNING => 'E_WARNING',
            E_PARSE => 'E_PARSE',
            E_NOTICE => 'E_NOTICE',
            E_CORE_ERROR => 'E_CORE_ERROR',
            E_CORE_WARNING => 'E_CORE_WARNING',
            E_COMPILE_ERROR => 'E_COMPILE_ERROR',
            E_COMPILE_WARNING => 'E_COMPILE_WARNING',
            E_USER_ERROR => 'E_USER_ERROR',
            E_USER_WARNING => 'E_USER_WARNING',
            E_USER_NOTICE => 'E_USER_NOTICE',
            E_RECOVERABLE_ERROR => 'E_RECOVERABLE_ERROR',
            E_DEPRECATED => 'E_DEPRECATED',
            E_USER_DEPRECATED => 'E_USER_DEPRECATED'
        ];

        return $map[$severity] ?? 'E_' . $severity;
    }
}

if (!function_exists('register_install_error_handlers')) {
    function register_install_error_handlers()
    {
        static $registered = false;

        if ($registered) {
            return;
        }

        $registered = true;

        set_error_handler(function ($severity, $message, $file = '', $line = 0) {
            if (!(error_reporting() & $severity)) {
                return false;
            }

            log_install_event('PHP error triggered during installation', [
                'severity' => install_error_level_name($severity),
                'message' => $message,
                'file' => $file,
                'line' => $line
            ]);

            return false;
        });

        set_exception_handler(function ($exception) {
            log_install_event('Uncaught exception during installation', [
                'message' => $exception->getMessage(),
                'file' => $exception->getFile(),
                'line' => $exception->getLine(),
                'code' => $exception->getCode()
            ]);
        });

        register_shutdown_function(function () {
            $error = error_get_last();

            if (!$error) {
                return;
            }

            $fatalTypes = [
                E_ERROR,
                E_PARSE,
                E_CORE_ERROR,
                E_COMPILE_ERROR,
                E_USER_ERROR
            ];

            if (!in_array($error['type'], $fatalTypes, true)) {
                return;
            }

            log_install_event('Fatal error during installation', [
                'severity' => install_error_level_name($error['type']),
                'message' => $error['message'],
                'file' => $error['file'],
                'line' => $error['line']
            ]);
        });
    }
}

register_install_error_handlers();

$logPath = install_log_path();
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

// アップデート: 手順の並びは EvoSetup::upgrade() にある。ここでは、画面で選んだ値を渡し、返った出来事を順に出す
if (sessionv('is_upgradeable')) {
    $selectedElements = [];
    foreach (EvoElementInstaller::TYPES as $type) {
        $selectedNames = sessionv($type);
        $selectedElements[$type] = is_array($selectedNames) ? $selectedNames : [];
    }
    $result = $setup->upgrade([
        'convert_utf8mb4' => (bool) sessionv('convert_to_utf8mb4', 1),
        'offset_timezone_choice' => (string) sessionv('offset_timezone_choice', ''),
        // オプションの画面で聞いたサイトだけ値がある。聞いていなければ切り替えない
        'switch_revostyle' => (bool) sessionv('switch_revostyle', 0),
        'elements' => $selectedElements,
        'manager_language' => (string) sessionv('managerlanguage', ''),
        'htaccess' => ['base_url' => MODX_BASE_URL, 'server_software' => serverv('SERVER_SOFTWARE', '')],
    ]);
    $install_aborted = $result['aborted'];
    $errors += $result['errors'];
    $htaccessEvent = null;
    foreach ($result['events'] as $event) {
        echo render_setup_event($event);
        if ($event['step'] === 'htaccess') {
            $htaccessEvent = $event;
        }
    }
    if (!$result['finished']) {
        // 何も変えずに中断したとき（InnoDB でない表が残る）のほかは、途中まで変えている
        if (!$install_aborted) {
            printf('<p>%s</p>', lang('some_tables_not_updated'));
        }
        return;
    }
} else {
    // 新規インストール: 並べ方はここにあり、アップデートと共有する手順で EvoSetup のメソッドを呼ぶ
    include MODX_SETUP_PATH . 'setup.info.php';

    $sqlParser = EvoSetup::sqlParser((string) sessionv('database_charset'), (string) sessionv('database_collation'));
    $sqlParser->adminname = (string) sessionv('adminname', '');
    $sqlParser->adminpassHash = (string) sessionv('adminpass_hash');
    $sqlParser->adminemail = (string) sessionv('adminemail', '');
    $sqlParser->managerlanguage = sessionv('managerlanguage');

    $databaseDefaultEvent = prepareDatabaseDefaultForInstall($setup);
    if ($databaseDefaultEvent !== null) {
        echo render_setup_event($databaseDefaultEvent);
    }

    // 失敗したときに、この実行で作ったテーブルだけを片付けられるよう、前からあるテーブルを控える
    $tablesBeforeInstall = prefixedTables(sessionv('table_prefix'));

    echo render_setup_event($setup->createTables($sqlParser));

    log_install_event('Installing default settings');
    $sqlParser->intoDB(MODX_CORE_PATH . 'setup/default_settings.sql');
    if (is_file(MODX_CORE_PATH . 'setup/default_settings_custom.sql')) {
        log_install_event('Installing custom default settings');
        $sqlParser->intoDB(MODX_CORE_PATH . 'setup/default_settings_custom.sql');
    }

    // 失敗したときは、イベント名の同期と適用済みの記録に進まない（欠けたテーブルへの書き込みで、エラーが重なるため）
    if (!$sqlParser->installFailed) {
        echo render_setup_event($setup->syncEventNames($sqlParser));
    }

    $databaseEvent = $setup->databaseResult($sqlParser);
    echo render_setup_event($databaseEvent);
    if ($databaseEvent['status'] === 'failed') {
        $errors += 1;
        // 作ったテーブルが残ると、やり直しの接続テストで接頭辞の重複になるので片付ける（前からあったテーブルには触れない）
        // どちらかの一覧を取得できなかったときは、前からあったテーブルと見分けられないので何も消さない
        $tablesAfterInstall = prefixedTables(sessionv('table_prefix'));
        if ($tablesBeforeInstall === null || $tablesAfterInstall === null) {
            log_install_event('Skipped removing tables: could not list tables');
            echo "<p>" . lang('some_tables_not_updated') . "</p>";
            return;
        }
        $leftTables = [];
        foreach (array_diff($tablesAfterInstall, $tablesBeforeInstall) as $table) {
            if (!db()->query(sprintf('DROP TABLE IF EXISTS `%s`', str_replace('`', '``', $table)), false)) {
                $leftTables[] = $table;
            }
        }
        log_install_event('Removed tables created by the failed installation', ['left' => $leftTables]);
        if ($leftTables) {
            printf('<p>%s<br /><span class="mono">%s</span></p>', lang('install_failed_tables_left'), hsc(implode(', ', $leftTables)));
        } else {
            printf('<p>%s</p>', lang('install_failed_tables_removed'));
        }
        return;
    }

    $configEvent = $setup->writeConfig([
        'database_type' => 'mysqli',
        'database_server' => sessionv('database_server'),
        'database_user' => sessionv('database_user'),
        'database_password' => sessionv('database_password'),
        'database_connection_charset' => sessionv('database_charset'),
        'dbase' => trim(sessionv('dbase', ''), '`'),
        'table_prefix' => sessionv('table_prefix'),
    ]);
    echo render_setup_event($configEvent);
    if ($configEvent['status'] === 'failed') {
        $errors += 1;
    }

    log_install_event('Creating site_id for fresh installation');
    db()->replace(
        ['setting_name' => 'site_id', 'setting_value' => uniqid('')],
        '[+prefix+]system_settings'
    );

    // サイトのURL：インストールしたときのURL（.env で決めている場合は書かない）
    $install_site_url = init::request_host() !== '' ? init::normalize_site_url(MODX_SITE_URL, MODX_BASE_URL) : '';
    if ($install_site_url !== '' && !init::env_site_url()) {
        log_install_event('Setting fixed_site_url for fresh installation', ['url' => $install_site_url]);
        db()->replace(
            ['setting_name' => 'fixed_site_url', 'setting_value' => db()->escape($install_site_url)],
            '[+prefix+]system_settings'
        );
    }

    // 要素の登録。オプション画面で選んだ要素（種類ごとの名前の配列）と、必ず入れる要素を入れる
    $elementsEvent = $setup->installElements($elementInstaller, $elementPlan, static function (array $item): bool {
        $selectedNames = sessionv($item['manifest']->type());
        return EvoElementInstaller::isSelected(
            $item['manifest'],
            is_array($selectedNames) ? $selectedNames : [],
            false,
            sessionv('installdata') == 1
        );
    });
    echo render_setup_event($elementsEvent);
    $errors += $elementsEvent['data']['failures'];

    // install data
    if (sessionv('installdata') == 1) {
        echo "<p>" . lang('installing_demo_site');
        log_install_event('Installing demo site data');
        $sqlParser->intoDB(MODX_CORE_PATH . 'setup/sample_data.sql');
        if ($sqlParser->installFailed == true) {
            $errors += 1;
            log_install_event('Demo site installation failed', ['errors' => $sqlParser->mysqlErrors]);
            printf('<span class="notok"><b>%s</b></span></p>', lang('database_alerts'));
            echo "<p>" . lang('setup_couldnt_install') . "</p>";
            echo "<p>" . lang('installation_error_occured') . "<br /><br />";
            foreach ($sqlParser->mysqlErrors as $info) {
                printf(
                    '<em>%s</em>%s<span class="mono">%s</span>.<hr />',
                    $info['error'],
                    lang('during_execution_of_sql'),
                    strip_tags($info['sql'])
                );
            }
            echo '</p>';
            echo '<p>' . lang('some_tables_not_updated') . '</p>';
            log_install_event('Installation halted after demo data failure');
            return;
        }
        printf('<span class="ok">%s</span></p>', lang('ok'));
        log_install_event('Demo site installation completed successfully');
    }

    echo render_setup_event($setup->recalcPrivateFlags());

    // マイグレーションの記録は、必須の処理がすべて成功したあとに行う。
    // 最終形をそのまま作ったので、流さずに適用済みとだけ記録する。settings_version は '0'（未保存）のまま残す
    if ($errors == 0) {
        echo render_setup_event($setup->seedMailTexts((string) sessionv('managerlanguage', '')));
        try {
            (new EvoMigrator())->markAllApplied();
            log_install_event('Recorded migrations as applied for fresh installation');
        } catch (Throwable $e) {
            $errors += 1;
            log_install_event('Failed to record migrations', ['error' => $e->getMessage()]);
            echo render_setup_event(['step' => 'record_migrations', 'status' => 'failed', 'data' => ['error' => $e->getMessage()]]);
            printf('<p>%s</p>', lang('some_tables_not_updated'));
            return;
        }
    } else {
        log_install_event('Migrations were not recorded because the installation had errors', ['errors' => $errors]);
    }

    $htaccessEvent = null;
    if ($errors == 0) {
        $htaccessEvent = $setup->ensureHtaccess(MODX_BASE_URL, (string) serverv('SERVER_SOFTWARE', ''));
    }

    echo render_setup_event($setup->cleanupCaches());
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
            if (!$failed) {
                return sprintf('<span class="ok">%s</span></p>', lang('ok'));
            }
            $html = sprintf('<span class="notok"><b>%s</b></span></p>', lang('database_alerts'))
                . sprintf('<p>%s</p>', lang('setup_couldnt_install'))
                . sprintf('<p>%s<br /><br />', lang('installation_error_occured'));
            foreach ($data['errors'] as $err) {
                $html .= sprintf(
                    '<em>%s</em>%s<span class="mono">%s</span>.<hr />',
                    hsc($err['error']),
                    lang('during_execution_of_sql'),
                    hsc(strip_tags($err['sql'] ?? ''))
                );
            }
            return $html . '</p>';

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
            $html = '<p>tableのcollationをutf8mb4_general_ciに変換します。</p>';
            if ($data['database_default'] !== null) {
                $html .= render_setup_event($data['database_default']);
            }
            foreach ($data['tables'] as $tableName) {
                $html .= sprintf('%sを変換します<br>', hsc($tableName));
            }
            $html .= $data['tables']
                ? sprintf(
                    '<p>%s collation have been changed to utf8mb4_general_ci. %d tables have been converted.</p>',
                    // DB の既定は、表を 1 つでも変え、既定が utf8mb4_general_ci でないときだけ変える（database_default が null なら変えていない）
                    $data['database_default'] !== null && $data['database_converted'] ? 'Database and tables' : 'Tables',
                    count($data['tables'])
                )
                : '<p>utf8mb4_general_ciに変換されたテーブルはありません。</p>';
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
                    } else {
                        $html .= ok(hsc($item['name']), lang($item['status']));
                    }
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

function ok($name, $msg)
{
    return sprintf('<p>&nbsp;&nbsp;%s: <span class="ok">%s</span></p>', $name, $msg) . "\n";
}

function ng($name, $msg)
{
    return sprintf('<p>&nbsp;&nbsp;%s: <span class="notok">%s</span></p>', $name, $msg) . "\n";
}
