<?php

require_once __DIR__ . '/DbException.php';

/**
 * 1 つのテーブルを読み書きする SQL の組み立て。db()->table() が返す。使い方は assets/docs/database.md。
 * 値は SQL に埋め込まず、db()->run() に分けて渡す。列名は半角の英数字と _ だけを受け付ける
 */
final class EvoQuery
{
    private const OPERATORS = ['=', '!=', '<>', '<', '<=', '>', '>=', 'like', 'not like'];

    private $db;
    private $table;
    private $conditions = [];
    private $values = [];
    private $all = false;
    private $orders = [];
    private $limit;
    private $offset = 0;

    /**
     * @param DBAPI  $db    run() と getInsertId() を使う
     * @param string $table SQL にそのまま入れるテーブル名（引用符つき）
     */
    public function __construct($db, string $table)
    {
        $this->db = $db;
        $this->table = $table;
    }

    /**
     * where('parent', 5) か where('menuindex', '>=', 5)。重ねると AND でつながる。null との比較は IS NULL になる
     */
    public function where(string $column, $operator, $value = null): self
    {
        if (func_num_args() === 2) {
            $value = $operator;
            $operator = '=';
        }
        $operator = is_string($operator) ? strtolower($operator) : '';
        if (!in_array($operator, self::OPERATORS, true)) {
            throw new EvoDbException('Invalid operator in where().');
        }
        if ($value === null) {
            if (!in_array($operator, ['=', '!=', '<>'], true)) {
                throw new EvoDbException("null cannot be compared with \"{$operator}\".");
            }
            $this->conditions[] = self::name($column) . ($operator === '=' ? ' IS NULL' : ' IS NOT NULL');
            return $this;
        }
        $this->conditions[] = self::name($column) . ' ' . strtoupper($operator) . ' ?';
        $this->values[] = self::comparable($value);
        return $this;
    }

    /**
     * どれかと同じ行。空の配列なら 0 件
     */
    public function whereIn(string $column, array $values): self
    {
        $name = self::name($column);
        if (!$values) {
            $this->conditions[] = '0=1';
            return $this;
        }
        return $this->in("{$name} IN", $values);
    }

    /**
     * どれとも違う行。空の配列なら条件を足さない
     */
    public function whereNotIn(string $column, array $values): self
    {
        $name = self::name($column);
        return $values ? $this->in("{$name} NOT IN", $values) : $this;
    }

    /**
     * 条件の無い update()・delete() で、全行を変えることを示す
     */
    public function whereAll(): self
    {
        $this->all = true;
        return $this;
    }

    public function orderBy(string $column, string $direction = 'asc'): self
    {
        $direction = strtoupper($direction);
        if ($direction !== 'ASC' && $direction !== 'DESC') {
            throw new EvoDbException('The direction of orderBy() must be "asc" or "desc".');
        }
        $this->orders[] = self::name($column) . " {$direction}";
        return $this;
    }

    public function limit(int $limit): self
    {
        if ($limit < 0) {
            throw new EvoDbException('limit() must not be negative.');
        }
        $this->limit = $limit;
        return $this;
    }

    /**
     * 先頭から飛ばす行の数。limit() と一緒に使う
     */
    public function offset(int $offset): self
    {
        if ($offset < 0) {
            throw new EvoDbException('offset() must not be negative.');
        }
        $this->offset = $offset;
        return $this;
    }

    /**
     * @param string[] $columns 省くと全部の列
     * @return array[] 列名をキーにした行の配列。値は文字列か null
     */
    public function get(array $columns = []): array
    {
        $names = $columns ? implode(', ', array_map([self::class, 'name'], $columns)) : '*';
        return $this->db->run("SELECT {$names} FROM {$this->table}" . $this->conditionSql() . $this->rangeSql(), $this->values);
    }

    /**
     * 最初の行。無ければ null
     */
    public function first(array $columns = []): ?array
    {
        $query = clone $this;
        return $query->limit(1)->get($columns)[0] ?? null;
    }

    /**
     * 最初の行の、その列の値。行が無ければ null
     */
    public function value(string $column): ?string
    {
        $row = $this->first([$column]);
        return $row[$column] ?? null;
    }

