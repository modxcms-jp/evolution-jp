<?php

use PHPUnit\Framework\TestCase;

final class ElementTrashTest extends TestCase
{
    public function testWritesOnlyColumnsThatExist(): void
    {
        $this->assertSame(
            ['id' => 1, 'name' => 'a'],
            $this->call('restorableColumns', [['id' => 1, 'name' => 'a', 'removed' => 'x'], ['id', 'name', 'added']])
        );
    }

    public function testDropsRowsWhosePartnerIsGoneAndSkipsExistingRows(): void
    {
        $rows = [['contentid' => '1'], ['contentid' => '2'], ['contentid' => '3']];
        $selected = $this->call('selectRelationRows', [$rows, ['column' => 'contentid'], [1 => true, 3 => true], [3 => true]]);
        $this->assertSame(['rows' => [['contentid' => '1']], 'skipped' => 1], $selected);
    }

    public function testKeepsAllRowsWithoutTarget(): void
    {
        $rows = [['resource' => '9']];
        $this->assertSame(['rows' => $rows, 'skipped' => 0], $this->call('selectRelationRows', [$rows, null, [], []]));
    }

    /** 利用を絞る行は、全部の相手が無くなっても全員に開かない */
    public function testRestrictionNeverBecomesEmpty(): void
    {
        $target = ['column' => 'documentgroup', 'restricts' => true];
        $rows = [['tmplvarid' => '5', 'documentgroup' => '2']];
        $this->assertSame(
            ['rows' => [['documentgroup' => 0, 'tmplvarid' => '5']], 'skipped' => 1],
            $this->call('selectRelationRows', [$rows, $target, [], []])
        );
        $this->assertSame(
            ['rows' => [['documentgroup' => '0']], 'skipped' => 0],
            $this->call('selectRelationRows', [[['documentgroup' => '0']], $target, [], []])
        );
    }

    public function testSplitsBatchesByRowsAndBytes(): void
    {
        $sizes = static function (iterable $batches): array {
            return array_map('count', iterator_to_array($batches, false));
        };
        $this->assertSame([200, 200, 1], $sizes($this->call('batches', [array_fill(0, 401, '(1)')])));
        $this->assertSame([2, 1], $sizes($this->call('batches', [array_fill(0, 3, str_repeat('a', 300000))])));
        $this->assertSame([], $sizes($this->call('batches', [[]])));
    }

    /** 同じ名前のプラグインは、入れ直しで残った無効な控えより、有効なまま削除した行を戻す */
    public function testPrefersTheEntryThatWasEnabled(): void
    {
        $backup = ['id' => 3, 'disabled' => true];
        $active = ['id' => 2, 'disabled' => false];
        $this->assertSame($active, $this->call('preferEnabled', [[$backup, $active]]));
        $this->assertSame($backup, $this->call('preferEnabled', [[$backup]]));
        $this->assertNull($this->call('preferEnabled', [[]]));
    }

    /** 全部の関連テーブルが target（確かめないものは null）を持つ */
    public function testEveryRelationHasTarget(): void
    {
        foreach (EvoElementTypes::all() as $type => $definition) {
            foreach ($definition['relations'] as $relation) {
                $label = "{$type}/{$relation['table']}";
                $this->assertArrayHasKey('target', $relation, $label);
                if ($relation['target'] !== null) {
                    $this->assertNotSame($relation['key'], $relation['target']['column'], $label);
                    $this->assertNotEmpty($relation['target']['of'], $label);
                }
            }
        }
    }

    /** まとめて戻すときは、一緒に戻す親を先にする */
    public function testRestoresParentsBeforeChildren(): void
    {
        $entry = static function (int $id, int $element, int $parent): array {
            return ['id' => $id, 'type' => 'template', 'element_id' => $element, 'parent' => $parent];
        };
        $this->assertSame(
            [3, 2, 1, 4],
            EvoElementTrash::restoreOrder([$entry(1, 10, 11), $entry(2, 11, 12), $entry(3, 12, 0), $entry(4, 13, 99)])
        );
        // 親どうしが指し合っていても、全部の行を 1 回ずつ返す
        $this->assertSame([2, 1], EvoElementTrash::restoreOrder([$entry(1, 10, 11), $entry(2, 11, 10)]));
    }

    public function testParentIsOnlyForTypesWithAParent(): void
    {
        $template = EvoElementTypes::get('template');
        $this->assertSame(3, $this->call('parentId', [$template, ['id' => 5, 'parent' => '3']]));
        $this->assertSame(0, $this->call('parentId', [$template, ['id' => 5, 'parent' => '5']]));
        $this->assertSame(0, $this->call('parentId', [EvoElementTypes::get('chunk'), ['id' => 5, 'parent' => '3']]));
    }

    public function testArrangesListByNameAndColumn(): void
    {
        $rows = [
            ['id' => 1, 'name' => 'ヘッダー10', 'category_name' => 'b', 'deletedon' => 30, 'deletedby_name' => 'admin'],
            ['id' => 2, 'name' => 'ヘッダー2', 'category_name' => 'a', 'deletedon' => 20, 'deletedby_name' => 'editor'],
            ['id' => 3, 'name' => 'footer', 'category_name' => 'c', 'deletedon' => 10, 'deletedby_name' => 'admin'],
        ];
        $ids = static function (string $q, string $orderby, string $orderdir) use ($rows): array {
            return array_column(EvoElementTrashList::arrange($rows, $q, $orderby, $orderdir), 'id');
        };
        $this->assertSame([1, 2, 3], $ids('', '', ''));
        $this->assertSame([2, 1], $ids('ヘッダー', 'name', 'asc'));
        $this->assertSame([3], $ids('FOOT', '', ''));
        $this->assertSame([2, 1, 3], $ids('', 'category', 'asc'));
        $this->assertSame([3, 2, 1], $ids('', 'deletedon', 'asc'));
        $this->assertSame([3, 1, 2], $ids('', 'deletedby', 'asc'));
    }

    private function call(string $method, array $args)
    {
        $reflection = new ReflectionMethod(EvoElementTrash::class, $method);
        if (PHP_VERSION_ID < 80100) {
            $reflection->setAccessible(true);
        }
        return $reflection->invokeArgs(null, $args);
    }
}
