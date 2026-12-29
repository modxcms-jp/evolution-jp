<?php

use PHPUnit\Framework\TestCase;

require_once __DIR__ . '/../../manager/includes/initialize.functions.inc.php';
require_once __DIR__ . '/../../manager/includes/input_validator.class.inc.php';

/** フォームの値の決まり（EvoInputRule・EvoInputValidator）。#1151 */
final class InputRuleTest extends TestCase
{
    private $savedModx;

    protected function setUp(): void
    {
        $this->savedModx = $GLOBALS['modx'] ?? null;
        $GLOBALS['modx'] = new class {
            public function getLexicon($langname = null, $group = '')
            {
                return require __DIR__ . "/../../manager/includes/lang/ja/{$group}.php";
            }
        };
    }

    protected function tearDown(): void
    {
        $GLOBALS['modx'] = $this->savedModx;
    }

    /** @dataProvider acceptedValues */
    public function testAccepts(array $rule, string $value): void
    {
        $this->assertNull(EvoInputRule::problem($rule, $value));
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
            'MB の数' => [['type' => 'megabytes'], '32.5'],
            '単位つきの MB' => [['type' => 'megabytes'], '32mb'],
            'スキームのない URL' => [['type' => 'site_url'], 'example.com'],
        ];
    }

    /** @dataProvider rejectedValues */
    public function testRejects(array $rule, string $value, string $langKey, array $args): void
    {
        $this->assertSame([$langKey, $args], EvoInputRule::problem($rule, $value));
    }

    public static function rejectedValues(): array
    {
        $days = ['type' => 'int', 'min' => 0];
        $port = ['type' => 'int', 'min' => 1, 'max' => 65535];
        return [
            '単位つき' => [$days, '30日', 'int_min', [0]],
            '全角' => [$days, '３０', 'int_min', [0]],
            '小数' => [$days, '1.5', 'int_min', [0]],
            '下限より小さい' => [$days, '-1', 'int_min', [0]],
            '上限より大きい' => [$port, '65536', 'int_range', [1, 65535]],
            '必須の空' => [['type' => 'int', 'min' => 1, 'required' => true], '', 'int_min', [1]],
            '8 進数でない' => [['type' => 'permission'], '0888', 'permission', []],
            '2 つのメールアドレス' => [['type' => 'email'], 'a@example.com,b@example.com', 'email', []],
            '名前つきのメールアドレス' => [['type' => 'email'], 'Info <a@example.com>', 'email', []],
            '読めない容量' => [['type' => 'megabytes'], '大きめ', 'megabytes', []],
            '空白を含む URL' => [['type' => 'site_url'], 'https://exa mple.com/', 'site_url', []],
        ];
    }

    public function testReturnsMessagesByFieldName(): void
    {
        $fields = [
            'days' => ['label' => '日数', 'rule' => ['type' => 'int', 'min' => 0]],
            'mail' => ['label' => 'メール', 'rule' => ['type' => 'email']],
            'absent' => ['label' => '届かない欄', 'rule' => ['type' => 'email', 'required' => true]],
        ];
        $values = ['days' => '30日', 'mail' => 'a@example.com', 'other' => 'x'];
        $this->assertSame(['days' => '「日数」には、0 以上の整数を半角数字で入力してください'], EvoInputValidator::check($fields, $values));
        $this->assertSame([], EvoInputValidator::check($fields, ['days' => ['30日']]));
    }

    public function testSkipsUnchangedValues(): void
    {
        $fields = ['days' => ['label' => '日数', 'rule' => ['type' => 'int', 'min' => 0]]];
        $this->assertSame([], EvoInputValidator::check($fields, ['days' => '30日 '], ['days' => '30日']));
        $this->assertSame(['days'], array_keys(EvoInputValidator::check($fields, ['days' => '40日'], ['days' => '30日'])));
    }

    public function testRejectsUnknownType(): void
    {
        $this->expectException(InvalidArgumentException::class);
        EvoInputRule::problem(['type' => 'none'], '1');
    }
}
