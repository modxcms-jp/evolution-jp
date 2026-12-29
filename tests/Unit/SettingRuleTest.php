<?php

use PHPUnit\Framework\TestCase;

require_once __DIR__ . '/../../manager/includes/initialize.functions.inc.php';
require_once __DIR__ . '/../../manager/includes/setting_rule.class.inc.php';

/** システム設定の値の決まり（EvoSettingRule）。#1151 */
final class SettingRuleTest extends TestCase
{
    /** @dataProvider acceptedValues */
    public function testAccepts(array $rule, string $value): void
    {
        $this->assertNull(EvoSettingRule::problem($rule, $value));
    }

    public static function acceptedValues(): array
    {
        $days = ['type' => 'int', 'min' => 0];
        return [
            '0' => [$days, '0'],
            '空' => [$days, ''],
            '前後の空白' => [$days, ' 30 '],
            '0 から始まる数' => [$days, '030'],
            '負の数' => [['type' => 'int', 'min' => -200, 'max' => 200], '-10'],
            '上限' => [['type' => 'int', 'min' => 1, 'max' => 65535], '65535'],
            '3 桁のパーミッション' => [['type' => 'permission'], '644'],
            '4 桁のパーミッション' => [['type' => 'permission'], '0755'],
            'メールアドレス' => [['type' => 'email'], 'info@example.com'],
            '点が続くメールアドレス' => [['type' => 'email'], 'a..b.@example.ne.jp'],
            'URL' => [['type' => 'site_url'], 'https://example.com/'],
            'スキームのない URL' => [['type' => 'site_url'], 'example.com'],
        ];
    }

    /** @dataProvider rejectedValues */
    public function testRejects(array $rule, string $value, string $langKey, array $args): void
    {
        $this->assertSame([$langKey, $args], EvoSettingRule::problem($rule, $value));
    }

    public static function rejectedValues(): array
    {
        $days = ['type' => 'int', 'min' => 0];
        $port = ['type' => 'int', 'min' => 1, 'max' => 65535];
        return [
            '単位つき' => [$days, '30日', 'settings_rule_int_min', [0]],
            '全角' => [$days, '３０', 'settings_rule_int_min', [0]],
            '小数' => [$days, '1.5', 'settings_rule_int_min', [0]],
            '下限より小さい' => [$days, '-1', 'settings_rule_int_min', [0]],
            '上限より大きい' => [$port, '65536', 'settings_rule_int_range', [1, 65535]],
            '必須の空' => [['type' => 'int', 'min' => 1, 'required' => true], '', 'settings_rule_int_min', [1]],
            '8 進数でない' => [['type' => 'permission'], '0888', 'settings_rule_permission', []],
            '2 つのメールアドレス' => [['type' => 'email'], 'a@example.com,b@example.com', 'settings_rule_email', []],
            '名前つきのメールアドレス' => [['type' => 'email'], 'Info <a@example.com>', 'settings_rule_email', []],
            '空白を含む URL' => [['type' => 'site_url'], 'https://exa mple.com/', 'settings_rule_site_url', []],
        ];
    }

    public function testRejectsUnknownType(): void
    {
        $this->expectException(InvalidArgumentException::class);
        EvoSettingRule::problem(['type' => 'none'], '1');
    }
}
