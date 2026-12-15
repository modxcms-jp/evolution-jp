<?php

use PHPUnit\Framework\TestCase;

require_once __DIR__ . '/../../manager/includes/element_manifest_writer.class.inc.php';

/**
 * 管理画面から生成する manifest.json の中身の組み立て（#2075 の M4b）。DB とファイルには触れない部分だけ確かめる
 */
final class ElementManifestWriterTest extends TestCase
{
    /**
     * @dataProvider directoryNames
     */
    public function testDirectoryName(string $name, int $id, string $expected): void
    {
        $this->assertSame($expected, EvoElementManifestWriter::directoryName($name, $id));
    }

    public static function directoryNames(): array
    {
        return [
            'plain' => ['Ditto', 3, 'Ditto'],
            'with dot and dash' => ['my_snippet-1.2', 4, 'my_snippet-1.2'],
            'japanese' => ['お知らせ', 5, 'id-5'],
            'space' => ['a b', 6, 'id-6'],
            'leading dash' => ['-a', 7, 'id-7'],
            'path separator' => ['a/b', 8, 'id-8'],
            'too long' => [str_repeat('a', 65), 9, 'id-9'],
            'longest' => [str_repeat('a', 64), 10, str_repeat('a', 64)],
        ];
    }

    public function testRelativePath(): void
    {
        $this->assertSame('assets/elements/tmplvar/id-3/manifest.json', EvoElementManifestWriter::relativePath('tmplvar', '見出し', 3));
        $this->assertSame('assets/elements/snippet/Foo/manifest.json', EvoElementManifestWriter::relativePath('snippet', 'Foo', 1));
        $this->assertTrue(EvoElementManifest::isValidPath(EvoElementManifestWriter::relativePath('plugin', 'x', 1)));
    }

    public function testSnippetWritesDefinitionsWithoutDefaults(): void
    {
        $definitions = [
            'depth' => ['label' => 'Depth', 'type' => 'integer', 'default' => 1],
            'tpl' => ['label' => 'Template', 'type' => 'string', 'description' => 'chunk name', 'placeholder' => 'none'],
            'mode' => ['label' => 'Mode', 'type' => 'list', 'options' => ['a', 'b'], 'default' => 'a', 'group' => 'View', 'required' => true],
            'tags' => ['label' => 'Tags', 'type' => 'list-multi', 'options' => ['x', 'y'], 'default' => ['x']],
        ];
        $row = ['name' => 'Foo', 'description' => 'A snippet', 'version' => '1.2'];

        $data = EvoElementManifestWriter::compose('snippet', 7, $row, $definitions, ['category' => 'Tools']);

        $this->assertSame('local/Foo', $data['name']);
        $this->assertSame('1.2.0', $data['version']);
        $this->assertSame('Tools', $data['category']);
        // サイトの値が入りうる default は 1 つも書かない（manifest.json は Web から読める）
        foreach ($data['properties'] as $property) {
            $this->assertArrayNotHasKey('default', $property);
        }
        $this->assertSame('none', $data['properties']['tpl']['placeholder']);
        $this->assertSame('View', $data['properties']['mode']['group']);
        $this->assertTrue($data['properties']['mode']['required']);
        $this->assertSame(['a', 'b'], $data['properties']['mode']['options']);
        $this->assertSame('integer', $data['properties']['depth']['type']);
        // default の無い list・required も、そのまま正しい manifest.json になる
        $manifest = EvoElementManifest::fromArray($data, 'assets/elements/snippet/Foo/manifest.json');
        $this->assertSame([], EvoElementProperties::effective($manifest->properties(), []));
    }

