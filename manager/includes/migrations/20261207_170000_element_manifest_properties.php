<?php

require_once __DIR__ . '/../element_properties.class.inc.php';

/**
 * 要素の定義を manifest.json に移したのに合わせて、DB の 6 つの要素の表（#2075）を直す。
 *
 * 1. `manifest_path`（manifest.json のパス）と `version`（登録したときの定義の版）の列を足す。
 * 2. 説明文の先頭の `<strong>版</strong> ` を `version` の列へ移し、説明から外す（`version` が空の行だけ。数字で始まるものだけ）。
 *    旧い版の文字列は SemVer に直す（2.1.4r2 → 2.1.4+r2、1.2 → 1.2.0）。直せない版（1.2b・1.5.0.1 など）は、元の文字列のまま入れる。
 * 3. assets/ の manifest.json（同梱の要素）と名前が同じ行に `manifest_path` を入れる（`manifest_path` が空の行だけ。無効なプラグインの控えも含む）。
 * 4. スニペット・プラグイン・モジュールの `properties` を、旧形式の文字列から JSON `{"values": {...}, "definitions": {...}}` にする（旧形式の行だけ）。
 *    manifest.json につながる行は、その既定値と同じ値を未設定にし、違う値だけを `values` に残す。
 *    つながらない行は、旧形式の定義を `definitions` に移す（旧形式の値が既定値になる。表示も実行時に渡る値も今と同じ）。
 *    値が空のプロパティは未設定にする（今も実行時に渡らない）。ただし manifest.json に空でない既定値があるものは、
 *    既定値に戻さないよう空文字を設定値として残す。`menu` と `list-multi` は、管理画面で選んだ値（4 番目の欄）にし、
 *    4 番目の欄の無い `menu` は先頭の選択肢にする（今は選択肢の全部が渡っていた）。
 *
 * どの段も、何度流しても 1 回目のあとは変わらない（空の `version`・空の `manifest_path`・旧形式の `properties` だけを対象にする）。
 * 行は 1 つずつ書き換えるので、途中で止まっても、次に流したときは残りの行から続く。
 * ログには件数と要素・プロパティの名前だけを残し、値は残さない（利用者のデータのため）。
 */
