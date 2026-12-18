<?php

require_once __DIR__ . '/cookie_token.class.inc.php';
require_once __DIR__ . '/manager_login.class.inc.php';
require_once __DIR__ . '/login_log.class.inc.php';

/**
 * 管理画面の「ログイン状態を維持」（#1893）。
 *
 * ログイン画面でチェックを付けた人のブラウザーに、cookie と DB の表 manager_login_tokens でトークンを持たせ、
 * セッションが切れても、パスワードを入れ直さずに管理画面へ戻れるようにする。https のときだけ働く。
 * トークンの形と作り直しは EvoCookieToken。ここは管理画面のログインとの結びつきを持つ。
 *
 * - issue(): チェックを付けたログインのとき、トークンを発行して cookie を送る
 * - attempt(): セッションがない要求で、cookie からログインし直す（プラグインのイベントは呼ばない）
 * - forget(): ログアウトなどで、このブラウザーのトークンを取り消す
 * - revokeAll(): パスワードの変更・ブロック・削除で、そのユーザーの全ブラウザーを取り消す
 * - sessionStillValid(): トークンで始まったセッションの行が残っているか
 * - passwordStamp(): パスワードを変えたとき、ほかの端末のセッションを切るための指紋
 *
 * 表がないとき（アップデーターを通す前）は、発行も自動のログインもせず、ログインは続ける。
 */
class EvoRememberLogin
{
    const TABLE = '[+prefix+]manager_login_tokens';

    /** トークンの行の ID を持つセッションの値 */
    const SESSION_KEY = 'mgrLoginTokenId';

    public static function cookieName(): string
    {
        return '__Secure-' . session_name() . '_remember';
    }

    public static function days(): int
    {
        return max(0, (int) config('remember_login_days', 30));
    }

    /**
     * 使える状態か。日数が 1 以上で、https のとき
     */
    public static function enabled(): bool
    {
        return self::days() >= 1 && init::is_ssl();
    }

    /**
     * ログインに成功したあと、トークンを発行して cookie を送る。
     * 使えない状態のときは何も発行せず、このブラウザーのトークンを取り消す
     *
     * @return bool 発行したとき true
     */
    public static function issue(int $userId): bool
    {
        if (!self::enabled()) {
            self::forget();
            return false;
        }
        $tokens = self::tokens();
        if (!$tokens->tableReady()) {
            evo()->logEvent(
                0,
                2,
                'Could not issue the remember-login token because the table is missing. Run the updater.',
                'Login',
                ['internalKey' => $userId]
            );
            return false;
        }

        $parsed = EvoCookieToken::parse($tokens->presented());
        if ($parsed) {
            $old = $tokens->find($parsed['selector']);
            if ($old) {
                $tokens->delete((int) $old['id']);
            }
        }

        $tokens->prune();
        $expires = request_time() + self::days() * 86400;
        $issued = $tokens->issue($userId, $expires);
        $tokens->send($issued['cookie'], $expires);
        sessionv('*' . self::SESSION_KEY, $issued['id']);
        return true;
    }

    /**
     * セッションがない要求で、cookie のトークンからログインし直す。
     * フォームのログインと同じ確かめ（managerLoginDenialReason()）を通し、プラグインのイベントは呼ばない
     *
     * @return bool ログインを成立させたとき true
     */
    public static function attempt(): bool
    {
        $tokens = self::tokens();
        if (!$tokens->tableReady()) {
            return false;
        }
        $parsed = EvoCookieToken::parse($tokens->presented());
        $row = $parsed ? $tokens->find($parsed['selector']) : null;
        if (!$row) {
            $tokens->clear();
            return false;
        }
        if (!self::enabled()) {
            return self::reject($tokens, $row);
        }

        $judge = EvoCookieToken::judge($row, $parsed['validator'], request_time());
        $userId = (int) $row['internalKey'];
        if ($judge === EvoCookieToken::JUDGE_EXPIRED) {
            return self::reject($tokens, $row);
        }
        if ($judge === EvoCookieToken::JUDGE_MISMATCH) {
            return self::rejectReused($tokens, $userId);
        }

        $user = evo()->getUserInfo($userId);
        if (!$user) {
            return self::reject($tokens, $row);
        }
        $denial = managerLoginDenialReason($userId);
        if ($denial) {
            EvoLoginLog::record($denial, $userId, (string) $user['username']);
            return self::reject($tokens, $row);
        }

        if ($judge === EvoCookieToken::JUDGE_CURRENT) {
            $value = $tokens->rotate($row);
            if ($value !== null) {
                $tokens->send($value, (int) $row['expires_at']);
            }
        }

        EvoManagerLogin::establish($user);
        sessionv('*' . self::SESSION_KEY, (int) $row['id']);
        EvoLoginLog::record('remember_token', $userId, (string) $user['username']);
        return true;
    }

