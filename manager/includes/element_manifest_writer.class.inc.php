<?php

require_once __DIR__ . '/element_body.class.inc.php';
require_once __DIR__ . '/element_manifest.class.inc.php';
require_once __DIR__ . '/element_properties.class.inc.php';
require_once __DIR__ . '/element_types.class.inc.php';

/**
 * manifest.json を生成できなかったこと。$key は言語ファイルのキー（notice_manifest_error_ の後ろ）、$args は文に差し込む値。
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
 * DB にしかない要素（管理画面で作ったもの）から manifest.json を作り、要素とつなぐ。
 * 仕様は assets/docs/element-manifest.md の「管理画面からの生成」
 *
 * 書く先は assets/elements/<種類>/<ディレクトリ名>/manifest.json。既にそのファイルがあれば、正しい manifest.json で
 * 種類と名前が同じときだけ書かずにつなぐ（違う・壊れているときは何も変えない）。
 * 中身を組み立てる部分（compose()）は DB を使わず、generate() が DB と、ファイルの読み書きを受け持つ
 */
final class EvoElementManifestWriter
{
    /** manifest.json を生成する置き場所（サイトのルートからの相対パス） */
    public const BASE_DIRECTORY = EvoElementManifest::SITE_DIRECTORY;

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
     * $definitions は、今の要素の定義（EvoElementProperties::inspect() の definitions）。
     * 既定値（default）は、空（''・[]）のものだけ書く。manifest.json は assets/ の下に置かれ、Web から読めるので、
     * サイトの値（もとは設定値だった既定値を含む）を入れない。サイトの値は prepare() が DB の values に残す。
     * 空の default は、秘密にならず、保存のときに「空の欄は未設定」で消える値を守るために書く（prepare() が決める）。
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
        $map = [
            'caption' => 'caption',
            'inputType' => 'type',
            'inputOptions' => 'elements',
            'default' => 'default_text',
            'outputWidget' => 'display',
            'outputWidgetParams' => 'display_params',
        ];
        $fields = [];
        foreach ($map as $key => $column) {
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
     * プロパティの定義を manifest.json の形にする（default は空のものだけ書く）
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
            if (array_key_exists('default', $normal) && ($normal['default'] === '' || $normal['default'] === [])) {
                $out['default'] = $normal['default'];
            }
            if (isset($normal['placeholder']) && !array_key_exists('default', $out)) {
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
     * 要素の manifest.json を生成し、要素とつなぐ（つないだ manifest_path と、定義を外した properties を DB に書く）。
     *
     * 失敗したときは EvoElementManifestWriteException を投げる。ログ（evo()->logEvent()）は成功も失敗もここで残し、
     * 成功したときだけキャッシュを消す。呼び出し側は権限（canSaveElement）を確かめてから呼ぶ
     *
     * @return array{path: string, created: bool} created が偽なら、ある manifest.json に書かずにつないだ
     * @throws EvoElementManifestWriteException
     */
    public static function generate(string $type, int $id): array
    {
        $context = ['type' => $type, 'id' => $id];
        try {
            $result = self::run($type, $id, $context);
        } catch (EvoElementManifestWriteException $e) {
            evo()->logEvent(0, $e->level(), 'Could not generate manifest.json: ' . $e->key(), 'Element manifest', $context + [
                'reason' => $e->key(),
                'args' => $e->args(),
            ]);
            throw $e;
        }
        evo()->logEvent(0, 1, $result['created'] ? 'Generated manifest.json' : 'Linked an existing manifest.json', 'Element manifest', $context + [
            'path' => $result['path'],
        ]);
        evo()->clearCache();
        return $result;
    }

    /**
     * @param array<string, mixed> $context 失敗のログに足す値（path を入れる）
     * @return array{path: string, created: bool}
     * @throws EvoElementManifestWriteException
     */
    private static function run(string $type, int $id, array &$context): array
    {
        $typeDefinition = EvoElementTypes::get($type);
        if (!$typeDefinition || $id < 1) {
            throw new EvoElementManifestWriteException('not_found');
        }
        $table = $typeDefinition['table'];
        $row = db()->getRow(db()->select('*', "[+prefix+]{$table}", where('id', '=', (int) $id)));
        if (!$row) {
            throw new EvoElementManifestWriteException('not_found');
        }
        $name = (string) $row[$typeDefinition['name_field']];
        $relative = self::relativePath($type, $name, $id);
        $context['path'] = $relative;

        $info = EvoElementProperties::inspect($row);
        if ($info['state'] === 'manifest') {
            throw new EvoElementManifestWriteException('already_linked', [$info['path']]);
        }
        // つながった先のファイルがあるのに読めないとき。直さずに上書きすると、壊れたファイルの中身が失われる
        $linked = (string) $info['path'];
        if ($info['state'] === 'manifest_error' && EvoElementManifest::isValidPath($linked) && is_file(self::base() . $linked)) {
            throw new EvoElementManifestWriteException('broken_existing', [$linked, self::reasons($info['errors'])]);
        }

        $created = false;
        $keep = null;
        if (is_file(self::base() . $relative) || is_link(self::base() . $relative)) {
            // すでにある manifest.json につなぐ（サイトが置いたものか、前に生成したもの）。値は、その定義の既定値と同じものを未設定にする
            $manifest = self::checkExisting($relative, $type, $name);
            if (array_key_exists('properties', $row)) {
                $keep = EvoElementProperties::adaptValues((string) $row['properties'], $manifest->properties());
            }
        } else {
            $prepared = self::prepare($info['definitions'], $info['values']);
            $keep = $prepared['keep'];
            $data = self::composeFromDb($type, $id, $row, $prepared['definitions']);
            self::write($relative, $data, $type, $name, $info, $keep);
            $created = true;
        }
        $fields = ['manifest_path' => $relative] + EvoElementTypes::stampFields($type, false);
        // 同梱のファイルを失った行をつなぎ直すと、つないだ manifest.json に file は無いので、本体の列を実行する
        if (EvoElementBody::isFileRow($row)) {
            $fields['body_source'] = EvoElementBody::SOURCE_DB;
        }
        // properties の列を持つのはスニペット・プラグイン・モジュールだけ
        if ($keep !== null && array_key_exists('properties', $row)) {
            $fields['properties'] = EvoElementProperties::encode($keep, null);
        }
        // 失敗すると DBAPI が処理を止める（既存の保存と同じ）。そのときファイルは残り、もう一度押すとつなぐ
        db()->update(db()->escape($fields), "[+prefix+]{$table}", where('id', '=', (int) $id));
        return ['path' => $relative, 'created' => $created];
    }

    /** サイトのルート（末尾の / 付き） */
    private static function base(): string
    {
        return rtrim(MODX_BASE_PATH, '/') . '/';
    }

    /** 読めない理由を 1 つの文字列にする */
    private static function reasons(array $errors): string
    {
        $reasons = [];
        foreach ($errors as $error) {
            $reasons[] = (($error['path'] ?? '') !== '' ? $error['path'] . ' ' : '') . ($error['message'] ?? '');
        }
        return implode(' / ', $reasons);
    }

    /**
     * 既にある書く先のファイルが、この要素の正しい manifest.json か確かめて返す。違えば何も変えずに例外
     *
     * @throws EvoElementManifestWriteException
     */
    private static function checkExisting(string $relative, string $type, string $name): EvoElementManifest
    {
        try {
            $existing = EvoElementManifest::fromFile($relative);
        } catch (EvoElementManifestException $e) {
            throw new EvoElementManifestWriteException('broken_existing', [$relative, self::reasons($e->errors())]);
        }
        if ($existing->type() !== $type || $existing->elementName() !== $name) {
            throw new EvoElementManifestWriteException('other_element', [$relative]);
        }
        return $existing;
    }

    /**
     * DB から関連の値を読んで、manifest.json の中身を作る
     *
     * @param array<string, mixed> $row
     * @param array<string, array> $definitions prepare() の definitions
     * @return array<string, mixed>
     * @throws EvoElementManifestWriteException
     */
    private static function composeFromDb(string $type, int $id, array $row, array $definitions): array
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
     * assets/ の下のファイルを書く。一時ファイルに書いてから rename() で置き換える。ディレクトリは無ければ作る。
     * 元のファイルがあれば、パーミッションを引き継ぐ（FTP や git と共同で編集していても、書き換えられなくならないように）。
     * $relative の形（.. を含まないことなど）は呼び出し側が確かめる
     *
     * @throws EvoElementManifestWriteException assets/ の外を指すリンクか、書けないとき
     */
    public static function replaceFile(string $relative, string $contents, ?string $basePath = null): void
    {
        $base = $basePath === null ? self::base() : rtrim($basePath, '/') . '/';
        $directory = $base . dirname($relative);
        // リンクを通して assets/ の外へ書かない（file-storage.md の決まり 4）。作る前に、あるところまでで確かめ、作ったあとにも確かめる
        if (!self::isInsideAssets($base, $directory)) {
            throw new EvoElementManifestWriteException('outside_assets', [dirname($relative)], 3);
        }
        if (!is_dir($directory) && !@mkdir($directory, 0755, true) && !is_dir($directory)) {
            throw new EvoElementManifestWriteException('not_writable', [dirname($relative)], 3);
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
        }
        if (!@rename($temporary, $base . $relative)) {
            @unlink($temporary);
            throw new EvoElementManifestWriteException('not_writable', [dirname($relative)], 3);
        }
    }

    /**
     * manifest.json を書く。一時ファイルに書いてから rename() で置き換え、書いたあと読み直して確かめる。
     * 書く前に、組み立てた中身を検証し、DB に書く値（$keep）と組み立てた定義で、実行時の値が今と同じになることも確かめる
     * （違えば何も書かない）。書く先のディレクトリが assets/ の外を指すリンクでないことも、書く前に確かめる
     *
     * @param array<string, mixed> $data
     * @param array<string, mixed> $info EvoElementProperties::inspect() の戻り値
     * @param array<string, mixed> $keep DB の values に書く値
     * @throws EvoElementManifestWriteException
     */
    private static function write(string $relative, array $data, string $type, string $name, array $info, array $keep): void
    {
        try {
            $manifest = EvoElementManifest::fromArray($data, $relative);
        } catch (EvoElementManifestException $e) {
            throw new EvoElementManifestWriteException('invalid', [self::reasons($e->errors())]);
        }
        if (in_array($info['state'], ['none', 'definitions'], true)) {
            $before = EvoElementProperties::effective($info['definitions'], $info['values']);
            // 実際に保存される形（DB の列に書いて読み直したもの）で比べる
            $after = EvoElementProperties::effective(
                $manifest->properties(),
                EvoElementProperties::decode(EvoElementProperties::encode($keep, null))['values']
            );
            ksort($before);
            ksort($after);
            if ($before !== $after) {
                throw new EvoElementManifestWriteException('verify_before', [], 3);
            }
        }

        $json = json_encode($data, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE);
        if ($json === false) {
            throw new EvoElementManifestWriteException('invalid', [json_last_error_msg()]);
        }
        $json .= "\n";

        self::replaceFile($relative, $json);
        EvoElementProperties::forgetManifests();

        try {
            $written = EvoElementManifest::fromFile($relative);
        } catch (EvoElementManifestException $e) {
            throw new EvoElementManifestWriteException('unreadable_after_write', [$relative, self::reasons($e->errors())], 3);
        }
        if ($written->type() !== $type || $written->elementName() !== $name) {
            throw new EvoElementManifestWriteException('verify_failed', [$relative], 3);
        }
    }
}
