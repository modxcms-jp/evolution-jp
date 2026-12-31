<?php

require_once __DIR__ . '/json_schema_lite.class.inc.php';
require_once __DIR__ . '/element_types.class.inc.php';

/**
 * manifest.json（要素 1 つの定義）が正しくないときの例外。errors() に場所と文の配列を持つ
 */
class EvoElementManifestException extends RuntimeException
{
    /** @var array<int, array{path: string, message: string}> */
    private $errors;

    /**
     * @param array<int, array{path: string, message: string}> $errors
     */
    public function __construct(array $errors, string $location = '')
    {
        $this->errors = $errors;
        $lines = [];
        foreach ($errors as $error) {
            $lines[] = ($error['path'] === '' ? '/' : $error['path']) . ' ' . $error['message'];
        }
        parent::__construct(($location === '' ? '' : "{$location}: ") . implode(' / ', $lines));
    }

    /**
     * @return array<int, array{path: string, message: string}>
     */
    public function errors(): array
    {
        return $this->errors;
    }
}

/**
 * manifest.json の読み込みと検証（仕様は assets/docs/element-manifest.md、形は schemas/element-manifest.schema.json）
 *
 * JSON Schema で形を確かめたあと、項目どうしの決まり（種類ごとに書けるキー・list の options と default・
 * file の置き場所）をここで確かめる。通ったものだけが EvoElementManifest になる。
 */
final class EvoElementManifest
{
    public const SCHEMA_VERSION = 1;

    private const MAX_BYTES = 1048576;

    private const LIST_TYPES = ['list', 'list-multi'];

    /** 種類にかかわらず書けるキー（種類ごとに書けるキーは EvoElementTypes::manifest() の keys） */
    private const COMMON_KEYS = [
        '$schema', 'schemaVersion', 'name', 'type', 'elementName', 'version', 'description', 'category',
        'file', 'installSet', 'upgrade', 'license', 'authors', 'homepage',
    ];

    /** @var array|null */
    private static $schema;

    /** @var array */
    private $data;

    /** 読み込んだファイルの文字列そのまま（fromFile() だけが入れる） */
    private $source = '';

    /** @var string */
    private $relativePath;

    /** @var string|null manifest.json のあるディレクトリの実体（fromFile で読んだときだけ） */
    private $directory;

    private function __construct(array $data, string $relativePath, ?string $directory)
    {
        $this->data = $data;
        $this->relativePath = $relativePath;
        $this->directory = $directory;
    }

    /**
     * ファイルから読む。$relativePath はサイトのルートからの相対パス（assets/ で始まり /manifest.json で終わる）
     *
     * @throws EvoElementManifestException
     */
    public static function fromFile(string $relativePath, ?string $basePath = null): self
    {
        $fail = static function (string $message) use ($relativePath): EvoElementManifestException {
            return new EvoElementManifestException([['path' => '', 'message' => $message]], $relativePath);
        };

        if (!self::isValidPath($relativePath)) {
            throw $fail('manifest.json のパスの形が正しくありません（assets/ の下の .../manifest.json だけ読めます）');
        }
        $base = rtrim($basePath ?? MODX_BASE_PATH, '/') . '/';
        $assets = realpath($base . 'assets');
        $full = realpath($base . $relativePath);
        if ($assets === false || $full === false || !is_file($full)) {
            throw $fail('ファイルがありません');
        }
        if (strpos($full, $assets . DIRECTORY_SEPARATOR) !== 0) {
            throw $fail('assets/ の外を指しています');
        }
        $size = filesize($full);
        if ($size === false || !is_readable($full)) {
            throw $fail('ファイルを読めません');
        }
        if ($size === 0) {
            throw $fail('ファイルが空です');
        }
        if ($size > self::MAX_BYTES) {
            throw $fail('ファイルが大きすぎます（1 MiB まで）');
        }
        $raw = file_get_contents($full);
        if ($raw === false) {
            throw $fail('ファイルを読めません');
        }

        // オブジェクトと配列を区別して検証するため、検証用は stdClass で、中身は配列で読む
        $forSchema = json_decode($raw);
        if (json_last_error() !== JSON_ERROR_NONE) {
            throw $fail('JSON として読めません（' . json_last_error_msg() . '）');
        }
        if (!is_object($forSchema)) {
            throw $fail('JSON の根はオブジェクトにしてください');
        }
        $data = json_decode($raw, true);

        $manifest = self::build($forSchema, $data, $relativePath, dirname($full));
        $manifest->source = $raw;
        return $manifest;
    }

