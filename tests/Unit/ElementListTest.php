<?php

use PHPUnit\Framework\TestCase;

final class ElementListTest extends TestCase
{
    public function testEveryTypeHasCommonSortKeys(): void
    {
        foreach (EvoElementTypes::listTypes() as $type) {
            $keys = array_keys(EvoElementList::sortColumns($type));
            foreach (['id', 'name', 'category'] as $key) {
                $this->assertContains($key, $keys, $type);
            }
        }
    }

    public function testRankSortKeyIsOnlyTmplvar(): void
    {
        foreach (EvoElementTypes::listTypes() as $type) {
            $this->assertSame(
                $type === 'tmplvar',
                array_key_exists('rank', EvoElementList::sortColumns($type)),
                $type
            );
        }
    }

    public function testStatusSortKeyIsOnlyPluginAndChunk(): void
    {
        foreach (EvoElementTypes::listTypes() as $type) {
            $this->assertSame(
                in_array($type, ['plugin', 'chunk'], true),
                array_key_exists('status', EvoElementList::sortColumns($type)),
                $type
            );
        }
    }

    public function testDefaultOrderWhenOrderbyIsNotAllowed(): void
    {
        foreach (['', 'bogus', 'name;DROP', 'rank'] as $orderby) {
            $this->assertSame(
                'category ASC, name ASC, e.id ASC',
                EvoElementList::orderBy('chunk', $orderby, 'desc'),
                $orderby
            );
        }
        $this->assertSame(
            'category ASC, e.rank ASC, name ASC, e.id ASC',
            EvoElementList::orderBy('tmplvar', '', 'asc')
        );
    }

    public function testOrderDirectionAppliesToFirstExpressionOnly(): void
    {
        $this->assertSame('name ASC, e.id ASC', EvoElementList::orderBy('chunk', 'name', 'asc'));
        $this->assertSame('name DESC, e.id ASC', EvoElementList::orderBy('chunk', 'name', 'desc'));
        $this->assertSame('e.id DESC', EvoElementList::orderBy('chunk', 'id', 'desc'));
        $this->assertSame('e.disabled DESC, name ASC, e.id ASC', EvoElementList::orderBy('plugin', 'status', 'desc'));
        $this->assertSame('e.rank ASC, name ASC, e.id ASC', EvoElementList::orderBy('tmplvar', 'rank', 'asc'));
    }

    public function testEveryOrderEndsWithId(): void
    {
        foreach (EvoElementTypes::listTypes() as $type) {
            foreach (array_merge([''], array_keys(EvoElementList::sortColumns($type))) as $orderby) {
                foreach (['asc', 'desc'] as $dir) {
                    $orderBy = EvoElementList::orderBy($type, $orderby, $dir, '');
                    $this->assertMatchesRegularExpression('/e\.id( ASC| DESC)?$/', $orderBy, "{$type}/{$orderby}");
                }
            }
        }
    }

    public function testNumericKeywordPutsIdMatchFirst(): void
    {
        $this->assertSame(
            'e.id=12 DESC, category ASC, name ASC, e.id ASC',
            EvoElementList::orderBy('chunk', '', 'asc', '12')
        );
        $this->assertSame('category ASC, name ASC, e.id ASC', EvoElementList::orderBy('chunk', '', 'asc', '12a'));
        $this->assertSame('category ASC, name ASC, e.id ASC', EvoElementList::orderBy('chunk', '', 'asc', ''));
    }

    public function testNameMatchComesFirstOnlyWithoutOrderby(): void
    {
        $match = "e.name LIKE '%a%'";
        $this->assertSame(
            "(e.name LIKE '%a%') DESC, category ASC, name ASC, e.id ASC",
            EvoElementList::orderBy('chunk', '', 'asc', 'a', $match)
        );
        $this->assertSame(
            "(e.name LIKE '%a%') DESC, category ASC, name ASC, e.id ASC",
            EvoElementList::orderBy('chunk', 'bogus', 'desc', 'a', $match)
        );
        $this->assertSame('name DESC, e.id ASC', EvoElementList::orderBy('chunk', 'name', 'desc', 'a', $match));
        $this->assertSame(
            "e.id=12 DESC, (e.name LIKE '%12%') DESC, category ASC, name ASC, e.id ASC",
            EvoElementList::orderBy('chunk', '', 'asc', '12', "e.name LIKE '%12%'")
        );
        $this->assertSame('category ASC, name ASC, e.id ASC', EvoElementList::orderBy('chunk', '', 'asc', 'a', ''));
    }

    public function testColumnSortKeysAreAllowed(): void
    {
        global $_lang;
        $saved = $_lang;
        $_lang = ['_' => '_']; // lang() が $modx を作らないよう、空でない辞書を置く（無いキーはキーのまま返る）
        try {
            foreach (EvoElementTypes::listTypes() as $type) {
                $allowed = array_keys(EvoElementList::sortColumns($type));
                foreach (EvoElementList::columns($type) as $column) {
                    if (isset($column['sort'])) {
                        $this->assertContains($column['sort'], $allowed, $type);
                    }
                }
            }
        } finally {
            $_lang = $saved;
        }
    }

    public function testUnknownTypeThrows(): void
    {
        $this->expectException(InvalidArgumentException::class);
        EvoElementList::sortColumns('module');
    }
}
