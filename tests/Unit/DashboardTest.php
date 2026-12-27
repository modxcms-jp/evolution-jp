<?php

use PHPUnit\Framework\TestCase;

/** ダッシュボードのカードの差し込みと、直近のエラーの数え方 */
final class DashboardTest extends TestCase
{
    /** @var string */
    private $root;

    protected function setUp(): void
    {
        $this->root = sys_get_temp_dir() . '/evo-dashboard-' . bin2hex(random_bytes(6)) . '/';
        mkdir($this->root);
        $GLOBALS['_lang'] = ['save' => '保存'];
    }

    protected function tearDown(): void
    {
        array_map('unlink', glob($this->root . '*') ?: []);
        rmdir($this->root);
        unset($GLOBALS['_lang']);
    }

    private static function dashboard(array &$built = []): ManagerDashboard
    {
        $dashboard = new ManagerDashboard();
        foreach (['one' => 'left', 'two' => 'info', 'empty' => 'right'] as $name => $place) {
            $dashboard->add($name, ['place' => $place, 'body' => static function () use ($name, &$built): string {
                $built[] = $name;
                return $name === 'empty' ? " \n" : "body-{$name} [+dashboard.two+]";
            }]);
        }
        $dashboard->add('denied', ['allowed' => false, 'body' => static function (): string {
            throw new LogicException('出してよくないカードは作らない');
        }]);
        return $dashboard;
    }

    public function testMergesAllCards(): void
    {
        $html = self::dashboard()->mergeInto('<p>[+dashboard+]</p>');

        $this->assertSame(2, substr_count($html, 'data-dashboard-card='));
        $this->assertStringContainsString('dashboard__columns', $html);
        $this->assertStringContainsString('dashboard__info', $html);
        // カードの中身に書かれたプレースホルダは、もう一度置き換えない
        $this->assertStringContainsString('body-one [+dashboard.two+]', $html);
    }

    public function testCardPlacedAloneIsNotRepeated(): void
    {
        $html = self::dashboard()->mergeInto('[+dashboard.two+]|[+dashboard+]|[+dashboard.nosuch+]|');

        $this->assertSame(1, substr_count($html, 'data-dashboard-card="two"'));
        $this->assertStringStartsWith('<section', $html);
        $this->assertStringEndsWith('||', $html);
    }

    public function testBuildsOnlyCardsInTemplate(): void
    {
        $built = [];
        self::dashboard($built)->mergeInto('[+dashboard.one+]');
        $this->assertSame(['one'], $built);
        $this->assertSame('text', self::dashboard($built)->mergeInto('text'));
        $this->assertSame(['one'], $built);
    }

    public function testHiddenCardsAreNotBuilt(): void
    {
        $built = [];
        $dashboard = new ManagerDashboard('one,fixed,<x>,one');
        foreach (['one' => [], 'two' => [], 'fixed' => ['hideable' => false], 'denied' => ['allowed' => false]] as $name => $options) {
            $dashboard->add($name, $options + ['title' => $name, 'body' => static function () use ($name, &$built): string {
                $built[] = $name;
                return $name;
            }]);
        }
        $html = $dashboard->mergeInto('[+dashboard+]');

        // 隠せないカードは、設定に名前があっても出す
        $this->assertSame(['two', 'fixed'], $built);
        $this->assertStringContainsString('name="shown[]" value="one">', $html);
        $this->assertStringContainsString('name="shown[]" value="two" checked>', $html);
        $this->assertStringNotContainsString('value="fixed"', $html);
        $this->assertStringNotContainsString('value="denied"', $html);
        // 1 枚で置いたカードは、利用者の選択によらず出す
        $this->assertStringContainsString('data-dashboard-card="one"', $dashboard->mergeInto('[+dashboard.one+]'));
        $this->assertSame(['one'], ManagerDashboard::parseNames('one,,<x>,one'));
    }


