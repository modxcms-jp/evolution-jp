<?php

use PHPUnit\Framework\TestCase;

require_once __DIR__ . '/../../manager/includes/traits/document.parser.utility.trait.php';

/**
 * 管理画面の言語ファイルを、機能ごとのファイルとまとめて読む（#2530）
 *
 * MODX_CORE_PATH を一時のフォルダーにするので、別のプロセスで動かす
 *
 * @runTestsInSeparateProcesses
 * @preserveGlobalState disabled
 */
final class LexiconTest extends TestCase
{
    private $dir;

    private $reader;

    protected function setUp(): void
    {
        $this->dir = sys_get_temp_dir() . '/evo-lexicon-' . bin2hex(random_bytes(6));
        define('MODX_CORE_PATH', $this->dir . '/');
        $this->write('en.php', ['save' => 'Save', 'email' => 'Email']);
        $this->write('en/filebrowser.php', ['fb_sort' => 'Name']);
        $this->write('en/validation.php', ['email' => 'Enter an email address']);
        $this->write('ja.php', ['save' => '保存']);
        $this->write('ja/filebrowser.php', ['fb_sort' => '名前順']);
        $this->reader = new class {
            use DocumentParserUtilityTrait;
        };
    }

    protected function tearDown(): void
    {
        $files = new RecursiveIteratorIterator(
            new RecursiveDirectoryIterator($this->dir, FilesystemIterator::SKIP_DOTS),
            RecursiveIteratorIterator::CHILD_FIRST
        );
        foreach ($files as $file) {
            $file->isDir() ? rmdir($file->getPathname()) : unlink($file->getPathname());
        }
        rmdir($this->dir);
    }

    private function write(string $path, array $lexicon): void
    {
        $file = "{$this->dir}/lang/{$path}";
        if (!is_dir(dirname($file))) {
            mkdir(dirname($file), 0777, true);
        }
        file_put_contents($file, '<?php return ' . var_export($lexicon, true) . ';');
    }

    public function testMergesListedFilesAndLeavesOthersOut(): void
    {
        $this->assertSame(
            ['save' => '保存', 'email' => 'Email', 'fb_sort' => '名前順'],
            $this->reader->getLexicon('ja')
        );
        $this->assertSame(
            ['save' => 'Save', 'email' => 'Email', 'fb_sort' => 'Name'],
            $this->reader->getLexicon('en')
        );
    }

    public function testSingleFileLanguageWinsOverEnglishSplitFile(): void
    {
        $this->write('de.php', ['save' => 'Speichern', 'fb_sort' => 'Dateiname']);

        $lexicon = $this->reader->getLexicon('de');

        $this->assertSame('Dateiname', $lexicon['fb_sort']);
        $this->assertSame('Speichern', $lexicon['save']);
        $this->assertSame('Email', $lexicon['email']);
    }

    public function testReadLanguageLexiconDoesNotFillWithEnglish(): void
    {
        $this->assertSame(
            ['save' => '保存', 'fb_sort' => '名前順'],
            $this->reader->readLanguageLexicon('ja')
        );
    }

    public function testNumericKeysAreKept(): void
    {
        $this->write('en/country.php', [1 => 'Afghanistan', 107 => 'Japan']);
        $this->write('ja/country.php', [107 => '日本']);

        $this->assertSame([1 => 'Afghanistan', 107 => '日本'], $this->reader->getLexicon('ja', 'country'));
    }

    /**
     * @dataProvider weekdayProvider
     */
    public function testWeekdayInDateFormat(string $code, string $expected): void
    {
        $GLOBALS['_lc'] = require dirname(__DIR__, 2) . "/manager/includes/lang/{$code}/locale.php";

        $this->assertSame($expected, $this->reader->mb_strftime('%Y/%m/%d(%a) %A', mktime(12, 0, 0, 12, 28, 2026)));
    }

    public static function weekdayProvider(): array
    {
        return [
            'ja' => ['ja', '2026/12/28(月) 月曜日'],
            'en（曜日の前に空白が入らない）' => ['en', '2026/12/28(Mon) Monday'],
        ];
    }

    public function testGroupReadsOnlyThatFile(): void
    {
        $this->assertSame(
            ['email' => 'Enter an email address'],
            $this->reader->getLexicon('ja', 'validation')
        );
    }
}
