<?php

require_once __DIR__ . '/cookie_token.class.inc.php';
require_once __DIR__ . '/manager_login.class.inc.php';

/**
 * 外部のプログラムが、管理画面のユーザーとして API を使うためのトークン（表 manager_api_tokens）。
 *
 * 値の形とハッシュは EvoCookieToken の static メソッドを使う。DB にはバリデーターの SHA-256 だけを置き、
 * 値は issue() の戻り値でしか得られない。
 * tokenFromHeaders()・accepts()・expiresAt()・isValidName() は DB・$modx に触れない（単体テストの対象）。
 */
class EvoApiToken
{
    /** 発行と、トークンでの要求に要るロールの権限 */
    const PERMISSION = 'issue_api_token';

    /** 期限に選べる日数。0 は無期限 */
    const DAYS = [30, 90, 365, 0];

    const DEFAULT_DAYS = 365;

    /** 名前の文字数の上限 */
    const NAME_MAX = 100;

    /** 最後に使った日時を書き直す間隔（秒） */
    private const TOUCH_INTERVAL = 3600;

    private const TABLE = 'manager_api_tokens';

    /**
     * X-Api-Token と Authorization から、照合する値を選ぶ。X-Api-Token があれば Authorization は見ない
     * （Basic 認証を掛けたサイトでは Authorization がそちらに使われる）
     *
     * @return string 値が無ければ空文字
     */
    public static function tokenFromHeaders(string $apiToken, string $authorization): string
    {
        $apiToken = trim($apiToken);
        if ($apiToken !== '') {
            return $apiToken;
        }
        return preg_match('/\A\s*Bearer\s+(\S+)\s*\z/i', $authorization, $m) ? $m[1] : '';
    }

    /**
     * 行の期限が来ておらず、バリデーターが一致するか
     */
    public static function accepts(array $row, string $validator, int $now): bool
    {
        $expiresAt = (int) $row['expires_at'];
        if ($expiresAt !== 0 && $expiresAt <= $now) {
            return false;
        }
        return hash_equals((string) $row['validator_hash'], EvoCookieToken::hashValidator($validator));
    }

    /**
     * 期限の時刻。無期限は 0
     */
    public static function expiresAt(int $days, int $now): int
    {
        if (!in_array($days, self::DAYS, true)) {
            throw new InvalidArgumentException("Unsupported API token lifetime: {$days}");
        }
        return $days === 0 ? 0 : $now + $days * 86400;
    }

    /**
     * 名前が、空白だけでなく NAME_MAX 文字以内か
     */
    public static function isValidName(string $name): bool
    {
        return trim($name) !== '' && mb_strlen($name, 'UTF-8') <= self::NAME_MAX;
    }

    /**
     * ロールに、トークンの発行と利用の権限があるか
     *
     * @param int|string $role ロールの ID
     */
    public static function roleAllows($role): bool
    {
        return (int) (manager()->getMgrPermissions($role)[self::PERMISSION] ?? 0) === 1;
    }

    /**
     * 今の要求のトークンを照合し、通れば、発行した人が管理画面を使っている状態にする。
     * PHP のセッションを始めていない要求（MODX_SESSIONLESS）で呼ぶ
     */
    public static function authenticate(): bool
    {
        $token = EvoCookieToken::parse(self::tokenFromHeaders(
            (string) serverv('HTTP_X_API_TOKEN'),
            evo()->getAuthorizationHeader()
        ));
        if (!$token) {
            return false;
        }

        $now = request_time();
        $row = db()->table(self::TABLE)->where('selector', $token['selector'])->first();
        if (!$row || !self::accepts($row, $token['validator'], $now)) {
            return false;
        }

        // 失敗回数による一時ロックでは止めない（他人がログインに失敗するだけで、API を止められないように）
        $userId = (int) $row['internalKey'];
        $user = evo()->getUserInfo($userId);
        if (!$user || isUserBlockedByAdmin($user) || managerLoginRestrictionReason($userId) !== null) {
            return false;
        }
        if (!self::roleAllows($user['role'])) {
            return false;
        }

        // 予約の反映はキャッシュを作り直し、そのとき設定をサイトの値で上書きする。
        // ユーザーの設定（許可するリソースなど）が残るように、ユーザーの設定を読む前に反映する
        evo()->updatePublishStatus();

        // 権限・文書グループ・許可するリソースの判定が管理画面と同じ答えになるように、ログイン中の値を入れてから設定を読み直す
        EvoManagerLogin::fillSession($user);
        define('IN_MANAGER_MODE', 'true');
        evo()->getSettings();
        // ユーザーの設定で管理画面を使えない人は、API も使えない（manager/index.php の締め出しと同じ見方）
        $allowManagerAccess = evo()->config('allow_manager_access');
        if ($allowManagerAccess !== null && $allowManagerAccess == 0) {
            return false;
        }

        if ($now - (int) $row['last_used_at'] >= self::TOUCH_INTERVAL) {
            db()->table(self::TABLE)->where('id', (int) $row['id'])->update(['last_used_at' => $now]);
        }
        return true;
    }

    /**
     * 1 つ発行する。値を返すのはここだけ
     *
     * @return array ['id' => int, 'token' => string]
     */
    public static function issue(int $userId, string $name, int $days): array
    {
        $now = request_time();
        $expiresAt = self::expiresAt($days, $now);
        $token = EvoCookieToken::generate();
        $id = db()->table(self::TABLE)->insert([
            'internalKey' => $userId,
            'name' => $name,
            'selector' => $token['selector'],
            'validator_hash' => EvoCookieToken::hashValidator($token['validator']),
            'created_at' => $now,
            'last_used_at' => 0,
            'expires_at' => $expiresAt,
        ]);
        return [
            'id' => (int) $id,
            'token' => EvoCookieToken::cookieValue($token['selector'], $token['validator']),
        ];
    }

    /**
     * 発行したトークン（新しい順。ハッシュは含めない）
     *
     * @param int|null $userId null なら全員の分
     */
    public static function rows(?int $userId = null): array
    {
        $query = db()->table(self::TABLE)->orderBy('created_at', 'desc')->orderBy('id', 'desc');
        if ($userId !== null) {
            $query->where('internalKey', $userId);
        }
        return $query->get(['id', 'internalKey', 'name', 'created_at', 'last_used_at', 'expires_at']);
    }

    /**
     * 1 つ取り消す
     *
     * @param int|null $userId 渡すと、そのユーザーの行だけを消す
     * @return bool 消したとき true
     */
    public static function revoke(int $id, ?int $userId = null): bool
    {
        $query = db()->table(self::TABLE)->where('id', $id);
        if ($userId !== null) {
            $query->where('internalKey', $userId);
        }
        return $query->delete() > 0;
    }

    /**
     * 表があるか（アップデーターを通す前は無い）
     */
    public static function tableReady(): bool
    {
        return (bool) db()->tableExists('[+prefix+]' . self::TABLE);
    }

    /**
     * そのユーザーのトークンをすべて取り消す。表が無ければトークンも無いので 0
     *
     * @return int 消した行数
     */
    public static function revokeAll(int $userId): int
    {
        if (!self::tableReady()) {
            return 0;
        }
        return db()->table(self::TABLE)->where('internalKey', $userId)->delete();
    }
}
