<?php

use PHPUnit\Framework\TestCase;

require_once dirname(__DIR__, 2) . '/manager/includes/element_file.class.inc.php';

/**
 * 要素の本体のファイル（EvoElementFile）。DB を使う sync() はここでは確かめない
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
    }

    protected function tearDown(): void
    {
        $this->remove($this->base);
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
            'xml in html' => ["<?xml version=\"1.0\"?>\n<p><?php echo 1 ?></p>"],
            'guard lines' => [EvoElementFile::PHP_GUARD . EvoGuardedFile::GUARD . 'x'],
            'BOM' => ["\xEF\xBB\xBF<p></p>"],
        ];
    }

    /** @dataProvider bodies */
    public function testDecodeReturnsTheEncodedBodyByteForByte(string $body): void
    {
        foreach (self::TYPES as $type) {
            $this->assertSame($body, EvoElementFile::decode($type, EvoElementFile::encode($type, $body)), $type);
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

    public function accepted(): array
    {
        return [
            'statements' => ["echo 'ok';"],
            'in a string and comments' => ["\$a = 'namespace Foo;'; // namespace Bar;\n/* declare(strict_types=1); */ echo 'ok';"],
            'constant named namespace' => ["interface ElementFileProbe2 { const NAMESPACE = 1; }\necho (ElementFileProbe2::NAMESPACE and 1) ? 'ok' : '';"],
            'relative name' => ["echo namespace\\strlen('a') ? 'ok' : '';"],
            'method and constant names' => [
                "class ElementFileProbe { const NAMESPACE = 'ok'; static function namespace() { return self::NAMESPACE; } "
                . "static function declare(\$strict_types) {} }\necho ElementFileProbe::namespace();",
            ],
            'ticks' => ["declare(ticks=1);\necho 'ok';"],
            'ticks block' => ["declare(ticks=1) { echo 'ok'; }"],
            'use' => ["use ArrayObject as Probe;\necho get_class(new Probe) ? 'ok' : '';"],
            'closing tag first' => ['?>ok'],
            'closing tag last' => ["echo 'ok'; ?>"],
        ];
    }

    public function refused(): array
    {
        return [
            'namespace' => ["namespace Foo;\necho 'ok';", 'namespace'],
            'qualified namespace' => ["/* c */\nnamespace Foo\\Bar;\necho 'ok';", 'namespace'],
            'braced namespace' => ["namespace Foo { echo 'ok'; }", 'namespace'],
            'global namespace' => ["NAMESPACE /* c */ { echo 'ok'; }", 'namespace'],
            'reserved word namespace' => ["namespace Default;\necho 'ok';", 'namespace'],
            'namespace after HTML' => ['?><p><?php namespace Foo;', 'namespace'],
            'strict types' => ["declare(strict_types=1);\necho 'ok';", 'declare'],
            'strict types off' => ["declare(strict_types=0);\necho 'ok';", 'declare'],
            'upper case' => ["DECLARE (STRICT_TYPES=1);\necho 'ok';", 'declare'],
            'second directive' => ["declare(ticks=1, strict_types=1);\necho 'ok';", 'declare'],
            'encoding' => ["declare(encoding='UTF-8');\necho 'ok';", 'declare'],
            'open tag' => ["<?php\necho 'ok';", 'open_tag'],
            'open tag after blank lines' => ["\n <?php echo 'ok';", 'open_tag'],
            'short echo tag' => ["<?= 'ok';", 'open_tag'],
        ];
    }

    /** @dataProvider accepted */
    public function testAcceptedBodyRunsAfterTheGuardLine(string $body): void
    {
        foreach (['snippet', 'plugin', 'module'] as $type) {
            $this->assertNull(EvoElementFile::refusal($type, $body), $type);
        }
        $this->assertSame('ok', $this->run_(EvoElementFile::encode('snippet', $body), true));
        // URL で直接開いたときは、本体を実行しない
        $this->assertSame('', $this->run_(EvoElementFile::encode('snippet', $body), false));
    }

    /** @dataProvider refused */
    public function testRefusedBodyFailsAfterTheGuardLine(string $body, string $reason): void
    {
        $this->assertSame($reason, EvoElementFile::refusal('snippet', $body));
        // 定数を定義せずに実行する。定義済みだと、PHP 7.4 は OPcache が無いとき守りの行を消してから組み立て、
        // namespace が通るため（OPcache がある場合と PHP 8 では通らない）
        $this->assertMatchesRegularExpression('/(Fatal|Parse) error/', $this->run_(EvoElementFile::encode('snippet', $body), false));
    }

    public function testHtmlBodyIsNeverRefused(): void
    {
        foreach (["<?php namespace Foo;", "declare(strict_types=1);", '<?xml ?>'] as $body) {
            $this->assertNull(EvoElementFile::refusal('chunk', $body));
            $this->assertNull(EvoElementFile::refusal('template', $body));
        }
    }

    /** 要素と同じように include する（$include が偽なら、URL で開くのと同じく直接実行する） */
    private function run_(string $source, bool $include): string
    {
        $file = "{$this->base}/probe.php";
        file_put_contents($file, $source);
        $args = $include
            ? ['-r', "define('MODX_BASE_PATH', '/'); include " . var_export($file, true) . ';']
            : [$file];
        $command = implode(' ', array_map('escapeshellarg', array_merge([PHP_BINARY, '-d', 'display_errors=1'], $args)));
        return trim((string) shell_exec("{$command} 2>&1"));
    }

    public function testWriteReplacesTheFileAndReturnsItsHash(): void
    {
        $relative = 'assets/elements/chunk/a/chunk.php';
        EvoElementFile::write($relative, 'chunk', 'old', $this->base);
        $hash = EvoElementFile::write($relative, 'chunk', "<p>\r\n", $this->base);

        $this->assertSame(EvoElementFile::encode('chunk', "<p>\r\n"), file_get_contents("{$this->base}/{$relative}"));
        $this->assertSame(sha1_file("{$this->base}/{$relative}"), $hash);
        $this->assertSame(['.', '..', 'chunk.php'], scandir("{$this->base}/assets/elements/chunk/a"));
    }

    public function invalidWrites(): array
    {
        return [
            'not php' => ['assets/elements/chunk/a/chunk.html', 'chunk', ''],
            'outside assets' => ['content/a/chunk.php', 'chunk', ''],
            'parent segment' => ['assets/elements/../../a/chunk.php', 'chunk', ''],
            'refused body' => ['assets/elements/snippet/a/snippet.php', 'snippet', 'namespace Foo;'],
        ];
    }

    /** @dataProvider invalidWrites */
    public function testWriteRejects(string $relative, string $type, string $body): void
    {
        $this->expectException(InvalidArgumentException::class);
        EvoElementFile::write($relative, $type, $body, $this->base);
    }

    public function testWriteKeepsThePermissionsOfTheFile(): void
    {
        $relative = 'assets/elements/chunk/a/chunk.php';
        EvoElementFile::write($relative, 'chunk', 'before', $this->base);
        chmod("{$this->base}/{$relative}", 0664);

        EvoElementFile::write($relative, 'chunk', 'after', $this->base);

        clearstatcache();
        self::assertSame(0664, fileperms("{$this->base}/{$relative}") & 0777);
    }

    public function testWriteDoesNotFollowALinkOutOfAssets(): void
    {
        mkdir("{$this->base}/outside");
        symlink("{$this->base}/outside", "{$this->base}/assets/elements");
        try {
            EvoElementFile::write('assets/elements/chunk/a/chunk.php', 'chunk', '', $this->base);
            $this->fail('書けてしまった');
        } catch (EvoElementManifestWriteException $e) {
            $this->assertSame('outside_assets', $e->key());
        }
        $this->assertSame(['.', '..'], scandir("{$this->base}/outside"));
    }

    public function testWriteReportsAnUnwritableDirectory(): void
    {
        mkdir("{$this->base}/assets/elements/chunk/a", 0755, true);
        chmod("{$this->base}/assets/elements/chunk/a", 0555);
        if (is_writable("{$this->base}/assets/elements/chunk/a")) {
            $this->markTestSkipped('パーミッションで書き込みを止められない利用者（root）');
        }
        try {
            EvoElementFile::write('assets/elements/chunk/a/chunk.php', 'chunk', '', $this->base);
            $this->fail('書けてしまった');
        } catch (EvoElementManifestWriteException $e) {
            $this->assertSame('not_writable', $e->key());
        }
    }
}
