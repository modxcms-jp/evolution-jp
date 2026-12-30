<?php

/**
 * 時差の設定 server_offset_time から、サイトのタイムゾーン site_timezone を決める（#1852・#2025・#2048）。
 * 移し替えのマイグレーション（MIGRATION_ID）、アップデーターのオプションの画面（install/actions/options.php）、
 * CLI の php evo.php migrate の --offset-timezone が使う。
 * 名前を決められるかの判定は resolve() の 1 か所。決められない組み合わせでは、マイグレーションは止まり、
 * アップデーターではその組み合わせのときだけ直し方を選ばせ、CLI では --offset-timezone で受け取り、マイグレーションの前に当てる。
 * 選べる直し方の正本は choiceTable()。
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
     * どこかの組み合わせで選べる直し方のすべて（CLI が受け取れる値）。組み合わせごとに選べるものは choices()
     */
    const ALL_CHOICES = [self::KEEP, self::SHIFT, self::TOKYO, self::PHP];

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
     * 選んだ直し方で入れる site_timezone の名前。選べない直し方なら null
     */
    public static function siteTimezoneFor(array $pending, string $choice): ?string
    {
        $table = self::choiceTable($pending);
        return isset($table[$choice]) ? $table[$choice]['site_timezone'] : null;
    }

    /**
     * 直し方ごとに当てる DB の変更と、CLI の文に出す説明。zero_offset は server_offset_time を 0 にするか、site_timezone は入れる名前、
     * description は説明（英語。%s は site_timezone）
     *
     * @return array<string, array{zero_offset: bool, site_timezone: string, description: string}>
     */
    private static function choiceTable(array $pending): array
    {
        $tz = (string)$pending['timezone'];
        if ((int)$pending['offset'] === 0) {
            return [
                self::TOKYO => [
                    'zero_offset' => false,
                    'site_timezone' => self::DEFAULT_TIMEZONE,
                    'description' => 'use %s as site_timezone',
                ],
                self::PHP => [
                    'zero_offset' => false,
                    'site_timezone' => $tz,
                    'description' => 'use %s as site_timezone',
                ],
            ];
        }
        return [
            self::KEEP => [
                'zero_offset' => true,
                'site_timezone' => $tz,
                'description' => 'keep the schedule dates as they are and set the time offset to 0 (site_timezone: %s)',
            ],
            self::SHIFT => [
                'zero_offset' => false,
                'site_timezone' => $tz,
                'description' => 'subtract the offset from the schedule dates (site_timezone: %s)',
            ],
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
            if ($table === 'site_drafts') {
                // 時差を移し替えるのは、下書きの表の名前と形が変わるマイグレーションより前なので、前の表と条件で見る
                $table = 'site_revision';
                $where = "pub_date!=0 AND status='standby' AND element='resource'";
            }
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
     * 時差と PHP の時間帯から site_timezone を決められないときの文（英語。行を改行で区切る）。
     * 決められない理由と、選べる直し方（choices() の順に、php evo.php migrate の --offset-timezone の値と説明）を並べる。
     * 移し替えのマイグレーションが止まるときと、CLI の migrate が流す前に止まるときに使う。DB は読まない
     */
    public static function failureMessage(int $offset, string $tz): string
    {
        if ($offset === 0) {
            $reason = sprintf(
                'Cannot decide site_timezone: the time offset is 0 and the PHP timezone is %s, '
                . 'which may only be the PHP default (date.timezone is not set).',
                $tz
            );
        } else {
            $phpOffset = self::phpOffsetSeconds($tz);
            $reason = sprintf(
                'Cannot decide site_timezone: the time offset %s hours added to the PHP timezone %s (UTC%s) '
                . 'gives UTC%s, which is not a timezone.',
                self::formatOffset($offset),
                $tz,
                self::formatOffset($phpOffset),
                self::formatOffset($phpOffset + $offset)
            );
        }

        $table = self::choiceTable(['offset' => $offset, 'timezone' => $tz]);
        $options = [];
        foreach ($table as $choice => $row) {
            $options['--offset-timezone=' . $choice] = sprintf($row['description'], $row['site_timezone']);
        }
        $width = max(array_map('strlen', array_keys($options)));
        $lines = [
            $reason,
            'Run php evo.php migrate again with one of these options (in the updater, choose it on the options screen):',
        ];
        foreach ($options as $option => $description) {
            $lines[] = '  ' . str_pad($option, $width) . '  ' . $description;
        }
        return implode("\n", $lines);
    }

    /**
     * 直し方ごとの、いちばん近い予約がアップデートのあとに動く日時の 1 行（英語。アップデーターのオプションの画面と同じ材料）。
     * 時差 0 なら予約の日時は動かないので空文字。DB を読む（nearestSchedules()）ので、CLI の止まる文だけに足す
     *
     * @param array{offset: int, timezone: string} $pending pendingChoice() の値
     */
    public static function scheduleHint(array $pending): string
    {
        $offset = (int)$pending['offset'];
        if ($offset === 0) {
            return '';
        }
        $tz = (string)$pending['timezone'];
        $now = time();
        $format = static function (?int $time) use ($tz, $now): string {
            if ($time === null) {
                return 'none';
            }
            // 今以前になる予約は、アップデートのあと最初のアクセスで動く
            if ($time <= $now) {
                return 'right after the update';
            }
            return (new DateTime('@' . $time))->setTimezone(new DateTimeZone($tz))->format('Y/m/d H:i');
        };
        $nearest = self::nearestSchedules($offset);
        return sprintf(
            'Nearest scheduled publishing after the update: %s %s, %s %s',
            self::KEEP,
            $format($nearest[self::KEEP]),
            self::SHIFT,
            $format($nearest[self::SHIFT])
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
