<?php

use PHPUnit\Framework\TestCase;

/** タグの構文の解析（#2744）。記号の組み方は、今のパーサーの記録（.github/validation/tag-regression/）にそろえる */
class TagSyntaxTest extends TestCase
{
    // 節を読みやすい形にする。タグは「種類<中身>」、条件分岐は「if<条件?本体|条件?本体>」、ほかは「種類」
    private static function shape(string $source, array $nodes): string
    {
        $shape = '';
        foreach ($nodes as $node) {
            if ($node['type'] === 'text') {
                $shape .= substr($source, $node['start'], $node['end'] - $node['start']);
            } elseif ($node['type'] === 'tag') {
                $shape .= $node['kind'] . '<' . self::shape($source, $node['children']) . '>';
            } elseif ($node['type'] === 'if') {
                $shape .= 'if<' . implode('|', array_map(static function ($branch) use ($source) {
                    $condition = $branch['condition'] === null ? '' : self::shape($source, $branch['condition']) . '?';
                    return $condition . self::shape($source, $branch['children']);
                }, $node['branches'])) . '>';
            } else {
                $shape .= "({$node['type']})";
            }
        }
        return $shape;
    }

    public static function shapeProvider(): array
    {
        return [
            '種類' => ['[*a*][(b)]{{c}}[[d]][!e!][+f+][~1~]', 'field<a>setting<b>chunk<c>snippet<d>uncached<e>placeholder<f>link<1>'],
            '入れ子' => ['[[a?&v=`{{b?&w=`[*c*]`}}`]]', 'snippet<a?&v=`chunk<b?&w=`field<c>`>`>'],
            '閉じの無い開き' => ['[[a [*b*]', '[[a field<b>'],
            '内側の閉じの無い開き' => ['[[a {{b]] c', 'snippet<a {{b> c'],
            '開きの無い閉じ' => ['a]] *] }}', 'a]] *] }}'],
            '] が 3 つ' => ['[[a?&b=[1]]]', 'snippet<a?&b=[1]>'],
            '[ と ] が 3 つ' => ['[[[a]]]', 'snippet<[a]>'],
            '] が 4 つ' => ['[[a?&b=[[c]]]]', 'snippet<a?&b=snippet<c>>'],
            '名前が ] だけ' => ['[[]]]', 'snippet<]>'],
            '] が 5 つ' => ['[[a]]]]]', 'snippet<a>]]]'],
            '配列の中のタグ' => ['[[+a+],1] [[+c:d=`[*e*]`+],[*f*]]', '[placeholder<a>,1] [placeholder<c:d=`field<e>`>,field<f>]'],
            '配列の終わりが ]]' => ['[[+a:b=`[*c*]`+],[+d+]]', 'snippet<+a:b=`field<c>`+],[+d+>'],
            '[[+a+]]' => ['[[+a+]]', 'snippet<+a+>'],
            '[[*a*]]' => ['[[*a*]] [[(b)]]', '[field<a>] [setting<b>]'],
            '閉じの前の記号' => ['[+ [[a?&v=1+]] +]', 'placeholder< snippet<a?&v=1+> >'],
            'CSS の ;}}' => ['@media{a{b:c;}} {{d}}', '@media{a{b:c;}} chunk<d>'],
            '空の {{}}' => ['{{}}{{a}}', '{{}}chunk<a>'],
            '開きの後ろの空白' => ['{{a?&b=`{{ c }}`}}', 'chunk<a?&b=`{{ c }}`>'],
            'エスケープ' => ['\[\[a\]\] \[\*b\*\]', '\[\[a\]\] \[\*b\*\]'],
            'リテラル' => ['<@LITERAL>[[a]]<@ENDLITERAL>[[b]]', '(literal)snippet<b>'],
            '閉じの無いリテラル' => ['<@LITERAL>[[a]]', '<@LITERAL>snippet<a>'],
            '消すコメント' => ['<!--@IGNORE-->[[a]]<!--@ENDIGNORE-->b<!--@IGNORE:BEGIN-->c<!--@IGNORE:END-->', '(ignore)b(ignore)'],
            'CDATA' => ['<![CDATA[[*a*]{{b}}]]>[[c]]', '<![CDATA[field<a>chunk<b>]]>snippet<c>'],
            'CDATA の中のスニペットと >' => ['<![CDATA[if([[a]]>0){}]]>[[b]]', '<![CDATA[if(snippet<a>>0){}]]>snippet<b>'],
            'CDATA の中の閉じの無い開き' => ['<![CDATA[a[[b]]> [[c]]', '<![CDATA[a[[b]]> snippet<c>'],
            '引数の CDATA' => ['[[a?&v=`<![CDATA[x]]>`]]', 'snippet<a?&v=`<![CDATA[x]]>`>'],
            'スニペットで終わる CDATA' => ['<![CDATA[[[a]]]]>', '<![CDATA[snippet<a>]]>'],
            '条件分岐' => ['<@IF:[*a*]>b<@ELSEIF:2>c<@ELSE>[[d]]<@ENDIF>e', 'if<field<a>?b|2?c|snippet<d>>e'],
            '条件分岐の入れ子' => ['<@IF:1><@IF:0>a<@ENDIF>b<@ENDIF>', 'if<1?if<0?a>b>'],
            'コメントの条件分岐' => ['<!--@IF:1-->a<!--@ELSE-->b<!--@ENDIF-->', 'if<1?a|b>'],
            '小文字の条件分岐' => ['<@if:1>a<@endif>', '<@if:1>a<@endif>'],
            '大文字と小文字の条件分岐' => ['<@IF:1>a<@endif>', 'if<1?a>'],
            '閉じの無い条件分岐' => ['a<@IF:1>b <@IF:0>c<@ENDIF>', 'a<@IF:1>b if<0?c>'],
            '条件の > が無い' => ['a<@IF:1 b<@ENDIF> c', 'a<@IF:1 b<@ENDIF> c'],
            '余分な <@ELSE>' => ['<@IF:0>a<@ELSE>b<@ELSE>c<@ENDIF>', 'if<0?a|b<@ELSE>c>'],
            '引数の中の条件分岐' => ['[[a?&v=`<@IF:1>b<@ENDIF>`]]', 'snippet<a?&v=`if<1?b>`>'],
            '枝をまたぐタグ' => ['[[a<@IF:1>]]<@ENDIF>]]', 'snippet<aif<1?]]>>'],
        ];
    }

