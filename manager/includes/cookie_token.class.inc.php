<?php

/**
 * ブラウザーの cookie と DB の表で、ログインを保つ値（トークン）を扱う（#1893）。
 *
 * cookie の値は「セレクター.バリデーター」。セレクターは DB の行を引くための値（24 文字の 16 進）、
 * バリデーターは本人であることを確かめる値（64 文字の 16 進）。DB にはセレクターと、
 * バリデーターの SHA-256 だけを置き、比べるのは hash_equals() で行う。
 * 使うたびにバリデーターを作り直す（rotate()）。直前の値は GRACE_SECONDS だけ受け入れる（同時の要求のため）。
 *
 * 表の名前・cookie の名前・path はコンストラクターで受けるので、同じ列の形の表（登録済みブラウザなど）でも使える。
 * 列: id, internalKey, selector, validator_hash, prev_validator_hash, rotated_at, created_at, last_used_at, expires_at, ip, user_agent。
 * static のメソッドは DB・cookie・$modx に触れない（単体テストの対象）。
 *
 * 管理画面のログインに使う入口は EvoRememberLogin。
 */
class EvoCookieToken
{
    /** 作り直した直前のバリデーターを受け入れる秒数 */
    const GRACE_SECONDS = 60;

    const JUDGE_CURRENT = 'current';
    const JUDGE_PREVIOUS = 'previous';
    const JUDGE_MISMATCH = 'mismatch';
    const JUDGE_EXPIRED = 'expired';

    private const USER_AGENT_MAX = 255;

    private $table;
    private $cookieName;
    private $cookiePath;

    /**
     * @param string $table      接頭辞つきの表の名前（'[+prefix+]…' の形）
     * @param string $cookieName cookie の名前
     * @param string $cookiePath cookie の path
     */
    public function __construct(string $table, string $cookieName, string $cookiePath)
    {
        $this->table = $table;
        $this->cookieName = $cookieName;
        $this->cookiePath = $cookiePath;
    }

    // ---- 値（DB・cookie に触れない） ----

    /**
     * 新しいセレクターとバリデーターを作る
     *
     * @return array ['selector' => 24 文字の 16 進, 'validator' => 64 文字の 16 進]
     */
    public static function generate(): array
    {
        return [
            'selector' => bin2hex(random_bytes(12)),
            'validator' => bin2hex(random_bytes(32)),
        ];
    }

    /**
     * DB に置くバリデーターの要約（SHA-256 の 16 進 64 文字）
     */
    public static function hashValidator(string $validator): string
    {
        return hash('sha256', $validator);
    }

    public static function cookieValue(string $selector, string $validator): string
    {
        return $selector . '.' . $validator;
    }

    /**
     * cookie の値を分ける。形が違えば null
     *
     * @param mixed $value
     * @return array|null ['selector' => …, 'validator' => …]
     */
    public static function parse($value): ?array
    {
        if (!is_string($value) || !preg_match('/\A([0-9a-f]{24})\.([0-9a-f]{64})\z/', $value, $m)) {
            return null;
        }
        return ['selector' => $m[1], 'validator' => $m[2]];
    }

    /**
     * 表の行と、cookie のバリデーターを突き合わせる
     *
     * @return string current（今の値）/ previous（作り直す直前の値で、猶予の中）/ mismatch / expired（期限切れ）
     */
    public static function judge(array $row, string $validator, int $now): string
    {
        if ((int) ($row['expires_at'] ?? 0) <= $now) {
            return self::JUDGE_EXPIRED;
        }
        $hash = self::hashValidator($validator);
        if (hash_equals((string) ($row['validator_hash'] ?? ''), $hash)) {
            return self::JUDGE_CURRENT;
        }
        $prev = (string) ($row['prev_validator_hash'] ?? '');
        if ($prev !== ''
            && hash_equals($prev, $hash)
            && $now - (int) ($row['rotated_at'] ?? 0) <= self::GRACE_SECONDS
        ) {
            return self::JUDGE_PREVIOUS;
        }
        return self::JUDGE_MISMATCH;
    }

    /**
     * setcookie() に渡す属性。Secure は常に付ける（引数で外せない。https のときだけ使う決まり）
     */
    public static function cookieOptions(int $expires, string $path): array
    {
        return [
            'expires' => $expires,
            'path' => $path,
            'secure' => true,
            'httponly' => true,
            'samesite' => 'Lax',
        ];
    }

    // ---- DB ----

    public function tableReady(): bool
    {
        static $ready = [];
        if (!isset($ready[$this->table])) {
            $ready[$this->table] = (bool) db()->tableExists($this->table);
        }
        return $ready[$this->table];
    }

