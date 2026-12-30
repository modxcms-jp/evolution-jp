<?php

use PHPUnit\Framework\TestCase;

require_once __DIR__ . '/../../manager/includes/element_installer.class.inc.php';

/**
 * 同梱の要素の手直しの見分けと、アップデートの見立て（#2553。手直しした本体が、版が上がると上書きされていた）
 */
final class ElementBodyTest extends TestCase
{
    /** 1.2.6J の ManagerManager の本体（コメントを除く。指紋の一覧にある過去の本体） */
    private const PAST_MANAGERMANAGER = <<<'PHP'
$mm_path = $modx->config['base_path'] . 'assets/plugins/managermanager/mm.inc.php';
include_once($mm_path);
$mm = new MANAGERMANAGER();
$mm->run();
PHP;

    private static function bundled(string $dir): EvoElementManifest
    {
        $root = dirname(__DIR__, 2);
        return EvoElementManifest::fromFile("assets/{$dir}/manifest.json", $root);
    }

    public function testFingerprintIgnoresCommentsSpacesAndNewlines(): void
    {
        $body = "\$a = 'x';\nreturn \$a;\n";
        $same = "<?php\r\n/** doc */\r\n// comment\r\n\$a='x';\r\n    return \$a; # end\r\n";

        $this->assertSame(EvoElementBody::fingerprint($body), EvoElementBody::fingerprint($same));
    }

    public function testFingerprintDiffersWhenCodeDiffers(): void
    {
        $this->assertNotSame(EvoElementBody::fingerprint("return 'x';"), EvoElementBody::fingerprint("return 'y';"));
        $this->assertNotSame(EvoElementBody::fingerprint('return 1;'), EvoElementBody::fingerprint('return1;'));
        $this->assertNotSame(EvoElementBody::fingerprint("return 'a b';"), EvoElementBody::fingerprint("return 'ab';"));
    }

    public function testBundledElements(): void
    {
        $this->assertTrue(EvoElementBody::isBundled(self::bundled('snippets/ditto')));
        $this->assertFalse(EvoElementBody::isBundled(self::manifest('local/foo', 'snippet')));
        $this->assertFalse(EvoElementBody::isBundled(self::manifest('modxcms-jp/foo', 'chunk')));
    }

    public function testState(): void
    {
        $manifest = self::bundled('plugins/managermanager');

        $this->assertSame(EvoElementBody::CURRENT, EvoElementBody::state($manifest, "// memo\n" . $manifest->body()));
        $this->assertSame(EvoElementBody::PAST, EvoElementBody::state($manifest, self::PAST_MANAGERMANAGER));
        $this->assertSame(EvoElementBody::MODIFIED, EvoElementBody::state($manifest, self::PAST_MANAGERMANAGER . "\necho 1;"));
        $this->assertTrue(EvoElementBody::isBundledBody($manifest, self::PAST_MANAGERMANAGER));
        $this->assertFalse(EvoElementBody::isBundledBody($manifest, 'return 1;'));
    }

    /**
     * @dataProvider statuses
     */
    public function testStatus(string $dir, array $found, string $expected): void
    {
        $manifest = self::bundled($dir);
        $current = (string) $manifest->body();
        $bodies = ['current' => $current, 'past' => self::PAST_MANAGERMANAGER, 'modified' => $current . "\necho 1;"];
        if ($found['row']) {
            [$version, $body] = $found['row'];
            $field = EvoElementTypes::manifest($manifest->type())['body_field'];
            $found['row'] = ['version' => $version === 'same' ? $manifest->version() : '0.0.1', $field => $bodies[$body]];
        }

        $this->assertSame($expected, self::status($manifest, $found));
    }

    public static function statuses(): array
    {
        $found = static function (?array $row, array $more = []): array {
            return $more + ['row' => $row, 'enabled' => $row ? 1 : 0, 'disabled' => 0, 'legacy' => 0, 'trashed' => null];
        };
        $plugin = 'plugins/managermanager';
        return [
            'modified snippet of another version' => ['snippets/ditto', $found(['old', 'modified']), 'user_modified'],
            'modified plugin of another version' => [$plugin, $found(['old', 'modified']), 'user_modified'],
            'modified module of another version' => ['modules/docmanager', $found(['old', 'modified']), 'user_modified'],
            'modified but same version' => ['snippets/ditto', $found(['same', 'modified']), 'same'],
            'past body of another version' => [$plugin, $found(['old', 'past']), 'update'],
            'current body of another version' => ['snippets/ditto', $found(['old', 'current']), 'update'],
            'two enabled plugins' => [$plugin, $found(['same', 'current'], ['enabled' => 2]), 'update'],
            'two enabled plugins, modified' => [$plugin, $found(['same', 'modified'], ['enabled' => 2]), 'user_modified'],
            'enabled plugin of a legacy name' => [$plugin, $found(['same', 'current'], ['legacy' => 1]), 'update'],
            'enabled plugin of a legacy name, modified' => [$plugin, $found(['same', 'modified'], ['legacy' => 1]), 'user_modified'],
            'only a plugin of a legacy name' => [$plugin, $found(null, ['legacy' => 1]), 'update'],
            'disabled plugin' => [$plugin, $found(null, ['disabled' => 1]), 'user_disabled'],
            'trashed plugin' => [$plugin, $found(null, ['trashed' => ['disabled' => false]]), 'user_trashed'],
            'trashed disabled plugin with a disabled copy' => [$plugin, $found(null, ['disabled' => 1, 'trashed' => ['disabled' => true]]), 'user_disabled'],
            'trashed snippet' => ['snippets/ditto', $found(null, ['trashed' => ['disabled' => false]]), 'user_trashed'],
            'no row' => ['snippets/ditto', $found(null), 'new'],
        ];
    }

