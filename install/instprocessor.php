<?php

if (!function_exists('install_log_path')) {
    function install_log_path()
    {
        static $path = null;

        if ($path) {
            return $path;
        }

        $path = sessionv('install_log_path');
        if ($path) {
            return $path;
        }

        $directory = rtrim(MODX_BASE_PATH, '/') . '/temp/logs/install/' . date('Y/m') . '/';
        if (!is_dir($directory)) {
            @mkdir($directory, 0775, true);
        }
        install_ensure_logs_htaccess();

        $path = $directory . 'install-' . date('Y-m-d') . '.log';
        sessionv('*install_log_path', $path);

        return $path;
    }
}

if (!function_exists('install_ensure_logs_htaccess')) {
    function install_ensure_logs_htaccess()
    {
        $root = rtrim(MODX_BASE_PATH, '/') . '/temp/logs/';
        if (!is_dir($root) || !is_writable($root)) {
            return;
        }

        $htaccess = $root . '.htaccess';
        if (!is_file($htaccess)) {
            @file_put_contents($htaccess, "Require all denied\nDeny from all\n", LOCK_EX);
        }
    }
}

if (!function_exists('install_log_max_bytes')) {
    function install_log_max_bytes()
    {
        return 104857600;
    }
}

if (!function_exists('install_rotate_log_if_needed')) {
    function install_rotate_log_if_needed($logPath)
    {
        if (!is_file($logPath) || @filesize($logPath) < install_log_max_bytes()) {
            return;
        }

        $dir = dirname($logPath);
        if (!is_writable($dir)) {
            return;
        }

        for ($i = 9; $i >= 1; $i--) {
            $source = "{$logPath}.{$i}";
            $target = $logPath . '.' . ($i + 1);
            if (is_file($source)) {
                @rename($source, $target);
            }
        }

        @rename($logPath, "{$logPath}.1");
    }
}