    public function testPrepareKeepsSiteValuesInDbAndRuntimeValuesUnchanged(): void
    {
        $definitions = [
            'depth' => ['label' => 'Depth', 'type' => 'integer', 'default' => 1],
            'mode' => ['label' => 'Mode', 'type' => 'list', 'options' => ['a', 'b'], 'default' => 'a'],
            'tpl' => ['label' => 'Template', 'type' => 'string'],
            'tags' => ['label' => 'Tags', 'type' => 'list-multi', 'options' => ['x', 'y'], 'default' => ['x']],
        ];
        $values = ['depth' => 3, 'tpl' => '', 'extra' => 'kept', '5' => 'numeric name'];

        $prepared = EvoElementManifestWriter::prepare($definitions, $values);

        // 既定値だったものも値として残る（型のまま）。設定値が優先で、定義の無い値も残す。空の値は default に移る
        $expected = ['depth' => 3, 'mode' => 'a', 'tags' => ['x'], 'extra' => 'kept', '5' => 'numeric name'];
        $keep = $prepared['keep'];
        ksort($expected);
        ksort($keep);
        $this->assertSame($expected, $keep);
        $this->assertSame('', $prepared['definitions']['tpl']['default']);
        $this->assertArrayNotHasKey('default', $prepared['definitions']['depth']);

        $data = EvoElementManifestWriter::compose('snippet', 1, ['name' => 'Foo'], $prepared['definitions']);
        $manifest = EvoElementManifest::fromArray($data, 'assets/elements/snippet/Foo/manifest.json');
        $this->assertEquals(
            EvoElementProperties::effective($definitions, $values),
            EvoElementProperties::effective($manifest->properties(), $keep)
        );
    }

    /**
     * 生成したあと、画面を開いて何も変えずに保存しても、実行時に渡る値が変わらない（空の値が未設定に消えない）
     */
    public function testGeneratedManifestSurvivesSaveWithoutChanges(): void
    {
        $definitions = [
            's_empty' => ['label' => 'S1', 'type' => 'string', 'default' => 'x'],
            's_value' => ['label' => 'S2', 'type' => 'string', 'default' => 'x'],
            's_none' => ['label' => 'S3', 'type' => 'string'],
            't_empty' => ['label' => 'T1', 'type' => 'textarea', 'default' => 'x'],
            'i_value' => ['label' => 'I1', 'type' => 'integer', 'default' => 3],
            'i_none' => ['label' => 'I2', 'type' => 'integer'],
            'l_empty' => ['label' => 'L1', 'type' => 'list', 'options' => ['', 'a'], 'default' => 'a'],
            'l_value' => ['label' => 'L2', 'type' => 'list', 'options' => ['a', 'b'], 'default' => 'a'],
            'm_empty' => ['label' => 'M1', 'type' => 'list-multi', 'options' => ['x', 'y'], 'default' => ['x']],
            'm_value' => ['label' => 'M2', 'type' => 'list-multi', 'options' => ['x', 'y'], 'default' => ['x']],
            'm_default_empty' => ['label' => 'M3', 'type' => 'list-multi', 'options' => ['x', 'y'], 'default' => []],
        ];
        $values = [
            's_empty' => '', 's_value' => 'v', 't_empty' => '', 'i_value' => 9, 'l_empty' => '', 'l_value' => 'b',
            'm_empty' => [], 'm_value' => ['y'], 'unknown' => 'u',
        ];

        $prepared = EvoElementManifestWriter::prepare($definitions, $values);
        $data = EvoElementManifestWriter::compose('snippet', 1, ['name' => 'Foo'], $prepared['definitions']);
        $manifestDefinitions = EvoElementManifest::fromArray($data, 'assets/elements/snippet/Foo/manifest.json')->properties();
        $stored = EvoElementProperties::decode(EvoElementProperties::encode($prepared['keep'], null))['values'];

        // 今の画面が送る値: 各欄の今の値（設定値、無ければ既定値、それも無ければ空）。list-multi は選んだ項目の配列
        $posted = [];
        foreach ($manifestDefinitions as $name => $definition) {
            $type = $definition['type'];
            $current = array_key_exists($name, $stored) ? $stored[$name] : ($definition['default'] ?? ($type === 'list-multi' ? [] : ''));
            $posted[$name] = $type === 'list-multi' ? $current : (string) $current;
        }
        $result = EvoElementProperties::valuesFromForm($manifestDefinitions, $stored, $posted, []);

        $this->assertSame([], $result['errors']);
        $this->assertEquals(
            EvoElementProperties::effective($definitions, $values),
            EvoElementProperties::effective($manifestDefinitions, $result['values'])
        );
    }

