<?php

use PHPUnit\Framework\TestCase;

require_once __DIR__ . '/../../manager/includes/element_installer.class.inc.php';

/**
 * 要素の登録の共通の処理（#2075 の M5）。集め方・選び方・旧い雛形の本体は DB に触れずに確かめる。
 * 上書きのときのカテゴリー（#2295）だけ、メモリ上の偽の DB を $modx に差して確かめる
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
        unset($GLOBALS['modx']);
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
     * 偽の DB を $modx に差し、$tables（表名 => 行の配列）を持たせる。insert() は新しい id を返し、行を表に足す
     */
    private function fakeDb(array $tables): object
    {
        $db = new class($tables) {
            public $tables;
            public $inserted = [];
            private $cursor = [];

            public function __construct(array $tables)
            {
                $this->tables = $tables;
            }

            private function name(string $table): string
            {
                return str_replace('[+prefix+]', '', $table);
            }

            public function escape($value)
            {
                return $value;
            }

            public function select($fields, $table, $where = '', $orderby = '', $limit = '')
            {
                preg_match("/`?(\\w+)`?='([^']*)'/", (string) $where, $m);
                $rows = array_values(array_filter(
                    $this->tables[$this->name($table)] ?? [],
                    static function (array $row) use ($m): bool {
                        return !$m || (string) ($row[$m[1]] ?? '') === $m[2];
                    }
                ));
                $key = count($this->cursor) + 1;
                $this->cursor[$key] = $rows;
                return $key;
            }

            public function getRow($rs)
            {
                return array_shift($this->cursor[$rs]) ?: false;
            }

            public function insert($fields, $table)
            {
                $name = $this->name($table);
                $id = count($this->tables[$name] ?? []) + 100;
                $this->tables[$name][] = $fields + ['id' => $id];
                $this->inserted[$name][] = $fields;
                return $id;
            }

            public function update($fields, $table, $where)
            {
                $name = $this->name($table);
                preg_match("/`?(\\w+)`?='([^']*)'/", (string) $where, $m);
                foreach ($this->tables[$name] as &$row) {
                    if ($m ? (string) $row[$m[1]] === $m[2] : (int) $row['id'] === (int) substr($where, 3)) {
                        $row = $fields + $row;
                    }
                }
                return true;
            }

            public function delete($table, $where = '')
            {
                return true;
            }

            public function getLastErrorNo()
            {
                return 0;
            }

            public function getLastError()
            {
                return '';
            }
        };
        $GLOBALS['modx'] = (object) ['db' => $db];
        return $db;
    }

    /**
     * @dataProvider overwritableElements
     */
    public function testUpgradeKeepsCurrentCategoryAndNewRowTakesManifestCategory(
        string $dir,
        array $manifest,
        string $table,
        string $nameField
    ): void {
        $isTv = $manifest['type'] === 'tmplvar';
        $this->putManifest(
            $dir,
            $manifest + ['category' => 'Bundled', 'version' => '2.0.0'] + ($isTv ? [] : ['file' => 'body.txt']),
            $isTv ? null : 'x'
        );
        $installer = new EvoElementInstaller($this->base);
        $entry = $installer->catalog()[0];

        // 利用者がカテゴリー名を変えた・要素を別のカテゴリーへ移した（'Bundled' というカテゴリーは今は無い）
        $db = $this->fakeDb([
            'categories' => [['id' => 7, 'category' => 'Renamed']],
            $table => [[$nameField => $manifest['elementName'], 'id' => 3, 'category' => 7, 'properties' => '', 'version' => '1.0.0']],
        ]);
        $result = $installer->install($entry['manifest'], $entry['options']);

        $this->assertSame('upgraded', $result['status']);
        $this->assertArrayNotHasKey('categories', $db->inserted, '古い名前のカテゴリーを作り直さない');
        $this->assertSame(7, (int) $db->tables[$table][0]['category']);
        $this->assertSame('2.0.0', $db->tables[$table][0]['version']);

        // 新しく入れるときは、manifest.json のカテゴリーを使う
        $db = $this->fakeDb(['categories' => [['id' => 7, 'category' => 'Renamed']]]);
        $result = $installer->install($entry['manifest'], $entry['options']);

        $this->assertSame('installed', $result['status']);
        $this->assertSame([['category' => 'Bundled']], $db->inserted['categories']);
        $this->assertSame(101, (int) $db->inserted[$table][0]['category']);
    }

    public static function overwritableElements(): array
    {
        return [
            'template' => ['templates/base', ['name' => 'local/base', 'type' => 'template', 'elementName' => 'Base'], 'site_templates', 'templatename'],
            'tmplvar' => ['tvs/tags', ['name' => 'local/tags', 'type' => 'tmplvar', 'elementName' => 'tags'], 'site_tmplvars', 'name'],
            'chunk' => ['chunks/rules', ['name' => 'local/rules', 'type' => 'chunk', 'elementName' => 'rules', 'upgrade' => true], 'site_htmlsnippets', 'name'],
            'snippet' => ['snippets/foo', ['name' => 'local/foo', 'type' => 'snippet', 'elementName' => 'Foo'], 'site_snippets', 'name'],
            'module' => ['modules/mod', ['name' => 'local/mod', 'type' => 'module', 'elementName' => 'Mod', 'guid' => 'abc123'], 'site_modules', 'name'],
        ];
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
