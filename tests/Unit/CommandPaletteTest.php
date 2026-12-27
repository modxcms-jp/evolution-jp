<?php

use PHPUnit\Framework\TestCase;

final class CommandPaletteTest extends TestCase
{
    /** 一致の近さは、ID・同じ名前・先頭・途中・そのほかの順。全角と半角、大文字と小文字は区別しない */
    public function testRankOrdersByCloseness(): void
    {
        $this->assertSame(0, CommandPalette::rank('１２', 'news', 12));
        $this->assertSame(1, CommandPalette::rank('NEWS', 'ｎｅｗｓ', 5));
        $this->assertSame(2, CommandPalette::rank('ニュース', 'ニュース一覧', 5));
        $this->assertSame(3, CommandPalette::rank('一覧', 'ニュース一覧', 5));
        $this->assertSame(4, CommandPalette::rank('ニュース 会社', '会社のニュース', 5));
        $this->assertSame(3, CommandPalette::rank('1', 'top1', null));
    }

    public function testTermsSplitOnAnySpace(): void
    {
        $this->assertSame(['会社', 'News'], CommandPalette::terms("\u{3000}会社\u{3000} News "));
        $this->assertSame([], CommandPalette::terms(' '));
    }

    /** 控えはブラウザーから届くので、形の合わないものを読み捨てる */
    public function testParseKeysDropsBrokenKeys(): void
    {
        $this->assertSame([[27, 5], [17, 0]], CommandPalette::parseKeys("27:5,17,x,27:5) OR 1,,-3,27:\n"));
        $this->assertCount(50, CommandPalette::parseKeys(implode(',', range(1, 80))));
    }

    public function testHtmlEscapesValues(): void
    {
        $html = CommandPalette::html([['name' => '<b>"x"', 'note' => '<i>', 'url' => 'index.php?a=1&id=2', 'icon' => '<img alt="">', 'attributes' => ['data-evo-confirm' => '<br>']]]);
        $this->assertStringNotContainsString('<b>', $html);
        $this->assertStringNotContainsString('<i>', $html);
        $this->assertStringContainsString('a=1&amp;id=2', $html);
        $this->assertStringContainsString('data-evo-confirm="&lt;br&gt;"', $html);
    }
}
