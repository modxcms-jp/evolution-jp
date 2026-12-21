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
            '接頭辞が空は通る' => ['evodb', 'utf8mb4_general_ci', '', ''],
            '照合順序に文字セットが無い' => ['evodb', '_general_ci', 'modx_', 'collation'],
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
        $this->assertSame('context', EvoInstallPreflight::passwordProblem('owner@example.com', ['', 'owner@example.com']));
    }

    /**
     * @dataProvider databaseStates
     */
    public function testDatabaseState(bool $selectable, bool $siteContent, ?array $tables, array $rowTables, string $expected): void
    {
        $db = $this->fakeDb();
        $db->selectable = $selectable;
        $db->siteContent = $siteContent;
        $db->tables = $tables;
        $db->rowTables = $rowTables;
        $this->assertSame($expected, EvoInstallPreflight::databaseState('evodb', 'modx_'));
        if ($selectable) {
            $this->assertSame('evodb', $db->dbname);
            $this->assertSame('modx_', $db->table_prefix);
        }
    }

    public function databaseStates(): array
    {
        return [
            'DB を選べない' => [false, false, [], [], 'missing'],
            '接頭辞の site_content が無い' => [true, false, [], [], 'free'],
            '表があり、どれも空' => [true, true, ['modx_site_content', 'modx_system_settings'], [], 'leftover'],
            '表のどれかに行がある' => [true, true, ['modx_site_content', 'modx_system_settings'], ['modx_system_settings'], 'in_use'],
            '一覧を読めない' => [true, true, null, [], 'in_use'],
            '中身を確かめられない表がある' => [true, true, ['modx_site_content', 'modx_broken'], [], 'in_use'],
        ];
    }

    /**
     * @dataProvider invalidStateInputs
     */
    public function testDatabaseStateRejectsInvalidNames(string $dbName, string $prefix): void
    {
        $db = $this->fakeDb();
        $this->expectException(InvalidArgumentException::class);
        try {
            EvoInstallPreflight::databaseState($dbName, $prefix);
        } finally {
            $this->assertSame([], $db->queries);
        }
    }

    public function invalidStateInputs(): array
    {
        return [
            'DB 名' => ['evo`db', 'modx_'],
            '接頭辞' => ['evodb', "modx'_"],
        ];
    }

    public function testCreateDatabaseUsesTheCharsetOfTheCollation(): void
    {
        $db = $this->fakeDb();
        $this->assertTrue(EvoInstallPreflight::createDatabase('evo485_new', 'utf8mb4_unicode_ci'));
        $this->assertSame(
            ["CREATE DATABASE `evo485_new` CHARACTER SET 'utf8mb4' COLLATE utf8mb4_unicode_ci"],
            $db->conn->queries
        );
    }

    /**
     * @dataProvider invalidCreateInputs
     */
    public function testCreateDatabaseRejectsInvalidNames(string $dbName, string $collation): void
    {
        $db = $this->fakeDb();
        $this->expectException(InvalidArgumentException::class);
        try {
            EvoInstallPreflight::createDatabase($dbName, $collation);
        } finally {
            $this->assertSame([], $db->conn->queries);
        }
    }

    public function invalidCreateInputs(): array
    {
        return [
            'DB 名' => ['evo;db', 'utf8mb4_general_ci'],
            '照合順序' => ['evodb', 'utf8mb4_general_ci; DROP'],
            '文字セットが無い' => ['evodb', '_bin'],
        ];
    }

    /** @var mixed */
    private $savedModx;

    protected function tearDown(): void
    {
        if ($this->savedModx !== null) {
            $GLOBALS['modx'] = $this->savedModx[0];
        }
    }

    // DB には触れず、問い合わせの文で結果を返すだけの仮の db()
    private function fakeDb()
    {
        $this->savedModx = [$GLOBALS['modx'] ?? null];
        $db = new class {
            public $dbase = '';
            public $dbname = '';
            public $table_prefix = '';
            public $selectable = true;
            public $siteContent = false;
            public $tables = [];
            public $rowTables = [];
            public $queries = [];
            public $conn;
            private $pending = [];

            public function __construct()
            {
                $this->dbname = &$this->dbase;
                $this->conn = new class {
                    public $queries = [];

                    public function query($sql)
                    {
                        $this->queries[] = $sql;
                        return true;
                    }
                };
            }

            public function select_db($name)
            {
                $this->queries[] = "USE {$name}";
                return $this->selectable;
            }

            public function tableExists($table)
            {
                $this->queries[] = "EXISTS {$table}";
                return $this->siteContent ? 1 : 0;
            }

            public function query($sql, $watchError = true)
            {
                $this->queries[] = $sql;
                if (strpos($sql, 'SHOW TABLE STATUS') === 0) {
                    if ($this->tables === null) {
                        return false;
                    }
                    $this->pending = array_map(static function ($name) {
                        return ['Name' => $name];
                    }, $this->tables);
                    return 'list';
                }
                if (preg_match('/FROM `([^`]+)`/', $sql, $m)) {
                    if ($m[1] === 'modx_broken') {
                        return false;
                    }
                    return in_array($m[1], $this->rowTables, true) ? 'rows' : 'empty';
                }
                return false;
            }

            public function getRow($rs)
            {
                return array_shift($this->pending) ?: false;
            }

            public function count($rs)
            {
                return $rs === 'rows' ? 1 : 0;
            }

            public function freeResult($rs)
            {
            }

            public function escape($value)
            {
                return $value;
            }
        };
        $GLOBALS['modx'] = new class ($db) {
            public $db;

            public function __construct($db)
            {
                $this->db = $db;
            }
        };
        return $db;
    }
}
