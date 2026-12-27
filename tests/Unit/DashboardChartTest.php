<?php

use PHPUnit\Framework\TestCase;

/** ダッシュボードのグラフと、日ごとの集計 */
final class DashboardChartTest extends TestCase
{
    private static function part(string $label, int $value): array
    {
        return ['label' => $label, 'value' => $value, 'color' => 'published', 'url' => 'index.php?a=71&status=x'];
    }

    public function testDonut(): void
    {
        $html = ManagerDashboardChart::donut([self::part('<a>', 1500), self::part('b', 0), self::part('c', 500)], '全体');

        // 0 件は輪に描かず、凡例には出す
        $this->assertSame(2, substr_count($html, '<circle'));
        $this->assertSame(3, substr_count($html, '<li>'));
        $this->assertStringContainsString('stroke-dasharray="73.5 26.5" stroke-dashoffset="25"', $html);
        $this->assertStringContainsString('stroke-dasharray="23.5 76.5" stroke-dashoffset="-50"', $html);
        $this->assertStringContainsString('<strong>2,000</strong>', $html);
        $this->assertStringContainsString('&lt;a&gt; 1,500 (75%)', $html);
        $this->assertStringNotContainsString('<a>', $html);
        $this->assertSame('', ManagerDashboardChart::donut([self::part('a', 0)], '全体'));
    }

    public function testLineStaysInsideThePlot(): void
    {
        $GLOBALS['_lang'] = ['dashboard_chart_table' => '表'];
        $html = ManagerDashboardChart::line(['1日' => 0, '2日' => 10, '3日' => 5], '回数');
        unset($GLOBALS['_lang']);

        // 0 は下端、上端の値は上端（線の太さの分だけ内側）
        $this->assertStringContainsString('x1="16.667%" y1="78" x2="50%" y2="2"', $html);
        $this->assertStringContainsString('x1="50%" y1="2" x2="83.333%" y2="40"', $html);
        $this->assertStringContainsString('<th scope="row">2日</th><td>10</td>', $html);
    }

    public function testNiceMax(): void
    {
        foreach ([0 => 1, 1 => 1, 3 => 3, 7 => 8, 9 => 10, 11 => 20, 185 => 200, 231 => 300, 4321 => 5000] as $value => $expected) {
            $this->assertSame($expected, ManagerDashboardChart::niceMax($value));
        }
    }

    public function testCollapsesOnlyRepeatedChangesOfTheSameItem(): void
    {
        $row = static function (int $action, string $itemId, int $userId = 1): array {
            return ['internalKey' => $userId, 'username' => 'u', 'action' => $action, 'itemid' => $itemId, 'itemname' => '-', 'timestamp' => 1];
        };
        $changes = EvoManagerLogReader::collapse([
            $row(5, '3'), $row(5, '3'), $row(5, '3', 2), $row(5, 'x'), $row(5, 'x'), $row(30, 'x'), $row(30, 'x'), $row(5, '3'),
        ]);

        $this->assertSame([3, 3, 0, 0, 0, 3], array_column($changes, 'id'));
        $this->assertSame(['save', 'settings'], [$changes[4]['verb'], $changes[4]['type']]);
    }

    public function testFillsDaysWithoutSaves(): void
    {
        $now = strtotime('2026-03-02 09:00');
        $slots = [
            strtotime('2026-02-27 23:45') => 2,
            strtotime('2026-03-02 00:00') => 3,
            strtotime('2026-03-02 08:45') => 1,
            strtotime('2026-02-01 00:00') => 9,
        ];

        $this->assertSame(
            ['2026-02-27' => 2, '2026-02-28' => 0, '2026-03-01' => 0, '2026-03-02' => 4],
            EvoManagerLogReader::fillDays($slots, strtotime('2026-02-27 22:00'), $now)
        );
    }
}
