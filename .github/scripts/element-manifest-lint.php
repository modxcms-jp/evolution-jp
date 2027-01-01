<?php
/**
 * assets/ の下の manifest.json を、EvoElementManifest で全部確かめる（Issue #2075）。
 *
 * 対象: assets/<種類のディレクトリ>/<要素のディレクトリ>/manifest.json（種類のディレクトリは
 * EvoElementTypes の manifest.dir）。
 * 確かめること: スキーマと項目どうしの決まりに合う、置き場所の種類のディレクトリと type が合う、
 * 識別子（name）と、種類の中の elementName が重ならない。
 *
 * あわせて、検証のクラスの自己確認をする（スクリプトの中の小さな例。正しいものが通り、壊れたものが落ち、
 * スキーマの知らないキーワードが例外になること）。manifest.json が 0 件でも、この確認は走る。
 *
 * 実行: php .github/scripts/element-manifest-lint.php [--root=<ルート>]
 * 違反がなければ "N manifests, self-check ok" と出して終了コード 0、あれば 1 で終わる（クラスを読めないときは 2）。
 */

$root = dirname(__DIR__, 2);
foreach (array_slice($argv, 1) as $arg) {
    if (strpos($arg, '--root=') !== 0 || strlen($arg) === 7) {
        fwrite(STDERR, "知らない引数です: {$arg}（使えるのは --root=<ルート> だけです）\n");
        exit(2);
    }
    $root = rtrim(substr($arg, 7), '/');
}
define('MODX_BASE_PATH', $root . '/');
define('MODX_CORE_PATH', $root . '/manager/includes/');

if (!function_exists('hsc')) {
    function hsc($value): string
    {
        return htmlspecialchars((string) $value, ENT_QUOTES, 'UTF-8');
    }
}
if (!defined('MODX_MANAGER_PATH')) {
    define('MODX_MANAGER_PATH', MODX_BASE_PATH . 'manager/');
}
if (!function_exists('tpl_read')) {
    function tpl_read($file, $defaultDir): string
    {
        return (string) file_get_contents($defaultDir . $file);
    }
}
if (!function_exists('lang')) {
    function lang($key): string
    {
        return (string) $key;
    }
}

foreach (['element_manifest', 'element_legacy_docblock', 'version_requirement', 'element_properties', 'element_properties_form', 'element_installer'] as $file) {
    $path = MODX_CORE_PATH . $file . '.class.inc.php';
    if (!is_file($path)) {
        fwrite(STDERR, "ファイルがありません: {$path}\n");
        exit(2);
    }
    require_once $path;
}

$violations = [];

/** 期待どおりでなければ違反に足す */
function expect(array &$violations, string $label, bool $ok, string $detail = ''): void
{
    if (!$ok) {
        $violations[] = "self-check  {$label}" . ($detail === '' ? '' : "  {$detail}");
    }
}

/** fromArray が落ちるとき、期待した場所のエラーがあるか。通ってしまえば false */
function failsAt(array $data, string $path): bool
{
    try {
        EvoElementManifest::fromArray($data);
    } catch (EvoElementManifestException $e) {
        foreach ($e->errors() as $error) {
            if ($error['path'] === $path) {
                return true;
            }
        }
        fwrite(STDERR, "  期待した場所 {$path} ではなく: " . $e->getMessage() . "\n");
    }
    return false;
}

function throwsInvalidArgument(callable $fn): bool
{
    try {
        $fn();
    } catch (InvalidArgumentException $e) {
        return true;
    }
    return false;
}

