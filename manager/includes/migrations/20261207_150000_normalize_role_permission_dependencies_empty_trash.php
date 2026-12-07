<?php

/**
 * 権限の依存の表に empty_trash → delete_document を足したので、全ロールをもう一度表に合わせる（#1357）。
 *
 * 20261207_140000 は、記録済みのサイトでは流れ直さないため、辺を足すたびにこの形の 1 本を足す（permissions.md の「権限の依存」）。
 * 外したロールは、前の回の role_permission_removals の一覧に足す（同じロールは外した権限を合わせる）。
 * 前に「次からこの警告を表示しない」を押していても、新しく外したものがあれば出し直す（_hide_configcheck_role_permission_removals を消す）。
 * 外れるものが無ければ何も書かない。外したあとは表に合うので、何度流しても同じ結果になる。
 */
return static function (EvoMigrationHelper $m) {
    $removals = $m->removeUnmetRolePermissions();
    if (!$removals) {
        return;
    }

    $previous = json_decode((string)$m->setting('role_permission_removals', ''), true);
    $merged = [];
    foreach (is_array($previous) ? $previous : [] as $role) {
        if (is_array($role) && isset($role['id'], $role['name'], $role['removed']) && is_array($role['removed'])) {
            $merged[(int)$role['id']] = $role;
        }
    }
    foreach ($removals as $role) {
        $id = $role['id'];
        if (isset($merged[$id])) {
            $merged[$id]['removed'] = array_values(array_unique(array_merge($merged[$id]['removed'], $role['removed'])));
            continue;
        }
        $merged[$id] = $role;
    }
    ksort($merged);
    $m->saveSetting(
        'role_permission_removals',
        json_encode(array_values($merged), JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_INVALID_UTF8_SUBSTITUTE)
    );
    $m->deleteSetting('_hide_configcheck_role_permission_removals');
};
