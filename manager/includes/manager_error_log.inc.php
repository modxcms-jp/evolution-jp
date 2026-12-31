<?php
// 管理画面で捕まえられなかった例外と Fatal を、システムログに残して画面に出す関数。manager/index.php から読み込む。

function manager_system_log_manager_action(): array
{
    static $actions = null;

    if ($actions === null) {
        $actions = [];
        if (is_file(MODX_CORE_PATH . 'actionlist.inc.php')) {
            include_once MODX_CORE_PATH . 'actionlist.inc.php';
            $actions = globalv('action_list', []);
        }
    }

    $action = (int)(manager()->action ?? 0);

    return [
        'id' => $action,
        'name' => $actions[$action] ?? '',
    ];
}

function manager_system_log_trace(array $trace): array
{
    $frames = [];
    foreach ($trace as $frame) {
        $frames[] = [
            'file' => $frame['file'] ?? '',
            'line' => (int)($frame['line'] ?? 0),
            'function' => $frame['function'] ?? '',
            'class' => $frame['class'] ?? '',
        ];
    }

    return $frames;
}

function manager_log_uncaught_throwable(Throwable $exception): void
{
    try {
        $logger = new EvoLogger();
        $logger->critical($exception->getMessage(), [
            'source' => 'Manager action',
            'exception' => [
                'class' => get_class($exception),
                'message' => $exception->getMessage(),
                'file' => $exception->getFile(),
                'line' => $exception->getLine(),
                'trace' => manager_system_log_trace($exception->getTrace()),
            ],
            'manager_action' => manager_system_log_manager_action(),
            'memory_limit' => ini_get('memory_limit'),
            'memory_usage' => memory_get_usage(),
            'memory_peak_usage' => memory_get_peak_usage(),
            'cache_status' => 'n/a',
        ]);
    } catch (Throwable $loggingException) {
        error_log('Failed to write uncaught throwable to system log: ' . $loggingException->getMessage());
    }
}

// 実行を止めた Fatal（error_get_last() の値）。Fatal で終わったのでなければ null
function manager_last_fatal_error(): ?array
{
    $error = error_get_last();
    if (!is_array($error)) {
        return null;
    }

    $fatalTypes = [
        E_ERROR,
        E_PARSE,
        E_CORE_ERROR,
        E_COMPILE_ERROR,
    ];
    return in_array((int)($error['type'] ?? 0), $fatalTypes, true) ? $error : null;
}

function manager_log_shutdown_fatal(): void
{
    $error = manager_last_fatal_error();
    // 画面からのアップデート（a=313）は、本体のファイルが入れ替わっている途中かもしれない。
    // ここでは何も読まず、後に動く online_update.processor.php の終了時の処理が、元に戻してから記録する
    if ($error === null || (int)(manager()->action ?? 0) === 313) {
        return;
    }

    // メモリ不足の Fatal でも案内を出せるよう、ログの値は上げる前に取り、使用量に余裕を足す
    $memoryLimitBefore = ini_get('memory_limit');
    manager_extend_memory_limit_for_shutdown();

    try {
        $file = (string)($error['file'] ?? '');
        $line = (int)($error['line'] ?? 0);
        $source = manager_read_source_line($file, $line);

        $logger = new EvoLogger();
        $logger->critical((string)($error['message'] ?? 'Fatal error'), [
            'source' => 'Manager shutdown',
            'fatal' => [
                'type' => manager_system_log_error_type((int)($error['type'] ?? 0)),
                'number' => (int)($error['type'] ?? 0),
                'message' => (string)($error['message'] ?? ''),
                'file' => $file,
                'line' => $line,
                'source' => $source,
            ],
            'manager_action' => manager_system_log_manager_action(),
            'memory_limit' => $memoryLimitBefore,
            'memory_usage' => memory_get_usage(),
            'memory_peak_usage' => memory_get_peak_usage(),
            'cache_status' => 'n/a',
        ]);
    } catch (Throwable $loggingException) {
        error_log('Failed to write fatal error to system log: ' . $loggingException->getMessage());
    }

    manager_render_shutdown_fatal();
}

function manager_extend_memory_limit_for_shutdown(): void
{
    if (ini_get('memory_limit') === '-1') {
        return;
    }
    $target = memory_get_usage(true) + 32 * 1024 * 1024;
    if ($target > ini_size_to_bytes(ini_get('memory_limit'))) {
        ini_set('memory_limit', (string)$target);
    }
}

// Fatal のときの画面。権限のある人には PHP の標準の表示が詳細として出ているので、セーフモードのボタンだけ足す
function manager_render_shutdown_fatal(): void
{
    try {
        if (globalv('isRawSystemLogRequest') || !evo() || !evo()->isLoggedin()) {
            return;
        }
        if (!headers_sent()) {
            http_response_code(500);
        }
        echo manager_error_guide_applies() ? manager_error_guide_html() : manager_safe_mode_button_html();
    } catch (Throwable $e) {
        error_log('Failed to render fatal error guide: ' . $e->getMessage());
    }
}