function selfCheck(array &$violations): void
{
    $plugin = [
        '$schema' => 'https://example.com/schema.json',
        'schemaVersion' => 1,
        'name' => 'modxcms-jp/qm',
        'type' => 'plugin',
        'elementName' => 'Quick Manager+',
        'version' => '1.5.7',
        'description' => '管理画面へのアクセス不要',
        'category' => 'Manager and Admin',
        'file' => 'plugin.php',
        'installSet' => ['base'],
        'license' => 'GPL',
        'authors' => [['name' => 'yamamoto', 'homepage' => 'https://kyms.jp']],
        'events' => ['OnParseDocument', 'OnWebPagePrerender'],
        'legacyNames' => ['QM+', 'QuickEdit'],
        'properties' => [
            'loadtb' => ['label' => 'Load', 'type' => 'list', 'options' => ['true', 'false'], 'default' => 'true'],
            'tbwidth' => ['label' => 'Width', 'type' => 'string', 'default' => '90%'],
            'tplid' => ['label' => 'Template id', 'type' => 'integer', 'default' => 0],
            'custombutton' => ['label' => 'Buttons', 'type' => 'textarea'],
            'tags' => ['label' => 'Tags', 'type' => 'list-multi', 'options' => ['a', 'b'], 'default' => ['a']],
        ],
    ];
    $tv = [
        'schemaVersion' => 1, 'name' => 'local/キーワード', 'type' => 'tmplvar', 'elementName' => 'キーワード',
        'caption' => 'キーワード', 'inputType' => 'text', 'default' => 'MODX', 'templateAssignments' => ['xRay'],
    ];
    $chunk = ['schemaVersion' => 1, 'name' => 'modxcms-jp/mm-rules', 'type' => 'chunk', 'elementName' => 'mm_rules', 'upgrade' => false];
    $module = ['schemaVersion' => 1, 'name' => 'a/b', 'type' => 'module', 'elementName' => 'M', 'guid' => 'abc123', 'sharedParams' => true, 'properties' => []];

    foreach (['plugin' => $plugin, 'tv' => $tv, 'chunk' => $chunk, 'module' => $module] as $label => $data) {
        try {
            $manifest = EvoElementManifest::fromArray($data);
            expect($violations, "valid-{$label}-type", $manifest->type() === $data['type']);
        } catch (EvoElementManifestException $e) {
            expect($violations, "valid-{$label}", false, $e->getMessage());
        }
    }
    $m = EvoElementManifest::fromArray($plugin);
    expect($violations, 'upgrade-default-plugin', $m->upgrade() === true);
    expect($violations, 'upgrade-default-chunk-explicit', EvoElementManifest::fromArray($chunk)->upgrade() === false);
    expect($violations, 'upgrade-default-tv', EvoElementManifest::fromArray($tv)->upgrade() === false);
    expect($violations, 'property-normalized', $m->properties()['custombutton']['type'] === 'textarea'
        && !array_key_exists('default', $m->properties()['custombutton'])
        && $m->properties()['tbwidth']['required'] === false);
    expect($violations, 'schema-key-dropped', !array_key_exists('$schema', $m->toArray()));

    $mutate = static function (array $base, callable $fn): array {
        $fn($base);
        return $base;
    };
    $broken = [
        'missing-name' => [$mutate($plugin, static function (&$d) { unset($d['name']); }), ''],
        'unknown-key' => [$mutate($plugin, static function (&$d) { $d['foo'] = 1; }), '/foo'],
        'schema-version' => [$mutate($plugin, static function (&$d) { $d['schemaVersion'] = 2; }), '/schemaVersion'],
        'identifier' => [$mutate($plugin, static function (&$d) { $d['name'] = 'qm'; }), '/name'],
        'type' => [$mutate($plugin, static function (&$d) { $d['type'] = 'tv'; }), '/type'],
        'version' => [$mutate($plugin, static function (&$d) { $d['version'] = '1.2'; }), '/version'],
        'install-set' => [$mutate($plugin, static function (&$d) { $d['installSet'] = ['x']; }), '/installSet/0'],
        'duplicate-events' => [$mutate($plugin, static function (&$d) { $d['events'] = ['OnA', 'OnA']; }), '/events'],
        'event-name' => [$mutate($plugin, static function (&$d) { $d['events'] = ['parse']; }), '/events/0'],
        'events-since-version' => [$mutate($plugin, static function (&$d) { $d['eventsSince'] = ['OnParseDocument' => '1.5']; }), '/eventsSince/OnParseDocument'],
        'events-since-unknown' => [$mutate($plugin, static function (&$d) { $d['eventsSince'] = ['OnA' => '1.5.0']; }), '/eventsSince/OnA'],
        'events-since-future' => [$mutate($plugin, static function (&$d) { $d['eventsSince'] = ['OnParseDocument' => '1.5.8']; }), '/eventsSince/OnParseDocument'],
        'events-on-snippet' => [$mutate($plugin, static function (&$d) { $d['type'] = 'snippet'; }), '/events'],
        'guid-on-plugin' => [$mutate($plugin, static function (&$d) { $d['guid'] = 'x'; }), '/guid'],
        'properties-on-chunk' => [$mutate($chunk, static function (&$d) { $d['properties'] = ['a' => ['label' => 'A']]; }), '/properties'],
        'file-on-tv' => [$mutate($tv, static function (&$d) { $d['file'] = 'a.php'; }), '/file'],
        'file-parent-dir' => [$mutate($plugin, static function (&$d) { $d['file'] = '../x.php'; }), '/file'],
        'file-absolute' => [$mutate($plugin, static function (&$d) { $d['file'] = '/etc/passwd'; }), '/file'],
        'file-empty-segment' => [$mutate($plugin, static function (&$d) { $d['file'] = 'a//b.php'; }), '/file'],
        'upgrade-type' => [$mutate($plugin, static function (&$d) { $d['upgrade'] = 'no'; }), '/upgrade'],
        'property-name' => [$mutate($plugin, static function (&$d) { $d['properties']['1a'] = ['label' => 'A']; }), '/properties'],
        'property-no-label' => [$mutate($plugin, static function (&$d) { $d['properties']['a'] = ['type' => 'string']; }), '/properties/a'],
        'property-unknown-key' => [$mutate($plugin, static function (&$d) { $d['properties']['a'] = ['label' => 'A', 'foo' => 1]; }), '/properties/a/foo'],
        'property-type' => [$mutate($plugin, static function (&$d) { $d['properties']['a'] = ['label' => 'A', 'type' => 'menu']; }), '/properties/a/type'],
        'list-no-options' => [$mutate($plugin, static function (&$d) { $d['properties']['a'] = ['label' => 'A', 'type' => 'list']; }), '/properties/a/options'],
        'string-with-options' => [$mutate($plugin, static function (&$d) { $d['properties']['a'] = ['label' => 'A', 'options' => ['x']]; }), '/properties/a/options'],
        'list-default-not-in-options' => [$mutate($plugin, static function (&$d) { $d['properties']['loadtb']['default'] = 'maybe'; }), '/properties/loadtb/default'],
        'multi-default-not-in-options' => [$mutate($plugin, static function (&$d) { $d['properties']['tags']['default'] = ['z']; }), '/properties/tags/default'],
        'integer-default-string' => [$mutate($plugin, static function (&$d) { $d['properties']['tplid']['default'] = '1'; }), '/properties/tplid/default'],
        'string-default-int' => [$mutate($plugin, static function (&$d) { $d['properties']['tbwidth']['default'] = 90; }), '/properties/tbwidth/default'],
        'element-name-empty' => [$mutate($plugin, static function (&$d) { $d['elementName'] = ''; }), '/elementName'],
        'element-name-long' => [$mutate($plugin, static function (&$d) { $d['elementName'] = str_repeat('a', 51); }), '/elementName'],
        'homepage' => [$mutate($plugin, static function (&$d) { $d['homepage'] = 'javascript:alert(1)'; }), '/homepage'],
        'requires-unknown-key' => [$mutate($plugin, static function (&$d) { $d['requires'] = ['mysql' => '>=5.7']; }), '/requires/mysql'],
        'requires-caret' => [$mutate($plugin, static function (&$d) { $d['requires'] = ['evo' => '^1.4.0']; }), '/requires/evo'],
        'requires-tilde' => [$mutate($plugin, static function (&$d) { $d['requires'] = ['evo' => '~1.4']; }), '/requires/evo'],
        'requires-or' => [$mutate($plugin, static function (&$d) { $d['requires'] = ['php' => '>=7.4 || >=8.0']; }), '/requires/php'],
        'requires-no-operator' => [$mutate($plugin, static function (&$d) { $d['requires'] = ['evo' => '1.4.0']; }), '/requires/evo'],
        'requires-space-in-pair' => [$mutate($plugin, static function (&$d) { $d['requires'] = ['evo' => '>= 1.4.0']; }), '/requires/evo'],
        'requires-no-separator' => [$mutate($plugin, static function (&$d) { $d['requires'] = ['evo' => '>=1.4.0<2.0.0']; }), '/requires/evo'],
        'requires-bad-version' => [$mutate($plugin, static function (&$d) { $d['requires'] = ['evo' => '>=1.4.x']; }), '/requires/evo'],
        'requires-not-string' => [$mutate($plugin, static function (&$d) { $d['requires'] = ['php' => 8]; }), '/requires/php'],
        'requires-on-chunk' => [$mutate($chunk, static function (&$d) { $d['requires'] = ['evo' => '>=1.4.0']; }), '/requires'],
        'requires-on-template' => [$mutate($chunk, static function (&$d) { $d['type'] = 'template'; $d['requires'] = ['evo' => '>=1.4.0']; }), '/requires'],
        'requires-on-tv' => [$mutate($tv, static function (&$d) { $d['requires'] = ['evo' => '>=1.4.0']; }), '/requires'],
        'author-no-name' => [$mutate($plugin, static function (&$d) { $d['authors'] = [['homepage' => 'https://a.b']]; }), '/authors/0'],
    ];
    foreach ($broken as $label => [$data, $path]) {
        expect($violations, "broken-{$label}", failsAt($data, $path), "場所 {$path} で落ちるはず");
    }

    // スキーマの検証（知らないキーワードは黙って飛ばさず、例外にする）
    $schema = EvoElementManifest::schema();
    $withUnknown = $schema;
    $withUnknown['properties']['name']['format'] = 'uri';
    expect($violations, 'unknown-keyword-validate', throwsInvalidArgument(static function () use ($withUnknown, $plugin) {
        EvoJsonSchemaLite::validate($plugin, $withUnknown);
    }));
    expect($violations, 'unknown-keyword-assert', throwsInvalidArgument(static function () use ($withUnknown) {
        EvoJsonSchemaLite::assertSupported($withUnknown);
    }));
    expect($violations, 'external-ref', throwsInvalidArgument(static function () {
        EvoJsonSchemaLite::validate('a', ['$ref' => 'https://example.com/x.json']);
    }));
    expect($violations, 'lite-empty-array-as-object', EvoJsonSchemaLite::validate([], ['type' => 'object', 'required' => ['a']]) !== []);
    expect($violations, 'lite-stdclass', EvoJsonSchemaLite::validate(json_decode('{"a":[]}'), [
        'type' => 'object', 'properties' => ['a' => ['type' => 'array']], 'additionalProperties' => false,
    ]) === []);

    // 旧い版の文字列
    foreach ([
        '1.2' => '1.2.0', '2.1.4r2' => '2.1.4+r2', '1.0.5r2' => '1.0.5+r2', '1.5.7' => '1.5.7', '1.0' => '1.0.0',
        '0.4.1' => '0.4.1', '1.0.0-beta.1' => '1.0.0-beta.1', 'v2' => '2.0.0', '01.2' => '1.2.0',
        'beta' => '', '' => '', '1.2.3.4' => '', '1 beta' => '',
    ] as $legacy => $expected) {
        $actual = EvoElementManifest::normalizeVersion((string) $legacy);
        expect($violations, "version-{$legacy}", $actual === $expected, "{$actual} (期待 {$expected})");
    }

    // manifest_path の形
    foreach ([
        'assets/snippets/ditto/manifest.json' => true,
        'assets/manifest.json' => false,
        '/assets/snippets/a/manifest.json' => false,
        'assets/snippets/../a/manifest.json' => false,
        'assets/snippets/a\\b/manifest.json' => false,
        'assets/snippets/a/manifest.json.bak' => false,
        'assets//snippets/a/manifest.json' => false,
        'assets/snippets//a/manifest.json' => false,
        'assets/./snippets/a/manifest.json' => false,
        'assets/snippets/a/./manifest.json' => false,
        'assets/snippets/a..b/manifest.json' => true,
        'manager/a/manifest.json' => false,
        "assets/snippets/a\0/manifest.json" => false,
    ] as $path => $expected) {
        expect($violations, 'path-' . str_replace("\0", '\0', $path), EvoElementManifest::isValidPath($path) === $expected);
    }

    selfCheckProperties($violations);
    selfCheckDocblock($violations);
    selfCheckFiles($violations);
    selfCheckRequires($violations);
}

