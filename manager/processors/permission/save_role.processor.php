<?php
if (!isset($modx) || !evo()->isLoggedin()) {
    exit;
}
require_once MODX_CORE_PATH . 'role_permissions.class.inc.php';
if (!evo()->hasPermission('save_role')) {
    alert()->setError(3);
    alert()->dumpError();
}

$name = trim(post_strvar('name'));
// 新規（new）と更新（edit）以外は拒否する
$mode = EvoFormFlow::postedMode('role');
$description = trim(post_strvar('description'));

// setup fields（権限は画面から 1 か 0 で送られる。1 以外は 0 として扱う）
$fields = [
    'name' => db()->escape($name),
    'description' => db()->escape($description),
];
foreach (EvoRolePermissions::names() as $key) {
    $fields[$key] = post_intvar($key) === 1 ? 1 : 0;
}

$id = 0;
$currentName = null;
if ($mode === 'edit') {
    $id = post_intvar('id');
    $row = $id ? db()->table('user_roles')->where('id', $id)->first() : null;
    if (!$row) {
        alert()->setError(2);
        alert()->dumpError();
        exit;
    }
    if (!manager()->canEditRole($row)) {
        alert()->setError(3);
        alert()->dumpError();
    }
    $currentName = $row['name'];
} elseif ($mode !== 'new') {
    alert()->setError(2);
    alert()->dumpError();
    exit;
}

// 入力を残して編集画面に戻し、理由を知らせる
$refuse = static function (string $message) use ($mode, $id): void {
    manager()->saveFormValues(EvoFormFlow::screen('role', $mode));
    evo()->webAlertAndQuit($message, EvoFormFlow::formUrl('role', $mode, $id, EvoFormFlow::postedAfterSave()));
};

if ($name === '') {
    $refuse(lang('role_name_required'));
}
if ($name !== $currentName && db()->table('user_roles')->where('name', $name)->where('id', '<>', $id)->exists()) {
    $refuse(sprintf(lang('duplicate_name_found_general'), lang('role'), $name));
}

foreach (['name' => [$name, 'role_name'], 'description' => [$description, 'resource_description']] as $field => [$value, $label]) {
    if (mb_strlen($value, 'UTF-8') > EvoRolePermissions::TEXT_LENGTHS[$field]) {
        $refuse(sprintf(lang('field_too_long'), lang($label), EvoRolePermissions::TEXT_LENGTHS[$field]));
    }
}

// 持たない権限を外してから、要る権限の無い権限を足さずに外す（画面の値を信じない。表は ManagerAPI の PERMISSION_DEPENDENCIES）
$limited = manager()->limitRolePermissions($fields);
$normalized = manager()->normalizeRolePermissions($limited['permissions']);
$fields = $normalized['permissions'];

// 管理者が 1 人もいなくなる変更は断る
if ($mode === 'edit' && !ManagerAPI::isAdminRole($fields) && manager()->isLastAdminRole($id)) {
    $refuse(lang('role_last_admin'));
}

if ($mode === 'new') {
    $id = db()->insert($fields, '[+prefix+]user_roles');
    $saved = (bool)$id;
} else {
    // 変更はログイン中のユーザーにも次のリクエストで反映される（accesscontrol.inc.php）
    $saved = (bool)db()->update($fields, '[+prefix+]user_roles', "id='{$id}'");
}
if (!$saved) {
    $refuse(lang('role_save_failed'));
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
