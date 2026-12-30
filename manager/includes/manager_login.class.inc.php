<?php

/**
 * 管理画面へのログインを成立させる処理（セッションの組み立てとログイン名の cookie）。
 * フォームのログイン（managerLogin()）と URL のトークン（DocumentParser::token_auth()）が共有する。
 * API のトークン（EvoApiToken::authenticate()）は fillSession() だけを使う。
 */
class EvoManagerLogin
{
    /**
     * セッションを作り直して管理者としてのログインを成立させ、user_attributes を更新する。
     * remove_locks の権限があれば、active_users の古いロックも消す。
     * $user は getUserInfo()・getUserFromName() の行
     */
    public static function establish(array $user): void
    {
        session_regenerate_id(true);

        // 入り直す前のユーザーのトークンの行・パスワードの指紋を引き継がない
        sessionv('*mgrPasswordStamp', null);
        sessionv('*mgrLoginTokenId', null);

        self::fillSession($user);

        // 成功したので失敗回数を戻し、ログインの情報を更新する
        db()->update(
            db()->escape([
                'failedlogincount' => 0,
                'logincount' => $user['logincount'] + 1,
                'lastlogin' => $user['thislogin'],
                'thislogin' => request_time(),
                'sessionid' => session_id()
            ]),
            evo()->getFullTableName('user_attributes'),
            'internalKey=' . (int) $user['internalKey']
        );

        sessionv('*mgrLastlogin', request_time());
        // 表側のセッションの古い作成時刻を引き継がず、インストール前のセッション判定に切られないようにする
        // ドットを含むキーなので sessionv() では入れ子になる。平らなキーのまま書く
        $_SESSION['modx.session.created.time'] = request_time();

        if (evo()->hasPermission('remove_locks')) {
            manager()->remove_locks();
        }
    }

    /**
     * ログイン中のユーザーと権限・文書グループの値を $_SESSION に入れる。
     * ログインの回数や最終ログインは数えない（API のトークンの認証も呼ぶ）
     */
    public static function fillSession(array $user): void
    {
        sessionv('*usertype', 'manager');

        sessionv('*mgrShortname', $user['username']);
        sessionv('*mgrFullname', $user['fullname']);
        sessionv('*mgrEmail', $user['email']);
        sessionv('*mgrValidated', 1);
        sessionv('*mgrInternalKey', $user['internalKey']);
        sessionv('*mgrFailedlogins', $user['failedlogincount']);
        sessionv('*mgrLogincount', $user['logincount']);
        sessionv('*mgrRole', $user['role']);
        sessionv('*mgrPermissions', manager()->getMgrPermissions($user['role']));
        sessionv('*mgrDocgroups', manager()->getMgrDocgroups($user['internalKey']));
    }

    /**
     * ログイン名を覚える cookie（modx_remember_manager）を書く。覚えないときは空にして消す
     */
    public static function rememberUsername(string $username, bool $remember): void
    {
        setcookie(
            'modx_remember_manager',
            $remember ? $username : '',
            [
                'expires' => $remember ? (int) strtotime('+1 month') : request_time() - 3600,
                'path' => MODX_BASE_URL,
                'domain' => '',
                'secure' => init::is_ssl(),
                'httponly' => true,
                'samesite' => 'Lax',
            ]
        );
    }
}
