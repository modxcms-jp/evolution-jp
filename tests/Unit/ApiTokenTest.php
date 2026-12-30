<?php

use PHPUnit\Framework\TestCase;

/** API トークンのヘッダーの選び方・照合・期限（EvoApiToken の DB に触れないメソッド） */
final class ApiTokenTest extends TestCase
{
    /** @dataProvider headers */
    public function testPicksTheTokenFromTheHeaders(string $apiToken, string $authorization, string $expected): void
    {
        $this->assertSame($expected, EvoApiToken::tokenFromHeaders($apiToken, $authorization));
    }

    public static function headers(): array
    {
        return [
            'X-Api-Token' => ['abc', '', 'abc'],
            'Bearer' => ['', 'Bearer abc', 'abc'],
            'Bearer の大文字小文字' => ['', 'bEARER abc', 'abc'],
            'Basic' => ['', 'Basic dXNlcjpwYXNz', ''],
            '値の無い Bearer' => ['', 'Bearer ', ''],
            '両方あれば X-Api-Token' => ['abc', 'Bearer def', 'abc'],
            '誤った X-Api-Token でも Authorization に移らない' => ['wrong', 'Bearer def', 'wrong'],
            'どちらも無い' => ['', '', ''],
        ];
    }

    /** @dataProvider rows */
    public function testAcceptsOnlyALiveRowWithTheSameValidator(int $expiresAt, string $validator, bool $expected): void
    {
        $row = ['expires_at' => (string) $expiresAt, 'validator_hash' => EvoCookieToken::hashValidator('secret')];
        $this->assertSame($expected, EvoApiToken::accepts($row, $validator, 1000));
    }

    public static function rows(): array
    {
        return [
            '期限の 1 秒前' => [1001, 'secret', true],
            '期限ちょうど' => [1000, 'secret', false],
            '期限の後' => [999, 'secret', false],
            '無期限' => [0, 'secret', true],
            'バリデーター違い' => [1001, 'other', false],
        ];
    }

    /** @dataProvider lifetimes */
    public function testCalculatesTheExpiry(int $days, int $expected): void
    {
        $this->assertSame($expected, EvoApiToken::expiresAt($days, 1000));
    }

    public static function lifetimes(): array
    {
        return [
            '30 日' => [30, 1000 + 30 * 86400],
            '90 日' => [90, 1000 + 90 * 86400],
            '1 年' => [365, 1000 + 365 * 86400],
            '無期限' => [0, 0],
        ];
    }

    public function testRejectsOtherLifetimes(): void
    {
        $this->expectException(InvalidArgumentException::class);
        EvoApiToken::expiresAt(7, 1000);
    }

    public function testNameMustHaveOneToHundredCharacters(): void
    {
        $this->assertTrue(EvoApiToken::isValidName('a'));
        $this->assertTrue(EvoApiToken::isValidName(str_repeat('あ', 100)));
        $this->assertFalse(EvoApiToken::isValidName(''));
        $this->assertFalse(EvoApiToken::isValidName('   '));
        $this->assertFalse(EvoApiToken::isValidName(str_repeat('あ', 101)));
    }
}
