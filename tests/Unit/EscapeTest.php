<?php

use PHPUnit\Framework\TestCase;

/**
 * 出力のエスケープ。#1155・#1169〜#1171・#1181（JS への埋め込み）と #1183（HTML の属性）で、
 * 言語ファイルやテーマの値に " ' \ < & が入ると構文が壊れた
 */
final class EscapeTest extends TestCase
{
    /** 期待値の \\uXXXX を、書きやすい @uXXXX から作る */
    private function u(string $expected): string
    {
        return str_replace('@u', '\\u', $expected);
    }

    public function testJsLiteralQuotesAreNotRawInsideTheLiteral(): void
    {
        $literal = js_literal('say "hi" & \'bye\' \\ end');
        $this->assertSame($this->u('"say @u0022hi@u0022 @u0026 @u0027bye@u0027 \\\\ end"'), $literal);
        $body = substr($literal, 1, -1);
        $this->assertSame(0, preg_match('/(?<!\\\\)["\']/', $body));
    }

    public function testJsLiteralCannotCloseScriptElement(): void
    {
        $literal = js_literal('</script><script>alert(1)</script>');
        $this->assertStringNotContainsString('<', $literal);
        $this->assertStringNotContainsString('>', $literal);
        $this->assertSame($this->u('"@u003C\\/script@u003E@u003Cscript@u003Ealert(1)@u003C\\/script@u003E"'), $literal);
    }

    public function testJsLiteralKeepsNewlineAsEscapeAndJapaneseAsIs(): void
    {
        $this->assertSame('"削除しますか？\n本当に"', js_literal("削除しますか？\n本当に"));
    }

    public function testJsLiteralDecodesBackToTheOriginalValue(): void
    {
        $value = "a\"b'c\\d\n</script>&あ";
        $this->assertSame($value, json_decode(js_literal($value)));
    }

    public function testJsLiteralAlwaysReturnsAQuotedString(): void
    {
        $this->assertSame('""', js_literal(null));
        $this->assertSame('""', js_literal(''));
        $this->assertSame('"123"', js_literal(123));
        $this->assertSame('"NAN"', js_literal(NAN));
    }

    public function testJsLiteralReplacesInvalidUtf8(): void
    {
        $literal = js_literal("ok\xFF\xFEend");
        $this->assertNotSame('""', $literal);
        $this->assertTrue(mb_check_encoding($literal, 'UTF-8'));
        $this->assertStringStartsWith('"ok', $literal);
        $this->assertStringEndsWith('end"', $literal);
    }

    public function testJsValueEscapesInsideArraysAndKeys(): void
    {
        $json = js_value(['</script>' => ['"', "'", '&'], 'n' => 1, 'b' => true, 'z' => null]);
        $this->assertStringNotContainsString('<', $json);
        $this->assertStringNotContainsString('>', $json);
        $this->assertStringNotContainsString("'", $json);
        $this->assertSame(
            ['</script>' => ['"', "'", '&'], 'n' => 1, 'b' => true, 'z' => null],
            json_decode($json, true)
        );
    }

    public function testJsValueReturnsNullWhenEncodingFails(): void
    {
        $this->assertSame('null', js_value(INF));
    }

    public function testHscEscapesQuotesOfBothKinds(): void
    {
        $this->assertSame('&quot;a&quot; &#039;b&#039; &lt;i&gt; &amp;', hsc('"a" \'b\' <i> &'));
    }

    public function testHscNormalizesNonStrings(): void
    {
        $this->assertSame('', hsc(null));
        $this->assertSame('', hsc());
        $this->assertSame('1', hsc(true));
        $this->assertSame('', hsc(false));
        $this->assertSame('12', hsc(12));
    }

    public function testHscEscapesArraysRecursively(): void
    {
        $this->assertSame(['a' => '&lt;', 'b' => ['&quot;']], hsc(['a' => '<', 'b' => ['"']]));
    }

    public function testHscSubstitutesInvalidUtf8AndHonorsDoubleEncode(): void
    {
        $this->assertNotSame('', hsc("a\xFFb"));
        $this->assertSame('&amp;amp;', hsc('&amp;'));
        $this->assertSame('&amp;', hsc('&amp;', ENT_QUOTES | ENT_SUBSTITUTE | ENT_HTML401, null, false));
    }

    public function testHscForTplHidesTemplateTags(): void
    {
        $out = hsc_for_tpl('[+name+] [[snippet]] {{chunk}} [*field*] [(setting)] [!x!]');
        foreach (['[', ']', '{', '}'] as $char) {
            $this->assertStringNotContainsString($char, $out);
        }
        $this->assertSame('&#91;+name+&#93; &#91;&#91;snippet&#93;&#93; &#123;&#123;chunk&#125;&#125; &#91;*field*&#93; &#91;(setting)&#93; &#91;!x!&#93;', $out);
    }

    public function testHscForTplStillEscapesHtml(): void
    {
        $this->assertSame('&quot;&lt;b&gt;&quot; &amp;', hsc_for_tpl('"<b>" &'));
    }

    public function testHscForTplDecodesBackToTheOriginalInABrowser(): void
    {
        $value = '[+a+] {{b}} "q" <i> & \'s\'';
        $this->assertSame($value, html_entity_decode(hsc_for_tpl($value), ENT_QUOTES | ENT_HTML401, 'UTF-8'));
    }
}
