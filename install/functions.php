<?php
ini_set('display_errors', 1);

require_once MODX_BASE_PATH . 'manager/includes/config_file.class.inc.php';
require_once MODX_BASE_PATH . 'manager/includes/element_installer.class.inc.php';

function getOption($fieldName)
{
    return post_textvar($fieldName,
        sessionv($fieldName,
            globalv($fieldName),
            false
        )
    );
}

// オプション画面の選択をセッションに保存する。要素は、種類（EvoElementInstaller::TYPES）ごとに、選んだ要素の名前の配列で持つ
function saveInstallSelection()
{
    sessionv('*installdata', post_boolvar('installdata') ? 1 : '');
    foreach (EvoElementInstaller::TYPES as $key) {
        $value = postv($key);
        // 配列の中の文字列だけを残す
        sessionv('*' . $key, is_array($value) ? array_values(array_filter($value, 'is_string')) : []);
    }
}

/**
 * 要素の種類ごとの見出しの言語キー。並びは登録の順（EvoElementInstaller::TYPES）
 *
 * @return array<string, string>
 */
function installElementHeadings()
{
    return [
        'template' => 'templates',
        'tmplvar' => 'tvs',
        'chunk' => 'chunks',
        'module' => 'modules',
        'plugin' => 'plugins',
        'snippet' => 'snippets',
    ];
}

function browser_lang()
{
    $lc = substr((string) serverv('HTTP_ACCEPT_LANGUAGE', ''), 0, 2);
    return in_array($lc, get_langs(), true) ? $lc : 'en';
}

function includeLang($code)
{
    global $_lang;

    $_lang = [];
    require_once(MODX_SETUP_PATH . 'langs/' . (in_array($code, get_langs(), true) ? $code : 'en') . '.php');
    return $_lang;
}

function is_webmatrix()
{
    return $_SERVER['WEBMATRIXMODE'] ?? false;
}

function is_iis()
{
    return strpos($_SERVER['SERVER_SOFTWARE'], 'IIS') ? true : false;
}

/**
 * 主要テーブルのリストを取得
 *
 * システムの動作に必須のテーブルを返す。
 * これらのテーブルが1つでも欠けている場合は新規インストールとみなす。
 *
 * @return array アップグレード判定に使用する主要テーブルのリスト
 */
function getRequiredTables()
{
    return [
        '[+prefix+]system_settings',    // グローバル設定（最も基本的なテーブル）
        '[+prefix+]site_content',       // リソース
        '[+prefix+]site_templates',     // テンプレート
        '[+prefix+]site_snippets',      // スニペット
        '[+prefix+]site_plugins',       // プラグイン
        '[+prefix+]site_tmplvars',      // テンプレート変数
        '[+prefix+]site_htmlsnippets'   // チャンク
    ];
}

/**
 * 主要テーブルがすべて存在するかチェック
 *
 * @return bool すべてのテーブルが存在する場合true
 */
function checkAllTablesExist()
{
    if (!db()->isConnected()) {
        return false;
    }

    // DB名が設定されていない場合はfalse
    if (!db()->dbname) {
        return false;
    }

    // エラーを抑制してテーブル存在確認
    foreach (getRequiredTables() as $table) {
        try {
            if (!db()->tableExists($table)) {
                return false;
            }
        } catch (Exception $e) {
            // テーブル確認に失敗した場合もfalse
            return false;
        }
    }

    return true;
}

/**
 * 接頭辞が付いたテーブルの名前を返す（接頭辞の _ や % は文字どおりに一致させる）
 *
 * @param string $table_prefix
 * @return array|null 一覧を取得できなかったときは null
 */
function prefixedTables($table_prefix)
{
    $like = str_replace(['\\', '_', '%'], ['\\\\', '\\_', '\\%'], $table_prefix);
    $rs = db()->query(sprintf("SHOW TABLES LIKE '%s%%'", db()->escape($like)), false);
    if (!$rs) {
        return null;
    }
    $tables = [];
    while ($row = db()->getRow($rs, 'num')) {
        $tables[] = $row[0];
    }
    return $tables;
}

/**
 * 接頭辞が付いたテーブルのどれかに、1行でもデータが入っているか
 * 中身を確かめられなかったテーブルがあるときも、入っているものとみなす
 *
 * @param string $table_prefix
 * @return bool
 */
