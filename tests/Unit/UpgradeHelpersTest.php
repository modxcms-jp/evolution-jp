<?php

use PHPUnit\Framework\TestCase;

require_once __DIR__ . '/../../manager/includes/version_requirement.class.inc.php';
require_once __DIR__ . '/../../manager/includes/cli/cli-helpers.php';

/**
 * php evo.php system:upgrade の判定（#668）。版の比べ・系列・リリースの選択・zip の項目の確かめ・引き継ぐファイル。
 * 系列をまたぐ更新は版を指定したときだけ行うので、引数なしで選ぶリリースは今の版と同じ系列に限る
 */
final class UpgradeHelpersTest extends TestCase
{
    private $dir;

    protected function setUp(): void
    {
        $this->dir = sys_get_temp_dir() . '/evo-upgrade-' . bin2hex(random_bytes(6));
        mkdir($this->dir);
    }

    protected function tearDown(): void
    {
        upgrade_rmdir($this->dir);
    }

    private function put(string $rel, string $body = ''): void
    {
        $path = $this->dir . '/' . $rel;
        if (!is_dir(dirname($path))) {
            mkdir(dirname($path), 0755, true);
        }
        file_put_contents($path, $body);
    }

    private static function release(string $tag, bool $prerelease = false, bool $draft = false): array
    {
        return ['tag_name' => $tag, 'prerelease' => $prerelease, 'draft' => $draft];
    }

    /** @dataProvider seriesProvider */
    public function testSeries(string $version, string $expected): void
    {
        $this->assertSame($expected, upgrade_series($version));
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

    public function testReadVersion(): void
    {
        $this->put('v.php', "<?php\n\$modx_version = '1.4.0';    // c\n\$modx_php_min = \"7.4.0\";\n");
        $this->assertSame('1.4.0', upgrade_read_version($this->dir . '/v.php'));
        $this->assertSame('7.4.0', upgrade_read_version($this->dir . '/v.php', 'modx_php_min'));
        $this->assertSame('', upgrade_read_version($this->dir . '/v.php', 'modx_missing'));
        $this->assertSame('', upgrade_read_version($this->dir . '/none.php'));
    }

    public function testPickReleaseTakesTheNewestOfTheSameSeriesByNumber(): void
    {
        $releases = [
            self::release('release-1.3.9J'),
            self::release('release-1.3.10J'),
            self::release('release-1.2.4J'),
            self::release('release-1.4.0'),
        ];
        $picked = upgrade_pick_release($releases, '1.3.2J');
        $this->assertSame('release-1.3.10J', $picked['tag_name']);
    }

    public function testPickReleaseNeverCrossesTheSeries(): void
    {
        $releases = [self::release('release-1.5.0'), self::release('release-1.4.1'), self::release('release-1.3.2J')];
        $this->assertSame('release-1.4.1', upgrade_pick_release($releases, '1.4.0')['tag_name']);
        $this->assertNull(upgrade_pick_release([self::release('release-1.5.0')], '1.4.2'));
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
        $this->assertNull(upgrade_pick_release($releases, '1.4.0'));
        $this->assertNull(upgrade_pick_release([], '1.4.0'));
    }

    public function testPickReleaseComparesAcrossTheJSuffix(): void
    {
        $this->assertNull(upgrade_pick_release([self::release('release-1.3.2J')], '1.3.2J'));
        $this->assertSame(
            'release-1.3.3J',
            upgrade_pick_release([self::release('release-1.3.3J')], '1.3.2J')['tag_name']
        );
    }

    /** @dataProvider unsafeEntryProvider */
    public function testUnsafeZipEntries(string $name): void
    {
        $this->assertSame($name, upgrade_check_zip_entries(['manager/a.php', $name]));
    }

    public static function unsafeEntryProvider(): array
    {
        return [
            ['../escape.txt'],
            ['manager/../../escape.txt'],
            ['/etc/passwd'],
            ['C:evil.php'],
            ["manager\\evil.php"],
            ["manager/a\0.php"],
            [''],
        ];
    }

    public function testSafeZipEntries(): void
    {
        $this->assertNull(upgrade_check_zip_entries(['manager/a..b.php', 'assets/.keep', 'index.php']));
    }

    public function testZipLayout(): void
    {
        $required = ['manager/includes/version.inc.php', 'index.php'];
        $names = array_merge($required, ['assets/x.txt', 'define-path.php']);
        $this->assertNull(upgrade_check_zip_layout($names, $required));
        $this->assertStringContainsString(
            'index.php',
            upgrade_check_zip_layout(['manager/includes/version.inc.php', 'assets/x.txt'], $required)
        );
        $this->assertStringContainsString(
            'assets/',
            upgrade_check_zip_layout($required, $required)
        );
        $this->assertStringContainsString(
            'docs/',
            upgrade_check_zip_layout(array_merge($names, ['docs/a.md']), $required)
        );
    }

    public function testSiteFilesListsOnlyExistingOnes(): void
    {
        $this->put('manager/includes/config.inc.php');
        $this->put('manager/.htaccess');
        $this->put('manager/media/style/default/config.php');
        $this->put('manager/media/style/other/index.php');
        $this->put('install/index.php');
        $this->assertSame(
            [
                'manager/includes/config.inc.php',
                'manager/.htaccess',
                'manager/media/style/default/config.php',
            ],
            upgrade_site_files($this->dir)
        );
    }

    public function testListFilesAndRmdir(): void
    {
        $this->put('d/b.txt');
        $this->put('d/sub/a.txt');
        $this->assertSame(['b.txt', 'sub/a.txt'], upgrade_list_files($this->dir . '/d'));
        $this->assertSame([], upgrade_list_files($this->dir . '/none'));
        $this->assertTrue(upgrade_rmdir($this->dir . '/d'));
        $this->assertDirectoryDoesNotExist($this->dir . '/d');
    }

    public function testHttpStatusUsesTheLastStatusLine(): void
    {
        $this->assertSame(200, upgrade_http_status(['HTTP/1.1 302 Found', 'Location: x', 'HTTP/2 200 ']));
        $this->assertSame(404, upgrade_http_status(['HTTP/1.1 404 Not Found']));
        $this->assertSame(0, upgrade_http_status([]));
    }
}
