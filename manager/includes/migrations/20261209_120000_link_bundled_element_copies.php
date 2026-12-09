<?php

require_once __DIR__ . '/../element_properties.class.inc.php';

/**
 * 同梱の要素と同じコードで、`manifest_path` が空の行（1.3 で「複製」して作ったものなど）を、同梱の manifest.json に結びつける（#2151）。
 *
 * 要素のコードから既定値を消して manifest.json の `default` に一本化するため、manifest.json につながらない複製は、
 * 既定値の無いまま同梱のファイルを読んで止まる。コードが同梱のものと同じ行だけを結びつけ、コードを変えた行・自作の要素は触らない。
 *
 * - 対象: `site_snippets`・`site_plugins`・`site_modules` の `manifest_path` が空の行
 * - 比べ方: 本体を PHP のトークンにし、コメント・DocBlock・空白・開始タグを除いた並びを、
 *   同じ種類の同梱の manifest.json の本体（body()）の並びと比べる。名前は比べない（複製は名前が違う）
 * - 同じなら `manifest_path` を入れ、`properties` を `carryOverValues()` で作り直す（設定値は引き継ぐ）。`version` は変えない
 *
 * 2 回目は `manifest_path` が空の行に同じ本体が残っていないので何もしない。行は 1 つずつ書き換えるので、途中で止まっても残りから続く。
 * ログには結びつけた行の種類・名前・パスだけを残し、設定値は残さない（利用者のデータのため）。
 */
return static function (EvoMigrationHelper $m) {
    // 種類 => [表, 名前の列, 本体の列, assets/ の下のディレクトリ]。マイグレーションは当時の名前に固定する
    $types = [
        'snippet' => ['site_snippets', 'name', 'snippet', 'snippets'],
        'plugin' => ['site_plugins', 'name', 'plugincode', 'plugins'],
        'module' => ['site_modules', 'name', 'modulecode', 'modules'],
    ];

    // 本体の「意味のある」トークンの並びの指紋（コメント・DocBlock・空白・開始タグを除く）
    $fingerprint = static function (string $body): string {
        $body = preg_replace('/\A\s*<\?php(?=\s)/', '', $body);
        $parts = [];
        foreach (token_get_all('<?php ' . $body) as $token) {
            if (is_array($token)) {
                if (in_array($token[0], [T_OPEN_TAG, T_WHITESPACE, T_COMMENT, T_DOC_COMMENT], true)) {
                    continue;
                }
                $parts[] = $token[0] . ':' . $token[1];
            } else {
                $parts[] = $token;
            }
        }
        return sha1(implode("\x1f", $parts));
    };

    $linked = [];
    $unreadable = [];
    foreach ($types as $type => [$table, $nameField, $bodyField, $dir]) {
        if (!$m->tableExists($table) || !$m->columnExists($table, 'manifest_path')) {
            continue;
        }

        // 同梱の manifest.json の本体の指紋 => manifest
        $bundled = [];
        $files = glob(MODX_BASE_PATH . "assets/{$dir}/*/manifest.json") ?: [];
        natcasesort($files);
        foreach ($files as $file) {
            $relative = substr($file, strlen(MODX_BASE_PATH));
            try {
                $manifest = EvoElementManifest::fromFile($relative);
                $body = $manifest->body();
            } catch (EvoElementManifestException $e) {
                $unreadable[] = $relative;
                continue;
            }
            if ($manifest->type() !== $type || $body === null) {
                continue;
            }
            $bundled[$fingerprint($body)] ??= $manifest;
        }
        if (!$bundled) {
            continue;
        }

        $rows = $m->rows(sprintf(
            "SELECT `id`, `%s` AS name, `%s` AS body, `properties` FROM %s WHERE (`manifest_path` IS NULL OR `manifest_path`='') ORDER BY `id`",
            $nameField,
            $bodyField,
            $m->table($table)
        ), "Select rows without manifest.json ({$table})");
        foreach ($rows as $row) {
            $manifest = $bundled[$fingerprint((string)$row['body'])] ?? null;
            if ($manifest === null) {
                continue;
            }
            $values = EvoElementProperties::carryOverValues((string)$row['properties'], $manifest->properties());
            $m->exec(sprintf(
                "UPDATE %s SET `manifest_path`='%s', `properties`='%s' WHERE `id`=%d AND (`manifest_path` IS NULL OR `manifest_path`='')",
                $m->table($table),
                db()->escape($manifest->relativePath()),
                db()->escape(EvoElementProperties::encode($values, null)),
                (int)$row['id']
            ), "Link a copy of a bundled element to manifest.json ({$table})");
            $linked[] = ['type' => $type, 'name' => $row['name'], 'manifest_path' => $manifest->relativePath()];
        }
    }

    if ($linked) {
        $m->log('Linked copies of bundled elements to manifest.json', ['rows' => $linked]);
    }
    if ($unreadable) {
        $m->log('Skipped manifest.json that could not be read', ['paths' => $unreadable], 2);
    }
};
