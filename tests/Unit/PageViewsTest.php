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
