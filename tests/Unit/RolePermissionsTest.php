<?php

use PHPUnit\Framework\TestCase;

final class RolePermissionsTest extends TestCase
{
    public function testNamesMatchTheColumnsOfTheRoleTable(): void
    {
        $sql = file_get_contents(__DIR__ . '/../../manager/includes/setup/create_tables.sql');
        $this->assertSame(1, preg_match('/CREATE TABLE IF NOT EXISTS `\{PREFIX\}user_roles`\s*\((.*?)PRIMARY KEY/s', $sql, $table));
        preg_match_all('/^\s*`(\w+)`/m', $table[1], $columns);
        $columns = array_diff($columns[1], ['id', 'name', 'description']);
        $names = EvoRolePermissions::names();
        $this->assertSame(array_unique($names), $names);
        $this->assertEqualsCanonicalizing(array_values($columns), $names);
    }

    public function testEveryGroupIsLaidOutOnce(): void
    {
        $this->assertEqualsCanonicalizing(array_keys(EvoRolePermissions::GROUPS), array_merge(...EvoRolePermissions::LAYOUT));
    }

    public function testEveryLanguageKeyExists(): void
    {
        foreach (['ja', 'en'] as $language) {
            $path = __DIR__ . "/../../manager/includes/lang/{$language}";
            $lexicon = include "{$path}.php";
            foreach (glob("{$path}/*.php") as $file) {
                $lexicon += include $file;
            }
            foreach (EvoRolePermissions::GROUPS as $group) {
                $keys = [$group['title']];
                foreach ($group['permissions'] as $permission) {
                    $keys[] = $permission['label'];
                    $keys[] = $permission['desc'] ?? $permission['label'];
                }
                foreach ($keys as $key) {
                    $this->assertArrayHasKey($key, $lexicon, "{$language}: {$key}");
                }
            }
        }
    }
}
