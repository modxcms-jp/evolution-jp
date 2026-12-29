<?php

/**
 * API の入口。/api/v1/…（sample.htaccess の規則がここへ渡す）か、api.php?route=/v1/… で開く。
 * 仕様は assets/docs/api.md
 */
define('MODX_API_MODE', true);
require __DIR__ . '/index.php';

// API モードでは DocumentParser が display_errors を変えないので、警告が JSON に混ざらないようにここで切る
ini_set('display_errors', '0');

require_once MODX_CORE_PATH . 'api_router.class.inc.php';

$sendApiResponse = static function (array $response): void {
    // ログインしていない利用者に、空のセッションの cookie を送らない
    evo_drop_empty_front_session();
    http_response_code($response['status']);
    foreach ($response['headers'] as $name => $value) {
        header("{$name}: {$value}");
    }
    if ($response['body'] === null) {
        return;
    }
    header('Content-Type: application/json; charset=utf-8');
    if (serverv('REQUEST_METHOD') !== 'HEAD') {
        echo json_encode($response['body'], JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_INVALID_UTF8_SUBSTITUTE);
    }
};
$sendApiError = static function () use ($sendApiResponse): void {
    $sendApiResponse(EvoApiRouter::error(500, 'internal_error', 'The server encountered an error. Details were written to the system log.'));
};
// SQL の失敗・PHP の警告・エレメントの中の例外は、本体が記録したあとここへ来る
evo()->errorResponder = $sendApiError;

try {
    evo()->getSettings();
    if (!evo()->config('api_enabled')) {
        $sendApiResponse(EvoApiRouter::error(403, 'api_disabled', 'The API is disabled on this site.'));
        return;
    }
    if (!evo()->config('site_status')) {
        $sendApiResponse(EvoApiRouter::error(503, 'site_unavailable', 'The site is currently unavailable.'));
        return;
    }
    $router = new EvoApiRouter();
    (require MODX_CORE_PATH . 'api_routes.inc.php')($router);
    $sendApiResponse($router->dispatch(
        serverv('REQUEST_METHOD', 'GET'),
        EvoApiRouter::pathFromRequest(serverv('REQUEST_URI', ''), MODX_BASE_URL, get_strvar('route'))
    ));
} catch (Throwable $exception) {
    frontend_log_uncaught_throwable($exception);
    $sendApiError();
}
