<?php

use PHPUnit\Framework\TestCase;

/**
 * システムアップデート（#2532）の理由の種類と、言語ファイルの文の対応。
 * 画面は種類から言語キーを作るので、片方だけを足すと文が出ない
 */
final class SystemUpdateMessageTest extends TestCase
{
    private const PREFIX = 'system_update_reason_';

    /** 画面の理由の種類（次にすることで分ける）。download・unexpected・rolled_back は、窓口が段で決める */
    private const REASONS = ['setting', 'busy', 'download', 'php_version', 'disk_space', 'permission', 'link', 'unsupported', 'unexpected', 'rolled_back'];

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

    /** @dataProvider languageProvider */
    public function testEveryReasonHasMessages(string $language): void
    {
        $lang = include __DIR__ . "/../../manager/includes/lang/{$language}/system_update.php";
        $expected = [];
        foreach (self::REASONS as $reason) {
            $expected[] = self::PREFIX . $reason;
            $expected[] = self::PREFIX . $reason . '_next';
        }
        $actual = array_values(array_filter(array_keys($lang), static function ($key): bool {
            return strpos((string) $key, self::PREFIX) === 0;
        }));
        sort($expected);
        sort($actual);

        $this->assertSame($expected, $actual);
    }

    public function testExceptionsUseOnlyTheScreenReasons(): void
    {
        $reasons = self::exceptionReasons(self::source('includes/system_upgrade.class.inc.php'));

        $this->assertContains('permission', $reasons);
        $this->assertSame([], array_values(array_diff($reasons, self::REASONS)));
    }

    /** @dataProvider languageProvider */
    public function testEveryNeedHasAMessage(string $language): void
    {
        $lang = include __DIR__ . "/../../manager/includes/lang/{$language}/system_update.php";
        preg_match_all("/'need' => '([a-z_]+)'/", self::source('includes/system_upgrade.class.inc.php'), $needs);

        $this->assertContains('owner', $needs[1]);
        foreach ($needs[1] as $need) {
            $this->assertArrayHasKey("system_update_need_{$need}", $lang);
        }
    }

    /**
     * 手で戻す手順の {…} は、窓口が値を入れる。片方だけを変えると、値の無い手順がサイトに残る
     *
     * @dataProvider languageProvider
     */
    public function testRecoveryPlaceholdersAreFilled(string $language): void
    {
        preg_match_all('/\{[^}\s]+\}/u', self::source("includes/lang/{$language}/update_recovery.txt"), $used);
        preg_match_all("/'(\{[^}\s]+\})' =>/u", self::source('processors/system_update.processor.php'), $filled);
        $used = array_values(array_unique($used[0]));
        sort($used);
        sort($filled[1]);

        $this->assertNotSame([], $used);
        $this->assertSame($used, $filled[1]);
    }

    public static function languageProvider(): array
    {
        return [['ja'], ['en']];
    }
}
