<?php

require_once __DIR__ . '/element_manifest.class.inc.php';
require_once __DIR__ . '/element_properties.class.inc.php';
require_once __DIR__ . '/element_types.class.inc.php';

/**
 * manifest.json を生成できなかったこと。$key は言語ファイルのキー（element_manifest_gen_error_ の後ろ）、$args は文に差し込む値。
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
        return vsprintf(lang('element_manifest_gen_error_' . $this->key), $this->args);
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
    public const BASE_DIRECTORY = 'assets/elements';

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
     * $definitions と $values は、今の要素の定義と設定値（EvoElementProperties::inspect() の definitions・values）。
     * 既定値は今の実際の値（設定値があれば設定値）にする。定義の無い設定値は入れない（DB の values に残る）。
     * $related は、DB の関連テーブルから読んだ category（名前）・events（イベント名）・templates（テンプレートの名前）。
     * 名前の形に合わない定義があれば、黙って捨てずに EvoElementManifestWriteException（bad_property_names）にする
     *
     * @param array<string, mixed> $row 要素の DB の行
     * @param array<string, array> $definitions
     * @param array<string, mixed> $values
     * @param array{category?: string, events?: string[], templates?: string[]} $related
     * @return array<string, mixed>
     * @throws EvoElementManifestWriteException
     */
    public static function compose(string $type, int $id, array $row, array $definitions, array $values, array $related = []): array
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
            $data['properties'] = self::properties($definitions, $values);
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
     * プロパティの定義を manifest.json の形にする。既定値は今の実際の値。
     * 設定値のある行は default にその値を書くので、default と同時には置けない placeholder は外す
     *
     * @param array<string, array> $definitions
     * @param array<string, mixed> $values
     * @return array<string, array>
     * @throws EvoElementManifestWriteException
     */
    private static function properties(array $definitions, array $values): array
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
            $name = (string) $name;
            $normal = EvoElementManifest::normalizeProperty($definition);
            $out = ['label' => $normal['label']];
            if ($normal['description'] !== '') {
                $out['description'] = $normal['description'];
            }
            $out['type'] = $normal['type'];
            if ($normal['options']) {
                $out['options'] = $normal['options'];
            }
            $hasValue = array_key_exists($name, $values);
            if ($hasValue) {
                $out['default'] = $values[$name];
            } elseif (array_key_exists('default', $normal)) {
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
            $properties[$name] = $out;
        }
        return $properties;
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
        if (is_file(self::base() . $relative) || is_link(self::base() . $relative)) {
            $manifest = self::checkExisting($relative, $type, $name);
        } else {
            $data = self::composeFromDb($type, $id, $row, $info);
            $manifest = self::write($relative, $data, $type, $name, $info);
            $created = true;
        }
        $fields = ['manifest_path' => $relative];
        // properties の列を持つのはスニペット・プラグイン・モジュールだけ
        if (array_key_exists('properties', $row)) {
            $fields['properties'] = EvoElementProperties::encode(
                EvoElementProperties::withoutDefaultValues(
                    EvoElementProperties::carryOverValues((string) $row['properties'], $manifest->properties()),
                    $manifest->properties()
                ),
                null
            );
        }
        $updated = db()->update(
            db()->escape($fields),
            "[+prefix+]{$table}",
            where('id', '=', (int) $id)
        );
        if (!$updated) {
            throw new EvoElementManifestWriteException('db_failed', [$relative], 3);
        }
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
     * @param array<string, mixed> $info EvoElementProperties::inspect() の戻り値
     * @return array<string, mixed>
     * @throws EvoElementManifestWriteException
     */
    private static function composeFromDb(string $type, int $id, array $row, array $info): array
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
        return self::compose($type, $id, $row, $info['definitions'], $info['values'], $related);
    }

    /**
     * manifest.json を書く。一時ファイルに書いてから rename() で置き換え、書いたあと読み直して確かめる。
     * 書く前に、組み立てた中身を検証し、書いたあとの実行時の値が今と同じになることも確かめる（違えば何も書かない）
     *
     * @param array<string, mixed> $data
     * @param array<string, mixed> $info EvoElementProperties::inspect() の戻り値
     * @return EvoElementManifest 書いたあとに読み直したもの
     * @throws EvoElementManifestWriteException
     */
    private static function write(string $relative, array $data, string $type, string $name, array $info): EvoElementManifest
    {
        try {
            $manifest = EvoElementManifest::fromArray($data, $relative);
        } catch (EvoElementManifestException $e) {
            throw new EvoElementManifestWriteException('invalid', [self::reasons($e->errors())]);
        }
        if (in_array($info['state'], ['none', 'definitions'], true)) {
            $before = EvoElementProperties::effective($info['definitions'], $info['values']);
            $after = EvoElementProperties::effective($manifest->properties(), array_diff_key($info['values'], $manifest->properties()));
            ksort($before);
            ksort($after);
            if ($before !== $after) {
                throw new EvoElementManifestWriteException('verify_failed', [$relative], 3);
            }
        }

        $json = json_encode($data, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE);
        if ($json === false) {
            throw new EvoElementManifestWriteException('invalid', [json_last_error_msg()]);
        }
        $json .= "\n";

        $directory = self::base() . dirname($relative);
        if (!is_dir($directory) && !@mkdir($directory, 0755, true) && !is_dir($directory)) {
            throw new EvoElementManifestWriteException('not_writable', [dirname($relative)], 3);
        }
        $temporary = $directory . '/manifest.json.tmp' . bin2hex(random_bytes(4));
        if (@file_put_contents($temporary, $json) === false) {
            @unlink($temporary);
            throw new EvoElementManifestWriteException('not_writable', [dirname($relative)], 3);
        }
        if (!@rename($temporary, self::base() . $relative)) {
            @unlink($temporary);
            throw new EvoElementManifestWriteException('not_writable', [dirname($relative)], 3);
        }
        EvoElementProperties::forgetManifests();

        try {
            $written = EvoElementManifest::fromFile($relative);
        } catch (EvoElementManifestException $e) {
            throw new EvoElementManifestWriteException('broken_existing', [$relative, self::reasons($e->errors())], 3);
        }
        if ($written->type() !== $type || $written->elementName() !== $name) {
            throw new EvoElementManifestWriteException('verify_failed', [$relative], 3);
        }
        return $written;
    }
}
