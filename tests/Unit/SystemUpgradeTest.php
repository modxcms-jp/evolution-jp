<?php

use PHPUnit\Framework\TestCase;

require_once __DIR__ . '/../../manager/includes/system_upgrade.class.inc.php';

/**
 * アップデートの手順（#2532）。取得した zip の SHA-256 の照らし方と、何も書かない調べ
 */
final class SystemUpgradeTest extends TestCase
{
    private $dir;

    protected function setUp(): void
    {
        $this->dir = sys_get_temp_dir() . '/evo-system-upgrade-' . bin2hex(random_bytes(6));
        mkdir($this->dir);
    }

    protected function tearDown(): void
    {
        EvoUpgradeFiles::removeTree($this->dir);
    }

    private function put(string $rel, string $body): void
    {
        $path = $this->dir . '/' . $rel;
        if (!is_dir(dirname($path))) {
            mkdir(dirname($path), 0755, true);
        }
        file_put_contents($path, $body);
    }

    public function testDigestMatches(): void
    {
        $this->put('a.zip', 'zip');
        $file = $this->dir . '/a.zip';
        $this->assertTrue(EvoSystemUpgrade::verifyDigest($file, 'sha256:' . strtoupper(hash('sha256', 'zip'))));
    }

    public function testDigestMissing(): void
    {
        $this->put('a.zip', 'zip');
        $this->assertFalse(EvoSystemUpgrade::verifyDigest($this->dir . '/a.zip', ''));
        $this->assertFalse(EvoSystemUpgrade::verifyDigest($this->dir . '/a.zip', 'md5:' . md5('zip')));
    }

    public function testDigestMismatch(): void
    {
        $this->put('a.zip', 'zip');
        try {
            EvoSystemUpgrade::verifyDigest($this->dir . '/a.zip', 'sha256:' . hash('sha256', 'other'));
            $this->fail('EvoUpgradeStop was not thrown');
        } catch (EvoUpgradeStop $e) {
            $this->assertSame('digest_mismatch', $e->reason());
            $this->assertSame('SHA-256 of the downloaded zip does not match the digest of the release.', $e->getMessage());
        }
    }

    /** サイトと、展開した配布物を作り、展開が済んだ状態のオブジェクトを返す */
    private function extracted(): EvoSystemUpgrade
    {
        $this->put('site/index.php', 'old');
        $this->put('site/manager/includes/config.inc.php', 'config');
        $this->put('site/manager/includes/old.php', 'old');
        $this->put('site/manager/media/style/mine/style.css', 'mine');
        $this->put('site/assets/snippets/same.php', 'same');
        $this->put('site/temp/upgrade/work/package/index.php', 'new');
        $this->put('site/temp/upgrade/work/package/manager/index.php', 'new');
        $this->put('site/temp/upgrade/work/package/assets/snippets/same.php', 'same');
        $this->put('site/temp/upgrade/work/package/assets/snippets/added.php', 'added');

        $upgrade = new EvoSystemUpgrade($this->dir . '/site/');
        $workDir = new ReflectionProperty($upgrade, 'workDir');
        if (PHP_VERSION_ID < 80100) {
            $workDir->setAccessible(true);
        }
        $workDir->setValue($upgrade, $this->dir . '/site/temp/upgrade/work');
        return $upgrade;
    }

    private function snapshot(): array
    {
        $result = [];
        $iterator = new RecursiveIteratorIterator(
            new RecursiveDirectoryIterator($this->dir, FilesystemIterator::SKIP_DOTS),
            RecursiveIteratorIterator::SELF_FIRST
        );
        foreach ($iterator as $item) {
            $path = $item->getPathname();
            $result[$path] = [fileperms($path), $item->isDir() ? '' : hash_file('sha256', $path)];
        }
        ksort($result);
        return $result;
    }

    private function plan(): array
    {
        return [
            'changed_root' => ['index.php'],
            'changed_assets' => ['assets/snippets/added.php'],
            'carried' => ['manager/includes/config.inc.php', 'manager/media/style/mine/style.css'],
            'dropped' => ['manager/includes/old.php'],
        ];
    }

    public function testInspectWritesNothing(): void
    {
        $upgrade = $this->extracted();
        $before = $this->snapshot();

        $this->assertSame($this->plan(), $upgrade->inspect());
        clearstatcache();
        $this->assertSame($before, $this->snapshot());
    }

