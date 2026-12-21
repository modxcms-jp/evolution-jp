<?php

/**
 * 管理画面へのログインの記録（ログイン履歴）。表 manager_login_log を扱う。
 * 書く（record）・消す（prune）・絞る（where）・数える（count）・読む（rows）・場所をまとめる（places）を
 * ここに置き、ログインの処理・画面・CLI が共有する（条件を画面と CLI に書き写さない）。
 * 説明は assets/docs/login-history.md。
 *
 * 記録する IP は REMOTE_ADDR だけ（real_ip() は、クライアントが変えられるヘッダーを先に見るので使わない）。
 */
class EvoLoginLog
{
    const TABLE = '[+prefix+]manager_login_log';

    const RESULT_SUCCESS = 'success';
    const RESULT_FAILURE = 'failure';

    // 列の長さ（文字数。manager/includes/setup/create_tables.sql の定義と同じ）
    const USERNAME_MAX = 255;
    const USER_AGENT_MAX = 255;

    // 1 回の prune() で消す行数の上限（残りは次のログインで消える）
    const PRUNE_LIMIT = 1000;
    // places() の既定の件数
    const PLACES_LIMIT = 20;

    /**
     * 理由と結果。理由の値の正はここ。表示名は言語キー login_history_reason_<理由>。
     * 成功は「どう入ったか」、失敗は「どこで止まったか」
     */
    const REASONS = [
        'password' => self::RESULT_SUCCESS,
        'plugin' => self::RESULT_SUCCESS,
        'reset_link' => self::RESULT_SUCCESS,
        'auth_token' => self::RESULT_SUCCESS,
        'remember_token' => self::RESULT_SUCCESS,
        'wrong_password' => self::RESULT_FAILURE,
        'unknown_user' => self::RESULT_FAILURE,
        'blocked' => self::RESULT_FAILURE,
        'locked' => self::RESULT_FAILURE,
        'captcha' => self::RESULT_FAILURE,
        'ip_denied' => self::RESULT_FAILURE,
        'day_denied' => self::RESULT_FAILURE,
        'reset_link_invalid' => self::RESULT_FAILURE,
        'invalid_token' => self::RESULT_FAILURE,
        'remember_token_reused' => self::RESULT_FAILURE,
    ];

    /**
     * 表があるか。1 要求で 1 回だけ確かめる。アップデーターを通す前の古いサイトには表がない
     */
    public static function tableReady(): bool
    {
        static $ready = null;
        if ($ready === null) {
            $ready = (bool) db()->tableExists(self::TABLE);
        }
        return $ready;
    }

    /**
     * ログインの試みを 1 行記録する。表がないとき（アップデーターを通す前）は、書かずにシステムログへ警告を残し、ログインは止めない。
     * 表があって書けない DB の障害のときは、ほかの書き込みと同じく DBAPI の messageQuit() で処理ごと止まる。
     *
     * @param string $reason      REASONS の鍵。知らない値は InvalidArgumentException
     * @param int    $internalKey ユーザーの ID（存在しないユーザーは 0）
     * @param string $username    入力された名前（そのまま。長いときは切り詰める）
     */
    public static function record(string $reason, int $internalKey, string $username): bool
    {
        if (!isset(self::REASONS[$reason])) {
            throw new InvalidArgumentException('Unknown login history reason: ' . $reason);
        }
        if (!self::tableReady()) {
            evo()->logEvent(
                0,
                2,
                'Could not record the login attempt because the login history table is missing. Run the updater.',
                'Login',
                ['reason' => $reason]
            );
            return false;
        }

        $ip = (string) serverv('REMOTE_ADDR', '');
        if (filter_var($ip, FILTER_VALIDATE_IP) === false) {
            $ip = '';
        }

        $id = db()->insert(
            db()->escape([
                'internalKey' => max(0, $internalKey),
                'username' => self::storable($username, self::USERNAME_MAX),
                'logged_at' => request_time(),
                'ip' => $ip,
                'user_agent' => self::storable(user_agent(), self::USER_AGENT_MAX),
                'result' => self::REASONS[$reason],
                'reason' => $reason,
            ]),
            self::TABLE
        );
        return (bool) $id;
    }

    /**
     * 列に書ける形にする（リクエストの値で INSERT が失敗してログインが止まらないようにする）。
     * 長さに切り詰め、4 バイトの文字（絵文字など U+10000 以上）は U+FFFD に置き換える。
     * 文字セットを utf8（utf8mb3）のまま使っているサイトでは、4 バイトの文字を書くと厳格な SQL モードで INSERT が失敗するため。
     * 保存先の文字セットを見分けず、いつも置き換える（記録の目的には足りる）。db()->escape() の前の生の値で行う
     */
    private static function storable($value, int $max): string
    {
        return (string) preg_replace('/[\x{10000}-\x{10FFFF}]/u', "\u{FFFD}", fit_text($value, $max));
    }

