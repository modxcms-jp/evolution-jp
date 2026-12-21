<?php

use PHPUnit\Framework\TestCase;

/**
 * define-path.php は、temp/ が書けないと止まる。CLI から呼ばれたときは、失敗を終了コードで返す
 * （#2283。文字列を渡す die は終了コード 0 になっていた）。
 * temp/cache/ は起動で作るが、php evo.php install（EVO_CLI_INSTALL）では作らない（#485）
 */
final class DefinePathTest extends TestCase
{
    private $dir;

    protected function setUp(): void
    {
        $this->dir = sys_get_temp_dir() . '/evo-define-path-' . bin2hex(random_bytes(6)) . '/';
        mkdir($this->dir);
        copy(__DIR__ . '/../../define-path.php', $this->dir . 'define-path.php');
        mkdir($this->dir . 'temp', 0555);
    }

    protected function tearDown(): void
    {
        chmod($this->dir . 'temp', 0755);
        if (is_dir($this->dir . 'temp/cache')) {
            rmdir($this->dir . 'temp/cache');
        }
        rmdir($this->dir . 'temp');
        unlink($this->dir . 'define-path.php');
        rmdir($this->dir);
    }

    public function testCliStopsWithExitCodeOneWhenTempIsNotWritable(): void
    {
        if (is_writable($this->dir . 'temp/')) {
            $this->markTestSkipped('書けないフォルダーを作れない（root で動かしている）');
        }
        $process = proc_open(
            [PHP_BINARY, $this->dir . 'define-path.php'],
            [1 => ['pipe', 'w'], 2 => ['pipe', 'w']],
            $pipes
        );
        $stdout = stream_get_contents($pipes[1]);
        $stderr = stream_get_contents($pipes[2]);
        fclose($pipes[1]);
        fclose($pipes[2]);
        $code = proc_close($process);

        $this->assertSame(1, $code);
        $this->assertSame('', $stdout);
        $this->assertStringContainsString('temp/ is not writable.', $stderr);
    }

    public function testCacheDirectoryIsCreatedOnStartup(): void
    {
        chmod($this->dir . 'temp', 0755);

        $this->assertSame(0, $this->runPhp("require '{$this->dir}define-path.php';"));
        $this->assertDirectoryExists($this->dir . 'temp/cache');
    }

    public function testCliInstallDoesNotCreateCacheDirectoryOnStartup(): void
    {
        chmod($this->dir . 'temp', 0755);

        $this->assertSame(0, $this->runPhp("define('EVO_CLI_INSTALL', true); require '{$this->dir}define-path.php';"));
        $this->assertDirectoryDoesNotExist($this->dir . 'temp/cache');
    }

    private function runPhp(string $code): int
    {
        $process = proc_open([PHP_BINARY, '-r', $code], [1 => ['pipe', 'w'], 2 => ['pipe', 'w']], $pipes);
        stream_get_contents($pipes[1]);
        stream_get_contents($pipes[2]);
        fclose($pipes[1]);
        fclose($pipes[2]);
        return proc_close($process);
    }
}
