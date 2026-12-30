<?php

use PHPUnit\Framework\TestCase;

require_once __DIR__ . '/../../manager/includes/retired_files.class.inc.php';

final class RetiredFilesTest extends TestCase
{
    public function testListedFilesAreNotDistributed(): void
    {
        $root = dirname(__DIR__, 2) . '/';
        $distributed = [];
        foreach (EvoRetiredFiles::groups() as $group) {
            foreach ($group['files'] as $file) {
                // install/ などは開発者の作業で置き直されうるので、配布する同梱の要素と manager/ を見る
                $path = $group['dir'] . $file;
                if (preg_match('#\A(assets|manager)/#', $path) && is_file($root . $path)) {
                    $distributed[] = $path;
                }
            }
        }

        $this->assertSame([], $distributed);
    }

    /**
     * @runInSeparateProcess
     * @preserveGlobalState disabled
     */
    public function testBundledElementGroupKeepsFilesOfTheSite(): void
    {
        $base = sys_get_temp_dir() . '/evo-retired-' . bin2hex(random_bytes(6)) . '/';
        define('MODX_BASE_PATH', $base);
        $keep = [];
        foreach (require dirname(__DIR__, 2) . '/.github/scripts/retired-files-keep.php' as $files) {
            $keep = array_merge($keep, $files);
        }
        // サイトが足したファイル
        $keep[] = 'assets/snippets/eform/docs/my-note.txt';
        $keep[] = 'assets/plugins/managermanager/widgets/my_widget/my_widget.php';
        $group = EvoRetiredFiles::groups()['bundled_element_old_files'];
        $retired = [];
        foreach ($group['files'] as $file) {
            $retired[] = $group['dir'] . $file;
        }
        foreach (array_merge($keep, $retired) as $path) {
            if (!is_dir(dirname($base . $path))) {
                mkdir(dirname($base . $path), 0777, true);
            }
            file_put_contents($base . $path, 'x');
        }

        $first = EvoRetiredFiles::remove('bundled_element_old_files');
        $second = EvoRetiredFiles::remove('bundled_element_old_files');

        $this->assertSame($retired, $first['removed']);
        $this->assertSame([], $first['failed']);
        $this->assertSame([], $second['removed']);
        foreach ($keep as $path) {
            $this->assertFileExists($base . $path);
        }
        // 中身が無くなったフォルダーは消え、サイトのファイルがあるフォルダーは残る
        $this->assertDirectoryDoesNotExist($base . 'assets/plugins/managermanager/docs');
        $this->assertDirectoryExists($base . 'assets/snippets/eform/docs');

        foreach ($keep as $path) {
            unlink($base . $path);
            for ($dir = dirname($path); $dir !== '.'; $dir = dirname($dir)) {
                @rmdir($base . $dir);
            }
        }
        rmdir($base);
    }
}
