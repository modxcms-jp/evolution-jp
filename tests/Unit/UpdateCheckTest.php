<?php

use PHPUnit\Framework\TestCase;

/**
 * 新しいバージョンの確認の、間隔・記録・排他・失敗の残し方。通信はせず、一覧を返す処理を渡す
 */
final class UpdateCheckTest extends TestCase
{
    private const NOW = 1800000000;

    private $dir;

    /** @var string[] システムログに残すはずの理由 */
    private $logged = [];

    protected function setUp(): void
    {
        $this->dir = sys_get_temp_dir() . '/evo-update-' . bin2hex(random_bytes(6));
        mkdir($this->dir);
        putenv('ONLINE_UPDATE');
    }

    protected function tearDown(): void
    {
        putenv('ONLINE_UPDATE');
        foreach (glob($this->dir . '/*') as $file) {
            unlink($file);
        }
        rmdir($this->dir);
    }

    private function check(): EvoUpdateCheck
    {
        return new EvoUpdateCheck($this->dir, function (string $error): void {
            $this->logged[] = $error;
        });
    }

    private static function returns(string ...$tags): callable
    {
        return static function () use ($tags): array {
            return array_map(static function (string $tag): array {
                return ['tag_name' => $tag, 'prerelease' => false, 'draft' => false];
            }, $tags);
        };
    }

    private static function fails(string $message = 'no route'): callable
    {
        return static function () use ($message): array {
            throw new RuntimeException($message);
        };
    }

    private function record(): array
    {
        return json_decode(file_get_contents($this->dir . '/update_check.json'), true);
    }

    public function testKeepsTheIntervalUnlessForced(): void
    {
        $this->assertTrue($this->check()->due(self::NOW));
        $this->assertSame('checked', $this->check()->run(self::NOW, false, self::returns('release-1.4.1'))['state']);
        $this->assertFalse($this->check()->due(self::NOW + 86399));
        $this->assertSame('fresh', $this->check()->run(self::NOW + 86399, false, self::fails())['state']);
        $this->assertSame('checked', $this->check()->run(self::NOW + 1, true, self::returns())['state']);
        $this->assertTrue($this->check()->due(self::NOW + 1 + 86400));
    }

    public function testATimeInTheFutureIsExpired(): void
    {
        $this->check()->run(self::NOW, false, self::returns());
        $this->assertTrue($this->check()->due(self::NOW - 1));
    }

    public function testABrokenRecordCountsAsNone(): void
    {
        file_put_contents($this->dir . '/update_check.json', '{"checked_at":');
        $this->assertTrue($this->check()->due(self::NOW));
        $this->assertSame(['same' => null, 'other' => null], $this->check()->notice('1.4.0'));
    }

    public function testTheTimeIsWrittenBeforeFetching(): void
    {
        $seen = null;
        $this->check()->run(self::NOW, false, function () use (&$seen): array {
            $seen = $this->record()['checked_at'];
            return [];
        });
        $this->assertSame(self::NOW, $seen);
    }

    public function testKeepsOnlyPublishedTags(): void
    {
        $this->check()->run(self::NOW, false, static function (): array {
            return [
                ['tag_name' => 'release-1.4.1', 'html_url' => 'https://example.com/'],
                ['tag_name' => 'release-1.3.4J'],
                ['tag_name' => 'release-1.4.2', 'prerelease' => true],
                ['tag_name' => 'release-1.4.3', 'draft' => true],
                ['tag_name' => 'release-1.4.4<script>'],
                ['tag_name' => 'v1.4.5'],
                ['tag_name' => ['release-1.4.6']],
                'release-1.4.7',
            ];
        });
        $this->assertSame([['tag_name' => 'release-1.4.1'], ['tag_name' => 'release-1.3.4J']], $this->record()['releases']);
    }

    public function testAFailureKeepsThePreviousListAndIsLoggedOnce(): void
    {
        $this->check()->run(self::NOW, false, self::returns('release-1.4.1'));
        $this->assertSame(['state' => 'failed', 'error' => 'no route'], $this->check()->run(self::NOW, true, self::fails()));
        $this->check()->run(self::NOW, true, self::fails('again'));
        $this->assertSame(['no route'], $this->logged);
        $this->assertTrue($this->record()['failed']);
        $this->assertSame('release-1.4.1', $this->check()->notice('1.4.0')['same']);
    }

    public function testTheReasonIsNotWrittenToTheRecord(): void
    {
        $result = $this->check()->run(self::NOW, false, self::fails('rate limit exceeded for 203.0.113.5'));
        $this->assertSame('rate limit exceeded for 203.0.113.5', $result['error']);
        $this->assertStringNotContainsString('203.0.113.5', file_get_contents($this->dir . '/update_check.json'));
        $this->assertSame(['checked_at', 'failed', 'releases'], array_keys($this->record()));
    }

