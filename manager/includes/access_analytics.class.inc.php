<?php

require_once __DIR__ . '/access_log.class.inc.php';

/**
 * アクセスログ（EvoAccessLog）の集計。ボットと名乗ったアクセスは入れない。
 * 誰に見せてよいかは決めない。絞るときは、呼び出し側が site_content（別名 sc）の条件式を $visible に渡す。
 * 説明は assets/docs/access-log.md。
 */
final class EvoAccessAnalytics
{
    /**
     * 今日までの $days 日間の、日ごとの表示回数。記録を始めた日より前は入れない
     *
     * @return array<string, int> 日付（Y-m-d）=> 回数。古い順。間の 0 回の日も入る。1 行も記録が無ければ空
     */
    public static function daily(int $days, int $now, string $visible = '1=1'): array
    {
        $oldest = (string)db()->getValue(db()->select('MIN(accessed_at)', EvoAccessLog::TABLE));
        if ($oldest === '') {
            return [];
        }
        $first = max(EvoAccessLog::firstDay($days, $now), substr($oldest, 0, 10));
        $views = [];
        for ($day = $first; $day <= date('Y-m-d', $now); $day = date('Y-m-d', strtotime("{$day} +1 day"))) {
            $views[$day] = 0;
        }
        $date = 'DATE(al.accessed_at)';
        // 絞らないときは、リソースと結び付かない行も数える
        $rs = $visible === '1=1'
            ? db()->select("{$date} AS day, COUNT(*) AS total", EvoAccessLog::TABLE . ' al', self::since($first, 200) . " GROUP BY {$date}")
            : db()->select('v.day, SUM(v.total) AS total', self::perDocument($first, "{$date} AS day,", "{$date},"), "{$visible} GROUP BY v.day");
        while ($row = db()->getRow($rs)) {
            if (isset($views[$row['day']])) {
                $views[$row['day']] = (int)$row['total'];
            }
        }
        return $views;
    }

    /**
     * 今日までの $days 日間によく見られたリソース。ゴミ箱のリソースは入れない
     *
     * @return array[] ['id', 'pagetitle', 'total']（多い順）
     */
    public static function popular(int $days, int $limit, int $now, string $visible = '1=1'): array
    {
        return self::rows(db()->select(
            'sc.id, sc.pagetitle, v.total',
            self::perDocument(EvoAccessLog::firstDay($days, $now)),
            "sc.deleted=0 AND {$visible}",
            'v.total DESC, sc.id ASC',
            $limit
        ));
    }

    /**
     * 今日までの $days 日間に多かった、見つからなかったページ（404）
     *
     * @return array[] ['path', 'total', 'source']（多い順。source は、最後に分かったサイトの中のリンク元。無ければ ''）
     */
    public static function notFound(int $days, int $limit, int $now): array
    {
        // 日時（19 文字）を前に付けた最大の値が、いちばん新しいリンク元になる
        $rows = self::rows(db()->select(
            "MAX(al.path) AS path, COUNT(*) AS total, MAX(CASE WHEN al.referer LIKE '/%' AND al.referer<>al.path THEN CONCAT(al.accessed_at,al.referer) END) AS source",
            EvoAccessLog::TABLE . ' al',
            self::since(EvoAccessLog::firstDay($days, $now), 404) . ' GROUP BY BINARY al.path',
            'total DESC, path ASC',
            $limit
        ));
        foreach ($rows as $index => $row) {
            $rows[$index]['source'] = (string)substr((string)$row['source'], 19);
        }
        return $rows;
    }

    /** 画面に出すパス（% の符号化を戻す）。文字として読めないものは、符号化したまま */
    public static function label(string $path): string
    {
        $label = rawurldecode($path);
        return preg_match('/^[^\p{C}]*$/Du', $label) ? $label : $path;
    }

    /**
     * リソースごとの表示回数（別名 v）を、site_content（別名 sc）と結んだ FROM 句。
     * 先に件数へまとめてから結ぶ。1 行ずつ結ぶと、行の多いサイトで何十秒もかかる
     */
    private static function perDocument(string $first, string $fields = '', string $groupBy = ''): string
    {
        return sprintf(
            '(SELECT %s al.document_id, COUNT(*) AS total FROM %s al WHERE %s GROUP BY %s al.document_id) v'
            . ' INNER JOIN [+prefix+]site_content sc ON sc.id=v.document_id',
            $fields,
            EvoAccessLog::TABLE,
            self::since($first, 200),
            $groupBy
        );
    }

    private static function since(string $day, int $status): string
    {
        return "al.status_code={$status} AND al.accessed_at>='{$day}' AND al.is_bot=0";
    }

    private static function rows($rs): array
    {
        $rows = [];
        while ($row = db()->getRow($rs)) {
            $rows[] = $row;
        }
        return $rows;
    }
}
