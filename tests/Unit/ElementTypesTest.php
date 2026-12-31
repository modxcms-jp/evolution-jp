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

    /** 名前で呼び出すタグの形は、名前の位置（%s）を 1 つだけ持つ */
    public function testNameTagsAreFormatsOfChunkAndTmplvar(): void
    {
        $types = [];
        foreach (EvoElementTypes::all() as $type => $definition) {
            foreach ($definition['name_tags'] ?? [] as $form) {
                $types[$type] = true;
                $this->assertSame(1, substr_count($form, '%'), $form);
                $this->assertStringContainsString('%s', $form);
            }
        }
        $this->assertSame(['chunk', 'tmplvar'], array_keys($types));
    }

    /** NAME_MAX_LENGTH が、どの種類の名前の列の長さとも同じ */
    public function testNameMaxLengthMatchesColumns(): void
    {
        $sql = file_get_contents(__DIR__ . '/../../manager/includes/setup/create_tables.sql');
        foreach (EvoElementTypes::all() as $type => $definition) {
            $pattern = "/`\\{PREFIX\\}{$definition['table']}`.*?`{$definition['name_field']}`\\s+varchar\\((\\d+)\\)/s";
            $this->assertSame(1, preg_match($pattern, $sql, $m), $type);
            $this->assertSame(EvoElementTypes::NAME_MAX_LENGTH, (int) $m[1], $type);
        }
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

    public function testOperationsByType(): void
    {
        $this->assertSame(['category', 'delete'], array_keys(EvoElementTypes::operations('template')));
        $this->assertSame(['category', 'delete'], array_keys(EvoElementTypes::operations('tmplvar')));
        $this->assertSame(['category', 'delete'], array_keys(EvoElementTypes::operations('snippet')));
        $this->assertSame(['category', 'enable', 'disable', 'delete'], array_keys(EvoElementTypes::operations('plugin')));
        $this->assertSame(['category', 'publish', 'unpublish', 'delete'], array_keys(EvoElementTypes::operations('chunk')));
    }

    public function testModuleAndUnknownTypeHaveNoOperations(): void
    {
        $this->assertSame([], EvoElementTypes::operations('module'));
        $this->assertSame([], EvoElementTypes::operations('unknown'));
    }

    public function testStatusOperationsWriteTheInactiveField(): void
    {
        foreach (['plugin', 'chunk'] as $type) {
            $inactive = EvoElementTypes::get($type)['inactive'];
            $values = [];
            foreach ($inactive['operations'] as $name => $operation) {
                $values[$name] = (string) $operation['value'];
            }
            // 一方は inactive の値を書き、もう一方は戻す
            $this->assertContains($inactive['value'], $values, $type);
            $this->assertCount(2, array_unique($values), $type);
        }
    }

    public function testRefreshAndCacheFlags(): void
    {
        $plugin = EvoElementTypes::operations('plugin');
        $this->assertTrue($plugin['enable']['refresh']);
        $this->assertTrue($plugin['disable']['refresh']);
        $this->assertTrue($plugin['delete']['refresh']);
        $this->assertFalse($plugin['category']['refresh']);
        $this->assertFalse($plugin['category']['cache']);
        $this->assertTrue($plugin['delete']['cache']);
        $chunk = EvoElementTypes::operations('chunk');
        $this->assertFalse($chunk['publish']['refresh']);
        $this->assertTrue($chunk['publish']['cache']);
    }

    public function testOperationLanguageKeysExistInBothLanguages(): void
    {
        $lang = [];
        foreach (['ja', 'en'] as $code) {
            $dir = __DIR__ . '/../../manager/includes/lang/';
            $lang[$code] = (require "{$dir}{$code}.php") + (require "{$dir}{$code}/element.php");
        }
        foreach (EvoElementTypes::listTypes() as $type) {
            foreach (EvoElementTypes::operations($type) as $name => $operation) {
                foreach (['label', 'confirm', 'confirm_one', 'notice', 'title', 'continue', 'continue_all'] as $key) {
                    if (!isset($operation[$key]) && $key === 'continue_all') {
                        continue;
                    }
                    if ($key === 'confirm_one' && $name === 'category') {
                        continue;
                    }
                    $this->assertArrayHasKey($key, $operation, "{$type}/{$name}/{$key}");
                    foreach ($lang as $code => $values) {
                        $this->assertArrayHasKey($operation[$key], $values, "{$code}/{$type}/{$name}/{$key}");
                    }
                }
            }
        }
    }

    public function testOnlyChunkIsScheduled(): void
    {
        $scheduled = [];
        foreach (EvoElementTypes::all() as $type => $definition) {
            if (!empty($definition['inactive']['scheduled'])) {
                $scheduled[] = $type;
            }
        }
        $this->assertSame(['chunk'], $scheduled);
    }

    public function testBatchDeleteConfirmKeyIsDefinedForEveryListType(): void
    {
        foreach (EvoElementTypes::listTypes() as $type) {
            $this->assertNotEmpty(EvoElementTypes::get($type)['list']['confirm_delete_batch'] ?? '', $type);
        }
    }

    public function testTimestampsAreRecordedForTheFiveTypesOnly(): void
    {
        $types = [];
        foreach (EvoElementTypes::all() as $type => $definition) {
            if (!empty($definition['timestamps'])) {
                $types[] = $type;
            }
        }
        sort($types);
        $this->assertSame(['chunk', 'plugin', 'snippet', 'template', 'tmplvar'], $types);
        $this->assertSame([], EvoElementTypes::stampFields('module', true));
        $this->assertSame([], EvoElementTypes::stampFields('unknown', true));
    }

    public function testHasTimestampsMatchesTheDefinition(): void
    {
        foreach (['template', 'tmplvar', 'chunk', 'snippet', 'plugin'] as $type) {
            $this->assertTrue(EvoElementTypes::hasTimestamps($type), $type);
        }
        $this->assertFalse(EvoElementTypes::hasTimestamps('module'));
        $this->assertFalse(EvoElementTypes::hasTimestamps('unknown'));
    }

    public function testStampFieldsReturnsOnlyTheRequestedColumns(): void
    {
        $both = EvoElementTypes::stampFields('snippet', true);
        $this->assertSame(['createdon', 'editedon'], array_keys($both));
        $this->assertSame($both['createdon'], $both['editedon']);
        $this->assertSame((int) request_time(), $both['editedon']);
        $this->assertSame(['editedon'], array_keys(EvoElementTypes::stampFields('snippet', false)));
        $this->assertSame(['createdon'], array_keys(EvoElementTypes::stampFields('snippet', true, false)));
        $this->assertSame([], EvoElementTypes::stampFields('snippet', false, false));
    }
}
