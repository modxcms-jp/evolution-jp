<?php
// 自分の API トークンの発行と取り消し（a=152）。
// URL: index.php?a=152&op=issue。POST: name・days。応答は JSON の ok・message・token（値は発行できたときだけ）
// URL: index.php?a=152&op=revoke&id=<トークンの ID>。一覧（a=151）へ移る
// 操作ログはトークンの ID と名前つきでここで書く（値は書かない。index.php の記録しない番号）
if (!isset($modx) || !evo()->isLoggedin()) {
    exit;
}
if (!manager()->can('user.api_tokens')) {
    alert()->setError(3);
    alert()->dumpError();
}

require_once MODX_CORE_PATH . 'api_token.class.inc.php';
include_once MODX_CORE_PATH . 'log.class.inc.php';

$op = get_choicevar('op', ['issue', 'revoke'], '');
if ($op === '') {
    alert()->setError(2);
    alert()->dumpError();
}
$userId = (int) evo()->getLoginUserID();

if ($op === 'revoke') {
    $id = get_intvar('id');
    $names = array_column(EvoApiToken::rows($userId), 'name', 'id');
    if (isset($names[$id]) && EvoApiToken::revoke($id, $userId)) {
        (new logHandler)->initAndWriteLog('Revoking an API token', '', '', 152, (string) $id, $names[$id]);
        manager()->notice(lang('api_token_revoked'));
    } else {
        manager()->noticeDialog(hsc(lang('api_token_not_found')), lang('api_tokens'));
    }
    header('Location: index.php?a=151');
    return;
}

header('Content-Type: application/json; charset=utf-8');
header('Cache-Control: no-store');

$name = trim((string) post_strvar('name'));
$days = post_choicevar('days', EvoApiToken::DAYS, '');
$error = '';
if ($name === '' || mb_strlen($name, 'UTF-8') > EvoApiToken::NAME_MAX) {
    $error = lang('api_token_name_invalid');
} elseif ($days === '') {
    $error = lang('api_token_days_invalid');
}
if ($error !== '') {
    echo js_value(['ok' => false, 'message' => $error, 'token' => '']);
    return;
}

$issued = EvoApiToken::issue($userId, $name, $days);
(new logHandler)->initAndWriteLog('Issuing an API token', '', '', 152, (string) $issued['id'], $name);
echo js_value(['ok' => true, 'message' => '', 'token' => $issued['token']]);
