<?php

use PHPUnit\Framework\TestCase;

/**
 * アップデート待ちの判定のうち、DB の settings_version と本体のバージョンの比べ方（#2277）。
 * CLI の migrate だけで上げたサイト（settings_version が古いまま）を、アップデート待ちとして見分ける
 */
final class MigratorTest extends TestCase
{
    /**
     * @dataProvider versionProvider
     */
    public function testSettingsVersionDiffers(string $settingsVersion, string $codeVersion, bool $expected): void
    {
        $this->assertSame($expected, EvoMigrator::settingsVersionDiffers($settingsVersion, $codeVersion));
    }

    public static function versionProvider(): array
    {
        return [
            'older database' => ['1.3.0J', '1.4.0', true],
            'same' => ['1.4.0', '1.4.0', false],
            'J only in the database' => ['1.4.0J', '1.4.0', false],
            'J only in the files' => ['1.4.0', '1.4.0J', false],
            'tag name' => ['release-1.4.0', '1.4.0', false],
            'never saved after a fresh installation' => ['0', '1.4.0', false],
            'no row' => ['', '1.4.0', false],
            'newer database' => ['1.4.1', '1.4.0', true],
            'pre-release' => ['1.4.0rc2', '1.4.0', true],
        ];
    }

    public function testCodeVersionIsReadFromVersionFile(): void
    {
        include __DIR__ . '/../../manager/includes/version.inc.php';
        $this->assertSame($modx_version, EvoMigrator::codeVersion());
        $this->assertNotSame('', EvoMigrator::codeVersion());
    }
}
