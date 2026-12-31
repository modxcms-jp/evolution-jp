<?php
include_once(__DIR__ . '/helpers.php');
include_once(__DIR__ . '/initialize.functions.inc.php');

init::fix_favicon_req();
init::check_phpvar();
init::fix_request_time();
init::fix_document_root();
init::fix_script_name();
init::fix_server_addr();
init::fix_ssl();

// automatically assign base_path and base_url
if (!defined('MODX_BASE_PATH')) {
    include dirname(__DIR__, 2) . '/define-path.php';
}
$dotenvFile = MODX_BASE_PATH . '.env';
if (is_file($dotenvFile)) {
    require_once __DIR__ . '/dotenv-loader.php';
    $dotenv = new Dotenv($dotenvFile);
    $dotenv->load();
}
if (!defined('MODX_BASE_URL')) {
    define('MODX_BASE_URL', init::get_base_url(MODX_BASE_PATH));
}
if (!defined('MODX_SITE_URL')) {
    define('MODX_SITE_URL', init::get_site_url(MODX_BASE_URL));
}
if (!defined('MODX_CORE_PATH')) {
    define('MODX_CORE_PATH', str_replace('\\', '/', __DIR__) . '/');
}

if (!defined('MODX_MANAGER_PATH')) {
    define('MODX_MANAGER_PATH', MODX_BASE_PATH . 'manager/');
}
if (!defined('MODX_MANAGER_URL')) {
    define('MODX_MANAGER_URL', MODX_SITE_URL . init::manager_url_name() . '/');
}
// 管理画面の素材（CSS・JS・画像）の URL。MODX_MANAGER_URL は画面の URL で、素材はその下にあるとは限らない
if (!defined('MODX_MANAGER_ASSET_URL')) {
    define('MODX_MANAGER_ASSET_URL', MODX_BASE_URL . 'manager/');
}

// 管理画面の URL を変えたサイトでは、元の manager/ の入口を閉じる。ブラウザが直接開く manager/ の PHP は、どれもここを通る
// （名前を変えた URL からは、SCRIPT_NAME が index.php になる。assets/ の下から管理画面を起動するもの・インストーラー・CLI は対象外）
if (PHP_SAPI !== 'cli'
    && strpos(serverv('SCRIPT_NAME', ''), MODX_BASE_URL . 'manager/') === 0
    && init::manager_url_name() !== 'manager') {
    http_response_code(404);
    exit;
}

require_once(MODX_CORE_PATH . 'version.inc.php');

if (defined('IN_MANAGER_MODE')) {
    init::init_mgr();
    include_once(__DIR__ . '/csrf_token.php');
}

error_reporting(E_ALL & ~E_NOTICE);

// config.inc.php・extra.config.php はこのあとに読まれるので、サイトが setlocale() で上書きできる
setlocale(LC_TIME, 'ja_JP.UTF-8');

if (!defined('MODX_API_MODE')) {
    set_parser_mode();
}
if (!defined('MODX_SESSIONLESS') && session_id() === '' && php_sapi_name() !== 'cli') {
    startCMSSession();
}