function prefixedTablesHaveRows($table_prefix)
{
    $tables = prefixedTables($table_prefix);
    if ($tables === null) {
        return true;
    }
    foreach ($tables as $table) {
        $rs = db()->query(
            sprintf('SELECT 1 FROM `%s` LIMIT 1', str_replace('`', '``', $table)),
            false
        );
        if (!$rs || db()->count($rs)) {
            return true;
        }
    }
    return false;
}

function managerConfigExists()
{
    return EvoConfigFile::exists();
}

// インストーラーが書き込んだ config.inc.php か（$lastInstallTime がある）。
// 空のファイルや書き込み確認用の仮の中身はインストール前とみなす（ex_dbapi.php と同じ見分け方）
function managerConfigInstalled()
{
    static $installed = null;
    if ($installed !== null) {
        return $installed;
    }
    if (!managerConfigExists()) {
        return $installed = false;
    }
    // 読めない・読み込めないときは、インストール済みとみなして認証を求める
    if (!is_readable(EvoConfigFile::path())) {
        return $installed = true;
    }
    $config = EvoConfigFile::load();
    if ($config === null) {
        return $installed = true;
    }
    return $installed = !empty($config['lastInstallTime']);
}

// 新規インストール時: install-config.php による保護
// インストール済み（config.inc.php が書き込み済み）: Evolution CMS の管理者認証を要求
// 保護の種類は config.inc.php の状態だけで決める。インストーラーの入口はすべてここを通す
function guardInstallerRequest()
{
    if (!managerConfigInstalled()) {
        guardInstallerAccess();
        return;
    }
    guardUpgradeAccess();
}

/**
 * アップグレード可能かどうかを判定
 *
 * 判定ルール: 主要テーブルが存在すればアップグレード、存在しなければ新規インストール
 *
 * @return int アップグレード可能なら1、新規インストールなら0
 */
// 1.0.0J より古い DB は、新しいファイルを置いた時点で起動時のクエリが止まるので、直接アップデートさせない。
// 1.0.0J からある列で見分ける（site_plugin_events.priority はキャッシュの再生成で読む）
function isUnsupportedOldDb()
{
    return !db()->fieldExists('priority', '[+prefix+]site_plugin_events');
}

function isUpGradeable()
{
    error_reporting(E_ALL & ~E_NOTICE);
    sessionv('*config_defaults', []);

    // config.inc.php の存在確認
    if (!managerConfigExists()) {
        return 0;
    }

    // config.inc.php から設定を読み込み
    $config = EvoConfigFile::load();
    if (!$config || !$config['dbase']) {
        return 0;
    }
    $dbase = $config['dbase'];
    $database_server = $config['database_server'];
    $database_user = $config['database_user'];
    $database_password = $config['database_password'];
    $table_prefix = $config['table_prefix'];
    $database_connection_charset = $config['database_connection_charset'];

    // データベースに接続
    global $modx;
    $modx->db->hostname = $database_server;
    $modx->db->username = $database_user;
    $modx->db->password = $database_password;
    $modx->db->dbname = trim($dbase, '`');
    $modx->db->charset = $database_connection_charset;
    $modx->db->table_prefix = $table_prefix;
    db()->connect();

    // 主要テーブルの存在確認 - これだけが判定基準
    if (!checkAllTablesExist()) {
        return 0;
    }

    // アップグレード可能 - データベース情報をセッションに保存
    $collation = getCurrentCollation();
    if (!$collation) {
        throw new Exception('Failed to get collation');
    }

    sessionv('*database_server', $database_server);
    sessionv('*database_user', $database_user);
    sessionv('*database_password', $database_password);
    sessionv('*dbase', $modx->db->dbname);
    sessionv('*table_prefix', $table_prefix);
    // 書き直す設定ファイルには、.env・extra.config.php を通す前の、ファイルに書かれた値を使う（#2249）
    // 文字セットは DB の照合順序から決めて（変換後の値を書く必要がある）設定ファイルの値は使わない
    $envNames = array_diff_key(configTemplateEnvNames(), ['database_connection_charset' => true]);
    sessionv('*config_defaults', EvoConfigFile::defaults(EvoConfigFile::path(), $envNames));

    $underscorePos = strpos($collation, '_');
    sessionv('*database_charset', $underscorePos !== false ? substr($collation, 0, $underscorePos) : $collation);
    sessionv('*database_collation', $collation);

    return 1;
}

