<?php

require_once __DIR__ . '/../element_properties.class.inc.php';

/**
 * WebLogin の `logintext`・`logouttext`（ログインボタンとログアウトのリンクの文字）の設定値が空文字なら、未設定に戻す（#2556）。
 *
 * 1.3 系までの雛形は、この 2 つを既定値なしで宣言していた。空の値はスニペットに渡らず、スニペットの中の
 * `Login`・`Logout` が使われていた。`20261207_170000_element_manifest_properties` と
 * `20261209_120000_link_bundled_element_copies` は、manifest.json に既定値があるプロパティの空の値を「空にしていた設定」
 * として空文字で残すので、触っていないサイトでもボタンとリンクの文字が消える。未設定にすれば manifest.json の既定値が渡る。
 *
 * 対象は WebLogin の manifest.json につながる行（複製を含む）と、ゴミ箱の同じ行。空文字以外の値は変えない。
 */
return static function (EvoMigrationHelper $m) {
    $manifestPath = 'assets/snippets/weblogin/manifest.json';
    $names = ['logintext', 'logouttext'];

    // properties 列の文字列から、空文字の設定値を外した文字列を返す。変えるものが無ければ null
    $unset = static function (string $stored) use ($names): ?string {
        $decoded = EvoElementProperties::decode($stored);
        if ($decoded['legacy']) {
            return null;
        }
        $values = array_filter($decoded['values'], static function ($value, $name) use ($names) {
            return $value !== '' || !in_array($name, $names, true);
        }, ARRAY_FILTER_USE_BOTH);
        return count($values) === count($decoded['values'])
            ? null
            : EvoElementProperties::encode($values, $decoded['definitions']);
    };

    $changed = [];
    if ($m->tableExists('site_snippets') && $m->columnExists('site_snippets', 'manifest_path')) {
        $rows = $m->rows(sprintf(
            "SELECT `id`, `name`, `properties` FROM %s WHERE `manifest_path`='%s' ORDER BY `id`",
            $m->table('site_snippets'),
            db()->escape($manifestPath)
        ), 'Select the WebLogin snippets');
        foreach ($rows as $row) {
            $properties = $unset((string)$row['properties']);
            if ($properties === null) {
                continue;
            }
            $m->exec(sprintf(
                "UPDATE %s SET `properties`='%s' WHERE `id`=%d",
                $m->table('site_snippets'),
                db()->escape($properties),
                (int)$row['id']
            ), 'Unset the empty texts of WebLogin');
            $changed[] = $row['name'];
        }
    }

    if ($m->tableExists('element_trash')) {
        $rows = $m->rows(sprintf(
            "SELECT `id`, `name`, `data` FROM %s WHERE `type`='snippet' ORDER BY `id`",
            $m->table('element_trash')
        ), 'Select the snippets in the trash');
        foreach ($rows as $row) {
            $data = json_decode((string)$row['data'], true);
            if (!is_array($data) || ($data['manifest_path'] ?? '') !== $manifestPath) {
                continue;
            }
            $properties = $unset((string)($data['properties'] ?? ''));
            if ($properties === null) {
                continue;
            }
            $data['properties'] = $properties;
            $m->exec(sprintf(
                "UPDATE %s SET `data`='%s' WHERE `id`=%d",
                $m->table('element_trash'),
                db()->escape(json_encode($data, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_THROW_ON_ERROR)),
                (int)$row['id']
            ), 'Unset the empty texts of WebLogin in the trash');
            $changed[] = $row['name'];
        }
    }

    if ($changed) {
        $m->log('Unset the empty logintext and logouttext of WebLogin so that the bundled defaults are used', ['snippets' => $changed]);
    }
};