function selfCheckRequires(array &$violations): void
{
    $plugin = [
        'schemaVersion' => 1, 'name' => 'a/p', 'type' => 'plugin', 'elementName' => 'P', 'events' => ['OnA'],
    ];
    $m = EvoElementManifest::fromArray($plugin);
    $mutate = static function (array $base, callable $fn): array {
        $fn($base);
        return $base;
    };
    // requires（本体・PHP のバージョンの要件）。本体の版は J の有無のどちらでも読める
    $withRequires = $mutate($plugin, static function (&$d) { $d['requires'] = ['evo' => '>=1.4.0 <2.0.0', 'php' => '>=8.0']; });
    $requiring = EvoElementManifest::fromArray($withRequires);
    expect($violations, 'requires-read', $requiring->requires() === ['evo' => '>=1.4.0 <2.0.0', 'php' => '>=8.0']);
    expect($violations, 'requires-default-empty', $m->requires() === []);
    $unmetKeys = static function ($evo, $php) use ($requiring): string {
        return implode(',', array_column(EvoElementProperties::unmetRequirements($requiring, $evo, $php), 'key'));
    };
    expect($violations, 'requires-met', $unmetKeys('1.4.0', '8.4.1') === '');
    expect($violations, 'requires-met-patch', $unmetKeys('1.9.9', '8.0.0') === '');
    expect($violations, 'requires-unmet-evo-j', $unmetKeys('1.3.2J', '8.4.1') === 'evo');
    expect($violations, 'requires-unmet-evo-major', $unmetKeys('2.0.0', '8.4.1') === 'evo');
    expect($violations, 'requires-unmet-php', $unmetKeys('1.4.0', '7.4.33') === 'php');
    expect($violations, 'requires-unmet-both', $unmetKeys('1.3.0J', '7.4.33') === 'evo,php');
    // evo の要件が無ければ、今の本体のバージョンを取らない（evo() の無いこの lint でも動く）
    expect($violations, 'requires-php-only-no-evo', EvoElementProperties::unmetRequirements(
        EvoElementManifest::fromArray($mutate($plugin, static function (&$d) { $d['requires'] = ['php' => '>=8.0']; })),
        null,
        '8.2.0'
    ) === []);
    $matrix = [
        '>=1.4.0' => [false, false, true, true, true],
        '>=1.3.0 <1.4.0' => [true, true, false, false, false],
        '<2.0.0' => [true, true, true, true, false],
        '=1.4.0' => [false, false, true, false, false],
        '!=1.4.0' => [true, true, false, true, true],
    ];
    foreach ($matrix as $requirement => $expected) {
        foreach (['1.3.0J', '1.3.2J', '1.4.0', '1.4.1', '2.0.0'] as $i => $core) {
            expect($violations, "version-requirement-{$requirement}-{$core}", EvoVersionRequirement::satisfies($core, $requirement) === $expected[$i]);
        }
    }
    // スキーマの pattern と EvoVersionRequirement::parse() は同じ書き方を 2 か所に持つので、食い違わないことを確かめる
    $pattern = '~' . str_replace('~', '\~', EvoElementManifest::schema()['$defs']['versionRequirement']['pattern']) . '~uD';
    $samples = [
        '>=1.4.0', '>=1.4.0 <2.0.0', '<2', '=8.0', '!=1.4.0', '>1', '<=1.2.3', '>=1.4.0 <2.0.0 !=1.5.0',
        '', ' ', '1.4.0', '>=', '>=1.4.0 ', ' >=1.4.0', '>=1.4.0  <2.0.0', '>= 1.4.0', '>=1.4.0<2.0.0', '^1.4.0', '~1.4', '>=1.4.0 || <2.0.0',
        '>=1.4.0.1', '>=1.4.x', '>=v1.4.0', '==1.4.0', '=>1.4.0', '>=1.4.0-rc1', "\t>=1.4.0", ">=1.4.0\n<2.0.0",
    ];
    foreach ($samples as $i => $sample) {
        expect($violations, "requires-pattern-agrees-{$i}", (preg_match($pattern, $sample) === 1) === EvoVersionRequirement::isValid($sample), json_encode($sample));
    }
    foreach (['^1.4.0', '~1.4', '>=1.4.0 || <2.0.0', '>= 1.4.0'] as $i => $invalid) {
        expect($violations, "requires-invalid-{$i}", !EvoVersionRequirement::isValid($invalid) && !EvoVersionRequirement::satisfies('1.4.0', $invalid));
    }
    // J の有無と rc（rc は数字の部分で比べる）
    foreach ([
        ['1.3.0J', '>=1.3.0', true], ['1.3.0J', '>1.3.0', false], ['1.3.2J', '<1.3.2', false], ['1.3.2J', '=1.3.2', true],
        ['release-1.3.2J', '>=1.3.2', true], ['1.4.0rc2', '>=1.4.0', true], ['1.4.0rc2', '<1.4.0', false], ['1.4.0rc2', '>=1.4.1', false],
        ['1.3.0rc2', '>=1.3.0 <1.4.0', true], ['8.4.1-1ubuntu', '>=8.0 <9.0', true], ['abc', '>=1.0.0', false],
    ] as [$core, $requirement, $expected]) {
        expect($violations, "version-j-rc-{$core}-{$requirement}", EvoVersionRequirement::satisfies($core, $requirement) === $expected);
    }
    expect($violations, 'version-without-j', EvoVersionRequirement::withoutJ('release-1.3.2J') === '1.3.2'
        && EvoVersionRequirement::withoutJ('1.4.0') === '1.4.0');
}

function removeTree(string $dir): void
{
    foreach (scandir($dir) ?: [] as $entry) {
        if ($entry === '.' || $entry === '..') {
            continue;
        }
        $path = $dir . '/' . $entry;
        if (is_link($path) || is_file($path)) {
            unlink($path);
        } else {
            removeTree($path);
        }
    }
    rmdir($dir);
}

/** 一時ディレクトリに例を置いて、fromFile・body・runtimeValues を確かめる（サイトのルートを basePath で渡す） */
function selfCheckFiles(array &$violations): void
{
    $base = sys_get_temp_dir() . '/evo-manifest-lint-' . bin2hex(random_bytes(6));
    $outside = $base . '-outside';
    $snippets = $base . '/assets/snippets';
    foreach (['ok', 'broken', 'escape', 'nofile'] as $dir) {
        mkdir("{$snippets}/{$dir}", 0777, true);
    }
    mkdir($outside . '/dir', 0777, true);

    $manifest = static function (string $file) {
        return json_encode([
            'schemaVersion' => 1, 'name' => 'local/ok', 'type' => 'snippet', 'elementName' => 'Ok', 'file' => $file,
            'properties' => ['a' => ['label' => 'A', 'default' => 'x'], 'b' => ['label' => 'B']],
        ]);
    };
    file_put_contents("{$snippets}/ok/manifest.json", $manifest('snippet.php'));
    file_put_contents("{$snippets}/ok/snippet.php", "<?php\nreturn 1;\n");
    file_put_contents("{$snippets}/broken/manifest.json", '{');
    file_put_contents("{$snippets}/nofile/manifest.json", $manifest('missing.php'));
    file_put_contents("{$snippets}/escape/manifest.json", $manifest('link.php'));
    file_put_contents($outside . '/x.php', '<?php echo 1;');
    $linked = @symlink($outside . '/x.php', "{$snippets}/escape/link.php")
        && @symlink($outside . '/dir', "{$snippets}/linkdir");
    file_put_contents($outside . '/dir/manifest.json', $manifest('snippet.php'));
    file_put_contents($outside . '/dir/snippet.php', '<?php echo 1;');

    $fails = static function (string $path) use ($base): bool {
        try {
            EvoElementManifest::fromFile($path, $base);
        } catch (EvoElementManifestException $e) {
            return true;
        }
        return false;
    };

    try {
        $ok = EvoElementManifest::fromFile('assets/snippets/ok/manifest.json', $base);
        expect($violations, 'file-ok', $ok->elementName() === 'Ok' && $ok->directoryPath() === 'assets/snippets/ok');
        expect($violations, 'file-body-strips-php-line', $ok->body() === "return 1;\n", json_encode($ok->body()));
        expect($violations, 'file-body-null-from-array', EvoElementManifest::fromArray($ok->toArray())->body() === null);
    } catch (EvoElementManifestException $e) {
        expect($violations, 'file-ok', false, $e->getMessage());
    }
    expect($violations, 'file-broken-json', $fails('assets/snippets/broken/manifest.json'));
    expect($violations, 'file-missing', $fails('assets/snippets/none/manifest.json'));
    expect($violations, 'file-body-missing', $fails('assets/snippets/nofile/manifest.json'));
    expect($violations, 'file-dotdot', $fails('assets/snippets/../snippets/ok/manifest.json'));
    if ($linked) {
        expect($violations, 'file-body-link-outside', $fails('assets/snippets/escape/manifest.json'));
        expect($violations, 'file-dir-link-outside', $fails('assets/snippets/linkdir/manifest.json'));
    }

    $row = ['properties' => '{"values":{"a":"","b":"v"}}', 'manifest_path' => 'assets/snippets/ok/manifest.json'];
    expect($violations, 'runtime-values', EvoElementProperties::runtimeValues($row, $base) === ['a' => '', 'b' => 'v']);
    $row['properties'] = '{"values":{"b":"v"}}';
    expect($violations, 'runtime-default', EvoElementProperties::runtimeValues($row, $base) === ['a' => 'x', 'b' => 'v']);
    $row['properties'] = '&a=A;text;x &b=B;text;v';
    expect($violations, 'runtime-legacy-same-as-default', EvoElementProperties::runtimeValues($row, $base) === ['a' => 'x', 'b' => 'v']);
    $row['manifest_path'] = 'assets/snippets/broken/manifest.json';
    $row['properties'] = '{"values":{"b":"v"}}';
    expect($violations, 'runtime-unreadable-manifest', EvoElementProperties::runtimeValues($row, $base) === null);

    // requires を満たさない行は、実行時の値を作らない（null）。満たす行と、requires の無い行は作る
    $reqDir = $base . '/assets/snippets/req';
    mkdir($reqDir, 0777, true);
    $reqManifest = static function (array $requires) {
        return json_encode(['schemaVersion' => 1, 'name' => 'a/req', 'type' => 'snippet', 'elementName' => 'Req', 'requires' => $requires]);
    };
    $reqRow = ['properties' => '', 'manifest_path' => 'assets/snippets/req/manifest.json'];
    file_put_contents($reqDir . '/manifest.json', $reqManifest(['php' => '>=99.0']));
    EvoElementProperties::forgetManifests();
    expect($violations, 'runtime-requires-unmet-null', EvoElementProperties::runtimeValues($reqRow, $base) === null);
    expect($violations, 'runtime-requires-unmet-inspect', array_column(EvoElementProperties::inspect($reqRow, $base)['unmet'], 'key') === ['php']);
    file_put_contents($reqDir . '/manifest.json', $reqManifest(['php' => '>=7.4']));
    EvoElementProperties::forgetManifests();
    expect($violations, 'runtime-requires-met', EvoElementProperties::runtimeValues($reqRow, $base) === []);


    removeTree($base);
    removeTree($outside);
}

