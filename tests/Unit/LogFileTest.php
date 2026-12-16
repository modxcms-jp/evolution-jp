<?php

use PHPUnit\Framework\TestCase;

/**
 * ログのファイルの形（#2266）。ファイルは「<種類>-YYYY-MM-DD[.<世代>].<乱数>.php」で、先頭の行が実行を止める。
 * 読む側（SystemLogViewer）は、その行のあるファイルも、以前の形（行の無い .log）も、同じ記録として読む
 */
final class LogFileTest extends TestCase
{
    private const DATE = '2026-12-16';
    private const MAX = 104857600;

    private $root;
    private $dir;

    protected function setUp(): void
    {
        $this->root = sys_get_temp_dir() . '/evo-log-' . bin2hex(random_bytes(6)) . '/';
        $this->dir = $this->root . '2026/12/';
        mkdir($this->dir, 0777, true);
    }

    protected function tearDown(): void
    {
        $failures = [];
        Filesystem::deleteTree($this->root, $failures);
    }

    private static function line(string $message, string $level = 'info'): string
    {
        return json_encode(['timestamp' => '2026-12-16T10:00:00+09:00', 'level' => $level, 'message' => $message, 'context' => []]) . "\n";
    }

    private function prepare(int $maxBytes = self::MAX, string $date = self::DATE): array
    {
        return array_slice(EvoLogFile::append($this->dir, 'system', $date, $maxBytes, $this->root . '.lock', ''), 0, 2);
    }

    private function names(): array
    {
        return array_values(array_filter(scandir($this->dir), [EvoLogFile::class, 'parse']));
    }

    public static function fileNames(): array
    {
        $token = str_repeat('a', 32);
        return [
            '今の形' => ["system-2026-12-16.{$token}.php", 'system', 0, false, 'system-2026-12-16.log'],
            '今の形（回したファイル）' => ["system-2026-12-16.3.{$token}.php", 'system', 3, false, 'system-2026-12-16.log.3'],
            '今の形（乱数が数字だけ）' => ['system-2026-12-16.' . str_repeat('1', 32) . '.php', 'system', 0, false, 'system-2026-12-16.log'],
            '以前の形' => ['system-2026-12-16.log', 'system', 0, true, 'system-2026-12-16.log'],
            '以前の形（回したファイル）' => ['system-2026-12-16.log.2', 'system', 2, true, 'system-2026-12-16.log.2'],
            'インストールのログ' => ["install-2026-12-16.{$token}.php", 'install', 0, false, 'install-2026-12-16.log'],
        ];
    }

    /**
     * @dataProvider fileNames
     */
    public function testParseSplitsBothForms(string $file, string $type, int $generation, bool $legacy, string $display): void
    {
        $parsed = EvoLogFile::parse($file);
        $this->assertSame($type, $parsed['type']);
        $this->assertSame(self::DATE, $parsed['date']);
        $this->assertSame($generation, $parsed['generation']);
        $this->assertSame($legacy, $parsed['legacy']);
        $this->assertSame($display, EvoLogFile::displayName($file));
    }

    public static function notLogNames(): array
    {
        return [
            '乱数の無い php' => ['system-2026-12-16.php'],
            '乱数が短い' => ['system-2026-12-16.0123456789abcdef.php'],
            '乱数が大文字' => ['system-2026-12-16.' . str_repeat('A', 32) . '.php'],
            '拡張子が大文字' => ['system-2026-12-16.' . str_repeat('a', 32) . '.PHP'],
            '日付が無い' => ['system.log'],
            '片付けの目印' => ['.purged-2026-12-16'],
            '書きかけ' => ['system-2026-12-16.' . str_repeat('a', 32) . '.php.seal.tmp'],
        ];
    }

    /**
     * @dataProvider notLogNames
     */
    public function testParseRejectsOtherNames(string $file): void
    {
        $this->assertSame([], EvoLogFile::parse($file));
        $this->assertSame($file, EvoLogFile::displayName($file));
    }

