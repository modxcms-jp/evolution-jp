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

    private function call(string $method, array $args)
    {
        $reflection = new ReflectionMethod(EvoElementTrash::class, $method);
        if (PHP_VERSION_ID < 80100) {
            $reflection->setAccessible(true);
        }
        return $reflection->invokeArgs(null, $args);
    }
}
