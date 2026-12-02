<?php

/**
 * 時差の設定 server_offset_time から、サイトのタイムゾーン site_timezone を決める（#1852・#2025・#2048）。
 * 移し替えのマイグレーション（MIGRATION_ID）と、アップデーターのオプションの画面（install/actions/options.php）が使う。
 * 名前を決められるかの判定は resolve() の 1 か所。決められない組み合わせでは、マイグレーションは止まり、
 * アップデーターではその組み合わせのときだけ直し方を選ばせ、マイグレーションの前に当てる（choiceTable()）。
 * - 時差が時間帯として表せない（PHP が Asia/Tokyo のまま時差 +9 で UTC+18 になる、など）
 *   - KEEP: 予約の日時は動かさない。時差は二重に足されていたとみなし、時差を 0 にする（site_timezone は PHP の時間帯）
 *   - SHIFT: 予約の日時から時差を引く（site_timezone は PHP の時間帯）
 * - 時差 0 で、PHP の時間帯が Asia/Tokyo でない
 *   - TOKYO: site_timezone を Asia/Tokyo にする
 *   - PHP: site_timezone を PHP の時間帯にする
 * どれも DB の行を変えるだけで、あとはマイグレーションの既存の流れで進む（時差 0 なら列を直さない、site_timezone の行があれば上書きしない）。
 */
final class EvoOffsetTimezone
{
    const MIGRATION_ID = '20261129_212445_move_server_offset_to_site_timezone';
    const KEEP = 'keep';
    const SHIFT = 'shift';
    const TOKYO = 'tokyo';
    const PHP = 'php';
    const DEFAULT_TIMEZONE = 'Asia/Tokyo';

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
     * 時差と PHP の時間帯から、site_timezone に入れる名前を決める。決められなければ null（アップデーターで選ばせ、マイグレーションは止まる）。
     * 時差 0 で PHP の時間帯が Asia/Tokyo でないときは決めない。PHP の時間帯は php.ini の置き方や SAPI（CGI・モジュール・CLI）で
     * たやすく変わり、UTC は date.timezone が無いときの PHP の既定値なので、サイトがその時間帯で動いていた証拠にならない（#2048）。
     * 時差があるときは、時差を入れたこと自体がサイトの時刻を合わせた跡なので、PHP の時間帯と時差の和で決める（nameFor()）
     */
    public static function resolve(int $offset, string $tz): ?string
    {
        if ($offset === 0) {
            return $tz === self::DEFAULT_TIMEZONE ? $tz : null;
        }
        return self::nameFor($offset, $tz);
    }

    /**
     * アップデーターで直し方を選ばせる状況なら、その材料を返す。選ばせないなら null。
     * server_offset_time の行があり、site_timezone の行が無く、resolve() が名前を決められないとき
     *
     * @return array{offset: int, timezone: string}|null
     */
    public static function pendingChoice(): ?array
    {
        $offset = self::settingValue('server_offset_time');
        if ($offset === null || self::settingValue('site_timezone') !== null) {
            return null;
        }
        $tz = self::phpTimezone();
        if (self::resolve((int)$offset, $tz) !== null) {
            return null;
        }
        return ['offset' => (int)$offset, 'timezone' => $tz];
    }

    /**
     * 選べる直し方（先頭が既定）
     *
     * @return string[]
     */
    public static function choices(array $pending): array
    {
        return array_keys(self::choiceTable($pending));
    }

    /**
     * 選んだ直し方。選べないもの（別の組み合わせのときの値など）なら既定
     */
    public static function chosen(array $pending, string $choice): string
    {
        $choices = self::choices($pending);
        return in_array($choice, $choices, true) ? $choice : $choices[0];
    }

    /**
     * 直し方ごとに当てる DB の変更。zero_offset は server_offset_time を 0 にするか、site_timezone は入れる名前
     *
     * @return array<string, array{zero_offset: bool, site_timezone: string}>
     */
    private static function choiceTable(array $pending): array
    {
        $tz = (string)$pending['timezone'];
        if ((int)$pending['offset'] === 0) {
            return [
                self::TOKYO => ['zero_offset' => false, 'site_timezone' => self::DEFAULT_TIMEZONE],
                self::PHP => ['zero_offset' => false, 'site_timezone' => $tz],
            ];
        }
        return [
            self::KEEP => ['zero_offset' => true, 'site_timezone' => $tz],
            self::SHIFT => ['zero_offset' => false, 'site_timezone' => $tz],
        ];
    }

