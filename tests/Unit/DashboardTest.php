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
        foreach (['one' => 'main', 'two' => 'info', 'empty' => 'top'] as $name => $place) {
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
        $this->assertSame(2, substr_count($html, 'class="dashboard__cards"'));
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


    public function testBarHasNoFrame(): void
    {
        $dashboard = new ManagerDashboard();
        $dashboard->add('one', ['title' => 'one', 'place' => 'bar', 'body' => static function (): string {
            return 'body';
        }]);

        $this->assertSame('<div class="dashboard-bar" data-dashboard-card="one">body</div>', $dashboard->mergeInto('[+dashboard.one+]'));
        // 見出しは「表示する項目」の名前に使う
        $this->assertStringContainsString('value="one" checked>one</label>', $dashboard->mergeInto('[+dashboard+]'));
    }

    public function testIconIsAMaskOfTheGivenImage(): void
    {
        $dashboard = new ManagerDashboard();
        $dashboard->add('one', ['title' => 'one', 'icon' => 'a"b.svg', 'body' => static function (): string {
            return 'body';
        }]);

        $this->assertStringContainsString('mask-image:url(&quot;a&quot;b.svg&quot;)"', $dashboard->mergeInto('[+dashboard.one+]'));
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