    public function testPrepareCreatesGuardedFileOnceADay(): void
    {
        [$path, $first] = $this->prepare();
        $this->assertTrue($first);
        $this->assertMatchesRegularExpression('/\Asystem-2026-12-16\.[0-9a-f]{32}\.php\z/', basename($path));
        $this->assertSame(EvoGuardedFile::GUARD, file_get_contents($path));

        $this->assertSame([$path, false], $this->prepare());
        $this->assertCount(1, $this->names());

        [$next, $first] = $this->prepare(self::MAX, '2026-12-17');
        $this->assertTrue($first);
        $this->assertNotSame($path, $next);
    }

    public function testAppendWritesTheGuardLineOnlyToAnEmptyFile(): void
    {
        [$path] = $this->prepare();
        $this->assertTrue(EvoGuardedFile::append($path, self::line('a')));
        $this->assertTrue(EvoGuardedFile::append($path, self::line('b')));
        $this->assertSame(EvoGuardedFile::GUARD . self::line('a') . self::line('b'), file_get_contents($path));

        // 無いファイル・空のファイルに書いても、先頭の行の無い .php にならない
        $other = $this->dir . 'system-2026-12-15.' . str_repeat('b', 32) . '.php';
        $this->assertTrue(EvoGuardedFile::append($other, self::line('c')));
        $this->assertSame(EvoGuardedFile::GUARD . self::line('c'), file_get_contents($other));
    }

    public function testGuardedFileOutputsNothingWhenRunAsPhp(): void
    {
        [$path] = $this->prepare();
        EvoGuardedFile::append($path, self::line('<?php echo "leak"; ?><?xml broken'));
        ob_start();
        include $path;
        $this->assertSame('', ob_get_clean());
    }

    public function testPrepareRotatesAFullFileAndKeepsTheToken(): void
    {
        [$first] = $this->prepare();
        EvoGuardedFile::append($first, self::line('one'));
        $token = EvoLogFile::parse(basename($first))['token'];

        [$second, $isFirst] = $this->prepare(10);
        $this->assertFalse($isFirst);
        $this->assertNotSame($first, $second);
        $this->assertFileDoesNotExist($first);
        $rotated = $this->dir . "system-2026-12-16.1.{$token}.php";
        $this->assertSame(EvoGuardedFile::GUARD . self::line('one'), file_get_contents($rotated));
        $this->assertSame(EvoGuardedFile::GUARD, file_get_contents($second));

        EvoGuardedFile::append($second, self::line('two'));
        [$third] = $this->prepare(10);
        $this->assertFileExists($this->dir . "system-2026-12-16.2.{$token}.php");
        $this->assertSame(0, EvoLogFile::parse(basename($third))['generation']);
        $this->assertCount(3, $this->names());
    }

    public function testAppendRotatesAndWritesUnderOneLockSoThereIsOneCurrentFile(): void
    {
        $lock = $this->root . '.lock';
        $write = function (string $message, int $max) use ($lock) {
            return EvoLogFile::append($this->dir, 'system', self::DATE, $max, $lock, self::line($message));
        };

        [$path, $first, $written] = $write('a', 100);
        $this->assertTrue($first && $written);
        $write('b', 100);
        $write('c', 100);
        // 上限を超えたあとの書き込みは、回して新しいファイルに書く。回す前のパスを作り直さない
        $this->assertFileDoesNotExist($path);
        $generations = array_map(static function ($name) {
            return EvoLogFile::parse($name)['generation'];
        }, $this->names());
        sort($generations);
        $this->assertSame(range(0, count($generations) - 1), $generations);
        $this->assertSame(1, count(array_keys($generations, 0, true)));
        $current = EvoLogFile::current($this->dir, 'system', self::DATE);
        $this->assertStringContainsString('"message":"c"', (string) file_get_contents($current));
    }

    public function testRotationContinuesInAnotherCurrentFileIfOneExists(): void
    {
        // 同じ日の書き込み中のファイルが 2 つ在るとき（以前の形から置き換えたファイルなど）は、回したあと、残ったほうに書く
        $full = $this->dir . 'system-2026-12-16.' . str_repeat('1', 32) . '.php';
        $other = $this->dir . 'system-2026-12-16.' . str_repeat('2', 32) . '.php';
        file_put_contents($full, EvoGuardedFile::GUARD . self::line('full'));
        file_put_contents($other, EvoGuardedFile::GUARD);

        $this->assertSame([$other, false], $this->prepare(40));
        $this->assertFileExists($this->dir . 'system-2026-12-16.1.' . str_repeat('1', 32) . '.php');
        $this->assertCount(2, $this->names());
    }

