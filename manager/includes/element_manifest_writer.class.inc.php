<?php

require_once __DIR__ . '/element_manifest.class.inc.php';
require_once __DIR__ . '/element_properties.class.inc.php';
require_once __DIR__ . '/element_types.class.inc.php';

/**
 * 要素のファイル（manifest.json と本体）の操作ができなかったこと。$key は言語ファイルのキー（notice_manifest_error_ の後ろ）、$args は文に差し込む値。
 * $level はログの種類（2: 利用者が直せるもの、3: ファイル・DB の失敗）
 */
final class EvoElementManifestWriteException extends RuntimeException
{
    /** @var string */
    private $key;

    /** @var string[] */
    private $args;

    /** @var int */
    private $level;

    /** @param string[] $args */
    public function __construct(string $key, array $args = [], int $level = 2)
    {
        parent::__construct($key);
        $this->key = $key;
        $this->args = $args;
        $this->level = $level;
    }

    public function key(): string
    {
        return $this->key;
    }

    /** @return string[] */
    public function args(): array
    {
        return $this->args;
    }

    public function level(): int
    {
        return $this->level;
    }

    /** 画面に出す文（生の文字列。出力するときにエスケープする） */
    public function userMessage(): string
    {
        return vsprintf(lang('notice_manifest_error_' . $this->key), $this->args);
    }
}

/**
 * サイトの要素の manifest.json の組み立てと、assets/ の下のファイルの置き換え。
 * 仕様は assets/docs/element-manifest.md の「ファイルへの保存」
 *
 * 組み立て（compose()・prepare()・merge()）は DB を使わない。要素の行とファイルの行き来は EvoElementFile が受け持つ
 */
final class EvoElementManifestWriter
{
    /** manifest.json を生成する置き場所（サイトのルートからの相対パス） */
    public const BASE_DIRECTORY = EvoElementManifest::SITE_DIRECTORY;

    /** manifest.json を書くたびに DB から書き、比べも読み込みもしないキー（name は、ファイルにあれば残す） */
    public const HEADER_KEYS = ['schemaVersion', 'name', 'type', 'elementName', 'file', 'guid'];

    /** DB と行き来するキー（比べる・読み込む・書く）。本体のファイルのほかは、この一覧だけが対象 */
    public const EXCHANGE_KEYS = [
        'version', 'description', 'category', 'properties', 'events', 'sharedParams',
        'caption', 'inputType', 'inputOptions', 'default', 'outputWidget', 'outputWidgetParams', 'templateAssignments',
    ];

    /** テンプレート変数のキー => DB の列 */
    public const TV_COLUMNS = [
        'caption' => 'caption',
        'inputType' => 'type',
        'inputOptions' => 'elements',
        'default' => 'default_text',
        'outputWidget' => 'display',
        'outputWidgetParams' => 'display_params',
    ];

    /** ディレクトリ名に使える要素の名前 */
    private const DIRECTORY_NAME_PATTERN = '/\A[A-Za-z0-9][A-Za-z0-9_.-]{0,63}\z/';

    /**
     * 生成する manifest.json のディレクトリ名。名前が使える形ならそのまま、そうでなければ id-<id>
     */
    public static function directoryName(string $name, int $id): string
    {
        return preg_match(self::DIRECTORY_NAME_PATTERN, $name) ? $name : "id-{$id}";
    }

    /**
     * 生成する manifest.json の、サイトのルートからの相対パス（assets/elements/<種類>/<ディレクトリ名>/manifest.json）
     */
    public static function relativePath(string $type, string $name, int $id): string
    {
        return self::BASE_DIRECTORY . "/{$type}/" . self::directoryName($name, $id) . '/manifest.json';
    }

