<?php

require_once __DIR__ . '/version_requirement.class.inc.php';

/** 取得したものを、ファイルへ書けなかった */
final class EvoReleaseWriteFailure extends RuntimeException
{
}

/**
 * GitHub のリリースの一覧の取得と、取るリリースの選び方。system:upgrade と新しいバージョンの知らせが使う。
 * GitHub に届く値に、サイトの URL やバージョンを入れない
 */
final class EvoReleaseSource
{
    public const API_URL = 'https://api.github.com/repos/modxcms-jp/evolution-jp/';

    public const USER_AGENT = 'Evolution CMS JP';

    /** 本体のバージョンやタグから、系列（先頭の 2 つの数）を返す。数字で始まらなければ空文字 */
    public static function series(string $version): string
    {
        $core = EvoVersionRequirement::coreVersion($version);
        if ($core === '') {
            return '';
        }
        return implode('.', array_slice(explode('.', $core), 0, 2));
    }

    /**
     * リリースの一覧（GitHub API の releases）から、今のバージョンと同じ系列の、今より新しい最新のものを選ぶ。無ければ null。
     * 対象はタグが release- で始まる正式版（下書き・プレリリースを除く）
     */
    public static function pick(array $releases, string $current): ?array
    {
        return self::newest($releases, $current, true);
    }

    /** pick() の別の系列の版。今のバージョンより新しいものだけ */
    public static function newestOfOtherSeries(array $releases, string $current): ?array
    {
        return self::newest($releases, $current, false);
    }

    private static function newest(array $releases, string $current, bool $sameSeries): ?array
    {
        $currentSeries = self::series($current);
        $currentVersion = EvoVersionRequirement::withoutJ($current);
        $picked = null;
        $pickedVersion = '';
        foreach ($releases as $release) {
            if (!is_array($release) || !empty($release['draft']) || !empty($release['prerelease'])) {
                continue;
            }
            $tag = isset($release['tag_name']) ? (string) $release['tag_name'] : '';
            if (strpos($tag, 'release-') !== 0) {
                continue;
            }
            $version = EvoVersionRequirement::withoutJ($tag);
            if (!preg_match('/^[0-9]+(?:\.[0-9]+){1,2}$/', $version) || (self::series($version) === $currentSeries) !== $sameSeries) {
                continue;
            }
            if (version_compare($version, $currentVersion) <= 0) {
                continue;
            }
            if ($picked === null || version_compare($version, $pickedVersion) > 0) {
                $picked = $release;
                $pickedVersion = $version;
            }
        }
        return $picked;
    }

    /** 応答のヘッダーのうち、最後の状態の行の番号。無ければ 0 */
    public static function status(array $headers): int
    {
        $status = 0;
        foreach ($headers as $line) {
            if (preg_match('#^HTTP/\S+\s+([0-9]{3})#', (string) $line, $m)) {
                $status = (int) $m[1];
            }
        }
        return $status;
    }

    /** 応答のヘッダーのうち、最後の HTTP/ の状態の行（最後のヘッダー行ではない）。無ければ 'no response' */
    public static function statusLine(array $headers): string
    {
        $line = 'no response';
        foreach ($headers as $header) {
            if (strpos((string) $header, 'HTTP/') === 0) {
                $line = trim((string) $header, "\r\n");
            }
        }
        return $line;
    }

    /**
     * GET する。$saveTo があればファイルへ直接書き（メモリに載せない）、無ければ本文を返す。
     * allow_url_fopen と https のストリームが使えなければ curl で取る。
     * 状態が 200 でなければ、状態の行と本文の先頭 200 文字を添えて RuntimeException を投げる（例外の番号は状態の番号）。
     * $saveTo へ書けなければ EvoReleaseWriteFailure
     */
    public static function get(string $url, ?string $saveTo = null, int $timeout = 60): string
    {
        if (ini_get('allow_url_fopen') && in_array('https', stream_get_wrappers(), true)) {
            return self::getByStream($url, $saveTo, $timeout);
        }
        if (function_exists('curl_init')) {
            return self::getByCurl($url, $saveTo, $timeout);
        }
        throw new RuntimeException('Cannot connect over https: neither allow_url_fopen with the https stream (openssl) nor curl is available.');
    }

    /** リリースの一覧（新しい順の 100 件）。応答を読めなければ UnexpectedValueException */
    public static function releases(int $timeout = 60): array
    {
        $releases = json_decode(self::get(self::API_URL . 'releases?per_page=100', null, $timeout), true);
        if (!is_array($releases)) {
            throw new UnexpectedValueException('Unexpected response from GitHub (releases).');
        }
        return $releases;
    }

    /** release- で始まるタグから、画面に出すバージョンを返す */
    public static function tagVersion(string $tag): string
    {
        return substr($tag, strlen('release-'));
    }

    /** リリースノートの URL */
    public static function notesUrl(string $tag): string
    {
        return 'https://github.com/modxcms-jp/evolution-jp/releases/tag/' . rawurlencode($tag);
    }

