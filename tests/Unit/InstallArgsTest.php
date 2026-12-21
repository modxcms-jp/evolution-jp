<?php

use PHPUnit\Framework\TestCase;

require_once __DIR__ . '/../../manager/includes/initialize.functions.inc.php';
require_once __DIR__ . '/../../manager/includes/cli/cli-helpers.php';

/**
 * php evo.php install の値の読み取り・足りない値・環境変数との違い・サイトの状態の判定・確かめの行（#485）。
 * DB とファイルに触れない関数だけを見る
 */
final class InstallArgsTest extends TestCase
{
    private const ENV = [
        'DB_HOST' => 'db',
        'DB_DATABASE' => 'evodb',
        'DB_USERNAME' => 'user',
        'DB_PASSWORD' => 'password',
        'TABLE_PREFIX' => 'modx_',
        'EVO_ADMIN_PASSWORD' => 'Passw0rd!2026',
    ];

    public function testOptionsComeBeforeEnvironmentAndDefaults(): void
    {
        $parsed = cli_install_args(
            ['--db-host=127.0.0.1', '--admin-user=admin', '--admin-email=admin@example.com'],
            ['DB_HOST' => 'db', 'DB_DATABASE' => 'evodb']
        );

        $this->assertSame('127.0.0.1', $parsed['db_host']);
        $this->assertSame('option', $parsed['sources']['db_host']);
        $this->assertSame('evodb', $parsed['db_name']);
        $this->assertSame('env', $parsed['sources']['db_name']);
        $this->assertSame('modx_', $parsed['table_prefix']);
        $this->assertSame('default', $parsed['sources']['table_prefix']);
        $this->assertSame('utf8mb4_general_ci', $parsed['collation']);
        $this->assertSame('ja', $parsed['language']);
        $this->assertNull($parsed['db_user']);
        $this->assertNull($parsed['sources']['db_user']);
        $this->assertNull($parsed['site_url']);
        $this->assertNull($parsed['base_url']);
        $this->assertFalse($parsed['sample_data']);
        $this->assertFalse($parsed['check']);
    }

    public function testFlagsAndUrls(): void
    {
        $parsed = cli_install_args(
            ['--sample-data', '--check', '--base-url=sub', '--site-url=HTTPS://Example.com:443/x'],
            []
        );

        $this->assertTrue($parsed['sample_data']);
        $this->assertTrue($parsed['check']);
        $this->assertSame('/sub/', $parsed['base_url']);
        // パスは --base-url に合わせる
        $this->assertSame('https://example.com/sub/', $parsed['site_url']);

        $this->assertSame('http://localhost:8080/', cli_install_args(['--site-url=localhost:8080'], [])['site_url']);
    }

    public function testEmptyEnvironmentValueIsAValue(): void
    {
        $parsed = cli_install_args([], ['DB_PASSWORD' => '']);

        $this->assertSame('', $parsed['db_password']);
        $this->assertSame('env', $parsed['sources']['db_password']);
        $this->assertNotContains('DB_PASSWORD', cli_install_missing($parsed));
    }

    /**
     * @dataProvider invalidArgs
     */
    public function testInvalidArgs(array $args, string $message): void
    {
        $this->expectException(InvalidArgumentException::class);
        $this->expectExceptionMessage($message);
        cli_install_args($args, []);
    }

    public static function invalidArgs(): array
    {
        return [
            'db password option' => [['--db-password=x'], 'Pass passwords in environment variables: DB_PASSWORD, EVO_ADMIN_PASSWORD.'],
            'admin password option' => [['--admin-password=x'], 'Pass passwords in environment variables'],
            'unknown' => [['--force'], 'Invalid argument: --force'],
            'positional' => [['admin'], 'Invalid argument: admin'],
            'twice' => [['--admin-user=a', '--admin-user=b'], '--admin-user is given more than once'],
            'flag twice' => [['--check', '--check'], 'Invalid argument: --check'],
            'no value' => [['--db-name'], '--db-name needs a value'],
            'empty value' => [['--table-prefix='], '--table-prefix needs a value'],
            'base url with host' => [['--base-url=http://x/'], 'Invalid --base-url'],
            'bad site url' => [['--site-url=:bad'], 'Invalid --site-url'],
        ];
    }

    public function testMissingValuesAreNamedByOptionAndEnvironment(): void
    {
        $this->assertSame(
            [
                '--db-name (or DB_DATABASE)',
                '--db-user (or DB_USERNAME)',
                'DB_PASSWORD',
                '--admin-user',
                '--admin-email',
                'EVO_ADMIN_PASSWORD',
            ],
            cli_install_missing(cli_install_args([], []))
        );

        $parsed = cli_install_args(['--admin-user=admin', '--admin-email=admin@example.com'], self::ENV);
        $this->assertSame([], cli_install_missing($parsed));
    }

