<?php

/**
 * API トークンの発行の権限 issue_api_token を足す。
 *
 * 列を足すときに、管理者のロール（権限と文書グループを管理でき、パスワードを変更できるロール）だけを 1 にする。
 * 値を入れ終えた列には何もしない（利用者が外した値を戻さない）。
 *
 * 表 manager_api_tokens は、このマイグレーションがあることでサイトがアップデート待ちになり、
 * create_tables.sql が作る。
 */
return static function (EvoMigrationHelper $m) {
    $isAdministrator = 'CASE WHEN access_permissions=1 AND web_access_permissions=1 AND change_password=1 THEN 1 ELSE 0 END';
    if ($m->addRolePermissionColumn('issue_api_token', 'save_password', $isAdministrator)) {
        $m->log('Added the issue_api_token permission to administrator roles');
    }
};
