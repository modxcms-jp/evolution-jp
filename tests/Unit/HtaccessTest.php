<?php

use PHPUnit\Framework\TestCase;

/**
 * フレンドリー URL 用の .htaccess を置く処理。利用者が書いた規則に触らないことが前提
 */
final class HtaccessTest extends TestCase
{
    private $dir;

    protected function setUp(): void
    {
        $this->dir = sys_get_temp_dir() . '/evo-htaccess-' . bin2hex(random_bytes(6)) . '/';
        mkdir($this->dir);
    }

    protected function tearDown(): void
    {
        foreach (scandir($this->dir) as $name) {
            if (is_file($this->dir . $name)) {
                unlink($this->dir . $name);
            }
        }
        rmdir($this->dir);
    }

    private function sample(): void
    {
        copy(__DIR__ . '/../../sample.htaccess', $this->dir . 'sample.htaccess');
    }

    public function testIisIsSkippedAndNothingIsWritten(): void
    {
        $this->sample();
        $this->assertSame(EvoHtaccess::SKIPPED, EvoHtaccess::ensure($this->dir, '/', false, 'Microsoft-IIS/10.0'));
        $this->assertFileDoesNotExist($this->dir . '.htaccess');
    }

    public function testNothingToPlace(): void
    {
        $this->assertSame(EvoHtaccess::NO_SAMPLE, EvoHtaccess::ensure($this->dir, '/', false));
    }

    public function testSampleIsPlacedWithRewriteBase(): void
    {
        $this->sample();
        $this->assertSame(EvoHtaccess::PLACED, EvoHtaccess::ensure($this->dir, '/blog/', false, 'Apache'));
        $this->assertFileDoesNotExist($this->dir . 'sample.htaccess');
        $this->assertStringContainsString('RewriteBase /blog', file_get_contents($this->dir . '.htaccess'));
    }

    public function testRulesAreAddedInsideMarkersAndUserRulesStay(): void
    {
        $this->sample();
        $mine = "# my rules\nOptions -Indexes\n";
        file_put_contents($this->dir . '.htaccess', $mine);
        $this->assertSame(EvoHtaccess::ADDED, EvoHtaccess::ensure($this->dir, '/sub/', false));
        $body = file_get_contents($this->dir . '.htaccess');
        $this->assertStringStartsWith($mine, $body);
        $this->assertStringContainsString(EvoHtaccess::MARKER_BEGIN, $body);
        $this->assertStringContainsString(EvoHtaccess::MARKER_END, $body);
        $this->assertStringContainsString('RewriteBase /sub', $body);
    }

    public function testRewriteBaseIsReplacedOnlyInsideTheMarkedBlock(): void
    {
        $original = "RewriteBase /mine\n" . EvoHtaccess::MARKER_BEGIN . "\nRewriteEngine On\nRewriteBase /\n" . EvoHtaccess::MARKER_END . "\n";
        file_put_contents($this->dir . '.htaccess', $original);
        $this->assertSame(EvoHtaccess::EXISTS, EvoHtaccess::ensure($this->dir, '/new/', true));
        $this->assertSame(
            "RewriteBase /mine\n" . EvoHtaccess::MARKER_BEGIN . "\nRewriteEngine On\nRewriteBase /new\n" . EvoHtaccess::MARKER_END . "\n",
            file_get_contents($this->dir . '.htaccess')
        );
    }

    public function testExistingRulesAreLeftAloneWithoutRewriteBaseOption(): void
    {
        $original = "RewriteEngine On\nRewriteBase /old\n";
        file_put_contents($this->dir . '.htaccess', $original);
        $this->assertSame(EvoHtaccess::EXISTS, EvoHtaccess::ensure($this->dir, '/new/', false));
        $this->assertSame($original, file_get_contents($this->dir . '.htaccess'));
    }

    public function testNoRulesAndNoSampleReportsNoRewrite(): void
    {
        file_put_contents($this->dir . '.htaccess', "Options -Indexes\n");
        $this->assertSame(EvoHtaccess::NO_REWRITE, EvoHtaccess::ensure($this->dir, '/', false));
        $this->assertSame("Options -Indexes\n", file_get_contents($this->dir . '.htaccess'));
    }

