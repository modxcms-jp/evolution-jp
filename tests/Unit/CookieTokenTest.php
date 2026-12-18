<?php

use PHPUnit\Framework\TestCase;

/**
 * ログインを保つトークンの値と判定（DB・cookie に触れない部分）。#1893
 */
final class CookieTokenTest extends TestCase
{
    private function row(array $override = []): array
    {
        return array_merge([
            'validator_hash' => EvoCookieToken::hashValidator('current'),
            'prev_validator_hash' => '',
            'rotated_at' => 0,
            'expires_at' => 2000,
        ], $override);
    }

    public function testGenerateHasExpectedLengthAndHex(): void
    {
        $token = EvoCookieToken::generate();
        $this->assertMatchesRegularExpression('/^[0-9a-f]{24}$/', $token['selector']);
        $this->assertMatchesRegularExpression('/^[0-9a-f]{64}$/', $token['validator']);
        $again = EvoCookieToken::generate();
        $this->assertNotSame($token['selector'], $again['selector']);
        $this->assertNotSame($token['validator'], $again['validator']);
    }

    public function testParseAcceptsOnlyTheExactShape(): void
    {
        $s = str_repeat('a', 24);
        $v = str_repeat('b', 64);
        $this->assertSame(['selector' => $s, 'validator' => $v], EvoCookieToken::parse($s . '.' . $v));
        $this->assertNull(EvoCookieToken::parse(''));
        $this->assertNull(EvoCookieToken::parse(null));
        $this->assertNull(EvoCookieToken::parse([$s . '.' . $v]));
        $this->assertNull(EvoCookieToken::parse($s . $v));
        $this->assertNull(EvoCookieToken::parse(strtoupper($s) . '.' . $v));
        $this->assertNull(EvoCookieToken::parse($s . '.' . substr($v, 1)));
        $this->assertNull(EvoCookieToken::parse(substr($s, 1) . '.' . $v));
        $this->assertNull(EvoCookieToken::parse($s . '.' . $v . "\n"));
    }

    public function testCookieValueRoundTripsThroughParse(): void
    {
        $token = EvoCookieToken::generate();
        $value = EvoCookieToken::cookieValue($token['selector'], $token['validator']);
        $this->assertSame($token, EvoCookieToken::parse($value));
        $this->assertSame($value, urldecode(rawurlencode($value)));
    }

    public function testHashValidatorIsSha256OfTheValue(): void
    {
        $validator = EvoCookieToken::generate()['validator'];
        $hash = EvoCookieToken::hashValidator($validator);
        $this->assertSame(64, strlen($hash));
        $this->assertNotSame($validator, $hash);
        $this->assertSame(hash('sha256', $validator), $hash);
    }

    public function testJudgeCurrent(): void
    {
        $this->assertSame('current', EvoCookieToken::judge($this->row(), 'current', 1000));
    }

    public function testJudgeExpiredAtTheExactLimit(): void
    {
        $this->assertSame('current', EvoCookieToken::judge($this->row(), 'current', 1999));
        $this->assertSame('expired', EvoCookieToken::judge($this->row(), 'current', 2000));
        $this->assertSame('expired', EvoCookieToken::judge($this->row(), 'wrong', 2001));
    }

    public function testJudgeMismatch(): void
    {
        $this->assertSame('mismatch', EvoCookieToken::judge($this->row(), 'wrong', 1000));
    }

    public function testJudgePreviousWithinGrace(): void
    {
        $row = $this->row([
            'prev_validator_hash' => EvoCookieToken::hashValidator('old'),
            'rotated_at' => 1000,
        ]);
        $this->assertSame('previous', EvoCookieToken::judge($row, 'old', 1000));
        $this->assertSame('previous', EvoCookieToken::judge($row, 'old', 1000 + EvoCookieToken::GRACE_SECONDS));
        $this->assertSame('mismatch', EvoCookieToken::judge($row, 'old', 1000 + EvoCookieToken::GRACE_SECONDS + 1));
        $this->assertSame('current', EvoCookieToken::judge($row, 'current', 1000));
    }

    public function testJudgeDoesNotMatchEmptyPreviousHash(): void
    {
        $this->assertSame('mismatch', EvoCookieToken::judge($this->row(), '', 1000));
        $row = $this->row(['prev_validator_hash' => '']);
        $this->assertSame('mismatch', EvoCookieToken::judge($row, 'old', 1000));
    }

    public function testCookieOptionsAlwaysSecure(): void
    {
        $options = EvoCookieToken::cookieOptions(12345, '/manager/');
        $this->assertSame(
            [
                'expires' => 12345,
                'path' => '/manager/',
                'secure' => true,
                'httponly' => true,
                'samesite' => 'Lax',
            ],
            $options
        );
        $this->assertTrue(EvoCookieToken::cookieOptions(0, '/')['secure']);
    }
}
