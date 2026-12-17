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

    public function testLegacyHttpsPortLineIsIgnored(): void
    {
        $this->write('config.inc.php', $this->values() . "\$https_port = '443';\n");
        $config = EvoConfigFile::read($this->dir . 'config.inc.php');
        $this->assertSame(EvoConfigFile::KEYS, array_keys($config));
        $this->assertArrayNotHasKey('https_port', $config);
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

    private function defaults(string $body, array $keys = ['database_server' => 'DB_HOST']): array
    {
        $this->write('config.inc.php', $body);
        $result = EvoConfigFile::defaults($this->dir . 'config.inc.php', $keys);
        $this->assertSame(0, $GLOBALS['evo_config_file_runs']);
        return $result;
    }

    public function testDefaultsReturnsValuesFromEnvDefaultAndLiteral(): void
    {
        $this->extra("\$database_server = '127.0.0.1';\n");
        $keys = ['database_server' => 'DB_HOST', 'database_user' => 'DB_USERNAME', 'dbase' => 'DB_DATABASE'];
        $result = $this->defaults(
            "<?php\n/** doc */\n\$database_server = env('DB_HOST', 'localhost');\n"
            . "// note\n\$database_user = 'user';\n\$dbase = env( 'DB_DATABASE' , 'evodb' ) ;\n",
            $keys
        );
        $this->assertSame(['database_server' => 'localhost', 'database_user' => 'user', 'dbase' => 'evodb'], $result);
    }

    public function testDefaultsRestoresSingleQuotedEscapes(): void
    {
        $result = $this->defaults(
            "<?php\n\$database_server = env('DB_HOST', 'a\\'b');\n"
            . "\$database_user = 'a\\\\';\n"
            . "\$database_password = 'x?>y\$z';\n"
            . "\$dbase = 'a\\\\\\'b\\n';\n",
            ['database_server' => 'DB_HOST', 'database_user' => 'X', 'database_password' => 'X', 'dbase' => 'X']
        );
        $this->assertSame("a'b", $result['database_server']);
        $this->assertSame('a\\', $result['database_user']);
        $this->assertSame('x?>y$z', $result['database_password']);
        $this->assertSame("a\\'b\\n", $result['dbase']);
    }

    /**
     * @dataProvider notPickedProvider
     */
    public function testDefaultsSkipsWhatItCannotTrust(string $body): void
    {
        $this->assertSame([], $this->defaults("<?php\n" . $body));
    }

    public function notPickedProvider(): array
    {
        return [
            'double quote' => ["\$database_server = \"localhost\";\n"],
            'number' => ["\$database_server = 3306;\n"],
            'null' => ["\$database_server = null;\n"],
            'assigned twice' => ["\$database_server = 'a';\n\$database_server = 'b';\n"],
            'if else' => ["if (\$x) {\n\$database_server = 'a';\n} else {\n\$database_server = 'b';\n}\n"],
            'only in if' => ["if (\$x) {\n\$database_server = 'a';\n}\n"],
            'indented' => ["    \$database_server = 'a';\n"],
            'in line comment' => ["// \$database_server = 'a';\n"],
            'in block comment' => ["/*\n\$database_server = 'a';\n*/\n"],
            'in heredoc' => ["\$t = <<<EOT\n\$database_server = 'a';\nEOT;\n"],
            'in nowdoc' => ["\$t = <<<'EOT'\n\$database_server = 'a';\nEOT;\n"],
            'after close tag' => ["?>\n<?php\n\$database_server = 'a';\n"],
            'upper case name' => ["\$Database_server = 'a';\n"],
            'other env name' => ["\$database_server = env('OTHER_HOST', 'a');\n"],
            'env with expression' => ["\$database_server = env('DB_HOST', 'a' . 'b');\n"],
            'concatenation' => ["\$database_server = 'a' . 'b';\n"],
            'used elsewhere' => ["\$database_server = 'a';\n\$x = \$database_server;\n"],
            'alternative syntax' => ["if (\$x):\n\$y = 1;\nendif;\n\$database_server = 'a';\n"],
            'single line if' => ["if (\$x) \$database_server = 'a';\n"],
        ];
    }

    public function testDefaultsHandlesMissingFile(): void
    {
        $this->assertSame([], EvoConfigFile::defaults($this->dir . 'none.php', ['dbase' => 'X']));
    }

    public function testTemplateEnvNamesReadsVariablesWrappedInEnv(): void
    {
        $this->write(
            'config.inc.tpl',
            "<?php\n\$database_type               = [+database_type+];\n"
            . "\$database_server             = env('DB_HOST', [+database_server+]);\n"
            . "\$dbase                       = env('DB_DATABASE', [+dbase+]);\n"
            . "    \$table_prefix = env('TABLE_PREFIX', [+table_prefix+]);\n"
            . "\n\$lastInstallTime             = [+lastInstallTime+];\n"
        );
        $this->assertSame(
            ['database_server' => 'DB_HOST', 'dbase' => 'DB_DATABASE'],
            EvoConfigFile::templateEnvNames($this->dir . 'config.inc.tpl')
        );
    }

    public function testShippedTemplateWrapsTheConnectionValuesInEnv(): void
    {
        $this->assertSame(
            [
                'database_server' => 'DB_HOST',
                'database_user' => 'DB_USERNAME',
                'database_password' => 'DB_PASSWORD',
                'database_connection_charset' => 'DB_CHARSET',
                'dbase' => 'DB_DATABASE',
                'table_prefix' => 'TABLE_PREFIX',
            ],
            EvoConfigFile::templateEnvNames(__DIR__ . '/../../install/tpl/config.inc.tpl')
        );
    }

    public function testBuiltConfigReadsBackTheSameValues(): void
    {
        $values = [
            'database_type' => 'mysqli',
            'database_server' => "it's\\host",
            'database_user' => 'us$er"x',
            'database_password' => "p'a\\\\s\$s{\$x}?>\n[+dbase+]",
            'database_connection_charset' => 'utf8mb4',
            'dbase' => 'evo\\',
            'table_prefix' => 'modx_',
            'lastInstallTime' => 1700000000,
        ];
        // env() は helpers.php のもの。テストの環境には DB_HOST などが無いので、既定値（書いた値）が返る
        $template = file_get_contents(__DIR__ . '/../../install/tpl/config.inc.tpl');
        $this->write('config.inc.php', EvoConfigFile::build($template, $values));
        $this->assertSame($values, EvoConfigFile::read($this->dir . 'config.inc.php'));
    }

    public function testBuildLeavesUnknownTagsAndDoesNotReplaceInsideValues(): void
    {
        $this->assertSame(
            "'[+b+]' [+c+] 'x'",
            EvoConfigFile::build('[+a+] [+c+] [+b+]', ['a' => '[+b+]', 'b' => 'x'])
        );
    }
}