    /** 読み込んだファイルの文字列そのまま（管理画面で中身を見せるため。fromFile() で読んだときだけ入る） */
    public function source(): string
    {
        return $this->source;
    }

    /**
     * 配列から作る。$relativePath は fromFile と同じ形。空ならファイルに結び付かない要素になる。
     *
     * $fromLegacy は、EvoLegacyDocblock が旧 DocBlock から読んだ配列を渡すときに真にする。旧形式から移したプロパティの名前は、
     * 名前の形（[A-Za-z_][A-Za-z0-9_.-]*）に合わなくても捨てないため、名前の形だけを確かめない
     *
     * @throws EvoElementManifestException
     */
    public static function fromArray(array $data, string $relativePath = '', bool $fromLegacy = false): self
    {
        if ($relativePath !== '' && !self::isValidPath($relativePath)) {
            throw new EvoElementManifestException(
                [['path' => '', 'message' => 'manifest.json のパスの形が正しくありません']],
                $relativePath
            );
        }
        return self::build($data, $data, $relativePath, null, $fromLegacy);
    }

    /**
     * manifest_path として受けてよい形か（assets/ で始まり /manifest.json で終わる。区切りごとに空・.・.. が無く、\ と制御文字を含まない）。
     * 実体が assets/ の中にあることは fromFile が確かめる
     */
    public static function isValidPath(string $path): bool
    {
        if (strlen($path) > 255 || strpos($path, 'assets/') !== 0 || substr($path, -14) !== '/manifest.json') {
            return false;
        }
        if (strpos($path, '\\') !== false || preg_match('/[\x00-\x1f\x7f]/', $path)) {
            return false;
        }
        $segments = explode('/', $path);
        foreach ($segments as $segment) {
            if ($segment === '' || $segment === '.' || $segment === '..') {
                return false;
            }
        }
        return count($segments) >= 3;
    }

    /**
     * 旧い版の文字列を SemVer に直す。1.2 → 1.2.0（足りない桁を 0 で埋める）、2.1.4r2 → 2.1.4+r2（r 以降をビルドの印にする）。
     * 直せない文字列は空文字を返す（新しい版を作らない）
     */
    public static function normalizeVersion(string $legacy): string
    {
        $v = trim($legacy);
        if (!preg_match('/^v?([0-9]+)(?:\.([0-9]+))?(?:\.([0-9]+))?(.*)$/s', $v, $m)) {
            return '';
        }
        $rest = $m[4];
        if ($rest !== '' && $rest[0] === 'r') {
            $rest = '+' . $rest;
        }
        if ($rest !== '' && $rest[0] !== '-' && $rest[0] !== '+') {
            return '';
        }
        $number = static function ($digits): string {
            return ltrim((string) $digits, '0') ?: '0';
        };
        $result = $number($m[1]) . '.' . $number($m[2] ?? '0') . '.' . $number($m[3] ?? '0') . $rest;
        $pattern = self::schema()['$defs']['semver']['pattern'];
        return preg_match('~' . str_replace('~', '\~', $pattern) . '~uD', $result) ? $result : '';
    }

