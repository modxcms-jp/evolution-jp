<?php

/**
 * ロールの権限 file_edit（ファイルの変更と削除）を足す。
 *
 * 今の動きを変えないため、列を足すときに既存のすべてのロールを 1 にする。
 * 値を入れ終えた列には何もしない（利用者が外した値を戻さない）。
 */
return static function (EvoMigrationHelper $m) {
    if ($m->addRolePermissionColumn('file_edit', 'file_upload', '1')) {
        $m->log('Added the file_edit permission to all roles');
    }
};