    /**
     * 生成する manifest.json の中身（manifest.json と同じ形の配列）を作る。DB には触れない。
     *
     * $definitions は、要素の定義。既定値もそのまま書く。manifest.json は assets/ の下に置かれ、Web から読めるので、
     * DB の定義にサイトの値が入らないようにする（つなぐときに prepare() が values へ移す）。
     * $related は、DB の関連テーブルから読んだ category（名前）・events（イベント名）・templates（テンプレートの名前）。
     * 名前の形に合わない定義があれば、黙って捨てずに EvoElementManifestWriteException（bad_property_names）にする
     *
     * @param array<string, mixed> $row 要素の DB の行
     * @param array<string, array> $definitions
     * @param array{category?: string, events?: string[], templates?: string[]} $related
     * @return array<string, mixed>
     * @throws EvoElementManifestWriteException
     */
    public static function compose(string $type, int $id, array $row, array $definitions, array $related = []): array
    {
        $typeDefinition = EvoElementTypes::get($type);
        if (!$typeDefinition) {
            throw new InvalidArgumentException("知らない種類です: {$type}");
        }
        $name = (string) ($row[$typeDefinition['name_field']] ?? '');
        $keys = $typeDefinition['manifest']['keys'];

        $data = [
            'schemaVersion' => 1,
            'name' => 'local/' . (preg_match('~\A[^/\x00-\x1f\x7f]+\z~', $name) ? $name : "id-{$id}"),
            'type' => $type,
            'elementName' => $name,
        ];
        if ($typeDefinition['manifest']['body_field'] !== null) {
            $data['file'] = "{$type}.php";
        }
        $version = EvoElementManifest::normalizeVersion((string) ($row['version'] ?? ''));
        if ($version !== '') {
            $data['version'] = $version;
        }
        $description = (string) ($row['description'] ?? '');
        if ($description !== '') {
            $data['description'] = $description;
        }
        $category = (string) ($related['category'] ?? '');
        if ($category !== '') {
            $data['category'] = $category;
        }

        if ($type === 'plugin' && !empty($related['events'])) {
            $data['events'] = array_values($related['events']);
        }
        if ($type === 'module') {
            $guid = (string) ($row['guid'] ?? '');
            if ($guid !== '') {
                $data['guid'] = $guid;
            }
            if (!empty($row['enable_sharedparams'])) {
                $data['sharedParams'] = true;
            }
        }
        if ($type === 'tmplvar') {
            $data += self::tvFields($row, $related['templates'] ?? []);
        }

        if (in_array('properties', $keys, true) && $definitions) {
            $data['properties'] = self::properties($definitions);
        }
        return $data;
    }

    /**
     * TV の項目（空の項目は書かない）
     *
     * @param string[] $templates
     * @return array<string, mixed>
     */
    private static function tvFields(array $row, array $templates): array
    {
        $fields = [];
        foreach (self::TV_COLUMNS as $key => $column) {
            $value = (string) ($row[$column] ?? '');
            if ($value !== '') {
                $fields[$key] = $value;
            }
        }
        if ($templates) {
            $fields['templateAssignments'] = array_values($templates);
        }
        return $fields;
    }

    /**
     * プロパティの定義を manifest.json の形にする
     *
     * @param array<string, array> $definitions
     * @return array<string, array>
     * @throws EvoElementManifestWriteException
     */
    private static function properties(array $definitions): array
    {
        $bad = [];
        foreach (array_keys($definitions) as $name) {
            if (!EvoElementManifest::isPropertyName((string) $name)) {
                $bad[] = (string) $name;
            }
        }
        if ($bad) {
            throw new EvoElementManifestWriteException('bad_property_names', [implode(', ', $bad)]);
        }

        $properties = [];
        foreach ($definitions as $name => $definition) {
            $normal = EvoElementManifest::normalizeProperty($definition);
            $out = ['label' => $normal['label']];
            if ($normal['description'] !== '') {
                $out['description'] = $normal['description'];
            }
            $out['type'] = $normal['type'];
            if ($normal['options']) {
                $out['options'] = $normal['options'];
            }
            if (array_key_exists('default', $normal)) {
                $out['default'] = $normal['default'];
            }
            if (isset($normal['placeholder'])) {
                $out['placeholder'] = $normal['placeholder'];
            }
            if (isset($normal['group'])) {
                $out['group'] = $normal['group'];
            }
            if ($normal['required']) {
                $out['required'] = true;
            }
            $properties[(string) $name] = $out;
        }
        return $properties;
    }