    /**
     * 説明文の先頭の `<strong>版</strong> ` を、版と残りの説明に分ける（version の列ができる前の書き方）。
     * 版は数字で始まるものだけ。normalizeVersion() で直せれば直し、直せなければ元の文字列のまま返す。
     * 先頭にそれが無ければ、版は空文字で、説明はそのまま
     *
     * @return array{version: string, description: string}
     */
    public static function splitDescriptionVersion(string $description): array
    {
        if (!preg_match('~^<strong>(\d[0-9A-Za-z.+-]{0,62})</strong>\s*~', $description, $m)) {
            return ['version' => '', 'description' => $description];
        }
        return [
            'version' => self::normalizeVersion($m[1]) ?: $m[1],
            'description' => (string) substr($description, strlen($m[0])),
        ];
    }

    /**
     * プロパティの定義 1 つを、スキーマと項目どうしの決まりで確かめる（manifest.json の properties と DB の definitions の両方で使う）
     *
     * @return array<int, array{path: string, message: string}>
     */
    public static function propertyErrors(array $definition, string $path = ''): array
    {
        $schema = self::schema();
        $errors = EvoJsonSchemaLite::validate(
            $definition,
            ['$ref' => '#/$defs/property', '$defs' => $schema['$defs']],
            $path
        );
        return $errors ?: self::checkProperty($definition, $path);
    }

    /**
     * プロパティの定義を、省いた項目を補った形にする。default は書かれているときだけ入れる
     *
     * @return array{label: string, description: string, type: string, options: array, required: bool, default?: mixed, placeholder?: string, group?: string}
     */
    public static function normalizeProperty(array $definition): array
    {
        $type = $definition['type'] ?? 'string';
        $out = [
            'label' => (string) ($definition['label'] ?? ''),
            'description' => (string) ($definition['description'] ?? ''),
            'type' => $type,
            'options' => in_array($type, self::LIST_TYPES, true) ? array_values((array) ($definition['options'] ?? [])) : [],
            'required' => !empty($definition['required']),
        ];
        if (array_key_exists('default', $definition)) {
            $out['default'] = $definition['default'];
        }
        if (isset($definition['group']) && is_string($definition['group']) && $definition['group'] !== '') {
            $out['group'] = $definition['group'];
        }
        // DB の definitions では、不正な組み合わせを誤りにせず、読むときに外す（placeholder は default の無い string・textarea・integer だけ）
        if (isset($definition['placeholder']) && is_string($definition['placeholder']) && $definition['placeholder'] !== ''
            && self::allowsPlaceholder($type) && !array_key_exists('default', $definition)) {
            $out['placeholder'] = $definition['placeholder'];
        }
        return $out;
    }

    /** placeholder を置ける型か（list・list-multi には置けない。normalizeProperty() と checkProperty() が同じ判定を使う） */
    private static function allowsPlaceholder(string $type): bool
    {
        return !in_array($type, self::LIST_TYPES, true);
    }

    /**
     * プロパティの type として書ける値（スキーマの enum が正本）
     *
     * @return string[]
     */
    public static function propertyTypes(): array
    {
        return self::schema()['$defs']['property']['properties']['type']['enum'];
    }

    /** プロパティの名前の決まり（スキーマの properties の propertyNames が正本） */
    private static function propertyNameRule(): array
    {
        return self::schema()['properties']['properties']['propertyNames'];
    }

    /** プロパティの名前として使える形か（スキーマの propertyNames を当てる。管理画面の足す行が使う） */
    public static function isPropertyName(string $name): bool
    {
        return !EvoJsonSchemaLite::validate([$name => true], ['type' => 'object', 'propertyNames' => self::propertyNameRule()]);
    }

    /** プロパティの名前の最大の長さ（スキーマの propertyNames の maxLength） */
    public static function propertyNameMaxLength(): int
    {
        return (int) self::propertyNameRule()['maxLength'];
    }

    /** 読み込んだ JSON Schema（1 回の処理で 1 度だけ読み、未対応のキーワードがないかも確かめる） */
    public static function schema(): array
    {
        if (self::$schema === null) {
            $json = file_get_contents(__DIR__ . '/schemas/element-manifest.schema.json');
            $schema = is_string($json) ? json_decode($json, true) : null;
            if (!is_array($schema)) {
                throw new RuntimeException('element-manifest.schema.json を読めません');
            }
            EvoJsonSchemaLite::assertSupported($schema);
            self::$schema = $schema;
        }
        return self::$schema;
    }

