<?php

use PHPUnit\Framework\TestCase;

/**
 * php evo.php system:upgrade --backup-zip の、サイトのファイル一式の zip（#2310）
 */
final class UpgradeBackupZipTest extends TestCase
{
    private $dir;

    protected function setUp(): void
    {
        $this->dir = sys_get_temp_dir() . '/evo-backup-zip-' . bin2hex(random_bytes(6));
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
            EvoUpgradeBackupZip::excludes($site . '/', [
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

        $scan = EvoUpgradeBackupZip::scan($this->dir . '/site', ['assets/cache/', 'content/', 'only-excluded/temp/', 'temp/']);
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
        $excludes = EvoUpgradeBackupZip::excludes($site, []);
        foreach (EvoUpgradeBackupZip::SECRET_FILES as $rel) {
            $this->assertContains($rel, $excludes);
        }
        $scan = EvoUpgradeBackupZip::scan($site, $excludes);
        $zipFile = $this->dir . '/site-files.zip';
        $this->assertNull(EvoUpgradeBackupZip::create($site, $scan, $zipFile));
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
        $scan = EvoUpgradeBackupZip::scan($this->dir . '/site', []);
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
        $scan = EvoUpgradeBackupZip::scan($this->dir . '/site', []);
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
        $scan = EvoUpgradeBackupZip::scan($this->dir . '/site', []);
        $zipFile = $this->dir . '/site-files.zip';
        $this->assertNull(EvoUpgradeBackupZip::create($this->dir . '/site', $scan, $zipFile));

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
        $this->assertNotNull(EvoUpgradeBackupZip::create($this->dir . '/site', $scan, $zipFile));
    }

    public function testBackupZipFailureLeavesNoFile(): void
    {
        if (!class_exists('ZipArchive')) {
            $this->markTestSkipped('the zip extension is not available');
        }
        $this->put('site/a.txt', 'a');
        $scan = EvoUpgradeBackupZip::scan($this->dir . '/site', []);
        // 集めたあとで消えたファイルは、zip に足す前の確かめで止まる（Cannot read）
        unlink($this->dir . '/site/a.txt');
        $zipFile = $this->dir . '/site-files.zip';
        $this->assertNotNull(EvoUpgradeBackupZip::create($this->dir . '/site', $scan, $zipFile));
        $this->assertFileDoesNotExist($zipFile);
        // 書けない場所
        $this->assertNotNull(EvoUpgradeBackupZip::create($this->dir . '/site', $scan, $this->dir . '/no-such-dir/site-files.zip'));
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
        $scan = EvoUpgradeBackupZip::scan($this->dir . '/site', []);
        chmod($this->dir . '/out', 0555);
        // PHP 7.4 でも理由が出る（close() に失敗したあとの getStatusString() は使えない）
        $error = EvoUpgradeBackupZip::create($this->dir . '/site', $scan, $this->dir . '/out/site-files.zip');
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
