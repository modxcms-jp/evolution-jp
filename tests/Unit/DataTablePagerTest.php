<?php

use PHPUnit\Framework\TestCase;

final class DataTablePagerTest extends TestCase
{
    public function testRequestedPageIsClampedToRange(): void
    {
        // 45 件・20 件ずつで 3 ページ
        $cases = [[0, 1, 0], [-1, 1, 0], [1, 1, 0], [2, 2, 20], [3, 3, 40], [4, 3, 40], [999, 3, 40]];
        foreach ($cases as [$requested, $page, $offset]) {
            $pager = new DataTablePager(45, 20, $requested);
            $this->assertSame($page, $pager->page(), "page {$requested}");
            $this->assertSame($offset, $pager->offset(), "offset {$requested}");
            $this->assertSame(20, $pager->limit());
        }
    }

    public function testEmptyAndUnpaged(): void
    {
        $this->assertSame(1, (new DataTablePager(0, 20, 999))->page());
        $pager = new DataTablePager(45, 0, 999);
        $this->assertSame(1, $pager->page());
        $this->assertSame(0, $pager->limit());
        $this->assertSame(0, $pager->offset());
    }
}
