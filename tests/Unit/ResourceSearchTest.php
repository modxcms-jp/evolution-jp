<?php

use PHPUnit\Framework\TestCase;

final class ResourceSearchTest extends TestCase
{
    /** 空の条件は残さず、0（テンプレートなし）は条件として残す */
    public function testParamsDropsEmptyValues(): void
    {
        $search = new ResourceSearch(['q' => 'a', 'also_content' => '', 'parent' => '0']);
        $this->assertSame(['q' => 'a', 'parent' => '0'], $search->params());
        $this->assertSame('', $search->param('status'));
    }

    /** 語で分けてからエスケープするので、&amp; の中の語には当たらない。除く語は太字にしない */
    public function testHighlightEscapesAroundTerms(): void
    {
        $search = new ResourceSearch(['q' => 'amp -tail']);
        $this->assertSame('&lt;i&gt; &amp; <b>AMP</b> tail', $search->highlight('<i> & AMP tail'));
    }

    public function testSnippetPrefersDescription(): void
    {
        $row = ['description' => ' 説明 ', 'content_head' => '本文'];
        $this->assertSame('説明', (new ResourceSearch(['q' => '本文']))->snippet($row));
    }

    /** 本文は HTML と MODX のタグを外し、探した語の前後を切り出す */
    public function testSnippetCutsAroundTerm(): void
    {
        $row = ['description' => '', 'content_head' => '<style>x</style><p>' . str_repeat('あ', 200) . '目的' . str_repeat('い', 200) . '</p>[[Ditto? &id=`1`]]'];
        $snippet = (new ResourceSearch(['q' => '目的']))->snippet($row);
        $this->assertSame('…' . str_repeat('あ', 40) . '目的' . str_repeat('い', 98) . '…', $snippet);
        $this->assertSame('A & B', (new ResourceSearch([]))->snippet(['description' => '', 'content_head' => "<b>A</b>\n&amp; [*tv*]{{chunk}} B"]));
    }

    /** 1 行の抜粋は、語のある所だけ。題名と同じ文は繰り返さない */
    public function testExcerptShowsWhereTermIsFound(): void
    {
        $search = new ResourceSearch(['q' => '目的']);
        $row = ['pagetitle' => '目的', 'longtitle' => '目的', 'description' => '説明', 'content_head' => '<p>' . str_repeat('あ', 20) . '目的です</p>'];
        $this->assertSame('…' . str_repeat('あ', 8) . '目的です', $search->excerpt($row));
        $this->assertSame('', $search->excerpt(['content_head' => ''] + $row));
        $this->assertSame('長い目的', $search->excerpt(['longtitle' => '長い目的'] + $row));
    }

    /** 条件の日付は YYYY-MM-DD。存在しない日と、時刻の数値に見える数字だけの入力は受け付けない */
    public function testNormalizeDateAcceptsIsoDate(): void
    {
        $this->assertSame('2027-01-03', ResourceSearchQuery::normalizeDate('2027-01-03'));
        foreach (['', '20270103'] as $value) {
            $this->assertSame('', ResourceSearchQuery::normalizeDate($value), $value);
        }
        foreach (['2027-02-30', '2027-13-01', "2027-01-03\n", '2027/01/03'] as $value) {
            $this->assertFalse(ResourceSearchQuery::isDate($value), $value);
        }
    }
}