    /**
     * その列の値だけの配列
     */
    public function column(string $column): array
    {
        return array_column($this->get([$column]), $column);
    }

    /**
     * 条件に合う行の数。limit() と offset() は使わない
     */
    public function count(): int
    {
        return (int) $this->db->run("SELECT COUNT(*) AS n FROM {$this->table}" . $this->conditionSql(), $this->values)[0]['n'];
    }

    public function exists(): bool
    {
        return (bool) $this->db->run("SELECT 1 AS n FROM {$this->table}" . $this->conditionSql() . ' LIMIT 1', $this->values);
    }

    /**
     * @param array $row 列名 => 値
     * @return int 自動で付いた id。無いテーブルでは 0
     */
    public function insert(array $row): int
    {
        if ($this->conditions || $this->all || $this->orders || $this->limit !== null || $this->offset) {
            throw new EvoDbException('insert() cannot be used with conditions.');
        }
        self::requireRow($row, 'insert');
        $names = implode(', ', array_map([self::class, 'name'], array_keys($row)));
        $marks = implode(', ', array_fill(0, count($row), '?'));
        $this->db->run("INSERT INTO {$this->table} ({$names}) VALUES ({$marks})", array_values($row));
        return (int) $this->db->getInsertId();
    }

    /**
     * @param array $row 列名 => 値
     * @return int 値が変わった行の数
     */
    public function update(array $row): int
    {
        self::requireRow($row, 'update');
        $this->requireConditions('update');
        $set = [];
        foreach (array_keys($row) as $column) {
            $set[] = self::name($column) . ' = ?';
        }
        return $this->db->run(
            "UPDATE {$this->table} SET " . implode(', ', $set) . $this->conditionSql() . $this->rangeSql(),
            array_merge(array_values($row), $this->values)
        );
    }

    /**
     * @return int 消した行の数
     */
    public function delete(): int
    {
        $this->requireConditions('delete');
        return $this->db->run("DELETE FROM {$this->table}" . $this->conditionSql() . $this->rangeSql(), $this->values);
    }

    private function in(string $sql, array $values): self
    {
        foreach ($values as $value) {
            if ($value === null) {
                throw new EvoDbException('null cannot be used in whereIn() or whereNotIn().');
            }
            $this->values[] = self::comparable($value);
        }
        $this->conditions[] = $sql . ' (' . implode(', ', array_fill(0, count($values), '?')) . ')';
        return $this;
    }

    private function conditionSql(): string
    {
        return $this->conditions ? ' WHERE ' . implode(' AND ', $this->conditions) : '';
    }

    private function rangeSql(): string
    {
        if ($this->offset && $this->limit === null) {
            throw new EvoDbException('offset() needs limit().');
        }
        return ($this->orders ? ' ORDER BY ' . implode(', ', $this->orders) : '')
            . ($this->limit === null ? '' : " LIMIT {$this->limit}")
            . ($this->offset ? " OFFSET {$this->offset}" : '');
    }

    private function requireConditions(string $method): void
    {
        if (!$this->conditions && !$this->all) {
            throw new EvoDbException("{$method}() needs a condition. Use whereAll() to change all rows.");
        }
        if ($this->offset) {
            throw new EvoDbException("{$method}() cannot be used with offset().");
        }
    }

    private static function requireRow(array $row, string $method): void
    {
        if (!$row) {
            throw new EvoDbException("{$method}() needs at least one column.");
        }
    }

    // 整数の 0 と文字列の列を比べると、数字で始まらない値の全部に一致するので、条件の値は文字列で渡す
    private static function comparable($value)
    {
        if (is_bool($value)) {
            return $value ? '1' : '0';
        }
        return is_int($value) || is_float($value) ? (string) $value : $value;
    }

    private static function name($column): string
    {
        if (!is_string($column) || !preg_match('/\A[A-Za-z_][A-Za-z0-9_]*\z/', $column)) {
            throw new EvoDbException('Invalid column name.');
        }
        return "`{$column}`";
    }
}
