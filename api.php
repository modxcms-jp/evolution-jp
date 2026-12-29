<?php

/**
 * API の入口。/api/v1/…（sample.htaccess の規則がここへ渡す）か、api.php?route=/v1/… で開く。
 * 仕様は assets/docs/api.md
 */
define('MODX_API_MODE', true);
require __DIR__ . '/index.php';

// API モードでは DocumentParser が display_errors を変えないので、警告が JSON に混ざらないようにここで切る
ini_set('display_errors', '0');

// 本体のエラーハンドラー（DocumentParser::phpError()）は警告で HTML のエラーを出して止まるので、例外に変えて下の catch で JSON にする
set_error_handler(static function (int $level, string $message, string $file, int $line): bool {
    if (!(error_reporting() & $level) || in_array($level, [E_DEPRECATED, E_USER_DEPRECATED, E_USER_NOTICE], true)) {
        return false;
    }
    throw new ErrorException($message, 0, $level, $file, $line);
});

require_once MODX_CORE_PATH . 'api_router.class.inc.php';

try {
    evo()->getSettings();
    $router = new EvoApiRouter();
    (require MODX_CORE_PATH . 'api_routes.inc.php')($router);
    $response = $router->dispatch(
        serverv('REQUEST_METHOD', 'GET'),
        EvoApiRouter::pathFromRequest(serverv('REQUEST_URI', ''), MODX_BASE_URL, get_strvar('route'))
    );
} catch (Throwable $exception) {
    frontend_log_uncaught_throwable($exception);
    $response = EvoApiRouter::error(500, 'internal_error', 'The server encountered an error. Details were written to the system log.');
}

// ログインしていない利用者に、空のセッションの cookie を送らない
evo_drop_empty_front_session();

http_response_code($response['status']);
foreach ($response['headers'] as $name => $value) {
    header("{$name}: {$value}");
}
if ($response['body'] !== null) {
    header('Content-Type: application/json; charset=utf-8');
    if (serverv('REQUEST_METHOD') !== 'HEAD') {
        echo json_encode($response['body'], JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_INVALID_UTF8_SUBSTITUTE);
    }
}
