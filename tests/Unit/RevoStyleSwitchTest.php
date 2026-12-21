<?php

use PHPUnit\Framework\TestCase;

require_once __DIR__ . '/../../manager/includes/revostyle_switch.class.inc.php';

/**
 * アップデートで管理画面のテーマを RevoStyle から AuroraFlow に切り替えるかの判定（#2358）。
 * 1.3.3 以前から上げる RevoStyle のサイトだけが対象。上げたあと（1.3.4 以降）と、版が分からないサイトは対象にしない
 */
final class RevoStyleSwitchTest extends TestCase
{
    /**
     * @dataProvider caseProvider
     */
    public function testApplies(string $settingsVersion, ?string $theme, bool $expected): void
    {
        $this->assertSame($expected, EvoRevoStyleSwitch::applies($settingsVersion, $theme));
    }

    public static function caseProvider(): array
    {
        return [
            '1.3.3J の RevoStyle' => ['1.3.3J', 'RevoStyle', true],
            '1.3.0J の RevoStyle' => ['1.3.0J', 'RevoStyle', true],
            '1.2 系の RevoStyle' => ['1.2.6J', 'RevoStyle', true],
            'タグの名前の形' => ['release-1.3.3J', 'RevoStyle', true],
            '1.3.3 の途中の版' => ['1.3.3rc1', 'RevoStyle', true],
            '1.3.4J に上げたあと' => ['1.3.4J', 'RevoStyle', false],
            '1.4.0 に上げたあと' => ['1.4.0', 'RevoStyle', false],
            'ほかのテーマ' => ['1.3.3J', 'RevoClassic', false],
            '大文字小文字の違うテーマ名' => ['1.3.3J', 'revostyle', false],
            'manager_theme の行が無い' => ['1.3.3J', null, false],
            'settings_version が空（行が無い）' => ['', 'RevoStyle', false],
            'settings_version が 0（未保存）' => ['0', 'RevoStyle', false],
            '数字で始まらない settings_version' => ['unknown', 'RevoStyle', false],
        ];
    }
}
