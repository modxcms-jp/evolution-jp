<?php

use PHPUnit\Framework\TestCase;

/**
 * スナップショットのファイルの形（#2262）。保存先のファイルは「<名前>.<乱数>.php」で、先頭の行が実行を止める。
 * 読む側は、その行のあるファイルも、以前の形（行の無い .sql）も、同じ本文として読む
 */
final class SnapshotStoreTest extends TestCase
{
    private const DUMP = "-- dump\nDROP TABLE IF EXISTS `modx_a`;\nINSERT INTO `modx_a` VALUES\n('<?php echo 1; ?>');\n";

    private $dir;

    protected function setUp(): void
    {
        $this->dir = sys_get_temp_dir() . '/evo-snapshot-' . bin2hex(random_bytes(6)) . '/';
        mkdir($this->dir);
    }

    protected function tearDown(): void
    {
        foreach (scandir($this->dir) as $name) {
            if (is_file($this->dir . $name)) {
                unlink($this->dir . $name);
            }
        }
        rmdir($this->dir);
    }

    private function read(string $path): string
    {
        $stream = EvoSnapshotStore::open($path);
        $this->assertIsResource($stream);
        $body = stream_get_contents($stream);
        fclose($stream);
        return $body;
    }

    public function testStoredNameIsUnguessableAndMapsBackToTheName(): void
    {
        $name = '2026-12-16-101500-1.4.0J.sql';
        $first = EvoSnapshotStore::storedName($name);
        $second = EvoSnapshotStore::storedName($name);
        $this->assertNotSame($first, $second);
        $this->assertMatchesRegularExpression('/\A2026-12-16-101500-1\.4\.0J\.[0-9a-f]{32}\.php\z/', $first);
        $this->assertSame($name, EvoSnapshotStore::displayName($first));
        $this->assertSame($name, EvoSnapshotStore::displayName($second));
    }

    public function testStoredNameKeepsPrefixAndDots(): void
    {
        foreach (['pre-restore-2026-12-16-101500-1.4.0J.sql', 'before.upgrade.sql', 'a.sql'] as $name) {
            $this->assertSame($name, EvoSnapshotStore::displayName(EvoSnapshotStore::storedName($name)));
        }
    }

    public static function notStoredNames(): array
    {
        return [
            '以前の形' => ['2026-12-16-101500-1.4.0J.sql'],
            '乱数の無い php' => ['index.php'],
            '乱数が短い' => ['a.0123456789abcdef.php'],
            '乱数が 16 進でない' => ['a.' . str_repeat('g', 32) . '.php'],
            '名前が空' => ['.' . str_repeat('a', 32) . '.php'],
        ];
    }

    /**
     * @dataProvider notStoredNames
     */
    public function testOtherFileNamesAreNotStoredNames(string $file): void
    {
        $this->assertFalse(EvoSnapshotStore::isStoredName($file));
        $this->assertSame($file, EvoSnapshotStore::displayName($file));
    }

    public function testSealPutsGuardFirstAndRemovesTheDump(): void
    {
        $dump = $this->dir . 'x.dump.tmp';
        $path = $this->dir . EvoSnapshotStore::storedName('x.sql');
        file_put_contents($dump, self::DUMP);
        $this->assertTrue(EvoSnapshotStore::seal($dump, $path));
        $this->assertFileDoesNotExist($dump);
        $this->assertSame(EvoSnapshotStore::GUARD . self::DUMP, file_get_contents($path));
        $this->assertSame([basename($path)], array_values(array_diff(scandir($this->dir), ['.', '..'])));
    }

    public function testSealFailsWithoutADump(): void
    {
        $path = $this->dir . EvoSnapshotStore::storedName('x.sql');
        $this->assertFalse(EvoSnapshotStore::seal($this->dir . 'none.tmp', $path));
        $this->assertFileDoesNotExist($path);
    }

    public function testOpenSkipsTheGuard(): void
    {
        $dump = $this->dir . 'x.dump.tmp';
        $path = $this->dir . EvoSnapshotStore::storedName('x.sql');
        file_put_contents($dump, self::DUMP);
        EvoSnapshotStore::seal($dump, $path);
        $this->assertSame(self::DUMP, $this->read($path));
    }

    public function testOpenReadsALegacySqlFileFromTheStart(): void
    {
        $path = $this->dir . 'x.sql';
        file_put_contents($path, self::DUMP);
        $this->assertSame(self::DUMP, $this->read($path));
    }

    public function testOpenSkipsAGuardWithCrlf(): void
    {
        $path = $this->dir . 'x.sql';
        file_put_contents($path, rtrim(EvoSnapshotStore::GUARD, "\n") . "\r\n" . self::DUMP);
        $this->assertSame(self::DUMP, $this->read($path));
    }

    public static function notGuards(): array
    {
        return [
            '空のファイル' => [''],
            '短い 1 行' => ["-- a\n"],
            '長い 1 行' => [str_repeat('x', 100) . ";\n"],
            'GUARD で始まるが続きのある行' => [rtrim(EvoSnapshotStore::GUARD, "\n") . " SELECT 1;\n"],
            '別の PHP の行' => ["<?php exit; ?>\nSELECT 1;\n"],
        ];
    }