    public function testRotationDropsGenerationsOverTheLimit(): void
    {
        for ($i = 1; $i <= EvoLogFile::GENERATIONS; $i++) {
            file_put_contents($this->dir . "system-2026-12-16.{$i}." . md5((string) $i) . '.php', EvoGuardedFile::GUARD . self::line("g{$i}"));
        }
        [$path] = $this->prepare();
        EvoGuardedFile::append($path, self::line('now'));
        $this->prepare(10);

        $generations = [];
        foreach ($this->names() as $name) {
            $generations[] = EvoLogFile::parse($name)['generation'];
        }
        sort($generations);
        $this->assertSame(range(0, EvoLogFile::GENERATIONS), $generations);
        // いちばん古い世代だったファイルが消え、1 つ前の世代が繰り上がる
        $this->assertFileDoesNotExist($this->dir . 'system-2026-12-16.10.' . md5('10') . '.php');
        $this->assertFileExists($this->dir . 'system-2026-12-16.10.' . md5('9') . '.php');
    }

    public function testConvertLegacyKeepsContentDateGenerationAndTime(): void
    {
        $legacy = $this->dir . 'system-2026-12-10.log.2';
        file_put_contents($legacy, self::line('old'));
        touch($legacy, 1700000000);

        $path = EvoLogFile::convertLegacy($legacy);
        $this->assertFileDoesNotExist($legacy);
        $this->assertMatchesRegularExpression('/\Asystem-2026-12-10\.2\.[0-9a-f]{32}\.php\z/', basename($path));
        $this->assertSame(EvoGuardedFile::GUARD . self::line('old'), file_get_contents($path));
        $this->assertSame(1700000000, filemtime($path));
        $this->assertSame('system-2026-12-10.log.2', EvoLogFile::displayName(basename($path)));
    }

    public function testConvertLegacyReusesTheFileLeftByAnInterruptedRun(): void
    {
        $legacy = $this->dir . 'system-2026-12-10.log';
        file_put_contents($legacy, self::line('old'));
        touch($legacy, 1700000000);
        $done = $this->dir . 'system-2026-12-10.' . str_repeat('c', 32) . '.php';
        file_put_contents($done, EvoGuardedFile::GUARD . self::line('old'));
        touch($done, 1700000000);

        $this->assertSame($done, EvoLogFile::convertLegacy($legacy));
        $this->assertFileDoesNotExist($legacy);
        $this->assertCount(1, $this->names());
    }

    public function testConvertLegacyRejectsOtherFiles(): void
    {
        $current = $this->dir . 'system-2026-12-10.' . str_repeat('c', 32) . '.php';
        file_put_contents($current, EvoGuardedFile::GUARD . self::line('new'));
        $other = $this->dir . 'notes.log';
        file_put_contents($other, 'x');

        $this->assertFalse(EvoLogFile::convertLegacy($current));
        $this->assertFalse(EvoLogFile::convertLegacy($other));
        $this->assertFileExists($current);
        $this->assertFileExists($other);
    }

    public function testLegacyFilesListsOnlyTheTypeUnderYearAndMonth(): void
    {
        $token = str_repeat('f', 32);
        $names = [
            '2026/12/system-2026-12-10.log',
            '2026/12/system-2026-12-10.log.1',
            "2026/12/system-2026-12-11.{$token}.php",
            '2026/12/install-2026-12-10.log',
            '2026/12/custom-2026-12-10.log',
            '2026/12/notes.log',
            '2026/12/deeper/system-2026-12-09.log',
            '2026/system-2026-12-08.log',
            'system-2026-12-07.log',
        ];
        foreach ($names as $name) {
            if (!is_dir(dirname($this->root . $name))) {
                mkdir(dirname($this->root . $name), 0777, true);
            }
            file_put_contents($this->root . $name, self::line('x'));
        }

        $found = EvoLogFile::legacyFiles($this->root, 'system');
        sort($found);
        $this->assertSame([
            $this->root . '2026/12/system-2026-12-10.log',
            $this->root . '2026/12/system-2026-12-10.log.1',
        ], $found);
        $this->assertSame([], EvoLogFile::legacyFiles($this->root . 'missing/', 'system'));
    }

