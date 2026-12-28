<?php

/**
 * 管理操作ログ（表 manager_log）から、ダッシュボードの集計を読む。書き込みは logHandler（log.class.inc.php）。
 *
 * ログは件数の上限（設定 manager_log_limit）で古い行から消えるので、期間の全部が残っているとは限らない。
 * 残っていない日を 0 件と見せないよう、savesPerDay() は記録が残っている最初の日からだけを返す
 */
final class EvoManagerLogReader
{
    private const TABLE = '[+prefix+]manager_log';

    /** リソースの保存の操作の番号 */
    private const SAVE_DOCUMENT = 5;

    /** 内容を変える操作 => [動詞（言語キー dashboard_op_*）, 対象の種類]。見るだけの操作は入れない */
    private const CHANGES = [
        5 => ['save', 'document'],
        6 => ['delete', 'document'],
        52 => ['move', 'document'],
        61 => ['publish', 'document'],
        62 => ['unpublish', 'document'],
        63 => ['restore', 'document'],
        94 => ['duplicate', 'document'],
        145 => ['undo', 'document'],
        146 => ['move', 'document'],
        147 => ['rename', 'document'],
        20 => ['save', 'template'],
        21 => ['delete', 'template'],
        96 => ['duplicate', 'template'],
        302 => ['save', 'tmplvar'],
        303 => ['delete', 'tmplvar'],
        304 => ['duplicate', 'tmplvar'],
        79 => ['save', 'chunk'],
        80 => ['delete', 'chunk'],
        97 => ['duplicate', 'chunk'],
        24 => ['save', 'snippet'],
        25 => ['delete', 'snippet'],
        98 => ['duplicate', 'snippet'],
        103 => ['save', 'plugin'],
        104 => ['delete', 'plugin'],
        105 => ['duplicate', 'plugin'],
        109 => ['save', 'module'],
        110 => ['delete', 'module'],
        111 => ['duplicate', 'module'],
        144 => ['change', 'element'],
        148 => ['rename', 'element'],
        150 => ['restore', 'element'],
        32 => ['save', 'user'],
        33 => ['delete', 'user'],
        89 => ['save', 'web_user'],
        90 => ['delete', 'web_user'],
        36 => ['save', 'role'],
        37 => ['delete', 'role'],
        30 => ['save', 'settings'],
    ];

    /**
     * 内容を変えた最近の操作（新しい順）
     *
     * @return array[] collapse() と同じ
     */
    public static function recentChanges(int $limit): array
    {
        $rs = db()->select(
            'internalKey,username,action,itemid,itemname,timestamp',
            self::TABLE,
            'action IN (' . implode(',', array_keys(self::CHANGES)) . ')',
            'id DESC',
            $limit * 10
        );
        $rows = [];
        while ($row = db()->getRow($rs)) {
            $rows[] = $row;
        }
        return array_slice(self::collapse($rows), 0, $limit);
    }

    /**
     * 同じ人が同じものに続けてした同じ操作を、最後の 1 件にまとめる。
     * 新規の保存のように対象の ID が残っていないものは、同じものか分からないのでまとめない
     *
     * @param array[] $rows manager_log の行（新しい順）
     * @return array[] ['verb', 'type', 'id' => 対象の ID（無ければ 0）, 'name' => 記録された名前（無ければ空）, 'username', 'timestamp']
     */
    public static function collapse(array $rows): array
    {
        $changes = [];
        $previous = '';
        foreach ($rows as $row) {
            [$verb, $type] = self::CHANGES[(int)$row['action']];
            $id = (int)$row['itemid'];
            $key = $id || $type === 'settings' ? "{$row['internalKey']}:{$row['action']}:{$id}" : '';
            if ($key !== '' && $key === $previous) {
                continue;
            }
            $previous = $key;
            $changes[] = [
                'verb' => $verb,
                'type' => $type,
                'id' => $id,
                'name' => $row['itemname'] === '-' ? '' : (string)$row['itemname'],
                'username' => (string)$row['username'],
                'timestamp' => (int)$row['timestamp'],
            ];
        }
        return $changes;
    }

    /**
     * 今日までの $days 日間に、リソースを保存した回数。ログが途中からしか残っていなければ、その日から
     *
     * @param int $userId この利用者の保存だけを数える。0 なら全員
     * @return array<string, int> 日付（Y-m-d）=> 回数。古い順。間の 0 件の日も入る
     */
    public static function savesPerDay(int $days, int $userId, int $now): array
    {
        $since = strtotime(sprintf('-%d days', $days - 1), strtotime('today', $now));
        $oldest = (int)db()->getValue(db()->select('MIN(timestamp)', self::TABLE));
        if (!$oldest) {
            return [];
        }
        // 日の境目はサイトのタイムゾーンで決まるので、SQL では 15 分ごとにまとめ、日付は PHP で決める
        $rs = db()->select(
            'FLOOR(timestamp/900)*900 AS slot, COUNT(*) AS saves',
            self::TABLE,
            sprintf('action=%d AND timestamp>=%d', self::SAVE_DOCUMENT, $since)
            . ($userId ? " AND internalKey={$userId}" : '')
            . ' GROUP BY slot'
        );
        $slots = [];
        while ($row = db()->getRow($rs)) {
            $slots[(int)$row['slot']] = (int)$row['saves'];
        }
        return self::fillDays($slots, max($since, $oldest), $now);
    }

    /**
     * 時刻ごとの回数を日ごとにまとめ、0 件の日を埋める
     *
     * @param array<int, int> $slots 時刻 => 回数
     * @return array<string, int>
     */
    public static function fillDays(array $slots, int $since, int $now): array
    {
        $days = [];
        $last = date('Y-m-d', $now);
        for ($day = strtotime('today', $since); ; $day = strtotime('+1 day', $day)) {
            $date = date('Y-m-d', $day);
            if ($date > $last) {
                break;
            }
            $days[$date] = 0;
        }
        foreach ($slots as $time => $count) {
            $date = date('Y-m-d', $time);
            if (isset($days[$date])) {
                $days[$date] += $count;
            }
        }
        return $days;
    }

    /**
     * 利用者が $since より後に保存したリソースの ID と回数
     *
     * @return array<int, int> ID => 回数（多い順。200 件まで）
     */
    public static function savedDocuments(int $userId, int $since): array
    {
        $rs = db()->select(
            'itemid, COUNT(*) AS saves',
            self::TABLE,
            // 新規の保存は ID が記録されない（itemid は 0 か x）
            sprintf("action=%d AND timestamp>=%d AND internalKey=%d AND itemid NOT IN ('0','x','') GROUP BY itemid", self::SAVE_DOCUMENT, $since, $userId),
            'saves DESC',
            200
        );
        $documents = [];
        while ($row = db()->getRow($rs)) {
            $documents[(int)$row['itemid']] = (int)$row['saves'];
        }
        unset($documents[0]);
        return $documents;
    }
}
