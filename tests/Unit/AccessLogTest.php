<?php

use PHPUnit\Framework\TestCase;

/** アクセスログに残す値の整え方と、ページの表示の知らせの確かめ */
final class AccessLogTest extends TestCase
{
    public function testLeavesHtmlWithoutBodyUntouched(): void
    {
        $this->assertSame('<p>part</p>', EvoAccessBeacon::addScript('<p>part</p>', 1));
        $this->assertSame('<body></body>', EvoAccessBeacon::addScript('<body></body>', 0));
    }

    /** @dataProvider paths */
    public function testKeepsOnlyThePathOfThisSite(string $expected, string $url): void
    {
        $this->assertSame($expected, EvoAccessLog::path($url));
    }

    public static function paths(): array
    {
        return [
            'page' => ['/old/news.html', '/old/news.html'],
            'encoded' => ['/%E3%83%8B', '/%E3%83%8B'],
            'raw bytes' => ['/%E3%83%8B%20a%0A', "/ニ a\n"],
            'query' => ['/news.html', '/news.html?mail=a@example.com'],
            'fragment' => ['/news.html', '/news.html#token=x?id=1'],
            'id' => ['/sub/index.php?id=12', '/sub/index.php?mail=a&id=12&token=b'],
            'id of another file' => ['/news.html', '/news.html?id=12'],
            'not a number' => ['/index.php', '/index.php?id=12a'],
            'array' => ['/index.php', '/index.php?id[]=12'],
            'other host' => ['', '//example.com/'],
            'backslash' => ['', '/\\example.com/'],
            'scheme' => ['', 'javascript:alert(1)'],
            'empty' => ['', ''],
        ];
    }

    public function testCutsLongUrls(): void
    {
        $this->assertSame(1000, strlen(EvoAccessLog::path('/' . str_repeat('あ', 1000))));
    }

    /** @dataProvider referers */
    public function testRefererDropsQueryAndCredentials(string $expected, string $url): void
    {
        $this->assertSame($expected, EvoAccessLog::referer($url, 'www.example.com'));
    }

    public static function referers(): array
    {
        return [
            'none' => ['', ''],
            'path' => ['/a.html', '/a.html?x=1'],
            'this site' => ['/a.html', 'https://WWW.example.com/a.html?token=x#y'],
            'this site by id' => ['/index.php?id=3', 'https://www.example.com/index.php?id=3&token=x'],
            'this site without a path' => ['/', 'https://www.example.com'],
            'other site' => ['https://search.example.net/find', 'https://user:pass@search.example.net/find?q=name#top'],
            'other port' => ['http://www.example.com:8080/', 'http://www.example.com:8080/'],
            'other scheme' => ['', 'android-app://com.example/'],
            'script' => ['', 'javascript:alert(1)'],
            'broken' => ['', 'http://'],
        ];
    }

    /** @dataProvider userAgents */
    public function testFindsDeclaredBots(bool $expected, string $userAgent): void
    {
        $this->assertSame($expected, EvoAccessLog::isBot($userAgent));
    }

    public static function userAgents(): array
    {
        return [
            'chrome' => [false, 'Mozilla/5.0 (Windows NT 10.0; Win64; x64) AppleWebKit/537.36 (KHTML, like Gecko) Chrome/140.0.0.0 Safari/537.36'],
            'iphone' => [false, 'Mozilla/5.0 (iPhone; CPU iPhone OS 18_0 like Mac OS X) AppleWebKit/605.1.15 (KHTML, like Gecko) Version/18.0 Mobile/15E148 Safari/604.1'],
            'cubot phone' => [false, 'Mozilla/5.0 (Linux; Android 13; CUBOT P80) AppleWebKit/537.36 (KHTML, like Gecko) Chrome/140.0.0.0 Mobile Safari/537.36'],
            'googlebot' => [true, 'Mozilla/5.0 (compatible; Googlebot/2.1; +http://www.google.com/bot.html)'],
            'yahoo' => [true, 'Mozilla/5.0 (compatible; Yahoo! Slurp; http://help.yahoo.com/help/us/ysearch/slurp)'],
            'headless' => [true, 'Mozilla/5.0 (X11; Linux x86_64) AppleWebKit/537.36 (KHTML, like Gecko) HeadlessChrome/140.0.0.0 Safari/537.36'],
            'curl' => [true, 'curl/8.5.0'],
            'none' => [true, ''],
        ];
    }

    public function testVisitorIdIsHexOnly(): void
    {
        $this->assertTrue(EvoAccessLog::isVisitorId(bin2hex(random_bytes(16))));
        $this->assertFalse(EvoAccessLog::isVisitorId(str_repeat('a', 31)));
        $this->assertFalse(EvoAccessLog::isVisitorId(str_repeat('g', 32)));
        $this->assertFalse(EvoAccessLog::isVisitorId(str_repeat('a', 32) . "\n"));
    }

    public function testFirstDayIncludesToday(): void
    {
        $now = strtotime('2026-03-01 23:59:59');
        $this->assertSame('2026-03-01', EvoAccessLog::firstDay(1, $now));
        $this->assertSame('2026-01-31', EvoAccessLog::firstDay(30, $now));
    }

    public function testLabelIsReadable(): void
    {
        $this->assertSame('/ニュース', EvoAccessAnalytics::label('/%E3%83%8B%E3%83%A5%E3%83%BC%E3%82%B9'));
        // 文字として読めないバイトと制御文字は、符号化したまま
        $this->assertSame('/%FF', EvoAccessAnalytics::label('/%FF'));
        $this->assertSame('/a%0Ab', EvoAccessAnalytics::label('/a%0Ab'));
    }

    /** @dataProvider origins */
    public function testAcceptsOnlySameSite(bool $expected, string $fetchSite, string $origin, string $host): void
    {
        $this->assertSame($expected, EvoAccessBeacon::isSameSite($fetchSite, $origin, $host));
    }

    public static function origins(): array
    {
        return [
            'same-origin' => [true, 'same-origin', '', ''],
            // リバースプロキシで Host が変わっていても、ブラウザーの判定を使う
            'behind a proxy' => [true, 'same-origin', 'https://www.example.com', 'internal:8080'],
            'same-site' => [false, 'same-site', 'https://a.example.com', 'www.example.com'],
            'cross-site' => [false, 'cross-site', 'https://www.example.com', 'www.example.com'],
            'old browser' => [true, '', 'https://www.Example.com', 'www.example.com'],
            'old browser with port' => [true, '', 'http://localhost:8080', 'localhost:8080'],
            'other host' => [false, '', 'https://example.net', 'www.example.com'],
            'no information' => [false, '', '', 'www.example.com'],
            'opaque origin' => [false, '', 'null', 'www.example.com'],
        ];
    }
}