    /** 識別子（name。vendor/name の形） */
    public function identifier(): string
    {
        return $this->data['name'];
    }

    /** EvoElementTypes のキー */
    public function type(): string
    {
        return $this->data['type'];
    }

    /** MODX の中の名前（DB の name・templatename に入る値） */
    public function elementName(): string
    {
        return $this->data['elementName'];
    }

    /** 要素の版。書いていなければ空文字 */
    public function version(): string
    {
        return $this->data['version'] ?? '';
    }

    public function description(): string
    {
        return $this->data['description'] ?? '';
    }

    /** カテゴリーの名前。書いていなければ空文字 */
    public function category(): string
    {
        return $this->data['category'] ?? '';
    }

    /** @return string[] base・sample。書いていなければ空（どのインストールでも入れない） */
    public function installSet(): array
    {
        return $this->data['installSet'] ?? [];
    }

    /** アップデートで入れ直すか。省いたときは EvoElementTypes の種類ごとの既定 */
    public function upgrade(): bool
    {
        if (array_key_exists('upgrade', $this->data)) {
            return (bool) $this->data['upgrade'];
        }
        return (bool) EvoElementTypes::manifest($this->type())['upgrade_default'];
    }

    public function license(): string
    {
        return $this->data['license'] ?? '';
    }

    /** @return array<int, array{name: string, homepage?: string}> */
    public function authors(): array
    {
        return $this->data['authors'] ?? [];
    }

    public function homepage(): string
    {
        return $this->data['homepage'] ?? '';
    }

    /**
     * 正規化したプロパティの定義（名前 => normalizeProperty の形）
     *
     * @return array<string, array>
     */
    public function properties(): array
    {
        $properties = [];
        foreach ($this->data['properties'] ?? [] as $name => $definition) {
            $properties[(string) $name] = self::normalizeProperty($definition);
        }
        return $properties;
    }

    /**
     * 動くのに要るバージョンの要件（キーは evo・php。書いたものだけ。書き方は EvoVersionRequirement）
     *
     * @return array<string, string>
     */
    public function requires(): array
    {
        return $this->data['requires'] ?? [];
    }

    /** @return string[] プラグインのイベント名 */
    public function events(): array
    {
        return $this->data['events'] ?? [];
    }

    /**
     * プラグインのイベントのうち、$version より後のバージョンで増えたもの（eventsSince）。$version が空なら、増えたものすべて
     *
     * @return string[]
     */
    public function eventsAddedAfter(string $version): array
    {
        return array_keys(array_filter(
            $this->data['eventsSince'] ?? [],
            static function (string $since) use ($version): bool {
                return version_compare($version, $since, '<');
            }
        ));
    }

    /** @return string[] プラグインの旧名 */
    public function legacyNames(): array
    {
        return $this->data['legacyNames'] ?? [];
    }

    /** モジュールの GUID。書いていなければ空文字 */
    public function guid(): string
    {
        return $this->data['guid'] ?? '';
    }

    /** モジュールの設定の共有 */
    public function sharedParams(): bool
    {
        return !empty($this->data['sharedParams']);
    }

    /**
     * TV の項目。書いていないものは空文字（templateAssignments は空の配列）
     *
     * @return array{caption: string, inputType: string, inputOptions: string, default: string, outputWidget: string, outputWidgetParams: string, templateAssignments: string[]}
     */
    public function tv(): array
    {
        $d = $this->data;
        return [
            'caption' => $d['caption'] ?? '',
            'inputType' => $d['inputType'] ?? '',
            'inputOptions' => $d['inputOptions'] ?? '',
            'default' => $d['default'] ?? '',
            'outputWidget' => $d['outputWidget'] ?? '',
            'outputWidgetParams' => $d['outputWidgetParams'] ?? '',
            'templateAssignments' => $d['templateAssignments'] ?? [],
        ];
    }

