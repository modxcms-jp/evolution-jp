<?php

use PHPUnit\Framework\TestCase;

require_once __DIR__ . '/../../manager/includes/version_requirement.class.inc.php';
require_once __DIR__ . '/../../manager/includes/cli/cli-helpers.php';
require_once __DIR__ . '/../../manager/includes/offset_timezone.class.inc.php';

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
        $this->assertStringEndsWith(" migrate '--convert-utf8mb4'", upgrade_migrate_command('php', 'evo.php', true));
        $this->assertStringEndsWith(" migrate '--skip-utf8mb4'", upgrade_migrate_command('php', 'evo.php', false));
        $this->assertStringEndsWith(" migrate '--convert-utf8mb4' '--convert-innodb'", upgrade_migrate_command('php', 'evo.php', true, true));
        $this->assertStringEndsWith(" migrate '--convert-innodb'", upgrade_migrate_command('php', 'evo.php', null, true));
        $this->assertStringEndsWith(
            " migrate '--convert-utf8mb4' '--convert-innodb' '--base-url=/sub/'",
            upgrade_migrate_command('php', 'evo.php', true, true, '/sub/')
        );
        $this->assertStringEndsWith(" migrate '--base-url=/'", upgrade_migrate_command('php', 'evo.php', null, false, '/'));
    }

    public function testMigrateRerunCarriesTheGivenOptions(): void
    {
        $this->assertSame('php evo.php migrate', cli_migrate_rerun(null, false));
        $this->assertSame('php evo.php migrate --skip-utf8mb4', cli_migrate_rerun(false, false));
        $this->assertSame('php evo.php migrate --convert-innodb', cli_migrate_rerun(null, true));
        $this->assertSame('php evo.php migrate --convert-utf8mb4 --convert-innodb', cli_migrate_rerun(true, true));
        $this->assertSame('php evo.php migrate --skip-utf8mb4 --convert-innodb', cli_migrate_rerun(false, true));
        $this->assertSame('php evo.php migrate --offset-timezone=shift', cli_migrate_rerun(null, false, 'shift'));
        $this->assertSame(
            'php evo.php migrate --convert-utf8mb4 --convert-innodb --offset-timezone=tokyo',
            cli_migrate_rerun(true, true, 'tokyo')
        );
        $this->assertSame('php evo.php migrate --base-url=/sub/', cli_migrate_rerun(null, false, null, '/sub/'));
        $this->assertSame(
            'php evo.php migrate --convert-innodb --offset-timezone=keep --base-url=/a/b/',
            cli_migrate_rerun(null, true, 'keep', '/a/b/')
        );
    }

    public function testMigrateArgsReadsTheOptions(): void
    {
        $this->assertSame(
            ['convert_utf8mb4' => null, 'convert_innodb' => false, 'offset_timezone' => null, 'base_url' => null],
            cli_migrate_args([])
        );
        $this->assertSame(
            ['convert_utf8mb4' => true, 'convert_innodb' => true, 'offset_timezone' => 'keep', 'base_url' => null],
            cli_migrate_args(['--offset-timezone=keep', '--convert-innodb', '--convert-utf8mb4'])
        );
        $this->assertSame(
            ['convert_utf8mb4' => false, 'convert_innodb' => false, 'offset_timezone' => null, 'base_url' => null],
            cli_migrate_args(['--skip-utf8mb4'])
        );
        $this->assertSame('/sub/', cli_migrate_args(['--base-url=/sub/'])['base_url']);
        $this->assertSame('/sub/', cli_migrate_args(['--convert-innodb', '--base-url=sub'])['base_url']);
        foreach (['keep', 'shift', 'tokyo', 'php'] as $value) {
            $this->assertSame($value, cli_migrate_args(['--offset-timezone=' . $value])['offset_timezone']);
        }
    }

    /**
     * @dataProvider invalidMigrateArgs
     */
    public function testMigrateArgsRejectsInvalidArguments(array $args): void
    {
        $this->expectException(InvalidArgumentException::class);
        cli_migrate_args($args);
    }

    public static function invalidMigrateArgs(): array
    {
        return [
            'unknown argument' => [['--foo']],
            'unknown value' => [['--offset-timezone=foo']],
            'empty value' => [['--offset-timezone=']],
            'value as the next argument' => [['--offset-timezone', 'keep']],
            'upper case value' => [['--offset-timezone=KEEP']],
            'offset timezone twice' => [['--offset-timezone=keep', '--offset-timezone=keep']],
            'offset timezone twice with different values' => [['--offset-timezone=keep', '--offset-timezone=shift']],
            'convert innodb twice' => [['--convert-innodb', '--convert-innodb']],
            'both utf8mb4 choices' => [['--convert-utf8mb4', '--skip-utf8mb4']],
            'utf8mb4 twice' => [['--skip-utf8mb4', '--skip-utf8mb4']],
            'base url twice' => [['--base-url=/a/', '--base-url=/b/']],
            'base url twice with the same value' => [['--base-url=/a/', '--base-url=/a/']],
            'empty base url' => [['--base-url=']],
            'base url with a host' => [['--base-url=http://x/']],
            'base url as the next argument' => [['--base-url', '/sub/']],
        ];
    }

    /**
     * @dataProvider baseUrlValues
     */
    public function testBaseUrlValue(string $value, ?string $expected): void
    {
        $this->assertSame($expected, cli_base_url_value($value));
    }

    public static function baseUrlValues(): array
    {
        return [
            'root' => ['/', '/'],
            'sub' => ['/sub/', '/sub/'],
            'without slashes' => ['sub', '/sub/'],
            'without the last slash' => ['/sub', '/sub/'],
            'without the first slash' => ['sub/', '/sub/'],
            'two levels' => ['/a/b/', '/a/b/'],
            'tilde' => ['/~user/', '/~user/'],
            'dot in a name' => ['/a.b_c-d/', '/a.b_c-d/'],
            'empty' => ['', null],
            'double slash' => ['//', null],
            'empty segment' => ['/a//b/', null],
            'parent' => ['/a/../b/', null],
            'current' => ['/./', null],
            'url' => ['http://example.com/sub/', null],
            'space' => ['/a b/', null],
            'semicolon' => ['/a;b/', null],
            'dollar' => ['/a$b/', null],
            'percent' => ['/a%20b/', null],
            'quote' => ["/a'b/", null],
            'double quote' => ['/a"b/', null],
            'newline' => ["/a\nb/", null],
            'trailing newline' => ["/sub\n", null],
            'japanese' => ['/日本/', null],
        ];
    }

    public function testStatusLineIsTheHttpLineNotTheLastHeader(): void
    {
        $this->assertSame(
            'HTTP/2 404 ',
            upgrade_http_status_line(['HTTP/1.1 302 Found', 'HTTP/2 404 ', 'Content-Type: text/plain'])
        );
        $this->assertSame('no response', upgrade_http_status_line([]));
    }

    public function testSiteFilesIncludeMailerConfigAndThemesTheNewVersionDoesNotHave(): void
    {
        $this->put('site/manager/includes/controls/phpmailer/config.inc.php');
        $this->put('site/manager/.htpasswd');
        $this->put('site/manager/php.ini');
        $this->put('site/manager/media/style/mine/css/a.css');
        $this->put('site/manager/media/style/mine/config.php');
        $this->put('site/manager/media/style/shipped/config.php');
        $this->put('site/manager/media/style/shipped/index.php');
        $this->put('pkg/manager/media/style/shipped/index.php');
        $files = upgrade_site_files($this->dir . '/site', $this->dir . '/pkg');
        $this->assertContains('manager/includes/controls/phpmailer/config.inc.php', $files);
        $this->assertContains('manager/.htpasswd', $files);
        $this->assertContains('manager/php.ini', $files);
        $this->assertContains('manager/media/style/mine/css/a.css', $files);
        $this->assertContains('manager/media/style/mine/config.php', $files);
        $this->assertContains('manager/media/style/shipped/config.php', $files);
        $this->assertNotContains('manager/media/style/shipped/index.php', $files);
        $this->assertSame(array_values(array_unique($files)), $files);
    }

    public function testLinkConflictsAllowALinkedAssetsDirectoryButNotWhatIsUnderIt(): void
    {
        $this->put('real/snippets/a.txt');
        $this->put('site/define-path.php');
        symlink($this->dir . '/real', $this->dir . '/site/assets');
        $this->assertSame([], upgrade_link_conflicts($this->dir . '/site', ['assets/snippets/a.txt', 'define-path.php']));

        mkdir($this->dir . '/other');
        symlink($this->dir . '/other', $this->dir . '/real/modules');
        $this->put('target.txt');
        symlink($this->dir . '/target.txt', $this->dir . '/site/index.php');
        $this->assertSame(
            ['assets/modules/x.php', 'index.php'],
            upgrade_link_conflicts($this->dir . '/site', ['assets/modules/x.php', 'assets/snippets/a.txt', 'index.php'])
        );
    }

    public function testUnwritable(): void
    {
        if (function_exists('posix_geteuid') && posix_geteuid() === 0) {
            $this->markTestSkipped('root can write everywhere');
        }
        $this->put('site/ok.txt');
        $this->put('site/locked.txt');
        $this->put('site/ro/dir.txt');
        chmod($this->dir . '/site/locked.txt', 0444);
        chmod($this->dir . '/site/ro', 0555);
        $this->assertSame(
            ['locked.txt', 'ro/new/deep.txt'],
            upgrade_unwritable($this->dir . '/site', ['ok.txt', 'locked.txt', 'new/in-root.txt', 'ro/new/deep.txt'])
        );
        chmod($this->dir . '/site/ro', 0755);
    }

    public function testRollbackWithLinkedAndAlreadyRestoredItems(): void
    {
        $this->put('site/real/old.php', 'old');
        mkdir($this->dir . '/backup');
        // 控えの置き場所が相対リンク（先が無い）でも、戻し済みと誤らない
        symlink('../nowhere', $this->dir . '/backup/manager');
        $journal = [['op' => 'dir_moved', 'from' => $this->dir . '/site/manager', 'to' => $this->dir . '/backup/manager']];
        $this->assertSame([], upgrade_rollback($journal));
        $this->assertTrue(is_link($this->dir . '/site/manager'));

        // 先も元も無ければ、戻せなかった項目になる
        $journal = [['op' => 'dir_moved', 'from' => $this->dir . '/site/gone', 'to' => $this->dir . '/backup/gone']];
        $this->assertCount(1, upgrade_rollback($journal));
        // 元にあれば（戻し済み）、何も言わない
        $this->assertSame([], upgrade_rollback([['op' => 'dir_moved', 'from' => $this->dir . '/site/real', 'to' => $this->dir . '/backup/none']]));
    }

    public function testRollbackOfAnOverwrittenFileThatIsAlreadyBackIsNotAFailure(): void
    {
        if (function_exists('posix_geteuid') && posix_geteuid() === 0) {
            $this->markTestSkipped('root can write everywhere');
        }
        $this->put('site/a.txt', 'old');
        $this->put('backup/a.txt', 'old');
        chmod($this->dir . '/site/a.txt', 0444);
        $journal = [['op' => 'file_overwritten', 'path' => $this->dir . '/site/a.txt', 'backup' => $this->dir . '/backup/a.txt']];
        $this->assertSame([], upgrade_rollback($journal));
        $this->put('backup/b.txt', 'old');
        chmod($this->dir . '/site/a.txt', 0444);
        file_put_contents($this->dir . '/backup/a.txt', 'different');
        $this->assertCount(1, upgrade_rollback($journal));
    }

    public function testNormalizeModes(): void
    {
        $this->put('p/d/a.txt');
        chmod($this->dir . '/p/d/a.txt', 0600);
        chmod($this->dir . '/p/d', 0700);
        $this->assertSame([], upgrade_normalize_modes($this->dir . '/p', 0755, 0644, filegroup($this->dir . '/p')));
        $this->assertSame(0644, fileperms($this->dir . '/p/d/a.txt') & 0777);
        $this->assertSame(0755, fileperms($this->dir . '/p/d') & 0777);
        $this->assertSame(0755, fileperms($this->dir . '/p') & 0777);
    }

    public function testStaleWorkdirsAreOnlyThoseWithoutBackup(): void
    {
        $token = str_repeat('a', 32);
        $this->put("up/20261219-101500-{$token}/package.zip");
        $this->put("up/20261219-101501-{$token}/backup/manager/x.php");
        $this->put('up/other-dir/a.txt');
        $this->put('up/.lock');
        $this->assertSame([$this->dir . "/up/20261219-101500-{$token}"], upgrade_stale_workdirs($this->dir . '/up'));
    }

    public function testPutFileLeavesALinkWhoseContentIsTheSame(): void
    {
        $this->put('src/define-path.php', 'same');
        $this->put('real/define-path.php', 'same');
        mkdir($this->dir . '/site');
        symlink($this->dir . '/real/define-path.php', $this->dir . '/site/define-path.php');
        $journal = [];
        $this->assertFalse(upgrade_put_file($this->dir . '/src/define-path.php', $this->dir . '/site/define-path.php', $this->dir . '/backup', 'root/define-path.php', $journal));
        $this->assertSame([], $journal);
        $this->assertTrue(is_link($this->dir . '/site/define-path.php'));

        file_put_contents($this->dir . '/real/define-path.php', 'different');
        $this->expectException(RuntimeException::class);
        upgrade_put_file($this->dir . '/src/define-path.php', $this->dir . '/site/define-path.php', $this->dir . '/backup', 'root/define-path.php', $journal);
    }

    /**
     * --backup-zip（#2310）の除く場所。サイトの外・サイトそのもの・.. を含むもの・ほかの除く場所の中にあるものは入れず、
     * リンクの先がサイトの中なら相対パスにする
     */
    public function testBackupExcludes(): void
    {
        mkdir($this->dir . '/site/content', 0755, true);
        mkdir($this->dir . '/outside');
        symlink($this->dir . '/site/content', $this->dir . '/link-to-content');
        $site = $this->dir . '/site';
        $this->assertSame(
            [
                '.env',
                'assets/cache/',
                'content/',
                'manager/includes/config.inc.php',
                'manager/includes/controls/phpmailer/config.inc.php',
                'manager/includes/extra.config.php',
                'temp/',
            ],
            upgrade_backup_excludes($site . '/', [
                $site . '/temp',
                $site . '/content/',
                $site . '/assets/cache',
                $site . '/temp/',
                $site . '/content/images',
                $site . '/content-x/../content/files',
                $site,
                $site . '/../outside',
                $this->dir . '/outside',
                $this->dir . '/link-to-content',
            ])
        );
    }

    public function testBackupScanSkipsExcludedFoldersAndLinks(): void
    {
        $this->put('site/index.php', 'index');
        $this->put('site/.htaccess', 'rules');
        $this->put('site/manager/includes/config.inc.php', 'secret');
        $this->put('site/assets/snippets/a.php', 'abc');
        $this->put('site/assets/cache/old.php');
        $this->put('site/content/images/photo.jpg');
        $this->put('site/temp/cache/x.php');
        mkdir($this->dir . '/site/assets/empty');
        $this->put('site/only-excluded/temp/x.txt');
        symlink($this->dir . '/site/index.php', $this->dir . '/site/linked.php');
        // 除く場所はリンクでも警告に出さない
        rename($this->dir . '/site/content', $this->dir . '/content-real');
        symlink($this->dir . '/content-real', $this->dir . '/site/content');

        $scan = upgrade_backup_scan($this->dir . '/site', ['assets/cache/', 'content/', 'only-excluded/temp/', 'temp/']);
        $this->assertSame(['.htaccess', 'assets/snippets/a.php', 'index.php', 'manager/includes/config.inc.php'], $this->sorted($scan['files']));
        $this->assertSame(['assets/empty/', 'only-excluded/'], $this->sorted($scan['empty_dirs']));
        $this->assertSame(['linked.php'], $scan['skipped']);
        $this->assertSame([], $scan['unreadable']);
        $this->assertSame(strlen('index') + strlen('rules') + strlen('secret') + strlen('abc'), $scan['bytes']);
    }

    /**
     * パスワードの入る設定のファイルは、除く場所を渡さなくても必ず除く。.env で始まる別の名前のフォルダーは除かない
     */
    public function testBackupZipLeavesOutTheFilesWithPasswords(): void
    {
        if (!class_exists('ZipArchive')) {
            $this->markTestSkipped('the zip extension is not available');
        }
        $this->put('site/index.php', 'index');
        $this->put('site/.env', 'DB_PASSWORD=secret');
        $this->put('site/.envs/keep.txt', 'keep');
        $this->put('site/manager/includes/config.inc.php', 'secret');
        $this->put('site/manager/includes/extra.config.php', 'secret');
        $this->put('site/manager/includes/controls/phpmailer/config.inc.php', 'secret');
        $this->put('site/manager/includes/version.inc.php', 'version');
        $site = $this->dir . '/site';
        $excludes = upgrade_backup_excludes($site, []);
        foreach (UPGRADE_BACKUP_SECRET_FILES as $rel) {
            $this->assertContains($rel, $excludes);
        }
        $scan = upgrade_backup_scan($site, $excludes);
        $zipFile = $this->dir . '/site-files.zip';
        $this->assertNull(upgrade_backup_zip($site, $scan, $zipFile));
        $zip = new ZipArchive();
        $this->assertTrue($zip->open($zipFile));
        $names = [];
        for ($i = 0; $i < $zip->numFiles; $i++) {
            $names[] = $zip->getNameIndex($i);
        }
        $zip->close();
        // 除いたファイルしか無いフォルダーは、空のフォルダーとして入る
        $this->assertSame(
            ['.envs/keep.txt', 'index.php', 'manager/includes/controls/phpmailer/', 'manager/includes/version.inc.php'],
            $this->sorted($names)
        );
    }

    public function testBackupScanReportsUnreadable(): void
    {
        if (function_exists('posix_geteuid') && posix_geteuid() === 0) {
            $this->markTestSkipped('root can read everywhere');
        }
        $this->put('site/a.txt');
        $this->put('site/locked.txt');
        $this->put('site/closed/b.txt');
        chmod($this->dir . '/site/locked.txt', 0200);
        chmod($this->dir . '/site/closed', 0300);
        $scan = upgrade_backup_scan($this->dir . '/site', []);
        chmod($this->dir . '/site/closed', 0755);
        $this->assertSame(['closed/', 'locked.txt'], $this->sorted($scan['unreadable']));
        $this->assertSame(['a.txt'], $scan['files']);
    }

    /**
     * 読めるが入れない（実行の権限の無い）フォルダーは、中の項目の属性が取れない。
     * リンクなどとして飛ばさず、読めないものにして止める（ファイルの欠けた zip を作らない）
     */
    public function testBackupScanReportsAFolderThatCannotBeEntered(): void
    {
        if (function_exists('posix_geteuid') && posix_geteuid() === 0) {
            $this->markTestSkipped('root can enter every folder');
        }
        $this->put('site/a.txt');
        $this->put('site/noexec/b.txt');
        chmod($this->dir . '/site/noexec', 0644);
        $scan = upgrade_backup_scan($this->dir . '/site', []);
        chmod($this->dir . '/site/noexec', 0755);
        $this->assertSame(['noexec/'], $scan['unreadable']);
        $this->assertSame([], $scan['skipped']);
        $this->assertSame(['a.txt'], $scan['files']);
    }

    public function testBackupZipKeepsPathsAndModes(): void
    {
        if (!class_exists('ZipArchive')) {
            $this->markTestSkipped('the zip extension is not available');
        }
        $this->put('site/index.php', 'index');
        $this->put('site/manager/includes/config.inc.php', 'secret');
        chmod($this->dir . '/site/manager/includes/config.inc.php', 0600);
        mkdir($this->dir . '/site/assets/empty', 0755, true);
        $scan = upgrade_backup_scan($this->dir . '/site', []);
        $zipFile = $this->dir . '/site-files.zip';
        $this->assertNull(upgrade_backup_zip($this->dir . '/site', $scan, $zipFile));

        $zip = new ZipArchive();
        $this->assertTrue($zip->open($zipFile));
        $names = [];
        for ($i = 0; $i < $zip->numFiles; $i++) {
            $names[] = $zip->getNameIndex($i);
        }
        $this->assertSame(['assets/empty/', 'index.php', 'manager/includes/config.inc.php'], $this->sorted($names));
        $this->assertSame('secret', $zip->getFromName('manager/includes/config.inc.php'));
        $opsys = null;
        $attr = null;
        $zip->getExternalAttributesName('manager/includes/config.inc.php', $opsys, $attr);
        $this->assertSame(ZipArchive::OPSYS_UNIX, $opsys);
        $this->assertSame(0600, ($attr >> 16) & 0777);
        $zip->close();

        // 同じ名前があれば上書きしない
        $this->assertNotNull(upgrade_backup_zip($this->dir . '/site', $scan, $zipFile));
    }

    public function testBackupZipFailureLeavesNoFile(): void
    {
        if (!class_exists('ZipArchive')) {
            $this->markTestSkipped('the zip extension is not available');
        }
        $this->put('site/a.txt', 'a');
        $scan = upgrade_backup_scan($this->dir . '/site', []);
        // 集めたあとで消えたファイルは、zip に足す前の確かめで止まる（Cannot read）
        unlink($this->dir . '/site/a.txt');
        $zipFile = $this->dir . '/site-files.zip';
        $this->assertNotNull(upgrade_backup_zip($this->dir . '/site', $scan, $zipFile));
        $this->assertFileDoesNotExist($zipFile);
        // 書けない場所
        $this->assertNotNull(upgrade_backup_zip($this->dir . '/site', $scan, $this->dir . '/no-such-dir/site-files.zip'));
    }

    public function testBackupZipReportsTheReasonWhenItCannotBeWritten(): void
    {
        if (!class_exists('ZipArchive')) {
            $this->markTestSkipped('the zip extension is not available');
        }
        if (function_exists('posix_geteuid') && posix_geteuid() === 0) {
            $this->markTestSkipped('root can write everywhere');
        }
        $this->put('site/a.txt', 'a');
        mkdir($this->dir . '/out');
        $scan = upgrade_backup_scan($this->dir . '/site', []);
        chmod($this->dir . '/out', 0555);
        // PHP 7.4 でも理由が出る（close() に失敗したあとの getStatusString() は使えない）
        $error = upgrade_backup_zip($this->dir . '/site', $scan, $this->dir . '/out/site-files.zip');
        chmod($this->dir . '/out', 0755);
        $this->assertStringStartsWith('Cannot write the zip: ', (string) $error);
        $this->assertFileDoesNotExist($this->dir . '/out/site-files.zip');
    }

    private function sorted(array $values): array
    {
        sort($values);
        return $values;
    }
}
