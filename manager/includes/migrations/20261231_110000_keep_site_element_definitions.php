<?php

require_once __DIR__ . '/../element_properties.class.inc.php';

/**
 * サイトの要素（`manifest_path` が assets/elements/ の下）のプロパティの定義を、manifest.json から DB の
 * `definitions` に写す。サイトの要素は DB の定義で動く。設定値（`values`）は変えない。
 * manifest.json を読めない行は、何も変えずにログに書く。
 */
return static function (EvoMigrationHelper $m) {
    $unreadable = [];
    foreach (['site_snippets', 'site_plugins', 'site_modules'] as $table) {
        if (!$m->tableExists($table) || !$m->columnExists($table, 'manifest_path')) {
            continue;
        }
        $rows = $m->rows(sprintf(
            "SELECT `id`, `name`, `manifest_path`, `properties` FROM %s WHERE `manifest_path` LIKE '%s/%%' ORDER BY `id`",
            $m->table($table),
            EvoElementManifest::SITE_DIRECTORY
        ), "Select the site elements of {$table}");
        foreach ($rows as $row) {
            try {
                $manifest = EvoElementManifest::fromFile((string)$row['manifest_path']);
            } catch (EvoElementManifestException $e) {
                $unreadable[] = ['table' => $table, 'name' => $row['name'], 'manifest_path' => $row['manifest_path']];
                continue;
            }
            $values = EvoElementProperties::decode((string)$row['properties'])['values'];
            $m->exec(sprintf(
                "UPDATE %s SET `properties`='%s' WHERE `id`=%d",
                $m->table($table),
                db()->escape(EvoElementProperties::encode($values, $manifest->properties())),
                (int)$row['id']
            ), "Keep the property definitions in {$table}");
        }
    }
    if ($unreadable) {
        $m->log('Could not read manifest.json of site elements, so their property definitions were not copied', [
            'elements' => $unreadable,
        ]);
    }
};
