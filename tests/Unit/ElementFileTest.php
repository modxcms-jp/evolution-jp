<?php

use PHPUnit\Framework\TestCase;

require_once dirname(__DIR__, 2) . '/manager/includes/element_file.class.inc.php';

/**
 * サイトの要素の「ファイルにも保存する」のうち、DB を使わない所（ファイルの形・比べ方・置き換え）。
 * 4 つの操作は smoke で確かめる
 */
final class ElementFileTest extends TestCase
{
    private const TYPES = ['snippet', 'plugin', 'module', 'chunk', 'template'];

    /** @var string */
    private $base;

    protected function setUp(): void
    {
        $this->base = sys_get_temp_dir() . '/element-file-' . bin2hex(random_bytes(6));
        mkdir($this->base . '/assets', 0755, true);
        $GLOBALS['_lang'] = [
            'element_file_missing' => '%s missing',
            'element_file_unreadable' => '%s unreadable',
        ];
    }

    protected function tearDown(): void
    {
        $this->remove($this->base);
        unset($GLOBALS['_lang']);
    }

    private function remove(string $path): void
    {
        if (is_link($path) || is_file($path)) {
            unlink($path);
            return;
        }
        if (!is_dir($path)) {
            return;
        }
        chmod($path, 0755);
        foreach (array_diff(scandir($path), ['.', '..']) as $name) {
            $this->remove("{$path}/{$name}");
        }
        rmdir($path);
    }

    public function bodies(): array
    {
        return [
            'plain' => ["\$a = 1;\nreturn \$a;"],
            'empty' => [''],
            'crlf' => ["\$a = 1;\r\nreturn \$a;\r\n"],
            'closing tag' => ['echo 1; ?>'],
            'closing tag and newline' => ["echo 1; ?>\n"],
            'leading blank lines' => ["\n\nreturn 1;"],
            'leading CR' => ["\rreturn 1;"],
            'open tag' => ["<?php\nreturn 1;"],
            'namespace' => ["namespace Foo;\necho 1;"],
            'xml in html' => ["<?xml version=\"1.0\"?>\n<p><?php echo 1 ?></p>"],
            'guard lines' => [EvoElementFile::PHP_GUARD . EvoGuardedFile::GUARD . 'x'],
            'BOM in the body' => ["\xEF\xBB\xBF<p></p>"],
        ];
    }

    /** @dataProvider bodies */
    public function testDecodeReturnsTheEncodedBodyExceptForNewlines(string $body): void
    {
        $expected = str_replace(["\r\n", "\r"], "\n", $body);
        foreach (self::TYPES as $type) {
            $this->assertSame($expected, EvoElementFile::decode($type, EvoElementFile::encode($type, $body)), $type);
        }
    }

    public function testBomBeforeTheGuardLineIsRemoved(): void
    {
        foreach (self::TYPES as $type) {
            $this->assertSame('return 1;', EvoElementFile::decode($type, "\xEF\xBB\xBF" . EvoElementFile::encode($type, 'return 1;')));
        }
    }

    public function testTheFirstLineIsTheGuard(): void
    {
        $this->assertSame(
            "<?php defined('MODX_BASE_PATH') || exit;\nreturn 1;",
            EvoElementFile::encode('snippet', 'return 1;')
        );
        $this->assertSame("<?php __halt_compiler(); ?>\n<p></p>", EvoElementFile::encode('chunk', '<p></p>'));
    }

    public function testGuardLineConvertedToCrlfIsRemoved(): void
    {
        $this->assertSame(
            "a();\r\nb();",
            EvoElementFile::decode('plugin', "<?php defined('MODX_BASE_PATH') || exit;\r\na();\r\nb();")
        );
        $this->assertSame("<p>\r\n", EvoElementFile::decode('template', "<?php __halt_compiler(); ?>\r\n<p>\r\n"));
    }

    public function testGuardLineWithoutNewlineIsRemoved(): void
    {
        $this->assertSame('', EvoElementFile::decode('module', rtrim(EvoElementFile::PHP_GUARD)));
        $this->assertSame('', EvoElementFile::decode('chunk', rtrim(EvoGuardedFile::GUARD)));
    }