function selfCheckProperties(array &$violations): void
{
    $legacy = '&a=A;text;x &b=B;int;0 &c=C;list;p,q;q &d=D;menu;r,s;s &e=E;list-multi;u,v,w;u,w'
        . ' &f=F;string; &g=G;textarea;1%3D2%261 &h=H;checkbox;on &i=I;int;abc';
    $parsed = EvoElementProperties::fromLegacy($legacy, null);
    $defs = $parsed['definitions'];
    expect($violations, 'legacy-definitions', $defs['a'] === ['label' => 'A', 'type' => 'string', 'default' => 'x']
        && $defs['b']['default'] === 0 && $defs['b']['type'] === 'integer'
        && $defs['c'] === ['label' => 'C', 'type' => 'list', 'options' => ['p', 'q'], 'default' => 'q']
        && $defs['d']['type'] === 'list' && $defs['d']['default'] === 's'
        && $defs['e']['type'] === 'list-multi' && $defs['e']['default'] === ['u', 'w']
        && !array_key_exists('default', $defs['f'])
        && $defs['g']['default'] === '1=2&1'
        && $defs['h']['type'] === 'string' && $defs['i']['type'] === 'string' && $defs['i']['default'] === 'abc');
    $kinds = array_map(static function ($n) {
        return $n['kind'] . ':' . $n['name'];
    }, $parsed['notes']);
    expect($violations, 'legacy-notes', $kinds === ['menu_value:d', 'menu_value:e', 'unknown_type:h', 'int_not_integer:i'], implode(',', $kinds));

    foreach ($defs as $name => $definition) {
        expect($violations, "legacy-definition-valid-{$name}", EvoElementManifest::propertyErrors($definition, "/{$name}") === []);
    }

    $effective = EvoElementProperties::effective($defs, []);
    expect($violations, 'effective-defaults', $effective === [
        'a' => 'x', 'b' => '0', 'c' => 'q', 'd' => 's', 'e' => 'u,w', 'g' => '1=2&1', 'h' => 'on', 'i' => 'abc',
    ]);
    expect($violations, 'effective-empty-value-passes', EvoElementProperties::effective($defs, ['a' => ''])['a'] === '');
    expect($violations, 'effective-int-value', EvoElementProperties::effective($defs, ['b' => 5])['b'] === '5');

    // 定義の形に合わせる読み替え（渡る値は変えない）と、旧 parseProperties() と同じ読み方
    $edge = EvoElementProperties::fromLegacy(
        '&p=P;int;+5 &q=Q;int;1.0 &r=R;int;007 &s=S;int;-5 &t=T;list;p, q; q &u=U;list;p,q;z &v=V;list-multi;a,b;a,c &sp=SP;list;light, dark; dark'
        . ' &w=W;menu;r,s &x=X;List;p,q;q &y=Y;text;1 &y=Y;text; &z=Z;text; &z=Z;text;2',
        null
    );
    $e = $edge['definitions'];
    $kinds = array_map(static function ($n) {
        return $n['kind'] . ':' . $n['name'];
    }, $edge['notes']);
    expect($violations, 'legacy-edge-integer', $e['p']['type'] === 'string' && $e['p']['default'] === '+5'
        && $e['q']['type'] === 'string' && $e['r']['type'] === 'string' && $e['r']['default'] === '007'
        && $e['s']['type'] === 'integer' && $e['s']['default'] === -5);
    expect($violations, 'legacy-edge-list', $e['t']['type'] === 'string' && $e['t']['default'] === ' q' && !isset($e['t']['options'])
        && $e['sp']['type'] === 'string' && $e['sp']['default'] === ' dark'
        && $e['u']['type'] === 'string' && $e['u']['default'] === 'z' && !isset($e['u']['options'])
        && $e['v']['type'] === 'string' && $e['v']['default'] === 'a,c');
    expect($violations, 'legacy-edge-menu-first-option', $e['w']['type'] === 'list' && $e['w']['default'] === 'r');
    expect($violations, 'legacy-edge-type-exact', $e['x']['type'] === 'string' && $e['x']['default'] === 'p,q');
    expect($violations, 'legacy-edge-duplicates', $e['y']['default'] === '1' && $e['z']['default'] === '2');
    expect($violations, 'legacy-edge-notes', $kinds === [
        'int_not_integer:p', 'int_not_integer:q', 'int_not_integer:r', 'value_not_in_options:t', 'value_not_in_options:u',
        'menu_value:v', 'value_not_in_options:v', 'value_not_in_options:sp', 'menu_value:w', 'unknown_type:x',
    ], implode(',', $kinds));
    foreach ($e as $name => $definition) {
        expect($violations, "legacy-edge-valid-{$name}", EvoElementManifest::propertyErrors($definition, "/{$name}") === []);
    }
    $same = EvoElementProperties::effective($e, []);
    expect($violations, 'legacy-edge-effective', $same['p'] === '+5' && $same['t'] === ' q' && $same['u'] === 'z' && $same['sp'] === ' dark'
        && $same['x'] === 'p,q' && $same['y'] === '1' && $same['z'] === '2');

    // manifest.json のある要素: 既定値と同じ値は未設定、違う値は設定値、定義に無い名前も残す
    $manifestDefs = [
        'a' => ['label' => 'A', 'type' => 'string', 'default' => 'x'],
        'b' => ['label' => 'B', 'type' => 'integer', 'default' => 1],
        'e' => ['label' => 'E', 'type' => 'list-multi', 'options' => ['u', 'v', 'w'], 'default' => ['u', 'w']],
        'f' => ['label' => 'F', 'type' => 'string'],
    ];
    $withManifest = EvoElementProperties::fromLegacy($legacy, $manifestDefs);
    expect($violations, 'legacy-with-manifest', $withManifest['definitions'] === null
        && $withManifest['values'] === ['b' => 0, 'c' => 'q', 'd' => 's', 'g' => '1=2&1', 'h' => 'on', 'i' => 'abc'],
        json_encode($withManifest['values']));

    // 保存の形
    expect($violations, 'encode-empty', EvoElementProperties::encode([], null) === '');
    expect($violations, 'encode-values', EvoElementProperties::encode(['tbwidth' => '80%'], null) === '{"values":{"tbwidth":"80%"}}');
    expect($violations, 'encode-definitions-only', EvoElementProperties::encode([], ['a' => ['label' => 'A', 'type' => 'string', 'default' => 'x']])
        === '{"values":{},"definitions":{"a":{"label":"A","default":"x"}}}');
    foreach ([
        ['values' => ['n' => 0, 's' => '', 'z' => '0', 'm' => ['a', 'b'], 'u' => '日本語/'], 'definitions' => $defs],
        ['values' => [], 'definitions' => null],
    ] as $i => $case) {
        $decoded = EvoElementProperties::decode(EvoElementProperties::encode($case['values'], $case['definitions']));
        expect($violations, "roundtrip-{$i}", $decoded['values'] === $case['values'] && !$decoded['legacy']
            && ($decoded['definitions'] === null) === ($case['definitions'] === null));
    }
    $decoded = EvoElementProperties::decode($legacy);
    expect($violations, 'decode-legacy', $decoded['legacy'] === true && $decoded['values'] === []
        && $decoded['definitions']['c']['default'] === 'q');
    expect($violations, 'decode-normalized', EvoElementProperties::decode('{"definitions":{"a":{"label":"A"}}}')['definitions']['a']
        === ['label' => 'A', 'description' => '', 'type' => 'string', 'options' => [], 'required' => false]);
    expect($violations, 'decode-blank', EvoElementProperties::decode(null) === ['values' => [], 'definitions' => null, 'legacy' => false]);
    expect($violations, 'decode-garbage-json', EvoElementProperties::decode('{"values":')['legacy'] === true);

    // 管理画面のフォーム
    $formDefs = [
        'w' => ['label' => 'W', 'type' => 'string', 'default' => '90%'],
        'n' => ['label' => 'N', 'type' => 'integer'],
        'l' => ['label' => 'L', 'type' => 'list', 'options' => ['x', 'y']],
        'm' => ['label' => 'M', 'type' => 'list-multi', 'options' => ['x', 'y', 'z']],
    ];
    $form = EvoElementProperties::valuesFromForm(
        $formDefs,
        ['w' => '80%', 'gone' => 'v', 'keep' => 'k'],
        ['w' => '', 'n' => ' 12 ', 'l' => 'y', 'm' => ['x', 'z'], 'unknown' => 'v'],
        ['gone' => '1']
    );
    expect($violations, 'form-ok', $form['errors'] === [] && $form['values'] === [
        'w' => '', 'keep' => 'k', 'n' => 12, 'l' => 'y', 'm' => ['x', 'z'],
    ], json_encode($form));
    // 既定値と同じ値は未設定にする
    $form = EvoElementProperties::valuesFromForm($formDefs, ['w' => '80%'], ['w' => '90%'], []);
    expect($violations, 'form-same-as-default', $form['values'] === [] && $form['errors'] === [], json_encode($form));
    $form = EvoElementProperties::valuesFromForm($formDefs, ['n' => 3], ['n' => 'abc', 'l' => 'q', 'm' => ['x', 'q']], []);
    expect($violations, 'form-errors', count($form['errors']) === 3 && $form['values'] === ['n' => 3], json_encode($form));
    $codes = array_column($form['errors'], 'code');
    expect($violations, 'form-error-codes', $codes === ['not_integer', 'not_option', 'not_option'], json_encode($codes));
    // 空の扱い: integer は未設定、list-multi は既定値が空でなければ空配列・空か無ければ未設定、string は空文字の設定値
    $emptyDefs = [
        'n' => ['label' => 'N', 'type' => 'integer', 'default' => 5],
        'm' => ['label' => 'M', 'type' => 'list-multi', 'options' => ['x', 'y'], 'default' => ['x']],
        'o' => ['label' => 'O', 'type' => 'list-multi', 'options' => ['x', 'y']],
        's' => ['label' => 'S', 'type' => 'string', 'default' => 'd'],
    ];
    $form = EvoElementProperties::valuesFromForm(
        $emptyDefs,
        ['n' => 7, 'o' => ['x']],
        ['n' => '', 'm' => [], 'o' => [], 's' => ''],
        []
    );
    expect($violations, 'form-empty', $form['errors'] === [] && $form['values'] === ['m' => [], 's' => ''], json_encode($form));
    // 今の設定値と同じ送信は型に直さず残す。選択肢から外れた今の値は、そのまま送り返せる
    $form = EvoElementProperties::valuesFromForm(
        $formDefs,
        ['n' => 'abc', 'l' => '', 'm' => ['x', 'gone']],
        ['n' => 'abc', 'l' => '', 'm' => ['x', 'gone']],
        []
    );
    expect($violations, 'form-unchanged-off-options', $form['errors'] === []
        && $form['values'] === ['n' => 'abc', 'm' => ['x', 'gone']], json_encode($form));
    $form = EvoElementProperties::valuesFromForm($formDefs, ['m' => ['x', 'gone']], ['m' => ['gone']], []);
    expect($violations, 'form-off-options-removable', $form['errors'] === [] && $form['values'] === ['m' => ['gone']], json_encode($form));

    // 比べ方: list-multi は並びを問わず集合で、選択肢の順に保存する。textarea は改行を LF にそろえる
    $compareDefs = [
        'm' => ['label' => 'M', 'type' => 'list-multi', 'options' => ['x', 'y', 'z'], 'default' => ['x', 'y']],
        't' => ['label' => 'T', 'type' => 'textarea', 'default' => "a\nb"],
        'e' => ['label' => 'E', 'type' => 'string', 'default' => ''],
        'u' => ['label' => 'U', 'type' => 'string'],
        'l' => ['label' => 'L', 'type' => 'list', 'options' => ['p', 'q']],
        'i' => ['label' => 'I', 'type' => 'integer', 'default' => 5],
    ];
    $form = EvoElementProperties::valuesFromForm($compareDefs, [], ['m' => ['y', 'x'], 't' => "a\r\nb", 'e' => '', 'u' => '', 'l' => '', 'i' => '05'], []);
    expect($violations, 'form-compare-same', $form['errors'] === [] && $form['values'] === [], json_encode($form));
    $form = EvoElementProperties::valuesFromForm($compareDefs, [], ['m' => ['z', 'x'], 't' => "a\r\nc", 'i' => '6'], []);
    expect($violations, 'form-compare-differ', $form['errors'] === []
        && $form['values'] === ['m' => ['x', 'z'], 't' => "a\nc", 'i' => 6], json_encode($form));
    // 触らずに保存すると、設定値は変わらない（今の値の並びと形を残す）。既定値の無い項目を空に戻すと未設定
    $form = EvoElementProperties::valuesFromForm($compareDefs, ['m' => ['y', 'z'], 'l' => 'p'], ['m' => ['y', 'z'], 'l' => 'p'], []);
    expect($violations, 'form-untouched', $form['values'] === ['m' => ['y', 'z'], 'l' => 'p'], json_encode($form));
    $form = EvoElementProperties::valuesFromForm($compareDefs, ['m' => ['z', 'y'], 'l' => 'p'], ['m' => ['y', 'z'], 'l' => ''], []);
    expect($violations, 'form-untouched-order', $form['errors'] === [] && $form['values'] === ['m' => ['z', 'y']], json_encode($form));

    // 追加のパラメーター（定義の無い設定値）は、既定値の無い textarea の定義（ラベルは名前）として通す。
    // 触らずに保存すると、改行・整数・配列は同じ形で残る。空にすると消える
    $extraDefs = [
        'nl' => ['label' => 'nl', 'type' => 'textarea'],
        'n' => ['label' => 'n', 'type' => 'textarea'],
        'a' => ['label' => 'a', 'type' => 'textarea'],
        'z' => ['label' => 'z', 'type' => 'textarea'],
    ];
    $extraCurrent = ['nl' => "x\ny", 'n' => 5, 'a' => ['p', 'q'], 'z' => 'old'];
    $form = EvoElementProperties::valuesFromForm(
        $extraDefs,
        $extraCurrent,
        ['nl' => "x\r\ny", 'n' => '5', 'a' => 'p,q', 'z' => 'old'],
        []
    );
    expect($violations, 'extra-untouched', $form['errors'] === [] && $form['values'] === $extraCurrent, json_encode($form));
    $form = EvoElementProperties::valuesFromForm($extraDefs, $extraCurrent, ['z' => '', 'n' => '6'], []);
    expect($violations, 'extra-empty-removes', $form['errors'] === []
        && $form['values'] === ['nl' => "x\ny", 'n' => '6', 'a' => ['p', 'q']], json_encode($form));
    // 既定値の無い定義の行を空にすると、未設定に戻る。空文字のままの設定値は触っていなければ残る。既定値のある行を空にすると空文字
    $noDefDefs = [
        'u' => ['label' => 'U', 'type' => 'string'],
        'e' => ['label' => 'E', 'type' => 'string'],
        's' => ['label' => 'S', 'type' => 'string', 'default' => 'd'],
    ];
    $form = EvoElementProperties::valuesFromForm($noDefDefs, ['u' => 'v', 'e' => '', 's' => 'x'], ['u' => '', 'e' => '', 's' => ''], []);
    expect($violations, 'form-no-default-empty', $form['values'] === ['s' => ''], json_encode($form));
    // 既定値の無い欄は、今の値が空文字でも、空で送れば未設定にする（触っていなくても。空は渡さない）
    $form = EvoElementProperties::valuesFromForm($noDefDefs, ['e' => ''], ['e' => ''], []);
    expect($violations, 'form-no-default-empty-current', $form['values'] === [], json_encode($form));
    // 足す組: 空の組は無視、名前の形・重なり・名前が空で値がある組は差し戻し
    $form = EvoElementProperties::valuesFromForm(
        ['d' => ['label' => 'D', 'type' => 'string', 'default' => 'x']],
        ['cur' => 'v'],
        [],
        [],
        [
            ['name' => '', 'value' => ''],
            ['name' => 'dateFormat', 'value' => "a\r\nb"],
            ['name' => 'bad name', 'value' => '1'],
            ['name' => '日本語', 'value' => '1'],
            ['name' => 'd', 'value' => '1'],
            ['name' => 'cur', 'value' => '1'],
            ['name' => 'dateFormat', 'value' => '2'],
            ['name' => '', 'value' => 'v'],
            ['name' => 'emptyVal', 'value' => ''],
        ]
    );
    $codes = array_column($form['errors'], 'code');
    expect($violations, 'added-errors', $codes === ['bad_name', 'bad_name', 'duplicate', 'duplicate', 'duplicate', 'empty_name'], json_encode($form));
    expect($violations, 'added-value', $form['values'] === ['cur' => 'v', 'dateFormat' => "a\nb"], json_encode($form));
    expect($violations, 'property-name-rule', EvoElementManifest::isPropertyName('a.b-c_1') && !EvoElementManifest::isPropertyName('1a')
        && !EvoElementManifest::isPropertyName(str_repeat('a', 65)) && !EvoElementManifest::isPropertyName("a\n"));
    // placeholder: string・textarea・integer だけに置け、default とは一緒に置けない。DB の定義にも通る
    foreach (['string', 'textarea', 'integer'] as $t) {
        expect($violations, "placeholder-ok-{$t}", EvoElementManifest::propertyErrors(['label' => 'P', 'type' => $t, 'placeholder' => '今のリソース']) === []);
    }
    $errors = EvoElementManifest::propertyErrors(['label' => 'M', 'type' => 'list-multi', 'options' => ['', 'x']], '/m');
    expect($violations, 'list-multi-empty-option', array_column($errors, 'path') === ['/m/options'], json_encode($errors));
    expect($violations, 'list-empty-option-ok', EvoElementManifest::propertyErrors(['label' => 'L', 'type' => 'list', 'options' => ['', 'x']]) === []);
    foreach (['list', 'list-multi'] as $t) {
        $errors = EvoElementManifest::propertyErrors(['label' => 'P', 'type' => $t, 'options' => ['a'], 'placeholder' => 'x'], '/p');
        expect($violations, "placeholder-bad-{$t}", array_column($errors, 'path') === ['/p/placeholder'], json_encode($errors));
    }
    $errors = EvoElementManifest::propertyErrors(['label' => 'P', 'default' => 'x', 'placeholder' => 'y'], '/p');
    expect($violations, 'placeholder-with-default', array_column($errors, 'path') === ['/p/placeholder'], json_encode($errors));
    expect($violations, 'placeholder-empty', EvoElementManifest::propertyErrors(['label' => 'P', 'placeholder' => '']) !== []);
    $normal = EvoElementManifest::normalizeProperty(['label' => 'P', 'placeholder' => 'ph']);
    expect($violations, 'placeholder-normalized', ($normal['placeholder'] ?? null) === 'ph');
    $stored = EvoElementProperties::encode([], ['p' => $normal]);
    $decoded = EvoElementProperties::decode($stored);
    expect($violations, 'placeholder-in-definitions', ($decoded['definitions']['p']['placeholder'] ?? null) === 'ph', $stored);
    expect($violations, 'placeholder-not-effective', EvoElementProperties::effective(['p' => $normal], []) === []);
    // 画面: 既定値の無い欄は placeholder を出し、無ければ「未設定」。触らずに送る値は空で、設定値にならない
    $control = new ReflectionMethod('EvoElementPropertiesForm', 'control');
    if (PHP_VERSION_ID < 80100) {
        $control->setAccessible(true);
    }
    $html = $control->invoke(null, 'p', $normal, null, null, 'prop-value-1', false);
    expect($violations, 'placeholder-rendered', strpos($html, 'placeholder="ph"') !== false && strpos($html, 'value=""') !== false, $html);
    $html = $control->invoke(null, 'p', ['label' => 'P'], null, null, 'prop-value-1', false);
    expect($violations, 'placeholder-fallback', strpos($html, 'placeholder="element_prop_unset"') !== false, $html);
    $form = EvoElementProperties::valuesFromForm(['p' => $normal], [], ['p' => ''], []);
    expect($violations, 'placeholder-untouched-save', $form['values'] === [] && $form['errors'] === [], json_encode($form));
    // group: 空文字は誤り。normalize と DB の定義に残る。list にも置ける
    expect($violations, 'group-ok', EvoElementManifest::propertyErrors(['label' => 'G', 'group' => '表示']) === []
        && EvoElementManifest::propertyErrors(['label' => 'G', 'type' => 'list', 'options' => ['a'], 'group' => '表示']) === []);
    expect($violations, 'group-empty', EvoElementManifest::propertyErrors(['label' => 'G', 'group' => '']) !== []);
    $grouped = EvoElementManifest::normalizeProperty(['label' => 'G', 'group' => '表示']);
    $decoded = EvoElementProperties::decode(EvoElementProperties::encode([], ['g' => $grouped]));
    expect($violations, 'group-in-definitions', ($grouped['group'] ?? null) === '表示' && ($decoded['definitions']['g']['group'] ?? null) === '表示');
    expect($violations, 'group-absent', !array_key_exists('group', EvoElementManifest::normalizeProperty(['label' => 'G'])));
    $odd = EvoElementProperties::decode(EvoElementProperties::encode([], ['g' => ['label' => 'G', 'group' => ['x'], 'placeholder' => ['y']]]));
    expect($violations, 'group-array-not-written', !isset($odd['definitions']['g']['group']) && !isset($odd['definitions']['g']['placeholder']));
    $control = new ReflectionMethod('EvoElementPropertiesForm', 'control');
    if (PHP_VERSION_ID < 80100) {
        $control->setAccessible(true);
    }
    $html = $control->invoke(null, 'p', ['label' => 'R', 'type' => 'list', 'options' => ['', 'x']], 'x', 'x', 'prop-value-1', false);
    expect($violations, 'empty-option-label', strpos($html, '> element_prop_empty</label>') !== false, $html);
    // 画面: group が変わるところで小見出し（h3.settings-section）と表を分ける。group の無い行は小見出しなし
    $sections = new ReflectionMethod('EvoElementPropertiesForm', 'definitionSections');
    if (PHP_VERSION_ID < 80100) {
        $sections->setAccessible(true);
    }
    $info = ['state' => 'definitions', 'values' => [], 'definitions' => [
        'a' => ['label' => 'A'],
        'b' => ['label' => 'B', 'group' => '表示'],
        'c' => ['label' => 'C', 'group' => '表示'],
        'd' => ['label' => 'D', 'group' => '動き'],
        'e' => ['label' => 'E'],
    ]];
    $parts = $sections->invoke(null, $info, [], '');
    expect($violations, 'group-sections', array_column($parts, 'title') === ['', '表示', '動き', ''], json_encode(array_column($parts, 'title'), JSON_UNESCAPED_UNICODE));
    expect($violations, 'group-rows', substr_count($parts[1]['rows'], 'prop-value-') >= 2 && strpos($parts[1]['rows'], 'name="prop_value[c]"') !== false);
    // 読んだファイルの文字列をそのまま返す（管理画面の「manifest.json の場所」のダイアログに使う）
    $bundled = 'assets/plugins/qm/manifest.json';
    expect($violations, 'manifest-source', EvoElementManifest::fromFile($bundled)->source() === file_get_contents(MODX_BASE_PATH . $bundled));
    // 「消す」と同じ名前の「足す」は重なりとして断る
    $form = EvoElementProperties::valuesFromForm(
        [],
        [],
        [],
        ['gone' => '1'],
        [['name' => 'gone', 'value' => '1']]
    );
    expect($violations, 'added-duplicates-removed', array_column($form['errors'], 'code') === ['duplicate'], json_encode($form));
    // 比べ方（保存と、表の「既定値と違う行」の出し分けが同じ）: integer は整数にそろえ、list-multi は並びを問わない
    expect($violations, 'same-integer', EvoElementProperties::sameValue('integer', '05', '5')
        && EvoElementProperties::sameValue('integer', ' 5 ', 5) && !EvoElementProperties::sameValue('integer', '6', '5')
        && !EvoElementProperties::sameValue('integer', 'a', '5'));
    expect($violations, 'same-list-multi', EvoElementProperties::sameValue('list-multi', ['b', 'a', '10'], ['10', 'a', 'b'])
        && !EvoElementProperties::sameValue('list-multi', ['a'], ['a', 'b']));
    selfCheckFormRoundTrip($violations);
    // 定義の行を消す（DB の definitions）。定義ごと値も消える
    $stored = EvoElementProperties::encode(['k' => 'v', 'j' => 'w'], ['k' => ['label' => 'K', 'default' => 'x'], 'j' => ['label' => 'J']]);
    $info = EvoElementProperties::inspect(['properties' => $stored, 'manifest_path' => '']);
    // 保存の処理（EvoElementPropertiesForm::fromPost()）は、消す行を定義から外して渡し、値は prop_remove で消す
    $kept = array_diff_key($info['definitions'], ['k' => 1]);
    $form = EvoElementProperties::valuesFromForm($kept, $info['values'], ['k' => 'v', 'j' => 'w'], ['k' => '1']);
    expect($violations, 'definition-removed', $form['values'] === ['j' => 'w'], json_encode($form));
    expect($violations, 'inspect-definitions-state', $info['state'] === 'definitions' && $info['unknown'] === []);
    $info = EvoElementProperties::inspect(['properties' => EvoElementProperties::encode(['k' => 'v'], null), 'manifest_path' => '']);
    expect($violations, 'inspect-values-only-is-none', $info['state'] === 'none' && array_keys($info['unknown']) === ['k']);
}

