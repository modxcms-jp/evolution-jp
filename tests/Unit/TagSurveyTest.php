<?php

use PHPUnit\Framework\TestCase;

/** タグの書き方の診断（#2744） */
class TagSurveyTest extends TestCase
{
    public static function ruleProvider(): array
    {
        return [
            ['<@IF:1>a', ['condition-unpaired']],
            ['[[a<@IF:1>]]<@ENDIF>', ['condition-crossing', 'tag-unclosed']],
            ['<@IF:[*a*]>2>b<@ENDIF>', ['condition-cut']],
            ['<@IF:[*a*]>=2>b<@ENDIF>', ['condition-cut']],
            ['<@IF:1>text <b>c</b><@ENDIF>', []],
            ['<@IF:1><p class="a">b</p><@ENDIF>', []],
            ['<@IF:[*a*]=abc>b<@ENDIF>', ['condition-text']],
            ['<@IF:false>b<@ENDIF>', ['condition-text']],
            ['<@IF:[*a*]==3 and ![*b*]>c<@ENDIF>', []],
            ['<@IF:[*a*]=3>c<@ENDIF>', ['condition-text']],
            ['<@IF:[*a*]!=3>c<@ENDIF>', ['condition-text']],
            ['<@IF:0.0>c<@ENDIF>', ['condition-text']],
            ['<@IF:"[*a*]">c<@ENDIF>', []],
            ['<@IF:[*a*]>"2" and [*b*]>c<@ENDIF>', ['condition-cut']],
            ['<!--@IF:[*a*]>2-->c<!--@ENDIF-->', ['condition-cut']],
            ['<@IF:1>トップ > 会社<@ENDIF> <@IF:1>ul > li {}<@ENDIF> <div<@IF:[*a*]> class="a"><@ELSE>><@ENDIF>', []],
            ['<@if:1>a', ['condition-unpaired']],
            ['a<@ENDIF>', ['condition-unpaired']],
            ['<@IF 1>a', ['condition-unpaired']],
            ['<!--@IF:[*a*]-->c<!--@ENDIF-->', []],
            ['<@IF:[+a+]>b<@ENDIF>', ['condition-placeholder']],
            ['<@IF:[!a!]>b<@ENDIF>', ['condition-uncached']],
            ['<@IF:1>[[a]]<@ENDIF>', []],
            ['<@LITERAL><@IF:1>a<@ENDIF><@ENDLITERAL>', ['literal-condition']],
            ['[[a', ['tag-unclosed']],
            ['/[(]x/; c[(i + 1) % c.length]; a[(x-1)*2]', []],
            ['[*a*b', ['tag-unclosed']],
            ['n=[[1,2],[3]];', ['tag-not-a-name']],
            ['{"a":{{"b":1}}}', ['tag-not-a-name']],
            ['d=[[+a+],[1,2]];', ['tag-not-a-name']],
            ['[*a@next(menuindex,DESC)*]', []],
            ['[[{{a}}?&b=`1`]]', ['tag-name-built']],
            ['[[ a]] [* a *]', ['tag-name-space']],
            ['[! a!]', ['tag-name-space']],
            ['if (a[!b]) {}', ['bang-unpaired']],
            ['[*a:then=`x`{{b}}*]', ['modifier-built']],
            ['[*a:{{b}}*]', ['modifier-built']],
            ['[*a:>`[*b*]`:then=`x`*] [*a:<[*b*]:then=`x`*] [*a:then=<a href="[~1~]">x</a>*]', []],
            ['[*a:then=`{{b}}`:else={{c}}:limit([*d*])*]', []],
            ['[[a?&b=`1`, &c=`2`]]', ['param-comma']],
            ['[[a?&b=`[!c!]`]]', ['uncached-in-cached']],
            ['[!a?&b=`[[c]]`!]', ['cached-in-uncached']],
            ['[!a?&b=`[!c!]`!]', []],
            ['[!a?&b=`{{c?&d=`[!e!]`}}`!]', ['uncached-in-cached']],
            ["[[\$_GET['a']]] {{@FILE:a/b.tpl}} [*pagetitle@alias('x')*] [+@1,2:trim+] [*a|b*] [~[*id*]~] [[日本 語]]", []],
        ];
    }

    /** @dataProvider ruleProvider */
    public function testRules(string $source, array $expected): void
    {
        $rules = array_column(EvoTagSurvey::inspect($source), 'rule');
        sort($rules);
        $this->assertSame($expected, $rules);
    }

    public function testSnippetInBranchOnlyMattersInDocument(): void
    {
        $source = "a\n<@IF:[[b]]>\n[[c]]<@ENDIF>";
        $this->assertSame([], EvoTagSurvey::inspect($source));
        $this->assertSame([
            ['rule' => 'branch-snippet', 'line' => 2, 'excerpt' => '[[b]]'],
            ['rule' => 'branch-snippet', 'line' => 3, 'excerpt' => '[[c]]'],
        ], EvoTagSurvey::inspect($source, true));
    }

    public function testLineIsWhereTheTagIs(): void
    {
        $finding = EvoTagSurvey::inspect("a\n\n[[b\n<@IF:1>\n]]<@ENDIF>");
        $this->assertSame(['tag-unclosed' => 3, 'condition-crossing' => 5], array_column($finding, 'line', 'rule'));
    }

    public function testEveryRuleIsDescribedAndTested(): void
    {
        $tested = array_merge(['branch-snippet'], ...array_column(self::ruleProvider(), 1));
        $this->assertSame([], array_diff(array_keys(EvoTagSurvey::RULES), $tested));
        $this->assertSame([], array_diff($tested, array_keys(EvoTagSurvey::RULES)));
    }
}