    public function testFileWithoutGuardLineIsRead(): void
    {
        $this->assertSame('return 1;', EvoElementFile::decode('snippet', "<?php\nreturn 1;"));
        $this->assertSame('return 1;', EvoElementFile::decode('snippet', 'return 1;'));
        $this->assertSame("<p></p>\n", EvoElementFile::decode('chunk', "<p></p>\n"));
    }

    public function testHtmlKeepsAnythingButTheExactGuardLine(): void
    {
        foreach ([
            "<?php\necho 1;",
            "<?php __halt_compiler(); ?> <p></p>",
            "\n" . EvoGuardedFile::GUARD,
            EvoElementFile::PHP_GUARD,
        ] as $source) {
            $this->assertSame($source, EvoElementFile::decode('chunk', $source));
        }
    }

    public function testBodyOfTheManifestDropsTheGuardLine(): void
    {
        foreach (['snippet' => 'return 1;', 'chunk' => "<?php echo 1 ?>\n<p></p>"] as $type => $body) {
            $directory = "{$this->base}/assets/elements/{$type}/a";
            mkdir($directory, 0755, true);
            file_put_contents("{$directory}/{$type}.php", EvoElementFile::encode($type, $body));
            file_put_contents("{$directory}/manifest.json", json_encode([
                'schemaVersion' => 1, 'name' => 'local/a', 'type' => $type, 'elementName' => 'a', 'file' => "{$type}.php",
            ]));
            $manifest = EvoElementManifest::fromFile("assets/elements/{$type}/a/manifest.json", $this->base);
            $this->assertSame($body, $manifest->body());
        }
    }

    public function testReplaceFileKeepsThePermissions(): void
    {
        $relative = 'assets/elements/chunk/a/chunk.php';
        EvoElementManifestWriter::replaceFile($relative, 'before', $this->base);
        chmod("{$this->base}/{$relative}", 0664);

        EvoElementManifestWriter::replaceFile($relative, 'after', $this->base);

        clearstatcache();
        $this->assertSame(0664, fileperms("{$this->base}/{$relative}") & 0777);
        $this->assertSame('after', file_get_contents("{$this->base}/{$relative}"));
        $this->assertSame(['.', '..', 'chunk.php'], scandir("{$this->base}/assets/elements/chunk/a"));
    }

    public function testReplaceFileDoesNotReplaceAReadOnlyFile(): void
    {
        $relative = 'assets/elements/chunk/a/chunk.php';
        EvoElementManifestWriter::replaceFile($relative, 'before', $this->base);
        chmod("{$this->base}/{$relative}", 0444);
        if (is_writable("{$this->base}/{$relative}")) {
            $this->markTestSkipped('パーミッションで書き込みを止められない利用者（root）');
        }

        $this->assertRefused('not_writable', $relative);
        $this->assertSame('before', file_get_contents("{$this->base}/{$relative}"));
    }

    public function testReplaceFileDoesNotWriteThroughALinkOutOfTheDirectory(): void
    {
        $directory = "{$this->base}/assets/elements/chunk/a";
        mkdir($directory, 0755, true);
        file_put_contents("{$this->base}/assets/other.php", 'other');
        symlink("{$this->base}/assets/other.php", "{$directory}/chunk.php");

        $this->assertRefused('outside_assets', 'assets/elements/chunk/a/chunk.php');
        $this->assertSame('other', file_get_contents("{$this->base}/assets/other.php"));
    }

    public function testReplaceFileDoesNotFollowALinkOutOfAssets(): void
    {
        mkdir("{$this->base}/outside");
        symlink("{$this->base}/outside", "{$this->base}/assets/elements");

        $this->assertRefused('outside_assets', 'assets/elements/chunk/a/chunk.php');
        $this->assertSame(['.', '..'], scandir("{$this->base}/outside"));
    }

    public function testReplaceFileReportsAnUnwritableDirectory(): void
    {
        mkdir("{$this->base}/assets/elements/chunk/a", 0755, true);
        chmod("{$this->base}/assets/elements/chunk/a", 0555);
        if (is_writable("{$this->base}/assets/elements/chunk/a")) {
            $this->markTestSkipped('パーミッションで書き込みを止められない利用者（root）');
        }

        $this->assertRefused('not_writable', 'assets/elements/chunk/a/chunk.php');
    }

