<?php

use PHPUnit\Framework\TestCase;

/**
 * 「元に戻す」の控え（リソースとエレメントで共通）。番号は 1 回だけ使え、入れ物ごとに分かれる
 */
final class UndoStoreTest extends TestCase
{
    private $session;

    protected function setUp(): void
    {
        $this->session = $_SESSION ?? null;
        $_SESSION = [];
    }

    protected function tearDown(): void
    {
        if ($this->session === null) {
            unset($_SESSION);
        } else {
            $_SESSION = $this->session;
        }
    }

    public function testEntryIsTakenOnce(): void
    {
        $token = EvoUndoStore::remember('A', [3, 4]);
        $this->assertMatchesRegularExpression('/\A[0-9a-f]{32}\z/', $token);
        $this->assertSame([3, 4], EvoUndoStore::take('A', $token));
        $this->assertNull(EvoUndoStore::take('A', $token));
    }

    public function testEachKeyHasItsOwnEntries(): void
    {
        $token = EvoUndoStore::remember('A', [1]);
        $this->assertNull(EvoUndoStore::take('B', $token));
        $this->assertNull(EvoUndoStore::take('A', ''));
        for ($i = 0; $i < 12; $i++) {
            EvoUndoStore::remember('B', [$i]);
        }
        $this->assertCount(10, $_SESSION['B']);
        $this->assertSame([1], EvoUndoStore::take('A', $token));
    }

    public function testPutBackEntryCanBeTakenAgain(): void
    {
        $token = EvoUndoStore::remember('A', [1]);
        $entry = EvoUndoStore::take('A', $token);
        EvoUndoStore::putBack('A', $token, $entry);
        $this->assertSame([1], EvoUndoStore::take('A', $token));
    }
}
