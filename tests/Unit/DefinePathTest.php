<?php

use PHPUnit\Framework\TestCase;

/**
 * define-path.php は、temp/ が書けないと止まる。CLI から呼ばれたときは、失敗を終了コードで返す
 * （#2283。文字列を渡す die は終了コード 0 になっていた）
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
}
