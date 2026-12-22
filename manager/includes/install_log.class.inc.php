<?php

require_once __DIR__ . '/log_file.class.inc.php';

/**
 * インストールのログ（temp/logs/install/YYYY/MM/）の書き手。Web のインストーラー・アップデーター（install/）が使う。
 * ファイルの名前と形はシステムログと同じ（EvoLogFile。assets/docs/file-storage.md の「ログのファイルの形」）。
 * システムログ（evo()->logEvent()）は設定が空で DB につながっていると設定を読みに行くので、表を作る前から書けるこちらを使う
 */
final class EvoInstallLog
{
    private const MAX_BYTES = 104857600;

    private static $handlersRegistered = false;

    /**
     * 今日のログのファイル。用意できなければ ''
     */
    public static function path(): string
    {
        return self::append('')[0];
    }

    /**
     * 1 行を書く（`[YYYY-MM-DD HH:MM:SS] <文> <文脈の JSON>`）。書けなければ PHP のエラーログに書く
     */
    public static function write(string $message, array $context = []): void
    {
        $entry = self::entry(date('Y-m-d H:i:s'), $message, $context);
        if (!self::append($entry)[1]) {
            error_log($entry);
        }
    }

    /**
     * 1 行の記録。文脈は JSON（Unicode と / はそのまま）、JSON にできなければ var_export() の形
     */
    public static function entry(string $timestamp, string $message, array $context = []): string
    {
        $entry = "[{$timestamp}] {$message}";
        if ($context) {
            $encoded = json_encode($context, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
            $entry .= $encoded !== false ? " {$encoded}" : ' ' . var_export($context, true);
        }
        return $entry . PHP_EOL;
    }

    /**
     * PHP のエラー・捕まえていない例外・致命的なエラーを、このログに書く受け手を付ける（2 回目からは何もしない）。
     * エラーは記録したあと PHP の既定の処理にも渡す
     */
    public static function registerErrorHandlers(): void
    {
        if (self::$handlersRegistered) {
            return;
        }
        self::$handlersRegistered = true;

        set_error_handler(static function ($severity, $message, $file = '', $line = 0) {
            if (!(error_reporting() & $severity)) {
                return false;
            }
            self::write('PHP error triggered during installation', [
                'severity' => self::levelName($severity),
                'message' => $message,
                'file' => $file,
                'line' => $line,
            ]);
            return false;
        });

        set_exception_handler(static function ($exception) {
            self::write('Uncaught exception during installation', [
                'message' => $exception->getMessage(),
                'file' => $exception->getFile(),
                'line' => $exception->getLine(),
                'code' => $exception->getCode(),
            ]);
        });

        register_shutdown_function(static function () {
            $error = error_get_last();
            if (!$error) {
                return;
            }
            $fatalTypes = [E_ERROR, E_PARSE, E_CORE_ERROR, E_COMPILE_ERROR, E_USER_ERROR];
            if (!in_array($error['type'], $fatalTypes, true)) {
                return;
            }
            self::write('Fatal error during installation', [
                'severity' => self::levelName($error['type']),
                'message' => $error['message'],
                'file' => $error['file'],
                'line' => $error['line'],
            ]);
        });
    }

    /**
     * ログの用意（ファイルを回す）から追記までを、EvoLogFile の鍵の中で行う。[パス, 書けたか]
     */
    private static function append(string $entry): array
    {
        $root = rtrim(MODX_BASE_PATH, '/') . '/temp/logs/install/';
        $directory = $root . date('Y/m') . '/';
        if (!is_dir($directory)) {
            @mkdir($directory, 0775, true);
        }
        self::ensureLogsHtaccess();

        $result = EvoLogFile::append($directory, 'install', date('Y-m-d'), self::MAX_BYTES, $root . '.lock', $entry);
        return [$result[2] ? $result[0] : '', $result[2]];
    }

    private static function ensureLogsHtaccess(): void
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

    private static function levelName(int $severity): string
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
            E_USER_DEPRECATED => 'E_USER_DEPRECATED',
        ];
        return $map[$severity] ?? 'E_' . $severity;
    }
}
