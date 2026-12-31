<?php

use PHPUnit\Framework\TestCase;

/**
 * php evo.php system:upgrade のファイルの操作（#668）。版の読み取り・zip の項目の確かめ・引き継ぐファイル・差し替え
 */
final class UpgradeFilesTest extends TestCase
{
    private $dir;

    protected function setUp(): void
    {
        $this->dir = sys_get_temp_dir() . '/evo-upgrade-' . bin2hex(random_bytes(6));
        mkdir($this->dir);
    }

    protected function tearDown(): void
    {
        EvoUpgradeFiles::removeTree($this->dir);
    }

    private function put(string $rel, string $body = ''): void
    {
        $path = $this->dir . '/' . $rel;
        if (!is_dir(dirname($path))) {
            mkdir(dirname($path), 0755, true);
        }
        file_put_contents($path, $body);
    }

    public function testReadVersion(): void
    {
        $this->put('v.php', "<?php\n\$modx_version = '1.4.0';    // c\n\$modx_php_min = \"7.4.0\";\n");
        $this->assertSame('1.4.0', EvoUpgradeFiles::readVersion($this->dir . '/v.php'));
        $this->assertSame('7.4.0', EvoUpgradeFiles::readVersion($this->dir . '/v.php', 'modx_php_min'));
        $this->assertSame('', EvoUpgradeFiles::readVersion($this->dir . '/v.php', 'modx_missing'));
        $this->assertSame('', EvoUpgradeFiles::readVersion($this->dir . '/none.php'));
    }

    /** @dataProvider unsafeEntryProvider */
    public function testUnsafeZipEntries(string $name): void
    {
        $this->assertSame($name, EvoUpgradeFiles::checkZipEntries(['manager/a.php', $name]));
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
        $this->assertNull(EvoUpgradeFiles::checkZipEntries(['manager/a..b.php', 'assets/.keep', 'index.php']));
    }

    public function testZipLayout(): void
    {
        $required = ['manager/includes/version.inc.php', 'index.php'];
        $names = array_merge($required, ['assets/x.txt', 'define-path.php']);
        $this->assertNull(EvoUpgradeFiles::checkZipLayout($names, $required));
        $this->assertStringContainsString(
            'index.php',
            EvoUpgradeFiles::checkZipLayout(['manager/includes/version.inc.php', 'assets/x.txt'], $required)
        );
        $this->assertStringContainsString(
            'assets/',
            EvoUpgradeFiles::checkZipLayout($required, $required)
        );
        $this->assertStringContainsString(
            'docs/',
            EvoUpgradeFiles::checkZipLayout(array_merge($names, ['docs/a.md']), $required)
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
            EvoUpgradeFiles::siteFiles($this->dir)
        );
    }

    public function testListFilesAndRmdir(): void
    {
        $this->put('d/b.txt');
        $this->put('d/sub/a.txt');
        $this->assertSame(['b.txt', 'sub/a.txt'], EvoUpgradeFiles::listFiles($this->dir . '/d'));
        $this->assertSame([], EvoUpgradeFiles::listFiles($this->dir . '/none'));
        $this->assertTrue(EvoUpgradeFiles::removeTree($this->dir . '/d'));
        $this->assertDirectoryDoesNotExist($this->dir . '/d');
    }

