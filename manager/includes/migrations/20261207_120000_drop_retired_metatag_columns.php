<?php

/**
 * 廃止したメタタグ・キーワード管理の列を消す。
 * - site_content.haskeywords・hasmetatags: 0 以外の行が 1 つでもある列は、利用者のデータなので消さずに残す
 * - user_roles.manage_metatags・edit_doc_metatags: もう無い機能の権限の印で、データとは見なさず値を問わず消す
 *
 * 新規インストールでは作らず、1.3 以前から上げたサイトにだけ残っている。今のコードは読み書きしない。
 * 列が無ければ何もしない。残した列と件数はシステムログに書く。
 */
return static function (EvoMigrationHelper $m) {
    $kept = [];
    $dropped = [];
    foreach (['haskeywords', 'hasmetatags'] as $column) {
        if (!$m->columnExists('site_content', $column)) {
            continue;
        }
        $count = $m->rows(sprintf(
            'SELECT COUNT(*) AS n FROM %s WHERE `%s` <> 0',
            $m->table('site_content'),
            $column
        ));
        $rows = (int)$count[0]['n'];
        if ($rows > 0) {
            $kept["site_content.{$column}"] = $rows;
            continue;
        }
        if ($m->dropColumnIfExists('site_content', $column)) {
            $dropped[] = "site_content.{$column}";
        }
    }
    foreach (['manage_metatags', 'edit_doc_metatags'] as $column) {
        if ($m->dropColumnIfExists('user_roles', $column)) {
            $dropped[] = "user_roles.{$column}";
        }
    }
    if ($dropped) {
        $m->log('Dropped columns of retired features', ['columns' => $dropped]);
    }
    if ($kept) {
        $m->log('Kept columns of retired features because they have non-zero values. No code reads them, so they can be dropped if not needed', ['rows' => $kept]);
    }
};
