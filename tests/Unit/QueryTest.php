<?php

use PHPUnit\Framework\TestCase;

/**
 * db()->table() が作る SQL と値。DB には触れず、run() に渡るものを控える仮の db() で確かめる
 */
final class QueryTest extends TestCase
{
    private $db;

    protected function setUp(): void
    {
        $this->db = new class {
            public $sql;
            public $values;

            public function run(string $sql, array $values)
            {
                $this->sql = $sql;
                $this->values = $values;
                return strpos($sql, 'SELECT') === 0 ? [] : 1;
            }

            public function getInsertId()
            {
                return 9;
            }
        };
    }

    private function query(): EvoQuery
    {
        return new EvoQuery($this->db, '`t`');
    }

    private function assertSent(string $sql, array $values): void
    {
        $this->assertSame([$sql, $values], [$this->db->sql, $this->db->values]);
    }

    public function testSelect(): void
    {
        $this->query()->where('parent', 5)->where('menuindex', '>=', 1.5)->where('hidden', false)
            ->whereIn('id', [1, '2'])->orderBy('menuindex')->orderBy('id', 'desc')->limit(10)->offset(20)->get(['id', 'pagetitle']);
        $this->assertSent(
            'SELECT `id`, `pagetitle` FROM `t` WHERE `parent` = ? AND `menuindex` >= ? AND `hidden` = ? AND `id` IN (?, ?)'
            . ' ORDER BY `menuindex` ASC, `id` DESC LIMIT 10 OFFSET 20',
            ['5', '1.5', '0', '1', '2']
        );
    }

    public function testNull(): void
    {
        $this->query()->where('a', null)->where('b', '!=', null)->get();
        $this->assertSent('SELECT * FROM `t` WHERE `a` IS NULL AND `b` IS NOT NULL', []);
    }

    public function testEmptyLists(): void
    {
        $this->query()->whereIn('id', [])->whereNotIn('id', [])->get();
        $this->assertSent('SELECT * FROM `t` WHERE 0=1', []);
    }

    public function testFirstDoesNotChangeTheQuery(): void
    {
        $query = $this->query()->where('id', 1);
        $this->assertNull($query->first());
        $this->assertSent('SELECT * FROM `t` WHERE `id` = ? LIMIT 1', ['1']);
        $query->get();
        $this->assertSent('SELECT * FROM `t` WHERE `id` = ?', ['1']);
    }

    public function testInsertKeepsTypes(): void
    {
        $this->assertSame(9, $this->query()->insert(['a' => 1, 'b' => "x'", 'c' => null]));
        $this->assertSent('INSERT INTO `t` (`a`, `b`, `c`) VALUES (?, ?, ?)', [1, "x'", null]);
    }

    public function testUpdateAndDelete(): void
    {
        $this->query()->where('id', 3)->update(['a' => 'x']);
        $this->assertSent('UPDATE `t` SET `a` = ? WHERE `id` = ?', ['x', '3']);
        $this->query()->where('a', '<', 3)->orderBy('a')->limit(5)->delete();
        $this->assertSent('DELETE FROM `t` WHERE `a` < ? ORDER BY `a` ASC LIMIT 5', ['3']);
        $this->query()->whereAll()->delete();
        $this->assertSent('DELETE FROM `t`', []);
    }

    /** @dataProvider rejected */
    public function testRejected(callable $build): void
    {
        $this->expectException(EvoDbException::class);
        $build($this->query());
    }

    public static function rejected(): array
    {
        return [
            '列名に記号' => [static function (EvoQuery $q) { $q->where('id`=1 OR 1=1 -- ', 1); }],
            '列名の末尾の改行' => [static function (EvoQuery $q) { $q->orderBy("id\n"); }],
            '読む列に式' => [static function (EvoQuery $q) { $q->get(['SLEEP(1)']); }],
            '書く列の番号' => [static function (EvoQuery $q) { $q->insert(['x']); }],
            '演算子' => [static function (EvoQuery $q) { $q->where('id', 'or 1=1', 1); }],
            '並びの向き' => [static function (EvoQuery $q) { $q->orderBy('id', 'desc, a'); }],
            'null の大小' => [static function (EvoQuery $q) { $q->where('id', '<', null); }],
            '一覧の null' => [static function (EvoQuery $q) { $q->whereNotIn('id', [1, null]); }],
            '条件の無い update' => [static function (EvoQuery $q) { $q->update(['a' => 1]); }],
            '条件の無い delete' => [static function (EvoQuery $q) { $q->delete(); }],
            '空の whereNotIn だけの delete' => [static function (EvoQuery $q) { $q->whereNotIn('id', [])->delete(); }],
            'limit の無い offset' => [static function (EvoQuery $q) { $q->offset(5)->get(); }],
            '条件つきの insert' => [static function (EvoQuery $q) { $q->where('id', 1)->insert(['a' => 1]); }],
            '空の insert' => [static function (EvoQuery $q) { $q->insert([]); }],
        ];
    }
}
