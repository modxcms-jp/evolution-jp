<?php

use PHPUnit\Framework\TestCase;

final class ElementManifestTest extends TestCase
{
    /**
     * @dataProvider validPaths
     */
    public function testValidPaths(string $path): void
    {
        $this->assertTrue(EvoElementManifest::isValidPath($path));
    }

    public static function validPaths(): array
    {
        return [['assets/snippets/foo/manifest.json'], ['assets/plugins/a/b/manifest.json']];
    }

    /**
     * @dataProvider invalidPaths
     */
    public function testInvalidPaths(string $path): void
    {
        $this->assertFalse(EvoElementManifest::isValidPath($path));
    }

    public static function invalidPaths(): array
    {
        return [
            'outside assets' => ['manager/foo/manifest.json'],
            'parent traversal' => ['assets/snippets/../../manager/manifest.json'],
            'dot segment' => ['assets/./foo/manifest.json'],
            'empty segment' => ['assets/snippets//manifest.json'],
            'backslash' => ['assets\\snippets\\manifest.json'],
            'control char' => ["assets/snippets/f\x00o/manifest.json"],
            'other file name' => ['assets/snippets/foo/other.json'],
            'no directory' => ['assets/manifest.json'],
            'too long' => ['assets/' . str_repeat('a', 250) . '/manifest.json'],
        ];
    }

    /**
     * @dataProvider legacyVersions
     */
    public function testNormalizeVersion(string $legacy, string $expected): void
    {
        $this->assertSame($expected, EvoElementManifest::normalizeVersion($legacy));
    }

    public static function legacyVersions(): array
    {
        return [
            'pads missing digits' => ['1.2', '1.2.0'],
            'major only' => ['3', '3.0.0'],
            'v prefix' => ['v1.0.1', '1.0.1'],
            'r suffix becomes build' => ['2.1.4r2', '2.1.4+r2'],
            'leading zeros' => ['1.02.003', '1.2.3'],
            'prerelease kept' => ['1.0.0-beta.1', '1.0.0-beta.1'],
            'not a version' => ['latest', ''],
            'garbage after number' => ['1.0 final', ''],
        ];
    }

    public function testSplitDescriptionVersion(): void
    {
        $this->assertSame(
            ['version' => '1.2.0', 'description' => '説明文'],
            EvoElementManifest::splitDescriptionVersion('<strong>1.2</strong> 説明文')
        );
        $this->assertSame(
            ['version' => '', 'description' => '説明だけ'],
            EvoElementManifest::splitDescriptionVersion('説明だけ')
        );
        $this->assertSame(
            ['version' => '', 'description' => '<strong>太字</strong> 説明'],
            EvoElementManifest::splitDescriptionVersion('<strong>太字</strong> 説明')
        );
    }

    public function testPropertyNames(): void
    {
        $this->assertTrue(EvoElementManifest::isPropertyName('limit'));
        $this->assertTrue(EvoElementManifest::isPropertyName('tpl_row.1'));
        $this->assertFalse(EvoElementManifest::isPropertyName('1limit'));
        $this->assertFalse(EvoElementManifest::isPropertyName('a b'));
        $this->assertFalse(EvoElementManifest::isPropertyName(''));
        $this->assertFalse(EvoElementManifest::isPropertyName(str_repeat('a', EvoElementManifest::propertyNameMaxLength() + 1)));
    }

    public function testSchemaOnlyUsesKeywordsTheValidatorReads(): void
    {
        EvoJsonSchemaLite::assertSupported(EvoElementManifest::schema());
        $this->assertContains('string', EvoElementManifest::propertyTypes());
    }

    public function testNormalizePropertyDropsOptionsForNonListTypes(): void
    {
        $out = EvoElementManifest::normalizeProperty(['type' => 'string', 'options' => ['a'], 'placeholder' => 'p']);
        $this->assertSame([], $out['options']);
        $this->assertSame('p', $out['placeholder']);
        $withDefault = EvoElementManifest::normalizeProperty(['type' => 'string', 'default' => 'x', 'placeholder' => 'p']);
        $this->assertArrayNotHasKey('placeholder', $withDefault);
        $this->assertSame('x', $withDefault['default']);
    }

    /**
     * DB に登録されているバージョンには、旧い雛形から移した形（2.1.4+r2・直せなかった文字列・空）もある
     *
     * @dataProvider registeredVersions
     */
    public function testEventsAddedAfter(string $registered, string $since, bool $added): void
    {
        $manifest = EvoElementManifest::fromArray([
            'schemaVersion' => 1, 'name' => 'a/p', 'type' => 'plugin', 'elementName' => 'P', 'version' => '9.0.0',
            'events' => ['OnA', 'OnB'], 'eventsSince' => ['OnB' => $since],
        ]);
        $this->assertSame($added ? ['OnB'] : [], $manifest->eventsAddedAfter($registered));
    }

    public static function registeredVersions(): array
    {
        return [
            '前のバージョン' => ['1.0.9', '1.1.0', true],
            '同じバージョン' => ['1.1.0', '1.1.0', false],
            '後のバージョン' => ['1.10.0', '1.9.0', false],
            '空' => ['', '1.1.0', true],
            'リビジョンつき（前）' => ['1.1.9+r1', '1.3.0', true],
            'リビジョンつき（後）' => ['1.5.5+r7', '1.5.1', false],
            '開発中の版' => ['0.3.10+r2dev', '0.3.10', true],
            '4 桁' => ['1.3.4.1', '1.3.4', false],
        ];
    }

    public function testFromArrayRejectsABrokenManifestWithLocatedErrors(): void
    {
        try {
            EvoElementManifest::fromArray(['name' => 1]);
            $this->fail('例外になるはず');
        } catch (EvoElementManifestException $e) {
            $this->assertNotEmpty($e->errors());
            $this->assertArrayHasKey('path', $e->errors()[0]);
            $this->assertArrayHasKey('message', $e->errors()[0]);
        }
    }

    public function testFromArrayRejectsAnInvalidPath(): void
    {
        $this->expectException(EvoElementManifestException::class);
        EvoElementManifest::fromArray([], '../manifest.json');
    }
}
