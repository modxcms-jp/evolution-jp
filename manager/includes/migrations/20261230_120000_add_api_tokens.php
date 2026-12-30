<?php

/**
 * API トークンの発行の権限 issue_api_token を足す。
 *
 * 列を足すときに、管理者のロール（権限と文書グループを管理でき、パスワードを変更できるロール）だけを 1 にする。
 * 列が既にあるときは何もしない（利用者が外した値を戻さない）。
 *
 * 表 manager_api_tokens は、このマイグレーションがあることでサイトがアップデート待ちになり、
 * create_tables.sql が作る。
 */
return static function (EvoMigrationHelper $m) {
    if (!$m->addColumn('user_roles', 'issue_api_token', "int(1) NOT NULL DEFAULT '0' AFTER `save_password`")) {
        return;
    }
    $m->exec(
        sprintf(
            'UPDATE %s SET `issue_api_token`=1 WHERE access_permissions=1 AND web_access_permissions=1 AND change_password=1',
            $m->table('user_roles')
        ),
        'UPDATE user_roles to allow issue_api_token'
    );
    $m->log('Added the issue_api_token permission to administrator roles');
};
