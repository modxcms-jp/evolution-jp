<?php

/**
 * エレメントのロック（編集画面の「ロック」のチェック）をやめたので、その `locked` 列を消す（Issue #1743）。
 * 対象はスニペット・チャンク・プラグイン・モジュール・テンプレート・テンプレート変数の 6 つの表。
 * 今は、保存の権限（element.<種類>.save）がある人なら、ロックしていたエレメントも編集でき、
 * 保存の権限が無い人には編集画面が読み取り専用で出る。
 *
 * ロックは、やめた機能の設定の印で、利用者のデータとは見なさない。列は値を問わず消す。
 * 消す前に、locked=1 だったエレメントの名前を、種類ごとにシステムログへ 1 回だけ残す（どれをロックしていたかを後から辿れるように）。
 * 列の無い表は触らない。2 回目は、消す列が無いので何もしない。
 *
 * あわせて、名前を変えた JS（element-lock.js → element-readonly.js）の古いファイルを消す（EvoRetiredFiles の element_lock_js）。
 */
return static function (EvoMigrationHelper $m) {
    // 種類 => [表, 名前の列]。マイグレーションは当時の列の名前に固定する（EvoElementTypes の将来の変更に引きずられない）
    $tables = [
        'template' => ['site_templates', 'templatename'],
        'tmplvar' => ['site_tmplvars', 'name'],
        'snippet' => ['site_snippets', 'name'],
        'chunk' => ['site_htmlsnippets', 'name'],
        'plugin' => ['site_plugins', 'name'],
        'module' => ['site_modules', 'name'],
    ];

    $locked = [];
    foreach ($tables as $type => [$table, $nameField]) {
        if (!$m->columnExists($table, 'locked')) {
            continue;
        }
        $rows = $m->rows(sprintf(
            'SELECT `%s` AS name FROM %s WHERE `locked` = 1 ORDER BY `id`',
            $nameField,
            $m->table($table)
        ));
        if ($rows) {
            $locked[$type] = array_column($rows, 'name');
        }
    }
    if ($locked) {
        $context = [];
        foreach ($locked as $type => $names) {
            $context[$type] = ['count' => count($names), 'names' => array_slice($names, 0, 100)];
        }
        $m->log('Elements that were locked. The lock was removed, so users with the save permission can now edit them', $context);
    }

    foreach ($tables as [$table]) {
        if ($m->dropColumnIfExists($table, 'locked')) {
            $m->log('Dropped the column', ['table' => $table, 'column' => 'locked']);
        }
    }
    $m->removeRetiredFiles('element_lock_js');
};
