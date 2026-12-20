<?php

/**
 * テンプレート・テンプレート変数・チャンク・スニペット・プラグインの表に、作成日時（createdon）と更新日時（editedon）の列を足す。
 * 値は Unix 時刻で、0 は「記録が無い」。今ある行の日時は分からないので補わず、0 のままにする（偽の日時を本当の記録に見せない）。
 * 列がある表は何もしない。表と列は消さない。モジュールの表は対象外。
 */
return static function (EvoMigrationHelper $m) {
    $tables = ['site_templates', 'site_tmplvars', 'site_htmlsnippets', 'site_snippets', 'site_plugins'];
    $columns = [
        'createdon' => "int(11) NOT NULL DEFAULT '0' COMMENT 'Unix time the row was created (0: unknown)'",
        'editedon' => "int(11) NOT NULL DEFAULT '0' COMMENT 'Unix time a user last changed the row (0: unknown)'",
    ];
    foreach ($tables as $table) {
        foreach ($columns as $column => $definition) {
            if ($m->addColumn($table, $column, $definition)) {
                $m->log('Added the column', ['table' => $table, 'column' => $column]);
            }
        }
    }
};