    /**
     * @dataProvider notGuards
     */
    public function testOtherFirstLinesAreKept(string $content): void
    {
        $path = $this->dir . 'x.sql';
        file_put_contents($path, $content);
        $this->assertSame($content, $this->read($path));
    }

    public function testSkipGuardReturnsToTheBodyAfterReading(): void
    {
        $path = $this->dir . 'x.sql';
        file_put_contents($path, EvoSnapshotStore::GUARD . self::DUMP);
        $stream = EvoSnapshotStore::open($path);
        stream_get_contents($stream);
        $this->assertTrue(EvoSnapshotStore::skipGuard($stream));
        $this->assertSame(self::DUMP, stream_get_contents($stream));
        fclose($stream);
    }

    public function testOpenFailsForAMissingFile(): void
    {
        $this->assertFalse(EvoSnapshotStore::open($this->dir . 'none.sql'));
    }

    public static function dumpsRunAsPhp(): array
    {
        return [
            '普通のダンプ' => [self::DUMP],
            // 先頭の行が exit だけだと、PHP はファイルの全部を字句解析し、構文エラー（500。display_errors が On ならパスも出る）になる
            '<?xml と壊れた <?php を含むダンプ' => [
                "INSERT INTO `modx_a` VALUES\n('<?xml version=\"1.0\"?><a/>'),\n('<?php if ( { \"'),\n('<? }}} ?>');\n",
            ],
        ];
    }

    /**
     * @dataProvider dumpsRunAsPhp
     */
    public function testStoredFileRunsAsPhpWithoutOutput(string $content): void
    {
        $dump = $this->dir . 'x.dump.tmp';
        $path = $this->dir . EvoSnapshotStore::storedName('x.sql');
        file_put_contents($dump, $content);
        EvoSnapshotStore::seal($dump, $path);
        exec(
            escapeshellarg(PHP_BINARY) . ' -d short_open_tag=1 -d display_errors=1 ' . escapeshellarg($path) . ' 2>&1',
            $output,
            $code
        );
        $this->assertSame([], $output);
        $this->assertSame(0, $code);
        $this->assertSame($content, $this->read($path));
    }

    public function testStoredNameIsCaseSensitive(): void
    {
        $upper = 'a.' . str_repeat('A', 32) . '.php';
        $this->assertFalse(EvoSnapshotStore::isStoredName($upper));
        $this->assertFalse(EvoSnapshotStore::isStoredName('a.' . str_repeat('a', 32) . '.PHP'));
        $this->assertTrue(EvoSnapshotStore::isStoredName('a.' . str_repeat('a', 32) . '.php'));
    }

    public function testProtectPlacesHtaccessAndEmptyIndex(): void
    {
        $this->assertTrue(EvoSnapshotStore::protect($this->dir));
        $this->assertSame(EvoSnapshotStore::HTACCESS, file_get_contents($this->dir . '.htaccess'));
        $this->assertSame('', file_get_contents($this->dir . 'index.html'));
    }

    private function storedFiles(): array
    {
        return array_values(array_filter(scandir($this->dir), [EvoSnapshotStore::class, 'isStoredName']));
    }

    public function testLegacyFileIsReplacedKeepingNameTimeAndBody(): void
    {
        $legacy = $this->dir . 'pre-restore-2026-11-01-101500-1.3.1J.sql';
        file_put_contents($legacy, self::DUMP);
        chmod($legacy, 0640);
        touch($legacy, 1790000000);
        $path = EvoSnapshotStore::convertLegacyFile($legacy);
        $this->assertIsString($path);
        $this->assertFileDoesNotExist($legacy);
        $this->assertSame([basename($path)], array_values(array_diff(scandir($this->dir), ['.', '..'])));
        $this->assertSame('pre-restore-2026-11-01-101500-1.3.1J.sql', EvoSnapshotStore::displayName(basename($path)));
        $this->assertSame(EvoSnapshotStore::GUARD . self::DUMP, file_get_contents($path));
        clearstatcache();
        $this->assertSame(1790000000, filemtime($path));
        $this->assertSame(0640, fileperms($path) & 0777);
    }

    public function testLegacyFileWithGuardIsNotGuardedTwice(): void
    {
        $legacy = $this->dir . 'x.sql';
        file_put_contents($legacy, EvoSnapshotStore::GUARD . self::DUMP);
        $path = EvoSnapshotStore::convertLegacyFile($legacy);
        $this->assertSame(EvoSnapshotStore::GUARD . self::DUMP, file_get_contents($path));
    }