    private static function getByStream(string $url, ?string $saveTo, int $timeout): string
    {
        // PHP 7.4 の既定の HTTP/1.0 では、Content-Length の無い応答の本文が途中で切れることがある。
        // 1.1 にして、読み終わりが分かるように接続は閉じてもらう
        $context = stream_context_create([
            'http' => [
                'method' => 'GET',
                'protocol_version' => 1.1,
                'header' => 'User-Agent: ' . self::USER_AGENT . "\r\nAccept: application/vnd.github+json\r\nConnection: close\r\n",
                'timeout' => $timeout,
                'ignore_errors' => true,
            ],
        ]);
        $stream = fopen($url, 'rb', false, $context);
        if ($stream === false) {
            throw new RuntimeException("Could not connect to {$url}");
        }
        $meta = stream_get_meta_data($stream);
        $headers = isset($meta['wrapper_data']) && is_array($meta['wrapper_data']) ? $meta['wrapper_data'] : [];
        if (self::status($headers) !== 200) {
            $body = (string) stream_get_contents($stream, 200);
            fclose($stream);
            throw self::failed($url, $headers, $body);
        }
        if ($saveTo === null) {
            $body = stream_get_contents($stream);
            fclose($stream);
            return (string) $body;
        }
        $out = self::openForWrite($saveTo);
        try {
            $copied = stream_copy_to_stream($stream, $out);
        } catch (ErrorException $e) {
            // 呼ぶ側が警告を例外に変えているとき。読み込みの失敗はそのまま投げ、書き込みの失敗だけを分ける
            if (stripos($e->getMessage(), 'write of') === false) {
                throw $e;
            }
            throw new EvoReleaseWriteFailure($e->getMessage(), 0, $e);
        }
        fclose($stream);
        if (!fclose($out) || $copied === false) {
            throw new EvoReleaseWriteFailure("Could not write {$saveTo}");
        }
        return '';
    }

    /** @return resource */
    private static function openForWrite(string $path)
    {
        try {
            $out = fopen($path, 'wb');
        } catch (ErrorException $e) {
            throw new EvoReleaseWriteFailure($e->getMessage(), 0, $e);
        }
        if ($out === false) {
            throw new EvoReleaseWriteFailure("Could not write {$path}");
        }
        return $out;
    }

    private static function getByCurl(string $url, ?string $saveTo, int $timeout): string
    {
        $headers = [];
        $ch = curl_init($url);
        curl_setopt($ch, CURLOPT_USERAGENT, self::USER_AGENT);
        curl_setopt($ch, CURLOPT_HTTPHEADER, ['Accept: application/vnd.github+json']);
        curl_setopt($ch, CURLOPT_CONNECTTIMEOUT, $timeout);
        curl_setopt($ch, CURLOPT_TIMEOUT, $timeout);
        // zip の取得は別のホストへ移るので、リダイレクトをたどる。経路は https に限る
        curl_setopt($ch, CURLOPT_FOLLOWLOCATION, true);
        if (defined('CURLOPT_PROTOCOLS_STR')) {
            curl_setopt($ch, CURLOPT_PROTOCOLS_STR, 'https');
            curl_setopt($ch, CURLOPT_REDIR_PROTOCOLS_STR, 'https');
        } else {
            curl_setopt($ch, CURLOPT_PROTOCOLS, CURLPROTO_HTTPS);
            curl_setopt($ch, CURLOPT_REDIR_PROTOCOLS, CURLPROTO_HTTPS);
        }
        curl_setopt($ch, CURLOPT_HEADERFUNCTION, static function ($ch, $line) use (&$headers) {
            $headers[] = $line;
            return strlen($line);
        });
        $out = null;
        if ($saveTo === null) {
            curl_setopt($ch, CURLOPT_RETURNTRANSFER, true);
        } else {
            $out = self::openForWrite($saveTo);
            curl_setopt($ch, CURLOPT_FILE, $out);
        }
        $body = curl_exec($ch);
        $error = $body === false ? curl_error($ch) : '';
        $writeFailed = curl_errno($ch) === CURLE_WRITE_ERROR;
        unset($ch);
        if ($out !== null && !fclose($out) && $error === '') {
            throw new EvoReleaseWriteFailure("Could not write {$saveTo}");
        }
        if ($writeFailed) {
            throw new EvoReleaseWriteFailure("Could not connect to {$url}: {$error}");
        }
        if ($error !== '') {
            throw new RuntimeException("Could not connect to {$url}: {$error}");
        }
        if (self::status($headers) !== 200) {
            $body = $saveTo === null ? substr((string) $body, 0, 200) : (string) file_get_contents($saveTo, false, null, 0, 200);
            throw self::failed($url, $headers, $body);
        }
        return $saveTo === null ? (string) $body : '';
    }

    private static function failed(string $url, array $headers, string $body): RuntimeException
    {
        $line = self::statusLine($headers);
        return new RuntimeException("GET {$url} failed ({$line}): " . $body, self::status($headers));
    }
}
