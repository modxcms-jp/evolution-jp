<?php

require_once __DIR__ . '/../element_properties.class.inc.php';

/**
 * 管理画面で作った要素（`manifest_path` が assets/elements/ の下）を、DB だけで動く形に戻す。
 * プロパティの定義を manifest.json から DB の `definitions` に写し、`manifest_path` を空にする。設定値（`values`）は変えない。
 * manifest.json は削除しない。読めないときは定義を写さずに `manifest_path` だけを空にし、ログに書く。
 */
return static function (EvoMigrationHelper $m) {
    $tables = [
        'site_snippets' => true,
        'site_plugins' => true,
        'site_modules' => true,
        'site_htmlsnippets' => false,
        'site_templates' => false,
        'site_tmplvars' => false,
    ];
    $unreadable = [];
    foreach ($tables as $table => $hasProperties) {
        if (!$m->tableExists($table) || !$m->columnExists($table, 'manifest_path')) {
            continue;
        }
        $rows = $m->rows(sprintf(
            "SELECT * FROM %s WHERE `manifest_path` LIKE 'assets/elements/%%' ORDER BY `id`",
            $m->table($table)
        ), "Select the elements of {$table} linked to assets/elements/");
        foreach ($rows as $row) {
            $set = "`manifest_path`=''";
            if ($hasProperties) {
                try {
                    $definitions = EvoElementManifest::fromFile((string)$row['manifest_path'])->properties();
                    $values = EvoElementProperties::decode((string)$row['properties'])['values'];
                    $set .= sprintf(", `properties`='%s'", db()->escape(EvoElementProperties::encode($values, $definitions)));
                } catch (EvoElementManifestException $e) {
                    $unreadable[] = ['table' => $table, 'id' => (int)$row['id'], 'manifest_path' => $row['manifest_path']];
                }
            }
            $m->exec(
                sprintf('UPDATE %s SET %s WHERE `id`=%d', $m->table($table), $set, (int)$row['id']),
                "Unlink an element of {$table} from manifest.json"
            );
        }
    }
    if ($unreadable) {
        $m->log('Could not read manifest.json, so the property definitions were not copied', ['elements' => $unreadable]);
    }
};
