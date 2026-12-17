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
}
