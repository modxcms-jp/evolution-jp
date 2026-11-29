<?php

class EvoLogger
{
    public const EMERGENCY = 'emergency';
    public const ALERT = 'alert';
    public const CRITICAL = 'critical';
    public const ERROR = 'error';
    public const WARNING = 'warning';
    public const NOTICE = 'notice';
    public const INFO = 'info';
    public const DEBUG = 'debug';

    private const SYSTEM_TYPE = 'system';
    private const DEFAULT_MAX_BYTES = 104857600;
    private const RECENT_EVENTS_MAX = 20;
    private const PURGE_MARKER_PREFIX = '.purged-';
    // 不正な UTF-8（EUC-JP や Shift_JIS のファイル名など）は U+FFFD に置き換えて、記録の中身を残す
    private const JSON_FLAGS = JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_INVALID_UTF8_SUBSTITUTE;
    private static string $runtimeTraceId = '';
    private static array $recentEvents = [];
    private static bool $purging = false;

    /** 重い順(RFC 5424 / PSR-3) */
    public const LEVELS = [
        self::EMERGENCY,
        self::ALERT,
        self::CRITICAL,
        self::ERROR,
        self::WARNING,
        self::NOTICE,
        self::INFO,
        self::DEBUG,
    ];

    public static function pushEvent(string $event, array $data = []): void
    {
        $entry = ['at_ms' => (int)(microtime(true) * 1000), 'event' => $event];
        if ($data !== []) {
            $entry['data'] = $data;
        }
        self::$recentEvents[] = $entry;
        if (count(self::$recentEvents) > self::RECENT_EVENTS_MAX) {
            array_shift(self::$recentEvents);
        }
    }

    /** @param mixed $message */
    public function emergency($message, array $context = []): void
    {
        $this->log(self::EMERGENCY, $message, $context);
    }

    /** @param mixed $message */
    public function alert($message, array $context = []): void
    {
        $this->log(self::ALERT, $message, $context);
    }

    /** @param mixed $message */
    public function critical($message, array $context = []): void
    {
        $this->log(self::CRITICAL, $message, $context);
    }

    /** @param mixed $message */
    public function error($message, array $context = []): void
    {
        $this->log(self::ERROR, $message, $context);
    }

    /** @param mixed $message */
    public function warning($message, array $context = []): void
    {
        $this->log(self::WARNING, $message, $context);
    }

    /** @param mixed $message */
    public function notice($message, array $context = []): void
    {
        $this->log(self::NOTICE, $message, $context);
    }

    /** @param mixed $message */
    public function info($message, array $context = []): void
    {
        $this->log(self::INFO, $message, $context);
    }

    /** @param mixed $message */
    public function debug($message, array $context = []): void
    {
        $this->log(self::DEBUG, $message, $context);
    }

    /**
     * @param mixed $level
     * @param mixed $message
     */
    public function log($level, $message, array $context = []): void
    {
        $level = $this->normalizeLevel($level);
        $fatalContext = $this->collectFatalContext($level, $context);
        $context = array_merge($context, $this->collectCommonContext());
        $context = array_merge($context, $this->collectDebugContext($level, $context));
        $context = array_merge($context, $fatalContext);
        $entry = [
            'timestamp' => $this->formatLogTimestamp(),
            'level' => $level,
            'message' => $this->normalizeMessage($message),
            'context' => $this->sanitizeValue($context),
        ];

        $logFile = $this->getLogFile(self::SYSTEM_TYPE);
        if ($logFile === '') {
            return;
        }
        $isFirstWriteOfDay = !is_file($logFile);
        $this->rotateIfNeeded($logFile);
        $this->writeLog($logFile, $entry);
        if ($isFirstWriteOfDay) {
            $this->purgeExpiredLogs();
        }
    }

    /**
     * 保存日数より前のシステムログを消す。日付が変わって最初の書き込みのあとに呼ぶ(1 日 1 回)。
     * 今日のファイルを書いたあとに動かすので、片付けの結果の記録(logEvent → log)は
     * 「最初の書き込み」にならず、再帰しない。失敗してもログの書き込みは止めない。
     */
    private function purgeExpiredLogs(): void
    {
        if (self::$purging) {
            return;
        }
        $keepDays = $this->getKeepDays();
        if ($keepDays <= 0) {
            return;
        }

        self::$purging = true;
        try {
            $root = MODX_BASE_PATH . 'temp/logs/' . self::SYSTEM_TYPE . '/';
            if (!$this->acquirePurgeMarker($root)) {
                return;
            }
            require_once __DIR__ . '/system_log.viewer.inc.php';
            SystemLogViewer::clear($root, SystemLogViewer::beforeForKeepDays($keepDays), true);
        } catch (Throwable $e) {
            $this->reportFailure('Failed to purge old system logs: ' . $e->getMessage());
        } finally {
            self::$purging = false;
        }
    }

