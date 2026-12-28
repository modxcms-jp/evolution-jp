<?php

if (php_sapi_name() !== 'cli') {
    exit('CLI only.');
}

if (!defined('EVO_CLI')) {
    define('EVO_CLI', true);
}
if (!defined('MODX_API_MODE')) {
    define('MODX_API_MODE', true);
}

if (!isset($_SERVER['REQUEST_TIME_FLOAT'])) {
    $_SERVER['REQUEST_TIME_FLOAT'] = microtime(true);
}
if (!isset($_SERVER['REQUEST_TIME'])) {
    $_SERVER['REQUEST_TIME'] = time();
}
if (!isset($_SERVER['SCRIPT_NAME'])) {
    $_SERVER['SCRIPT_NAME'] = '/evo.php';
}
if (!isset($_SERVER['REQUEST_URI'])) {
    $_SERVER['REQUEST_URI'] = '/evo.php';
}
if (!isset($_SERVER['SERVER_NAME'])) {
    $_SERVER['SERVER_NAME'] = 'localhost';
}
if (!isset($_SERVER['HTTP_HOST'])) {
    $_SERVER['HTTP_HOST'] = 'localhost';
}
if (!isset($_SERVER['SERVER_PORT'])) {
    $_SERVER['SERVER_PORT'] = '80';
}
if (!isset($_SERVER['REQUEST_METHOD'])) {
    $_SERVER['REQUEST_METHOD'] = 'CLI';
}

if (getenv('EVO_CLI_IMPORT') === '1') {
    define('EVO_CLI_IMPORT', true);
}

$basePath = dirname(__DIR__, 3) . '/';
$definePath = $basePath . 'define-path.php';
if (!defined('MODX_BASE_PATH')) {
    if (!is_file($definePath)) {
        fwrite(STDERR, "define-path.php not found: {$definePath}\n");
        exit(1);
    }
    require_once $definePath;
}

if (!defined('MODX_BASE_URL')) {
    define('MODX_BASE_URL', '/');
}
if (!defined('MODX_SITE_URL')) {
    define('MODX_SITE_URL', 'http://localhost/');
}

if (is_file(MODX_BASE_PATH . 'autoload.php')) {
    include_once MODX_BASE_PATH . 'autoload.php';
}

if (!extension_loaded('pdo_mysql')) {
    fwrite(STDERR, "PHP extension 'pdo_mysql' is not available. Run `php evo.php` inside the app container.\n");
    exit(1);
}

if (!extension_loaded('mbstring')) {
    fwrite(STDERR, "PHP extension 'mbstring' is not available. Run `php evo.php` inside the app container.\n");
    exit(1);
}

include_once MODX_BASE_PATH . 'manager/includes/document.parser.class.inc.php';
$modx = new DocumentParser;
$modx->mstart = memory_get_usage();
$modx->error_reporting = 1;
// install は DB につながずに起動する（evo.php が EVO_CLI_INSTALL を決める）。設定はインストールのあとにできる
if (!defined('EVO_CLI_INSTALL')) {
    $modx->getSettings();
}

define('EVO_CLI_PATH', __DIR__ . '/');
define('EVO_CLI_COMMANDS_PATH', EVO_CLI_PATH . 'commands/');
require_once EVO_CLI_PATH . 'cli-helpers.php';
