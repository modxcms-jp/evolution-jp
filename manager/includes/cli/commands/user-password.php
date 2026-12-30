<?php
/**
 * Command: user:password
 * Description: 管理ユーザーのパスワードを設定し直す。決まりとハッシュは EvoPasswordPolicy。
 * 管理画面で変えたときと同じく、ログイン状態を維持するトークンと API トークンを取り消して OnManagerChangePassword を発火し、
 * 加えてログインの失敗による一時ロックを解く（管理者が付けたブロックは解かない）。
 * パスワードは引数で受けない（シェルの履歴とプロセスの一覧に残るため）
 */

require_once MODX_CORE_PATH . 'password_policy.class.inc.php';
require_once MODX_CORE_PATH . 'remember_login.class.inc.php';
require_once MODX_CORE_PATH . 'api_token.class.inc.php';

$usage = implode("\n", [
    'Usage: php evo.php user:password <login name>',
    '  Sets a new password for a manager user.',
    '  The password is asked for in the terminal, or read from the environment variable EVO_ADMIN_PASSWORD.',
    '  It is not accepted as an argument.',
]);

// 読んだらすぐ環境から消す（子のプロセスへ渡さない）
$envPassword = getenv('EVO_ADMIN_PASSWORD');
putenv('EVO_ADMIN_PASSWORD');

if (in_array('--help', $args, true)) {
    cli_out($usage);
    return;
}
if (count($args) !== 1 || $args[0] === '' || $args[0][0] === '-') {
    cli_usage($usage);
}

// ログイン名の照合は管理画面のログインと同じ（login.processor.php と同じく、メールアドレスでも引ける）
evo()->config['login_by'] = 'username,email';
$user = evo()->getUserFromName($args[0]);
if (!$user) {
    cli_usage('Error: no such manager user. Nothing was changed.');
}
$userId = (int) $user['id'];
$username = (string) $user['username'];

if ($envPassword === '') {
    cli_usage('Error: EVO_ADMIN_PASSWORD is set but empty. Nothing was changed.');
}
if ($envPassword !== false) {
    $password = $envPassword;
    $subject = 'EVO_ADMIN_PASSWORD';
} else {
    if (!cli_can_hide_input()) {
        cli_usage(
            'Error: cannot ask for the password without showing it. '
            . 'Run this command in a terminal, or pass the password in the environment variable EVO_ADMIN_PASSWORD. '
            . 'Nothing was changed.'
        );
    }
    $password = cli_prompt_secret('New password: ');
    $confirmation = $password === null ? null : cli_prompt_secret('New password (again): ');
    if ($confirmation === null) {
        cli_usage('Error: could not read the password. Nothing was changed.');
    }
    if ($password !== $confirmation) {
        cli_usage('Error: the passwords do not match. Nothing was changed.');
    }
    $subject = 'The password';
}

// 推測されやすい値は、管理画面と同じ（ログイン名・メールアドレス・氏名・サイト名。ManagerAPI::passwordError()）
$reason = EvoPasswordPolicy::check($password, [
    $username,
    (string) ($user['email'] ?? ''),
    (string) ($user['fullname'] ?? ''),
    (string) config('site_name'),
]);
if ($reason !== '') {
    $message = $reason === 'context'
        ? "{$subject} must not be the same as the login name, the email, the full name or the site name."
        : cli_install_admin_message("password_{$reason}", $subject);
    cli_usage("Error: {$message} Nothing was changed.");
}

try {
    $changed = db()->table('manager_users')
        ->where('id', (string) $userId)
        ->update(['password' => EvoPasswordPolicy::hash($password)]);
} catch (EvoDbException $e) {
    cli_usage('Error: could not change the password: ' . $e->getMessage());
}
if ($changed !== 1) {
    cli_usage('Error: the password was not changed.');
}
// このあとで止まっても、パスワードが変わったことは分かるように、先に出して記録する
cli_out("Password changed for {$username} (ID {$userId}).");
evo()->logEvent(0, 1, 'Changed the password of a manager user', 'user:password', [
    'internalKey' => $userId,
    'username' => $username,
]);

// ロックの状態。blocked=1 の行は触らない（以前の版の一時ロックの形を崩すと、マイグレーションとログインが外せなくなる）。
// 失敗回数が 0 の行の blockeduntil は管理者が付けたもの（failed_login_attempts が 0 だと isTemporaryLoginLock() は区別しない）
$unlock = [];
$failedCount = (int) ($user['failedlogincount'] ?? 0);
if ((int) ($user['blocked'] ?? 0) !== 1 && $failedCount > 0) {
    $unlock['failedlogincount'] = 0;
    if (isTemporaryLoginLock($user)) {
        $unlock['blockeduntil'] = 0;
    }
}

try {
    if ($unlock) {
        db()->table('user_attributes')->where('internalKey', (string) $userId)->update($unlock);
        cli_out(isset($unlock['blockeduntil'])
            ? 'Cleared the temporary lock from failed logins.'
            : 'Reset the failed login count.');
    }
} catch (EvoDbException $e) {
    cli_usage(
        'Error: the password was changed, but the rest of the update failed: ' . $e->getMessage() . "\n"
        . 'Run the command again.'
    );
}

$revoked = EvoRememberLogin::revokeAll($userId);
if ($revoked > 0) {
    cli_out("Revoked {$revoked} remember-login token(s).");
}
$revoked = EvoApiToken::revokeAll($userId);
if ($revoked > 0) {
    cli_out("Revoked {$revoked} API token(s).");
}

if (isUserBlocked(array_merge($user, $unlock))) {
    cli_err(
        'Warning: the account is still blocked, so this user cannot log in. '
        . 'This command does not remove a block set by an administrator.'
    );
}

// ユーザーの編集画面の同じイベントと同じ形（外部と同期するプラグインへ平文を渡す。assets/docs/password-policy.md）
// プラグインの例外は本体が捕まえ、表示・記録して終了コード 1 で止める（エラー報告が 0 のプラグインでは、何も出さずに続ける）
$params = [
    'userid' => $userId,
    'username' => $username,
    'userpassword' => $password,
];
evo()->invokeEvent('OnManagerChangePassword', $params);