    private function assertRefused(string $key, string $relative): void
    {
        try {
            EvoElementManifestWriter::replaceFile($relative, 'new', $this->base);
            $this->fail('書けてしまった');
        } catch (EvoElementManifestWriteException $e) {
            $this->assertSame($key, $e->key());
        }
    }

    public function testOnlyManifestsUnderElementsAreSiteElements(): void
    {
        $this->assertTrue(EvoElementFile::isMirrored(['manifest_path' => 'assets/elements/chunk/a/manifest.json']));
        foreach (['', null, 'assets/chunks/a/manifest.json', 'assets/elements-x/a/manifest.json', 'assets/elements/../a/manifest.json'] as $path) {
            $this->assertFalse(EvoElementFile::isMirrored(['manifest_path' => $path]), (string) $path);
        }
    }

    /** サイトの要素は、manifest.json の有無と中身にかかわらず、DB の定義と設定値で動く */
    public function testSiteElementRunsOnTheDefinitionsInTheDatabase(): void
    {
        $row = [
            'manifest_path' => 'assets/elements/snippet/a/manifest.json',
            'properties' => EvoElementProperties::encode(
                ['tpl' => 'site'],
                ['tpl' => ['label' => 'T', 'type' => 'string'], 'depth' => ['label' => 'D', 'type' => 'integer', 'default' => 2]]
            ),
        ];
        $expected = ['depth' => '2', 'tpl' => 'site'];

        $this->assertSame($expected, EvoElementProperties::runtimeValues($row, $this->base));
        $this->writeElement('snippet', ['properties' => ['other' => ['label' => 'O', 'default' => 'x']]], '');
        $this->assertSame($expected, EvoElementProperties::runtimeValues($row, $this->base));
        $this->assertSame('definitions', EvoElementProperties::inspect($row, $this->base)['state']);
    }

    /** manifest.json の定義の全部のキーが、DB の definitions を通っても変わらない */
    public function testDefinitionsSurviveTheDatabaseColumn(): void
    {
        $data = [
            'schemaVersion' => 1, 'name' => 'local/a', 'type' => 'snippet', 'elementName' => 'a', 'file' => 'snippet.php',
            'properties' => [
                'tpl' => ['label' => 'T', 'description' => "one\ntwo", 'type' => 'string', 'placeholder' => 'none', 'group' => 'G', 'required' => true],
                'body' => ['label' => 'B', 'type' => 'textarea', 'default' => ''],
                'depth' => ['label' => 'D', 'type' => 'integer', 'default' => 2],
                'mode' => ['label' => 'M', 'type' => 'list', 'options' => ['a', 'b'], 'default' => 'a'],
                'tags' => ['label' => 'S', 'type' => 'list-multi', 'options' => ['x', 'y'], 'default' => []],
            ],
        ];
        $manifest = EvoElementManifest::fromArray($data, 'assets/elements/snippet/a/manifest.json');
        $stored = EvoElementProperties::encode([], $manifest->properties());

        $composed = EvoElementManifestWriter::compose(
            'snippet',
            1,
            ['name' => 'a'],
            EvoElementProperties::decode($stored)['definitions']
        );

        $this->assertSame($data['properties'], $composed['properties']);
    }

    public function testComposeWritesOnlyHeaderAndExchangeKeys(): void
    {
        $row = [
            'name' => 'a', 'templatename' => 'a', 'version' => '1.0', 'description' => 'd', 'guid' => 'g', 'enable_sharedparams' => 1,
            'caption' => 'c', 'type' => 'text', 'elements' => 'e', 'default_text' => 'x', 'display' => 'w', 'display_params' => 'p',
        ];
        $definitions = ['p' => ['label' => 'P']];
        $related = ['category' => 'C', 'events' => ['OnWebPageInit'], 'templates' => ['T']];
        $allowed = array_merge(EvoElementManifestWriter::HEADER_KEYS, EvoElementManifestWriter::EXCHANGE_KEYS);
        foreach (['snippet', 'plugin', 'module', 'chunk', 'template', 'tmplvar'] as $type) {
            $keys = array_keys(EvoElementManifestWriter::compose($type, 1, $row, $definitions, $related));
            $this->assertSame([], array_diff($keys, $allowed), $type);
        }
    }

