<?php

/**
 * API の入口。/api/v1/…（index.php がここへ渡す）か、api.php?route=/v1/… で開く。
 * 仕様は assets/docs/api.md
 */
define('MODX_API_MODE', true);
// セッションを始めない。$_SESSION は、この要求の中だけの配列
define('MODX_SESSIONLESS', true);
$_SESSION = [];
// 途中の出力や exit で終わる処理の出力を、応答の前に捨てられるように控える
$outerBufferLevel = ob_get_level();
ob_start();
require __DIR__ . '/index.php';

// API モードでは DocumentParser が display_errors を変えないので、警告が JSON に混ざらないようにここで切る
ini_set('display_errors', '0');

require_once MODX_CORE_PATH . 'api_router.class.inc.php';

$responded = false;
$sendApiResponse = static function (array $response) use (&$responded, $outerBufferLevel): void {
    $responded = true;
    while (ob_get_level() > $outerBufferLevel) {
        ob_end_clean();
    }
    // 外側の控え（output_buffering・zlib.output_compression）は、中身だけを捨てて残す
    if (ob_get_level() > 0) {
        ob_clean();
    }
    http_response_code($response['status']);
    header('Cache-Control: no-store');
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
// プラグインなどが画面の警告で止めたとき
evo()->alertResponder = static function (string $message) use ($sendApiResponse): void {
    $sendApiResponse(EvoApiRouter::error(422, 'rejected', $message));
};
// exit や Fatal error で、応答を返さずに終わったとき。200 の HTML や転送にしない
register_shutdown_function(static function () use (&$responded, $sendApiError): void {
    if ($responded) {
        return;
    }
    $lastError = error_get_last();
    // 途中で足されたヘッダー（Location・Content-Disposition など）を残さない
    header_remove();
    $sendApiError();
    // 認証なしの要求でも起きるので、管理者へのメール（既定はエラー）にならない警告で残す。Fatal error は frontend_log_shutdown_fatal() が別に残す
    evo()->logEvent(0, 2, 'The API request ended without a response.', 'API', [
        'method' => serverv('REQUEST_METHOD'),
        'uri' => serverv('REQUEST_URI'),
        'last_error' => $lastError,
    ]);
});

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
    $router = new EvoApiRouter(static function (): bool {
        require_once MODX_CORE_PATH . 'api_token.class.inc.php';
        return EvoApiToken::authenticate();
    });
    (require MODX_CORE_PATH . 'api_routes.inc.php')($router);
    $sendApiResponse($router->dispatch(
        serverv('REQUEST_METHOD', 'GET'),
        EvoApiRouter::pathFromRequest(serverv('REQUEST_URI', ''), MODX_BASE_URL, get_strvar('route'))
    ));
} catch (Throwable $exception) {
    frontend_log_uncaught_throwable($exception);
    $sendApiError();
}
