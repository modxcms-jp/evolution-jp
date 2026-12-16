<?php

use PHPUnit\Framework\TestCase;

/**
 * 旧い言語の名前から言語のコードへの読み替え（#2278）
 */
final class LegacyLanguageCodeTest extends TestCase
{
    /**
     * @dataProvider names
     */
    public function testLegacyLanguageCode($name, string $expected): void
    {
        $this->assertSame($expected, legacy_language_code($name));
    }

    public static function names(): array
    {
        return [
            'japanese-utf8' => ['japanese-utf8', 'ja'],
            'japanese-euc' => ['japanese-euc', 'ja'],
            'english' => ['english', 'en'],
            'case insensitive' => ['Japanese-UTF8', 'ja'],
            'code is not legacy' => ['ja', ''],
            'unknown' => ['german', ''],
            'empty' => ['', ''],
            'null' => [null, ''],
            'array' => [[], ''],
        ];
    }

    public function testSnippetLanguageParamPassesThroughNonLegacy(): void
    {
        $this->assertSame('ja', snippet_language_param('ja', 'Ditto'));
        $this->assertSame('german', snippet_language_param('german', 'eForm'));
        $this->assertNull(snippet_language_param(null, 'eForm'));
    }
}
