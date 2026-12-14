<?php

use PHPUnit\Framework\TestCase;

/**
 * config.inc.php と extra.config.php の読み込み（#2130）。
 * extra.config.php が 1 回だけ動くこと、値を上書きできることが前提
 */
final class ConfigFileTest extends TestCase
{
    private $dir;
    private $locale;

    protected function setUp(): void
    {
        // include_once はパスで覚えるので、テストごとに別のディレクトリを使う
        $this->dir = sys_get_temp_dir() . '/evo-config-file-' . bin2hex(random_bytes(6)) . '/';
        mkdir($this->dir);
        $this->locale = setlocale(LC_TIME, 0);
        $GLOBALS['evo_config_file_runs'] = 0;
    }

    protected function tearDown(): void
    {
        foreach (scandir($this->dir) as $name) {
            if (is_file($this->dir . $name)) {
                unlink($this->dir . $name);
            }
        }
        rmdir($this->dir);
        setlocale(LC_TIME, $this->locale);
        unset($GLOBALS['evo_config_file_runs']);
    }

    private function values(): string
    {
        return <<<'PHP'
<?php
$database_type = 'mysqli';
$database_server = 'db.example';
$database_user = 'user';
$database_password = 'secret';
$database_connection_charset = 'utf8mb4';
$dbase = 'evodb';
$table_prefix = 'modx_';
$https_port = '443';
$lastInstallTime = 1700000000;

PHP;
    }

    private function write(string $name, string $body): void
    {
        file_put_contents($this->dir . $name, $body);
    }

    private function extra(string $body): void
    {
        $this->write('extra.config.php', "<?php\n\$GLOBALS['evo_config_file_runs']++;\n" . $body);
    }

    public function testValuesOnlyConfigReturnsAllKeys(): void
    {
        $this->write('config.inc.php', $this->values());
        $config = EvoConfigFile::read($this->dir . 'config.inc.php');
        $this->assertSame(EvoConfigFile::KEYS, array_keys($config));
        $this->assertSame('db.example', $config['database_server']);
        $this->assertSame(1700000000, $config['lastInstallTime']);
        $this->assertSame(0, $GLOBALS['evo_config_file_runs']);
    }

    public function testExtraConfigOverridesValuesAndRunsOnce(): void
    {
        $this->write('config.inc.php', $this->values());
        $this->extra("\$database_server = '127.0.0.1';\n");
        $config = EvoConfigFile::read($this->dir . 'config.inc.php');
        $this->assertSame('127.0.0.1', $config['database_server']);
        $this->assertSame('user', $config['database_user']);
        $this->assertSame(1, $GLOBALS['evo_config_file_runs']);
    }

    public function testOldFormatConfigRunsExtraConfigOnce(): void
    {
        $this->write(
            'config.inc.php',
            $this->values()
            . "setlocale(LC_TIME, 'C');\n"
            . "if (is_file(__DIR__ . '/extra.config.php')) {\n    include __DIR__ . '/extra.config.php';\n}\n"
            . "include_once __DIR__ . '/initialize.inc.php';\n"
        );
        $this->write('initialize.inc.php', "<?php\n");
        $this->extra("\$dbase = 'other';\n");
        $config = EvoConfigFile::read($this->dir . 'config.inc.php');
        $this->assertSame('other', $config['dbase']);
        $this->assertSame(1, $GLOBALS['evo_config_file_runs']);
    }

    public function testMissingExtraConfigKeepsConfigValues(): void
    {
        $this->write('config.inc.php', $this->values());
        $config = EvoConfigFile::read($this->dir . 'config.inc.php');
        $this->assertSame('evodb', $config['dbase']);
    }

    public function testUnknownVariablesFromExtraConfigAreNotReturned(): void
    {
        $this->write('config.inc.php', $this->values());
        $this->extra("\$something_else = 'x';\n");
        $config = EvoConfigFile::read($this->dir . 'config.inc.php');
        $this->assertSame(EvoConfigFile::KEYS, array_keys($config));
    }

    public function testMissingVariableIsNull(): void
    {
        $this->write('config.inc.php', "<?php\n\$dbase = 'evodb';\n");
        $config = EvoConfigFile::read($this->dir . 'config.inc.php');
        $this->assertSame('evodb', $config['dbase']);
        $this->assertNull($config['lastInstallTime']);
    }

    public function testDefaultsReturnsEnvDefaultsAndLiteralsWithoutRunningFiles(): void
    {
        $this->write(
            'config.inc.php',
            "<?php\n"
            . "\$database_server = env('DB_HOST', 'localhost');\n"
            . "\$database_user = 'user';\n"
            . "\$database_password = env('DB_PASSWORD', 'pa\\'ss');\n"
            . "\$dbase = \"evodb\";\n"
            . "\$table_prefix = env('TABLE_PREFIX', \$evil);\n"
            . "\$lastInstallTime = 1700000000;\n"
        );
        $this->extra("\$database_server = '127.0.0.1';\n");
        $defaults = EvoConfigFile::defaults($this->dir . 'config.inc.php');
        $this->assertSame("'localhost'", $defaults['database_server']);
        $this->assertSame("'user'", $defaults['database_user']);
        $this->assertSame("'pa\\'ss'", $defaults['database_password']);
        $this->assertSame('"evodb"', $defaults['dbase']);
        $this->assertSame('1700000000', $defaults['lastInstallTime']);
        $this->assertArrayNotHasKey('table_prefix', $defaults);
        $this->assertSame(0, $GLOBALS['evo_config_file_runs']);
    }

    public function testDefaultsLimitsToGivenKeysAndHandlesMissingFile(): void
    {
        $this->write('config.inc.php', $this->values());
        $this->assertSame(
            ['dbase' => "'evodb'"],
            EvoConfigFile::defaults($this->dir . 'config.inc.php', ['dbase'])
        );
        $this->assertSame([], EvoConfigFile::defaults($this->dir . 'none.php'));
    }
}
