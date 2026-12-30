<?php

require_once __DIR__ . '/../element_body.class.inc.php';

/**
 * 同梱の要素の本体を、DB の列でなく同梱のファイルから実行する（#2553）。
 *
 * `site_snippets`・`site_plugins`・`site_modules` に `body_source`（`'file'` か `'db'`。既定は `'db'`）を足し、
 * 同梱の manifest.json につながる行のうち、本体が**今の**同梱の本体と同じ行だけを `'file'` にする
 * （複製と、無効なプラグインの控えも含む）。過去のバージョンの本体は切り替えない（更新の画面でチェックを外した行を変えないため）。
 * 本体の列は書き換えない。ゴミ箱の行は直さない（`body_source` の無い行は `'db'` として戻り、今の本体の列で動く）。
 *
 * 2 回目は、`'db'` で本体が同梱と同じ行が残っていないので何もしない。ログには行の種類と名前だけを残す。
 */
return static function (EvoMigrationHelper $m) {
    // 種類 => [表, 本体の列]。マイグレーションは当時の名前に固定する
    $types = [
        'snippet' => ['site_snippets', 'snippet'],
        'plugin' => ['site_plugins', 'plugincode'],
        'module' => ['site_modules', 'modulecode'],
    ];

    $switched = [];
    $kept = [];
    $unreadable = [];
    foreach ($types as $type => [$table, $bodyField]) {
        if (!$m->tableExists($table) || !$m->columnExists($table, 'manifest_path')) {
            continue;
        }
        if (!$m->columnExists($table, 'body_source')) {
            $m->exec(sprintf(
                "ALTER TABLE %s ADD COLUMN `body_source` varchar(8) NOT NULL DEFAULT 'db' COMMENT 'file: run the bundled file' AFTER `manifest_path`",
                $m->table($table)
            ), "Add body_source ({$table})");
        }

        $rows = $m->rows(sprintf(
            "SELECT `id`, `name`, `%s` AS body, `manifest_path` FROM %s WHERE `body_source`='db' AND `manifest_path`<>'' ORDER BY `id`",
            $bodyField,
            $m->table($table)
        ), "Select rows with manifest.json ({$table})");
        foreach ($rows as $row) {
            try {
                $manifest = EvoElementProperties::manifest((string) $row['manifest_path']);
                if ($manifest->type() !== $type || !EvoElementBody::isBundled($manifest)) {
                    continue;
                }
                $state = EvoElementBody::state($manifest, (string) $row['body']);
            } catch (EvoElementManifestException $e) {
                $unreadable[] = $row['manifest_path'];
                continue;
            }
            if ($state !== EvoElementBody::CURRENT) {
                $kept[] = ['type' => $type, 'name' => $row['name']];
                continue;
            }
            $m->exec(sprintf(
                "UPDATE %s SET `body_source`='file' WHERE `id`=%d",
                $m->table($table),
                (int) $row['id']
            ), "Run a bundled element from its file ({$table})");
            $switched[] = ['type' => $type, 'name' => $row['name']];
        }
    }

    if ($switched || $kept) {
        $m->log('Bundled elements now run from their files; rows with their own code keep running from the database', [
            'switched' => $switched,
            'kept' => $kept,
        ]);
    }
    if ($unreadable) {
        $m->log('Skipped rows whose manifest.json could not be read', ['paths' => array_values(array_unique($unreadable))], 2);
    }
};