    /** manifest.json のサイトのルートからの相対パス。ファイルに結び付かない要素では空文字 */
    public function relativePath(): string
    {
        return $this->relativePath;
    }

    /** manifest.json のあるディレクトリの、サイトのルートからの相対パス（末尾の / なし）。結び付かなければ空文字 */
    public function directoryPath(): string
    {
        return $this->relativePath === '' ? '' : dirname($this->relativePath);
    }

    /** 本体のファイル（file）の、manifest.json のあるディレクトリからの相対パス。無ければ空文字 */
    public function file(): string
    {
        return $this->data['file'] ?? '';
    }

    /**
     * 本体のファイル（file）の中身。PHP の本体（snippet・plugin・module）は先頭の <?php の行を外す。
     * file が無いとき、またはファイルから読んだ要素でないときは null
     *
     * @throws EvoElementManifestException 本体を読めないとき
     */
    public function body(): ?string
    {
        $file = $this->file();
        if ($file === '' || $this->directory === null) {
            return null;
        }
        $path = $this->directory . '/' . $file;
        $source = is_readable($path) ? file_get_contents($path) : false;
        if ($source === false) {
            throw new EvoElementManifestException(
                [['path' => '/file', 'message' => '本体のファイルを読めません']],
                $this->relativePath
            );
        }
        if (!EvoElementTypes::manifest($this->type())['body_php']) {
            return $source;
        }
        return preg_replace('/\A<\?php(?:[ \t]*(?:\r\n|\r|\n)|[ \t]+)/', '', $source, 1);
    }

    /**
     * 検証ずみの内容（$schema を除く。書かれたとおりの形で、fromArray() にそのまま渡せる）
     */
    public function toArray(): array
    {
        return $this->data;
    }

    /**
     * @param object|array $forSchema 検証に渡すもの（{} と [] を区別できるように、ファイルからは stdClass で読む）
     * @throws EvoElementManifestException
     */
    private static function build($forSchema, array $data, string $relativePath, ?string $directory, bool $fromLegacy = false): self
    {
        $schema = self::schema();
        if ($fromLegacy) {
            unset($schema['properties']['properties']['propertyNames']);
        }
        $errors = EvoJsonSchemaLite::validate($forSchema, $schema);
        if (!$errors) {
            $errors = self::checkRules($data, $directory);
        }
        if ($errors) {
            throw new EvoElementManifestException($errors, $relativePath);
        }

        unset($data['$schema']);
        return new self($data, $relativePath, $directory);
    }

    /**
     * 項目どうしの決まり。スキーマを通ったデータだけを渡す
     *
     * @return array<int, array{path: string, message: string}>
     */
    private static function checkRules(array $data, ?string $directory): array
    {
        $errors = [];
        $type = $data['type'];
        $manifest = EvoElementTypes::manifest($type);
        if ($manifest === null) {
            return [['path' => '/type', 'message' => "知らない種類です: {$type}"]];
        }

        $allowed = array_merge(self::COMMON_KEYS, $manifest['keys']);
        foreach (array_keys($data) as $key) {
            if (!in_array($key, $allowed, true)) {
                $errors[] = ['path' => "/{$key}", 'message' => "種類 {$type} では使えない項目です"];
            }
        }

        if (isset($data['file'])) {
            $errors = array_merge($errors, self::checkFile($data['file'], $manifest, $directory));
        }

        foreach ($data['eventsSince'] ?? [] as $event => $since) {
            if (!in_array($event, $data['events'] ?? [], true)) {
                $errors[] = ['path' => "/eventsSince/{$event}", 'message' => 'events に無いイベントです'];
            } elseif (version_compare($since, $data['version'] ?? '', '>')) {
                // 登録済みのバージョンが追いつかず、更新のたびに足し直してしまう
                $errors[] = ['path' => "/eventsSince/{$event}", 'message' => 'version より後のバージョンは書けません'];
            }
        }

        foreach ($data['properties'] ?? [] as $name => $definition) {
            $errors = array_merge($errors, self::checkProperty($definition, '/properties/' . $name));
        }
        return $errors;
    }

