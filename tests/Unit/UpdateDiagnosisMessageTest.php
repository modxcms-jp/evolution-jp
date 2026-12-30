<?php

use PHPUnit\Framework\TestCase;

/**
 * アップデート診断（#2532）の理由の種類と、言語ファイルの文の対応。
 * 画面は種類から言語キーを作るので、片方だけを足すと文が出ない
 */
final class UpdateDiagnosisMessageTest extends TestCase
{
    private const PREFIX = 'update_diagnosis_reason_';

    /** CLI だけが通る種類（画面の文を持たない） */
    private const CLI_ONLY = ['not_newer', 'zip_not_found', 'backup_failed', 'innodb_unavailable'];

    private static function source(string $file): string
    {
        return (string) file_get_contents(__DIR__ . '/../../manager/' . $file);
    }

    /** new EvoUpgradeStop(…)・new EvoUpgradeFailure(…) の 2 番目の引数 */
    private static function exceptionReasons(string $source): array
    {
        $tokens = array_values(array_filter(token_get_all($source), static function ($token): bool {
            return !is_array($token) || $token[0] !== T_WHITESPACE;
        }));
        $reasons = [];
        foreach ($tokens as $i => $token) {
            if (!is_array($token) || $token[0] !== T_NEW || !in_array($tokens[$i + 1][1] ?? '', ['EvoUpgradeStop', 'EvoUpgradeFailure'], true)) {
                continue;
            }
            $depth = 0;
            $argument = 1;
            for ($j = $i + 2; isset($tokens[$j]); $j++) {
                $text = is_array($tokens[$j]) ? $tokens[$j][1] : $tokens[$j];
                if (in_array($text, ['(', '[', '{', '{$'], true)) {
                    $depth++;
                } elseif (in_array($text, [')', ']', '}'], true)) {
                    if (--$depth === 0) {
                        break;
                    }
                } elseif ($depth === 1 && $text === ',') {
                    $argument++;
                } elseif ($depth === 1 && $argument === 2 && $text[0] === "'") {
                    $reasons[] = trim($text, "'");
                }
            }
        }
        return $reasons;
    }

    private static function screenReasons(): array
    {
        $upgrade = self::source('includes/system_upgrade.class.inc.php');
        preg_match_all("/'kind' => '([a-z0-9_]+)'/", self::source('includes/upgrade_db_check.class.inc.php'), $kinds);
        preg_match_all("/'reason'\\]? (?:=>|=) '([a-z0-9_]+)'/", self::source('processors/diagnose_update.processor.php'), $screen);
        preg_match_all("/\\\$reason = (?:\\\$status \\? )?'([a-z_]+)'(?: : '([a-z_]+)')?/", $upgrade, $github);
        $reasons = array_merge(self::exceptionReasons($upgrade), $kinds[1], $screen[1], $github[1], array_filter($github[2]));
        $reasons = array_values(array_unique(array_diff($reasons, self::CLI_ONLY)));
        sort($reasons);
        return $reasons;
    }

    /** @dataProvider languageProvider */
    public function testEveryReasonHasMessages(string $language): void
    {
        $lang = include __DIR__ . "/../../manager/includes/lang/{$language}.php";
        $expected = [];
        foreach (self::screenReasons() as $reason) {
            $expected[] = self::PREFIX . $reason;
            $expected[] = self::PREFIX . $reason . '_next';
        }
        $actual = array_values(array_filter(array_keys($lang), static function ($key): bool {
            return strpos((string) $key, self::PREFIX) === 0;
        }));
        sort($expected);
        sort($actual);

        $this->assertContains(self::PREFIX . 'rate_limit', $expected);
        $this->assertSame($expected, $actual);
    }

    public static function languageProvider(): array
    {
        return [['ja'], ['en']];
    }
}
