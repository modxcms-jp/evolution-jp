<?php

use PHPUnit\Framework\TestCase;

require_once __DIR__ . '/../../manager/includes/innodb_converter.class.inc.php';
require_once __DIR__ . '/../../manager/includes/cli/cli-helpers.php';

/**
 * InnoDB への変換の失敗の原因の見分け（#2352）。Web の変換の段と CLI の migrate --convert-innodb が、原因ごとに直し方を出す
 */
final class InnodbConverterTest extends TestCase
{
    /**
     * @dataProvider errorProvider
     */
    public function testClassifyError(int $errno, string $message, string $cause): void
    {
        $this->assertSame($cause, EvoInnodbConverter::classifyError($errno, $message));
    }

    public function testFailureHintTellsTheCommandToRunAgain(): void
    {
        $causes = [
            EvoInnodbConverter::CAUSE_DISK,
            EvoInnodbConverter::CAUSE_PRIVILEGE,
            EvoInnodbConverter::CAUSE_ROW_SIZE,
            EvoInnodbConverter::CAUSE_CRASHED,
            EvoInnodbConverter::CAUSE_OTHER,
        ];
        foreach ($causes as $cause) {
            $this->assertStringContainsString(
                'then run php evo.php migrate --skip-utf8mb4 --convert-innodb again.',
                cli_innodb_failure_hint($cause, cli_migrate_rerun(false, true)),
                $cause
            );
        }
        $this->assertStringContainsString('REPAIR TABLE', cli_innodb_failure_hint(EvoInnodbConverter::CAUSE_CRASHED, 'php evo.php migrate --convert-innodb'));
    }

    public static function errorProvider(): array
    {
        return [
            'disk: table is full' => [1114, "The table 'modx_manager_log' is full", EvoInnodbConverter::CAUSE_DISK],
            'disk: error 28 from storage engine' => [1030, 'Got error 28 "No space left on device" from storage engine', EvoInnodbConverter::CAUSE_DISK],
            'crashed: marked as crashed' => [145, "Table './evodb/modx_system_cache' is marked as crashed and should be repaired", EvoInnodbConverter::CAUSE_CRASHED],
            'crashed: error 126 from storage engine' => [1030, 'Got error 126 from storage engine', EvoInnodbConverter::CAUSE_CRASHED],
            'crashed: index file' => [1034, "Index for table 'modx_system_cache' is corrupt; try to repair it", EvoInnodbConverter::CAUSE_CRASHED],
            'privilege: alter denied' => [1142, "ALTER command denied to user 'evo'@'localhost' for table 'modx_site_content'", EvoInnodbConverter::CAUSE_PRIVILEGE],
            'row_size: row too large' => [1118, 'Row size too large (> 8126)', EvoInnodbConverter::CAUSE_ROW_SIZE],
            'row_size: key too long' => [1071, 'Specified key was too long; max key length is 767 bytes', EvoInnodbConverter::CAUSE_ROW_SIZE],
            'other: unknown error' => [1064, 'You have an error in your SQL syntax', EvoInnodbConverter::CAUSE_OTHER],
            'other: error 1030 with another number' => [1030, 'Got error 168 from storage engine', EvoInnodbConverter::CAUSE_OTHER],
        ];
    }
}
