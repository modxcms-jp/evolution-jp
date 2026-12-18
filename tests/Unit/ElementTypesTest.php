<?php

use PHPUnit\Framework\TestCase;

final class ElementTypesTest extends TestCase
{
    public function testEveryTypeHasTitle(): void
    {
        $all = EvoElementTypes::all();
        $this->assertCount(6, $all);
        foreach ($all as $type => $definition) {
            $this->assertNotEmpty($definition['title'] ?? '', $type);
        }
    }

    public function testListTypesExcludeModule(): void
    {
        $types = EvoElementTypes::listTypes();
        sort($types);
        $this->assertSame(['chunk', 'plugin', 'snippet', 'template', 'tmplvar'], $types);
    }

    public function testDimIsOnlyPluginAndChunk(): void
    {
        $dim = [];
        foreach (EvoElementTypes::all() as $type => $definition) {
            if (!isset($definition['dim'])) {
                continue;
            }
            $dim[] = $type;
            foreach (['field', 'value', 'class'] as $key) {
                $this->assertArrayHasKey($key, $definition['dim'], $type);
                $this->assertNotSame('', (string) $definition['dim'][$key], $type);
            }
        }
        sort($dim);
        $this->assertSame(['chunk', 'plugin'], $dim);
    }

    public function testListOrderIsOnlyTmplvar(): void
    {
        $ordered = [];
        foreach (EvoElementTypes::listTypes() as $type) {
            $list = EvoElementTypes::get($type)['list'];
            $this->assertArrayHasKey('show_id', $list, $type);
            if (($list['order'] ?? null) !== null) {
                $ordered[$type] = $list['order'];
            }
        }
        $this->assertSame(['tmplvar' => 'rank'], $ordered);
    }

    public function testListScreensAreDistinct(): void
    {
        $actions = [];
        foreach (EvoElementTypes::listTypes() as $type) {
            $action = EvoFormFlow::screen($type, 'close');
            $this->assertNotContains($action, [76, 106], $type);
            $this->assertSame($type, EvoElementTypes::typeByListAction($action));
            $actions[] = $action;
        }
        $this->assertCount(5, array_unique($actions));
    }

    public function testTypeByListActionIsNullForOtherScreens(): void
    {
        foreach ([76, 106, 143, 0] as $action) {
            $this->assertNull(EvoElementTypes::typeByListAction($action), (string) $action);
        }
    }

    public function testCloseScreens(): void
    {
        $this->assertSame(143, EvoFormFlow::screen('category', 'close'));
        $this->assertSame('index.php?a=138', EvoFormFlow::closeUrl('template'));
        $this->assertSame('index.php?a=142&refresh=reload', EvoFormFlow::closeUrl('plugin', ['refresh' => 'reload']));
    }

    public function testListScreenDefinitions(): void
    {
        foreach (EvoElementTypes::listTypes() as $type) {
            $list = EvoElementTypes::get($type)['list'];
            foreach (['title', 'intro', 'new_label', 'icon'] as $key) {
                $this->assertNotEmpty($list[$key] ?? '', "{$type}/{$key}");
            }
        }
    }
}
