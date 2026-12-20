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

    public function testOrderDirectionAppliesToFirstExpressionWithoutDirection(): void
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

    public function testReturnParamsOnlyKeepsValidatedState(): void
    {
        $saved = $_GET;
        try {
            $_GET = ['q' => 'abc', 'category' => '0', 'page' => '3', 'orderby' => 'name', 'orderdir' => 'desc', 'x' => 'y'];
            $this->assertSame(
                ['q' => 'abc', 'category' => 0, 'page' => 3, 'orderby' => 'name', 'orderdir' => 'desc'],
                EvoElementList::returnParams('chunk')
            );
            $this->assertSame(
                'index.php?a=140&q=abc&category=0&page=3&orderby=name&orderdir=desc',
                EvoElementList::returnUrl('chunk')
            );
            $this->assertStringStartsWith('index.php?a=142&refresh=reload&', EvoElementList::returnUrl('plugin'));
            // 許可リストに無い並べ替え・数でない category・page は捨てる
            $_GET = ['orderby' => 'rank', 'orderdir' => 'desc', 'category' => 'abc', 'page' => 'abc'];
            $this->assertSame([], EvoElementList::returnParams('chunk'));
            $_GET = [];
            $this->assertSame('index.php?a=140', EvoElementList::returnUrl('chunk'));
            $this->assertSame('index.php?a=142&refresh=reload', EvoElementList::returnUrl('plugin'));
        } finally {
            $_GET = $saved;
        }
    }

    public function testModuleHasNoListState(): void
    {
        $saved = $_GET;
        try {
            $_GET = ['q' => 'abc', 'page' => '3'];
            $this->assertSame([], EvoElementList::returnParams('module'));
            $this->assertSame('index.php?a=106&refresh=menu', EvoElementList::returnUrl('module'));
            $_GET = [];
            $this->assertSame('index.php?a=106&refresh=menu', EvoElementList::returnUrl('module'));
        } finally {
            $_GET = $saved;
        }
    }

    public function testNameColumnHasMenuButtonAndEscapedLink(): void
    {
        global $_lang, $_style;
        $saved = [$_lang, $_style];
        $_lang = ['_' => '_', 'row_menu' => '操作メニュー'];
        $_style = ['icons_chunk_large' => 'icon.png'];
        try {
            $columns = EvoElementList::columns('chunk');
            $this->assertNotContains('delete', array_column($columns, 'key'));
            $name = $columns[1];
            $this->assertSame('name', $name['key']);
            $html = $name['format']('<b>&"\'', ['id' => '7', 'inactive' => '0']);
            $this->assertStringContainsString('<button type="button" data-row-menu="7"', $html);
            $this->assertStringContainsString('title="操作メニュー"', $html);
            $this->assertStringContainsString('aria-label="操作メニュー"', $html);
            $this->assertStringContainsString('<a href="index.php?id=7&amp;a=78" data-row-menu="7">', $html);
            $this->assertStringNotContainsString('<b>', $html);
        } finally {
            [$_lang, $_style] = $saved;
        }
    }

    public function testEditedonSortsUnrecordedRowsLastInBothDirections(): void
    {
        foreach (EvoElementTypes::listTypes() as $type) {
            $this->assertArrayHasKey('editedon', EvoElementList::sortColumns($type), $type);
        }
        $this->assertSame('e.editedon=0 ASC, e.editedon DESC, name ASC, e.id ASC', EvoElementList::orderBy('chunk', 'editedon', 'desc'));
        $this->assertSame('e.editedon=0 ASC, e.editedon ASC, name ASC, e.id ASC', EvoElementList::orderBy('chunk', 'editedon', 'asc'));
        $this->assertSame('e.editedon=0 ASC, e.editedon DESC, name ASC, e.id ASC', EvoElementList::orderBy('plugin', 'editedon', 'desc'));
        $this->assertSame('e.id=5 DESC, e.editedon=0 ASC, e.editedon DESC, name ASC, e.id ASC', EvoElementList::orderBy('snippet', 'editedon', 'desc', '5'));
    }

    public function testEditedonColumnShowsDashForZero(): void
    {
        global $_lang;
        $saved = $_lang;
        $_lang = ['_' => '_', 'editedon' => '更新日時'];
        try {
            $columns = EvoElementList::columns('snippet');
            $column = end($columns);
            $this->assertSame('editedon', $column['key']);
            $this->assertSame('editedon', $column['sort']);
            $this->assertSame('desc', $column['sortFirst']);
            $this->assertSame('-', $column['format'](0, ['editedon' => '0']));
            $this->assertSame('-', $column['format']('0', []));
        } finally {
            $_lang = $saved;
        }
    }

    public function testRowAttributesCarryTitleAndInactive(): void
    {
        $this->assertSame(['data-title' => 'a', 'data-inactive' => 1], EvoElementList::rowAttributes('plugin', ['name' => 'a', 'inactive' => '1']));
        $this->assertSame(['data-title' => 'a', 'data-inactive' => 0], EvoElementList::rowAttributes('plugin', ['name' => 'a', 'inactive' => '0']));
        $this->assertSame(['data-title' => 'a', 'data-inactive' => 0], EvoElementList::rowAttributes('snippet', ['name' => 'a']));
    }

    public function testMenuHideTurnsOnlyTheStatusOperationsOffForTheirOwnState(): void
    {
        $this->assertSame(
            ['enable' => [['inactive' => false]], 'disable' => [['inactive' => true]]],
            EvoElementList::menuHide('plugin')
        );
        $this->assertSame(
            ['publish' => [['inactive' => false]], 'unpublish' => [['inactive' => true]]],
            EvoElementList::menuHide('chunk')
        );
        foreach (['template', 'tmplvar', 'snippet'] as $type) {
            $this->assertSame([], EvoElementList::menuHide($type), $type);
        }
    }

    public function testMenuOperationsExcludeCategory(): void
    {
        foreach (EvoElementTypes::listTypes() as $type) {
            $this->assertArrayNotHasKey('category', EvoElementList::menuOperations($type), $type);
            $this->assertArrayHasKey('delete', EvoElementList::menuOperations($type), $type);
        }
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
