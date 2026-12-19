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

    public function testPutFileCreatesOverwritesAndSkipsSameContent(): void
    {
        $this->put('src/a.txt', 'new');
        $this->put('site/same.txt', 'new');
        $this->put('src/same.txt', 'new');
        $this->put('site/a.txt', 'old');
        $this->put('src/n/b.txt', 'b');
        $journal = [];
        $backup = $this->dir . '/backup';

        $this->assertFalse(upgrade_put_file($this->dir . '/src/same.txt', $this->dir . '/site/same.txt', $backup, 'root/same.txt', $journal));
        $this->assertTrue(upgrade_put_file($this->dir . '/src/a.txt', $this->dir . '/site/a.txt', $backup, 'root/a.txt', $journal));
        $this->assertTrue(upgrade_put_file($this->dir . '/src/n/b.txt', $this->dir . '/site/x/y/b.txt', $backup, 'assets/x/y/b.txt', $journal));

        $this->assertSame('new', file_get_contents($this->dir . '/site/a.txt'));
        $this->assertSame('old', file_get_contents($backup . '/root/a.txt'));
        $this->assertFileDoesNotExist($backup . '/root/same.txt');
        $this->assertSame(
            ['file_overwritten', 'dir_created', 'dir_created', 'file_created'],
            array_column($journal, 'op')
        );

        $this->assertSame([], upgrade_rollback($journal));
        $this->assertSame('old', file_get_contents($this->dir . '/site/a.txt'));
        $this->assertDirectoryDoesNotExist($this->dir . '/site/x');
        // 戻し方はやり直しても同じ
        $this->assertSame([], upgrade_rollback($journal));
    }

    public function testPutFileRefusesADirectoryInThePlace(): void
    {
        $this->put('src/a.txt', 'x');
        mkdir($this->dir . '/site/a.txt', 0755, true);
        $journal = [];
        $this->expectException(RuntimeException::class);
        upgrade_put_file($this->dir . '/src/a.txt', $this->dir . '/site/a.txt', $this->dir . '/backup', 'root/a.txt', $journal);
    }

    public function testMoveDirAndRollbackRestoreTheOriginalTree(): void
    {
        $this->put('site/manager/old.php', 'old');
        $this->put('pkg/manager/new.php', 'new');
        $journal = [];
        mkdir($this->dir . '/backup');
        upgrade_move_dir($this->dir . '/site/manager', $this->dir . '/backup/manager', $journal);
        upgrade_move_dir($this->dir . '/pkg/manager', $this->dir . '/site/manager', $journal);
        $this->assertFileExists($this->dir . '/site/manager/new.php');

        $this->assertSame([], upgrade_rollback($journal));
        $this->assertFileExists($this->dir . '/site/manager/old.php');
        $this->assertFileDoesNotExist($this->dir . '/site/manager/new.php');
        $this->assertFileExists($this->dir . '/pkg/manager/new.php');
    }

    public function testRollbackAfterAHalfDoneSwapOnlyUndoesWhatHappened(): void
    {
        $this->put('site/manager/old.php', 'old');
        mkdir($this->dir . '/backup');
        $journal = [];
        upgrade_move_dir($this->dir . '/site/manager', $this->dir . '/backup/manager', $journal);
        try {
            upgrade_move_dir($this->dir . '/pkg/missing', $this->dir . '/site/manager', $journal);
            $this->fail('expected an exception');
        } catch (RuntimeException $e) {
            $this->assertCount(1, $journal);
        }
        $this->assertSame([], upgrade_rollback($journal));
        $this->assertFileExists($this->dir . '/site/manager/old.php');
    }

    public function testOverlayKeepsFilesTheUserAdded(): void
    {
        $this->put('src/snippets/a.txt', 'a2');
        $this->put('src/new/c.txt', 'c');
        $this->put('site/snippets/a.txt', 'a1');
        $this->put('site/snippets/mine.txt', 'mine');
        $journal = [];
        $written = upgrade_overlay_dir($this->dir . '/src', $this->dir . '/site', $this->dir . '/backup', 'assets', $journal);
        $this->assertSame(2, $written);
        $this->assertSame('mine', file_get_contents($this->dir . '/site/snippets/mine.txt'));
        $this->assertSame('a1', file_get_contents($this->dir . '/backup/assets/snippets/a.txt'));
        $this->assertSame([], upgrade_rollback($journal));
        $this->assertSame('a1', file_get_contents($this->dir . '/site/snippets/a.txt'));
        $this->assertFileDoesNotExist($this->dir . '/site/new/c.txt');
        $this->assertSame('mine', file_get_contents($this->dir . '/site/snippets/mine.txt'));
    }

    public function testMigrateCommand(): void
    {
        $this->assertSame("'/usr/bin/php' '/var/www/evo.php' migrate", upgrade_migrate_command('/usr/bin/php', '/var/www/evo.php', null));
        $this->assertStringEndsWith(' migrate --convert-utf8mb4', upgrade_migrate_command('php', 'evo.php', true));
        $this->assertStringEndsWith(' migrate --skip-utf8mb4', upgrade_migrate_command('php', 'evo.php', false));
    }
}
