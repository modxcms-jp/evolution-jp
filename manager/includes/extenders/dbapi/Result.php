<?php

/**
 * 行を返す SQL の結果。db() のメソッド（getRow()・count() など）に渡して読む
 */
final class EvoDbResult implements IteratorAggregate
{
    // mysqli_result にあって、ここには無い名前と、代わりの書き方
    private const REMOVED = [
        'num_rows' => 'db()->count($rs)',
        'field_count' => 'db()->numFields($rs)',
    ];

    // 読んだ行を持つ量の上限（バイト。見積もり）。大きい結果を 1 行ずつ読むときに、メモリを倍使わないようにする
    private const KEEP_BYTES = 8388608;

    /** @var PDOStatement|null */
    private $statement;
    private $count;
    private $fieldCount;
    /** @var string[]|null */
    private $names;
    // 読んだ行（番号の添字）。seek() で戻れるように、KEEP_BYTES まで持つ。超えたら手放す
    private $rows = [];
    private $keptBytes = 0;
    private $position = 0;
    private $readCount = 0;
    private $keepsRows = true;

    public function __construct(PDOStatement $statement)
    {
        $this->statement = $statement;
        $this->count = $statement->rowCount();
        $this->fieldCount = $statement->columnCount();
    }

    public function __get($name)
    {
        throw new LogicException(sprintf(
            'EvoDbResult has no property "%s".%s',
            $name,
            isset(self::REMOVED[$name]) ? ' Use ' . self::REMOVED[$name] . ' instead.' : ''
        ));
    }

    // isset($rs->num_rows) や empty($rs->num_rows) が、黙って「無い」にならないようにする
    public function __isset($name)
    {
        return isset(self::REMOVED[$name]) ? $this->__get($name) : false;
    }

    // foreach ($rs as $row) が、黙って 0 件にならないようにする
    public function getIterator(): Traversable
    {
        throw new LogicException('EvoDbResult cannot be used in foreach. Use while ($row = db()->getRow($rs)) instead.');
    }

    public function count(): int
    {
        return $this->count;
    }

    public function fieldCount(): int
    {
        return $this->fieldCount;
    }

    public function fieldName(int $index): string
    {
        return $this->names()[$index];
    }

    /**
     * 次の行（番号の添字）。もう無ければ null
     */
    public function fetchNum(): ?array
    {
        if ($this->position < $this->readCount) {
            return $this->rows[$this->position++];
        }
        $row = $this->statement ? $this->statement->fetch(PDO::FETCH_NUM) : false;
        if ($row === false) {
            return null;
        }
        if ($this->keepsRows) {
            $this->keep($row);
        }
        $this->readCount++;
        $this->position++;
        return $row;
    }

    public function fetchAssoc(): ?array
    {
        $row = $this->fetchNum();
        return $row === null ? null : array_combine($this->names(), $row);
    }

    /**
     * 番号と列名の両方を添字に持つ行。列ごとに「番号、列名」の順に並ぶ（DBAPI::getXML() がこの並びを使う）
     */
    public function fetchBoth(): ?array
    {
        $values = $this->fetchNum();
        if ($values === null) {
            return null;
        }
        $row = [];
        foreach ($this->names() as $i => $name) {
            // 番号と同じ名前の列（SELECT 'a' AS `1` など）が先に入っていれば、名前のほうを残す
            $row += [$i => $values[$i]];
            $row[$name] = $values[$i];
        }
        return $row;
    }

    public function fetchObject(): ?stdClass
    {
        $row = $this->fetchAssoc();
        return $row === null ? null : (object) $row;
    }

    /**
     * 次に読む行を決める（0 が先頭）。その行が無ければ false。
     * KEEP_BYTES を超えて読んだあとは、前の行には戻れない
     */
    public function seek(int $index): bool
    {
        if ($index < 0 || $this->count <= $index) {
            return false;
        }
        if ($index < $this->readCount && !$this->keepsRows) {
            throw new LogicException('This result is too large to rewind. Run the query again instead.');
        }
        $this->position = min($index, $this->readCount);
        while ($this->position < $index) {
            $this->fetchNum();
        }
        return true;
    }

    public function free(): void
    {
        if ($this->statement) {
            $this->statement->closeCursor();
        }
        $this->statement = null;
        $this->rows = [];
        $this->keptBytes = 0;
        $this->position = 0;
        $this->readCount = 0;
    }

    private function keep(array $row): void
    {
        // 値の長さに、配列と文字列そのものが使う分を足す
        $this->keptBytes += strlen(implode('', $row)) + 64 + 48 * $this->fieldCount;
        if ($this->keptBytes > self::KEEP_BYTES) {
            $this->keepsRows = false;
            $this->rows = [];
            return;
        }
        $this->rows[] = $row;
    }

    private function names(): array
    {
        if ($this->names === null) {
            $this->names = [];
            for ($i = 0; $i < $this->fieldCount; $i++) {
                $this->names[] = $this->statement->getColumnMeta($i)['name'];
            }
        }
        return $this->names;
    }
}
