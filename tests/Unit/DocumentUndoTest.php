<?php

use PHPUnit\Framework\TestCase;

/**
 * リソースの移動・削除の「元に戻す」の控え（#2289）。
 * 戻す対象はセッションの控えから読み、番号は 1 回だけ使える
 */
final class DocumentUndoTest extends TestCase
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

    public function testRememberedMoveIsTakenOnce(): void
    {
        $token = EvoDocumentUndo::rememberMove([5 => ['parent' => '2', 'menuindex' => '3', 'editedby' => '7']], 8);
        $this->assertMatchesRegularExpression('/\A[0-9a-f]{32}\z/', $token);
        $this->assertSame(
            ['kind' => 'move', 'docs' => [5 => ['parent' => 2, 'menuindex' => 3, 'editedby' => 7]], 'to' => 8],
            EvoDocumentUndo::take($token)
        );
        $this->assertNull(EvoDocumentUndo::take($token));
    }

    public function testPlacedMoveKeepsTheNumbersOfShiftedSiblings(): void
    {
        $shift = [2 => [6 => 0, 7 => 0], 1 => [8 => 2]];
        $token = EvoDocumentUndo::rememberMove(
            [5 => ['parent' => 2, 'menuindex' => 3, 'editedby' => 7]],
            8,
            ['error' => '', 'changed' => true, 'menuindex' => 1, 'shift' => $shift]
        );
        $this->assertSame(
            [
                'kind' => 'move',
                'docs' => [5 => ['parent' => 2, 'menuindex' => 3, 'editedby' => 7]],
                'to' => 8,
                'menuindex' => 1,
                'shift' => $shift,
            ],
            EvoDocumentUndo::take($token)
        );
    }

    public function testPutBackEntryCanBeTakenAgain(): void
    {
        $older = EvoDocumentUndo::rememberMove([5 => ['parent' => 2, 'menuindex' => 3, 'editedby' => 1]], 8);
        $newer = EvoDocumentUndo::rememberMove([6 => ['parent' => 2, 'menuindex' => 4, 'editedby' => 1]], 8);
        $entry = EvoDocumentUndo::take($older);
        EvoDocumentUndo::putBack($older, $entry);
        $this->assertSame([6], array_keys(EvoDocumentUndo::take($newer)['docs']));
        $this->assertSame($entry, EvoDocumentUndo::take($older));
        $this->assertNull(EvoDocumentUndo::take($older));
    }

    public function testUnknownOrEmptyTokenIsNull(): void
    {
        EvoDocumentUndo::rememberMove([5 => ['parent' => 2, 'menuindex' => 3, 'editedby' => 1]], 8);
        $this->assertNull(EvoDocumentUndo::take(''));
        $this->assertNull(EvoDocumentUndo::take(str_repeat('0', 32)));
        $this->assertCount(1, $_SESSION['DocumentUndo']);
    }

    public function testTokensDifferAndEachKeepsItsOwnEntry(): void
    {
        $first = EvoDocumentUndo::rememberMove([5 => ['parent' => 2, 'menuindex' => 3, 'editedby' => 1]], 8);
        $second = EvoDocumentUndo::rememberMove([6 => ['parent' => 0, 'menuindex' => 1, 'editedby' => 1]], 9);
        $this->assertNotSame($first, $second);
        $this->assertSame(9, EvoDocumentUndo::take($second)['to']);
        $this->assertSame(8, EvoDocumentUndo::take($first)['to']);
    }

    public function testOnlyTheNewestTenAreKept(): void
    {
        $tokens = [];
        for ($i = 1; $i <= 12; $i++) {
            $tokens[] = EvoDocumentUndo::rememberMove([$i => ['parent' => 0, 'menuindex' => 0, 'editedby' => 1]], 100);
        }
        $this->assertCount(10, $_SESSION['DocumentUndo']);
        $this->assertNull(EvoDocumentUndo::take($tokens[0]));
        $this->assertNull(EvoDocumentUndo::take($tokens[1]));
        $this->assertSame([3], array_keys(EvoDocumentUndo::take($tokens[2])['docs']));
        $this->assertSame([12], array_keys(EvoDocumentUndo::take($tokens[11])['docs']));
    }
}
