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
}
