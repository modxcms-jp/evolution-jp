<?php

use PHPUnit\Framework\TestCase;

/**
 * utf8mb4 への変換の見立て（#2351）。
 * 文字セットがすでに utf8mb4 で照合順序だけが違う表（MySQL 8 の既定の utf8mb4_0900_ai_ci、utf8mb4_bin など）を
 * 対象に数えて、migrate とアップデーターが変換を選ばせていた。
 * 変換するときは、照合順序が混ざらないよう、utf8mb4 の表の照合順序もそろえる
 */
final class Utf8mb4TargetsTest extends TestCase
{
    private static function row(string $name, ?string $collation, ?string $charset): array
    {
        return ['TABLE_NAME' => $name, 'TABLE_COLLATION' => $collation, 'CHARACTER_SET_NAME' => $charset];
    }

    /**
     * @dataProvider tableProvider
     */
    public function testConvertTargets(?string $collation, ?string $charset, bool $expected): void
    {
        $plan = EvoMigrator::utf8mb4Plan([self::row('modx_site_content', $collation, $charset)]);
        $this->assertSame($expected ? ['modx_site_content'] : [], $plan['convert']);
        $this->assertSame([], $plan['align']);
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
            'charset cannot be determined' => ['unknown_ci', null, true],
            'table that cannot be opened' => [null, null, false],
        ];
    }

    public function testMixedSiteAlignsUtf8mb4TablesWhenConverting(): void
    {
        $plan = EvoMigrator::utf8mb4Plan([
            self::row('modx_categories', 'utf8mb3_general_ci', 'utf8mb3'),
            self::row('modx_site_content', 'utf8mb4_0900_ai_ci', 'utf8mb4'),
            self::row('modx_site_templates', 'utf8mb4_general_ci', 'utf8mb4'),
            self::row('modx_system_settings', 'latin1_swedish_ci', 'latin1'),
            self::row('modx_user_settings', 'utf8mb4_unicode_ci', 'utf8mb4'),
            self::row('modx_web_users', null, null),
        ]);
        $this->assertSame(['modx_categories', 'modx_system_settings'], $plan['convert']);
        $this->assertSame(['modx_site_content', 'modx_user_settings'], $plan['align']);
    }

    public function testCollationOnlySiteChangesNothing(): void
    {
        $plan = EvoMigrator::utf8mb4Plan([
            self::row('modx_site_content', 'utf8mb4_0900_ai_ci', 'utf8mb4'),
            self::row('modx_user_settings', 'utf8mb4_bin', 'utf8mb4'),
        ]);
        $this->assertSame(['convert' => [], 'align' => []], $plan);
    }
}