    /**
     * @return array<int, array{path: string, message: string}>
     */
    private static function checkFile(string $file, array $manifest, ?string $directory): array
    {
        if ($manifest['body_field'] === null) {
            return [['path' => '/file', 'message' => 'この種類には本体のファイルがありません']];
        }
        foreach (explode('/', $file) as $segment) {
            if ($segment === '' || $segment === '.' || $segment === '..') {
                return [['path' => '/file', 'message' => 'manifest.json のあるディレクトリの中の相対パスにしてください']];
            }
        }
        if ($directory === null) {
            return [];
        }
        $full = realpath($directory . '/' . $file);
        if ($full === false || !is_file($full)) {
            return [['path' => '/file', 'message' => "本体のファイルがありません: {$file}"]];
        }
        if (strpos($full, $directory . DIRECTORY_SEPARATOR) !== 0) {
            return [['path' => '/file', 'message' => 'manifest.json のあるディレクトリの外を指しています']];
        }
        if (!is_readable($full)) {
            return [['path' => '/file', 'message' => "本体のファイルを読めません: {$file}"]];
        }
        return [];
    }

    /**
     * プロパティ 1 つの項目どうしの決まり: list・list-multi には options が要り、ほかには置けない。default は型と選択肢に合わせる
     *
     * @return array<int, array{path: string, message: string}>
     */
    private static function checkProperty(array $definition, string $path): array
    {
        $errors = [];
        $type = $definition['type'] ?? 'string';
        $options = $definition['options'] ?? null;

        if (in_array($type, self::LIST_TYPES, true)) {
            if (!$options) {
                $errors[] = ['path' => "{$path}/options", 'message' => "type {$type} には options が要ります"];
            }
        } elseif ($options !== null) {
            $errors[] = ['path' => "{$path}/options", 'message' => "type {$type} には options を置けません"];
        }
        if ($type === 'list-multi' && is_array($options) && in_array('', $options, true)) {
            // 送信で「何も選ばない」を知らせる空の項目（EvoElementPropertiesForm::cleanPosted()）と区別できなくなるため
            $errors[] = ['path' => "{$path}/options", 'message' => 'type list-multi の options に空文字は置けません'];
        }

        if (array_key_exists('placeholder', $definition)) {
            if (!self::allowsPlaceholder($type)) {
                $errors[] = ['path' => "{$path}/placeholder", 'message' => "type {$type} には placeholder を置けません"];
            } elseif (array_key_exists('default', $definition)) {
                $errors[] = ['path' => "{$path}/placeholder", 'message' => 'default があるときは placeholder を置けません（placeholder は既定値を書けない引数のため）'];
            }
        }

        if (array_key_exists('default', $definition)) {
            $default = $definition['default'];
            $message = null;
            switch ($type) {
                case 'string':
                case 'textarea':
                    $message = is_string($default) ? null : '文字列にしてください';
                    break;
                case 'integer':
                    $message = is_int($default) ? null : '整数にしてください';
                    break;
                case 'list':
                    if (!is_string($default) || ($options && !in_array($default, $options, true))) {
                        $message = 'options のどれかの文字列にしてください';
                    }
                    break;
                case 'list-multi':
                    $values = is_array($default) ? $default : [null];
                    foreach ($values as $value) {
                        if (!is_string($value) || ($options && !in_array($value, $options, true))) {
                            $message = 'options から選んだ文字列の配列にしてください';
                            break;
                        }
                    }
                    break;
            }
            if ($message !== null) {
                $errors[] = ['path' => "{$path}/default", 'message' => $message];
            }
        }
        return $errors;
    }
}