    /**
     * 今日の片付けの目印のファイルを作れた要求だけが true。作れなかった要求は、別の要求が片付けるので何もしない。
     * 前の日までの目印はここで消す(溜めない)。
     */
    private function acquirePurgeMarker(string $root): bool
    {
        $name = self::PURGE_MARKER_PREFIX . date('Y-m-d');
        $handle = @fopen($root . $name, 'x');
        if ($handle === false) {
            return false;
        }
        fclose($handle);

        foreach (glob($root . self::PURGE_MARKER_PREFIX . '*') ?: [] as $path) {
            if (basename($path) !== $name) {
                @unlink($path);
            }
        }

        return true;
    }

    /** 保存日数。0 は消さない。設定がまだ読み込まれていないとき(null)も消さない */
    private function getKeepDays(): int
    {
        $configured = config('system_log_keep_days');
        if ($configured === null) {
            return 0;
        }

        return max(0, (int)$configured);
    }

    /** @param mixed $level */
    private function normalizeLevel($level): string
    {
        $level = strtolower((string)$level);
        if (!in_array($level, self::LEVELS, true)) {
            return self::INFO;
        }
        return $level;
    }

    /** @param mixed $message */
    private function normalizeMessage($message): string
    {
        if (is_scalar($message) || $message === null) {
            return (string)$message;
        }

        $json = json_encode($message, self::JSON_FLAGS);
        if ($json !== false) {
            return $json;
        }

        return print_r($message, true);
    }

    private function collectCommonContext(): array
    {
        $context = [
            'request' => [
                // 管理画面の一部の GET リンクは CSRF トークンを URL に含むため、値を伏せて記録する
                'url' => mask_csrf_token_in_uri(serverv('REQUEST_URI', '')),
                'method' => serverv('REQUEST_METHOD', ''),
                'ip' => serverv('REMOTE_ADDR', ''),
                'ua' => serverv('HTTP_USER_AGENT', ''),
            ],
            'request_started_at' => $this->formatRequestStartedAt(),
            'trace_id' => self::traceId(),
            'user' => $this->getCurrentUserId(),
        ];

        if (evo()) {
            if (isset(evo()->documentIdentifier) && evo()->documentIdentifier !== null && evo()->documentIdentifier !== '') {
                $context['document_identifier'] = evo()->documentIdentifier;
            }
            if (isset(evo()->documentMethod) && evo()->documentMethod !== null && evo()->documentMethod !== '') {
                $context['document_method'] = evo()->documentMethod;
            }
            if (isset(evo()->decoded_request_uri) && evo()->decoded_request_uri !== null && evo()->decoded_request_uri !== '') {
                $context['decoded_request_uri'] = evo()->decoded_request_uri;
            }
            if (is_object(evo()->event) && !empty(evo()->event->activePlugin)) {
                $context['active_plugin'] = evo()->event->activePlugin;
            }
            if (!empty(evo()->currentSnippet)) {
                $context['current_snippet'] = evo()->currentSnippet;
            }
        }

        return $context;
    }

    private function collectDebugContext(string $level, array $givenContext = []): array
    {
        if (!$this->shouldCollectTrace($level)) {
            return [];
        }

        $trace = $this->filterTrace(debug_backtrace(DEBUG_BACKTRACE_IGNORE_ARGS, 16));
        $caller = $this->findCaller($trace, $givenContext);
        $context = [
            'caller' => [
            'file' => $this->toRelativePath($caller['file'] ?? ''),
            'line' => (int)($caller['line'] ?? 0),
            ],
        ];
        if (!isset($givenContext['exception']) && !isset($givenContext['fatal'])) {
            $context['trace'] = $trace;
        }

        return $context;
    }

    /** 今の要求の trace_id。システムログの同じ要求の行すべてに入り、別のログ(管理操作ログなど)から引く手がかりになる */
    public static function traceId(): string
    {
        if (self::$runtimeTraceId !== '') {
            return self::$runtimeTraceId;
        }

        $requestId = self::normalizeIdentifier(serverv('HTTP_X_REQUEST_ID', ''));
        if ($requestId !== '') {
            self::$runtimeTraceId = $requestId;
            return self::$runtimeTraceId;
        }

        try {
            self::$runtimeTraceId = bin2hex(random_bytes(8));
        } catch (Throwable $e) {
            self::$runtimeTraceId = substr(md5(uniqid('', true)), 0, 16);
        }

        return self::$runtimeTraceId;
    }

