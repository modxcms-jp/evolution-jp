<?php

use PHPUnit\Framework\TestCase;

require_once __DIR__ . '/../../manager/includes/element_installer.class.inc.php';

/**
 * 要素の登録の共通の処理（#2075 の M5）。DB に触れない部分（集め方・選び方・旧い雛形の本体）だけ確かめる
 */
final class ElementInstallerTest extends TestCase
{
    /** @var string */
    private $base;

    protected function setUp(): void
    {
        $this->base = sys_get_temp_dir() . '/evo-installer-' . bin2hex(random_bytes(6));
        mkdir($this->base . '/assets', 0777, true);
    }

    protected function tearDown(): void
    {
        $items = new RecursiveIteratorIterator(
            new RecursiveDirectoryIterator($this->base, FilesystemIterator::SKIP_DOTS),
            RecursiveIteratorIterator::CHILD_FIRST
        );
        foreach ($items as $item) {
            $item->isDir() ? rmdir($item->getPathname()) : unlink($item->getPathname());
        }
        rmdir($this->base);
    }

    private function put(string $relative, string $content): void
    {
        $path = $this->base . '/' . $relative;
        if (!is_dir(dirname($path))) {
            mkdir(dirname($path), 0777, true);
        }
        file_put_contents($path, $content);
    }

    private function putManifest(string $dir, array $data, ?string $body = "<?php\nreturn 1;\n"): void
    {
        $data += ['schemaVersion' => 1, 'installSet' => ['base']];
        $this->put("assets/{$dir}/manifest.json", json_encode($data));
        if ($body !== null) {
            $this->put("assets/{$dir}/" . $data['file'], $body);
        }
    }

    private function legacyTemplate(string $name, string $tags = ''): string
    {
        return "//<?php\n/**\n * {$name}\n *\n * description of {$name}\n *\n * @category plugin\n{$tags} */\nreturn '{$name}';\n";
    }

    /**
     * @return array<int, string>
     */
    private static function keys(array $entries): array
    {
        return array_column($entries, 'key');
    }

    public function testCatalogCollectsInInstallOrder(): void
    {
        $this->putManifest('snippets/foo', ['name' => 'local/foo', 'type' => 'snippet', 'elementName' => 'Foo', 'file' => 'snippet.php']);
        $this->putManifest('plugins/bar', ['name' => 'local/bar', 'type' => 'plugin', 'elementName' => 'Bar', 'file' => 'plugin.php', 'events' => ['OnWebPageInit']]);
        $this->putManifest('templates/base', ['name' => 'local/base', 'type' => 'template', 'elementName' => 'Base', 'file' => 'template.html'], '<html></html>');
        $this->putManifest('tvs/tags', ['name' => 'local/tags', 'type' => 'tmplvar', 'elementName' => 'タグ'], null);

        $installer = new EvoElementInstaller($this->base);
        $catalog = $installer->catalog();

        $this->assertSame(['template:Base', 'tmplvar:タグ', 'plugin:Bar', 'snippet:Foo'], self::keys($catalog));
        $this->assertSame([], $catalog[0]['options']);
        $this->assertSame('assets/snippets/foo/manifest.json', $catalog[3]['manifest']->relativePath());
        $this->assertSame([], $installer->notices());
    }

    public function testCatalogSkipsBrokenManifestAndKeepsTheRest(): void
    {
        $this->putManifest('snippets/foo', ['name' => 'local/foo', 'type' => 'snippet', 'elementName' => 'Foo', 'file' => 'snippet.php']);
        $this->put('assets/snippets/broken/manifest.json', '{');
        // 置き場所の種類と違う
        $this->putManifest('snippets/wrong', ['name' => 'local/wrong', 'type' => 'plugin', 'elementName' => 'Wrong', 'file' => 'plugin.php']);
        // 本体のある種類で file が無い
        $this->putManifest('chunks/nofile', ['name' => 'local/nofile', 'type' => 'chunk', 'elementName' => 'NoFile'], null);

        $installer = new EvoElementInstaller($this->base);

        $this->assertSame(['snippet:Foo'], self::keys($installer->catalog()));
        $paths = array_map(static function (array $notice): string {
            return $notice['context']['path'];
        }, $installer->notices());
        sort($paths);
        $this->assertSame([
            'assets/chunks/nofile/manifest.json',
            'assets/snippets/broken/manifest.json',
            'assets/snippets/wrong/manifest.json',
        ], $paths);
        foreach ($installer->notices() as $notice) {
            $this->assertSame(EvoElementInstaller::SKIPPED, $notice['kind']);
        }
        $this->assertSame(['chunk', 'snippet', 'snippet'], array_column($installer->notices(), 'type'));
    }

