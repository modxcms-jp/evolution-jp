<?php

/**
 * ダッシュボードのカードのグラフ。PHP で SVG を描く（ライブラリも JS も使わない）。
 * 横の位置と幅は % で書き、カードの幅に合わせて伸び縮みさせる。色は dashboard.css の --chart-*。
 * 文字は SVG の外に HTML で置く。数値はグラフのほかに、凡例か表でも必ず読めるようにする
 */
final class ManagerDashboardChart
{
    /** ドーナツの輪の半径。円周がほぼ 100 になる値で、割合をそのまま長さに使える */
    private const DONUT_RADIUS = 15.9155;

    /** となり合う部分の間（円周を 100 としたとき） */
    private const DONUT_GAP = 1.5;

    /** 棒グラフの高さ（px） */
    private const BARS_HEIGHT = 96;

    /**
     * 全体に占める割合のドーナツと、件数つきの凡例。件数が 0 の部分も凡例には出す
     *
     * @param array[] $parts 部分ごとの ['label' => 文言, 'value' => 件数, 'color' => --chart-* の名前, 'url' => 凡例のリンク]（エスケープ前）
     */
    public static function donut(array $parts, string $totalLabel): string
    {
        $total = array_sum(array_column($parts, 'value'));
        if ($total < 1) {
            return '';
        }
        $visible = count(array_filter(array_column($parts, 'value')));
        $gap = $visible > 1 ? self::DONUT_GAP : 0;
        $rings = $legend = '';
        $start = 0.0;
        foreach ($parts as $part) {
            $share = $part['value'] / $total * 100;
            if ($share > 0) {
                $length = max($share - $gap, 0.5);
                $rings .= sprintf(
                    '<circle cx="20" cy="20" r="%s" style="stroke: var(--chart-%s)" stroke-dasharray="%s %s" stroke-dashoffset="%s"><title>%s</title></circle>',
                    self::number(self::DONUT_RADIUS),
                    $part['color'],
                    self::number($length),
                    self::number(100 - $length),
                    // 真上から時計回りに描く
                    self::number(25 - $start),
                    hsc(sprintf('%s %s (%s%%)', $part['label'], number_format($part['value']), round($share, 1)))
                );
                $start += $share;
            }
            $legend .= sprintf(
                '<li><i class="chart-key" style="background: var(--chart-%s)"></i><a href="%s">%s</a><span class="dashboard-list__note">%s</span></li>',
                $part['color'],
                hsc($part['url']),
                hsc($part['label']),
                number_format($part['value'])
            );
        }
        return sprintf(
            '<div class="chart-donut"><div class="chart-donut__ring"><svg viewBox="0 0 40 40" aria-hidden="true">%s</svg>'
            . '<p><strong>%s</strong><span>%s</span></p></div><ul class="dashboard-list">%s</ul></div>',
            $rings,
            number_format($total),
            hsc($totalLabel),
            $legend
        );
    }

    /**
     * 日ごとの件数の棒グラフと、同じ数値の表
     *
     * @param array<string, int> $days 日付の表示 => 件数（古い順。空にしない）
     * @param string $valueLabel 件数の呼び名（表の見出し。エスケープ前）
     */
    public static function bars(array $days, string $valueLabel): string
    {
        $max = self::niceMax(max($days));
        $slot = 100 / count($days);
        $bars = $rows = '';
        $index = 0;
        foreach ($days as $label => $value) {
            $height = $value > 0 ? max(self::BARS_HEIGHT * $value / $max, 2) : 0;
            $x = $slot * $index++;
            // 棒の下の角は枠の外に出し、上の角だけを丸く見せる。透明な四角は、細い棒にもマウスを乗せやすくする
            $bars .= sprintf(
                '<g><title>%s</title><rect class="chart-hit" x="%s%%" y="0" width="%s%%" height="100%%"/>'
                . '<rect class="chart-bar" x="%s%%" y="%s" width="%s%%" height="%s" rx="2"/></g>',
                hsc("{$label}: " . number_format($value)),
                self::number($x),
                self::number($slot),
                self::number($x + $slot * 0.15),
                self::number(self::BARS_HEIGHT - $height),
                self::number($slot * 0.7),
                $value > 0 ? self::number($height + 4) : '0'
            );
            $rows .= sprintf('<tr><th scope="row">%s</th><td>%s</td></tr>', hsc((string)$label), number_format($value));
        }
        return sprintf(
            '<div class="chart-bars"><div class="chart-bars__scale" aria-hidden="true"><span>%s</span><span>0</span></div>'
            . '<svg height="%d" aria-hidden="true">%s</svg>'
            . '<div class="chart-bars__days" aria-hidden="true"><span>%s</span><span>%s</span></div></div>'
            . '<details class="chart-table"><summary>%s</summary><div><table class="grid"><thead><tr><th>%s</th><th>%s</th></tr></thead><tbody>%s</tbody></table></div></details>',
            number_format($max),
            self::BARS_HEIGHT,
            $bars,
            hsc((string)array_key_first($days)),
            hsc((string)array_key_last($days)),
            hsc(lang('dashboard_chart_table')),
            hsc(lang('dashboard_chart_date')),
            hsc($valueLabel),
            $rows
        );
    }

    /** 目盛りの上端。$value 以上で、切りのよい数（1・2・5 の 10 の累乗倍） */
    public static function niceMax(int $value): int
    {
        for ($unit = 1; ; $unit *= 10) {
            foreach ([1, 2, 5] as $step) {
                if ($value <= $step * $unit) {
                    return $step * $unit;
                }
            }
        }
    }

    /** SVG の属性に書く数。小数点の記号をロケールに左右されない形にする */
    private static function number(float $value): string
    {
        return rtrim(rtrim(number_format($value, 3, '.', ''), '0'), '.');
    }
}