/**
 * 画面の入力欄（EvoElementPropertiesForm::control()）の HTML を出し、ブラウザが送る値を取り出して valuesFromForm() に通す。
 * 触らずに保存して、設定値が変わらないこと（今の値が選択肢に無い list・改行を含む string など）を確かめる
 */
function selfCheckFormRoundTrip(array &$violations): void
{
    $control = new ReflectionMethod('EvoElementPropertiesForm', 'control');
    if (PHP_VERSION_ID < 80100) {
        $control->setAccessible(true);
    }
    $cases = [
        'list-no-default-not-listed' => [['label' => 'L', 'type' => 'list', 'options' => ['p', 'q']], 'z', true],
        'list-no-default-unset' => [['label' => 'L', 'type' => 'list', 'options' => ['p', 'q']], null, false],
        'list-default-not-listed' => [['label' => 'L', 'type' => 'list', 'options' => ['p', 'q'], 'default' => 'p'], 'gone', true],
        'list-default-empty-value' => [['label' => 'L', 'type' => 'list', 'options' => ['p', 'q'], 'default' => 'p'], '', true],
        'radio-no-default-unset' => [['label' => 'R', 'type' => 'list', 'options' => ['true', 'false']], null, false],
        'radio-no-default-value' => [['label' => 'R', 'type' => 'list', 'options' => ['true', 'false']], 'false', true],
        'radio-no-default-not-listed' => [['label' => 'R', 'type' => 'list', 'options' => ['true', 'false']], 'maybe', true],
        'radio-default-empty-value' => [['label' => 'R', 'type' => 'list', 'options' => ['a', 'b', 'c'], 'default' => 'a'], '', true],
        'radio-default-same' => [['label' => 'R', 'type' => 'list', 'options' => ['a', 'b', 'c'], 'default' => 'a'], null, false],
        'select-four-options' => [['label' => 'S4', 'type' => 'list', 'options' => ['a', 'b', 'c', 'd']], 'c', true],
        'list-multi-not-listed' => [['label' => 'M', 'type' => 'list-multi', 'options' => ['a', 'b'], 'default' => ['a']], ['b', 'gone'], true],
        'string-newline' => [['label' => 'S', 'type' => 'string'], "a\nb", true],
        'string-plain' => [['label' => 'S', 'type' => 'string', 'default' => 'x'], 'y', true],
        'textarea-leading-newline' => [['label' => 'T', 'type' => 'textarea'], "\nabc", true],
        'integer-zero-padded' => [['label' => 'I', 'type' => 'integer'], '05', true],
    ];
    foreach ($cases as $label => [$definition, $current, $has]) {
        $default = array_key_exists('default', $definition) ? $definition['default'] : null;
        $html = $control->invoke(null, 'p', $definition, $current ?? $default, $default, 'prop-value-1', false);
        $dom = new DOMDocument();
        @$dom->loadHTML('<?xml encoding="UTF-8"><body>' . $html . '</body>');
        $posted = [];
        $xpath = new DOMXPath($dom);
        foreach ($xpath->query('//select|//textarea|//input[@name]') as $el) {
            $name = $el->getAttribute('name');
            $multi = substr($name, -2) === '[]';
            $key = $multi ? substr($name, 11, -3) : substr($name, 11, -1);
            if ($el->nodeName === 'select') {
                $value = '';
                $first = true;
                foreach ($el->getElementsByTagName('option') as $option) {
                    if ($first || $option->hasAttribute('selected')) {
                        $value = $option->getAttribute('value');
                    }
                    $first = false;
                    if ($option->hasAttribute('selected')) {
                        break;
                    }
                }
                $posted[$key] = $value;
            } elseif ($el->nodeName === 'textarea') {
                $text = $el->textContent;
                // ブラウザは、開始タグの直後の改行を 1 つ読み飛ばす
                $posted[$key] = $text !== '' && $text[0] === "\n" ? substr($text, 1) : $text;
            } elseif ($el->getAttribute('type') === 'radio') {
                if ($el->hasAttribute('checked')) {
                    $posted[$key] = $el->getAttribute('value');
                }
            } elseif ($el->getAttribute('type') === 'checkbox') {
                if ($el->hasAttribute('checked')) {
                    $posted[$key][] = $el->getAttribute('value');
                }
            } elseif ($multi) {
                $posted[$key][] = $el->getAttribute('value');
            } else {
                $posted[$key] = $el->getAttribute('value');
            }
        }
        // 保存の処理（EvoElementPropertiesForm::cleanPosted()）と同じく、list-multi の空の項目を除く
        foreach ($posted as $key => $value) {
            if (is_array($value)) {
                $posted[$key] = array_values(array_filter($value, static function ($item) {
                    return $item !== '';
                }));
            }
        }
        $form = EvoElementProperties::valuesFromForm(['p' => $definition], $has ? ['p' => $current] : [], $posted, []);
        expect(
            $violations,
            "roundtrip-{$label}",
            $form['errors'] === [] && $form['values'] === ($has ? ['p' => $current] : []),
            json_encode([$posted, $form], JSON_UNESCAPED_UNICODE)
        );
    }
}