    public function testInitialElementsBelongToTheirParent(): void
    {
        $this->putManifest('plugins/bar', ['name' => 'local/bar', 'type' => 'plugin', 'elementName' => 'Bar', 'file' => 'plugin.php', 'events' => ['OnWebPageInit']]);
        $this->putManifest('plugins/bar/install/rules', ['name' => 'local/rules', 'type' => 'chunk', 'elementName' => 'rules', 'file' => 'chunk.html'], 'x');
        $this->putManifest('plugins/bar/install/tv', ['name' => 'local/tv', 'type' => 'tmplvar', 'elementName' => 'tv'], null);

        $installer = new EvoElementInstaller($this->base);
        $catalog = $installer->catalog();

        $this->assertSame(['plugin:Bar'], self::keys($catalog));
        $names = array_map(static function (EvoElementManifest $manifest): string {
            return $manifest->elementName();
        }, $catalog[0]['initial']);
        $this->assertSame(['rules', 'tv'], $names);
        $this->assertSame([], $installer->notices());
    }

    public function testInitialElementsMustBecomeSiteOwned(): void
    {
        $this->putManifest('plugins/bar', ['name' => 'local/bar', 'type' => 'plugin', 'elementName' => 'Bar', 'file' => 'plugin.php', 'events' => ['OnWebPageInit']]);
        $this->putManifest('plugins/bar/install/code', ['name' => 'local/code', 'type' => 'snippet', 'elementName' => 'Code', 'file' => 'snippet.php']);
        $this->putManifest('plugins/bar/install/forced', ['name' => 'local/forced', 'type' => 'chunk', 'elementName' => 'forced', 'file' => 'chunk.html', 'upgrade' => true], 'x');
        $this->putManifest('plugins/bar/install/nofile', ['name' => 'local/nofile', 'type' => 'chunk', 'elementName' => 'nofile'], null);

        $installer = new EvoElementInstaller($this->base);
        $catalog = $installer->catalog();

        $this->assertSame([], $catalog[0]['initial']);
        $this->assertSame([
            'assets/plugins/bar/install/code/manifest.json',
            'assets/plugins/bar/install/forced/manifest.json',
            'assets/plugins/bar/install/nofile/manifest.json',
        ], array_map(static function (array $notice): string {
            return $notice['context']['path'];
        }, $installer->notices()));
    }

    public function testLegacyTemplateIsReadUnlessManifestTakesItsPlace(): void
    {
        $this->putManifest('plugins/bar', ['name' => 'local/bar', 'type' => 'plugin', 'elementName' => 'Bar', 'file' => 'plugin.php']);
        // manifest.json のあるディレクトリの雛形
        $this->put('assets/plugins/bar/bar.install_base.tpl', $this->legacyTemplate('BarOld'));
        // 同じ elementName の manifest.json がある雛形
        $this->put('assets/plugins/other/bar.install_base.tpl', $this->legacyTemplate('Bar'));
        $this->put('assets/plugins/mgr_custom/custom.install_base.tpl', $this->legacyTemplate('Custom'));
        $this->put('assets/plugins/ext/ext.install_base.tpl', $this->legacyTemplate('Ext', " * @version 1.2b\n * @internal @disabled 1\n * @internal @events OnWebPageInit\n"));

        $installer = new EvoElementInstaller($this->base);
        $catalog = $installer->catalog();

        $this->assertSame(['plugin:Bar', 'plugin:Ext'], self::keys($catalog));
        $ext = $catalog[1];
        $this->assertSame('', $ext['manifest']->relativePath());
        $this->assertSame($this->base . '/assets/plugins/ext/ext.install_base.tpl', $ext['options']['body_file']);
        $this->assertSame('1.2b', $ext['options']['version']);
        $this->assertTrue($ext['options']['disabled']);
        $this->assertSame('1.2b', EvoElementInstaller::version($ext['manifest'], $ext['options']));
        $this->assertSame(['OnWebPageInit'], $ext['manifest']->events());
        $this->assertSame('旧い雛形を読み替えました', $installer->notices()[0]['message']);
        $this->assertSame(EvoElementInstaller::NOTE, $installer->notices()[0]['kind']);
    }