    public function testPrepareCopiesAndReturnsTheSamePlan(): void
    {
        $upgrade = $this->extracted();

        $this->assertSame($this->plan() + ['carry_warnings' => []], $upgrade->prepare());
        $this->assertFileExists($this->dir . '/site/temp/upgrade/work/package/manager/media/style/mine/style.css');
    }

    public function testInspectStopsOnLinksWithThePlan(): void
    {
        $upgrade = $this->extracted();
        $this->put('elsewhere.php', 'old');
        unlink($this->dir . '/site/index.php');
        symlink($this->dir . '/elsewhere.php', $this->dir . '/site/index.php');

        try {
            $upgrade->inspect();
            $this->fail('EvoUpgradeStop was not thrown');
        } catch (EvoUpgradeStop $e) {
            $this->assertSame('link_files', $e->reason());
            $this->assertSame(['index.php'], $e->values()['files']);
            $this->assertSame($this->plan(), $e->values()['plan']);
        }
    }

    /** @dataProvider gitHubFailureProvider */
    public function testGitHubFailureReasons(Exception $failure, string $reason): void
    {
        $method = new ReflectionMethod(EvoSystemUpgrade::class, 'fromGitHub');
        if (PHP_VERSION_ID < 80100) {
            $method->setAccessible(true);
        }
        try {
            $method->invoke(null, static function () use ($failure): void {
                throw $failure;
            });
            $this->fail('EvoUpgradeFailure was not thrown');
        } catch (EvoUpgradeFailure $e) {
            $this->assertSame($reason, $e->reason());
            $this->assertSame($failure->getMessage(), $e->getMessage());
        }
    }

    public static function gitHubFailureProvider(): array
    {
        return [
            '403' => [new RuntimeException('forbidden', 403), 'rate_limit'],
            '429' => [new RuntimeException('too many', 429), 'rate_limit'],
            '500' => [new RuntimeException('server error', 500), 'download'],
            '応答なし' => [new RuntimeException('Could not connect'), 'connect'],
            '接続の警告' => [new ErrorException('fopen(): failed to open stream'), 'connect'],
            '書き込みの失敗' => [new EvoReleaseWriteFailure('Could not write package.zip'), 'save_failed'],
            '読めない応答' => [new UnexpectedValueException('Unexpected response from GitHub (releases).'), 'bad_release'],
        ];
    }

    private function lockReason(): string
    {
        $upgrade = new EvoSystemUpgrade($this->dir . '/site/');
        try {
            $upgrade->lock();
        } catch (EvoUpgradeStop $e) {
            return $e->reason();
        }
        return '';
    }

    public function testLockHeldByAnotherRun(): void
    {
        $this->put('site/temp/upgrade/.lock', '');
        $handle = fopen($this->dir . '/site/temp/upgrade/.lock', 'c');
        flock($handle, LOCK_EX);

        $this->assertSame('locked', $this->lockReason());
        fclose($handle);
    }

    public function testLockFileCannotBeOpened(): void
    {
        // ディレクトリは書き込みで開けない（root で流しても同じ）
        mkdir($this->dir . '/site/temp/upgrade/.lock', 0755, true);

        $this->assertSame('temp_not_writable', $this->lockReason());
    }

    public static function managerModes(): array
    {
        return [
            'owner only' => [0755, 0755, 0644],
            'group write' => [0775, 0775, 0664],
        ];
    }

    /**
     * @dataProvider managerModes
     */
    public function testCreatedFilesFollowTheGroupWriteOfManager(int $manager, int $dirMode, int $fileMode): void
    {
        mkdir($this->dir . '/site/manager', 0755, true);
        mkdir($this->dir . '/site/assets');
        mkdir($this->dir . '/site/temp');
        chmod($this->dir . '/site/manager', $manager);
        $this->put('a.zip', 'zip');

        $upgrade = new EvoSystemUpgrade($this->dir . '/site/');
        $upgrade->checkSite();
        $upgrade->lock();
        $upgrade->useZip($this->dir . '/a.zip');
        $upgrade->fetch(static function () {
        });

        clearstatcache();
        $root = $this->dir . '/site/temp/upgrade';
        $this->assertSame($dirMode, fileperms($root) & 0777);
        $this->assertSame($dirMode, fileperms($upgrade->workDir()) & 0777);
        foreach (['.lock', 'index.html', '.htaccess'] as $name) {
            $this->assertSame($fileMode, fileperms("{$root}/{$name}") & 0777, $name);
        }
    }
}