    /** @param mixed $value */
    private static function normalizeIdentifier($value): string
    {
        $value = trim((string)$value);
        if ($value === '') {
            return '';
        }

        return substr(preg_replace('/[^a-zA-Z0-9._:-]/', '', $value) ?: '', 0, 128);
    }

    private function shouldCollectTrace(string $level): bool
    {
        return in_array($level, [
            self::EMERGENCY,
            self::ALERT,
            self::CRITICAL,
            self::ERROR,
        ], true);
    }

    private function findCaller(array $trace, array $givenContext = []): array
    {
        if (isset($givenContext['error']) && is_array($givenContext['error'])) {
            return [
                'file' => $givenContext['error']['file'] ?? '',
                'line' => (int)($givenContext['error']['line'] ?? 0),
            ];
        }
        if (isset($givenContext['exception']) && is_array($givenContext['exception'])) {
            return [
                'file' => $givenContext['exception']['file'] ?? '',
                'line' => (int)($givenContext['exception']['line'] ?? 0),
            ];
        }
        if (isset($givenContext['fatal']) && is_array($givenContext['fatal'])) {
            return [
                'file' => $givenContext['fatal']['file'] ?? '',
                'line' => (int)($givenContext['fatal']['line'] ?? 0),
            ];
        }

        foreach ($trace as $frame) {
            $file = $frame['file'] ?? '';
            if ($file === '') {
                continue;
            }
            return $frame;
        }

        return [];
    }

    private function filterTrace(array $trace): array
    {
        $frames = [];
        foreach ($trace as $frame) {
            if ($this->isLogInfrastructureFrame($frame)) {
                continue;
            }
            $frames[] = [
                'file' => $this->toRelativePath($frame['file'] ?? ''),
                'line' => (int)($frame['line'] ?? 0),
                'function' => $frame['function'] ?? '',
                'class' => $frame['class'] ?? '',
            ];
        }

        return $frames;
    }

    private function isLogInfrastructureFrame(array $frame): bool
    {
        $file = $this->toRelativePath($frame['file'] ?? '');
        $function = $frame['function'] ?? '';
        $class = $frame['class'] ?? '';

        if ($class === 'EvoLogger' || $file === 'manager/includes/logger.class.php') {
            return true;
        }

        return $class === 'DocumentParser' && in_array($function, [
            'logEvent',
            'messageQuit',
            'phpError',
        ], true);
    }

    private function getCurrentUserId(): int
    {
        if (!evo()) {
            return 0;
        }

        return (int)evo()->getLoginUserID();
    }

    private function formatLogTimestamp(): string
    {
        return date(DATE_ATOM);
    }

    private function formatRequestStartedAt(): string
    {
        return date(DATE_ATOM, request_time());
    }

    private function getLogFile(string $type): string
    {
        $type = preg_replace('/[^a-z0-9_-]/i', '', $type) ?: self::SYSTEM_TYPE;
        $dir = MODX_BASE_PATH . 'temp/logs/' . $type . '/' . date('Y/m') . '/';
        if (!$this->ensureLogDirectory($dir)) {
            return '';
        }

        return $dir . $type . '-' . date('Y-m-d') . '.log';
    }

    private function ensureLogDirectory(string $dir): bool
    {
        if (!is_dir($dir) && !mkdir($dir, 0775, true) && !is_dir($dir)) {
            $this->reportFailure('Failed to create log directory: ' . $this->toRelativePath($dir));
            return false;
        }

        if (!is_writable($dir)) {
            @chmod($dir, 0775);
        }
        if (!is_writable($dir)) {
            $this->reportFailure('System log directory is not writable: ' . $this->toRelativePath($dir));
            return false;
        }

        $root = MODX_BASE_PATH . 'temp/logs/';
        if (!is_dir($root)) {
            return true;
        }

        $htaccess = $root . '.htaccess';
        if (!is_file($htaccess) && is_writable($root)) {
            @file_put_contents($htaccess, "Require all denied\nDeny from all\n", LOCK_EX);
        }

        return true;
    }

