<?php

/**
 * 文書グループの絞り込みを受けないロールは、管理者（access_permissions と web_access_permissions の両方を持つ）だけ（#1357）。
 * グループ管理機能を使うサイトで、save_role があって管理者でないロールは文書グループに絞られるので、知らせる。
 *
 * ロールの値は変えない。該当するロールの id・名前は、システムログ（警告）とシステム設定 role_document_groups（JSON）に残し、
 * 設定の確認（ダッシュボード）が、ロールを開ける人に知らせる。何度流しても同じ結果になる。
 */
return static function (EvoMigrationHelper $m) {
    if (!$m->tableExists('user_roles') || (string)$m->setting('use_udperms', '0') !== '1') {
        return;
    }
    $roles = [];
    $rows = $m->rows(sprintf(
        'SELECT id, name FROM %s WHERE save_role=1 AND (access_permissions<>1 OR web_access_permissions<>1) ORDER BY id',
        $m->table('user_roles')
    ));
    foreach ($rows as $row) {
        $roles[] = ['id' => (int)$row['id'], 'name' => (string)$row['name']];
    }
    if (!$roles) {
        return;
    }
    $m->log('Roles that are not administrators are now limited by document groups', ['roles' => $roles], 2);
    $m->saveSetting(
        'role_document_groups',
        json_encode($roles, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_INVALID_UTF8_SUBSTITUTE)
    );
};