    public function testStateTellsMissingNoRewriteAndExistsWithoutWriting(): void
    {
        $this->sample();
        $this->assertSame(EvoHtaccess::MISSING, EvoHtaccess::state($this->dir));
        $this->assertFileDoesNotExist($this->dir . '.htaccess');
        $this->assertFileExists($this->dir . 'sample.htaccess');

        file_put_contents($this->dir . '.htaccess', "Options -Indexes\n");
        $this->assertSame(EvoHtaccess::NO_REWRITE, EvoHtaccess::state($this->dir));
        $this->assertSame("Options -Indexes\n", file_get_contents($this->dir . '.htaccess'));

        file_put_contents($this->dir . '.htaccess', "RewriteEngine On\n");
        $this->assertSame(EvoHtaccess::EXISTS, EvoHtaccess::state($this->dir));
        $this->assertSame("RewriteEngine On\n", file_get_contents($this->dir . '.htaccess'));
    }

    public function testDotFileRuleIsPlacedOnlyInNewHtaccess(): void
    {
        $this->sample();
        $this->assertFalse(EvoHtaccess::blocksDotFiles($this->dir, 'Apache'));
        EvoHtaccess::ensure($this->dir, '/blog/', false, 'Apache');
        $this->assertTrue(EvoHtaccess::blocksDotFiles($this->dir, 'Apache/2.4.62 (Debian)'));
        $this->assertTrue(EvoHtaccess::blocksDotFiles($this->dir, 'LiteSpeed'));
        $this->assertFalse(EvoHtaccess::blocksDotFiles($this->dir, 'nginx/1.26.0'));
        // RewriteBase を書き換えても、目印の前の規則は残る
        EvoHtaccess::ensure($this->dir, '/sub/', true, 'Apache');
        $this->assertTrue(EvoHtaccess::blocksDotFiles($this->dir, 'Apache'));
    }

    public function testDotFileRuleIsNotAddedToExistingHtaccess(): void
    {
        $this->sample();
        file_put_contents($this->dir . '.htaccess', "Options -Indexes\n");
        $this->assertSame(EvoHtaccess::ADDED, EvoHtaccess::ensure($this->dir, '/', false, 'Apache'));
        $this->assertFalse(EvoHtaccess::blocksDotFiles($this->dir, 'Apache'));
        // コメントにした行は、効いていないとみなす
        file_put_contents($this->dir . '.htaccess', "RewriteEngine On\n# " . EvoHtaccess::DOTFILE_RULE . "\n");
        $this->assertFalse(EvoHtaccess::blocksDotFiles($this->dir, 'Apache'));
        file_put_contents($this->dir . '.htaccess', "RewriteEngine On\r\n  " . EvoHtaccess::DOTFILE_RULE . "\r\n");
        $this->assertTrue(EvoHtaccess::blocksDotFiles($this->dir, 'Apache'));
        // RewriteEngine On がなければ、規則は効かない
        foreach (['', "RewriteEngine Off\n", "# RewriteEngine On\n"] as $engine) {
            file_put_contents($this->dir . '.htaccess', $engine . EvoHtaccess::DOTFILE_RULE . "\n");
            $this->assertFalse(EvoHtaccess::blocksDotFiles($this->dir, 'Apache'));
        }
    }

    public function testApiRuleIsInTheSample(): void
    {
        $this->assertStringContainsString("\n" . EvoHtaccess::API_RULE . "\n", file_get_contents(__DIR__ . '/../../sample.htaccess'));
    }

    /** @dataProvider apiUrls */
    public function testRoutesToApi(string $path, bool $expected): void
    {
        $this->sample();
        $this->assertFalse(EvoHtaccess::routesToApi($this->dir, $path));
        rename($this->dir . 'sample.htaccess', $this->dir . '.htaccess');
        $this->assertSame($expected, EvoHtaccess::routesToApi($this->dir, $path));
    }

    public static function apiUrls(): array
    {
        return [
            ['api/v1', true],
            ['api/v1/items', true],
            ['api/shop/v2/', true],
            ['api/', false],
            ['api/guide', false],
            ['api/v1.html', false],
            ['docs/api/v1', false],
        ];
    }
}
