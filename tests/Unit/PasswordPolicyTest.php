<?php

use PHPUnit\Framework\TestCase;

/**
 * パスワードの決まり。#1433（bcrypt に移す）・#1436（長さを 72 バイトにそろえる）・#1445（バイト数と文字数）
 */
final class PasswordPolicyTest extends TestCase
{
    /** 繰り返しでも連番でもない、n バイトの半角の文字列 */
    private function ascii(int $bytes): string
    {
        return substr(str_repeat('aZ3!kQ9xLm', 8), 0, $bytes);
    }

    public function testShortPasswordIsRejectedByCharacterCount(): void
    {
        $this->assertSame('too_short', EvoPasswordPolicy::check($this->ascii(EvoPasswordPolicy::MIN_LENGTH - 1)));
        $this->assertSame('', EvoPasswordPolicy::check($this->ascii(EvoPasswordPolicy::MIN_LENGTH)));
    }

    public function testMultibyteLengthIsCountedInCharactersNotBytes(): void
    {
        // 全角 2 文字 = 6 バイトでも、下限を満たさない（#1445）
        $this->assertSame('too_short', EvoPasswordPolicy::check('あい'));
        $this->assertSame('too_short', EvoPasswordPolicy::check('あいうえおかき'));
        $this->assertSame('', EvoPasswordPolicy::check('あいうえおかきく'));
        $this->assertSame(8, EvoPasswordPolicy::length('あいうえおかきく'));
    }

    public function testUpperBoundIs72Bytes(): void
    {
        $this->assertSame('', EvoPasswordPolicy::check($this->ascii(72)));
        $this->assertSame('too_long', EvoPasswordPolicy::check($this->ascii(73)));
    }

    public function testUpperBoundIsCountedInBytesForMultibyte(): void
    {
        $kana = 'あいうえおかきくけこさしすせそたちつてとなにぬねのはひふへほまみむめもやゆよ';
        $this->assertSame('', EvoPasswordPolicy::check(mb_substr($kana, 0, 24)));
        $this->assertSame('too_long', EvoPasswordPolicy::check(mb_substr($kana, 0, 25)));
    }

    public function testInvalidUtf8AndControlCharactersAreInvalid(): void
    {
        $this->assertSame(-1, EvoPasswordPolicy::length("abc\xFFdef"));
        $this->assertSame('invalid', EvoPasswordPolicy::check("aZ3!kQ9x\xFF"));
        $this->assertSame('invalid', EvoPasswordPolicy::check("aZ3!kQ9x\n"));
        $this->assertSame('invalid', EvoPasswordPolicy::check("aZ3!kQ9x\x00"));
        $this->assertSame('invalid', EvoPasswordPolicy::check("aZ3!kQ9x\u{0085}"));
    }

    public function testValueSameAsContextIsRejectedCaseInsensitively(): void
    {
        $this->assertSame('context', EvoPasswordPolicy::check('Administrator', ['administrator']));
        $this->assertSame('context', EvoPasswordPolicy::check('taro.yamada', ['Taro.Yamada@example.com']));
        $this->assertSame('', EvoPasswordPolicy::check('Administrator-9x', ['administrator']));
        $this->assertSame('', EvoPasswordPolicy::check('aZ3!kQ9x', ['', null, 12]));
    }

    /**
     * @dataProvider simplePatterns
     */
    public function testSimplePatternsAreRejected(string $value): void
    {
        $this->assertSame('common', EvoPasswordPolicy::check($value));
    }

    public static function simplePatterns(): array
    {
        return [
            'same char' => ['aaaaaaaa'],
            'repeated unit' => ['abcabcabcabc'],
            'repeated digits' => ['12121212'],
            'ascending digits' => ['12345678'],
            'descending digits' => ['98765432'],
            'digits wrap 9 to 0' => ['78901234'],
            'ascending letters' => ['abcdefgh'],
            'uppercase is compared in lowercase' => ['ABCDEFGH'],
        ];
    }

    public function testHashRoundTrip(): void
    {
        $hash = EvoPasswordPolicy::hash('correct horse battery');
        $this->assertSame(0, strpos($hash, '$2y$'));
        $this->assertSame([true, false], EvoPasswordPolicy::verify('correct horse battery', $hash));
        $this->assertSame([false, false], EvoPasswordPolicy::verify('wrong horse battery', $hash));
    }

    public function testHashRefusesToTruncate(): void
    {
        $this->assertTrue(EvoPasswordPolicy::fitsHash($this->ascii(72)));
        $this->assertFalse(EvoPasswordPolicy::fitsHash($this->ascii(73)));
        $this->expectException(InvalidArgumentException::class);
        EvoPasswordPolicy::hash($this->ascii(73));
    }

    public function testBcryptHashIsNotVerifiedAgainstTrailingExtraBytes(): void
    {
        // bcrypt は 72 バイトより後ろを見ない。保存した値に何を足しても通ってしまうのを防ぐ（#1436）
        $password = $this->ascii(72);
        $hash = password_hash($password, PASSWORD_BCRYPT);
        $this->assertSame([true, false], EvoPasswordPolicy::verify($password, $hash));
        $this->assertSame([false, false], EvoPasswordPolicy::verify($password . 'extra', $hash));
    }

    public function testWeakCostRequestsRehash(): void
    {
        $hash = password_hash('correct horse battery', PASSWORD_BCRYPT, ['cost' => 4]);
        $this->assertSame([true, true], EvoPasswordPolicy::verify('correct horse battery', $hash));
    }

    public function testValueIsHashedWithoutNormalization(): void
    {
        // trim や正規化をしない: 前後の空白も別の値として扱う
        $hash = EvoPasswordPolicy::hash(' correct horse ');
        $this->assertTrue(EvoPasswordPolicy::verify(' correct horse ', $hash)[0]);
        $this->assertFalse(EvoPasswordPolicy::verify('correct horse', $hash)[0]);
    }

    public function testClientConfigMatchesConstants(): void
    {
        $config = EvoPasswordPolicy::clientConfig();
        $this->assertSame(EvoPasswordPolicy::MIN_LENGTH, $config['minLength']);
        $this->assertSame(EvoPasswordPolicy::MAX_BYTES, $config['maxBytes']);
        $this->assertSame(72, $config['maxBytes']);
        $this->assertSame(EvoPasswordPolicy::SYMBOLS, $config['symbols']);
        $this->assertSame(32, strlen($config['symbols']));
    }

    public function testPasswordFieldsAreNotKeptInTheSession(): void
    {
        $this->assertContains('userpassword', EvoPasswordPolicy::FORM_FIELDS);
        $this->assertContains('confirmpassword', EvoPasswordPolicy::FORM_FIELDS);
    }
}
