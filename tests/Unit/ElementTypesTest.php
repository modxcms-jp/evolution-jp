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

    public function testInactiveIsOnlyPluginAndChunk(): void
    {
        $inactive = [];
        foreach (EvoElementTypes::all() as $type => $definition) {
            if (!isset($definition['inactive'])) {
                continue;
            }
            $inactive[] = $type;
            foreach (['field', 'value', 'class', 'label'] as $key) {
                $this->assertArrayHasKey($key, $definition['inactive'], $type);
                $this->assertNotSame('', (string) $definition['inactive'][$key], $type);
            }
        }
        sort($inactive);
        $this->assertSame(['chunk', 'plugin'], $inactive);
    }

    public function testListOrderIsOnlyTmplvar(): void
    {
        $ordered = [];
        foreach (EvoElementTypes::listTypes() as $type) {
            $list = EvoElementTypes::get($type)['list'];
            if (($list['order'] ?? null) !== null) {
                $ordered[$type] = $list['order'];
            }
        }
        $this->assertSame(['tmplvar' => ['field' => 'rank', 'label' => 'tmplvars_rank']], $ordered);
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
            foreach (['title', 'intro', 'new_label', 'icon', 'confirm_delete'] as $key) {
                $this->assertNotEmpty($list[$key] ?? '', "{$type}/{$key}");
            }
        }
    }

    public function testContentFields(): void
    {
        foreach (array_keys(EvoElementTypes::all()) as $type) {
            $this->assertNotSame([], EvoElementTypes::contentFields($type), $type);
        }
        $this->assertSame(['snippet'], EvoElementTypes::contentFields('chunk'));
        $this->assertSame(['content'], EvoElementTypes::contentFields('template'));
        $this->assertSame(['caption', 'default_text', 'elements'], EvoElementTypes::contentFields('tmplvar'));
        $this->assertSame([], EvoElementTypes::contentFields('unknown'));
    }
}