    /** @dataProvider shapeProvider */
    public function testShape(string $source, string $expected): void
    {
        $this->assertSame($expected, self::shape($source, (new EvoTagSyntax($source))->nodes));
    }

    public static function problemProvider(): array
    {
        return [
            ['[[a {{b]] [*c', [['unclosed', 'chunk', 4], ['unclosed', 'field', 10]]],
            ['a[!b] c', [['unclosed', 'uncached', 1]]],
            ['a!] {{ b', [['unopened', 'uncached', 1]]],
            ['[[a<@IF:1>]]<@ENDIF>', [['unclosed', 'snippet', 0], ['crossing', 'snippet', 10]]],
            ['<@IF:1>a<@ENDIF><@ENDIF>', [['condition', 'if', 16]]],
            ['<@if:1>a<@endif>', [['condition', 'if', 0], ['condition', 'if', 8]]],
            ['[[+a+],1]', []],
        ];
    }

    /** @dataProvider problemProvider */
    public function testProblems(string $source, array $expected): void
    {
        $problems = array_map(static function ($problem) {
            return [$problem['problem'], $problem['kind'], $problem['start']];
        }, (new EvoTagSyntax($source))->problems);
        $this->assertSame($expected, $problems);
    }

    public static function callProvider(): array
    {
        return [
            ['[[a]]', ['a', null, null]],
            ['[[a:trim:limit(`1?&2`)?&b=`1`]]', ['a', ':trim:limit(`1?&2`)', '?&b=`1`']],
            ['{{@FILE:x/y.tpl:trim?&a=`1`}}', ['@FILE:x/y.tpl', ':trim', '?&a=`1`']],
            ['[[a &b=`1`]]', ['a ', null, '&b=`1`']],
            ['[*a:then=`?`:else=`&`*]', ['a', ':then=`?`:else=`&`', null]],
            ['[[a?&b=`[*c:trim*]`]]', ['a', null, "?&b=`" . str_repeat("\x01", 10) . '`']],
        ];
    }