    /**
     * このブラウザーのトークンを取り消す（行・cookie・セッションの値）。ログイン中のユーザーの行だけを消す
     */
    public static function forget(): void
    {
        $tokens = self::tokens();
        $userId = (int) sessionv('mgrInternalKey', 0);
        if ($tokens->tableReady()) {
            $ids = [(int) sessionv(self::SESSION_KEY, 0)];
            $parsed = EvoCookieToken::parse($tokens->presented());
            if ($parsed) {
                $row = $tokens->find($parsed['selector']);
                $ids[] = $row ? (int) $row['id'] : 0;
            }
            foreach (array_unique(array_filter($ids)) as $id) {
                if ($tokens->exists($id, $userId)) {
                    $tokens->delete($id);
                }
            }
        }
        if ($tokens->presented() !== null) {
            $tokens->clear();
        }
        sessionv('*' . self::SESSION_KEY, null);
    }

    /**
     * そのユーザーのトークンをすべて取り消す
     *
     * @return int 消した行数
     */
    public static function revokeAll(int $userId): int
    {
        $tokens = self::tokens();
        return $tokens->tableReady() ? $tokens->deleteAllFor($userId) : 0;
    }

    /**
     * トークンで始まった（または発行した）セッションの行が、まだ残っているか。
     * セッションにトークンの ID がなければ true。表がないときは、行がないものとして false
     */
    public static function sessionStillValid(): bool
    {
        $id = (int) sessionv(self::SESSION_KEY, 0);
        if (!$id) {
            return true;
        }
        $tokens = self::tokens();
        return $tokens->tableReady() && $tokens->exists($id, (int) sessionv('mgrInternalKey', 0));
    }

    /**
     * パスワードのハッシュの指紋。セッションに持たせ、パスワードを変えたときに、ほかの端末のセッションを切るために比べる
     * （refreshMgrPermissions()。save_password.processor.php が自分のセッションに入れ直す）
     */
    public static function passwordStamp(string $passwordHash): string
    {
        return substr(hash('sha256', $passwordHash), 0, 16);
    }

    private static function tokens(): EvoCookieToken
    {
        return new EvoCookieToken(self::TABLE, self::cookieName(), MODX_BASE_URL . 'manager/');
    }

    /**
     * 使えない・期限切れ・ユーザーが確かめを通らないトークンの行と cookie を消す
     */
    private static function reject(EvoCookieToken $tokens, array $row): bool
    {
        $tokens->delete((int) $row['id']);
        $tokens->clear();
        return false;
    }

    /**
     * 作り直し済みの値より古い値が来たときは、盗まれたものとして、そのユーザーのトークンをすべて消す
     */
    private static function rejectReused(EvoCookieToken $tokens, int $userId): bool
    {
        $tokens->deleteAllFor($userId);
        $tokens->clear();
        $user = evo()->getUserInfo($userId);
        EvoLoginLog::record('remember_token_reused', $userId, $user ? (string) $user['username'] : '');
        evo()->logEvent(
            0,
            2,
            'A remember-login token did not match. All tokens of the user were revoked.',
            'Login',
            ['internalKey' => $userId]
        );
        return false;
    }
}
