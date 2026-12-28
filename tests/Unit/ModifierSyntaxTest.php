<?php

use PHPUnit\Framework\TestCase;

/** 修飾子の列の構文の解析（#2461）。期待値は今の出力の記録 */
class ModifierSyntaxTest extends TestCase
{
    // 引数の外のタグとして展開した文字列
    private $expanded = [];

    private function syntax(array $tags = [], int $limit = 10): ModifierSyntax
    {
        return new ModifierSyntax(function ($tag) use ($tags) {
            $this->expanded[] = $tag;
            return $tags[$tag] ?? $tag;
        }, $limit);
    }

    // 組を [名前, 引数] にそろえる（debuginfo は比べない）
    private static function pairs(array $result): array
    {
        return array_map(function ($a) {
            return [$a['cmd'], $a['opt']];
        }, $result);
    }

    public static function modifierProvider(): array
    {
        return [
            '名前だけ' => [':trim', [['trim', '']]],
            '名前の列' => [':strip_tags:ucase', [['strip_tags', ''], ['ucase', '']]],
            'バッククォート' => [':then=`a:b)`:else=`E`', [['then', 'a:b)'], ['else', 'E']]],
            '二重引用符' => [':then="a`b":else="E"', [['then', 'a`b'], ['else', 'E']]],
            '引用符' => [":then='a:b':ucase", [['then', 'a:b'], ['ucase', '']]],
            '区切りなしの =' => [':then=a b:else=E', [['then', 'a b'], ['else', 'E']]],
            '区切りなしの括弧' => [':limit(10):ucase', [['limit', '10'], ['ucase', '']]],
            '区切りなしの括弧の中の ]' => [':limit([(x)]):ucase', [['limit', '[(x)]'], ['ucase', '']]],
            '括弧と区切り' => [':limit(`1,):2`):ucase', [['limit', '1,):2'], ['ucase', '']]],
            '括弧と引用符' => [":replace('a)b,c'):trim", [['replace', 'a)b,c'], ['trim', '']]],
            '閉じの無い区切り' => [':then=`a:ucase', [['then', '`a'], ['ucase', '']]],
            '閉じの無い括弧' => [':limit(10', [['limit', '']]],
            '引数の中のタグのバッククォート' => [':then=`[*b:gt=`9`:show*]`:else=`E`', [['then', '[*b:gt=`9`:show*]'], ['else', 'E']]],
            '引数の中のタグの閉じ括弧' => [':replace(Out,[*b:limit(2)*]):trim', [['replace', 'Out,[*b:limit(2)*]'], ['trim', '']]],
            '区切りなしの引数の中のタグの :' => [':then=a:else=[*longtitle:ucase*]', [['then', 'a'], ['else', '[*longtitle:ucase*]']]],
            '閉じない開き' => [':then=`[*b`:else=`E`', [['then', '[*b'], ['else', 'E']]],
            '正規表現の [+-]' => [':regex=`[+-]`:then=`y`', [['regex', '[+-]'], ['then', 'y']]],
            '正規表現の [(]' => [':regex=`[(]`:then=`y`', [['regex', '[(]'], ['then', 'y']]],
            '足し算' => [':+3', [['math', '%s+3']]],
            '掛け算' => [':*2:ucase', [['math', '%s*2'], ['ucase', '']]],
            '以上' => [':>=`5`:then=`y`', [['>=', '5'], ['then', 'y']]],
            '等しくない' => [':!=`5`:then=`y`', [['!=', '5'], ['then', 'y']]],
            '等しい（==）' => [':==`5`', [['==', '5']]],
            '等しくない（<>）' => [':<>`5`', [['<>', '5']]],
            '以下でない' => [':!<=`5`:then=`y`', [['!<=', '5'], ['then', 'y']]],
            '以上でない' => [':!>=5', [['!>=', '5']]],
            '未満でない' => [':!<(5)', [['!<', '5']]],
            '括弧の比較' => [':<=(`5`):show', [['<=', '5'], ['show', '']]],
            '割り算の形の数字（前の数字は落ちる）' => [':1/5', [['math', '%s/5']]],
            '空' => ['', []],
            ': だけ' => [':', []],
            ': の列' => [':::', []],
        ];
    }

    /** @dataProvider modifierProvider */
    public function testSplit(string $modifiers, array $expected): void
    {
        $this->assertSame($expected, self::pairs($this->syntax()->split($modifiers)));
    }

    public function testTagOutsideArgumentsIsExpanded(): void
    {
        $result = $this->syntax(['{{mods}}' => ':else=`n`'])->split(':then=`y`{{mods}}:trim');

        $this->assertSame([['then', 'y'], ['else', 'n'], ['trim', '']], self::pairs($result));
        $this->assertSame(['{{mods}}'], $this->expanded);
    }

    public function testTagInsideArgumentIsNotExpanded(): void
    {
        $result = $this->syntax(['{{a}}' => 'X'])->split(':then=`{{a}}`');

        $this->assertSame([['then', '{{a}}']], self::pairs($result));
        $this->assertSame([], $this->expanded);
    }

    public function testExpansionStopsAtLimit(): void
    {
        $result = $this->syntax(['{{self}}' => '{{self}}x'], 3)->split(':{{self}}');

        $this->assertSame([['{{self}}xxx', '']], self::pairs($result));
        $this->assertCount(3, $this->expanded);
    }

    public function testUnchangedTagIsReadAsText(): void
    {
        $result = $this->syntax()->split(':{{none}}:trim');

        $this->assertSame([['{{none}}', ''], ['trim', '']], self::pairs($result));
    }
}
