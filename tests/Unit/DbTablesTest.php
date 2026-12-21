<?php

use PHPUnit\Framework\TestCase;

require_once __DIR__ . '/../../manager/includes/db_tables.class.inc.php';

/**
 * EvoDbTables の表の一覧。DB には触れず、問い合わせの結果を返すだけの仮の db() で確かめる
 */
final class DbTablesTest extends TestCase
{
    private $savedModx;
    private $db;

    protected function setUp(): void
    {
        $this->savedModx = $GLOBALS['modx'] ?? null;
        $this->db = new class {
            public $dbase = 'evodb';
            public $table_prefix = 'modx_';
            public $watchErrors = [];
            public $rows = null;

            public function query($sql, $watchError = true)
            {
                $this->watchErrors[] = $watchError;
                return $this->rows === null ? false : 'rs';
            }

            public function getRow($rs)
            {
                return array_shift($this->rows) ?: false;
            }

            public function freeResult($rs)
            {
            }

            public function escape($value)
            {
                return $value;
            }
        };
        $GLOBALS['modx'] = new class ($this->db) {
            public $db;

            public function __construct($db)
            {
                $this->db = $db;
            }
        };
    }

    protected function tearDown(): void
    {
        $GLOBALS['modx'] = $this->savedModx;
    }

    public function testListNamesReturnsNullWhenTheQueryFails(): void
    {
        $this->assertNull(EvoDbTables::listNames());
        // 失敗で処理を止めない問い合わせにする
        $this->assertSame([false], $this->db->watchErrors);
    }

    public function testListNamesReturnsTableNames(): void
    {
        $this->db->rows = [['Name' => 'modx_site_content'], ['Name' => 'modx_system_settings']];
        $this->assertSame(['modx_site_content', 'modx_system_settings'], EvoDbTables::listNames());
    }

    public function testNamesStillStopsOnQueryFailure(): void
    {
        $this->assertSame([], EvoDbTables::names());
        $this->assertSame([true], $this->db->watchErrors);
    }
}
