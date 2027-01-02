<?php

declare(strict_types=1);

namespace EvolutionCMS\Tests\Unit;

use PHPUnit\Framework\TestCase;

/**
 * 画面とインストーラーのコードに日本語の文言を直接書いていない（#2725）。文言は言語ファイルに置き、lang() で引く
 */
final class HardcodedJapaneseTest extends TestCase
{
    /** 画面の文言ではないもの。キーは位置（ファイル）、値は理由 */
    private const ALLOWED = [
        'install/index.php' => '言語ファイルを読む前に止まるときの案内（英語も並べて表示する）',
        'manager/actions/element/mutate_tmplvars.dynamic.php' => '日付のウィジェットの書式の初期値',
        'manager/actions/report/styleguide.static.php' => '開発者向けの部品の見本',
        'manager/actions/report/styleguide_daisyui.inc.php' => '開発者向けの部品の見本',
        'manager/actions/report/styleguide_sample.static.php' => '開発者向けの部品の見本',
        'manager/processors/system_update.processor.php' => '言語ファイルの文面に差し込む位置の名前',
    ];

    public function testScreensHaveNoJapaneseText(): void
    {
        $root = dirname(__DIR__, 2) . '/';
        $found = [];
        foreach ($this->files($root) as $file) {
            if (isset(self::ALLOWED[$file])) {
                continue;
            }
            foreach ($this->texts((string) file_get_contents($root . $file)) as $line => $text) {
                $found[] = "{$file}:{$line}: {$text}";
            }
        }

        $this->assertSame([], $found);
    }

    private function files(string $root): array
    {
        $files = array_map('basename', glob($root . 'install/*.php'));
        $files = array_map(static function (string $name): string {
            return 'install/' . $name;
        }, $files);
        foreach (['manager/actions', 'manager/processors', 'install/actions'] as $dir) {
            $iterator = new \RecursiveIteratorIterator(
                new \RecursiveDirectoryIterator($root . $dir, \FilesystemIterator::SKIP_DOTS)
            );
            foreach ($iterator as $item) {
                if ($item->getExtension() === 'php') {
                    $files[] = substr($item->getPathname(), strlen($root));
                }
            }
        }
        sort($files);
        return $files;
    }

    /** コメントを除いた文字列と HTML のうち、かな・漢字を含む行（行番号 => 中身） */
    private function texts(string $code): array
    {
        $texts = [];
        foreach (token_get_all($code) as $token) {
            if (!is_array($token) || in_array($token[0], [T_COMMENT, T_DOC_COMMENT], true)) {
                continue;
            }
            // HTML・CSS・JS のコメントは、行番号が変わらないよう改行だけを残して除く
            $text = preg_replace_callback(
                '#<!--.*?-->|/\*.*?\*/|(?<![:"\'])//[^\n]*#s',
                static function (array $m): string {
                    return str_repeat("\n", substr_count($m[0], "\n"));
                },
                $token[1]
            );
            foreach (explode("\n", $text) as $i => $line) {
                if (preg_match('/[\x{3041}-\x{3096}\x{30a1}-\x{30fa}\x{4e00}-\x{9fff}]/u', $line)) {
                    $texts[$token[2] + $i] = trim($line);
                }
            }
        }
        return $texts;
    }
}
