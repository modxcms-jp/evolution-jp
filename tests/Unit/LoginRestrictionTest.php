<?php

use PHPUnit\Framework\TestCase;

/**
 * 管理画面へのログインの IP・曜日の制限（フォームのログインとトークンのログインが共通で使う確かめ）
 */
final class LoginRestrictionTest extends TestCase
{
    public function testNoRestrictionPasses(): void
    {
        $this->assertNull(managerLoginRestriction('', '', '127.0.0.1', 3));
    }

    public function testIpInListPasses(): void
    {
        $this->assertNull(managerLoginRestriction('10.0.0.1, 127.0.0.1', '', '127.0.0.1', 3));
    }

    public function testIpNotInListIsDenied(): void
    {
        $this->assertSame('ip_denied', managerLoginRestriction('10.0.0.1', '', '127.0.0.1', 3));
    }

    public function testDayInListPasses(): void
    {
        $this->assertNull(managerLoginRestriction('', '2,3,4', '127.0.0.1', 3));
    }

    public function testDayNotInListIsDenied(): void
    {
        $this->assertSame('day_denied', managerLoginRestriction('', '2,4', '127.0.0.1', 3));
    }

    public function testIpIsCheckedBeforeDay(): void
    {
        $this->assertSame('ip_denied', managerLoginRestriction('10.0.0.1', '2', '127.0.0.1', 3));
    }
}
