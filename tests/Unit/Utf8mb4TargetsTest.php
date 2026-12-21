<?php

use PHPUnit\Framework\TestCase;

/**
 * utf8mb4 への変換の対象の選び方（#2351）。
 * 文字セットがすでに utf8mb4 で照合順序だけが違う表（MySQL 8 の既定の utf8mb4_0900_ai_ci、utf8mb4_bin など）を
 * 対象に数えて、migrate とアップデーターが変換を選ばせていた
 */
final class Utf8mb4TargetsTest extends TestCase
{
    /**
     * @dataProvider tableProvider
     */
    public function testNonUtf8mb4Tables(?string $collation, ?string $charset, bool $expected): void
    {
        $rows = [['TABLE_NAME' => 'modx_site_content', 'TABLE_COLLATION' => $collation, 'CHARACTER_SET_NAME' => $charset]];
        $this->assertSame($expected ? ['modx_site_content'] : [], EvoMigrator::nonUtf8mb4Tables($rows));
    }

    public static function tableProvider(): array
    {
        return [
            'utf8mb4_general_ci' => ['utf8mb4_general_ci', 'utf8mb4', false],
            'MySQL 8 default' => ['utf8mb4_0900_ai_ci', 'utf8mb4', false],
            'binary collation' => ['utf8mb4_bin', 'utf8mb4', false],
            'MariaDB 11 default' => ['utf8mb4_uca1400_ai_ci', 'utf8mb4', false],
            'utf8mb3' => ['utf8mb3_general_ci', 'utf8mb3', true],
            'utf8 on MySQL 8.0.28' => ['utf8_general_ci', 'utf8mb3', true],
            'utf8 on MySQL 5.7' => ['utf8_general_ci', 'utf8', true],
            'latin1' => ['latin1_swedish_ci', 'latin1', true],
            'table that cannot be opened' => [null, null, false],
        ];
    }

    public function testKeepsOrderOfRows(): void
    {
        $rows = [
            ['TABLE_NAME' => 'modx_categories', 'TABLE_COLLATION' => 'utf8mb3_general_ci', 'CHARACTER_SET_NAME' => 'utf8mb3'],
            ['TABLE_NAME' => 'modx_site_content', 'TABLE_COLLATION' => 'utf8mb4_0900_ai_ci', 'CHARACTER_SET_NAME' => 'utf8mb4'],
            ['TABLE_NAME' => 'modx_system_settings', 'TABLE_COLLATION' => 'latin1_swedish_ci', 'CHARACTER_SET_NAME' => 'latin1'],
        ];
        $this->assertSame(['modx_categories', 'modx_system_settings'], EvoMigrator::nonUtf8mb4Tables($rows));
    }
}
