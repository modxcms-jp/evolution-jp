<?php

use PHPUnit\Framework\TestCase;

/** ページの表示を知らせるスクリプトの差し込みと、知らせの送り元の確かめ */
final class PageViewsTest extends TestCase
{
    public function testLeavesHtmlWithoutBodyUntouched(): void
    {
        $this->assertSame('<p>part</p>', EvoPageViews::addScript('<p>part</p>', 1));
        $this->assertSame('<body></body>', EvoPageViews::addScript('<body></body>', 0));
    }

    /** @dataProvider paths */
    public function testAcceptsOnlyPathsOfThisSite(bool $expected, string $path): void
    {
        $this->assertSame($expected, EvoMissingPages::isPath($path));
    }

    public static function paths(): array
    {
        return [
            'page' => [true, '/old/news.html'],
            'encoded' => [true, '/%E3%83%8B%E3%83%A5%E3%83%BC%E3%82%B9'],
            'id' => [true, '/sub/index.php?id=12'],
            'other query' => [false, '/news.html?mail=a@example.com'],
            'id with more' => [false, '/index.php?id=12&mail=a'],
            'other host' => [false, '//example.com/'],
            'backslash' => [false, '/\\example.com/'],
            'scheme' => [false, 'javascript:alert(1)'],
            'space' => [false, '/a b'],
            'newline' => [false, "/a\n"],
            'too long' => [false, '/' . str_repeat('a', 1000)],
        ];
    }

    public function testLabelIsReadable(): void
    {
        $this->assertSame('/ニュース', EvoMissingPages::label('/%E3%83%8B%E3%83%A5%E3%83%BC%E3%82%B9'));
        // 文字として読めないバイトと制御文字は、符号化したまま
        $this->assertSame('/%FF', EvoMissingPages::label('/%FF'));
        $this->assertSame('/a%0Ab', EvoMissingPages::label('/a%0Ab'));
    }

    /** @dataProvider origins */
    public function testAcceptsOnlySameSite(bool $expected, string $fetchSite, string $origin, string $host): void
    {
        $this->assertSame($expected, EvoPageViews::isSameSite($fetchSite, $origin, $host));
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