return static function (EvoMigrationHelper $m) {
    // 種類 => [表, 名前の列, assets/ の下のディレクトリ]。マイグレーションは当時の名前に固定する
    $types = [
        'template' => ['site_templates', 'templatename', 'templates'],
        'tmplvar' => ['site_tmplvars', 'name', 'tvs'],
        'chunk' => ['site_htmlsnippets', 'name', 'chunks'],
        'snippet' => ['site_snippets', 'name', 'snippets'],
        'plugin' => ['site_plugins', 'name', 'plugins'],
        'module' => ['site_modules', 'name', 'modules'],
    ];
    $withProperties = ['snippet', 'plugin', 'module'];

    // 1. 列を足す
    foreach ($types as [$table]) {
        if (!$m->tableExists($table)) {
            continue;
        }
        if ($m->addColumn($table, 'manifest_path', "varchar(255) NULL DEFAULT NULL COMMENT 'Path of manifest.json from the site root'")) {
            $m->log('Added the column', ['table' => $table, 'column' => 'manifest_path']);
        }
        if ($m->addColumn($table, 'version', "varchar(64) NOT NULL DEFAULT '' COMMENT 'Version of the definition when the row was registered'")) {
            $m->log('Added the column', ['table' => $table, 'column' => 'version']);
        }
    }

    // 2. 説明文の先頭の版を version の列へ移す
    $movedVersions = [];
    foreach ($types as $type => [$table]) {
        if (!$m->columnExists($table, 'version')) {
            continue;
        }
        $rows = $m->rows(sprintf(
            "SELECT `id`, `description` FROM %s WHERE `version` = '' AND `description` LIKE '<strong>%%' ORDER BY `id`",
            $m->table($table)
        ), "Select rows with a version in the description ({$table})");
        foreach ($rows as $row) {
            $split = EvoElementManifest::splitDescriptionVersion((string)$row['description']);
            if ($split['version'] === '') {
                continue;
            }
            $m->exec(sprintf(
                "UPDATE %s SET `version`='%s', `description`='%s' WHERE `id`=%d AND `version`=''",
                $m->table($table),
                db()->escape($split['version']),
                db()->escape($split['description']),
                (int)$row['id']
            ), "Move the version out of the description ({$table})");
            $movedVersions[$type] = ($movedVersions[$type] ?? 0) + 1;
        }
    }
    if ($movedVersions) {
        $m->log('Moved the version in the description to the version column', $movedVersions);
    }

    // 3. 同梱の manifest.json につなぐ
    $manifests = [];
    $unreadable = [];
    foreach ($types as $type => [, , $dir]) {
        $files = glob(MODX_BASE_PATH . "assets/{$dir}/*/manifest.json") ?: [];
        natcasesort($files);
        foreach ($files as $file) {
            $relative = substr($file, strlen(MODX_BASE_PATH));
            try {
                $manifest = EvoElementManifest::fromFile($relative);
            } catch (EvoElementManifestException $e) {
                $unreadable[] = $relative;
                continue;
            }
            if ($manifest->type() === $type) {
                $manifests[$type][] = $manifest;
            }
        }
    }
    $linked = [];
    foreach ($manifests as $type => $list) {
        [$table, $nameField] = $types[$type];
        if (!$m->columnExists($table, 'manifest_path')) {
            continue;
        }
        foreach ($list as $manifest) {
            $m->exec(sprintf(
                "UPDATE %s SET `manifest_path`='%s' WHERE `%s`='%s' AND (`manifest_path` IS NULL OR `manifest_path`='')",
                $m->table($table),
                db()->escape($manifest->relativePath()),
                $nameField,
                db()->escape($manifest->elementName())
            ), "Link rows to manifest.json ({$table})");
            $count = (int)db()->getAffectedRows();
            if ($count > 0) {
                $linked[$type] = ($linked[$type] ?? 0) + $count;
            }
        }
    }
    if ($linked) {
        $m->log('Linked the rows to manifest.json', $linked);
    }
    if ($unreadable) {
        $m->log('Skipped manifest.json that could not be read', ['paths' => $unreadable], 2);
    }

    // 4. properties を JSON にする
    $converted = [];
    $withoutManifest = [];
    $notes = [];
    foreach ($withProperties as $type) {
        [$table, $nameField] = $types[$type];
        if (!$m->columnExists($table, 'properties') || !$m->columnExists($table, 'manifest_path')) {
            continue;
        }
        $rows = $m->rows(sprintf(
            "SELECT `id`, `%s` AS name, `manifest_path`, `properties` FROM %s WHERE `properties` IS NOT NULL AND `properties` <> '' ORDER BY `id`",
            $nameField,
            $m->table($table)
        ), "Select rows that have properties ({$table})");
        foreach ($rows as $row) {
            $stored = (string)$row['properties'];
            if (!EvoElementProperties::decode($stored)['legacy']) {
                continue;
            }
            $path = (string)($row['manifest_path'] ?? '');
            $definitions = null;
            if ($path !== '') {
                try {
                    $definitions = EvoElementManifest::fromFile($path)->properties();
                } catch (EvoElementManifestException $e) {
                    // 定義を読めないので、旧形式の値を設定値としてそのまま残す（定義は書かない）
                    $definitions = [];
                    $withoutManifest[] = ['type' => $type, 'name' => $row['name'], 'manifest_path' => $path];
                }
            }
            $parsed = EvoElementProperties::fromLegacy($stored, $definitions);
            foreach ($parsed['notes'] as $note) {
                $notes[$note['kind']][] = $type . ':' . $row['name'] . ':' . $note['name'];
            }
            $m->exec(sprintf(
                "UPDATE %s SET `properties`='%s' WHERE `id`=%d",
                $m->table($table),
                db()->escape(EvoElementProperties::encode($parsed['values'], $parsed['definitions'])),
                (int)$row['id']
            ), "Convert the properties to JSON ({$table})");
            $converted[$type] = ($converted[$type] ?? 0) + 1;
        }
    }
    if ($converted) {
        $m->log('Converted the properties to JSON', $converted);
    }
    if ($withoutManifest) {
        $m->log('Moved the properties without their definitions because manifest.json could not be read', ['rows' => $withoutManifest], 2);
    }
    if (!empty($notes['menu_value'])) {
        $m->log(
            'Properties of type menu or list-multi now carry the selected value (it used to be all the options). Check the snippets and plugins that rely on it',
            ['properties' => $notes['menu_value']],
            2
        );
    }
    if (!empty($notes['empty_value'])) {
        $m->log(
            'Properties emptied by the site now stay empty instead of returning to the bundled default (values are not logged)',
            ['properties' => $notes['empty_value']],
            2
        );
    }
    foreach (['unknown_type', 'list_without_options', 'int_not_integer', 'value_not_in_options'] as $kind) {
        if (!empty($notes[$kind])) {
            $m->log("Properties moved as plain text ({$kind})", ['properties' => $notes[$kind]], 2);
        }
    }
};
