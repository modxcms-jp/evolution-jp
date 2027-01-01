<?php

use PHPUnit\Framework\TestCase;

final class ManagerActionsTest extends TestCase
{
    private const MANAGER = __DIR__ . '/../../manager/';

    /** @return array<int, array> file のある番号の定義 */
    private static function withFile(): array
    {
        $found = [];
        foreach (range(0, 1100) as $number) {
            $definition = EvoManagerActions::definition($number);
            if (isset($definition['file'])) {
                $found[$number] = $definition;
            }
        }
        return $found;
    }

    public function testEveryFileExists(): void
    {
        $this->assertNotEmpty(self::withFile());
        foreach (self::withFile() as $number => $definition) {
            $this->assertFileExists(self::MANAGER . $definition['file'], "a={$number}");
        }
    }

    public function testNumbersHandledByTheSwitchHaveNoFile(): void
    {
        $source = file_get_contents(self::MANAGER . 'index.php');
        preg_match_all('/^ +case (\d+):/m', $source, $matches);
        $this->assertNotEmpty($matches[1]);
        foreach ($matches[1] as $number) {
            $definition = EvoManagerActions::definition($number);
            $this->assertNotSame([], $definition, "a={$number}");
            $this->assertArrayNotHasKey('file', $definition, "a={$number}");
        }
    }

    public function testUnknownNumbersHaveNoDefinition(): void
    {
        foreach (['', 0, 95, 'abc', '4x', 100000] as $number) {
            $this->assertSame([], EvoManagerActions::definition($number));
        }
        $this->assertSame(EvoManagerActions::definition(4), EvoManagerActions::definition('4'));
    }

    public function testNamesKeepTheNumbersOfPastLogs(): void
    {
        $names = EvoManagerActions::names();
        $this->assertSame('Editing resource', $names[27]);
        $this->assertSame('Importing resources from HTML', $names[95]);
    }
}