    public function testSupersededPluginIsLeftOut(): void
    {
        $this->putManifest('plugins/new', ['name' => 'local/new', 'type' => 'plugin', 'elementName' => 'New', 'file' => 'plugin.php', 'legacyNames' => ['Old']]);
        $this->put('assets/plugins/old/old.install_base.tpl', $this->legacyTemplate('Old'));
        // 同じ名前でも、プラグインでなければ外さない
        $this->putManifest('snippets/old', ['name' => 'local/old', 'type' => 'snippet', 'elementName' => 'Old', 'file' => 'snippet.php']);

        $this->assertSame(['plugin:New', 'snippet:Old'], self::keys((new EvoElementInstaller($this->base))->catalog()));
    }

    public function testPlanForFreshInstallMarksEverythingNewWithoutDatabase(): void
    {
        $this->putManifest('chunks/rules', ['name' => 'local/rules', 'type' => 'chunk', 'elementName' => 'rules', 'file' => 'chunk.html', 'upgrade' => false], 'x');
        $installer = new EvoElementInstaller($this->base);

        $plan = $installer->plan($installer->catalog(), false);

        $this->assertSame(['chunk:rules'], self::keys($plan));
        $this->assertSame('new', $plan[0]['status']);
    }

    public function testPlanForUpgradeLeavesOutElementsThatAreNotUpgraded(): void
    {
        $this->putManifest('chunks/rules', ['name' => 'local/rules', 'type' => 'chunk', 'elementName' => 'rules', 'file' => 'chunk.html'], 'x');
        $this->putManifest('templates/base', ['name' => 'local/base', 'type' => 'template', 'elementName' => 'Base', 'file' => 'template.html'], 'x');
        $this->putManifest('tvs/tags', ['name' => 'local/tags', 'type' => 'tmplvar', 'elementName' => 'tags'], null);
        $installer = new EvoElementInstaller($this->base);

        $this->assertSame([], $installer->plan($installer->catalog(), true));
    }

    /**
     * @dataProvider selections
     */
    public function testIsSelected(array $installSet, array $selected, bool $isUpgrade, bool $withSample, bool $expected): void
    {
        $manifest = EvoElementManifest::fromArray([
            'schemaVersion' => 1, 'name' => 'local/foo', 'type' => 'snippet', 'elementName' => 'Foo', 'installSet' => $installSet,
        ]);

        $this->assertSame($expected, EvoElementInstaller::isSelected($manifest, $selected, $isUpgrade, $withSample));
    }

    public static function selections(): array
    {
        return [
            'chosen by name' => [['sample'], ['Foo'], true, false, true],
            'other name' => [['sample'], ['Bar'], false, false, false],
            'index of the old form does not match' => [['sample'], ['0'], false, false, false],
            'base is always installed on a fresh install' => [['base'], [], false, false, true],
            'base follows the choice on upgrade' => [['base'], [], true, false, false],
            'sample with sample data' => [['sample'], [], false, true, true],
            'sample without sample data' => [['sample'], [], false, false, false],
        ];
    }

    public function testLegacyBody(): void
    {
        $docblock = "/**\n * Name\n *\n * @version 1\n */\n";

        $this->assertSame("\n{$docblock}return 1;\n", EvoElementInstaller::legacyBody('snippet', "//<?php\n{$docblock}return 1;\n"));
        $this->assertSame("return 2;\n", EvoElementInstaller::legacyBody('plugin', "//<?php\n{$docblock}return 2;\n"));
        $this->assertSame("return 3;\n", EvoElementInstaller::legacyBody('module', "<?php\n{$docblock}return 3;\n"));
        $this->assertSame('<p>[*content*]</p>', EvoElementInstaller::legacyBody('chunk', "{$docblock}<p>[*content*]</p>"));
        $this->assertSame("<html>\n</html>", EvoElementInstaller::legacyBody('template', "{$docblock}<html>\n</html>"));
    }
}
