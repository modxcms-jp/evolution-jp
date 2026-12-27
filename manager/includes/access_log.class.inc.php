<?php

require_once __DIR__ . '/db_tables.class.inc.php';

/**
 * アクセスログ。表 access_log に、1 回のアクセスを 1 行で残す。
 * 値を整える・記録する・古い行を消すことだけを受け持つ。
 * ページの表示の知らせを受け取るのは EvoAccessBeacon、集計は EvoAccessAnalytics。
 * 説明とスニペットからの使い方は assets/docs/access-log.md。
 */
final class EvoAccessLog
{
    public const TABLE = '[+prefix+]access_log';

    // 列の長さ（文字数。manager/includes/setup/create_tables.sql の定義と同じ）
    private const URL_MAX = 1000;
    private const USER_AGENT_MAX = 255;

    /** 何回に 1 回、古い行を消すか */
    private const PRUNE_EVERY = 100;

    /** 1 回に消す行数の上限（残りは次の機会に消える） */
    private const PRUNE_LIMIT = 1000;

    public static function enabled(): bool
    {
        return config('track_visitors') == 1;
    }

    /**
     * 1 回のアクセスを記録する。「アクセスログを記録」が「いいえ」のときと、path がこのサイトのパスでないときは記録しない。
     * 省いた値は、今のリクエストから取る。IP アドレスと訪問者の識別子は、設定が「はい」のときだけ残す。
     * ログイン中か、リソースが「記録しない」になっているかは見ないので、必要なら呼び出し側で確かめる。
     *
     * @param array $access path（? より後ろは残さない）・document_id（リソースと結び付かなければ null）・status_code・
     *                      referer・user_agent・visitor_id
     * @return bool 記録したか
     */
    public static function record(array $access = []): bool
    {
        $path = self::path((string)($access['path'] ?? request_uri()));
        if (!self::enabled() || $path === '') {
            return false;
        }
        $userAgent = (string)($access['user_agent'] ?? user_agent());
        $documentId = (int)($access['document_id'] ?? 0);
        $visitorId = (string)($access['visitor_id'] ?? '');
        db()->insert(db()->escape([
            'accessed_at' => date('Y-m-d H:i:s', request_time()),
            'document_id' => $documentId > 0 ? $documentId : null,
            'path' => $path,
            'status_code' => (int)($access['status_code'] ?? 200),
            'referer' => self::referer((string)($access['referer'] ?? serverv('HTTP_REFERER', '')), (string)serverv('HTTP_HOST', '')),
            'user_agent' => self::text($userAgent, self::USER_AGENT_MAX),
            'ip_address' => config('access_log_ip') == 1 ? self::ip((string)serverv('REMOTE_ADDR', '')) : null,
            'visitor_id' => config('access_log_visitor') == 1 && self::isVisitorId($visitorId) ? $visitorId : null,
            'is_bot' => (int)self::isBot($userAgent),
        ]), self::TABLE);
        if (mt_rand(1, self::PRUNE_EVERY) === 1) {
            self::prune(request_time());
        }
        return true;
    }

    /**
     * 残すパス。個人の情報やトークンが入りうるので、クエリと # より後ろは捨てる。
     * フレンドリー URL を使わないサイトの index.php?id=数字 だけは残す。このサイトのパスでなければ ''
     */
    public static function path(string $url): string
    {
        [$path, $query] = explode('?', explode('#', $url, 2)[0], 2) + [1 => ''];
        if (!preg_match('@^/(?!/)[^\\\\]*$@D', $path)) {
            return '';
        }
        parse_str($query, $params);
        if (preg_match('@/index\.php$@D', $path) && is_string($params['id'] ?? null) && preg_match('/^[0-9]{1,10}$/D', $params['id'])) {
            $path .= "?id={$params['id']}";
        }
        return self::encoded($path);
    }

    /**
     * 残すリンク元。サイトの中のページは / から始まるパス、ほかのサイトは http(s) の URL にする。
     * どちらもクエリと # より後ろを捨てる。リンク元が無いときと、URL として読めないときは ''
     *
     * @param string $host 今のサイトのホスト（ポートがあれば付ける）
     */
    public static function referer(string $url, string $host): string
    {
        if (strncmp($url, '/', 1) === 0) {
            return self::path($url);
        }
        $parts = parse_url($url);
        $scheme = strtolower((string)($parts['scheme'] ?? ''));
        if (!in_array($scheme, ['http', 'https'], true) || !isset($parts['host'])) {
            return '';
        }
        $from = $parts['host'] . (isset($parts['port']) ? ":{$parts['port']}" : '');
        $path = $parts['path'] ?? '/';
        if (strcasecmp($from, $host) === 0) {
            return self::path($path . (isset($parts['query']) ? "?{$parts['query']}" : ''));
        }
        return self::encoded("{$scheme}://{$from}{$path}");
    }

    /** ボットと名乗っているか。User-Agent が無いものも、ブラウザーではないとみなす */
    public static function isBot(string $userAgent): bool
    {
        // Cubot は端末の名前
        return trim($userAgent) === ''
            || (bool)preg_match('@(?<!cu)bot|crawl|spider|slurp|headless|lighthouse|facebookexternalhit|curl/|wget/|python-|java/|okhttp|libwww@i', $userAgent);
    }

    /** 訪問者の識別子の形か（EvoAccessBeacon が作る、32 桁の 16 進） */
    public static function isVisitorId(string $id): bool
    {
        return (bool)preg_match('/^[0-9a-f]{32}$/D', $id);
    }

    /** 完全に削除したリソースとの結び付きを外す。行は残す。リソースの ID は使い回されうるので、別のリソースの記録に見せない */
    public static function detachDeletedDocuments(array $ids): void
    {
        $list = implode(',', array_map('intval', $ids));
        if ($list === '') {
            return;
        }
        db()->query(sprintf(
            'UPDATE `%s` SET document_id=NULL WHERE document_id IN (%s) AND document_id NOT IN (SELECT id FROM `%s` WHERE id IN (%s))',
            EvoDbTables::name('access_log'),
            $list,
            EvoDbTables::name('site_content'),
            $list
        ));
    }

    /** 保存日数（access_log_keep_days）より古い行を消す。0 なら消さない */
    public static function prune(int $now): void
    {
        $days = max(0, (int)config('access_log_keep_days'));
        if ($days) {
            db()->delete(self::TABLE, sprintf("accessed_at<'%s'", self::firstDay($days, $now)), 'accessed_at', (string)self::PRUNE_LIMIT);
        }
    }

    /** 今日を含めて $days 日間の、最初の日（Y-m-d） */
    public static function firstDay(int $days, int $now): string
    {
        return date('Y-m-d', strtotime(sprintf('-%d days', $days - 1), $now));
    }

    /** URL に使えない文字を % で符号化し、列の長さに収める */
    private static function encoded(string $url): string
    {
        return substr((string)preg_replace_callback('/[^!-~]/', static function (array $byte): string {
            return rawurlencode($byte[0]);
        }, $url), 0, self::URL_MAX);
    }

    /** 列に書ける文字にする。4 バイトの文字は、文字セットが utf8（utf8mb3）のサイトでは書けないので置き換える */
    private static function text(string $value, int $max): string
    {
        return (string)preg_replace('/[\x{10000}-\x{10FFFF}]/u', "\u{FFFD}", fit_text($value, $max));
    }

    private static function ip(string $ip): string
    {
        return filter_var($ip, FILTER_VALIDATE_IP) === false ? '' : $ip;
    }
}
