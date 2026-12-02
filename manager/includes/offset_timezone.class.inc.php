<?php

/**
 * 時差の設定 server_offset_time から、サイトのタイムゾーン site_timezone を決める（#1852・#2025）。
 * 移し替えのマイグレーション（MIGRATION_ID）と、アップデーターのオプションの画面（install/actions/options.php）が使う。
 *
 * PHP の時間帯のずれと時差の和が時間帯として表せない組み合わせ（PHP が Asia/Tokyo のまま時差 +9 で UTC+18 になる、など）では、
 * マイグレーションは止まる。アップデーターでは、その組み合わせのときだけ直し方を選ばせ、マイグレーションの前に当てる。
 * - KEEP: 予約の日時は動かさない。時差は二重に足されていたとみなし、時差を 0 にしてから移す（site_timezone は PHP の時間帯）
 * - SHIFT: 予約の日時から時差を引く。site_timezone を PHP の時間帯で先に入れてから移す
 * どちらも DB の 1 行を変えるだけで、あとはマイグレーションの既存の流れで進む（時差 0 なら列を直さない、site_timezone の行があれば上書きしない）。
 */
final class EvoOffsetTimezone
{
    const MIGRATION_ID = '20261129_212445_move_server_offset_to_site_timezone';
    const KEEP = 'keep';
    const SHIFT = 'shift';

    /**
     * 移し替えの基準にする PHP の時間帯。DocumentParser がサイトのタイムゾーンに切り替えたあとなら、切り替える前のもの
     */
    public static function phpTimezone(): string
    {
        $tz = date_default_timezone_get();
        if (function_exists('evo') && evo() && evo()->serverTimezone !== null) {
            $tz = evo()->serverTimezone;
        }
        return $tz;
    }

    /**
     * PHP の時間帯のずれ（秒）
     */
    public static function phpOffsetSeconds(string $tz): int
    {
        return (new DateTime('now', new DateTimeZone($tz)))->getOffset();
    }

    /**
     * 時差と PHP の時間帯から site_timezone の名前を決める。時間帯として表せなければ null
     */
    public static function nameFor(int $offset, string $tz): ?string
    {
        $seconds = self::phpOffsetSeconds($tz) + $offset;
        if ($seconds === 32400) {
            return 'Asia/Tokyo';
        }
        if ($seconds === 0) {
            return 'UTC';
        }
        if ($seconds % 3600 === 0 && $seconds >= -12 * 3600 && $seconds <= 14 * 3600) {
            // Etc/GMT の符号は逆（UTC+9 は Etc/GMT-9）。名前は Etc/GMT-14 から Etc/GMT+12 まで
            $h = intdiv($seconds, 3600);
            return 'Etc/GMT' . ($h > 0 ? '-' : '+') . abs($h);
        }
        return null;
    }

    /**
     * アップデーターで直し方を選ばせる状況なら、その材料を返す。選ばせないなら null。
     * 時差が 0 でなく、site_timezone の行が無く、時差と PHP の時間帯から名前を決められないとき
     *
     * @return array{offset: int, timezone: string}|null
     */
    public static function pendingChoice(): ?array
    {
        $offset = self::settingValue('server_offset_time');
        if ($offset === null || (int)$offset === 0 || self::settingValue('site_timezone') !== null) {
            return null;
        }
        $tz = self::phpTimezone();
        if (self::nameFor((int)$offset, $tz) !== null) {
            return null;
        }
        return ['offset' => (int)$offset, 'timezone' => $tz];
    }

    /**
     * 選んだ直しを当てる（マイグレーションの前に呼ぶ）。当てたら true
     */
    public static function applyChoice(string $choice, array $pending): bool
    {
        if ($choice === self::KEEP) {
            return (bool)db()->update(
                db()->escape(['setting_value' => '0']),
                '[+prefix+]system_settings',
                "setting_name='server_offset_time'"
            );
        }
        if ($choice === self::SHIFT) {
            // system_settings は AUTO_INCREMENT が無く、insert() は成功しても 0 を返すので、false かどうかで見る
            return db()->insert(
                db()->escape(['setting_name' => 'site_timezone', 'setting_value' => (string)$pending['timezone']]),
                '[+prefix+]system_settings'
            ) !== false;
        }
        return false;
    }