    public function testLegacyFileLeftByAnInterruptedRunIsOnlyRemoved(): void
    {
        $legacy = $this->dir . 'x.sql';
        file_put_contents($legacy, self::DUMP);
        touch($legacy, 1790000000);
        // 前の回が、今の形のファイルを置いたあと .sql を消す前に止まった状態
        $done = $this->dir . EvoSnapshotStore::storedName('x.sql');
        file_put_contents($done, EvoSnapshotStore::GUARD . self::DUMP);
        touch($done, 1790000000);
        clearstatcache();
        $this->assertSame($done, EvoSnapshotStore::convertLegacyFile($legacy));
        $this->assertFileDoesNotExist($legacy);
        $this->assertSame([basename($done)], $this->storedFiles());
    }

    public function testLegacyFileBesideADifferentSnapshotOfTheSameNameIsConverted(): void
    {
        $legacy = $this->dir . 'x.sql';
        file_put_contents($legacy, self::DUMP);
        $other = $this->dir . EvoSnapshotStore::storedName('x.sql');
        file_put_contents($other, EvoSnapshotStore::GUARD . "-- other\n");
        clearstatcache();
        $path = EvoSnapshotStore::convertLegacyFile($legacy);
        $this->assertNotSame($other, $path);
        $this->assertCount(2, $this->storedFiles());
        $this->assertSame(EvoSnapshotStore::GUARD . "-- other\n", file_get_contents($other));
    }

    public function testSameSizeAndTimeButDifferentBodyIsNotTakenAsConverted(): void
    {
        $legacy = $this->dir . 'x.sql';
        file_put_contents($legacy, self::DUMP);
        touch($legacy, 1790000000);
        // 大きさと時刻は同じだが、中身の違う今の形のファイル
        $other = $this->dir . EvoSnapshotStore::storedName('x.sql');
        file_put_contents($other, EvoSnapshotStore::GUARD . strrev(self::DUMP));
        touch($other, 1790000000);
        clearstatcache();
        $path = EvoSnapshotStore::convertLegacyFile($legacy);
        $this->assertIsString($path);
        $this->assertNotSame($other, $path);
        $this->assertSame(EvoSnapshotStore::GUARD . self::DUMP, file_get_contents($path));
        $this->assertSame(EvoSnapshotStore::GUARD . strrev(self::DUMP), file_get_contents($other));
    }

    public function testOnlySqlFilesAreConverted(): void
    {
        $stored = $this->dir . EvoSnapshotStore::storedName('x.sql');
        file_put_contents($stored, EvoSnapshotStore::GUARD . self::DUMP);
        file_put_contents($this->dir . 'index.html', '');
        $this->assertFalse(EvoSnapshotStore::convertLegacyFile($stored));
        $this->assertFalse(EvoSnapshotStore::convertLegacyFile($this->dir . 'index.html'));
        $this->assertFalse(EvoSnapshotStore::convertLegacyFile($this->dir . 'none.sql'));
        $this->assertSame(EvoSnapshotStore::GUARD . self::DUMP, file_get_contents($stored));
    }

    public function testLargeLegacyFileIsCopiedWhole(): void
    {
        $legacy = $this->dir . 'big.sql';
        $out = fopen($legacy, 'wb');
        $line = str_repeat('x', 1023) . "\n";
        for ($i = 0; $i < 8192; $i++) {
            fwrite($out, $line);
        }
        fclose($out);
        $hash = md5_file($legacy);
        $path = EvoSnapshotStore::convertLegacyFile($legacy);
        $in = EvoSnapshotStore::open($path);
        $ctx = hash_init('md5');
        hash_update_stream($ctx, $in);
        fclose($in);
        $this->assertSame($hash, hash_final($ctx));
    }

    public function testProtectKeepsAnExistingIndex(): void
    {
        file_put_contents($this->dir . 'index.html', 'mine');
        $this->assertTrue(EvoSnapshotStore::protect($this->dir));
        $this->assertSame('mine', file_get_contents($this->dir . 'index.html'));
    }

    /** 自動の名前は、前に付く言葉ごとに数える。利用者が付けた名前のものは、溢れても消さない */
    public function testExpiredCountsEachKindOfAutomaticName(): void
    {
        $files = [];
        foreach (['', 'pre-upgrade-', 'pre-restore-', 'my-'] as $prefix) {
            for ($day = 9; $day > 0; $day--) {
                $files[] = ['name' => "{$prefix}2027-01-0{$day}-101500-1.4.0.sql"];
            }
        }
        $files[] = ['name' => 'pre-upgrade-mine.sql'];

        $kept = array_diff(array_column($files, 'name'), array_column(EvoSnapshotStore::expired($files, 5), 'name'));
        $count = static function (string $pattern) use ($kept): int {
            return count(preg_grep($pattern, $kept));
        };
        $this->assertSame(5, $count('/\A2027/'));
        $this->assertSame(3, $count('/\Apre-upgrade-2027/'));
        $this->assertSame(3, $count('/\Apre-restore-/'));
        $this->assertSame(9, $count('/\Amy-/'));
        $this->assertContains('pre-upgrade-2027-01-09-101500-1.4.0.sql', $kept);
        $this->assertContains('pre-upgrade-mine.sql', $kept);
    }
}