    public function testRestGoesToShorterColumn(): void
    {
        $dashboard = new ManagerDashboard();
        $rows = ['long' => ['left', 9], 'short' => ['right', 2], 'a' => ['auto', 3], 'b' => ['auto', 1], 'c' => ['auto', 1]];
        foreach ($rows as $name => [$place, $count]) {
            $dashboard->add($name, ['place' => $place, 'body' => static function () use ($count): string {
                return '<ul>' . str_repeat('<li></li>', $count) . '</ul>';
            }]);
        }
        $columns = explode('<div class="dashboard__column">', $dashboard->mergeInto('[+dashboard+]'));
        $names = array_map(static function (string $html): string {
            preg_match_all('@data-dashboard-card="(\w+)"@', $html, $matches);
            return implode(',', $matches[1]);
        }, $columns);

        $this->assertSame(['', 'long,c', 'short,a,b'], $names);
    }

    /** グラフの線（<line>）を、一覧の行（<li>）として数えない */
    public function testChartLinesAreNotCountedAsRows(): void
    {
        $dashboard = new ManagerDashboard();
        $bodies = [
            'chart' => ['left', '<svg height="96">' . str_repeat('<line/>', 30) . '</svg>'],
            'rows' => ['right', '<ul>' . str_repeat('<li></li>', 9) . '</ul>'],
            'rest' => ['auto', 'body'],
        ];
        foreach ($bodies as $name => [$place, $body]) {
            $dashboard->add($name, ['place' => $place, 'body' => static function () use ($body): string {
                return $body;
            }]);
        }
        $html = $dashboard->mergeInto('[+dashboard+]');

        $this->assertLessThan(strpos($html, 'data-dashboard-card="rows"'), strpos($html, 'data-dashboard-card="rest"'));
    }

    public function testCloseButtonOnlyForCardsUsersCanHide(): void
    {
        $dashboard = new ManagerDashboard();
        $dashboard->add('one', ['title' => 'one', 'closable' => true, 'body' => static function (): string {
            return 'body';
        }]);

        $this->assertStringContainsString('dashboard-card__close', $dashboard->mergeInto('[+dashboard+]'));
        // テンプレートに 1 枚で置いたカードは隠せないので、× を付けない
        $this->assertStringNotContainsString('dashboard-card__close', $dashboard->mergeInto('[+dashboard.one+]'));
    }

    public function testRejectsUnknownPlace(): void
    {
        $this->expectException(InvalidArgumentException::class);
        (new ManagerDashboard())->add('x', ['place' => 'middle', 'body' => 'time']);
    }

    private function writeLog(string $date, array $entries): void
    {
        $lines = array_map(static function (array $entry): string {
            return json_encode(['timestamp' => date('c', $entry[0]), 'level' => $entry[1], 'message' => str_repeat('x', 200)]) . "\n";
        }, $entries);
        file_put_contents($this->root . "system-{$date}.log", implode('', $lines));
    }

    public function testCountsRecentErrors(): void
    {
        $now = time();
        $this->writeLog(date('Y-m-d', $now), [[$now - 7200, 'error'], [$now - 60, 'critical'], [$now - 50, 'warning'], [$now - 40, 'error']]);

        $this->assertSame(['count' => 2, 'more' => false], SystemLogViewer::countSince($this->root, 'error', $now - 3600));
        $this->assertSame(['count' => 3, 'more' => false], SystemLogViewer::countSince($this->root, 'error', $now - 86400));
        $this->assertSame(['count' => 0, 'more' => false], SystemLogViewer::countSince($this->root . 'nosuch/', 'error', 0));
    }

    public function testStopsReadingLargeLog(): void
    {
        $now = time();
        $this->writeLog(date('Y-m-d', $now), array_fill(0, 50, [$now - 60, 'error']));
        $found = SystemLogViewer::countSince($this->root, 'error', $now - 3600, 3000);

        $this->assertTrue($found['more']);
        $this->assertGreaterThan(0, $found['count']);
        $this->assertLessThan(50, $found['count']);
    }
}