    /**
     * 直し方ごとに、いちばん近い予約がアップデートのあとに動く日時。その直し方で動く予約が無ければ null。
     * 予約の条件は、その直し方で動いたあとの値で評価する（反映と同じ EvoPublishSchedule::columns()）。
     * - SHIFT: 列は「列 − 時差」に動くので、columns(今 + 時差) の条件で「列 > 今 + 時差」を見る。動いたあとの値で評価したのと同じになる
     * - KEEP: columns(今) の条件で「列 > 今」を見る。負の時差では、移し替える前はまだ先だった予約（列 > 今 + 時差）が今以前になり、
     *   アップデートのあと最初のアクセスで動くので、それも含める（返す日時が今以前になる）
     * アップデーターはマイグレーションの前に呼ぶので、古い DB に無い表・列（1.0 系の site_revision、チャンクの pub_date など）は飛ばす
     *
     * @return array<string, ?int> KEEP・SHIFT をキーにした日時
     */
    public static function nearestSchedules(int $offset): array
    {
        $now = time();
        $shift = self::earliestSchedule($now + $offset, $now + $offset);
        return [
            self::KEEP => self::earliestSchedule($now, $now + min(0, $offset)),
            self::SHIFT => $shift === null ? null : $shift - $offset,
        ];
    }

    /**
     * 時刻 $at で予約の条件を満たし、列の値が $after より後のもののうち、いちばん小さい列の値（DB に入っている値）。無ければ null
     */
    private static function earliestSchedule(int $at, int $after): ?int
    {
        require_once __DIR__ . '/publish_schedule.class.inc.php';
        $values = [];
        foreach (EvoPublishSchedule::columns($at) as [$table, $column, $where]) {
            $fullName = '[+prefix+]' . $table;
            if (!self::columnsExist($fullName, $column, $where)) {
                continue;
            }
            $rs = db()->select("MIN({$column})", $fullName, "{$where} AND {$column} > {$after}");
            $value = $rs ? (int)db()->getValue($rs) : 0;
            if ($value > 0) {
                $values[] = $value;
            }
        }
        return $values ? min($values) : null;
    }

    /**
     * ずれ（秒）を「+9」「+5:30」「-3」の形にする
     */
    public static function formatOffset(int $seconds): string
    {
        $sign = $seconds < 0 ? '-' : '+';
        $abs = abs($seconds);
        $h = intdiv($abs, 3600);
        $min = intdiv($abs % 3600, 60);
        return $sign . $h . ($min ? sprintf(':%02d', $min) : '');
    }

    /**
     * マイグレーションが止まるときの文（CLI で止まったときの直し方を含む）
     */
    public static function failureMessage(int $offset, string $tz, string $settingsTable): string
    {
        $phpOffset = self::phpOffsetSeconds($tz);
        return sprintf(
            'Cannot decide site_timezone from the offset (%d seconds, offset %d, timezone %s). '
            . 'The offset %s hours added to the PHP timezone %s (UTC%s) gives UTC%s, which is not a timezone. '
            . 'Choose one of the following and run "php evo.php migrate" again (in the updater, choose it on the options screen): '
            . '(a) keep the schedule dates as they are: php evo.php db:query "UPDATE %s SET setting_value=\'0\' WHERE setting_name=\'server_offset_time\'" '
            . '(b) subtract the offset from the schedule dates: php evo.php db:query "INSERT INTO %s (setting_name, setting_value) VALUES (\'site_timezone\', \'%s\')"',
            $phpOffset + $offset,
            $offset,
            $tz,
            self::formatOffset($offset),
            $tz,
            self::formatOffset($phpOffset),
            self::formatOffset($phpOffset + $offset),
            $settingsTable,
            $settingsTable,
            $tz
        );
    }

    /**
     * 表と、列・条件に出てくる列（引用符の中を除いた小文字の名前）が、すべてあるか
     */
    private static function columnsExist(string $fullName, string $column, string $where): bool
    {
        if (!db()->tableExists($fullName)) {
            return false;
        }
        preg_match_all('/\b[a-z][a-z_]*\b/', preg_replace("/'[^']*'/", '', $where), $m);
        foreach (array_unique(array_merge([$column], $m[0])) as $name) {
            if (!db()->fieldExists($name, $fullName)) {
                return false;
            }
        }
        return true;
    }

    private static function settingValue(string $name): ?string
    {
        $rs = db()->select(
            'setting_value',
            '[+prefix+]system_settings',
            "setting_name='" . db()->escape($name) . "'"
        );
        if (!$rs || !db()->count($rs)) {
            return null;
        }
        return (string)db()->getValue($rs);
    }
}