    /**
     * 保存日数（login_log_keep_days）より古い行を削除する。0 なら消さない。
     * 一番古い時刻だけを索引で見て、期限を過ぎた行があるときだけ DELETE する（1 回に PRUNE_LIMIT 行まで）。
     *
     * @return int 削除した件数
     */
    public static function prune(?int $now = null): int
    {
        $days = max(0, (int) config('login_log_keep_days'));
        if ($days === 0 || !self::tableReady()) {
            return 0;
        }

        $oldest = db()->getValue(
            db()->select('MIN(logged_at)', self::TABLE)
        );
        if ($oldest === null) {
            return 0;
        }
        $cutoff = ($now ?? request_time()) - $days * 86400;
        if ((int) $oldest >= $cutoff) {
            return 0;
        }

        db()->delete(
            self::TABLE,
            sprintf('logged_at < %d', $cutoff),
            'logged_at',
            (string) self::PRUNE_LIMIT
        );
        $deleted = (int) db()->getAffectedRows();
        if ($deleted > 0) {
            evo()->logEvent(0, 1, 'Removed old login history', 'Login', [
                'deleted' => $deleted,
                'keep_days' => $days,
            ]);
        }
        return $deleted;
    }

    /**
     * 絞り込みの WHERE を組む。画面と CLI はこれだけを使う。空の鍵は条件にしない。
     * 鍵: user（int。internalKey）・username（完全一致）・ip（完全一致）・result（success / failure）
     */
    public static function where(array $filters): string
    {
        $conditions = [];
        if ((int) ($filters['user'] ?? 0) > 0) {
            $conditions[] = sprintf('internalKey=%d', (int) $filters['user']);
        }
        if ((string) ($filters['username'] ?? '') !== '') {
            $conditions[] = sprintf("username='%s'", db()->escape((string) $filters['username']));
        }
        if ((string) ($filters['ip'] ?? '') !== '') {
            $conditions[] = sprintf("ip='%s'", db()->escape((string) $filters['ip']));
        }
        $result = (string) ($filters['result'] ?? '');
        if ($result === self::RESULT_SUCCESS || $result === self::RESULT_FAILURE) {
            $conditions[] = sprintf("result='%s'", $result);
        }
        return implode(' AND ', $conditions);
    }

    public static function count(array $filters): int
    {
        if (!self::tableReady()) {
            return 0;
        }
        return (int) db()->getValue(
            db()->select('COUNT(*)', self::TABLE, self::where($filters))
        );
    }

    /**
     * @param string $orderBy 呼ぶ側が自分の表（ホワイトリスト）から作った式だけを渡す（リクエストの値を渡さない）
     * @return array[]
     */
    public static function rows(array $filters, string $orderBy, int $offset, int $limit): array
    {
        if (!self::tableReady()) {
            return [];
        }
        $rs = db()->select(
            '*',
            self::TABLE,
            self::where($filters),
            $orderBy,
            sprintf('%d,%d', max(0, $offset), max(0, $limit))
        );
        return db()->makeArray($rs) ?: [];
    }

    /**
     * よく使う場所。ユーザーの成功したログインを IP アドレスごとにまとめる（最終の新しい順）。
     *
     * @return array[] ip・first_at・last_at・total
     */
    public static function places(int $internalKey, int $limit = self::PLACES_LIMIT): array
    {
        if (!self::tableReady()) {
            return [];
        }
        $rs = db()->select(
            'ip, MIN(logged_at) AS first_at, MAX(logged_at) AS last_at, COUNT(*) AS total',
            self::TABLE,
            sprintf(
                "internalKey=%d AND result='%s' GROUP BY ip",
                $internalKey,
                self::RESULT_SUCCESS
            ),
            'last_at DESC',
            (string) max(1, $limit)
        );
        return db()->makeArray($rs) ?: [];
    }

    public static function placeCount(int $internalKey): int
    {
        if (!self::tableReady()) {
            return 0;
        }
        return (int) db()->getValue(
            db()->select(
                'COUNT(DISTINCT ip)',
                self::TABLE,
                sprintf("internalKey=%d AND result='%s'", $internalKey, self::RESULT_SUCCESS)
            )
        );
    }

    /**
     * 理由の表示名。知らない値（のちのバージョンで増えた値を古いバージョンで見たときなど）はそのまま返す
     */
    public static function reasonLabel(string $reason): string
    {
        return isset(self::REASONS[$reason]) ? lang('login_history_reason_' . $reason) : $reason;
    }
}
