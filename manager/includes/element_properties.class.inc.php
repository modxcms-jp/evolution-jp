<?php

require_once __DIR__ . '/element_manifest.class.inc.php';
require_once __DIR__ . '/version_requirement.class.inc.php';

/**
 * 要素のプロパティの設定値のモデル（仕様は assets/docs/element-manifest.md）
 *
 * - 定義: プロパティの名前・ラベル・型・選択肢・既定値。同梱・外から入れた要素は manifest.json の properties、
 *   サイトの要素（manifest_path が空か、EvoElementManifest::isSitePath()）は DB の definitions
 * - 設定値: サイトの利用者が選んだ値（DB の properties 列の values）。キーがあれば設定済み、無ければ未設定
 * - 旧形式: properties 列に入っていた文字列 `&名前=ラベル;型;値 &名前2=…`
 *
 * DB の properties 列は JSON のオブジェクト {"values": {...}, "definitions": {...}}（両方が空なら空文字）。
 */
final class EvoElementProperties
{
    /** 旧形式の型 => 新しい型。ここに無い型（大文字小文字違いを含む）は string にする（notes に残す） */
    private const LEGACY_TYPES = [
        'text' => 'string',
        'string' => 'string',
        'int' => 'integer',
        'integer' => 'integer',
        'menu' => 'list',
        'list' => 'list',
        'list-multi' => 'list-multi',
        'textarea' => 'textarea',
    ];

    /** @var array<string, EvoElementManifest|EvoElementManifestException> 1 回の処理で同じ manifest.json を 1 度だけ読む */
    private static $manifests = [];

    /**
     * DB の properties 列の文字列を読む。旧形式の文字列は fromLegacy() で読み、legacy を true にする
     * （旧形式の値は definitions の default として返し、values は空にする。manifest.json が無い要素の読み方）
     *
     * @return array{values: array, definitions: array|null, legacy: bool}
     */
    public static function decode(?string $stored): array
    {
        $stored = trim((string) $stored);
        if ($stored === '') {
            return ['values' => [], 'definitions' => null, 'legacy' => false];
        }

        if ($stored[0] === '{') {
            $json = json_decode($stored, true);
            if (is_array($json) && (isset($json['values']) || isset($json['definitions']))) {
                return [
                    'values' => self::cleanValues($json['values'] ?? []),
                    'definitions' => self::normalizeDefinitions(self::cleanDefinitions($json['definitions'] ?? [])) ?: null,
                    'legacy' => false,
                ];
            }
        }

        $parsed = self::fromLegacy($stored, null);
        return ['values' => [], 'definitions' => self::normalizeDefinitions($parsed['definitions']) ?: null, 'legacy' => true];
    }