function getCurrentCollation()
{
    $rs = db()->query(
        sprintf(
            'SHOW FULL COLUMNS FROM `%s`',
            str_replace('[+prefix+]', db()->table_prefix, '[+prefix+]site_content')
        )
    );
    while ($row = db()->getRow($rs)) {
        if ($row['Field'] != 'content' || !isset($row['Collation'])) {
            continue;
        }
        return $row['Collation'];
    }
    return false;
}

function result($status = 'ok', $ph = [])
{
    global $modx;

    $ph['status'] = $status;
    if (isset($ph['name']) && $ph['name']) {
        $ph['name'] = sprintf('&nbsp;&nbsp;%s : ', $ph['name']);
    } else {
        $ph['name'] = '';
    }
    if (!isset($ph['msg'])) {
        $ph['msg'] = '';
    }
    $tpl = '<p>[+name+]<span class="[+status+]">[+msg+]</span></p>';
    return $modx->parseText($tpl, $ph);
}

function get_langs()
{
    $langs = [];
    foreach (glob(MODX_SETUP_PATH . 'langs/*.php') ?: [] as $path) {
        $code = basename($path, '.php');
        if (evo()->isLanguageCode($code)) {
            $langs[] = $code;
        }
    }
    sort($langs);
    return $langs;
}

function get_lang_options($lang_name)
{
    $option = [];
    foreach (get_langs() as $code) {
        $_lang = [];
        include MODX_SETUP_PATH . 'langs/' . $code . '.php';
        $option[] = sprintf(
            '<option value="%s" %s>%s</option>',
            $code,
            $code == $lang_name ? 'selected="selected"' : '',
            hsc($_lang['language_name'] ?? $code)
        );
    }
    return "\n" . implode("\n", $option);
}

// 画面のテンプレートに渡す値。template.tpl の language_code・encoding・help などは言語配列から入る
function ph()
{
    global $cmsName, $cmsVersion, $modx_textdir, $modx_release_date, $_lang;

    $ph['site_url'] = MODX_SITE_URL;
    $ph['pagetitle'] = lang('modx_install');
    $ph['textdir'] = ($modx_textdir && $modx_textdir === 'rtl') ? ' id="rtl"' : '';
    $ph['help_link'] = !sessionv('is_upgradeable') ? lang('help_link_new') : lang('help_link_upd');
    $ph['version'] = $cmsName . ' ' . $cmsVersion;
    $ph['release_date'] = ($modx_textdir && $modx_textdir === 'rtl' ? '&rlm;' : '') . $modx_release_date;
    $ph['footer1'] = str_replace('[+year+]', date('Y'), lang('modx_footer1'));
    $ph['footer2'] = lang('modx_footer2');
    return array_merge($ph, $_lang ?: []);
}

function installConfigPath()
{
    return MODX_SETUP_PATH . 'install-config.php';
}

function installConfigSamplePath()
{
    return MODX_SETUP_PATH . 'install-config.sample.php';
}

function installerRemoteAddress()
{
    return serverv('REMOTE_ADDR', '');
}

function requireInstallConfig()
{
    if (is_file(installConfigPath())) {
        return loadInstallConfig();
    }

    renderInstallConfigNotice('install_config_missing_message');
    return [];
}

function loadInstallConfig()
{
    $config = include installConfigPath();
    if (is_array($config)) {
        return $config;
    }

    return [];
}

function isInstallerIpAllowed(array $config)
{
    $allowedIps = array_map('trim', (array)($config['allowed_ips'] ?? []));
    $allowedIps = array_filter($allowedIps, 'strlen');
    if (!$allowedIps) {
        return true;
    }

    return in_array(installerRemoteAddress(), $allowedIps, true);
}

function installBasicAuthEnabled(array $config)
{
    $user = trim($config['basic_auth']['user'] ?? '');
    $password = $config['basic_auth']['password'] ?? '';

    return $user !== '' && $password !== '';
}

function enforceInstallBasicAuth(array $config)
{
    if (!installBasicAuthEnabled($config)) {
        return;
    }

    $user = serverv('PHP_AUTH_USER', '');
    $password = serverv('PHP_AUTH_PW', '');
    if ($user === $config['basic_auth']['user'] && $password === $config['basic_auth']['password']) {
        return;
    }

    header('WWW-Authenticate: Basic realm="Evolution CMS Installer"');
    header('HTTP/1.0 401 Unauthorized');
    renderInstallConfigNotice('install_config_auth_message');
}