    public function testViewerReadsBothFormsAsTheSameEntries(): void
    {
        $legacy = $this->dir . 'system-2026-12-15.log';
        file_put_contents($legacy, self::line('a', 'error') . self::line('b'));
        [$current] = $this->prepare();
        EvoGuardedFile::append($current, self::line('a', 'error'));
        EvoGuardedFile::append($current, self::line('b'));

        $messages = static function (string $path, string $level = ''): array {
            return array_column(SystemLogViewer::readEntries($path, $level)['entries'], 'message');
        };
        $this->assertSame(['a', 'b'], $messages($legacy));
        $this->assertSame(['a', 'b'], $messages($current));
        $this->assertSame(['a'], $messages($current, 'error'));

        // 続きを読む位置（before_line）は、先頭の行を含めたファイルの行番号のまま使える
        $page = SystemLogViewer::readEntries($current, '', '', '', 0, 1);
        $this->assertSame(['b'], array_column($page['entries'], 'message'));
        $this->assertTrue($page['has_more']);
        $older = SystemLogViewer::readEntries($current, '', '', '', $page['before_line'], 1);
        $this->assertSame(['a'], array_column($older['entries'], 'message'));
        $this->assertFalse($older['has_more']);
    }

    public function testViewerListsBothFormsNewestFirstWithDisplayNames(): void
    {
        $token = str_repeat('d', 32);
        $files = [
            'system-2026-12-14.log' => 1,
            'system-2026-12-15.log' => 2,
            "system-2026-12-15.{$token}.php" => 3,
            "system-2026-12-16.1.{$token}.php" => 4,
            "system-2026-12-16.{$token}.php" => 5,
            'system-2026-12-16.log.2' => 0,
            "install-2026-12-16.{$token}.php" => 6,
            '.purged-2026-12-16' => 7,
        ];
        foreach ($files as $name => $age) {
            $body = self::line('x');
            file_put_contents($this->dir . $name, EvoLogFile::parse($name) && !EvoLogFile::parse($name)['legacy'] ? EvoGuardedFile::GUARD . $body : $body);
            touch($this->dir . $name, 1700000000 + $age);
        }

        $listed = SystemLogViewer::withLineCounts(SystemLogViewer::files($this->root));
        $this->assertSame([
            "2026/12/system-2026-12-16.{$token}.php",
            "2026/12/system-2026-12-16.1.{$token}.php",
            '2026/12/system-2026-12-16.log.2',
            "2026/12/system-2026-12-15.{$token}.php",
            '2026/12/system-2026-12-15.log',
            '2026/12/system-2026-12-14.log',
        ], array_column($listed, 'relative'));
        $this->assertSame([
            'system-2026-12-16.log',
            'system-2026-12-16.log.1',
            'system-2026-12-16.log.2',
            'system-2026-12-15.log',
            'system-2026-12-15.log',
            'system-2026-12-14.log',
        ], array_column($listed, 'name'));
        $this->assertSame([1, 1, 1, 1, 1, 1], array_column($listed, 'lines'));

        $this->assertSame($this->dir . "system-2026-12-16.{$token}.php", SystemLogViewer::resolveFile($this->root, "2026/12/system-2026-12-16.{$token}.php"));
        $this->assertSame('', SystemLogViewer::resolveFile($this->root, "2026/12/install-2026-12-16.{$token}.php"));
    }

    public function testViewerDeletesBothFormsAndNothingElse(): void
    {
        $token = str_repeat('e', 32);
        $current = $this->dir . "system-2026-12-16.{$token}.php";
        $legacy = $this->dir . 'system-2026-12-15.log';
        $other = $this->dir . 'index.php';
        foreach ([$current, $legacy, $other] as $path) {
            file_put_contents($path, 'x');
        }

        $result = SystemLogViewer::deleteFiles([$current, $legacy, $other], $this->root);
        $this->assertSame(2, $result['deleted']);
        $this->assertSame([$other], array_keys($result['failed']));
        $this->assertFileDoesNotExist($current);
        $this->assertFileDoesNotExist($legacy);
        $this->assertFileExists($other);
    }
}