    /**
     * DocBlock の貼り直しで carryOverValues() が list-multi の値を '' にしても、生成でき、実行時に渡る値は変わらない
     */
    public function testListMultiEmptyStringFromPastedDocblockCanBeGenerated(): void
    {
        $pasted = ['t' => ['label' => 'T', 'type' => 'list-multi', 'options' => ['u', 'v'], 'default' => ['u']]];
        $stored = '{"values":{"t":[]},"definitions":{"t":{"label":"T","type":"list-multi","options":["u"],"default":["u"]}}}';
        $values = EvoElementProperties::adaptValues($stored, $pasted);
        $values['t'] = '';

        $prepared = EvoElementManifestWriter::prepare($pasted, $values);

        $this->assertSame([], $prepared['definitions']['t']['default']);
        $this->assertArrayNotHasKey('t', $prepared['keep']);
        $data = EvoElementManifestWriter::compose('snippet', 1, ['name' => 'Foo'], $prepared['definitions']);
        $manifest = EvoElementManifest::fromArray($data, 'assets/elements/snippet/Foo/manifest.json');
        $this->assertEquals(
            EvoElementProperties::effective($pasted, $values),
            EvoElementProperties::effective($manifest->properties(), $prepared['keep'])
        );
        // 何も触らずに保存しても変わらない
        $result = EvoElementProperties::valuesFromForm($manifest->properties(), $prepared['keep'], ['t' => []], []);
        $this->assertEquals(
            EvoElementProperties::effective($pasted, $values),
            EvoElementProperties::effective($manifest->properties(), $result['values'])
        );
    }

    /**
     * @dataProvider emptyValuesThatCannotBeDefaults
     */
    public function testEmptyValueThatCannotBeDefaultStopsGeneration(array $definition, $value): void
    {
        try {
            EvoElementManifestWriter::prepare(['a' => $definition], ['a' => $value]);
            $this->fail('空の値を default にできない欄は、生成を止める');
        } catch (EvoElementManifestWriteException $e) {
            $this->assertSame('empty_not_representable', $e->key());
            $this->assertSame(['a'], $e->args());
        }
    }

    public static function emptyValuesThatCannotBeDefaults(): array
    {
        return [
            'integer' => [['label' => 'A', 'type' => 'integer'], ''],
            'list without empty option' => [['label' => 'A', 'type' => 'list', 'options' => ['x']], ''],
        ];
    }

    public function testPlaceholderStaysWithoutValue(): void
    {
        $data = EvoElementManifestWriter::compose(
            'snippet',
            1,
            ['name' => 'Foo'],
            ['parents' => ['label' => 'Parents', 'type' => 'string', 'placeholder' => 'current document']]
        );
        $this->assertSame('current document', $data['properties']['parents']['placeholder']);
        $this->assertArrayNotHasKey('default', $data['properties']['parents']);
        EvoElementManifest::fromArray($data, 'assets/elements/snippet/Foo/manifest.json');
    }

    public function testAdaptValuesDropsValuesEqualToNewDefaults(): void
    {
        $new = [
            'a' => ['label' => 'A', 'type' => 'string', 'default' => 'one'],
            'n' => ['label' => 'N', 'type' => 'integer', 'default' => 7],
        ];
        $stored = '{"values":{"a":"one","n":9,"other":"x"}}';
        $this->assertSame(['n' => 9, 'other' => 'x'], EvoElementProperties::adaptValues($stored, $new));
    }

    public function testNoDefinitionsWritesNoProperties(): void
    {
        $data = EvoElementManifestWriter::compose('snippet', 1, ['name' => 'Foo'], []);
        $this->assertArrayNotHasKey('properties', $data);
        $this->assertArrayNotHasKey('version', $data);
        $this->assertArrayNotHasKey('description', $data);
        $this->assertArrayNotHasKey('category', $data);
    }

    public function testBadPropertyNamesAreReported(): void
    {
        try {
            EvoElementManifestWriter::compose(
                'snippet',
                1,
                ['name' => 'Foo'],
                ['ok' => ['label' => 'OK'], 'bad name' => ['label' => 'Bad'], '1st' => ['label' => 'Bad 2']]
            );
            $this->fail('名前の形に合わない定義は例外にする');
        } catch (EvoElementManifestWriteException $e) {
            $this->assertSame('bad_property_names', $e->key());
            $this->assertSame(['bad name, 1st'], $e->args());
        }
    }

    public function testPluginEvents(): void
    {
        $data = EvoElementManifestWriter::compose(
            'plugin',
            2,
            ['name' => 'My Plugin', 'disabled' => 1],
            [],
            ['events' => ['OnWebPageInit', 'OnPageNotFound']]
        );
        $this->assertSame(['OnWebPageInit', 'OnPageNotFound'], $data['events']);
        $this->assertSame('local/My Plugin', $data['name']);
        $this->assertArrayNotHasKey('disabled', $data);
        EvoElementManifest::fromArray($data, 'assets/elements/plugin/id-2/manifest.json');
    }