    public function testRemoveTreeSkipsAnUnreadableDirectoryWithoutAWarning(): void
    {
        if (function_exists('posix_geteuid') && posix_geteuid() === 0) {
            $this->markTestSkipped('root can read everywhere');
        }
        $this->put('d/closed/a.txt');
        $this->put('d/open/b.txt');
        chmod($this->dir . '/d/closed', 0000);
        $removed = EvoUpgradeFiles::removeTree($this->dir . '/d');
        chmod($this->dir . '/d/closed', 0755);
        $this->assertFalse($removed);
        $this->assertDirectoryDoesNotExist($this->dir . '/d/open');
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

        $this->assertFalse(EvoUpgradeFiles::putFile($this->dir . '/src/same.txt', $this->dir . '/site/same.txt', $backup, 'root/same.txt', $journal));
        $this->assertTrue(EvoUpgradeFiles::putFile($this->dir . '/src/a.txt', $this->dir . '/site/a.txt', $backup, 'root/a.txt', $journal));
        $this->assertTrue(EvoUpgradeFiles::putFile($this->dir . '/src/n/b.txt', $this->dir . '/site/x/y/b.txt', $backup, 'assets/x/y/b.txt', $journal));

        $this->assertSame('new', file_get_contents($this->dir . '/site/a.txt'));
        $this->assertSame('old', file_get_contents($backup . '/root/a.txt'));
        $this->assertFileDoesNotExist($backup . '/root/same.txt');
        $this->assertSame(
            ['file_overwritten', 'dir_created', 'dir_created', 'file_created'],
            array_column($journal, 'op')
        );

        $this->assertSame([], EvoUpgradeFiles::rollback($journal));
        $this->assertSame('old', file_get_contents($this->dir . '/site/a.txt'));
        $this->assertDirectoryDoesNotExist($this->dir . '/site/x');
        // 戻し方はやり直しても同じ
        $this->assertSame([], EvoUpgradeFiles::rollback($journal));
    }

    public function testPutFileRefusesADirectoryInThePlace(): void
    {
        $this->put('src/a.txt', 'x');
        mkdir($this->dir . '/site/a.txt', 0755, true);
        $journal = [];
        $this->expectException(RuntimeException::class);
        EvoUpgradeFiles::putFile($this->dir . '/src/a.txt', $this->dir . '/site/a.txt', $this->dir . '/backup', 'root/a.txt', $journal);
    }

    public function testMoveDirAndRollbackRestoreTheOriginalTree(): void
    {
        $this->put('site/manager/old.php', 'old');
        $this->put('pkg/manager/new.php', 'new');
        $journal = [];
        mkdir($this->dir . '/backup');
        EvoUpgradeFiles::moveDir($this->dir . '/site/manager', $this->dir . '/backup/manager', $journal);
        EvoUpgradeFiles::moveDir($this->dir . '/pkg/manager', $this->dir . '/site/manager', $journal);
        $this->assertFileExists($this->dir . '/site/manager/new.php');

        $this->assertSame([], EvoUpgradeFiles::rollback($journal));
        $this->assertFileExists($this->dir . '/site/manager/old.php');
        $this->assertFileDoesNotExist($this->dir . '/site/manager/new.php');
        $this->assertFileExists($this->dir . '/pkg/manager/new.php');
    }

    public function testMoveDirIsRecordedBeforeTheMove(): void
    {
        $this->put('site/manager/old.php', 'old');
        $journal = [];
        try {
            EvoUpgradeFiles::moveDir($this->dir . '/site/manager', $this->dir . '/missing/manager', $journal);
            $this->fail('expected a failure');
        } catch (PHPUnit\Framework\Error\Warning $e) {
            $this->assertSame('dir_moved', $journal[0]['op']);
        }
        $this->assertSame([], EvoUpgradeFiles::rollback($journal));
        $this->assertFileExists($this->dir . '/site/manager/old.php');
    }

    public function testRollbackAfterAHalfDoneSwapOnlyUndoesWhatHappened(): void
    {
        $this->put('site/manager/old.php', 'old');
        mkdir($this->dir . '/backup');
        $journal = [];
        EvoUpgradeFiles::moveDir($this->dir . '/site/manager', $this->dir . '/backup/manager', $journal);
        try {
            EvoUpgradeFiles::moveDir($this->dir . '/pkg/missing', $this->dir . '/site/manager', $journal);
            $this->fail('expected an exception');
        } catch (RuntimeException $e) {
            $this->assertCount(1, $journal);
        }
        $this->assertSame([], EvoUpgradeFiles::rollback($journal));
        $this->assertFileExists($this->dir . '/site/manager/old.php');
    }

