<?php

/**
 * 古い配布の Editor（ロール 2）の delete_document と empty_trash の入れ替わりを直す。
 *
 * 1.0.20J〜1.2.6J の install/sql/default_settings.sql の Editor の行は、列に move_document を足したとき
 * 値を足し忘れ、move_document より後ろの値が 1 つずつずれていた（delete_document が 0 で empty_trash が 1）。
 * 権限の依存（empty_trash は delete_document を要る）で empty_trash が外れて、削除もごみ箱を空にするもできないロールにならないよう、
 * 依存でそろえるマイグレーション（20261207_140000）より前に直す。
 * id 2・名前 Editor で、その配布の値（今ある列だけ）がすべて同じ行だけを直す。1 つでも違えば利用者が変えたものとみなして触らない。
 * 直すのは delete_document を 1、empty_trash を 0 にすることだけ。
 */
return static function (EvoMigrationHelper $m) {
    if (!$m->tableExists('user_roles')) {
        return;
    }

    // 1.0.20J〜1.2.6J の配布の Editor の値。1 の列だけを書き、ほかの列は 0
    $granted = [
        'frames', 'home', 'view_document', 'new_document', 'save_document', 'move_document', 'publish_document',
        'empty_trash', 'action_ok', 'logout', 'help', 'credits', 'edit_chunk', 'save_chunk', 'empty_cache',
        'edit_document', 'change_password', 'error_dialog', 'about', 'file_manager', 'save_password', 'exec_module',
        'view_unpublished', 'remove_locks', 'view_schedule',
    ];
    $columns = array_merge($granted, [
        'delete_document', 'messages', 'new_user', 'edit_user', 'logs', 'edit_parser', 'save_parser', 'edit_template',
        'settings', 'new_template', 'save_template', 'delete_template', 'edit_snippet', 'new_snippet', 'save_snippet',
        'delete_snippet', 'new_chunk', 'delete_chunk', 'save_user', 'delete_user', 'edit_role', 'save_role',
        'delete_role', 'new_role', 'access_permissions', 'bk_manager', 'new_plugin', 'edit_plugin', 'save_plugin',
        'delete_plugin', 'new_module', 'edit_module', 'save_module', 'delete_module', 'view_eventlog',
        'delete_eventlog', 'manage_metatags', 'edit_doc_metatags', 'new_web_user', 'edit_web_user', 'save_web_user',
        'delete_web_user', 'web_access_permissions', 'import_static', 'export_static',
    ]);

    $where = ['`id`=2', "`name`='Editor'"];
    foreach ($columns as $column) {
        if (!$m->columnExists('user_roles', $column)) {
            continue;
        }
        $where[] = sprintf('`%s`=%d', $column, in_array($column, $granted, true) ? 1 : 0);
    }
    $m->exec(
        sprintf(
            'UPDATE %s SET `delete_document`=1, `empty_trash`=0 WHERE %s',
            $m->table('user_roles'),
            implode(' AND ', $where)
        ),
        'UPDATE the shifted permissions of role 2'
    );
    if ((int)db()->getAffectedRows()) {
        $m->log('Fixed the shifted permissions of role 2', ['columns' => ['delete_document', 'empty_trash']]);
    }
};
