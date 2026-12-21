<?php

use PHPUnit\Framework\TestCase;

require_once __DIR__ . '/../../manager/includes/install_log.class.inc.php';

/**
 * インストールのログ（EvoInstallLog）の 1 行の形
 */
final class InstallLogTest extends TestCase
{
    public function testEntryWithoutContext(): void
    {
        $this->assertSame(
            "[2026-12-22 10:00:00] Database setup started" . PHP_EOL,
            EvoInstallLog::entry('2026-12-22 10:00:00', 'Database setup started')
        );
    }

    public function testEntryWritesContextAsJson(): void
    {
        $this->assertSame(
            '[2026-12-22 10:00:00] Checked .htaccess {"result":"placed","base_url":"/","言語":"ja"}' . PHP_EOL,
            EvoInstallLog::entry('2026-12-22 10:00:00', 'Checked .htaccess', ['result' => 'placed', 'base_url' => '/', '言語' => 'ja'])
        );
    }

    public function testEntryFallsBackToVarExportWhenJsonFails(): void
    {
        $context = ['sql' => "\xB1\x31"];
        $this->assertSame(
            '[2026-12-22 10:00:00] Database installation failed ' . var_export($context, true) . PHP_EOL,
            EvoInstallLog::entry('2026-12-22 10:00:00', 'Database installation failed', $context)
        );
    }
}