function selfCheckDocblock(array &$violations): void
{
    $source = <<<'TPL'
//<?php
/**
 * Sample
 *
 * 説明の行
 * 使い方の説明（説明にはしない）
 *
 * @category 	snippet
 * @version 	2.1.4r2
 * @license 	GPL
 * @internal	@properties &a=A;text;x &b=B;list;p,q;p
 * @internal	@modx_category Content
 * @internal    @installset base, sample
 * @internal    @guid
 * @internal    @events OnA
 * @author  	yamamoto https://kyms.jp
 * @link        http://example.com/
 */
return 1;
TPL;
    $data = EvoLegacyDocblock::parseSource($source);
    expect($violations, 'docblock-parse', is_array($data)
        && $data['elementName'] === 'Sample' && $data['name'] === 'local/Sample' && $data['type'] === 'snippet'
        && $data['description'] === '説明の行' && $data['version'] === '2.1.4+r2' && $data['category'] === 'Content'
        && $data['installSet'] === ['base', 'sample'] && !isset($data['events']) && !isset($data['guid'])
        && $data['authors'] === [['name' => 'yamamoto', 'homepage' => 'https://kyms.jp']]
        && $data['homepage'] === 'http://example.com/' && $data['properties']['b']['default'] === 'p');
    try {
        EvoElementManifest::fromArray($data);
    } catch (EvoElementManifestException $e) {
        expect($violations, 'docblock-valid', false, $e->getMessage());
    }
    $noCategory = "/**\n * Plugin\n *\n * dd\n *\n * @version 1.2b\n * @internal @events OnA,OnB\n * @internal @properties &a=A;int;x\n */";
    $notes = null;
    $data = EvoLegacyDocblock::parseSource($noCategory, 'plugin', $notes);
    expect($violations, 'docblock-given-type', $data['type'] === 'plugin' && $data['events'] === ['OnA', 'OnB']
        && $data['properties']['a']['type'] === 'string' && !isset($data['version']), json_encode($data));
    expect($violations, 'docblock-notes', $notes === [
        ['name' => 'Plugin', 'kind' => 'legacy_version', 'type' => null, 'value' => '1.2b'],
        ['name' => 'a', 'kind' => 'int_not_integer', 'type' => 'int', 'value' => null],
    ], json_encode($notes));
    expect($violations, 'docblock-unknown-type', throwsInvalidArgument(static function () use ($source) {
        EvoLegacyDocblock::parseSource($source, 'tv');
    }));
    expect($violations, 'docblock-type-wins', EvoLegacyDocblock::parseSource($source, 'plugin')['type'] === 'plugin');
    expect($violations, 'docblock-none', EvoLegacyDocblock::parseSource("<?php\nreturn 1;") === null);
    $chunk = EvoLegacyDocblock::parseSource("/**\n * Chunk\n *\n * dd\n *\n * @category chunk\n */");
    expect($violations, 'docblock-chunk-upgrade', $chunk['upgrade'] === true);

    // プラグインの @disabled は manifest.json に項目が無く、notes の legacy_disabled で渡す（旧い雛形の経路で今どおり効く）
    $notes = null;
    $data = EvoLegacyDocblock::parseSource("/**\n * Off\n *\n * dd\n *\n * @internal @disabled 1\n * @internal @events OnA\n */", 'plugin', $notes);
    expect($violations, 'docblock-disabled', is_array($data) && !isset($data['disabled']) && $notes === [
        ['name' => 'Off', 'kind' => 'legacy_disabled', 'type' => null, 'value' => '1'],
    ], json_encode([$data, $notes]));
    $notes = null;
    EvoLegacyDocblock::parseSource("/**\n * Off\n *\n * dd\n *\n * @internal @disabled 1\n */", 'snippet', $notes);
    expect($violations, 'docblock-disabled-plugin-only', $notes === [], json_encode($notes));

    // 旧形式から移したプロパティの名前は、名前の形に合わなくても捨てない（fromArray の第 3 引数）
    $oddNames = "/**\n * Odd\n *\n * dd\n *\n * @internal @properties &1st=First;text;a &my param=Param;text;b &日本語=Name;text;c\n */";
    $data = EvoLegacyDocblock::parseSource($oddNames, 'snippet');
    expect($violations, 'docblock-odd-names-read', is_array($data) && array_keys($data['properties']) === ['1st', 'my param', '日本語'], json_encode($data));
    expect($violations, 'docblock-odd-names-strict', failsAt($data, '/properties'));
    try {
        $manifest = EvoElementManifest::fromArray($data, '', true);
        expect(
            $violations,
            'docblock-odd-names-legacy',
            array_keys($manifest->properties()) === ['1st', 'my param', '日本語']
        );
    } catch (EvoElementManifestException $e) {
        expect($violations, 'docblock-odd-names-legacy', false, $e->getMessage());
    }

    // DB の properties 列の JSON は、書いて読み直すと同じになる（空は空文字）
    $definitions = EvoElementProperties::fromLegacy('&a=A;text;x &b=B;int; &c=C;list;p,q;q &d=D;list-multi;u,v,w;u,w &e=E;textarea; &f=F%3DG;text;1%3D2%261', null)['definitions'];
    $stored = EvoElementProperties::encode(['z' => '', 'n' => 0], $definitions);
    $decoded = EvoElementProperties::decode($stored);
    expect($violations, 'properties-json-roundtrip', $decoded['values'] === ['z' => '', 'n' => 0] && $decoded['definitions'] === array_map(['EvoElementManifest', 'normalizeProperty'], $definitions) && !$decoded['legacy'], $stored);
    expect($violations, 'properties-json-empty', EvoElementProperties::encode([], null) === '' && EvoElementProperties::decode('')['values'] === []);

    // 旧形式の空の値: 既定値のあるプロパティは空のまま残し、既定値が無い・空のものは未設定にする
    $manifestDefs = ['p' => ['type' => 'string', 'default' => 'abc'], 'q' => ['type' => 'string', 'default' => ''], 'r' => ['type' => 'string']];
    $legacyEmpty = EvoElementProperties::fromLegacy('&p=P;text; &q=Q;text; &r=R;text; &s=S;text;x', $manifestDefs);
    expect($violations, 'legacy-empty-with-default', $legacyEmpty['values'] === ['p' => '', 's' => 'x'], json_encode($legacyEmpty['values']));
    expect($violations, 'legacy-empty-runtime', EvoElementProperties::effective($manifestDefs, $legacyEmpty['values'])['p'] === '');

    // 入れ直し: 旧い雛形の設定値は、新しい定義の既定値と違うものだけ残す。空にしていたものは空のまま残す
    $oldStored = EvoElementProperties::encode(['b' => 'changed', 'c' => ''], EvoElementProperties::fromLegacy('&a=A;text;x &b=B;text;y &c=C;text;z &d=D;text;w', null)['definitions']);
    $newDefs = EvoElementProperties::fromLegacy('&a=A;text;x &b=B;text;y2 &c=C;text;z &d=D;text;', null)['definitions'];
    $carried = EvoElementProperties::carryOverValues($oldStored, $newDefs);
    expect($violations, 'carry-over-json', $carried === ['b' => 'changed', 'c' => '', 'd' => 'w'], json_encode($carried));
    expect($violations, 'carry-over-values-only', EvoElementProperties::carryOverValues(EvoElementProperties::encode(['a' => '1'], null), $newDefs) === ['a' => '1']);
    expect($violations, 'carry-over-legacy-string', EvoElementProperties::carryOverValues('&a=A;text;x &b=B;text;', $newDefs) === ['b' => '']);

    // 明示の空文字は、default の無い新しい定義でも残す（未設定は渡さない、空文字は渡す）
    $oldStored = EvoElementProperties::encode(['x' => ''], ['x' => ['label' => 'X', 'default' => 'a'], 'y' => ['label' => 'Y']]);
    $carried = EvoElementProperties::carryOverValues($oldStored, ['x' => ['label' => 'X'], 'y' => ['label' => 'Y']]);
    expect($violations, 'carry-over-empty-without-default', $carried === ['x' => ''], json_encode($carried));

    // 説明文の先頭の版（version の列ができる前の書き方）を、版と説明に分ける
    $split = EvoElementManifest::splitDescriptionVersion('<strong>2.1.4r2</strong> 説明');
    expect($violations, 'description-version-split', $split === ['version' => '2.1.4+r2', 'description' => '説明'], json_encode($split));
    $split = EvoElementManifest::splitDescriptionVersion('<strong>1.5.0.1</strong>説明');
    expect($violations, 'description-version-unfixable', $split === ['version' => '1.5.0.1', 'description' => '説明'], json_encode($split));
    $split = EvoElementManifest::splitDescriptionVersion('<strong>注意</strong> 説明');
    expect($violations, 'description-version-none', $split === ['version' => '', 'description' => '<strong>注意</strong> 説明'], json_encode($split));
}