if (!function_exists('log_install_event')) {
    function log_install_event($message, array $context = [])
    {
        $logPath = install_log_path();
        install_rotate_log_if_needed($logPath);
        $timestamp = date('Y-m-d H:i:s');
        $entry = "[{$timestamp}] {$message}";

        if ($context) {
            $encoded = json_encode($context, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
            $entry .= $encoded !== false ? " {$encoded}" : ' ' . var_export($context, true);
        }

        $entry .= PHP_EOL;

        if (@file_put_contents($logPath, $entry, FILE_APPEND) === false) {
            error_log($entry);
        }
    }
}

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

// open db connection
include MODX_SETUP_PATH . 'setup.info.php';

include_once MODX_SETUP_PATH . 'sqlParser.class.php';
$sqlParser = new SqlParser();

$sqlParser->prefix = sessionv('table_prefix');
$sqlParser->adminname = (string) sessionv('adminname', '');
$sqlParser->adminpassHash = (string) sessionv('adminpass_hash');
$sqlParser->adminemail = (string) sessionv('adminemail', '');
$sqlParser->connection_charset = sessionv('database_charset');
$sqlParser->connection_collation = sessionv('database_collation');
$sqlParser->managerlanguage = sessionv('managerlanguage');

// install/update database

require_once MODX_CORE_PATH . 'migrator.class.inc.php';
require_once MODX_CORE_PATH . 'filesystem.class.inc.php';

if (sessionv('is_upgradeable')) {
    log_install_event('Upgrade path selected');

    // マイグレーションは create_tables.sql より前に流す。古い形の表を baseline が直してから、
    // create_tables.sql が今の形で足りない表を作る（列を縮める処理も、utf8mb4 への変換より前に済ませる）。
    // 大きなサイトでは表の作り直しに数分かかるので、要求が切られても、時間切れにならずに最後まで進める
    ignore_user_abort(true);
    set_time_limit(0);

    // 時差と PHP の時間帯から時間帯を決められないサイトは、オプションの画面で選んだ直し方を、移し替えの前に当てる（#2025・#2048）
    require_once MODX_CORE_PATH . 'offset_timezone.class.inc.php';
    $offsetPending = EvoOffsetTimezone::pendingChoice();
    if ($offsetPending !== null) {
        $offsetChoice = EvoOffsetTimezone::chosen($offsetPending, (string) sessionv('offset_timezone_choice', ''));
        if (EvoOffsetTimezone::applyChoice($offsetChoice, $offsetPending)) {
            log_install_event('Applied the chosen fix for server_offset_time', [
                'offset' => $offsetPending['offset'],
                'timezone' => $offsetPending['timezone'],
                'choice' => $offsetChoice,
            ]);
        }
    }

    log_install_event('Running migrations');
    // 記録は、create_tables.sql 以降の必須の処理がすべて済んでからまとめて行う（途中で失敗したら、次のアップデーターで流し直す）
    $migration = (new EvoMigrator())->run(false);
    if ($migration['applied']) {
        log_install_event('Migrations applied', ['migrations' => $migration['applied']]);
    }
    if ($migration['error'] !== null) {
        $errors += 1;
        log_install_event('Migration failed', [
            'migration' => $migration['failed'],
            'error' => $migration['error']
        ]);
        printf('<p><span class="notok"><b>%s</b></span></p>', lang('database_alerts'));
        // 失敗した ID が無いとき（ロックを取れない、記録の表を作れない、ID が長すぎるなど）は、ID を含まない文にする
        printf('<p>%s</p>', hsc(
            $migration['failed'] !== null
                ? sprintf(lang('migration_failed'), $migration['failed'])
                : lang('migration_runner_failed')
        ));
        printf('<p class="mono">%s</p>', nl2br(hsc($migration['error'])));
        if ($migration['failed'] === EvoOffsetTimezone::MIGRATION_ID && EvoOffsetTimezone::pendingChoice() !== null) {
            printf('<p>%s</p>', hsc(lang('offset_timezone_retry')));
        }
        printf('<p>%s</p>', lang('some_tables_not_updated'));
        return;
    }
}

if (!sessionv('is_upgradeable')) {
    prepareDatabaseDefaultForInstall();
}

echo "<p>" . lang('setup_database_creating_tables');
log_install_event('Creating database tables');

// 新規インストールが失敗したときに、この実行で作ったテーブルだけを片付けられるよう、前からあるテーブルを控える
$tablesBeforeInstall = sessionv('is_upgradeable') ? [] : prefixedTables(sessionv('table_prefix'));

$sqlParser->intoDB('create_tables.sql');

if (!sessionv('is_upgradeable')) {
    log_install_event('Installing default settings');
    $sqlParser->intoDB('default_settings.sql');
    if (is_file(MODX_SETUP_PATH . 'sql/default_settings_custom.sql')) {
        log_install_event('Installing custom default settings');
        $sqlParser->intoDB('default_settings_custom.sql');
    }
}

// 新規インストールで失敗したときは、イベント名の同期と適用済みの記録に進まない（欠けたテーブルへの書き込みで、エラーが重なるため）
if (sessionv('is_upgradeable') || !$sqlParser->installFailed) {
    $sqlParser->intoDB('system_eventnames.sql');
    log_install_event('Synchronized system event names');
}

if (sessionv('is_upgradeable') && sessionv('convert_to_utf8mb4', 1)) {
    log_install_event('Converting database to utf8mb4');
    convert2utf8mb4();
}

// display database results
if ($sqlParser->installFailed == true) {
    $errors += 1;
    log_install_event('Database installation failed', ['errors' => $sqlParser->mysqlErrors]);
    printf('<span class="notok"><b>%s</b></span></p>', lang('database_alerts'));
    printf('<p>%s</p>', lang('setup_couldnt_install'));
    printf('<p>%s<br /><br />', lang('installation_error_occured'));
    foreach ($sqlParser->mysqlErrors as $err) {
        printf('<em>%s</em>%s<span class="mono">%s</span>.<hr />', hsc($err['error']), lang('during_execution_of_sql'), hsc(strip_tags($err['sql'] ?? '')));
    }
    echo '</p>';
    if (sessionv('is_upgradeable')) {
        echo "<p>" . lang('some_tables_not_updated') . "</p>";
        return;
    }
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

printf('<span class="ok">%s</span></p>', lang('ok'));
log_install_event('Database installation completed successfully');
$configString = file_get_contents(MODX_SETUP_PATH . 'tpl/config.inc.tpl');
$ph['database_type'] = 'mysqli';
$ph['database_server'] = sessionv('database_server');
$ph['database_user'] = sessionv('database_user');
$ph['database_password'] = sessionv('database_password');
$ph['database_connection_charset'] = sessionv('database_charset');
$ph['database_connection_method'] = sessionv('database_connection_method');
$ph['dbase'] = trim(sessionv('dbase', ''), '`');
$ph['table_prefix'] = sessionv('table_prefix');
$ph['lastInstallTime'] = time();
$ph['https_port'] = '443';

$configString = buildConfigFile($configString, $ph);
$config_path = MODX_BASE_PATH . 'manager/includes/config.inc.php';
$config_saved = @file_put_contents($config_path, $configString);
// try to chmod the config file go-rwx (for suexeced php)
@chmod($config_path, 0404);

echo "<p>" . lang('writing_config_file');
log_install_event('Writing configuration file', ['path' => $config_path]);
if ($config_saved === false) {
    printf('<span class="notok">%s</span></p>', lang('failed'));
    $errors += 1;
    log_install_event('Failed to write configuration file', ['path' => $config_path]);
    echo sprintf(
        '<p>%s<br /><span class="mono">manager/includes/config.inc.php</span></p>',
        lang('cant_write_config_file')
    );
    echo '<textarea style="width:100%; height:200px;font-size:inherit;font-family:\'Courier New\',\'Courier\', monospace;">';
    echo htmlspecialchars($configString);
    echo '</textarea>';
    echo "<p>" . lang('cant_write_config_file_note') . "</p>";
} else {
    printf('<span class="ok">%s</span></p>', lang('ok'));
    log_install_event('Configuration file written successfully', ['path' => $config_path]);
}

if (sessionv('is_upgradeable') == 0) {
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
}

include 'processors/prc_insTemplates.inc.php'; // Install Templates
include 'processors/prc_insTVs.inc.php';       // Install Template Variables
include 'processors/prc_insChunks.inc.php';    // Install Chunks
include 'processors/prc_insModules.inc.php';   // Install Modules
include 'processors/prc_insPlugins.inc.php';   // Install Plugins
include 'processors/prc_insSnippets.inc.php';  // Install Snippets
log_install_event('Core components installed');

// install data
if (sessionv('is_upgradeable') == 0 && sessionv('installdata') == 1) {
    echo "<p>" . lang('installing_demo_site');
    log_install_event('Installing demo site data');
    $sqlParser->intoDB('sample_data.sql');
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

// メールの文面は言語ごとに違うので default.config.php に置けない。system_settings に行が無いときだけ、
// そのサイトの管理画面の言語ファイルの文面を入れる（利用者が書き換えた文面・空にした文面は触らない）。失敗してもインストールは止めない
if (!function_exists('seed_mail_text_settings')) {
    function seed_mail_text_settings()
    {
        try {
            require_once MODX_CORE_PATH . 'settings_form.class.inc.php';
            $language = db()->getValue(
                db()->select('setting_value', '[+prefix+]system_settings', "setting_name='manager_language'")
            ) ?: sessionv('managerlanguage');
            $language = is_string($language) && preg_match('/^[A-Za-z0-9_-]+$/', $language) ? $language : 'english';
            $langFile = MODX_CORE_PATH . 'lang/' . $language . '.inc.php';
            if (!is_file($langFile)) {
                $langFile = MODX_CORE_PATH . 'lang/english.inc.php';
            }
            $messages = include $langFile;
            if (!is_array($messages)) {
                return;
            }
            $added = [];
            foreach (EvoSettingsForm::MAIL_TEXT_LANG_KEYS as $name => $langKey) {
                if (!isset($messages[$langKey])) {
                    continue;
                }
                $exists = db()->getValue(
                    db()->select('setting_name', '[+prefix+]system_settings', "setting_name='" . db()->escape($name) . "'")
                );
                if ($exists !== false && $exists !== null) {
                    continue;
                }
                db()->insert(
                    db()->escape(['setting_name' => $name, 'setting_value' => $messages[$langKey]]),
                    '[+prefix+]system_settings'
                );
                $added[] = $name;
            }
            if ($added) {
                log_install_event('Added mail text settings', ['settings' => $added, 'language' => $language]);
            }
        } catch (Throwable $e) {
            log_install_event('Failed to add mail text settings', ['error' => $e->getMessage()]);
        }
    }
}

// 後片付け: 新規インストールもアップグレードも、文書グループの結びつきが変わった分を含め、
// 全文書の非公開の印（privateweb・privatemgr）を ManagerAPI で計算し直す。
// マイグレーションの記録より前に行う。記録が済むと公開側の停止が解けるので、そのあとに全件を 0 にして付け直すと、
// 途中で止まったときや計算中に、非公開の文書が公開側に出る。前なら、失敗しても未記録のまま残り、流し直しで直る
manager()->setWebDocsAsPrivate();
manager()->setMgrDocsAsPrivate();
log_install_event('Recalculated document private flags');

// マイグレーションの記録は、必須の処理がすべて成功したあとに行う。記録が済むと hasPending() が false になり、公開側の停止が解けるため。
// 新規インストールは最終形をそのまま作ったので流さずに適用済みとだけ記録し、アップグレードは流した ID を記録する
if ($errors == 0) {
    seed_mail_text_settings();
    try {
        $migrator = new EvoMigrator();
        if (sessionv('is_upgradeable')) {
            // 管理画面のテーマが RevoStyle のサイトを AuroraFlow に切り替える。settings_version を上げると対象でなくなるので、その前に行う。
            // オプションの画面で聞いたサイトだけ switch_revostyle がある。聞いていなければ切り替えない
            require_once MODX_CORE_PATH . 'revostyle_switch.class.inc.php';
            $themeSwitch = EvoRevoStyleSwitch::run((bool) sessionv('switch_revostyle', 0));
            if ($themeSwitch['result'] !== 'skipped') {
                log_install_event('Checked the switch of the manager theme from RevoStyle to AuroraFlow', $themeSwitch);
            }
            if ($themeSwitch['result'] === 'missing' || $themeSwitch['result'] === 'failed') {
                printf('<p><span class="notok">%s</span></p>', hsc(lang("revostyle_switch_{$themeSwitch['result']}")));
            } elseif ($themeSwitch['result'] === 'switched') {
                if ($themeSwitch['system']) {
                    printf('<p>%s</p>', hsc(lang('revostyle_switched')));
                }
                if ($themeSwitch['users'] > 0) {
                    printf('<p>%s</p>', hsc(sprintf(lang('revostyle_switched_users'), $themeSwitch['users'])));
                }
            }

            // settings_version（設定を保存した版、またはアップデーターで上げた版。ようこそ画面の判定に使う）を今の版にする。新規インストールは '0'（未保存）のまま残す。
            // 記録の前に書くので、失敗したときは未適用のまま残り、再実行できる
            $settingsVersion = (string) evo()->getVersionData('version');
            db()->replace(
                ['setting_name' => 'settings_version', 'setting_value' => db()->escape($settingsVersion)],
                '[+prefix+]system_settings'
            );
            log_install_event('Updated settings_version', ['version' => $settingsVersion]);
            $migrator->recordApplied($migration['applied']);
            log_install_event('Recorded applied migrations', ['migrations' => $migration['applied']]);
        } else {
            $migrator->markAllApplied();
            log_install_event('Recorded migrations as applied for fresh installation');
        }
    } catch (Throwable $e) {
        $errors += 1;
        log_install_event('Failed to record migrations', ['error' => $e->getMessage()]);
        printf('<p><span class="notok"><b>%s</b></span></p>', lang('database_alerts'));
        printf('<p class="mono">%s</p>', nl2br(hsc($e->getMessage())));
        printf('<p>%s</p>', lang('some_tables_not_updated'));
        return;
    }
} else {
    log_install_event('Migrations were not recorded because the installation had errors', ['errors' => $errors]);
}

// フレンドリー URL は標準。.htaccess が無ければ sample.htaccess から置き、既存の .htaccess に書き換えの規則が無ければ
// 目印で囲んで末尾に足す（EvoHtaccess）。足したことは結果の画面で知らせ、置けない・足せないときはリンクが 404 になるので警告する
$htaccessNotice = '';
$htaccessWarning = '';
if ($errors == 0) {
    require_once MODX_CORE_PATH . 'htaccess.class.inc.php';
    $htaccessResult = EvoHtaccess::ensure(MODX_BASE_PATH, MODX_BASE_URL, false, serverv('SERVER_SOFTWARE', ''));
    log_install_event('Checked .htaccess', ['result' => $htaccessResult]);
    if ($htaccessResult === EvoHtaccess::ADDED) {
        $htaccessNotice = 'htaccess_rules_added';
    } elseif ($htaccessResult === EvoHtaccess::NO_REWRITE) {
        $htaccessWarning = 'htaccess_no_rewrite';
    } elseif (!in_array($htaccessResult, [EvoHtaccess::PLACED, EvoHtaccess::EXISTS, EvoHtaccess::SKIPPED], true)) {
        $htaccessWarning = 'htaccess_not_placed';
    }
}

// Setup the MODX API -- needed for the cache processor
// initiate a new document parser

$files = glob(MODX_CACHE_PATH . "*.idx.php");
foreach ($files as $file) {
    @unlink($file);
}

// try to chmod the cache go-rwx (for suexeced php)
@chmod(MODX_CACHE_PATH . "siteCache.idx.php", 0644);
@chmod(MODX_CACHE_PATH . "basicConfig.php", 0644);

// 予約の日時や時刻の比べ方が変わっていることがあるので、時刻を過ぎた予約は、アップデートのあと最初のアクセスで反映させる
evo()->clearCache(['reflectDueSchedules' => true]); // always empty cache after install
log_install_event('Cache cleared');

// remove any locks on the manager functions so initial manager login is not blocked
db()->truncate('[+prefix+]active_users');

// andrazk 20070416 - release manager access
if (is_file(MODX_CACHE_PATH . "installProc.inc.php")) {
    @chmod(MODX_CACHE_PATH . "installProc.inc.php", 0755);
    unlink(MODX_CACHE_PATH . "installProc.inc.php");
}

// assets/cacheディレクトリが存在する場合は、サブディレクトリも含めて全て削除
if (is_dir(MODX_BASE_PATH . 'assets/cache')) {
    $cacheFailures = [];
    if (!Filesystem::deleteTree(MODX_BASE_PATH . 'assets/cache', $cacheFailures)) {
        log_install_event('Failed to remove the cache directory', [
            'count' => count($cacheFailures),
            'paths' => array_slice(array_keys($cacheFailures), 0, 20),
        ]);
    }
}

// RevoStyle が今は同梱していない画像のフォルダ。上書きで更新したサイトに残っていると、
// 管理画面がアイコンをすべてそこから読み、新しいアイコンがリンク切れになる。
// 途中で消せないものがあっても参照されないよう、先に名前を変えてから消す
$revoStyleDir = MODX_BASE_PATH . 'manager/media/style/RevoStyle/';
if (is_dir($revoStyleDir . 'images')) {
    $movedImages = $revoStyleDir . 'images.removed-' . date('YmdHis');
    if (!@rename($revoStyleDir . 'images', $movedImages)) {
        log_install_event('Failed to move the old RevoStyle images directory', [
            'path' => $revoStyleDir . 'images',
        ]);
    }
}
foreach (glob($revoStyleDir . 'images.removed-*', GLOB_ONLYDIR) ?: [] as $removedImages) {
    $imageFailures = [];
    if (Filesystem::deleteTree($removedImages, $imageFailures)) {
        log_install_event('Removed the old RevoStyle images directory', ['path' => $removedImages]);
    } else {
        log_install_event('Failed to remove the old RevoStyle images directory', [
            'count' => count($imageFailures),
            'paths' => array_slice(array_keys($imageFailures), 0, 20),
        ]);
    }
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
if ($htaccessWarning !== '') {
    printf('<p><span class="notok"><b>%s</b></span></p>', lang($htaccessWarning));
}
if ($htaccessNotice !== '') {
    printf('<p>%s</p>', lang($htaccessNotice));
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

function ok($name, $msg)
{
    return sprintf('<p>&nbsp;&nbsp;%s: <span class="ok">%s</span></p>', $name, $msg) . "\n";
}

function ng($name, $msg)
{
    return sprintf('<p>&nbsp;&nbsp;%s: <span class="notok">%s</span></p>', $name, $msg) . "\n";
}

function showError()
{
    printf('<p>%s</p>', db()->getLastError());
}