    public function testMergeKeepsTheOrderAndTheKeysOfTheFile(): void
    {
        $existing = [
            '$schema' => 's', 'license' => 'MIT', 'description' => 'old', 'name' => 'vendor/a', 'category' => 'gone',
            'requires' => ['php' => '>=7.4'], 'elementName' => 'old', 'type' => 'chunk',
        ];
        $composed = ['schemaVersion' => 1, 'name' => 'local/a', 'type' => 'chunk', 'elementName' => 'a', 'file' => 'chunk.php', 'description' => 'new'];

        $this->assertSame([
            '$schema' => 's', 'license' => 'MIT', 'description' => 'new', 'name' => 'vendor/a',
            'requires' => ['php' => '>=7.4'], 'elementName' => 'a', 'type' => 'chunk', 'schemaVersion' => 1, 'file' => 'chunk.php',
        ], EvoElementManifestWriter::merge($existing, $composed));
    }

    /**
     * @param array<string, mixed> $extra manifest.json に足すキー
     */
    private function writeElement(string $type, array $extra, ?string $body): string
    {
        $directory = "{$this->base}/assets/elements/{$type}/a";
        if (!is_dir($directory)) {
            mkdir($directory, 0755, true);
        }
        file_put_contents("{$directory}/manifest.json", json_encode($extra + [
            'schemaVersion' => 1, 'name' => 'local/a', 'type' => $type, 'elementName' => 'a', 'file' => "{$type}.php",
        ]));
        if ($body !== null) {
            file_put_contents("{$directory}/{$type}.php", $body);
        }
        return "assets/elements/{$type}/a/manifest.json";
    }

    private function differencesOfChunk(array $row = []): array
    {
        return EvoElementFile::differences('chunk', $row + [
            'id' => 1, 'name' => 'a', 'category' => 0, 'description' => 'd', 'version' => '', 'snippet' => "<p>\r\n</p>",
            'manifest_path' => 'assets/elements/chunk/a/manifest.json',
        ], $this->base);
    }

    public function testSameContentIgnoresTheKindOfNewline(): void
    {
        $this->writeElement('chunk', ['description' => 'd'], EvoElementFile::encode('chunk', "<p>\n</p>"));
        $this->assertSame([], $this->differencesOfChunk());

        $this->writeElement('chunk', ['description' => 'd'], str_replace("\n", "\r\n", EvoElementFile::encode('chunk', "<p>\n</p>")));
        $this->assertSame([], $this->differencesOfChunk());
    }

    public function testDifferencesNameTheBodyFileAndTheKeys(): void
    {
        $this->writeElement('chunk', ['category' => 'C'], EvoElementFile::encode('chunk', '<p></p>'));
        $this->assertSame(['chunk.php', 'description', 'category'], $this->differencesOfChunk());
    }

    public function testBodyFileWithoutTheGuardLineOrWithBomDiffers(): void
    {
        foreach (["<p>\n</p>", "\xEF\xBB\xBF" . EvoElementFile::encode('chunk', "<p>\n</p>")] as $contents) {
            $this->writeElement('chunk', ['description' => 'd'], $contents);
            $this->assertSame(['chunk.php'], $this->differencesOfChunk());
        }
    }

    public function testMissingAndUnreadableFilesAreDifferences(): void
    {
        $this->assertSame(['manifest.json missing'], $this->differencesOfChunk());

        $this->writeElement('chunk', ['description' => 'd'], null);
        $this->assertSame(['chunk.php missing'], $this->differencesOfChunk());

        file_put_contents("{$this->base}/assets/other.php", EvoElementFile::encode('chunk', "<p>\n</p>"));
        symlink("{$this->base}/assets/other.php", "{$this->base}/assets/elements/chunk/a/chunk.php");
        $this->assertSame(['chunk.php unreadable'], $this->differencesOfChunk());

        file_put_contents("{$this->base}/assets/elements/chunk/a/manifest.json", '{');
        $this->assertSame(['manifest.json unreadable'], $this->differencesOfChunk());
    }

    public function testManifestOfAnotherTypeDiffers(): void
    {
        $this->writeElement('chunk', ['type' => 'template', 'file' => 'chunk.php'], EvoElementFile::encode('chunk', ''));
        $this->assertSame(['type'], $this->differencesOfChunk());
    }
}
