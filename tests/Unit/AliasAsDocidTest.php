<?php

use PHPUnit\Framework\TestCase;

/**
 * #2377: エイリアスの重複の確かめ（DocAPI::findDuplicateAlias()）が、エイリアスが空の文書の URL と重なるとみなすのは、
 * URL を文書に結びつける側（DocumentParser::getIdFromUriPath()）が ID として探すエイリアスだけ。
 * 「31-foo」を文字列のまま id と比べると、DB が先頭の数字に読み替えて文書 31 と重なるとみなしていた
 */
final class AliasAsDocidTest extends TestCase
{
    /**
     * @dataProvider aliases
     */
    public function testAliasAsDocid($alias, int $expected): void
    {
        $this->assertSame($expected, alias_as_docid($alias));
    }

    public static function aliases(): array
    {
        return [
            '数字だけ' => ['31', 31],
            '1 桁' => ['1', 1],
            'int' => [24, 24],
            '数字のあとに文字' => ['31-foo', 0],
            '先頭が 0' => ['031', 0],
            '0' => ['0', 0],
            '空' => ['', 0],
            '文字だけ' => ['news', 0],
            '前後の空白' => [' 31', 0],
            '末尾の改行' => ["31\n", 0],
            '20 桁（int に収まらない）' => ['12345678901234567890', 0],
            '負の数' => ['-31', 0],
            '小数' => ['31.5', 0],
        ];
    }
}
