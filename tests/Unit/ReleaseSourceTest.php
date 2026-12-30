<?php

use PHPUnit\Framework\TestCase;

/**
 * 取るリリースの選び方と、応答の状態の読み方。
 * 系列をまたぐ更新はバージョンを指定したときだけ行うので、pick() は今と同じ系列に限る
 */
final class ReleaseSourceTest extends TestCase
{
    private static function release(string $tag, bool $prerelease = false, bool $draft = false): array
    {
        return ['tag_name' => $tag, 'prerelease' => $prerelease, 'draft' => $draft];
    }

    /** @dataProvider seriesProvider */
    public function testSeries(string $version, string $expected): void
    {
        $this->assertSame($expected, EvoReleaseSource::series($version));
    }

    public static function seriesProvider(): array
    {
        return [
            ['1.3.2J', '1.3'],
            ['release-1.3.2J', '1.3'],
            ['1.4.0', '1.4'],
            ['1.3.0rc2', '1.3'],
            ['1.10.3', '1.10'],
            ['', ''],
            ['dev', ''],
        ];
    }

    public function testPickReleaseTakesTheNewestOfTheSameSeriesByNumber(): void
    {
        $releases = [
            self::release('release-1.3.9J'),
            self::release('release-1.3.10J'),
            self::release('release-1.2.4J'),
            self::release('release-1.4.0'),
        ];
        $picked = EvoReleaseSource::pick($releases, '1.3.2J');
        $this->assertSame('release-1.3.10J', $picked['tag_name']);
    }

    public function testPickReleaseNeverCrossesTheSeries(): void
    {
        $releases = [self::release('release-1.5.0'), self::release('release-1.4.1'), self::release('release-1.3.2J')];
        $this->assertSame('release-1.4.1', EvoReleaseSource::pick($releases, '1.4.0')['tag_name']);
        $this->assertNull(EvoReleaseSource::pick([self::release('release-1.5.0')], '1.4.2'));
    }

    public function testPickReleaseSkipsOldPrereleaseDraftAndForeignTags(): void
    {
        $releases = [
            self::release('release-1.4.0'),
            self::release('release-1.3.9'),
            self::release('release-1.4.2', true),
            self::release('release-1.4.3', false, true),
            self::release('v1.4.4'),
            self::release('release-1.4.5rc1'),
            ['prerelease' => false],
        ];
        $this->assertNull(EvoReleaseSource::pick($releases, '1.4.0'));
        $this->assertNull(EvoReleaseSource::pick([], '1.4.0'));
    }

    public function testPickReleaseComparesAcrossTheJSuffix(): void
    {
        $this->assertNull(EvoReleaseSource::pick([self::release('release-1.3.2J')], '1.3.2J'));
        $this->assertSame(
            'release-1.3.3J',
            EvoReleaseSource::pick([self::release('release-1.3.3J')], '1.3.2J')['tag_name']
        );
    }

    public function testHttpStatusUsesTheLastStatusLine(): void
    {
        $this->assertSame(200, EvoReleaseSource::status(['HTTP/1.1 302 Found', 'Location: x', 'HTTP/2 200 ']));
        $this->assertSame(404, EvoReleaseSource::status(['HTTP/1.1 404 Not Found']));
        $this->assertSame(0, EvoReleaseSource::status([]));
    }

    public function testStatusLineIsTheHttpLineNotTheLastHeader(): void
    {
        $this->assertSame(
            'HTTP/2 404 ',
            EvoReleaseSource::statusLine(['HTTP/1.1 302 Found', 'HTTP/2 404 ', 'Content-Type: text/plain'])
        );
        $this->assertSame('no response', EvoReleaseSource::statusLine([]));
    }

    public function testNewestOfOtherSeriesIsNewerThanTheInstalledVersion(): void
    {
        $releases = [
            self::release('release-1.3.9J'),
            self::release('release-1.4.1'),
            self::release('release-1.5.0'),
            self::release('release-1.5.1'),
            self::release('release-1.6.0', true),
        ];
        $this->assertSame('release-1.5.1', EvoReleaseSource::newestOfOtherSeries($releases, '1.4.0')['tag_name']);
        $this->assertNull(EvoReleaseSource::newestOfOtherSeries([self::release('release-1.3.9J')], '1.4.0'));
        $this->assertNull(EvoReleaseSource::newestOfOtherSeries([self::release('release-1.4.1')], '1.4.0'));
    }

    public function testAPrereleaseSiteIsToldAboutTheRelease(): void
    {
        $picked = EvoReleaseSource::pick([self::release('release-1.4.0')], '1.4.0-beta.2');
        $this->assertSame('release-1.4.0', $picked['tag_name']);
    }

    public function testUserAgentCarriesNoVersionNorUrl(): void
    {
        $this->assertDoesNotMatchRegularExpression('~[0-9]|://~', EvoReleaseSource::USER_AGENT);
    }
}
