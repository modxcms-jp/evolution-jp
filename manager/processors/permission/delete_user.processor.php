<?php
if (!isset($modx) || !evo()->isLoggedin()) {
    exit;
}
if (!evo()->hasPermission('delete_user')) {
    alert()->setError(3);
    alert()->dumpError();
}
$id = get_intvar('id');
if (!$id) {
    alert()->setError(2);
    alert()->dumpError();
}

// delete the user, but first check if we are deleting our own record
if ($id == evo()->getLoginUserID()) {
    echo "You can't delete yourself!";
    exit;
}

// 管理者でなければ管理者ユーザーは削除できない（保存の処理と同じ判定）
if (!manager()->isAdmin()) {
    $role = db()->getValue(
        db()->select('role', '[+prefix+]user_attributes', sprintf('internalKey=%d', $id))
    );
    if ($role == 1) {
        echo 'You cannot delete an administrative user.';
        exit;
    }
}

if (!manager()->canManageUser($id)) {
    evo()->webAlertAndQuit(lang('user_not_manageable'), EvoFormFlow::url(['a' => EvoFormFlow::screen('user', 'close')]));
}

$tbl_manager_users = evo()->getFullTableName('manager_users');
$tbl_member_groups = evo()->getFullTableName('member_groups');
$tbl_user_settings = evo()->getFullTableName('user_settings');
$tbl_user_attributes = evo()->getFullTableName('user_attributes');

// get user name
$username = db()->getValue(db()->select('username', $tbl_manager_users, "id='{$id}'", '', 1));
if ($username === false || $username === null) {
    alert()->setError(7);
    alert()->dumpError();
}

// invoke OnBeforeUserFormDelete event
$tmp = ["id" => $id];
evo()->invokeEvent("OnBeforeUserFormDelete", $tmp);

//ok, delete the user.
db()->delete($tbl_manager_users, "id='{$id}'")
or exit("Something went wrong while trying to delete the user...");
db()->delete($tbl_member_groups, "member='{$id}'")
or exit("Something went wrong while trying to delete the user's access permissions...");

// ログイン状態を維持するトークンも削除する
require_once MODX_CORE_PATH . 'remember_login.class.inc.php';
EvoRememberLogin::revokeAll($id);

// delete user settings
db()->delete($tbl_user_settings, "user='{$id}'")
or exit("Something went wrong while trying to delete the user's settings...");

// delete the attributes
db()->delete($tbl_user_attributes, "internalKey='{$id}'")
or exit('Something went wrong while trying to delete the user attributes...');

// invoke OnManagerDeleteUser event
$tmp = [
    "userid" => $id,
    "username" => $username
];
evo()->invokeEvent("OnManagerDeleteUser", $tmp);

// invoke OnUserFormDelete event
$tmp = ['id' => $id];
evo()->invokeEvent("OnUserFormDelete", $tmp);

header('Location: ' . EvoFormFlow::url(['a' => EvoFormFlow::screen('user', 'close')]));