    /**
     * 1 行を発行する
     *
     * @return array ['id' => 行の ID, 'cookie' => cookie に入れる値]
     */
    public function issue(int $userId, int $expiresAt): array
    {
        $token = self::generate();
        $now = request_time();
        $id = db()->insert(
            db()->escape([
                'internalKey' => max(0, $userId),
                'selector' => $token['selector'],
                'validator_hash' => self::hashValidator($token['validator']),
                'prev_validator_hash' => '',
                'rotated_at' => 0,
                'created_at' => $now,
                'last_used_at' => $now,
                'expires_at' => $expiresAt,
                'ip' => $this->requestIp(),
                'user_agent' => $this->requestUserAgent(),
            ]),
            $this->table
        );
        return [
            'id' => (int) $id,
            'cookie' => self::cookieValue($token['selector'], $token['validator']),
        ];
    }

    public function find(string $selector): ?array
    {
        $row = db()->getRow(
            db()->select('*', $this->table, "selector='" . db()->escape($selector) . "'")
        );
        return $row ?: null;
    }

    /**
     * バリデーターを作り直す。読んだ時点の値のままの行だけを書き換えるので、
     * 同時に 2 つの要求が作り直しても、勝つのは 1 つ
     *
     * @param array $row find() で読んだ行
     * @return string|null 新しい cookie の値。ほかの要求に先を越されたら null
     */
    public function rotate(array $row): ?string
    {
        $validator = self::generate()['validator'];
        db()->update(
            db()->escape([
                'validator_hash' => self::hashValidator($validator),
                'prev_validator_hash' => (string) $row['validator_hash'],
                'rotated_at' => request_time(),
                'last_used_at' => request_time(),
                'ip' => $this->requestIp(),
                'user_agent' => $this->requestUserAgent(),
            ]),
            $this->table,
            sprintf(
                "id=%d AND validator_hash='%s'",
                (int) $row['id'],
                db()->escape((string) $row['validator_hash'])
            )
        );
        if (db()->getAffectedRows() !== 1) {
            return null;
        }
        return self::cookieValue((string) $row['selector'], $validator);
    }

    public function exists(int $id, int $userId): bool
    {
        $row = db()->getRow(
            db()->select('id', $this->table, sprintf('id=%d AND internalKey=%d', $id, $userId))
        );
        return (bool) $row;
    }

    /**
     * 行があり、期限が来ていないか（トークンで始まったセッションを続けてよいか）
     */
    public function isLive(int $id, int $userId, int $now): bool
    {
        $row = db()->getRow(
            db()->select(
                'id',
                $this->table,
                sprintf('id=%d AND internalKey=%d AND expires_at>%d', $id, $userId, $now)
            )
        );
        return (bool) $row;
    }

    public function delete(int $id): void
    {
        db()->delete($this->table, 'id=' . (int) $id);
    }

    /**
     * そのユーザーの行をすべて消す
     *
     * @return int 消した行数
     */
    public function deleteAllFor(int $userId): int
    {
        db()->delete($this->table, 'internalKey=' . (int) $userId);
        return (int) db()->getAffectedRows();
    }

    /**
     * 期限切れの行を消す
     *
     * @return int 消した行数
     */
    public function prune(?int $now = null): int
    {
        db()->delete($this->table, sprintf('expires_at < %d', $now ?? request_time()));
        return (int) db()->getAffectedRows();
    }

    // ---- cookie ----

    /**
     * 要求の cookie の値（文字列でなければ null）
     */
    public function presented(): ?string
    {
        $value = cookiev($this->cookieName);
        return is_string($value) ? $value : null;
    }

    public function send(string $value, int $expires): void
    {
        setcookie($this->cookieName, $value, self::cookieOptions($expires, $this->cookiePath));
    }

    public function clear(): void
    {
        setcookie($this->cookieName, '', self::cookieOptions(request_time() - 86400, $this->cookiePath));
    }

    private function requestIp(): string
    {
        $ip = (string) serverv('REMOTE_ADDR', '');
        return filter_var($ip, FILTER_VALIDATE_IP) === false ? '' : $ip;
    }

    /**
     * 列に書ける形にする。長さに切り詰め、4 バイトの文字は U+FFFD に置き換える（EvoLoginLog と同じ規則）
     */
    private function requestUserAgent(): string
    {
        return (string) preg_replace(
            '/[\x{10000}-\x{10FFFF}]/u',
            "\u{FFFD}",
            fit_text(user_agent(), self::USER_AGENT_MAX)
        );
    }
}
