<?php

use PHPUnit\Framework\TestCase;

require_once __DIR__ . '/../../manager/includes/revostyle_switch.class.inc.php';

/**
 * アップデートで管理画面のテーマを RevoStyle から AuroraFlow に切り替えるかの判定（#2358）。
 * 1.3.3 以前から上げる、RevoStyle を使う（システム設定かユーザーごとの設定）サイトだけが対象。上げたあと（1.3.4 以降）は対象にしない
 */
final class RevoStyleSwitchTest extends TestCase
{
    /**
     * @dataProvider caseProvider
     */
    public function testApplies(string $settingsVersion, bool $usesFrom, bool $expected): void
    {
        $this->assertSame($expected, EvoRevoStyleSwitch::applies($settingsVersion, $usesFrom));
    }

    public static function caseProvider(): array
    {
        return [
            '1.3.3J で RevoStyle を使う' => ['1.3.3J', true, true],
            '1.3.0J で RevoStyle を使う' => ['1.3.0J', true, true],
            '1.2 系で RevoStyle を使う' => ['1.2.6J', true, true],
            'タグの名前の形' => ['release-1.3.3J', true, true],
            '1.3.3 の途中の版' => ['1.3.3rc1', true, true],
            '1.3.4 の途中の版' => ['1.3.4rc1', true, false],
            '1.3.4J に上げたあと' => ['1.3.4J', true, false],
            '1.4.0 に上げたあと' => ['1.4.0', true, false],
            'RevoStyle を使っていない' => ['1.3.3J', false, false],
            'settings_version が空（行が無い）' => ['', true, true],
            'settings_version が 0（未保存）' => ['0', true, true],
            '空でも RevoStyle を使っていない' => ['', false, false],
            '数字で始まらない settings_version' => ['unknown', true, false],
        ];
    }
}
