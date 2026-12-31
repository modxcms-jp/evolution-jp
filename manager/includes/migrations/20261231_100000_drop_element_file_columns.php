<?php

/**
 * 要素の表の、使わない列 `body_hash`（本体のある 5 つの表）と `body_source`（チャンクとテンプレート）を削除する。
 * 既定値でない値がある列は、残してログに書く。
 */
return static function (EvoMigrationHelper $m) {
    $columns = [
        'body_hash' => ['default' => '', 'tables' => ['site_snippets', 'site_plugins', 'site_modules', 'site_htmlsnippets', 'site_templates']],
        'body_source' => ['default' => 'db', 'tables' => ['site_htmlsnippets', 'site_templates']],
    ];

    $kept = [];
    foreach ($columns as $column => $target) {
        foreach ($target['tables'] as $table) {
            if (!$m->tableExists($table) || !$m->columnExists($table, $column)) {
                continue;
            }
            $used = $m->rows(sprintf(
                "SELECT 1 FROM %s WHERE `%s`<>'%s' LIMIT 1",
                $m->table($table),
                $column,
                $target['default']
            ), "Look for values in {$table}.{$column}");
            if ($used) {
                $kept[] = "{$table}.{$column}";
                continue;
            }
            $m->dropColumnIfExists($table, $column);
        }
    }
    if ($kept) {
        $m->log('Kept unused columns that have values. They can be dropped if the values are not needed', [
            'columns' => $kept,
        ]);
    }
};