function guardInstallerAccess()
{
    $config = requireInstallConfig();

    if (!isInstallerIpAllowed($config)) {
        renderInstallConfigNotice('install_config_ip_message');
    }

    enforceInstallBasicAuth($config);
}

function isManagerAuthenticated()
{
    return sessionv('mgrValidated') && sessionv('mgrInternalKey');
}

// アップデーターを通せるのは、管理画面と同じく settings の権限がある人だけ（manager/index.php の未適用時の振り分けと同じ基準）
function guardUpgradeAccess()
{
    if (!isManagerAuthenticated()) {
        renderUpgradeAuthRequired();
    }
    if (!evo()->hasPermission('settings')) {
        renderUpgradePermissionRequired();
    }
}

function renderUpgradePermissionRequired()
{
    http_response_code(403);
    $ph = ph();
    $ph['content'] = sprintf(
        '<div class="sectionBody"><h2>%s</h2><p>%s</p></div>',
        lang('upgrade_permission_required_title'),
        lang('upgrade_permission_required_message')
    );

    echo evo()->parseText(
        file_get_contents(MODX_SETUP_PATH . 'tpl/template.tpl'),
        $ph
    );
    exit;
}

function renderUpgradeAuthRequired()
{
    // Ajax の入口からも呼ばれるため、戻り先は現在の URL でなくインストーラのトップにする
    // インストーラと管理画面では URL の組み立てが違うので、ホストを含まないパスで入れる
    sessionv('*save_uri', MODX_BASE_URL . 'install/');
    $ph = ph();
    $ph['install_config_title'] = lang('upgrade_auth_required_title');
    $ph['install_config_message'] = lang('upgrade_auth_required_message');
    $ph['upgrade_auth_login_link'] = lang('upgrade_auth_login_link');
    $ph['upgrade_auth_after_login'] = lang('upgrade_auth_after_login');
    $ph['manager_url'] = MODX_MANAGER_URL;
    $ph['content'] = parseText(
        file_get_contents(MODX_SETUP_PATH . 'tpl/upgrade_auth.tpl'),
        $ph
    );

    echo evo()->parseText(
        file_get_contents(MODX_SETUP_PATH . 'tpl/template.tpl'),
        $ph
    );
    exit;
}

function renderUnsupportedOldDb()
{
    $ph = ph();
    $ph['content'] = sprintf(
        '<div class="sectionBody"><h2>%s</h2><p>%s</p></div>',
        lang('upgrade_old_db_title'),
        lang('upgrade_old_db_not_supported')
    );

    echo evo()->parseText(
        file_get_contents(MODX_SETUP_PATH . 'tpl/template.tpl'),
        $ph
    );
    exit;
}

function renderInstallConfigNotice($messageKey)
{
    $ph = ph();
    $ph['install_config_title'] = lang('install_config_title');
    $ph['install_config_message'] = lang($messageKey);
    $ph['install_config_remote_hint'] = lang('install_config_remote_hint');
    $ph['install_config_step1'] = sprintf(
        lang('install_config_step1'),
        hsc(rtrim(dirname(installConfigPath()), '/') . '/'),
        hsc(basename(installConfigSamplePath())),
        hsc(basename(installConfigPath()))
    );
    $ph['install_config_step2'] = lang('install_config_step2');
    $ph['install_config_step3'] = lang('install_config_step3');
    $ph['install_config_footer'] = lang('install_config_footer');
    $ph['remote_addr'] = hsc(installerRemoteAddress());
    $ph['content'] = parseText(
        file_get_contents(MODX_SETUP_PATH . 'tpl/install_config.tpl'),
        $ph
    );

    echo evo()->parseText(
        file_get_contents(MODX_SETUP_PATH . 'tpl/template.tpl'),
        $ph
    );
    exit;
}

function install_sessionCheck()
{
    $_SESSION['test'] = 1;

    if (!isset($_SESSION['test']) || $_SESSION['test'] != 1) {
        return false;
    }
    return true;
}