    public function testEnvironmentWarnings(): void
    {
        $parsed = cli_install_args(['--db-host=127.0.0.1', '--db-name=evodb'], self::ENV);
        $this->assertSame(
            ["Warning: DB_HOST is set to 'db' in the environment. The site will use it instead of --db-host=127.0.0.1 when it runs."],
            cli_install_env_warnings($parsed, self::ENV)
        );

        // 接頭辞はそろえたあとの値で比べる（config.inc.php は環境変数の値をそのまま使う）
        $parsed['table_prefix'] = 'modx_';
        $warnings = cli_install_env_warnings($parsed, ['TABLE_PREFIX' => 'modx'] + self::ENV);
        $this->assertCount(2, $warnings);
        $this->assertStringContainsString("TABLE_PREFIX is set to 'modx'", $warnings[1]);

        // パスワードは比べない
        $this->assertSame([], cli_install_env_warnings(['db_password' => 'x'] + cli_install_args([], self::ENV), self::ENV));
    }

    /**
     * @dataProvider states
     */
    public function testState(array $facts, string $expected): void
    {
        $this->assertSame($expected, cli_install_state($facts));
    }

    public static function states(): array
    {
        $installed = ['config_installed' => true, 'connected' => true, 'required_tables' => true, 'update_pending' => false];
        return [
            'no database' => [['database_state' => 'missing'], 'install'],
            'free' => [['database_state' => 'free'], 'install'],
            'leftover' => [['database_state' => 'leftover'], 'install'],
            'in use' => [['database_state' => 'in_use'], 'prefix_in_use'],
            'installed' => [$installed, 'installed'],
            'update pending' => [['update_pending' => true] + $installed, 'update_pending'],
            'cannot connect' => [['connected' => false] + $installed, 'broken'],
            'tables missing' => [['required_tables' => false, 'update_pending' => true] + $installed, 'broken'],
        ];
    }

    public function testAdminMessages(): void
    {
        $this->assertSame('', cli_install_admin_message(''));
        $this->assertStringContainsString('--admin-user', cli_install_admin_message('username'));
        $this->assertStringContainsString('at least 8 characters', cli_install_admin_message('password_too_short'));
        $this->assertStringContainsString('login name', cli_install_admin_message('password_context'));
    }

    public function testCheckRowsTreatWhatInstallCreatesAsReady(): void
    {
        $checks = [
            ['key' => 'checking_if_cache_writable', 'ok' => true],
            ['key' => 'checking_if_cache_file_writable', 'ok' => false],
            ['key' => 'checking_if_cache_file2_writable', 'ok' => true],
            ['key' => 'checking_if_temp_writable', 'ok' => true],
            ['key' => 'checking_if_export_exists', 'ok' => false],
            ['key' => 'checking_if_export_writable', 'ok' => false],
            ['key' => 'checking_if_backup_exists', 'ok' => false],
            ['key' => 'checking_if_backup_writable', 'ok' => false],
            ['key' => 'checking_if_config_exist_and_writable', 'ok' => false],
            ['key' => 'checking_innodb', 'ok' => true],
        ];
        $exists = static function (string $path): bool {
            return false;
        };
        $creatable = static function (string $path): bool {
            return $path !== 'temp/backup';
        };

        $this->assertSame(
            [
                ['ok' => true, 'text' => 'temp/cache/ is writable'],
                ['ok' => true, 'text' => 'temp/cache/siteCache.idx.php will be created'],
                ['ok' => true, 'text' => 'temp/cache/basicConfig.php is writable'],
                ['ok' => true, 'text' => 'temp/ is writable'],
                ['ok' => true, 'text' => 'temp/export/ will be created'],
                ['ok' => false, 'text' => 'temp/backup/ exists'],
                ['ok' => false, 'text' => 'temp/backup/ is writable'],
                // 設定ファイルはインストールが書くが、書けるかは checks() が仮の中身で確かめている
                ['ok' => false, 'text' => 'manager/includes/config.inc.php can be written'],
                ['ok' => true, 'text' => 'InnoDB is available'],
            ],
            cli_install_check_rows($checks, 'temp/backup', $exists, $creatable)
        );
    }

    public function testCheckRowsKeepFailuresOfExistingPlaces(): void
    {
        $checks = [
            ['key' => 'checking_if_export_writable', 'ok' => false],
            ['key' => 'checking_if_content_exists', 'ok' => false],
            ['key' => 'checking_if_content_writable', 'ok' => false],
        ];
        $rows = cli_install_check_rows(
            $checks,
            'temp/backup',
            static function (string $path): bool {
                return true;
            },
            static function (string $path): bool {
                return true;
            }
        );

        // ある場所に書き込めない行と、インストールが作らない content/ は通さない
        $this->assertSame([false, false, false], array_column($rows, 'ok'));
    }
}
