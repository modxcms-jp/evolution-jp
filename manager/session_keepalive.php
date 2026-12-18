<?php
/**
 * session_keepalive.php
 *
 * This page is requested once in awhile to keep the session alive and kicking.
 */
define('MODX_API_MODE', true);
define('IN_MANAGER_MODE', 'true');
$self = 'manager/session_keepalive.php';
$base_path = str_replace(['\\', $self], ['/', ''], __FILE__);
include_once($base_path . 'manager/includes/document.parser.class.inc.php');
$modx = new DocumentParser;

// Keep it alive
header('Content-type: application/json');

// 予約の反映（updatePublishStatus()）はトップページなどの設定を使うので、既定値ではなく保存した設定を読んでおく。
// セッションが無いときは、ここで自動のログイン（ログイン状態の維持）が動く
$modx->getSettings();

if (!sessionv('mgrValidated')) {
    exit('{"status":null}');
}

$currentTok = md5(session_id());
if (get_strvar('tok') !== $currentTok) {
    // 開いている画面のセッションは無くなったが、同じユーザーでログインが戻った。
    // 別のユーザーのログインなら null を返す（画面側が、入力中の作業がなければ開き直す）
    if (
        get_intvar('uid') === (int)sessionv('mgrInternalKey')
        && serverv('HTTP_X_REQUESTED_WITH') === 'XMLHttpRequest'
    ) {
        echo json_encode([
            'status' => 'renewed',
            'tok' => $currentTok,
            'csrf' => getCurrentCsrfToken(),
        ]);
        exit;
    }
    exit('{"status":null}');
}

$modx->updatePublishStatus();
db()->update(
    "lasthit=" . request_time(),
    '[+prefix+]active_users',
    where('internalKey', '=', (int)sessionv('mgrInternalKey'))
);
echo '{"status":"ok"}';
