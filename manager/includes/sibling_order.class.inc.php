<?php

/**
 * 兄弟の間に 1 件を入れるときの、並び順（menuindex）の計算。DB には触れない。
 * 読み書きは DocAPI の placeBeside()（manager/includes/extenders/ex_docapi.php）が行う。
 *
 * 動かさない兄弟の番号は、足りない分だけ後ろへずらす。同じ番号どうしは、同じ番号のまま一緒にずらす
 * （番号が同じページを日付順に並べているサイトで、動かしていないページの並びを変えない）
 */
final class EvoSiblingOrder
{
    /**
     * 動かす 1 件の新しい番号と、ずらす兄弟を返す
     *
     * @param array<int, int> $siblings 動かす 1 件を除いた全部の兄弟。表示の順の、ID => 今の番号
     * @param int $at 入れる位置（0 は先頭、count($siblings) は末尾）
     * @param bool $desc 表示が番号の大きい順か
     * @param int|null $current 動かす 1 件の今の番号。入れる位置に合っていれば、そのまま使う
     * @return array{menuindex: int, shift: array<int, array<int, int>>} shift は、ずらす量（1 か 2） => [ID => 今の番号]
     */
    public static function plan(array $siblings, int $at, bool $desc, ?int $current): array
    {
        $at = max(0, min($at, count($siblings)));
        if ($desc) {
            // 大きい順の表示は、裏返して小さい順と同じに計算する
            $siblings = array_reverse($siblings, true);
            $at = count($siblings) - $at;
        }
        $before = array_slice($siblings, 0, $at, true);
        $after = array_slice($siblings, $at, null, true);
        $previous = $before ? (int)end($before) : null;
        $next = $after ? (int)reset($after) : null;

        if (
            $current !== null
            && ($previous === null || $previous < $current)
            && ($next === null || $current < $next)
        ) {
            return ['menuindex' => $current, 'shift' => []];
        }

        if ($previous !== null) {
            $menuindex = $previous + 1;
        } elseif ($next !== null) {
            $menuindex = $next >= 1 ? $next - 1 : $next;
        } else {
            $menuindex = 0;
        }
        return ['menuindex' => $menuindex, 'shift' => self::shift($after, $menuindex)];
    }

    /** $after（番号の小さい順）を、$menuindex より大きくなるまでずらす。足りたところで止める */
    private static function shift(array $after, int $menuindex): array
    {
        $shift = [];
        $last = $menuindex;
        $group = null;
        foreach ($after as $id => $value) {
            $value = (int)$value;
            if ($value !== $group) {
                if ($value > $last) {
                    break;
                }
                $group = $value;
                $last++;
            }
            $shift[$last - $value][$id] = $value;
        }
        return $shift;
    }
}