    /**
     * 生成する manifest.json の定義と、DB の values に残す、サイトの今の値を決める。
     *
     * 今の定義の既定値と設定値をすべて値にする（設定値が優先。定義の無い設定値も残す）。
     * 例外は、値が空（string・textarea・list の ''、list-multi の []・''）の欄で、その空を default として定義に書き、values から外す
     * （空は秘密にならない。values に残すと、生成のあと何も触らずに保存したとき「既定値の無い欄の空は未設定」で消え、
     * 実行時に渡らなくなる）。空を default にできない欄（integer の ''、options に '' の無い list の ''）は、生成を止める。
     * 実行時に渡る値（EvoElementProperties::effective()）は、生成の前後で変わらない
     *
     * @param array<string, array> $definitions
     * @param array<string, mixed> $values
     * @return array{definitions: array<string, array>, keep: array<string, mixed>}
     * @throws EvoElementManifestWriteException
     */
    public static function prepare(array $definitions, array $values): array
    {
        $keep = [];
        foreach ($definitions as $name => $definition) {
            if (array_key_exists('default', $definition)) {
                $keep[(string) $name] = $definition['default'];
            }
        }
        $keep = array_replace($keep, $values);

        $impossible = [];
        foreach ($keep as $name => $value) {
            if (($value !== '' && $value !== []) || !isset($definitions[$name])) {
                continue;
            }
            $definition = $definitions[$name];
            $type = $definition['type'] ?? 'string';
            $representable = ($value === '' && in_array($type, ['string', 'textarea'], true))
                || ($value === '' && $type === 'list' && in_array('', (array) ($definition['options'] ?? []), true))
                // list-multi の '' は、実行時に渡る文字列が [] と同じ（DocBlock の貼り直しで carryOverValues() が作ることがある）
                || ($type === 'list-multi' && ($value === [] || $value === ''));
            if (!$representable) {
                $impossible[] = (string) $name;
                continue;
            }
            $definitions[$name]['default'] = $type === 'list-multi' ? [] : $value;
            unset($keep[$name]);
        }
        if ($impossible) {
            throw new EvoElementManifestWriteException('empty_not_representable', [implode(', ', $impossible)]);
        }
        // 空でない既定値は、定義から外す（サイトの値は values に移した）
        foreach ($definitions as $name => $definition) {
            if (array_key_exists('default', $definition) && $definition['default'] !== '' && $definition['default'] !== []) {
                unset($definitions[$name]['default']);
            }
        }
        return ['definitions' => $definitions, 'keep' => $keep];
    }

    /**
     * 元の manifest.json の内容に、DB から組み立てた内容を重ねる。キーの順は元のままで、見出しと行き来するキーは
     * $composed の値にし（$composed に無い行き来するキーは削除）、ほかのキーは残す。name は元にあれば残す
     *
     * @param array<string, mixed> $existing
     * @param array<string, mixed> $composed
     * @return array<string, mixed>
     */
    public static function merge(array $existing, array $composed): array
    {
        $replaced = array_diff(array_merge(self::HEADER_KEYS, self::EXCHANGE_KEYS), ['name']);
        $merged = [];
        foreach ($existing as $key => $value) {
            if (!in_array($key, $replaced, true)) {
                $merged[$key] = $value;
            } elseif (array_key_exists($key, $composed)) {
                $merged[$key] = $composed[$key];
            }
        }
        return $merged + $composed;
    }

    /**
     * DB から関連の値を読んで、manifest.json の中身を作る
     *
     * @param array<string, mixed> $row
     * @param array<string, array> $definitions
     * @return array<string, mixed>
     * @throws EvoElementManifestWriteException
     */
    public static function composeFromDb(string $type, int $id, array $row, array $definitions): array
    {
        $related = ['category' => '', 'events' => [], 'templates' => []];
        if ((int) ($row['category'] ?? 0) > 0) {
            $related['category'] = (string) db()->getValue(
                db()->select('category', '[+prefix+]categories', where('id', '=', (int) $row['category']))
            );
        }
        if ($type === 'plugin') {
            $rs = db()->select(
                'e.name',
                '[+prefix+]site_plugin_events pe INNER JOIN [+prefix+]system_eventnames e ON e.id=pe.evtid',
                where('pluginid', '=', (int) $id),
                'e.name'
            );
            while ($event = db()->getRow($rs)) {
                $related['events'][] = (string) $event['name'];
            }
        }
        if ($type === 'tmplvar') {
            $rs = db()->select(
                't.templatename',
                '[+prefix+]site_tmplvar_templates tt INNER JOIN [+prefix+]site_templates t ON t.id=tt.templateid',
                where('tmplvarid', '=', (int) $id),
                't.templatename'
            );
            while ($template = db()->getRow($rs)) {
                $related['templates'][] = (string) $template['templatename'];
            }
        }
        return self::compose($type, $id, $row, $definitions, $related);
    }

    /** サイトのルート（末尾の / 付き） */
    private static function base(): string
    {
        return rtrim(MODX_BASE_PATH, '/') . '/';
    }