$manifestFiles = [];
foreach (['/assets/*/*/manifest.json', '/assets/*/*/install/*/manifest.json'] as $pattern) {
    foreach (glob($root . $pattern) ?: [] as $file) {
        $manifestFiles[] = $file;
    }
}
$manifestFiles = array_values(array_unique($manifestFiles));
sort($manifestFiles);

$directories = [];
foreach (EvoElementTypes::all() as $type => $definition) {
    $directories[$definition['manifest']['dir']] = $type;
}

$identifiers = [];
$elementNames = [];
foreach ($manifestFiles as $file) {
    $relative = substr($file, strlen($root) + 1);
    try {
        $manifest = EvoElementManifest::fromFile($relative);
    } catch (EvoElementManifestException $e) {
        $violations[] = "{$relative}  invalid  " . $e->getMessage();
        continue;
    }

    $parts = explode('/', $relative);
    $isInitial = count($parts) === 6;
    $expectedType = $directories[$parts[1]] ?? null;
    if ($isInitial) {
        $error = EvoElementInstaller::initialError($manifest);
        if ($error !== '') {
            $violations[] = "{$relative}  initial  {$error}";
        }
    } elseif ($expectedType !== $manifest->type()) {
        $violations[] = "{$relative}  type-mismatch  type は " . $manifest->type() . ' だが、置き場所は ' . ($expectedType ?? '(種類の無いディレクトリ)') . ' の場所';
    }
    $identifier = $manifest->identifier();
    if (isset($identifiers[$identifier])) {
        $violations[] = "{$relative}  duplicate-name  {$identifier} は {$identifiers[$identifier]} と重なっています";
    }
    $identifiers[$identifier] = $relative;

    $key = $manifest->type() . ':' . $manifest->elementName();
    if (isset($elementNames[$key])) {
        $violations[] = "{$relative}  duplicate-element  {$key} は {$elementNames[$key]} と重なっています";
    }
    $elementNames[$key] = $relative;
}

try {
    selfCheck($violations);
} catch (Throwable $e) {
    fwrite(STDERR, '自己確認が例外で止まりました: ' . get_class($e) . ': ' . $e->getMessage() . "\n");
    exit(2);
}

if ($violations) {
    foreach ($violations as $violation) {
        echo $violation, "\n";
    }
    echo count($manifestFiles), " manifests scanned\n";
    echo count($violations), " violations\n";
    exit(1);
}

echo count($manifestFiles), " manifests scanned, self-check ok\n";
exit(0);
