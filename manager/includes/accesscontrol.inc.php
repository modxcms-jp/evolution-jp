<?php
if (!defined('IN_MANAGER_MODE') || IN_MANAGER_MODE != 'true') {
    exit();
}

if (!serverv('HTTP_ACCEPT_LANGUAGE')) {
    header('HTTP/1.0 404 Not Found');
    exit;
}

if (sessionv('mgrValidated') && sessionv('usertype') !== 'manager') {
    @session_destroy();
}

// andrazk 20070416 - if session started before install and was not destroyed yet
$lastInstallTime = (int) config('lastInstallTime');
if ($lastInstallTime && sessionv('modx.session.created.time') && sessionv('mgrValidated')) {
    if (
        (sessionv('modx.session.created.time', 0) < $lastInstallTime)
        && serverv('REQUEST_METHOD') !== 'POST'
    ) {
        if (cookiev(session_name())) {
            session_unset();
            @session_destroy();
        }
        header('HTTP/1.0 307 Redirect');
        header('Location: ' . MODX_MANAGER_URL . 'index.php?installGoingOn=2');
        exit;
    }
}

// ロール設定の変更を反映する（メニューやツリーの部分更新 a=1 も権限で表示を変えるため、action によらず読み直す）。
// 削除・ブロックされたユーザーのセッションは破棄されるので、ログインし直させる
if (sessionv('mgrValidated') && !manager()->refreshMgrPermissions()) {
    if (isEvoPaneRequest() || serverv('HTTP_X_REQUESTED_WITH') === 'XMLHttpRequest') {
        // クライアント側でページ全体を読み直させる（読み直した先でログイン画面が出る）
        header('X-Evo-Login: required');
        exit;
    }
    header('Location: ' . MODX_MANAGER_URL);
    exit;
}

$theme_path = MODX_MANAGER_PATH . sprintf('media/style/%s/', evo()->config('manager_theme'));
$touch_path = manager_login_guard_path();
if (!sessionv('mgrValidated')) {
    // AJAXシェルと管理画面の AJAX（Evo.fetch など）からの要求にはログイン要求を示すヘッダーを返し、
    // クライアント側でフルリロードさせる
    if (isEvoPaneRequest() || serverv('HTTP_X_REQUESTED_WITH') === 'XMLHttpRequest') {
        header('X-Evo-Login: required');
    }
    include __DIR__ . '/accesscontrol-not-mgr.inc.php';
    exit;
}

// log the user action
sessionv('*ip', real_ip());

// 状態を変える操作（csrfProtectedActions() の一覧）は POST でしか受け付けない。GET・HEAD などは 405 で止める。
// 外部の拡張が GET で呼んでいるときに気づけるよう、システムログに残す
if (!is_post() && isCsrfProtectedAction(manager()->action)) {
    evo()->logEvent(0, 2, sprintf(
        'a=%d was requested with %s. Operations that change state accept only POST.',
        (int) manager()->action,
        hsc(serverv('REQUEST_METHOD', ''))
    ), 'Method Not Allowed');
    header('HTTP/1.1 405 Method Not Allowed');
    header('Allow: POST');
    header('Content-Type: text/plain; charset=UTF-8');
    exit('This operation accepts only POST. Please go back and use the button or link on the page.');
}

// CSRF トークンの検証
// - POST はアクションによらず全て検証する（表示系アクションでもフォーム POST が発生するため）。
//   ログインの POST はこの地点（ログイン済みの判定より後）に来ないので、例外は設けない
// - 状態を変える操作は、上で POST だけに絞っている
if (is_post()) {
    // デバッグ: トークン情報を確認
    // トークンそのものは秘密値のため、値ではなく有無・件数だけを記録する
    // （ログの閲覧・転送・バックアップが別の信頼境界になりうるため）
    if (evo()->config('debug', 0)) {
        $debugInfo = [
            'action' => manager()->action,
            'method' => serverv('REQUEST_METHOD', ''),
            'csrf_token_in_post' => postv('csrf_token', '') !== '',
            'csrf_token_in_header' => serverv('HTTP_X_CSRF_TOKEN', '') !== '',
            'csrf_token_in_url' => getv('csrf_token', '') !== '',
            'session_token_count' => count((array) sessionv('csrf_tokens', [])),
        ];
        evo()->logEvent(0, 1, 'CSRF Debug: ' . print_r($debugInfo, true), 'CSRF Token Debug');
    }

    checkCsrfToken();
}

