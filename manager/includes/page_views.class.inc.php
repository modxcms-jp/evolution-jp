<?php

require_once __DIR__ . '/db_tables.class.inc.php';
require_once __DIR__ . '/missing_pages.class.inc.php';

/**
 * 公開側のページの表示回数（アクセス集計）。表 page_views に「日・リソース・回数」だけを持つ。
 * IP アドレス・ブラウザーの情報・cookie は受け取っても残さない。説明は assets/docs/page-views.md。
 *
 * - addScript(): ページの HTML に、表示を知らせるスクリプトを足す
 * - handleRequest(): スクリプトからの知らせ（index.php?get=evo-view への POST）を受け取って数える
 * - daily()・ranking(): ダッシュボードのカードが読む集計
 * 見つからなかったページ（404）の知らせも、ここで受け取って EvoMissingPages へ渡す
 */
final class EvoPageViews
{
    private const TABLE = '[+prefix+]page_views';

    /** 知らせを受け取る URL のクエリ get の値（index.php） */
    public const ENDPOINT = 'evo-view';

    /** 何回に 1 回、古い行を消すか */
    private const PRUNE_EVERY = 100;

    /** 1 回に消す行数の上限（残りは次の機会に消える） */
    private const PRUNE_LIMIT = 1000;

    public static function enabled(): bool
    {
        return config('track_visitors') == 1;
    }

    /**
     * 表示を知らせるスクリプトを </body> の前に足した HTML。</body> の無い HTML（ページの一部分など）はそのまま返す
     *
     * @param bool $missing 404 の画面か。リソースの ID でなく、開こうとした URL を知らせる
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

    /** 知らせを受け取り、本文の無い応答を返す。数えなかったときも、理由は返さない */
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
        // 管理画面にログイン中の表示は数えない（ページを開いたあとでログインしたとき。ログイン中のページにはスクリプトを足さない）
        if ($sameSite && self::enabled() && !evo()->isLoggedIn()) {
            $path = post_strvar('path');
            if ($path !== '') {
                EvoMissingPages::record($path, post_strvar('source'), request_time());
            } else {
                self::record(post_intvar('id'), request_time());
            }
            if (mt_rand(1, self::PRUNE_EVERY) === 1) {
                self::prune(request_time());
            }
        }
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

    /** 1 回の表示を数える。公開していないリソースと「記録しない」にしたリソースは数えない */
    public static function record(int $documentId, int $now): void
    {
        if ($documentId < 1) {
            return;
        }
        $counted = db()->getValue(db()->select(
            'id',
            '[+prefix+]site_content',
            "id={$documentId} AND published=1 AND deleted=0 AND donthit=0"
        ));
        if (!$counted) {
            return;
        }
        // 同時に来ても取りこぼさないよう、足し算は DB にさせる
        db()->query(sprintf(
            "INSERT INTO `%s` (viewed_on, document, views) VALUES ('%s', %d, 1) ON DUPLICATE KEY UPDATE views=views+1",
            EvoDbTables::name('page_views'),
            date('Y-m-d', $now),
            $documentId
        ));
    }

    /** 保存日数（page_views_keep_days）より古い行を、見つからなかったページの集計も含めて消す。0 なら消さない */
    public static function prune(int $now): void
    {
        $days = max(0, (int)config('page_views_keep_days'));
        if ($days) {
            db()->delete(self::TABLE, sprintf("viewed_on<'%s'", self::firstDay($days, $now)), 'viewed_on', (string)self::PRUNE_LIMIT);
            EvoMissingPages::prune(self::firstDay($days, $now), self::PRUNE_LIMIT);
        }
    }

    /**
     * 今日までの $days 日間の、今の利用者が開けるリソースの日ごとの表示回数。数え始めた日より前は入れない
     *
     * @return array<string, int> 日付（Y-m-d）=> 回数。古い順。間の 0 回の日も入る。1 回も数えていなければ空
     */
    public static function daily(int $days, int $now): array
    {
        $oldest = (string)db()->getValue(db()->select('MIN(viewed_on)', self::TABLE));
        if ($oldest === '') {
            return [];
        }
        $first = max(self::firstDay($days, $now), $oldest);
        $views = [];
        for ($day = $first; $day <= date('Y-m-d', $now); $day = date('Y-m-d', strtotime("{$day} +1 day"))) {
            $views[$day] = 0;
        }
        $from = self::TABLE . ' pv';
        $where = "pv.viewed_on>='{$first}'";
        $visible = manager()->visibleDocumentsCondition('sc');
        // 絞らない利用者では、結合せずに数える
        if ($visible !== '1=1') {
            $from .= ' INNER JOIN [+prefix+]site_content sc ON sc.id=pv.document';
            $where .= " AND {$visible}";
        }
        $rs = db()->select('pv.viewed_on, SUM(pv.views) AS total', $from, "{$where} GROUP BY pv.viewed_on");
        while ($row = db()->getRow($rs)) {
            if (isset($views[$row['viewed_on']])) {
                $views[$row['viewed_on']] = (int)$row['total'];
            }
        }
        return $views;
    }

    /**
     * 今日までの $days 日間によく見られた、今の利用者が開けるリソース
     *
     * @return array[] ['id', 'pagetitle', 'total']（多い順）
     */
    public static function ranking(int $days, int $limit, int $now): array
    {
        $rs = db()->select(
            'sc.id, sc.pagetitle, SUM(pv.views) AS total',
            self::TABLE . ' pv INNER JOIN [+prefix+]site_content sc ON sc.id=pv.document',
            sprintf("pv.viewed_on>='%s' AND sc.deleted=0 AND ", self::firstDay($days, $now))
            . manager()->visibleDocumentsCondition('sc') . ' GROUP BY sc.id, sc.pagetitle',
            'total DESC, sc.id ASC',
            $limit
        );
        $rows = [];
        while ($row = db()->getRow($rs)) {
            $rows[] = $row;
        }
        return $rows;
    }

    /** 今日を含めて $days 日間の、最初の日 */
    public static function firstDay(int $days, int $now): string
    {
        return date('Y-m-d', strtotime(sprintf('-%d days', $days - 1), $now));
    }
}
