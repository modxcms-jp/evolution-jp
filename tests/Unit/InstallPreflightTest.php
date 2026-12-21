<?php

use PHPUnit\Framework\TestCase;

require_once __DIR__ . '/../../manager/includes/install_preflight.class.inc.php';

/**
 * インストール前の確かめ（EvoInstallPreflight）のうち、DB に触れないもの
 */
final class InstallPreflightTest extends TestCase
{
    /**
     * @dataProvider prefixes
     */
    public function testNormalizePrefix(string $input, string $expected): void
    {
        $this->assertSame($expected, EvoInstallPreflight::normalizePrefix($input));
    }

    public function prefixes(): array
    {
        return [
            '末尾の _ を足す' => ['modx', 'modx_'],
            '_ はそのまま' => ['modx_', 'modx_'],
            '重なった _ は 1 つ' => ['modx___', 'modx_'],
            '前後の空白を除く' => ['  site_ ', 'site_'],
            '空は空' => ['', ''],
            '空白だけは空' => ['   ', ''],
            '_ だけ' => ['___', '_'],
            '使えない文字もそろえるだけ' => ['my-site', 'my-site_'],
        ];
    }

    /**
     * @dataProvider inputs
     */
    public function testInputProblem(string $dbName, string $collation, string $prefix, string $expected): void
    {
        $this->assertSame($expected, EvoInstallPreflight::inputProblem($dbName, $collation, $prefix));
    }

    public function inputs(): array
    {
        return [
            '通る' => ['evodb', 'utf8mb4_general_ci', 'modx_', ''],
            'DB 名の $ と -' => ['evo-db$1', 'utf8mb4_general_ci', 'modx_', ''],
            'DB 名が空' => ['', 'utf8mb4_general_ci', 'modx_', 'db_name'],
            'DB 名の ;' => ['evo;db', 'utf8mb4_general_ci', 'modx_', 'db_name'],
            'DB 名が 65 文字' => [str_repeat('a', 65), 'utf8mb4_general_ci', 'modx_', 'db_name'],
            '照合順序が空' => ['evodb', '', 'modx_', 'collation'],
            '照合順序の引用符' => ['evodb', "utf8mb4_general_ci'", 'modx_', 'collation'],
            '接頭辞の -' => ['evodb', 'utf8mb4_general_ci', 'my-site_', 'prefix'],
            '接頭辞の $' => ['evodb', 'utf8mb4_general_ci', 'a$_', 'prefix'],
            '接頭辞が空' => ['evodb', 'utf8mb4_general_ci', '', 'prefix'],
            'DB 名を先に見る' => ['', '', '', 'db_name'],
        ];
    }

    /**
     * @dataProvider collations
     */
    public function testIsInstallableCollation(string $collation, bool $expected): void
    {
        $this->assertSame($expected, EvoInstallPreflight::isInstallableCollation($collation));
    }

    public function collations(): array
    {
        return [
            ['utf8mb4_general_ci', true],
            ['utf8mb4_unicode_ci', true],
            ['utf8mb4_unicode_520_ci', false],
            ['utf8mb4_bin', true],
            ['utf8_general_ci', true],
            ['utf8mb3_general_ci', true],
            ['utf8mb4_0900_ai_ci', false],
            ['utf8mb4_ja_0900_as_cs', false],
            ['latin1_general_ci', false],
            ['', false],
            ["utf8mb4_general_ci'", false],
        ];
    }

    /**
     * @dataProvider admins
     */
    public function testAdminProblem(string $username, string $email, string $password, string $expected): void
    {
        $this->assertSame($expected, EvoInstallPreflight::adminProblem($username, $email, $password));
    }

    public function admins(): array
    {
        return [
            '通る' => ['admin', 'admin@example.com', 'Passw0rd!2026', ''],
            'ログイン名が空' => ['', 'admin@example.com', 'Passw0rd!2026', 'username'],
            'ログイン名が空白だけ' => ['  ', 'admin@example.com', 'Passw0rd!2026', 'username'],
            'メールが空' => ['admin', ' ', 'Passw0rd!2026', 'email'],
            '短い' => ['admin', 'admin@example.com', 'Pw0!', 'password_too_short'],
            'ログイン名と同じ' => ['siteowner2026', 'admin@example.com', 'siteowner2026', 'password_context'],
            '単純な並び' => ['admin', 'admin@example.com', '12345678', 'password_common'],
            '72 バイトを超える' => ['admin', 'admin@example.com', str_repeat('あ', 25), 'password_too_long'],
        ];
    }

    public function testPasswordProblemUsesWords(): void
    {
        $this->assertSame('', EvoInstallPreflight::passwordProblem('Passw0rd!2026', ['', '']));
        $this->assertSame('password_context', EvoInstallPreflight::passwordProblem('owner@example.com', ['', 'owner@example.com']));
    }

    public function testRequiredTablesHavePrefixPlaceholder(): void
    {
        $tables = EvoInstallPreflight::requiredTables();
        $this->assertContains('[+prefix+]system_settings', $tables);
        $this->assertContains('[+prefix+]site_content', $tables);
        foreach ($tables as $table) {
            $this->assertStringStartsWith('[+prefix+]', $table);
        }
    }
}
