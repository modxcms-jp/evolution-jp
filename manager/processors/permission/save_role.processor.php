<?php
if (!isset($modx) || !evo()->isLoggedin()) {
    exit;
}
if (!evo()->hasPermission('save_role')) {
    alert()->setError(3);
    alert()->dumpError();
}

$name = trim(post_strvar('name'));
// 新規（new）と更新（edit）以外は拒否する
$mode = EvoFormFlow::postedMode('role');
$description = trim(post_strvar('description'));

if ($name === '') {
    echo 'Please enter a name for this role!';
    exit;
}
$name = db()->escape($name);

// setup fields（権限は画面から 1 か 0 で送られる。1 以外は 0 として扱う）
$fields = [
    'name' => $name,
    'description' => db()->escape($description),
];
foreach (explode(',',
    'frames,home,view_document,new_document,save_document,move_document,publish_document,delete_document,empty_trash,action_ok,logout,help,new_user,edit_user,logs,edit_parser,save_parser,edit_template,settings,credits,new_template,save_template,delete_template,edit_snippet,new_snippet,save_snippet,delete_snippet,edit_chunk,new_chunk,save_chunk,delete_chunk,empty_cache,edit_document,change_password,error_dialog,about,file_manager,file_upload,file_edit,save_user,delete_user,save_password,issue_api_token,edit_role,save_role,delete_role,new_role,access_permissions,bk_manager,new_plugin,edit_plugin,save_plugin,delete_plugin,new_module,edit_module,save_module,delete_module,exec_module,view_eventlog,delete_eventlog,new_web_user,edit_web_user,save_web_user,delete_web_user,web_access_permissions,view_unpublished,export_static,remove_locks,view_schedule') as $key) {
    $fields[$key] = post_intvar($key) === 1 ? 1 : 0;
}

$search_name = null;
if ($mode === 'new') {
    $search_name = $name;
} elseif ($mode === 'edit') {
    $id = post_intvar('id');
    if (!$id) {
        alert()->setError(2);
        alert()->dumpError();
        exit;
    }
    $rs = db()->select('*', '[+prefix+]user_roles', "id='{$id}'");
    $row = db()->getRow($rs);
    if (!$row) {
        alert()->setError(2);
        alert()->dumpError();
        exit;
    }
    if (!manager()->canEditRole($row)) {
        alert()->setError(3);
        alert()->dumpError();
    }
    if ($row['name'] !== $name) {
        $search_name = $row['name'];
    }
} else {
    $search_name = null;
}

if ($search_name && $mode === 'new') {
    $rs = db()->select('id', '[+prefix+]user_roles', "name='{$search_name}'");
    if (0 < db()->count($rs)) {
        echo "An error occured while attempting to save the new role.";
        exit;
    }
}

// 持たない権限を外してから、要る権限の無い権限を足さずに外す（画面の値を信じない。表は ManagerAPI の PERMISSION_DEPENDENCIES）
$limited = manager()->limitRolePermissions($fields);
$normalized = manager()->normalizeRolePermissions($limited['permissions']);
$fields = $normalized['permissions'];

// 管理者が 1 人もいなくなる変更は断る
if ($mode === 'edit' && !ManagerAPI::isAdminRole($fields) && manager()->isLastAdminRole($id)) {
    evo()->webAlertAndQuit(lang('role_last_admin'), EvoFormFlow::formUrl('role', 'edit', $id, EvoFormFlow::postedAfterSave()));
}

switch ($mode) {
    case 'new':
        $id = db()->insert($fields, '[+prefix+]user_roles');
        break;
    case 'edit':
        // 変更はログイン中のユーザーにも次のリクエストで反映される（accesscontrol.inc.php）
        $rs = db()->update($fields, '[+prefix+]user_roles', "id='{$id}'");
        if (!$rs) {
            echo "An error occured while attempting to update the role. <br />" . db()->getLastError();
            exit;
        }
        break;
    default :
        echo "Erm... You supposed to be here now?";
        exit;
}
$notices = [];
if ($limited['removed']) {
    $notices[] = sprintf(lang('notice_role_permissions_not_held'), hsc(implode(', ', $limited['removed'])));
}
if ($normalized['removed']) {
    $notices[] = sprintf(lang('notice_role_permissions_removed'), hsc(implode(', ', $normalized['removed'])));
}
if ($notices) {
    manager()->noticeDialog(implode('<br />', $notices), lang('notice_role_permissions_removed_title'));
}
EvoFormFlow::redirectAfterSave('role', (int)$id, 'close');
