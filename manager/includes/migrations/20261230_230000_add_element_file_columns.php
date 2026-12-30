<?php

/**
 * サイトの要素の本体をファイルで管理するための列を足す（#586）。
 *
 * チャンクとテンプレートの表に `body_source`（`'file'` か `'db'`）、本体のある 5 つの表に `body_hash`
 * （最後に同期した本体のファイルの sha1）を足す。既定値は「DB で管理する」なので、行は書き換えない。
 */
return static function (EvoMigrationHelper $m) {
    foreach (['site_htmlsnippets', 'site_templates'] as $table) {
        $m->addColumn($table, 'body_source', "varchar(8) NOT NULL DEFAULT 'db' COMMENT 'file: the body is managed in a file' AFTER `manifest_path`");
    }
    foreach (['site_snippets', 'site_plugins', 'site_modules', 'site_htmlsnippets', 'site_templates'] as $table) {
        $m->addColumn($table, 'body_hash', "char(40) NOT NULL DEFAULT '' COMMENT 'sha1 of the body file at the last sync' AFTER `body_source`");
    }
};
