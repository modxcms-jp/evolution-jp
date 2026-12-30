<?php

use PHPUnit\Framework\TestCase;

require_once __DIR__ . '/../../manager/includes/version_requirement.class.inc.php';
require_once __DIR__ . '/../../manager/includes/cli/cli-helpers.php';
require_once __DIR__ . '/../../manager/includes/offset_timezone.class.inc.php';

/**
 * php evo.php system:upgrade と migrate のコマンドとオプション
 */
final class UpgradeHelpersTest extends TestCase
{
    public function testMigrateCommand(): void
    {
        $this->assertSame("'/usr/bin/php' '/var/www/evo.php' migrate", upgrade_migrate_command('/usr/bin/php', '/var/www/evo.php', null));
        $this->assertStringEndsWith(" migrate '--convert-utf8mb4'", upgrade_migrate_command('php', 'evo.php', true));
        $this->assertStringEndsWith(" migrate '--skip-utf8mb4'", upgrade_migrate_command('php', 'evo.php', false));
        $this->assertStringEndsWith(" migrate '--convert-utf8mb4' '--convert-innodb'", upgrade_migrate_command('php', 'evo.php', true, true));
        $this->assertStringEndsWith(" migrate '--convert-innodb'", upgrade_migrate_command('php', 'evo.php', null, true));
        $this->assertStringEndsWith(
            " migrate '--convert-utf8mb4' '--convert-innodb' '--base-url=/sub/'",
            upgrade_migrate_command('php', 'evo.php', true, true, '/sub/')
        );
        $this->assertStringEndsWith(" migrate '--base-url=/'", upgrade_migrate_command('php', 'evo.php', null, false, '/'));
    }

    public function testMigrateRerunCarriesTheGivenOptions(): void
    {
        $this->assertSame('php evo.php migrate', cli_migrate_rerun(null, false));
        $this->assertSame('php evo.php migrate --skip-utf8mb4', cli_migrate_rerun(false, false));
        $this->assertSame('php evo.php migrate --convert-innodb', cli_migrate_rerun(null, true));
        $this->assertSame('php evo.php migrate --convert-utf8mb4 --convert-innodb', cli_migrate_rerun(true, true));
        $this->assertSame('php evo.php migrate --skip-utf8mb4 --convert-innodb', cli_migrate_rerun(false, true));
        $this->assertSame('php evo.php migrate --offset-timezone=shift', cli_migrate_rerun(null, false, 'shift'));
        $this->assertSame(
            'php evo.php migrate --convert-utf8mb4 --convert-innodb --offset-timezone=tokyo',
            cli_migrate_rerun(true, true, 'tokyo')
        );
        $this->assertSame('php evo.php migrate --base-url=/sub/', cli_migrate_rerun(null, false, null, '/sub/'));
        $this->assertSame(
            'php evo.php migrate --convert-innodb --offset-timezone=keep --base-url=/a/b/',
            cli_migrate_rerun(null, true, 'keep', '/a/b/')
        );
    }

    public function testMigrateArgsReadsTheOptions(): void
    {
        $this->assertSame(
            ['convert_utf8mb4' => null, 'convert_innodb' => false, 'offset_timezone' => null, 'base_url' => null],
            cli_migrate_args([])
        );
        $this->assertSame(
            ['convert_utf8mb4' => true, 'convert_innodb' => true, 'offset_timezone' => 'keep', 'base_url' => null],
            cli_migrate_args(['--offset-timezone=keep', '--convert-innodb', '--convert-utf8mb4'])
        );
        $this->assertSame(
            ['convert_utf8mb4' => false, 'convert_innodb' => false, 'offset_timezone' => null, 'base_url' => null],
            cli_migrate_args(['--skip-utf8mb4'])
        );
        $this->assertSame('/sub/', cli_migrate_args(['--base-url=/sub/'])['base_url']);
        $this->assertSame('/sub/', cli_migrate_args(['--convert-innodb', '--base-url=sub'])['base_url']);
        foreach (['keep', 'shift', 'tokyo', 'php'] as $value) {
            $this->assertSame($value, cli_migrate_args(['--offset-timezone=' . $value])['offset_timezone']);
        }
    }

    /**
     * @dataProvider invalidMigrateArgs
     */
    public function testMigrateArgsRejectsInvalidArguments(array $args): void
    {
        $this->expectException(InvalidArgumentException::class);
        cli_migrate_args($args);
    }