if (in_array((int) manager()->action, ManagerAPI::PANE_KEEPING_ACTIONS, true)) {
    // 本文の画面を移らない操作。編集中の印（action と id）を残し、最後に使った時刻だけを進める
    db()->update(
        ['lasthit' => (int) serverv('REQUEST_TIME', time())],
        '[+prefix+]active_users',
        where('internalKey', '=', (int) evo()->getLoginUserID())
    );
} elseif (manager()->action != 1) {
    // DBAPI は値を呼び出し側で安全化する取り決め。数値は整数化し、SQL に入る値は組み立ての直前にまとめてエスケープする
    $fields = [
        'internalKey' => (int) evo()->getLoginUserID(),
        'username'    => (string) sessionv('mgrShortname'),
        'lasthit'     => (int) serverv('REQUEST_TIME', time()),
        'action'      => (int) manager()->action,
        // 読み取り専用で開いた画面は編集中の id を記録しない（保存できる人が開けなくなるため。editLockedBy() が id で探す）
        'id'          => manager()->isReadOnlyElementEditScreen() ? 0 : any_intvar('id'),
        'ip'          => (string) real_ip()
    ];

    $fields = db()->escape($fields);
    $sql = sprintf(
        "REPLACE INTO %s (%s) VALUES ('%s')",
        evo()->getFullTableName('active_users'),
        implode(',', array_keys($fields)),
        implode("','", array_values($fields))
    );
    if (!db()->query($sql)) {
        echo "error replacing into active users! SQL: " . $sql . "\n" . db()->getLastError();
        exit;
    }
}
if (manager()->action != 1) {
    sessionv('*mgrDocgroups', manager()->getMgrDocgroups(evo()->getLoginUserID()));
}

clearstatcache(true, $touch_path);
if ($touch_path && is_file($touch_path)) {
    @unlink($touch_path);
}

function loadLoginTpl($html) {
    if (!empty($html)) {
        return $html;
    }

    $style_path = MODX_MANAGER_PATH . 'media/style/';
    if (empty(evo()->config('manager_login_tpl'))) {
        if (is_file($style_path . evo()->config('manager_theme') . '/login.tpl')) {
            return file_get_contents($style_path . evo()->config('manager_theme') . '/login.tpl');
        }
        return file_get_contents($style_path . 'common/login.tpl');
    }

    $target = evo()->config('manager_login_tpl');
    if (strpos($target, '@') === 0) {
        $result = evo()->atBind($target);
        if($result) {
            return $result;
        }
    }

    $chunk = evo()->getChunk($target);
    if (!empty($chunk)) {
        return $chunk;
    }
    if (is_file(MODX_BASE_PATH . $target)) {
        return file_get_contents(MODX_BASE_PATH . $target);
    }
    return file_get_contents($style_path . 'common/login.tpl');
}

function installGoingOn()
{
    if (checkInstallProc()) {
        return 1;
    }
    // login_message の番号（1・2）だけを受ける。それ以外（配列を含む）は無いものとして扱う
    return get_choicevar('installGoingOn', [1, 2], false);
}

function checkInstallProc()
{
    $instcheck_path = MODX_CACHE_PATH . 'installProc.inc.php';
    if (!is_file($instcheck_path)) {
        return false;
    }

    global $installStartTime;
    include_once($instcheck_path);
    if (!isset($installStartTime)) {
        return false;
    }

    if ((serverv('REQUEST_TIME', time()) - $installStartTime) > 5 * 60) {
        @unlink($instcheck_path);
        return false;
    }

    if (is_post()) {
        return false;
    }

    if (cookiev(session_name())) {
        session_unset();
        @session_destroy();
    }
    return true;
}