function lang_name()
{
    $selected = post_choicevar('install_language', get_langs(), null);
    if ($selected !== null) {
        sessionv('*install_language', $selected);
        return $selected;
    }

    return sessionv('install_language', browser_lang());
}

// DB の既定の文字セットを utf8mb4 にする。変更できなくても止めず、画面とログで知らせる
function convertDatabaseDefault($convert, $collation)
{
    if ($convert->convertDb($collation)) {
        return true;
    }
    log_install_event('Failed to change the database default charset to utf8mb4', [
        'collation' => $collation,
        'error' => db()->conn->error
    ]);
    printf(
        '<p><span class="notok">%s</span></p>',
        sprintf(
            lang('database_default_charset_failed'),
            hsc(db()->dbase),
            hsc($collation)
        )
    );
    return false;
}

// 新規インストールで、表を作る前に呼ぶ。選んだ文字セットが utf8mb4 で、DB の既定がそうでないとき、既定を utf8mb4 にする
// （既定が latin1 などのままだと、接続の character_set_connection がそれになり、日本語が ? で保存される）
function prepareDatabaseDefaultForInstall()
{
    if (sessionv('database_charset') !== 'utf8mb4') {
        return;
    }
    include_once MODX_SETUP_PATH . 'convert2utf8mb4.php';
    $convert = new convert2utf8mb4();
    if ($convert->getDefaultCharset() === 'utf8mb4') {
        return;
    }
    $before = [$convert->getDefaultCharset(), $convert->getDefaultCollation()];
    if (!convertDatabaseDefault($convert, sessionv('database_collation'))) {
        return;
    }
    // SET CHARACTER SET は character_set_connection を DB の既定にするので、変えたあとの既定でやり直す
    db()->applyConnectionCharset();
    log_install_event('Changed the database default charset to utf8mb4', [
        'from' => $before,
        'to' => ['utf8mb4', sessionv('database_collation')]
    ]);
}

function convert2utf8mb4() {
    include_once MODX_SETUP_PATH . 'convert2utf8mb4.php';
    $convert = new convert2utf8mb4();

    if (!$convert->isAvailable()) {
        echo "<p>'utf8mb4 is not available.'</p>";
        return;
    }

    $charset = $convert->getDefaultCharset();
    if (!$charset) {
        echo "<p>'Database default charset is not available.'</p>";
        return;
    }

    $collation = getCurrentCollation();
    if (!$collation) {
        throw new Exception('Failed to get collation');
    }

    echo "<p>tableのcollationをutf8mb4_general_ciに変換します。</p>";
    $databaseConverted = $collation === 'utf8mb4_general_ci' || convertDatabaseDefault($convert, 'utf8mb4_general_ci');

    $count = $convert->convertTablesWithPrefix(sessionv('table_prefix', 'modx_'));
    if ($count) {
        echo sprintf(
            "<p>%s collation have been changed to utf8mb4_general_ci. %d tables have been converted.</p>",
            $databaseConverted ? 'Database and tables' : 'Tables',
            $count
        );
    } else {
        echo "<p>utf8mb4_general_ciに変換されたテーブルはありません。</p>";
    }

    sessionv('*database_charset', 'utf8mb4');
    sessionv('*database_collation', 'utf8mb4_general_ci');

    $convert->updateConfigIncPhp();
    echo "<p>config.inc.php has been updated.</p>";
}

// インストーラが $_SESSION に書く作業用のキー（SSOT）。アップデート後にログインを保つとき、これだけを消す
// インストーラで $_SESSION に新しいキーを書くときは、ここにも足す
function installerSessionKeys()
{
    return array_merge([
        'test', 'currentAction', 'prevAction', 'install_language', 'is_upgradeable',
        'database_server', 'database_user', 'database_password', 'dbase', 'table_prefix',
        'database_collation', 'database_charset',
        'adminname', 'adminemail', 'adminpass', 'adminpassconfirm', 'adminpass_hash', 'managerlanguage',
        'chkagree', 'installdata',
        'config_defaults', 'convert_to_utf8mb4', 'offset_timezone_choice', 'install_log_path', 'installer_cleanup',
    ], EvoElementInstaller::TYPES);
}