    /**
     * $directory（まだ無くてもよい）が、$base の assets/ の実体の中にあるか。
     * すでにある一番近い祖先の realpath() で比べる（fromFile() と同じ比べ方）。リンクが切れていれば外とみなす
     */
    public static function isInsideAssets(string $base, string $directory): bool
    {
        $assets = realpath(rtrim($base, '/') . '/assets');
        if ($assets === false) {
            return false;
        }
        $path = rtrim($directory, '/');
        while ($path !== '' && !file_exists($path)) {
            if (is_link($path)) {
                return false;
            }
            $parent = dirname($path);
            if ($parent === $path) {
                return false;
            }
            $path = $parent;
        }
        $real = realpath($path);
        return $real !== false && strpos($real . DIRECTORY_SEPARATOR, $assets . DIRECTORY_SEPARATOR) === 0;
    }

    /**
     * replaceFile() で置き換えてよいか確かめる（何も書かない）。複数のファイルを書く前に、全部を確かめておける
     *
     * @throws EvoElementManifestWriteException assets/ の外か、フォルダーの外を指すリンクか、書き込めないファイルのとき
     */
    public static function assertReplaceable(string $relative, ?string $basePath = null): void
    {
        $base = $basePath === null ? self::base() : rtrim($basePath, '/') . '/';
        $target = $base . $relative;
        // リンクを通して assets/ の外へ書かない（file-storage.md の決まり 4）
        if (!self::isInsideAssets($base, dirname($target))) {
            throw new EvoElementManifestWriteException('outside_assets', [dirname($relative)], 3);
        }
        if (is_link($target)) {
            $real = realpath($target);
            if ($real === false || strpos($real, realpath(dirname($target)) . DIRECTORY_SEPARATOR) !== 0) {
                throw new EvoElementManifestWriteException('outside_assets', [$relative], 3);
            }
        }
        // rename() は読み取り専用のファイルも置き換えるので、先に確かめる
        if (is_file($target) && !is_writable($target)) {
            throw new EvoElementManifestWriteException('not_writable', [$relative], 3);
        }
    }

    /**
     * assets/ の下のファイルを書く。一時ファイルに書いてから rename() で置き換える。ディレクトリは無ければ作る。
     * 元のファイルがあれば、パーミッションを引き継ぐ（FTP や git と共同で編集していても、書き換えられなくならないように）。
     * 新しく作るディレクトリとファイルは、設定のパーミッションにする（$basePath を指定するのはテストだけ）。
     * $relative の形（.. を含まないことなど）は呼び出し側が確かめる
     *
     * @throws EvoElementManifestWriteException assertReplaceable() が断るか、書けないとき
     */
    public static function replaceFile(string $relative, string $contents, ?string $basePath = null): void
    {
        self::assertReplaceable($relative, $basePath);
        $base = $basePath === null ? self::base() : rtrim($basePath, '/') . '/';
        $directory = $base . dirname($relative);
        $missing = [];
        for ($path = $directory; !is_dir($path) && dirname($path) !== $path; $path = dirname($path)) {
            $missing[] = $path;
        }
        if (!is_dir($directory) && !@mkdir($directory, 0755, true) && !is_dir($directory)) {
            throw new EvoElementManifestWriteException('not_writable', [dirname($relative)], 3);
        }
        if ($basePath === null) {
            foreach (array_reverse($missing) as $created) {
                @chmod($created, evo()->newFolderPermissions());
            }
        }
        if (!self::isInsideAssets($base, $directory)) {
            throw new EvoElementManifestWriteException('outside_assets', [dirname($relative)], 3);
        }
        $temporary = $directory . '/' . basename($relative) . '.tmp' . bin2hex(random_bytes(4));
        // 残った一時ファイルを URL で開かれても中身が出ないように、.php の一時ファイルは .php で終える
        if (substr($relative, -4) === '.php') {
            $temporary .= '.php';
        }
        if (@file_put_contents($temporary, $contents) !== strlen($contents)) {
            @unlink($temporary);
            throw new EvoElementManifestWriteException('not_writable', [dirname($relative)], 3);
        }
        $permissions = @fileperms($base . $relative);
        if ($permissions !== false) {
            @chmod($temporary, $permissions & 0777);
        } elseif ($basePath === null) {
            @chmod($temporary, evo()->newFilePermissions());
        }
        if (!@rename($temporary, $base . $relative)) {
            @unlink($temporary);
            throw new EvoElementManifestWriteException('not_writable', [dirname($relative)], 3);
        }
    }

    /** manifest.json を読めない理由を 1 つの文字列にする */
    public static function reasons(array $errors): string
    {
        $reasons = [];
        foreach ($errors as $error) {
            $reasons[] = (($error['path'] ?? '') !== '' ? $error['path'] . ' ' : '') . ($error['message'] ?? '');
        }
        return implode(' / ', $reasons);
    }
}
