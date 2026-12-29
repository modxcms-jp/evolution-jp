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
        $this->assertSame(EvoHtaccess::OUTDATED, EvoHtaccess::ensure($this->dir, '/new/', true));
        $this->assertSame(
            "RewriteBase /mine\n" . EvoHtaccess::MARKER_BEGIN . "\nRewriteEngine On\nRewriteBase /new\n" . EvoHtaccess::MARKER_END . "\n",
            file_get_contents($this->dir . '.htaccess')
        );
    }

    public function testExistingRulesAreLeftAloneWithoutRewriteBaseOption(): void
    {
        $original = "RewriteEngine On\nRewriteBase /old\n";
        file_put_contents($this->dir . '.htaccess', $original);
        $this->assertSame(EvoHtaccess::OUTDATED, EvoHtaccess::ensure($this->dir, '/new/', false));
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

    private const OLD_BLOCK = "# BEGIN MODX\nRewriteEngine On\nRewriteBase /blog\n\nRewriteRule ^(manager|assets)/.*$ - [L]\n"
        . "RewriteRule \\.(jpg|jpeg|png|gif|ico)$ - [L]\n\nRewriteCond %{REQUEST_FILENAME} !-f\nRewriteCond %{REQUEST_FILENAME}/index.html !-f\n"
        . "RewriteCond %{REQUEST_FILENAME}/index.php !-f\nRewriteRule . index.php [L]\n# END MODX\n";

    private function ensureOn(string $body): array
    {
        $this->sample();
        file_put_contents($this->dir . '.htaccess', $body);
        $result = EvoHtaccess::ensure($this->dir, '/blog/', false, 'Apache');
        return [$result, file_get_contents($this->dir . '.htaccess')];
    }

    /** @dataProvider lineEnds */
    public function testReleasedBlockIsUpdatedAndTheRestStays(string $eol): void
    {
        $before = "# mine {$eol}Options -Indexes{$eol}";
        $after = "{$eol}# after{$eol}";
        [$result, $body] = $this->ensureOn($before . str_replace("\n", $eol, self::OLD_BLOCK) . $after);
        $this->assertSame(EvoHtaccess::UPDATED, $result);
        $expected = str_replace(
            "RewriteRule ^(manager|assets)/.*$ - [L]\n",
            "RewriteRule ^(manager|assets)/.*$ - [L]\n" . EvoHtaccess::API_RULE . "\n",
            self::OLD_BLOCK
        );
        $this->assertSame($before . str_replace("\n", $eol, $expected) . $after, $body);
        // 2 回目は何も変えない
        $this->assertSame(EvoHtaccess::EXISTS, EvoHtaccess::ensure($this->dir, '/blog/', false, 'Apache'));
        $this->assertSame($body, file_get_contents($this->dir . '.htaccess'));
    }

    public static function lineEnds(): array
    {
        return [["\n"], ["\r\n"]];
    }

    public function testDotFileRuleInTheBlockIsKeptOnUpdate(): void
    {
        [$result, $body] = $this->ensureOn(str_replace("On\n", "On\n" . EvoHtaccess::DOTFILE_RULE . "\n", self::OLD_BLOCK));
        $this->assertSame(EvoHtaccess::UPDATED, $result);
        $this->assertStringContainsString("RewriteEngine On\n" . EvoHtaccess::DOTFILE_RULE . "\nRewriteBase /blog\n", $body);
        $this->assertStringContainsString(EvoHtaccess::API_RULE, $body);
    }

    public function testEditedBlockIsNotUpdated(): void
    {
        $edited = str_replace('|ico)', '|ico|webp)', self::OLD_BLOCK);
        $this->assertSame([EvoHtaccess::OUTDATED, $edited], $this->ensureOn($edited));
    }

    public function testRulesWithoutMarkersAreNotUpdated(): void
    {
        $old = str_replace(['# BEGIN MODX', '# END MODX'], '', self::OLD_BLOCK);
        $this->assertSame([EvoHtaccess::OUTDATED, $old], $this->ensureOn($old));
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