    /**
     * DB に書く properties 列の文字列にする。両方が空なら空文字
     *
     * @param array<string, mixed> $values
     * @param array<string, array>|null $definitions
     */
    public static function encode(array $values, ?array $definitions): string
    {
        if (!$values && !$definitions) {
            return '';
        }
        // 空の配列は {} でなく [] で書かれるので、入れ物は object にしてから書く
        $payload = ['values' => (object) $values];
        if ($definitions) {
            $compact = [];
            foreach ($definitions as $name => $definition) {
                $compact[(string) $name] = self::compactDefinition($definition);
            }
            $payload['definitions'] = (object) $compact;
        }
        return (string) json_encode($payload, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
    }

    /**
     * 旧形式の文字列を、設定値と定義に分けて読む。
     *
     * 値の取り出し方は DocumentParser::parseProperties() と同じ（; の手前で切る・%3D と %26 を戻す・空は未設定。
     * 型は大文字小文字を変えずに比べる。同じ名前が重なったときは、値のある後ろのものが勝つ）。
     * ただし menu と list-multi は、管理画面で選んだ値（4 番目の欄）にする。menu で 4 番目の欄が無ければ、
     * 画面が選んでいるように見せる先頭の選択肢にする。list の値は trim せず、選択肢とそのまま比べる（合わなければ string にして、旧 parseProperties() と同じ値を渡す）。
     *
     * - $manifestDefinitions が null（manifest.json が無い要素）: 旧形式の定義を definitions に移し、旧形式の値をその default にする。values は空。
     *   整数として読めない int、選択肢に無い値を持つ list 系は、定義の形に合わないので string にする
     * - $manifestDefinitions がある: 旧形式の定義は捨てる。値が default と同じなら未設定、違えば values に入れる。
     *   値が空で default が空でないプロパティは、空にしていた設定なので values に空文字を入れる（default が無い・空なら未設定）。
     *   manifest.json に無い名前の値も values に残す。definitions は null
     *
     * notes は移行のログ用（kind: menu_value・unknown_type・list_without_options・int_not_integer・value_not_in_options・empty_value）
     *
     * @param array<string, array>|null $manifestDefinitions
     * @return array{values: array, definitions: array|null, notes: array<int, array{name: string, kind: string, type: ?string, value: ?string}>}
     */
    public static function fromLegacy(string $legacy, ?array $manifestDefinitions): array
    {
        $values = [];
        $definitions = [];
        $notes = [];

        foreach (self::splitLegacy($legacy) as $name => $entry) {
            $legacyType = $entry['type'];
            $type = self::LEGACY_TYPES[$legacyType] ?? 'string';
            $note = static function (string $kind) use ($name, $legacyType): array {
                return ['name' => $name, 'kind' => $kind, 'type' => $legacyType, 'value' => null];
            };
            if (!isset(self::LEGACY_TYPES[$legacyType])) {
                $notes[] = $note('unknown_type');
            }
            if ($legacyType === 'menu' || $legacyType === 'list-multi') {
                $notes[] = $note('menu_value');
            }

            $options = [];
            if (in_array($type, ['list', 'list-multi'], true)) {
                $options = self::splitOptions($entry['options']);
                if (!$options) {
                    $notes[] = $note('list_without_options');
                    $type = 'string';
                }
            }
            $raw = $entry['value'];
            if ($legacyType === 'menu' && $raw === '' && $options) {
                $raw = $options[0];
            }

            if ($manifestDefinitions !== null) {
                if ($raw === '') {
                    // 既定値のあるプロパティを空にしていた設定は、既定値に戻さず空のまま残す
                    $default = isset($manifestDefinitions[$name]) && array_key_exists('default', $manifestDefinitions[$name])
                        ? self::stringify($manifestDefinitions[$name]['default'])
                        : null;
                    if ($default !== null && $default !== '') {
                        $values[$name] = '';
                        $notes[] = $note('empty_value');
                    }
                    continue;
                }
                if (isset($manifestDefinitions[$name])) {
                    $definition = $manifestDefinitions[$name];
                    $typed = self::typedValue($definition['type'] ?? 'string', $raw);
                    if (array_key_exists('default', $definition)
                        && self::stringify($definition['default']) === self::stringify($typed)) {
                        continue;
                    }
                } else {
                    $typed = self::typedValue($type, $raw);
                }
                $values[$name] = $typed;
                continue;
            }

            $definition = ['label' => $entry['label'] !== '' ? $entry['label'] : $name, 'type' => $type];
            if ($options) {
                $definition['options'] = $options;
            }
            if ($raw !== '') {
                $typed = self::typedValue($type, $raw);
                $kind = null;
                if ($type === 'integer' && !is_int($typed)) {
                    $kind = 'int_not_integer';
                } elseif ($type === 'list' && !in_array($raw, $options, true)) {
                    $kind = 'value_not_in_options';
                } elseif ($type === 'list-multi' && array_diff($typed, $options)) {
                    $kind = 'value_not_in_options';
                }
                if ($kind !== null) {
                    $notes[] = $note($kind);
                    $definition['type'] = 'string';
                    unset($definition['options']);
                    $typed = $raw;
                }
                $definition['default'] = $typed;
            }
            $definitions[$name] = $definition;
        }

        return [
            'values' => $values,
            'definitions' => $manifestDefinitions === null ? $definitions : null,
            'notes' => $notes,
        ];
    }

    /**
     * 入れ直す要素の今の properties 列から、新しい定義のもとで残す設定値を作る。
     *
     * - 旧形式の文字列: fromLegacy() と同じ読み方
     * - definitions を持つ JSON（manifest.json の無い要素）: 今の実効値（既定値と設定値を合わせたもの）のうち、
     *   新しい定義の既定値と違うものを残す。実効値が空で新しい既定値が空でないものは、空のまま残す
     * - definitions の無い JSON（manifest.json と結びついた行）: 設定値をそのまま残す
     *
     * @param array<string, array> $newDefinitions
     * @return array<string, mixed>
     */
    public static function carryOverValues(string $stored, array $newDefinitions): array
    {
        $current = self::decode($stored);
        if ($current['legacy']) {
            return self::fromLegacy($stored, $newDefinitions)['values'];
        }
        $oldDefinitions = $current['definitions'];
        if ($oldDefinitions === null) {
            return $current['values'];
        }

        $effective = self::effective($oldDefinitions, $current['values']);
        $values = [];
        foreach (array_keys($oldDefinitions + $current['values']) as $name) {
            $name = (string) $name;
            $text = $effective[$name] ?? '';
            if (isset($newDefinitions[$name])) {
                // 設定値のキーがあるもの（明示の "" を含む）は、新しい定義に default があるときだけ比べる。
                // default の無い定義では、"" は「渡す」設定として残る（未設定は「渡さない」）
                $hasValue = array_key_exists($name, $current['values']);
                $hasDefault = array_key_exists('default', $newDefinitions[$name]);
                if (!$hasValue || $hasDefault) {
                    $default = $hasDefault ? self::stringify($newDefinitions[$name]['default']) : null;
                    if ($text === ($default ?? '')) {
                        continue;
                    }
                }
            } elseif (!isset($effective[$name])) {
                continue;
            }
            if (array_key_exists($name, $current['values'])) {
                $values[$name] = $current['values'][$name];
            } elseif (isset($effective[$name])) {
                $values[$name] = $oldDefinitions[$name]['default'];
            } else {
                $values[$name] = '';
            }
        }
        return $values;
    }

    /**
     * 設定値から、定義の既定値と同じものを除く（同じ値は未設定にする決まり。比べ方は sameValue()）。
     * 定義に無い名前と、既定値の無い定義の値は残す
     *
     * @param array<string, mixed> $values
     * @param array<string, array> $definitions
     * @return array<string, mixed>
     */
    public static function withoutDefaultValues(array $values, array $definitions): array
    {
        foreach ($values as $name => $value) {
            $definition = $definitions[(string) $name] ?? null;
            if ($definition !== null && array_key_exists('default', $definition)
                && self::sameValue($definition['type'] ?? 'string', $value, $definition['default'])) {
                unset($values[$name]);
            }
        }
        return $values;
    }

    /**
     * 今の properties 列の文字列から、新しい定義のもとで DB に残す設定値を作る
     * （carryOverValues() で合わせ、新しい定義の既定値と同じものを未設定にする）。
     * 既存の manifest.json につなぐときと、貼り付けた DocBlock の定義に替えるときの、値の合わせ方の 1 か所
     *
     * @param array<string, array> $newDefinitions
     * @return array<string, mixed>
     */
    public static function adaptValues(string $stored, array $newDefinitions): array
    {
        return self::withoutDefaultValues(self::carryOverValues($stored, $newDefinitions), $newDefinitions);
    }

    /**
     * 旧形式の @properties から定義を取り出す（旧形式の値は default になる）
     *
     * @return array<string, array>
     */
    public static function definitionsFromLegacy(string $legacy): array
    {
        return self::fromLegacy($legacy, null)['definitions'];
    }

    /**
     * 既定値と設定値を合わせて、実行時に渡す文字列の配列にする。
     * integer は 10 進の文字列、list-multi はカンマでつないだ文字列。既定値も設定値も無いプロパティは入れない。
     * 設定値が空文字でも、設定したものとして渡す
     *
     * @param array<string, array> $definitions
     * @param array<string, mixed> $values
     * @return array<string, string>
     */
    public static function effective(array $definitions, array $values): array
    {
        $result = [];
        foreach ($definitions as $name => $definition) {
            if (array_key_exists('default', $definition) && ($text = self::stringify($definition['default'])) !== null) {
                $result[(string) $name] = $text;
            }
        }
        foreach ($values as $name => $value) {
            if (($text = self::stringify($value)) !== null) {
                $result[(string) $name] = $text;
            }
        }
        return $result;
    }

    /**
     * DB の行（properties・manifest_path）から、実行時に渡す文字列の配列を作る。
     * manifest.json は 1 回の処理で 1 度だけ読む。読めないとき、manifest.json の requires（本体・PHP のバージョン）を満たさないときは
     * null を返す（その要素は実行しない。ログは呼び出し側が残す）
     *
     * $basePath はサイトのルート（省くと MODX_BASE_PATH）
     *
     * @return array<string, string>|null
     */
    public static function runtimeValues(array $row, ?string $basePath = null): ?array
    {
        $info = self::resolve($row, static function (string $path) use ($basePath): EvoElementManifest {
            return self::manifest($path, $basePath);
        });
        if ($info['state'] === 'manifest_error' || $info['unmet']) {
            return null;
        }
        return self::effective($info['definitions'], $info['values']);
    }

    /**
     * manifest.json の requires のうち、満たしていないものを返す（満たしていれば空の配列）。
     * 今のバージョンは、本体が evo()->getVersionData('version')、PHP が PHP_VERSION（引数で差し替えられる）。
     * 比べ方は EvoVersionRequirement（本体の末尾の J は外して比べる）
     *
     * @return array<int, array{key: string, required: string, current: string}> key は evo か php
     */
    public static function unmetRequirements(EvoElementManifest $manifest, ?string $evoVersion = null, ?string $phpVersion = null): array
    {
        $requires = $manifest->requires();
        if (!$requires) {
            return [];
        }
        $unmet = [];
        foreach ($requires as $key => $required) {
            // 要るキーのときだけ今のバージョンを取る（evo の要件が無ければ evo() を呼ばない）
            $current = $key === 'evo'
                ? ($evoVersion ?? (string) evo()->getVersionData('version'))
                : ($phpVersion ?? PHP_VERSION);
            if (!EvoVersionRequirement::satisfies($current, $required)) {
                $unmet[] = ['key' => $key, 'required' => $required, 'current' => $current];
            }
        }
        return $unmet;
    }

    /**
     * unmetRequirements() の結果を、ログと画面の文に入れる文字列にする。
     *
     * @param array<int, array{key: string, required: string, current: string}> $unmet
     * @return array{required: string, current: string} 例: required は「evo >=9.0.0, php >=8.0」、current は「evo 1.3.0J, php 8.4.1」
     */
    public static function describeUnmet(array $unmet): array
    {
        $required = [];
        $current = [];
        foreach ($unmet as $item) {
            $required[] = $item['key'] . ' ' . $item['required'];
            $current[] = $item['key'] . ' ' . $item['current'];
        }
        return ['required' => implode(', ', $required), 'current' => implode(', ', $current)];
    }

    /**
     * 管理画面の表のために、DB の行（properties・manifest_path）の状態を調べる。manifest.json は毎回読み直し、読めない理由を返す
     * （runtimeValues() と同じくログは残さない。画面が理由を出す）。
     *
     * state:
     * - none: サイトの要素で、DB の definitions（または旧形式）も無い。設定値があっても同じ（定義の無い設定値は「追加のパラメーター」として扱う）
     * - manifest: サイトの要素でない行の manifest.json が、読めて正しい。definitions は manifest.json の定義
     * - manifest_error: サイトの要素でない行の manifest.json が無い・読めない・壊れている。definitions は空（旧形式の行だけ旧形式の定義）。
     *   画面は設定値を名前と値で出し、保存では変えない
     * - definitions: サイトの要素で、DB の definitions（または旧形式）がある。definitions はそれ
     * サイトの要素は、manifest_path があっても manifest.json を読まない（DB の内容で動く）
     *
     * values は今の設定値（旧形式の行は、manifest.json があればそれと比べた設定値）。unknown は、定義に無い名前の設定値。
     * unmet は、manifest.json の requires を満たしていないもの（unmetRequirements() の形。読めたとき（manifest）だけ。空なら満たしている）
     *
     * @return array{state: string, definitions: array, values: array, unknown: array, manifest: ?EvoElementManifest, errors: array, unmet: array, legacy: bool, path: string}
     */
    public static function inspect(array $row, ?string $basePath = null): array
    {
        return self::resolve($row, static function (string $path) use ($basePath): EvoElementManifest {
            return EvoElementManifest::fromFile($path, $basePath);
        });
    }

    /**
     * 行の状態・定義・設定値を決める（inspect() の戻り値の形）。runtimeValues() と inspect() の共通の読み方。
     * manifest.json の読み方は $load が決める（読めなければ EvoElementManifestException を投げる）
     *
     * @param callable(string): EvoElementManifest $load
     */
    private static function resolve(array $row, callable $load): array
    {
        $stored = (string) ($row['properties'] ?? '');
        $path = (string) ($row['manifest_path'] ?? '');
        $decoded = self::decode($stored);
        $info = [
            'state' => 'none',
            'definitions' => [],
            'values' => $decoded['values'],
            'unknown' => [],
            'manifest' => null,
            'errors' => [],
            'unmet' => [],
            'legacy' => $decoded['legacy'],
            'path' => $path,
        ];

        if ($path !== '' && !EvoElementManifest::isSitePath($path)) {
            try {
                $manifest = $load($path);
                $info['state'] = 'manifest';
                $info['manifest'] = $manifest;
                $info['definitions'] = $manifest->properties();
                $info['unmet'] = self::unmetRequirements($manifest);
                if ($decoded['legacy']) {
                    $info['values'] = self::fromLegacy($stored, $info['definitions'])['values'];
                }
            } catch (EvoElementManifestException $e) {
                $info['state'] = 'manifest_error';
                $info['errors'] = $e->errors();
                $info['definitions'] = $decoded['legacy'] ? ($decoded['definitions'] ?? []) : [];
            }
        } elseif ($decoded['definitions']) {
            $info['state'] = 'definitions';
            $info['definitions'] = $decoded['definitions'];
        }

        $info['unknown'] = array_diff_key($info['values'], $info['definitions']);
        return $info;
    }

    /** 読んで持っている manifest.json を忘れる（同じ処理の中で manifest.json を書き換えたあとに使う） */
    public static function forgetManifests(): void
    {
        self::$manifests = [];
    }

    /**
     * 管理画面のフォームの値から、新しい設定値を作る。
     *
     * $posted は名前 => 入力値（list-multi は選んだ項目の配列、ほかは文字列）、$remove は消す名前（名前 => 真）。
     * 送られていない名前は今の値のまま。
     *
     * 定義の無い今の設定値（追加のパラメーター）と、足す組（$added）は、既定値の無い textarea の定義（ラベルは名前）とみなし、
     * この関数の中で定義に足して、定義の行と同じ経路で扱う（呼び出し側は足さない）。
     *
     * - 既定値と同じ値は、設定値にせず未設定にする（比べ方は sameValue()）
     * - 既定値の無い欄（定義の行と追加のパラメーター）は、空（空文字・何も選ばない・空の選択肢）で送られたら、今の値が空文字でも未設定にする
     * - 今の設定値と同じ値で送られたものは、型に直さずそのまま残す（選択肢から外れた値や整数として読めない値を、勝手に変えない）。
     *   list・list-multi は、今の設定値にある項目も選択肢として受ける
     * - integer を空にすると未設定にする。整数にできない文字は errors
     * - list-multi を何も選ばないと、既定値が空でないときは空の配列（「何も選ばない」という設定として残る。実行時は空文字を渡す）、
     *   既定値が空か無いときは未設定にする。選んだ項目は、選択肢の順に並べて保存する
     * - 既定値のある string・textarea を空にして既定値が空でないときは、空文字の設定値にする（空文字を渡す）。textarea の改行は LF にそろえる
     * - 型や選択肢に合わない値は保存せず errors に入れる（values は、その値だけ今のまま）。code は not_integer・not_option・not_text
     * - $added は、足す名前と値の組 [['name' => …, 'value' => …], …]。名前も値も空の組は無視する。名前が空で値がある（empty_name）、
     *   名前の形が合わない（bad_name。EvoElementManifest::isPropertyName()）、定義・今の設定値・消す名前（$remove）・ほかの組と重なる
     *   （duplicate）ときは、足さず errors に入れる
     *
     * @param array<string, array> $definitions
     * @param array<string, mixed> $current 今の設定値
     * @param array<string, mixed> $posted
     * @param array<string, mixed> $remove
     * @param array<int, array{name: string, value: string}> $added
     * @return array{values: array, errors: array<int, array{name: string, path: string, code: string}>}
     */
    public static function valuesFromForm(
        array $definitions,
        array $current,
        array $posted,
        array $remove,
        array $added = []
    ): array {
        $values = $current;
        $errors = [];

        foreach (array_diff_key($current, $definitions) as $name => $unused) {
            $definitions[(string) $name] = ['label' => (string) $name, 'type' => 'textarea'];
        }

        $taken = [];
        foreach ($added as $pair) {
            $name = trim((string) ($pair['name'] ?? ''));
            $text = (string) ($pair['value'] ?? '');
            if ($name === '' && $text === '') {
                continue;
            }
            $code = null;
            if ($name === '') {
                $code = 'empty_name';
            } elseif (!EvoElementManifest::isPropertyName($name)) {
                $code = 'bad_name';
            } elseif (isset($definitions[$name]) || !empty($remove[$name]) || isset($taken[$name])) {
                $code = 'duplicate';
            }
            if ($code !== null) {
                $errors[] = ['name' => $name, 'path' => "/values/{$name}", 'code' => $code];
                continue;
            }
            $taken[$name] = true;
            $definitions[$name] = ['label' => $name, 'type' => 'textarea'];
            $posted[$name] = $text;
        }

        foreach ($definitions as $name => $definition) {
            $name = (string) $name;
            if (!array_key_exists($name, $posted)) {
                continue;
            }
            $type = $definition['type'] ?? 'string';
            $input = $posted[$name];
            if (is_string($input) && $type !== 'list-multi') {
                $input = self::lineFeeds($input);
            }
            $default = array_key_exists('default', $definition) ? $definition['default'] : null;
            $hasValue = array_key_exists($name, $current);

            if ($default === null && ($input === '' || $input === [])) {
                // 既定値の無い欄は、空なら未設定（今の値が空文字でも）
                unset($values[$name]);
                continue;
            }
            if ($hasValue && self::sameValue($type, $input, $current[$name])) {
                $value = $current[$name];
            } else {
                $code = self::postedValue($definition, $input, $current[$name] ?? null, $value);
                if ($code !== null) {
                    $errors[] = ['name' => $name, 'path' => "/values/{$name}", 'code' => $code];
                    continue;
                }
            }
            if ($value === null || ($default !== null && self::sameValue($type, $value, $default))) {
                unset($values[$name]);
            } else {
                $values[$name] = $value;
            }
        }

        foreach ($remove as $name => $flag) {
            if (!empty($flag)) {
                unset($values[(string) $name]);
            }
        }
        return ['values' => $values, 'errors' => $errors];
    }

    /**
     * 入力値を型に合わせて取り出す。合わなければエラーの code を返す（成功は null。値は $value。$value が null なら未設定にする）
     *
     * @param mixed $input
     * @param mixed $currentValue 今の設定値（無ければ null）
     * @param mixed $value
     */
    private static function postedValue(array $definition, $input, $currentValue, &$value): ?string
    {
        $type = $definition['type'] ?? 'string';
        $allowed = array_map('strval', (array) ($definition['options'] ?? []));
        if ($currentValue !== null) {
            $allowed = array_merge($allowed, array_map('strval', (array) $currentValue));
        }

        switch ($type) {
            case 'integer':
                $text = is_int($input) ? (string) $input : (is_string($input) ? trim($input) : '');
                if ($text === '') {
                    $value = null;
                    return null;
                }
                if (!preg_match('/^-?[0-9]{1,18}$/', $text)) {
                    return 'not_integer';
                }
                $value = (int) $text;
                return null;
            case 'list':
                if ($input === '' && !array_key_exists('default', $definition) && !in_array('', $allowed, true)) {
                    // 既定値が無い項目を空の選択肢に戻したら、未設定にする
                    $value = null;
                    return null;
                }
                if (!is_string($input) || !in_array($input, $allowed, true)) {
                    return 'not_option';
                }
                $value = $input;
                return null;
            case 'list-multi':
                if (!is_array($input)) {
                    return 'not_option';
                }
                $selected = [];
                foreach ($input as $item) {
                    if (!is_string($item) || !in_array($item, $allowed, true)) {
                        return 'not_option';
                    }
                    $selected[$item] = true;
                }
                if (!$selected) {
                    $default = array_key_exists('default', $definition) ? self::stringify($definition['default']) : null;
                    $value = ($default ?? '') !== '' ? [] : null;
                    return null;
                }
                // 選択肢の順にそろえる
                $value = array_values(array_filter(array_unique($allowed), static function ($item) use ($selected) {
                    return isset($selected[$item]);
                }));
                return null;
            default:
                if (!is_string($input)) {
                    return 'not_text';
                }
                // 既定値の無い欄を空にしたら、未設定に戻す
                $value = $input === '' && !array_key_exists('default', $definition) ? null : $input;
                return null;
        }
    }

    /**
     * 2 つの値が同じか（保存の比べ方。管理画面の表の「既定値と違う行」の出し分けも、これで比べる）。
     * list-multi は並びを問わず集合で、integer は整数として読める文字列を整数にそろえて（`05` と `5`、前後の空白は同じ）、
     * ほかは実行時に渡す文字列で比べる。文字列は改行を LF にそろえる
     *
     * @param mixed $a
     * @param mixed $b
     */
    public static function sameValue(string $type, $a, $b): bool
    {
        if ($type === 'list-multi') {
            $set = static function ($value): array {
                $items = is_array($value) ? $value : self::splitOptions((string) $value);
                $items = array_values(array_unique(array_map('strval', $items)));
                sort($items, SORT_STRING);
                return $items;
            };
            return $set($a) === $set($b);
        }
        $a = self::stringify($a);
        $b = self::stringify($b);
        if ($a === null || $b === null) {
            return false;
        }
        if ($type === 'integer') {
            $integer = static function (string $text): string {
                $text = trim($text);
                return preg_match('/^-?[0-9]{1,18}$/', $text) ? (string) (int) $text : $text;
            };
            return $integer($a) === $integer($b);
        }
        return self::lineFeeds($a) === self::lineFeeds($b);
    }

    /** 改行を LF にそろえる（ブラウザは textarea を CRLF で送る） */
    private static function lineFeeds(string $text): string
    {
        return str_replace(["\r\n", "\r"], "\n", $text);
    }

    /**
     * 旧形式の文字列を、名前 => [label, type, options, value] に分ける。
     * 切り方は DocumentParser::parseProperties() と同じ（& で分け、最初の = で名前と残りに分け、; で 4 つに分ける）
     *
     * @return array<string, array{label: string, type: string, options: string, value: string}>
     */
    private static function splitLegacy(string $legacy): array
    {
        $entries = [];
        foreach (explode('&', $legacy) as $part) {
            $pair = explode('=', $part, 2);
            if (count($pair) < 2) {
                continue;
            }
            $name = trim($pair[0]);
            $rest = trim($pair[1]);
            if ($name === '' || $rest === '') {
                continue;
            }
            $fields = array_pad(explode(';', $rest), 4, '');
            $type = $fields[1];
            // 取り出す欄: list・menu・list-multi は管理画面で選んだ値の欄（4 番目）、ほかは 3 番目
            $isChoice = in_array($type, ['list', 'menu', 'list-multi'], true);
            $entry = [
                'label' => self::decodeText($fields[0]),
                'type' => $type,
                'options' => self::decodeText($fields[2]),
                'value' => self::decodeText($isChoice ? $fields[3] : $fields[2]),
            ];
            // 同じ名前が重なったとき、値の無い後ろのものは、値のある前のものを消さない
            if (isset($entries[$name]) && $entry['value'] === '' && $entries[$name]['value'] !== '') {
                continue;
            }
            $entries[$name] = $entry;
        }
        return $entries;
    }

    /** 選択肢の文字列（カンマ区切り）を、空と重複を除いた配列にする */
    private static function splitOptions(string $options): array
    {
        $list = [];
        foreach (explode(',', $options) as $option) {
            $option = trim($option);
            if ($option !== '') {
                $list[$option] = $option;
            }
        }
        return array_values($list);
    }

    private static function decodeText(string $text): string
    {
        return str_replace(['%3D', '%26'], ['=', '&'], $text);
    }

    /** 文字列の値を型に合わせる。integer は往復しても変わらない整数のときだけ整数、list-multi はカンマで分けた配列 */
    private static function typedValue(string $type, string $raw)
    {
        if ($type === 'integer') {
            return (string) (int) $raw === $raw ? (int) $raw : $raw;
        }
        if ($type === 'list-multi') {
            return self::splitOptions($raw);
        }
        return $raw;
    }

    /** 値を実行時に渡す文字列にする。渡せない値（null など）は null */
    private static function stringify($value): ?string
    {
        if (is_array($value)) {
            return implode(',', array_map('strval', $value));
        }
        if (is_bool($value)) {
            return $value ? '1' : '0';
        }
        if (is_int($value) || is_string($value)) {
            return (string) $value;
        }
        return null;
    }

    /** DB の values を読むときの整え方。文字列・整数・文字列の配列だけを残す */
    private static function cleanValues($values): array
    {
        $clean = [];
        foreach (is_array($values) ? $values : [] as $name => $value) {
            if (is_string($value) || is_int($value)) {
                $clean[(string) $name] = $value;
            } elseif (is_array($value)) {
                $clean[(string) $name] = array_values(array_filter($value, 'is_string'));
            }
        }
        return $clean;
    }

    /** DB の definitions を読むときの整え方。ラベルが無ければ名前、知らない型は string にする */
    private static function cleanDefinitions($definitions): array
    {
        $clean = [];
        foreach (is_array($definitions) ? $definitions : [] as $name => $definition) {
            if (!is_array($definition)) {
                continue;
            }
            $name = (string) $name;
            $type = $definition['type'] ?? 'string';
            $definition['type'] = in_array($type, EvoElementManifest::propertyTypes(), true) ? $type : 'string';
            $label = $definition['label'] ?? '';
            $definition['label'] = is_string($label) && $label !== '' ? $label : $name;
            $clean[$name] = $definition;
        }
        return $clean;
    }

    /** EvoElementManifest::properties() と同じ形（省いた項目を補った形）にそろえる */
    private static function normalizeDefinitions(array $definitions): array
    {
        $normalized = [];
        foreach ($definitions as $name => $definition) {
            $normalized[(string) $name] = EvoElementManifest::normalizeProperty($definition);
        }
        return $normalized;
    }

    /** 保存するときに、既定のままの項目（空の説明・要らない options・required の偽）を外す */
    private static function compactDefinition(array $definition): array
    {
        $out = ['label' => (string) ($definition['label'] ?? '')];
        if (($definition['description'] ?? '') !== '') {
            $out['description'] = $definition['description'];
        }
        $type = $definition['type'] ?? 'string';
        if ($type !== 'string') {
            $out['type'] = $type;
        }
        if (!empty($definition['options'])) {
            $out['options'] = array_values($definition['options']);
        }
        if (array_key_exists('default', $definition)) {
            $out['default'] = $definition['default'];
        }
        // placeholder・group は、normalizeProperty() が条件を見て入れたものを、文字列のときだけ写す
        foreach (['placeholder', 'group'] as $key) {
            if (isset($definition[$key]) && is_string($definition[$key]) && $definition[$key] !== '') {
                $out[$key] = $definition[$key];
            }
        }
        if (!empty($definition['required'])) {
            $out['required'] = true;
        }
        return $out;
    }

    /**
     * 1 回の処理で同じ manifest.json を 1 度だけ読む。読めなければ毎回同じ例外を投げる
     *
     * @throws EvoElementManifestException
     */
    public static function manifest(string $path, ?string $basePath = null): EvoElementManifest
    {
        $key = ($basePath ?? '') . "\0" . $path;
        if (!array_key_exists($key, self::$manifests)) {
            try {
                self::$manifests[$key] = EvoElementManifest::fromFile($path, $basePath);
            } catch (EvoElementManifestException $e) {
                self::$manifests[$key] = $e;
            }
        }
        if (self::$manifests[$key] instanceof EvoElementManifestException) {
            throw self::$manifests[$key];
        }
        return self::$manifests[$key];
    }
}