    private function rotateIfNeeded(string $logFile): void
    {
        if (!is_file($logFile) || @filesize($logFile) < $this->getMaxBytes()) {
            return;
        }

        $dir = dirname($logFile);
        if (!is_writable($dir)) {
            $this->reportFailure('System log directory is not writable for rotation: ' . $this->toRelativePath($dir));
            return;
        }

        for ($i = 9; $i >= 1; $i--) {
            $source = "{$logFile}.{$i}";
            $target = $logFile . '.' . ($i + 1);
            if (is_file($source)) {
                @rename($source, $target);
            }
        }

        @rename($logFile, "{$logFile}.1");
    }

    private function getMaxBytes(): int
    {
        $configured = (int)config('system_log_max_bytes', self::DEFAULT_MAX_BYTES);
        return $configured > 0 ? $configured : self::DEFAULT_MAX_BYTES;
    }

    private function writeLog(string $logFile, array $logEntry): void
    {
        $json = json_encode($logEntry, self::JSON_FLAGS);
        if ($json === false) {
            $json = json_encode([
                'timestamp' => $this->formatLogTimestamp(),
                'level' => self::ERROR,
                'message' => 'Failed to encode system log entry.',
                'context' => [
                    'json_error' => json_last_error_msg(),
                    'request_started_at' => $this->formatRequestStartedAt(),
                ],
            ], self::JSON_FLAGS);
        }

        $jsonLine = $json . "\n";
        $jsonLine = str_replace(MODX_BASE_PATH, '{BASE_PATH}/', $jsonLine);
        $written = @file_put_contents($logFile, $jsonLine, FILE_APPEND | LOCK_EX);
        if ($written === false) {
            $this->reportFailure('Failed to write system log: ' . $this->toRelativePath($logFile));
        }
    }

    private function reportFailure(string $message): void
    {
        error_log($message);
    }

    private function collectFatalContext(string $level, array $givenContext): array
    {
        if (!in_array($level, [self::EMERGENCY, self::ALERT, self::CRITICAL], true)) {
            return [];
        }

        $result = ['recent_events' => self::$recentEvents];

        if (isset($givenContext['fatal']) && is_array($givenContext['fatal'])) {
            $result['fatal_fingerprint'] = self::buildFatalFingerprint(
                $givenContext['fatal']['type'] ?? 'fatal',
                $givenContext['fatal']['message'] ?? '',
                $givenContext['fatal']['file'] ?? '',
                (int)($givenContext['fatal']['line'] ?? 0)
            );
        } elseif (isset($givenContext['exception']) && is_array($givenContext['exception'])) {
            $result['fatal_fingerprint'] = self::buildFatalFingerprint(
                $givenContext['exception']['class'] ?? 'Exception',
                $givenContext['exception']['message'] ?? '',
                $givenContext['exception']['file'] ?? '',
                (int)($givenContext['exception']['line'] ?? 0)
            );
        }

        return $result;
    }

    private static function buildFatalFingerprint(string $type, string $message, string $file, int $line): string
    {
        $normFile = str_replace('\\', '/', $file);
        if (defined('MODX_BASE_PATH')) {
            $normFile = str_replace(str_replace('\\', '/', MODX_BASE_PATH), '', $normFile);
        }
        $normMsg = preg_replace('/0x[0-9a-fA-F]+/', '0x?', $message) ?? $message;
        $normMsg = preg_replace('/\b\d+\b/', 'N', $normMsg) ?? $normMsg;
        $normMsg = substr($normMsg, 0, 120);

        return substr(hash('sha256', $type . '|' . $normFile . '|' . $line . '|' . $normMsg), 0, 16);
    }

    /**
     * @param mixed $value
     * @return mixed
     */
    private function sanitizeValue($value)
    {
        if (is_array($value)) {
            foreach ($value as $key => $item) {
                $value[$key] = $this->sanitizeValue($item);
            }
            return $value;
        }

        if (is_string($value)) {
            return $this->toRelativePath($value);
        }

        if (is_scalar($value) || $value === null) {
            return $value;
        }

        return $this->normalizeMessage($value);
    }

    /** @param mixed $path */
    private function toRelativePath($path): string
    {
        if (!is_string($path) || $path === '') {
            return '';
        }

        $normalized = str_replace('\\', '/', $path);
        $base = str_replace('\\', '/', MODX_BASE_PATH);
        if (strpos($normalized, $base) === 0) {
            return ltrim(substr($normalized, strlen($base)), '/');
        }

        return str_replace(MODX_BASE_PATH, '{BASE_PATH}/', $path);
    }
}
