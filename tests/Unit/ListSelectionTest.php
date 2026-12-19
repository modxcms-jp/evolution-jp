<?php

use PHPUnit\Framework\TestCase;

final class ListSelectionTest extends TestCase
{
    private $post;

    protected function setUp(): void
    {
        $this->post = $_POST;
        $_POST = [];
    }

    protected function tearDown(): void
    {
        $_POST = $this->post;
    }

    public function testMissingOrEmptyIsEmpty(): void
    {
        $this->assertSame([], EvoListSelection::postedIds('batch[]'));
        $_POST = ['batch' => []];
        $this->assertSame([], EvoListSelection::postedIds('batch[]'));
    }

    public function testNotArrayIsEmpty(): void
    {
        $_POST = ['batch' => '1'];
        $this->assertSame([], EvoListSelection::postedIds('batch[]'));
    }

    public function testValidIdsKeepOrderAndDropDuplicates(): void
    {
        $_POST = ['batch' => ['3', '1', '3', '2', '1']];
        $this->assertSame([3, 1, 2], EvoListSelection::postedIds('batch[]'));
    }

    public function testAnyUnreadableValueDiscardsEverything(): void
    {
        foreach (['0', 'abc', '', '-1', '1.5', ['1']] as $bad) {
            $_POST = ['batch' => ['1', $bad, '2']];
            $this->assertSame([], EvoListSelection::postedIds('batch[]'), json_encode($bad));
        }
    }

    public function testNameWithoutBracketsIsTheKey(): void
    {
        $_POST = ['ids' => ['5']];
        $this->assertSame([5], EvoListSelection::postedIds('ids'));
    }
}