function manager_system_log_error_type(int $type): string
{
    $types = [
        E_ERROR => 'ERROR',
        E_PARSE => 'PARSING ERROR',
        E_CORE_ERROR => 'CORE ERROR',
        E_CORE_WARNING => 'CORE WARNING',
        E_COMPILE_ERROR => 'COMPILE ERROR',
        E_COMPILE_WARNING => 'COMPILE WARNING',
    ];

    return $types[$type] ?? '';
}

function manager_read_source_line(string $file, int $line): string
{
    if ($file === '' || $line <= 0 || !is_readable($file)) {
        return '';
    }

    try {
        $sourceFile = new SplFileObject($file, 'r');
        $sourceFile->seek($line - 1);
        return (string)$sourceFile->current();
    } catch (Throwable $e) {
        return '';
    }
}

function manager_render_uncaught_error(Throwable $exception, bool $isRawSystemLogRequest): void
{
    if ($isRawSystemLogRequest) {
        if (!headers_sent()) {
            http_response_code(500);
            header(sprintf('Content-Type: application/json; charset=%s', config('modx_charset', 'utf-8')));
        }
        echo json_encode([
            'success' => false,
            'message' => 'A fatal manager error occurred. See the system log for details.',
            'exception' => [
                'class' => get_class($exception),
            ],
        ], JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
        return;
    }

    if (!headers_sent()) {
        http_response_code(500);
    }

    if (manager_error_guide_applies()) {
        echo manager_error_guide_html();
        return;
    }

    $message = hsc(str_replace(MODX_BASE_PATH, '{BASE_PATH}/', $exception->getMessage()));
    $file = hsc(str_replace(MODX_BASE_PATH, '{BASE_PATH}/', $exception->getFile()));
    $line = (int)$exception->getLine();
    $source = hsc(manager_read_source_line($exception->getFile(), $line));
    $action = manager_system_log_manager_action();
    $requestUri = hsc(serverv('REQUEST_URI', ''));
    $referer = hsc(serverv('HTTP_REFERER', ''));
    $userAgent = hsc(serverv('HTTP_USER_AGENT', ''));
    $ip = hsc(serverv('REMOTE_ADDR', ''));

    echo manager_safe_mode_button_html();
    echo '<div role="alert">';
    echo '<h3 style="color:red">&laquo; MODX Manager Error &raquo;</h3>';
    echo '<p>MODX encountered the following error while processing the manager request:</p>';
    echo '<p><b style="color:red;">&laquo; Uncaught ' . hsc(get_class($exception)) . ' &raquo;</b></p>';
    echo '<p><b>PHP error debug</b></p>';
    if ($message !== '') {
        echo '<div style="font-weight:bold;border:1px solid #ccc;padding:8px;color:#333;background-color:#ffffcd;">Error : ' . $message . '</div>';
    }
    echo '<table border="0" cellpadding="1" cellspacing="0">';
    echo '<tr><td valign="top">ErrorType[num] : </td><td>UNCAUGHT EXCEPTION[' . hsc(get_class($exception)) . ']</td></tr>';
    echo '<tr><td valign="top">File : </td><td>' . $file . '</td></tr>';
    echo '<tr><td valign="top">Line : </td><td>' . $line . '</td></tr>';
    if ($source !== '') {
        echo '<tr><td valign="top">Source : </td><td><code>' . $source . '</code></td></tr>';
    }
    echo '<tr><td colspan="2"><b>Basic info</b></td></tr>';
    echo '<tr><td valign="top">REQUEST_URI : </td><td>' . $requestUri . '</td></tr>';
    echo '<tr><td valign="top">Manager action : </td><td>' . (int)$action['id'] . ' - ' . hsc($action['name']) . '</td></tr>';
    echo '<tr><td valign="top">Referer : </td><td>' . $referer . '</td></tr>';
    echo '<tr><td valign="top">User Agent : </td><td>' . $userAgent . '</td></tr>';
    echo '<tr><td valign="top">IP : </td><td>' . $ip . '</td></tr>';
    echo '</table>';
    echo '<p><b>Backtrace</b></p>';
    echo '<table border="0" cellpadding="1" cellspacing="0">';
    foreach (manager_system_log_trace($exception->getTrace()) as $index => $frame) {
        $traceFile = hsc(str_replace(MODX_BASE_PATH, '{BASE_PATH}/', $frame['file']));
        $traceLine = (int)$frame['line'];
        $traceCall = hsc(trim(($frame['class'] ? $frame['class'] . '::' : '') . $frame['function']));
        echo '<tr><td valign="top">' . ($index + 1) . '&nbsp;</td><td>' . $traceCall . '()<br />' . $traceFile . ' on line ' . $traceLine . '</td></tr>';
    }
    echo '</table>';
    echo '</div>';
}