// アップデートの終わり（成功・エラー・中断）に、管理画面のログインを保ったままインストーラの作業用の値だけを消し、作成時刻を更新する
// 権限は管理画面の次のリクエストで読み直される（accesscontrol.inc.php）
function keepManagerLoginAfterUpgrade()
{
    foreach (installerSessionKeys() as $key) {
        unset($_SESSION[$key]);
    }
    // config.inc.php の $lastInstallTime（書き込み済み）以上にして、次の画面で切られないようにする
    $_SESSION['modx.session.created.time'] = time();
}

function validateSessionValues() {
    $requiredKeys = sessionv('is_upgradeable')
    ? [
        'database_charset',
        'database_collation',
        'managerlanguage'
    ]
    : [
        'table_prefix',
        'adminname',
        'adminpass_hash',
        'adminemail',
        'database_charset',
        'database_collation',
        'managerlanguage'
    ];

    $missing = new stdClass();

    foreach ($requiredKeys as $key) {
        $value = sessionv($key, $missing);

        if ($value === $missing) {
            return false;
        }

        if ($value === '' || $value === null || $value === 0 || $value === '0') {
            return false;
        }
    }

    return true;
}

/**
 * テンプレート（config.inc.tpl）が env() で包んでいる変数と、その env() の名前（SSOT）
 *
 * @return array<string,string> 変数名 => env() の名前
 */
function configTemplateEnvNames()
{
    $names = [];
    $template = file_get_contents(MODX_SETUP_PATH . 'tpl/config.inc.tpl');
    preg_match_all('/^\$(\w+)\s*=\s*env\(\'(\w+)\'/m', $template, $m, PREG_SET_ORDER);
    foreach ($m as $row) {
        $names[$row[1]] = $row[2];
    }
    return $names;
}

/**
 * 設定ファイルのテンプレートの [+キー+] を、PHP のリテラルに置き換える。
 * 値は var_export() で出すので、引用符や \ や $ を含んでいても読み戻した値が変わらない。
 * strtr() で一度に置き換えるので、値の中のタグ風の文字列は置き換わらない。
 */
function buildConfigFile($template, array $values)
{
    $replacePairs = [];
    foreach ($values as $key => $value) {
        $replacePairs["[+{$key}+]"] = var_export($value, true);
    }
    return strtr($template, $replacePairs);
}

/**
 * 送られた管理者のパスワードを確かめ、通ればハッシュだけをセッション（adminpass_hash）に持つ。平文はセッションにも画面にも残さない。
 * 欄が空で、すでにハッシュがあれば（前の画面へ戻ってまた進んだとき）そのまま使う。入れた値が通らなければ、持っていたハッシュも捨てる。
 * 決まりは管理画面と同じ EvoPasswordPolicy（assets/docs/password-policy.md）
 *
 * @param bool $required 進むとき true（決まりに合わなければエラー文を返す）。戻るときは false（合ったときだけ持ち、エラーにしない）
 * @return string エラー文か ''
 */
function installerTakeAdminPassword($required)
{
    require_once MODX_CORE_PATH . 'password_policy.class.inc.php';
    $password = post_textvar('adminpass', '');
    $confirm = post_textvar('adminpassconfirm', '');
    if ($password === '') {
        return !$required || sessionv('adminpass_hash') ? '' : lang('alert_enter_adminpassword');
    }
    $error = installerAdminPasswordError($password, $confirm);
    // 入れた値が通らなければ、前に通ったものも捨てる（変えようとした値が断られたのに、前の値が黙って残らないように）
    sessionv('*adminpass_hash', $error === '' ? EvoPasswordPolicy::hash($password) : null);
    return $required ? $error : '';
}

/**
 * 管理者のパスワードが決まりに合わなければエラー文、合えば ''
 */
function installerAdminPasswordError($password, $confirm)
{
    if ($password !== $confirm) {
        return lang('alert_adminpassword_mismatch');
    }
    $reason = EvoPasswordPolicy::check($password, [
        (string) sessionv('adminname', ''),
        (string) sessionv('adminemail', ''),
    ]);
    if ($reason === '') {
        return '';
    }
    return sprintf(
        lang('password_error_' . $reason),
        EvoPasswordPolicy::MIN_LENGTH,
        EvoPasswordPolicy::MAX_BYTES,
        EvoPasswordPolicy::RECOMMENDED_LENGTH
    );
}

// インストールのログ（temp/logs/install/）。実行の段（instprocessor.php）と JSON の入口の両方から使う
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

function install_log_max_bytes()
{
    return 104857600;
}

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