    /** @dataProvider callProvider */
    public function testCall(string $source, array $expected): void
    {
        $syntax = new EvoTagSyntax($source);
        $this->assertSame($expected, array_values($syntax->call($syntax->nodes[0])));
    }

    // 節の位置が隙間なく続き、つなぐと元の文字列に戻る
    private function assertTiles(array $nodes, int $from, int $to, string $source): void
    {
        foreach ($nodes as $node) {
            $this->assertSame($from, $node['start'], $source);
            $from = $node['end'];
            if ($node['type'] === 'tag') {
                $this->assertTiles($node['children'], $node['start'] + 2, $node['end'] - 2, $source);
            } elseif ($node['type'] === 'if') {
                foreach ($node['branches'] as $i => $branch) {
                    $last = $branch['children'] ? end($branch['children'])['end'] : $branch['bodyStart'];
                    $this->assertTiles($branch['children'], $branch['bodyStart'], $last, $source);
                    $next = $node['branches'][$i + 1]['start'] ?? null;
                    if ($next !== null) {
                        $this->assertSame($next, $last, $source);
                    } else {
                        $this->assertStringContainsStringIgnoringCase('ENDIF', substr($source, $last, $node['end'] - $last), $source);
                    }
                }
            }
        }
        $this->assertSame($to, $from, $source);
    }

    public function testAnyInputGoesBackToTheSource(): void
    {
        $parts = [
            '[[', ']]', '[*', '*]', '[(', ')]', '{{', '}}', '[!', '!]', '[+', '+]', '[~', '~]', '[', ']', '>', '{{ ', ' }}', ';', '`',
            '<@IF:', '<@IF:1>', '<@ELSEIF:0>', '<@ELSE>', '<@ENDIF>', '<@if:1>', '<!--@IF:1-->', '<!--@ENDIF-->', '<@ENDIF-->',
            '<@LITERAL>', '<@ENDLITERAL>', '<!--@IGNORE-->', '<!--@ENDIGNORE-->', '<![CDATA[', ']]>', 'a', '?&b=', ':', "\n", '日',
        ];
        mt_srand(2744);
        for ($i = 0; $i < 20000; $i++) {
            $source = '';
            for ($n = mt_rand(1, 14); $n > 0; $n--) {
                $source .= $parts[mt_rand(0, count($parts) - 1)];
            }
            $syntax = new EvoTagSyntax($source);
            $this->assertTiles($syntax->nodes, 0, strlen($source), $source);
            EvoTagSurvey::inspect($source, true);
        }
    }

    public static function longInputProvider(): array
    {
        return [
            '並んだタグ' => ['[[a?&v=`[*b*]`]] '],
            '閉じの無い開き' => ['[[a {{b '],
            '閉じの無い開きと、組になるタグ' => ['[[a [*b*] '],
            '開きの無い閉じ' => ['}} ]] '],
            '閉じの無い条件分岐' => ['<@IF:1 '],
            '条件分岐' => ['<@IF:[*a*]>[[b<@ELSE>c]]<@ENDIF>'],
            'CDATA' => ['<![CDATA[[[a]]>'],
            '] だけ' => [']'],
            '配列の中のタグ' => ['[[+a+],1],'],
            '閉じの無いリテラル' => ['<@LITERAL>a'],
        ];
    }

    /**
     * 長さが 8 倍になっても、かかる時間がおよそ比例する（2 乗なら 64 倍）
     *
     * @dataProvider longInputProvider
     */
    public function testTimeIsInProportionToTheLength(string $unit): void
    {
        $measure = static function (int $count) use ($unit): float {
            $source = str_repeat($unit, $count);
            $best = INF;
            for ($i = 0; $i < 3; $i++) {
                $start = microtime(true);
                new EvoTagSyntax($source);
                $best = min($best, microtime(true) - $start);
            }
            return $best;
        };
        $this->assertLessThan(30, $measure(16000) / $measure(2000));
    }
}