    public function testElementThatIsNotBundledIsUpdatedAsBefore(): void
    {
        $manifest = self::manifest('local/foo', 'snippet');

        $this->assertSame('update', self::status($manifest, [
            'row' => ['version' => '0.0.1', 'snippet' => 'return 1;'],
            'enabled' => 0, 'disabled' => 0, 'legacy' => 0, 'trashed' => null,
        ]));
    }

    public function testFileRowIgnoresTheCodeColumnWhenPlanning(): void
    {
        $manifest = self::bundled('snippets/ditto');

        $this->assertSame('update', self::status($manifest, [
            'row' => ['version' => '0.0.1', 'body_source' => 'file', 'snippet' => 'return 1;'],
            'enabled' => 0, 'disabled' => 0, 'legacy' => 0, 'trashed' => null,
        ]));
    }

    public function testInstallerKeepsTheCodeColumnOfAnExistingBundledRow(): void
    {
        $bundled = self::bundled('snippets/ditto');
        $fields = static function (EvoElementManifest $manifest, ?array $row): array {
            $method = new ReflectionMethod(EvoElementInstaller::class, 'bodyFields');
            if (PHP_VERSION_ID < 80100) {
                $method->setAccessible(true);
            }
            return $method->invoke(null, 'snippet', 'new code', $manifest, $row);
        };

        $this->assertSame(['body_source' => 'file', 'snippet' => 'new code'], $fields($bundled, null));
        $this->assertSame(['body_source' => 'file'], $fields($bundled, ['body_source' => 'db']));
        $this->assertSame(['body_source' => 'file'], $fields($bundled, ['body_source' => 'file']));
        $this->assertSame(
            ['snippet' => 'new code', 'body_source' => 'db'],
            $fields(self::manifest('local/foo', 'snippet'), ['body_source' => 'file'])
        );
    }

    public function testEditingStartsFromTheBundledBodyWhenTheColumnIsEmptyOrPast(): void
    {
        $manifest = self::bundled('snippets/ditto');
        $starts = static function (string $column) use ($manifest): bool {
            $method = new ReflectionMethod(EvoElementBody::class, 'startsFromBundledBody');
            if (PHP_VERSION_ID < 80100) {
                $method->setAccessible(true);
            }
            return $method->invoke(null, $manifest, $column);
        };

        $this->assertTrue($starts(''));
        $this->assertTrue($starts("\n"));
        $this->assertFalse($starts((string) $manifest->body()));
        $this->assertFalse($starts('return 1;'));
    }

    public function testCodeOfADatabaseRowIsTheColumn(): void
    {
        $this->assertSame('return 2;', EvoElementBody::code('plugin', ['plugincode' => 'return 2;']));
        $this->assertSame('return 3;', EvoElementBody::code('snippet', ['body_source' => 'db', 'snippet' => 'return 3;']));
        $this->assertNull(EvoElementBody::code('module', ['body_source' => 'db', 'modulecode' => null]));
    }

    /**
     * @runInSeparateProcess
     * @preserveGlobalState disabled
     */
    public function testCodeOfAFileRowIncludesTheBundledFile(): void
    {
        define('MODX_BASE_PATH', dirname(__DIR__, 2) . '/');
        $row = ['body_source' => 'file', 'snippet' => 'return 2;', 'manifest_path' => 'assets/snippets/ditto/manifest.json'];

        $this->assertSame(
            "return evo()->canRunElementFile('assets/snippets/ditto/snippet.php')"
                . " ? evo()->elementFileResult(include MODX_BASE_PATH . 'assets/snippets/ditto/snippet.php') : '';",
            EvoElementBody::code('snippet', $row)
        );
        // 読めない manifest.json では、DB の本体で代わりに動かさない
        $row['manifest_path'] = 'assets/snippets/none/manifest.json';
        $this->assertSame("return '';", EvoElementBody::code('snippet', $row));
    }

    public function testIncludeWithoutReturnGivesNoOutput(): void
    {
        require_once dirname(__DIR__, 2) . '/manager/includes/traits/document.parser.element-exec.trait.php';
        $parser = new class {
            use DocumentParserElementExecTrait;
        };

        $this->assertNull($parser->elementFileResult(1));
        foreach (['1', '', 0, false, true, null, ['a']] as $value) {
            $this->assertSame($value, $parser->elementFileResult($value));
        }
    }

    private static function manifest(string $name, string $type): EvoElementManifest
    {
        return EvoElementManifest::fromArray([
            'schemaVersion' => 1, 'name' => $name, 'type' => $type, 'elementName' => 'Foo',
            'version' => '1.0.0', 'file' => 'snippet.php',
        ]);
    }

    private static function status(EvoElementManifest $manifest, array $found): string
    {
        $method = new ReflectionMethod(EvoElementInstaller::class, 'status');
        if (PHP_VERSION_ID < 80100) {
            $method->setAccessible(true);
        }
        return $method->invoke(null, $manifest, $manifest->version(), $found);
    }
}
