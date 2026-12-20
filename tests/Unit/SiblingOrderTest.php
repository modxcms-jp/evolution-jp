<?php

use PHPUnit\Framework\TestCase;

/**
 * 兄弟の間に 1 件を入れるときの、並び順の計算（#2334）。
 * ID は A=1、B=2、C=3、E=5
 */
final class SiblingOrderTest extends TestCase
{
    /**
     * @dataProvider places
     */
    public function testPlan(array $siblings, int $at, bool $desc, ?int $current, int $menuindex, array $after): void
    {
        $plan = EvoSiblingOrder::plan($siblings, $at, $desc, $current);
        $this->assertSame($menuindex, $plan['menuindex']);

        $result = $siblings;
        foreach ($plan['shift'] as $delta => $ids) {
            $this->assertContains($delta, [1, 2]);
            foreach ($ids as $id => $old) {
                $this->assertSame($siblings[$id], $old);
                $result[$id] += $delta;
            }
        }
        $this->assertSame($after, $result);
        $this->assertLandsAt($result, $at, $desc, $menuindex);
    }

    /** 前の兄弟とも後ろの兄弟とも番号が重ならない（重なると、どちらが先かが更新日時で決まる） */
    private function assertLandsAt(array $siblings, int $at, bool $desc, int $menuindex): void
    {
        foreach (array_values($siblings) as $i => $value) {
            $this->assertSame(($i < $at) !== $desc, $value < $menuindex);
            $this->assertNotSame($menuindex, $value);
        }
    }

    public function places(): array
    {
        return [
            '空きがある' => [[1 => 0, 2 => 5, 3 => 6], 1, false, null, 1, [1 => 0, 2 => 5, 3 => 6]],
            '連番' => [[1 => 0, 2 => 1, 3 => 2], 1, false, null, 1, [1 => 0, 2 => 2, 3 => 3]],
            '同じ番号は一緒にずらし、足りたら止める' => [[1 => 0, 2 => 1, 3 => 1, 5 => 9], 1, false, null, 1, [1 => 0, 2 => 2, 3 => 2, 5 => 9]],
            '全部 0 の間' => [[1 => 0, 2 => 0, 3 => 0], 1, false, 0, 1, [1 => 0, 2 => 2, 3 => 2]],
            '全部 0 の先頭' => [[1 => 0, 2 => 0, 3 => 0], 0, false, 0, 0, [1 => 1, 2 => 1, 3 => 1]],
            '先頭に空きがある' => [[1 => 3, 2 => 4], 0, false, 9, 2, [1 => 3, 2 => 4]],
            '全部 0 の末尾' => [[1 => 0, 2 => 0], 2, false, 0, 1, [1 => 0, 2 => 0]],
            '今の番号のままでよい' => [[1 => 0, 2 => 5], 1, false, 3, 3, [1 => 0, 2 => 5]],
            '大きい順の表示' => [[3 => 2, 2 => 1, 1 => 0], 1, true, null, 2, [3 => 3, 2 => 1, 1 => 0]],
            '大きい順で全部 0 の間' => [[1 => 0, 2 => 0, 3 => 0], 1, true, 0, 1, [1 => 2, 2 => 0, 3 => 0]],
            'ずらす量が途中で 2 から 1 に減る' => [[1 => 0, 2 => 0, 3 => 2, 5 => 4], 1, false, null, 1, [1 => 0, 2 => 2, 3 => 3, 5 => 4]],
            '番号が負の先頭' => [[1 => -2, 2 => 0], 0, false, 5, -2, [1 => -1, 2 => 0]],
            '兄弟がいない' => [[], 0, false, 7, 7, []],
        ];
    }

    public function testNothingIsShiftedWhenTheCurrentNumberFits(): void
    {
        $this->assertSame(['menuindex' => 3, 'shift' => []], EvoSiblingOrder::plan([1 => 0, 2 => 5], 1, false, 3));
    }
}