    /**
     * 選んだ直しを当てる（マイグレーションの前に呼ぶ）。当てたら true
     */
    public static function applyChoice(string $choice, array $pending): bool
    {
        $table = self::choiceTable($pending);
        if (!isset($table[$choice])) {
            return false;
        }
        $change = $table[$choice];
        if ($change['zero_offset']) {
            $updated = db()->update(
                db()->escape(['setting_value' => '0']),
                '[+prefix+]system_settings',
                "setting_name='server_offset_time'"
            );
            if (!$updated) {
                return false;
            }
        }
        // system_settings は AUTO_INCREMENT が無く、insert() は成功しても 0 を返すので、false かどうかで見る
        return db()->insert(
            db()->escape(['setting_name' => 'site_timezone', 'setting_value' => $change['site_timezone']]),
            '[+prefix+]system_settings'
        ) !== false;
    }

    /**
     * 直し方ごとに、いちばん近い予約がアップデートのあとに動く日時。その直し方で動く予約が無ければ null。
     * 直し方は、予約の列からずらす量で決まる（KEEP は 0、SHIFT は時差）。列は「列 − ずらす量」になり、本当の今と比べられる。
     * 動いたあとの値で今の予約の条件を見るのは、元の値で「今 + ずらす量」の条件（反映と同じ EvoPublishSchedule::columns()）を見るのと同じ。
     * その条件を満たす列のうち、いちばん小さい値からずらす量を引いたものを返す。
     * 今以前の日時は、時刻を過ぎた予約があるということ。アップデートのあと最初のアクセスで反映される（synccache::reflectDueSchedules()）
     *
     * @return array<string, ?int> KEEP・SHIFT をキーにした日時
     */
    public static function nearestSchedules(int $offset): array
    {
        $now = time();
        $nearest = [];
        foreach ([self::KEEP => 0, self::SHIFT => $offset] as $choice => $shift) {
            $earliest = self::earliestSchedule($now + $shift);
            $nearest[$choice] = $earliest === null ? null : $earliest - $shift;
        }
        return $nearest;
    }

    /**
     * 時刻 $at で予約の条件を満たすもののうち、いちばん小さい列の値（DB に入っている値）。無ければ null。
     * アップデーターはマイグレーションの前に呼ぶので、古い DB に無い表・列（1.0 系の site_revision、チャンクの pub_date など）は飛ばす
     */
    private static function earliestSchedule(int $at): ?int
    {
        require_once __DIR__ . '/publish_schedule.class.inc.php';
        $values = [];
        foreach (EvoPublishSchedule::columns($at) as [$table, $column, $where]) {
            $fullName = '[+prefix+]' . $table;
            if (!self::columnsExist($fullName, $column, $where)) {
                continue;
            }
            $rs = db()->select("MIN({$column})", $fullName, $where);
            $value = $rs ? db()->getValue($rs) : null;
            if (is_numeric($value)) {
                $values[] = (int)$value;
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
        $insert = 'php evo.php db:query "INSERT INTO ' . $settingsTable
            . ' (setting_name, setting_value) VALUES (\'site_timezone\', \'%s\')"';
        if ($offset === 0) {
            return sprintf(
                'Cannot decide site_timezone: the time offset is 0 and the PHP timezone is %s, '
                . 'which may only be the PHP default (date.timezone is not set). '
                . 'Choose one of the following and run "php evo.php migrate" again (in the updater, choose it on the options screen): '
                . '(a) use %s: ' . $insert . ' (b) use %s: ' . $insert,
                $tz,
                self::DEFAULT_TIMEZONE,
                self::DEFAULT_TIMEZONE,
                $tz,
                $tz
            );
        }
        $phpOffset = self::phpOffsetSeconds($tz);
        return sprintf(
            'Cannot decide site_timezone from the offset (%d seconds, offset %d, timezone %s). '
            . 'The offset %s hours added to the PHP timezone %s (UTC%s) gives UTC%s, which is not a timezone. '
            . 'Choose one of the following and run "php evo.php migrate" again (in the updater, choose it on the options screen): '
            . '(a) keep the schedule dates as they are: php evo.php db:query "UPDATE %s SET setting_value=\'0\' WHERE setting_name=\'server_offset_time\'" and ' . $insert . ' '
            . '(b) subtract the offset from the schedule dates: ' . $insert,
            $phpOffset + $offset,
            $offset,
            $tz,
            self::formatOffset($offset),
            $tz,
            self::formatOffset($phpOffset),
            self::formatOffset($phpOffset + $offset),
            $settingsTable,
            $tz,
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