    public function testOverlayKeepsFilesTheUserAdded(): void
    {
        $this->put('src/snippets/a.txt', 'a2');
        $this->put('src/new/c.txt', 'c');
        $this->put('site/snippets/a.txt', 'a1');
        $this->put('site/snippets/mine.txt', 'mine');
        $journal = [];
        $written = EvoUpgradeFiles::overlayDir($this->dir . '/src', $this->dir . '/site', $this->dir . '/backup', 'assets', $journal);
        $this->assertSame(2, $written);
        $this->assertSame('mine', file_get_contents($this->dir . '/site/snippets/mine.txt'));
        $this->assertSame('a1', file_get_contents($this->dir . '/backup/assets/snippets/a.txt'));
        $this->assertSame([], EvoUpgradeFiles::rollback($journal));
        $this->assertSame('a1', file_get_contents($this->dir . '/site/snippets/a.txt'));
        $this->assertFileDoesNotExist($this->dir . '/site/new/c.txt');
        $this->assertSame('mine', file_get_contents($this->dir . '/site/snippets/mine.txt'));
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
        $files = EvoUpgradeFiles::siteFiles($this->dir . '/site', $this->dir . '/pkg');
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
        $this->assertSame([], EvoUpgradeFiles::linkConflicts($this->dir . '/site', ['assets/snippets/a.txt', 'define-path.php']));

        mkdir($this->dir . '/other');
        symlink($this->dir . '/other', $this->dir . '/real/modules');
        $this->put('target.txt');
        symlink($this->dir . '/target.txt', $this->dir . '/site/index.php');
        $this->assertSame(
            ['assets/modules/x.php', 'index.php'],
            EvoUpgradeFiles::linkConflicts($this->dir . '/site', ['assets/modules/x.php', 'assets/snippets/a.txt', 'index.php'])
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
            EvoUpgradeFiles::unwritable($this->dir . '/site', ['ok.txt', 'locked.txt', 'new/in-root.txt', 'ro/new/deep.txt'])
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
        $this->assertSame([], EvoUpgradeFiles::rollback($journal));
        $this->assertTrue(is_link($this->dir . '/site/manager'));

        // 先も元も無ければ、戻せなかった項目になる
        $journal = [['op' => 'dir_moved', 'from' => $this->dir . '/site/gone', 'to' => $this->dir . '/backup/gone']];
        $this->assertCount(1, EvoUpgradeFiles::rollback($journal));
        // 元にあれば（戻し済み）、何も言わない
        $this->assertSame([], EvoUpgradeFiles::rollback([['op' => 'dir_moved', 'from' => $this->dir . '/site/real', 'to' => $this->dir . '/backup/none']]));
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
        $this->assertSame([], EvoUpgradeFiles::rollback($journal));
        $this->put('backup/b.txt', 'old');
        chmod($this->dir . '/site/a.txt', 0444);
        file_put_contents($this->dir . '/backup/a.txt', 'different');
        $this->assertCount(1, EvoUpgradeFiles::rollback($journal));
    }

    public function testNormalizeModes(): void
    {
        $this->put('p/d/a.txt');
        chmod($this->dir . '/p/d/a.txt', 0600);
        chmod($this->dir . '/p/d', 0700);
        $this->assertSame([], EvoUpgradeFiles::normalizeModes($this->dir . '/p', 0755, 0644, filegroup($this->dir . '/p')));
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
        $this->assertSame([$this->dir . "/up/20261219-101500-{$token}"], EvoUpgradeFiles::workdirs($this->dir . '/up', false));
    }

    public function testPutFileLeavesALinkWhoseContentIsTheSame(): void
    {
        $this->put('src/define-path.php', 'same');
        $this->put('real/define-path.php', 'same');
        mkdir($this->dir . '/site');
        symlink($this->dir . '/real/define-path.php', $this->dir . '/site/define-path.php');
        $journal = [];
        $this->assertFalse(EvoUpgradeFiles::putFile($this->dir . '/src/define-path.php', $this->dir . '/site/define-path.php', $this->dir . '/backup', 'root/define-path.php', $journal));
        $this->assertSame([], $journal);
        $this->assertTrue(is_link($this->dir . '/site/define-path.php'));

        file_put_contents($this->dir . '/real/define-path.php', 'different');
        $this->expectException(RuntimeException::class);
        EvoUpgradeFiles::putFile($this->dir . '/src/define-path.php', $this->dir . '/site/define-path.php', $this->dir . '/backup', 'root/define-path.php', $journal);
    }
}