    public static function invalidMigrateArgs(): array
    {
        return [
            'unknown argument' => [['--foo']],
            'unknown value' => [['--offset-timezone=foo']],
            'empty value' => [['--offset-timezone=']],
            'value as the next argument' => [['--offset-timezone', 'keep']],
            'upper case value' => [['--offset-timezone=KEEP']],
            'offset timezone twice' => [['--offset-timezone=keep', '--offset-timezone=keep']],
            'offset timezone twice with different values' => [['--offset-timezone=keep', '--offset-timezone=shift']],
            'convert innodb twice' => [['--convert-innodb', '--convert-innodb']],
            'both utf8mb4 choices' => [['--convert-utf8mb4', '--skip-utf8mb4']],
            'utf8mb4 twice' => [['--skip-utf8mb4', '--skip-utf8mb4']],
            'base url twice' => [['--base-url=/a/', '--base-url=/b/']],
            'base url twice with the same value' => [['--base-url=/a/', '--base-url=/a/']],
            'empty base url' => [['--base-url=']],
            'base url with a host' => [['--base-url=http://x/']],
            'base url as the next argument' => [['--base-url', '/sub/']],
        ];
    }

    /**
     * @dataProvider baseUrlValues
     */
    public function testBaseUrlValue(string $value, ?string $expected): void
    {
        $this->assertSame($expected, cli_base_url_value($value));
    }

    public static function baseUrlValues(): array
    {
        return [
            'root' => ['/', '/'],
            'sub' => ['/sub/', '/sub/'],
            'without slashes' => ['sub', '/sub/'],
            'without the last slash' => ['/sub', '/sub/'],
            'without the first slash' => ['sub/', '/sub/'],
            'two levels' => ['/a/b/', '/a/b/'],
            'tilde' => ['/~user/', '/~user/'],
            'dot in a name' => ['/a.b_c-d/', '/a.b_c-d/'],
            'empty' => ['', null],
            'double slash' => ['//', null],
            'empty segment' => ['/a//b/', null],
            'parent' => ['/a/../b/', null],
            'current' => ['/./', null],
            'url' => ['http://example.com/sub/', null],
            'space' => ['/a b/', null],
            'semicolon' => ['/a;b/', null],
            'dollar' => ['/a$b/', null],
            'percent' => ['/a%20b/', null],
            'quote' => ["/a'b/", null],
            'double quote' => ['/a"b/', null],
            'newline' => ["/a\nb/", null],
            'trailing newline' => ["/sub\n", null],
            'japanese' => ['/日本/', null],
        ];
    }

    /** DB の確かめ（EvoUpgradeDbCheck）の結果から出る、コマンドの文 */
    public function testUpgradeProblemMessages(): void
    {
        $this->assertSame(
            "These core tables are not InnoDB: modx_site_content.\n"
            . 'Run php evo.php migrate again with --convert-innodb to convert them to InnoDB (ALTER TABLE ... ENGINE=InnoDB ROW_FORMAT=DYNAMIC).',
            cli_upgrade_problem_message(['kind' => 'innodb', 'tables' => ['modx_site_content']], 'migrate')
        );
        $this->assertSame(
            'InnoDB is not available on this database server. Enable the InnoDB storage engine on the server, then run php evo.php system:upgrade --convert-innodb again.',
            cli_upgrade_problem_message(['kind' => 'innodb_unavailable'], 'system:upgrade')
        );
        $this->assertSame(
            'Error: could not list the tables to convert to utf8mb4: denied',
            cli_upgrade_problem_message(['kind' => 'utf8mb4_unknown', 'error' => 'denied'], 'migrate')
        );
        $this->assertSame(
            "These core tables are not utf8mb4: a, b.\n"
            . "Converting also changes the collation of these utf8mb4 core tables to utf8mb4_general_ci: c.\n"
            . "Run php evo.php migrate again with one of these options:\n"
            . "  --convert-utf8mb4  convert them to utf8mb4_general_ci (takes time on a large site; text columns get wider and it cannot be undone)\n"
            . '  --skip-utf8mb4     leave them as they are',
            cli_upgrade_problem_message(['kind' => 'utf8mb4', 'convert' => ['a', 'b'], 'align' => ['c']], 'migrate')
        );
        $this->assertSame(
            'manager/includes/config.inc.php is not writable by this user. Run php evo.php migrate as the user of the web server, or fix the owner of the file.',
            cli_upgrade_problem_message(['kind' => 'config_not_writable'], 'migrate')
        );
        $this->assertSame('as is', cli_upgrade_problem_message(['kind' => 'message', 'message' => 'as is'], 'migrate'));
    }
}
