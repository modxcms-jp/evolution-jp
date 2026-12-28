<?php

use PHPUnit\Framework\TestCase;

final class DataTableCardsTest extends TestCase
{
    private const ROW = ['checkbox' => 'x', 'id' => 5, 'name' => 'A', 'email' => 'a@example.com', 'delete' => 'y'];

    private function columns(): array
    {
        return [
            ['key' => 'checkbox', 'label' => '<input type="checkbox">', 'labelHtml' => true],
            ['key' => 'id', 'label' => 'ID', 'class' => 'is-shrink'],
            ['key' => 'name', 'label' => 'Name', 'cardTitle' => true],
            ['key' => 'email', 'label' => 'E"mail'],
            ['key' => 'delete', 'label' => 'Delete', 'cardLabel' => ''],
        ];
    }

    public function testCellsCarryLabelsForCards(): void
    {
        $html = (new DataTable($this->columns(), ['id' => 't']))->render([self::ROW]);
        $this->assertStringContainsString('<div class="data-table has-cards" data-table="t"><div class="table-scroll"><table class="grid">', $html);
        $this->assertStringContainsString(
            '<tr><td>x</td><td class="is-shrink" data-label="ID">5</td><td class="data-table-card-title">A</td>'
            . '<td data-label="E&quot;mail">a@example.com</td><td>y</td></tr>',
            $html
        );
        $this->assertStringEndsWith('</table></div></div>', $html);
    }

    public function testFirstWideColumnIsTheTitleByDefault(): void
    {
        $html = (new DataTable([
            ['key' => 'id', 'label' => 'ID', 'class' => 'is-shrink'],
            ['key' => 'name', 'label' => 'Name'],
        ]))->render([self::ROW]);
        $this->assertStringContainsString('<td class="is-shrink" data-label="ID">5</td><td class="data-table-card-title">A</td>', $html);
    }

    public function testCheckboxColumnIsNotTheDefaultTitle(): void
    {
        $html = (new DataTable([
            ['key' => 'checkbox', 'label' => '<input type="checkbox">', 'labelHtml' => true, 'class' => 'is-shrink'],
            ['key' => 'name', 'label' => 'Name'],
        ]))->render([self::ROW]);
        $this->assertStringContainsString('<td class="is-shrink">x</td><td class="data-table-card-title">A</td>', $html);
    }

    public function testCardsCanBeTurnedOff(): void
    {
        $html = (new DataTable($this->columns(), ['id' => 't', 'cards' => false]))->render([self::ROW]);
        $this->assertStringStartsWith('<div class="data-table" data-table="t"><table class="grid">', $html);
        $this->assertStringContainsString('<tr><td>x</td><td class="is-shrink">5</td><td>A</td><td>a@example.com</td><td>y</td></tr>', $html);
        $this->assertStringEndsWith('</table></div>', $html);
    }
}