    public function testAWarningWhileFetchingBecomesTheReason(): void
    {
        $result = $this->check()->run(self::NOW, false, static function (): array {
            return (array) file_get_contents('/nonexistent/releases');
        });
        $this->assertSame('failed', $result['state']);
        $this->assertStringContainsString('No such file or directory', $result['error']);
    }

    public function testDoesNothingWhileAnotherRequestHoldsTheLock(): void
    {
        $lock = fopen($this->dir . '/update_check.lock', 'c');
        flock($lock, LOCK_EX);
        $this->assertSame('busy', $this->check()->run(self::NOW, false, self::fails())['state']);
        $this->assertFileDoesNotExist($this->dir . '/update_check.json');
        fclose($lock);
    }

    public function testDoesNotFetchWhenTheRecordCannotBeWritten(): void
    {
        $called = false;
        $check = new EvoUpdateCheck($this->dir . '/missing', static function (): void {
        });
        $result = $check->run(self::NOW, false, static function () use (&$called): array {
            $called = true;
            return [];
        });
        $this->assertSame('failed', $result['state']);
        $this->assertFalse($called);
    }

    public function testNoticeFollowsTheInstalledVersion(): void
    {
        $this->check()->run(self::NOW, false, self::returns('release-1.4.1', 'release-1.5.0'));
        $this->assertSame(['same' => 'release-1.4.1', 'other' => 'release-1.5.0'], $this->check()->notice('1.4.0'));
        $this->assertSame(['same' => null, 'other' => 'release-1.5.0'], $this->check()->notice('1.4.1'));
        $this->assertSame(['same' => null, 'other' => null], $this->check()->notice('1.5.0'));
    }

    public function testAClosedNoticeStaysHiddenUntilTheNextVersion(): void
    {
        $this->check()->run(self::NOW, false, self::returns('release-1.4.1', 'release-1.5.0'));
        $closed = $this->check()->close('release-1.4.1', '', '1.4.0');
        $this->assertSame('release-1.4.1', $closed);
        $this->assertSame(['same' => null, 'other' => 'release-1.5.0'], $this->check()->notice('1.4.0', $closed));
        $closed = $this->check()->close('release-1.5.0', $closed, '1.4.0');
        $this->assertSame('release-1.4.1,release-1.5.0', $closed);

        $this->check()->run(self::NOW, true, self::returns('release-1.4.1', 'release-1.4.2', 'release-1.5.0'));
        $this->assertSame(['same' => 'release-1.4.2', 'other' => null], $this->check()->notice('1.4.0', $closed));
        $this->assertSame('release-1.4.2,release-1.5.0', $this->check()->close('release-1.4.2', $closed, '1.4.0'));
    }

    public function testClosingKeepsNothingThatIsNotShown(): void
    {
        $this->check()->run(self::NOW, false, self::returns('release-1.4.1'));
        $this->assertSame('', $this->check()->close('release-9.9.9', 'release-1.3.0', '1.4.0'));
    }

    /** @dataProvider modeProvider */
    public function testMode(string $value, string $mode): void
    {
        putenv("ONLINE_UPDATE={$value}");
        $this->assertSame($mode, EvoUpdateCheck::mode());
    }

    public static function modeProvider(): array
    {
        return [['off', 'off'], ['check', 'check'], ['apply', 'apply'], ['of', 'invalid'], ['', 'invalid'], ['false', 'invalid'], ['null', 'invalid']];
    }

    public function testNeitherFetchesNorTellsWhenOffOrInvalid(): void
    {
        $this->check()->run(self::NOW, false, self::returns('release-1.4.1'));
        foreach (['off' => 'off', 'of' => 'invalid'] as $value => $state) {
            putenv("ONLINE_UPDATE={$value}");
            $this->assertFalse($this->check()->due(self::NOW + 86400));
            $this->assertSame($state, $this->check()->run(self::NOW, true, self::fails())['state']);
            $this->assertSame(['same' => null, 'other' => null], $this->check()->notice('1.4.0'));
        }
    }

    public function testApplyTellsTheSameAsCheck(): void
    {
        putenv('ONLINE_UPDATE=apply');
        $this->assertTrue($this->check()->due(self::NOW));
        $this->assertSame('checked', $this->check()->run(self::NOW, false, self::returns('release-1.4.1'))['state']);
        $this->assertSame('release-1.4.1', $this->check()->notice('1.4.0')['same']);
    }
}