    public function testModule(): void
    {
        $data = EvoElementManifestWriter::compose(
            'module',
            4,
            ['name' => 'Mod', 'guid' => 'abc123', 'enable_sharedparams' => '1'],
            ['x' => ['label' => 'X', 'default' => 'y']]
        );
        $this->assertSame('abc123', $data['guid']);
        $this->assertTrue($data['sharedParams']);
        $this->assertArrayNotHasKey('default', $data['properties']['x']);
        EvoElementManifest::fromArray($data, 'assets/elements/module/Mod/manifest.json');

        $none = EvoElementManifestWriter::compose('module', 4, ['name' => 'Mod', 'guid' => '', 'enable_sharedparams' => '0'], []);
        $this->assertArrayNotHasKey('guid', $none);
        $this->assertArrayNotHasKey('sharedParams', $none);
    }

    public function testTemplateVariable(): void
    {
        $row = [
            'name' => 'headline', 'caption' => 'Headline', 'type' => 'text', 'elements' => '', 'default_text' => 'hello',
            'display' => '', 'display_params' => '',
        ];
        // 定義があっても、TV は properties を持てない
        $data = EvoElementManifestWriter::compose('tmplvar', 3, $row, ['a' => ['label' => 'A']], ['templates' => ['Main', 'Sub']]);
        $this->assertSame('Headline', $data['caption']);
        $this->assertSame('text', $data['inputType']);
        $this->assertSame('hello', $data['default']);
        $this->assertSame(['Main', 'Sub'], $data['templateAssignments']);
        $this->assertArrayNotHasKey('inputOptions', $data);
        $this->assertArrayNotHasKey('properties', $data);
        EvoElementManifest::fromArray($data, 'assets/elements/tmplvar/headline/manifest.json');
    }

    public function testChunkAndTemplateHaveNoTypeSpecificKeys(): void
    {
        $chunk = EvoElementManifestWriter::compose('chunk', 1, ['name' => 'footer', 'description' => 'Footer'], []);
        $this->assertSame(['schemaVersion', 'name', 'type', 'elementName', 'description'], array_keys($chunk));
        $template = EvoElementManifestWriter::compose('template', 2, ['templatename' => 'Main'], []);
        $this->assertSame('Main', $template['elementName']);
        EvoElementManifest::fromArray($template, 'assets/elements/template/Main/manifest.json');
    }

    public function testNameWithSlashGetsIdIdentifier(): void
    {
        $data = EvoElementManifestWriter::compose('snippet', 9, ['name' => 'a/b'], []);
        $this->assertSame('local/id-9', $data['name']);
        EvoElementManifest::fromArray($data, 'assets/elements/snippet/id-9/manifest.json');
    }

    public function testIsInsideAssetsFollowsLinksOfExistingAncestors(): void
    {
        $root = sys_get_temp_dir() . '/evo-writer-' . bin2hex(random_bytes(4));
        mkdir($root . '/assets', 0755, true);
        mkdir($root . '/outside', 0755);
        try {
            $this->assertTrue(EvoElementManifestWriter::isInsideAssets($root, $root . '/assets/elements/snippet/Foo'));
            symlink($root . '/outside', $root . '/assets/elements');
            $this->assertFalse(EvoElementManifestWriter::isInsideAssets($root, $root . '/assets/elements/snippet/Foo'));
            unlink($root . '/assets/elements');
            // assets 自体がリンクでも、その実体の中なら内側
            rename($root . '/assets', $root . '/real-assets');
            symlink($root . '/real-assets', $root . '/assets');
            $this->assertTrue(EvoElementManifestWriter::isInsideAssets($root, $root . '/assets/elements/snippet/Foo'));
            unlink($root . '/assets');
            rename($root . '/real-assets', $root . '/assets');
            symlink($root . '/missing', $root . '/assets/elements');
            $this->assertFalse(EvoElementManifestWriter::isInsideAssets($root, $root . '/assets/elements/snippet/Foo'));
        } finally {
            @unlink($root . '/assets/elements');
            @rmdir($root . '/outside');
            @rmdir($root . '/assets');
            @rmdir($root);
        }
    }
}
