<?php

/**
 * 全ロールの権限を、権限の依存の表（ManagerAPI の PERMISSION_DEPENDENCIES）に合わせる（#1357）。
 *
 * 要る権限が無い権限は、足さずに外す（例: edit_document の無いロールの save_document・delete_document）。
 * 外したロールの id・名前・権限は、ロールごとにシステムログ（警告）へ、最後にまとめてシステム設定 role_permission_removals（JSON）へ残す。
 * 設定の確認（ダッシュボード）が設定を読んで、ロールを開ける人に知らせる。
 *
 * `assets/docs/migrations.md` の「利用者の設定を上書きしない」の例外（依存に合わない権限を外す）。
 * 値を問わず表のとおりに当てる。配布した既定のロールは表に合うので外れない。
 * 外れるものが無ければ何も書かない（流し直しても、前の回の設定とログを消さない）。外したあとは表に合うので、何度流しても同じ結果になる。
 */
return static function (EvoMigrationHelper $m) {
    if (!$m->tableExists('user_roles')) {
        return;
    }

    $removals = [];
    foreach ($m->rows(sprintf('SELECT * FROM %s ORDER BY id', $m->table('user_roles'))) as $row) {
        $result = manager()->normalizeRolePermissions($row);
        // 列の無い権限は 0 とみなされるだけで、外す対象にならない（列がある権限だけを書く）
        $removed = array_values(array_filter($result['removed'], static function ($permission) use ($row) {
            return array_key_exists($permission, $row);
        }));
        if (!$removed) {
            continue;
        }
        $set = [];
        foreach ($removed as $permission) {
            $set[] = sprintf('`%s`=0', $permission);
        }
        $m->exec(
            sprintf(
                'UPDATE %s SET %s WHERE id=%d',
                $m->table('user_roles'),
                implode(', ', $set),
                (int)$row['id']
            ),
            'UPDATE the role permissions that lack the permissions they need'
        );
        $removal = ['id' => (int)$row['id'], 'name' => (string)$row['name'], 'removed' => $removed];
        $removals[] = $removal;
        // 途中で失敗して流し直しても、先に外したロールの知らせがログに残るように、ロールごとに UPDATE の直後に書く
        $m->log('Removed role permissions that lack the permissions they need', ['roles' => [$removal]], 2);
    }

    if (!$removals) {
        return;
    }
    $m->saveSetting(
        'role_permission_removals',
        json_encode($removals, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_INVALID_UTF8_SUBSTITUTE)
    );
};
