<?php

require_once __DIR__ . '/access_log.class.inc.php';

/**
 * ページが表示されたことを、訪問者のブラウザーから受け取ってアクセスログに残す。
 *
 * - addScript(): ページの HTML に、表示を知らせるスクリプト（assets/js/evo-view.js）を足す
 * - handleRequest(): スクリプトからの知らせ（index.php?get=evo-view への POST）を受け取る
 *
 * PHP がページを作った回数では数えない。フルページキャッシュと 304 の応答は、ここまで来ずに終わるため。
 * 説明は assets/docs/access-log.md。
 */
final class EvoAccessBeacon
{
    /** 知らせを受け取る URL のクエリ get の値（index.php） */
    public const ENDPOINT = 'evo-view';

    private const VISITOR_COOKIE = 'evo_visitor';
    private const VISITOR_DAYS = 365;

    /**
     * 表示を知らせるスクリプトを </body> の前に足した HTML。</body> の無い HTML（ページの一部分など）はそのまま返す
     *
     * @param bool $missing 404 の画面か。エラーページのリソースの表示としては残さない
     */
    public static function addScript(string $html, int $documentId, bool $missing = false): string
    {
        $position = strripos($html, '</body>');
        if ($documentId < 1 || $position === false) {
            return $html;
        }
        $file = 'assets/js/evo-view.js';
        $script = sprintf(
            '<script src="%s" data-url="%s" %s defer></script>' . "\n",
            hsc(MODX_BASE_URL . $file . '?' . filemtime(MODX_BASE_PATH . $file)),
            hsc(MODX_BASE_URL . 'index.php?get=' . self::ENDPOINT),
            $missing ? 'data-missing' : sprintf('data-id="%d"', $documentId)
        );
        return substr_replace($html, $script, $position, 0);
    }

    /** 知らせを受け取り、本文の無い応答を返す。残さなかったときも、理由は返さない */
    public static function handleRequest(): void
    {
        header('Cache-Control: no-store');
        if (!is_post()) {
            header('Allow: POST');
            http_response_code(405);
            return;
        }
        http_response_code(204);
        $sameSite = self::isSameSite(
            (string)serverv('HTTP_SEC_FETCH_SITE', ''),
            (string)serverv('HTTP_ORIGIN', ''),
            (string)serverv('HTTP_HOST', '')
        );
        // 管理画面にログイン中の表示は残さない（ページを開いたあとでログインしたとき。ログイン中のページにはスクリプトを足さない）
        if (!$sameSite || !EvoAccessLog::enabled() || evo()->isLoggedIn()) {
            return;
        }
        // id が無ければ、見つからなかったページ
        $documentId = post_intvar('id');
        if (postv('id') !== null && !self::isRecordable($documentId)) {
            return;
        }
        $path = post_strvar('path');
        if (EvoAccessLog::path($path) === '') {
            return;
        }
        EvoAccessLog::record([
            'path' => $path,
            'document_id' => $documentId,
            'status_code' => $documentId ? 200 : 404,
            'referer' => post_strvar('referer'),
            'visitor_id' => self::visitorId(),
        ]);
    }

    /** このサイトのページからの知らせか。Sec-Fetch-Site を送らない古いブラウザーは Origin のホストで見る */
    public static function isSameSite(string $fetchSite, string $origin, string $host): bool
    {
        if ($fetchSite !== '') {
            return $fetchSite === 'same-origin';
        }
        $parts = parse_url($origin);
        $originHost = ($parts['host'] ?? '') . (isset($parts['port']) ? ":{$parts['port']}" : '');
        return $originHost !== '' && strcasecmp($originHost, $host) === 0;
    }

    /** 公開していて、「記録しない」にしていないリソースか */
    private static function isRecordable(int $documentId): bool
    {
        return $documentId > 0 && db()->getValue(db()->select(
            'id',
            '[+prefix+]site_content',
            "id={$documentId} AND published=1 AND deleted=0 AND donthit=0"
        ));
    }

    /**
     * 訪問者の識別子。設定が「はい」のときだけ、このサイトの cookie に持たせる。「いいえ」に戻したら cookie も消す。
     * セッションには書かない（cookie を返さないボットの知らせのたびに、セッションのファイルが残って増えるため）
     */
    private static function visitorId(): string
    {
        $id = (string)cookiev(self::VISITOR_COOKIE, '');
        if (config('access_log_visitor') != 1) {
            if ($id !== '') {
                self::sendCookie('', request_time() - 3600);
            }
            return '';
        }
        if (!EvoAccessLog::isVisitorId($id)) {
            $id = bin2hex(random_bytes(16));
            self::sendCookie($id, request_time() + self::VISITOR_DAYS * 86400);
        }
        return $id;
    }

    private static function sendCookie(string $value, int $expires): void
    {
        setcookie(self::VISITOR_COOKIE, $value, [
            'expires' => $expires,
            'path' => MODX_BASE_URL,
            'secure' => init::is_ssl(),
            'httponly' => true,
            'samesite' => 'Lax',
        ]);
    }
}
