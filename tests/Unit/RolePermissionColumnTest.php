<?php

use PHPUnit\Framework\TestCase;

/**
 * ロールの権限の列を足すマイグレーション（#2591）。列を足した直後などに止まって流し直しても、中断なしと同じ値になる。
 *
 * マイグレーションが受け取る補助の SQL の実行と表の定義の読み取りだけを、メモリ上の SQLite に差し替えて流す。
 * MySQL / MariaDB での動きはここでは確かめない
 */
final class RolePermissionColumnTest extends TestCase
{
    /**
     * @dataProvider migrationProvider
     */
    public function testRerunAfterInterruptionGivesTheSameValues(string $file, string $column, array $expected): void
    {
        $migration = require __DIR__ . '/../../manager/includes/migrations/' . $file;

        $uninterrupted = new RolePermissionColumnHelper();
        $migration($uninterrupted);
        $this->assertSame($expected, $uninterrupted->values($column));
        $this->assertSame('NO', $uninterrupted->column('user_roles', $column)['IS_NULLABLE']);

        for ($stopAfter = 1; $stopAfter <= $uninterrupted->writes; $stopAfter++) {
            $helper = new RolePermissionColumnHelper();
            $helper->stopAfter = $stopAfter;
            try {
                $migration($helper);
                $this->fail('The migration was not interrupted');
            } catch (RolePermissionColumnInterrupted $e) {
                $helper->stopAfter = 0;
            }
            $migration($helper);

            $message = "interrupted after statement {$stopAfter}";
            $this->assertSame($expected, $helper->values($column), $message);
            $this->assertSame('NO', $helper->column('user_roles', $column)['IS_NULLABLE'], $message);
        }
    }

    /**
     * @dataProvider migrationProvider
     */
    public function testRerunKeepsRemovedPermission(string $file, string $column): void
    {
        $migration = require __DIR__ . '/../../manager/includes/migrations/' . $file;
        $helper = new RolePermissionColumnHelper();
        $migration($helper);
        $helper->remove($column);
        $writes = $helper->writes;

        $migration($helper);

        $this->assertSame([0, 0, 0], $helper->values($column));
        $this->assertSame($writes, $helper->writes);
    }

    public static function migrationProvider(): array
    {
        return [
            'file_upload' => ['20261121_180000_add_file_upload_permission.php', 'file_upload', [1, 1, 1]],
            'file_edit' => ['20261228_190000_add_file_edit_permission.php', 'file_edit', [1, 1, 1]],
            'issue_api_token' => ['20261230_120000_add_api_tokens.php', 'issue_api_token', [1, 0, 0]],
        ];
    }
}

final class RolePermissionColumnInterrupted extends RuntimeException
{
}

/**
 * ロールは 3 つ: 管理者、どの権限も無いロール、パスワードを変更できないロール
 */
final class RolePermissionColumnHelper extends EvoMigrationHelper
{
    public $writes = 0;
    public $stopAfter = 0;
    private $db;
    private $nullable = [];

    public function __construct()
    {
        $this->db = new PDO('sqlite::memory:', null, null, [PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION]);
        $this->db->exec('CREATE TABLE user_roles (id int, access_permissions int, web_access_permissions int, change_password int)');
        $this->db->exec('INSERT INTO user_roles VALUES (1, 1, 1, 1), (2, 0, 0, 0), (3, 1, 1, 0)');
    }

    public function values(string $column): array
    {
        $values = $this->db->query("SELECT `{$column}` FROM user_roles ORDER BY id")->fetchAll(PDO::FETCH_COLUMN);
        return array_map(static function ($value) {
            return $value === null ? null : (int)$value;
        }, $values);
    }

    public function remove(string $column): void
    {
        $this->db->exec("UPDATE user_roles SET `{$column}`=0");
    }

    public function table($name): string
    {
        return $name;
    }

    public function tableExists($table): bool
    {
        return true;
    }

    public function column($table, $column): ?array
    {
        if (!isset($this->nullable[$column])) {
            return null;
        }
        $nullable = $this->nullable[$column];
        return [
            'COLUMN_TYPE' => 'int(1)',
            'IS_NULLABLE' => $nullable ? 'YES' : 'NO',
            'COLUMN_DEFAULT' => $nullable ? null : '0',
        ];
    }

    public function exec($sql, $summary = null)
    {
        if (preg_match('/\AALTER TABLE \S+ ADD COLUMN `(\w+)` (.+?)(?: AFTER `\w+`)?\z/', $sql, $m)) {
            $this->db->exec("ALTER TABLE user_roles ADD COLUMN `{$m[1]}` {$m[2]}");
            $this->nullable[$m[1]] = strpos($m[2], 'NOT NULL') === false;
        } elseif (preg_match('/\AALTER TABLE \S+ MODIFY COLUMN `(\w+)` /', $sql, $m)) {
            TestCase::assertNotContains(null, $this->values($m[1]), 'NOT NULL while NULL values remain');
            $this->nullable[$m[1]] = false;
        } else {
            $this->db->exec($sql);
        }
        if (++$this->writes === $this->stopAfter) {
            throw new RolePermissionColumnInterrupted();
        }
        return true;
    }

    public function log($message, array $context = [], $type = 1): void
    {
    }
}
