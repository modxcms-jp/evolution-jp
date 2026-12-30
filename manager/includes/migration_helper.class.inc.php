<?php

require_once __DIR__ . '/retired_files.class.inc.php';

/**
 * マイグレーションの失敗。ログに残すコンテキストを持ち、ランナーが 1 回だけ記録する
 * （マイグレーション側はログせずに投げるだけでよい）
 */
class EvoMigrationException extends RuntimeException
{
    private $context;

    public function __construct($message, array $context = [], ?Throwable $previous = null)
    {
        parent::__construct($message, 0, $previous);
        $this->context = $context;
    }

    public function context(): array
    {
        return $this->context;
    }
}

/**
 * マイグレーションの関数に渡す補助。存在確認と、それに基づく変更だけを持つ（Schema Builder は作らない）。
 *
 * 表と列の名前、定義の文字列は、マイグレーションに書いた固定の文字列だけを渡す（リクエストの値は渡さない）。
 * 値は SQL を組み立てる直前に db()->escape() か (int) で安全化する。
 * 表が無いときの変更は何もしない（表を作るのは create_tables.sql だけ）。
 */
class EvoMigrationHelper
{
    /**
     * 接頭辞付きの完全な表名（バッククォート付き）
     */
    public function table($name): string
    {
        $this->assertName($name);
        return db()->getFullTableName($name);
    }

    /**
     * SQL を実行する。失敗したら EvoMigrationException を投げる。
     * 例外の文とログには SQL の先頭 200 文字までを入れる。設定の値や利用者のデータを含む SQL では、
     * $summary に値を含まない説明を渡すと、SQL の代わりにそれだけを出す
     */
    public function exec($sql, $summary = null)
    {
        $rs = db()->query($sql, false);
        if ($rs === false) {
            $shown = $summary !== null ? $summary : mb_strimwidth($sql, 0, 200, '...');
            $errno = (int)db()->getLastErrorNo();
            throw new EvoMigrationException(
                sprintf('SQL failed: %s (errno %d: %s)', $shown, $errno, db()->getLastError()),
                ['sql' => $shown, 'errno' => $errno]
            );
        }
        return $rs;
    }

    /**
     * SELECT / SHOW の結果を行の配列で返す
     */
    public function rows($sql, $summary = null): array
    {
        $rs = $this->exec($sql, $summary);
        $rows = [];
        if (db()->isResult($rs)) {
            while ($row = db()->getRow($rs, 'assoc')) {
                $rows[] = $row;
            }
            db()->freeResult($rs);
        }
        return $rows;
    }

    public function tableExists($table): bool
    {
        $this->assertName($table);
        return (bool)$this->rows(sprintf(
            "SELECT 1 FROM INFORMATION_SCHEMA.TABLES WHERE TABLE_SCHEMA='%s' AND TABLE_NAME='%s'",
            db()->escape(db()->config['dbase']),
            db()->escape(db()->config['table_prefix'] . $table)
        ));
    }

    public function columnExists($table, $column): bool
    {
        return $this->column($table, $column) !== null;
    }

    /**
     * INFORMATION_SCHEMA.COLUMNS の 1 行（COLUMN_NAME・COLUMN_TYPE・IS_NULLABLE・COLUMN_DEFAULT・EXTRA）。無ければ null
     */
    public function column($table, $column): ?array
    {
        $this->assertName($table);
        $this->assertName($column);
        $rows = $this->rows(sprintf(
            'SELECT COLUMN_NAME, COLUMN_TYPE, IS_NULLABLE, COLUMN_DEFAULT, EXTRA'
            . " FROM INFORMATION_SCHEMA.COLUMNS WHERE TABLE_SCHEMA='%s' AND TABLE_NAME='%s' AND COLUMN_NAME='%s'",
            db()->escape(db()->config['dbase']),
            db()->escape(db()->config['table_prefix'] . $table),
            db()->escape($column)
        ));
        return $rows[0] ?? null;
    }

    /**
     * 索引の情報。索引や表が無ければ null
     * ['columns' => 列(並び順), 'unique' => bool, 'type' => 'BTREE'|'FULLTEXT'|..., 'prefix' => 前置き長のある列があるか,
     *  'sub_part' => 前置き長（最後の前置き長のある列のもの。無ければ null）]
     */
    public function index($table, $index): ?array
    {
        if (!$this->tableExists($table)) {
            return null;
        }
        $rows = $this->rows(sprintf(
            "SHOW INDEX FROM %s WHERE Key_name='%s'",
            $this->table($table),
            db()->escape($index)
        ));
        if (!$rows) {
            return null;
        }
        usort($rows, function ($a, $b) {
            return (int)$a['Seq_in_index'] <=> (int)$b['Seq_in_index'];
        });
        $prefix = false;
        $subPart = null;
        foreach ($rows as $row) {
            if ($row['Sub_part'] !== null) {
                $prefix = true;
                $subPart = (int)$row['Sub_part'];
            }
        }
        return [
            'columns' => array_column($rows, 'Column_name'),
            'unique' => (int)$rows[0]['Non_unique'] === 0,
            'type' => strtoupper($rows[0]['Index_type']),
            'prefix' => $prefix,
            'sub_part' => $subPart,
        ];
    }

    /**
     * 列の全体に索引を付けられる長さか（表のエンジン・行の形式・文字セットで決まる索引の長さの上限と比べる）。
     * 文字セットは、今の列のものと utf8mb4（4 バイト）の長いほうで見積もる
     * （インストーラが続けて utf8mb4 へ変換するため。変換のあとで作れなくなる長さにしない）。
     *
     * @return array ['fits' => bool, 'bytes' => 必要なバイト数, 'limit' => 上限のバイト数, 'char_bytes' => 1 文字の最大バイト数,
     *                'engine' => 大文字, 'row_format' => 大文字, 'reason' => 作れないときの理由（作れるなら空）]。
     *                表か列が無ければ fits は true
     */
    public function fullIndexFits($table, $column, $chars): array
    {
        $result = [
            'fits' => true, 'bytes' => 0, 'limit' => 0, 'char_bytes' => 0,
            'engine' => '', 'row_format' => '', 'reason' => '',
        ];
        if (!$this->columnExists($table, $column)) {
            return $result;
        }
        $info = $this->tableInfo($table);
        $charset = $this->rows(sprintf(
            'SELECT cs.MAXLEN FROM INFORMATION_SCHEMA.COLUMNS c'
            . ' JOIN INFORMATION_SCHEMA.CHARACTER_SETS cs ON cs.CHARACTER_SET_NAME = c.CHARACTER_SET_NAME'
            . " WHERE c.TABLE_SCHEMA='%s' AND c.TABLE_NAME='%s' AND c.COLUMN_NAME='%s'",
            db()->escape(db()->config['dbase']),
            db()->escape(db()->config['table_prefix'] . $table),
            db()->escape($column)
        ));
        $engine = $info ? $info['ENGINE'] : '';
        $rowFormat = $info ? $info['ROW_FORMAT'] : '';
        $charBytes = max(4, $charset ? (int)$charset[0]['MAXLEN'] : 4);

        $limit = 1000; // MyISAM とその他
        $why = "{$engine} index key limit";
        if ($engine === 'INNODB') {
            if (in_array($rowFormat, ['DYNAMIC', 'COMPRESSED'], true)) {
                // ページの大きさの 3/16 まで（16KB 以上で 3072、8KB で 1536、4KB で 768）。変数が読めなければ 3072
                $limit = 3072;
                $pageSize = (int)$this->serverVariable('innodb_page_size');
                if ($pageSize > 0) {
                    $limit = min(3072, intdiv($pageSize * 3, 16));
                }
                $why = "InnoDB {$rowFormat} with a {$limit}-byte limit";
                // MySQL 5.6 / 5.7 初期は、変数が OFF だと行の形式が DYNAMIC でも 767 バイトまで
                if (in_array(strtoupper((string)$this->serverVariable('innodb_large_prefix')), ['OFF', '0'], true)) {
                    $limit = 767;
                    $why = "InnoDB {$rowFormat} with innodb_large_prefix=OFF";
                }
            } else {
                $limit = 767;
                $why = "InnoDB row format {$rowFormat}";
            }
        }
        $result['bytes'] = (int)$chars * $charBytes;
        $result['limit'] = $limit;
        $result['char_bytes'] = $charBytes;
        $result['engine'] = $engine;
        $result['row_format'] = $rowFormat;
        if ($result['bytes'] > $limit) {
            $result['fits'] = false;
            $result['reason'] = sprintf('%d characters x %d bytes = %d bytes exceeds the %d-byte limit (%s)', $chars, $charBytes, $result['bytes'], $limit, $why);
        }
        return $result;
    }

    /**
     * InnoDB の表を ROW_FORMAT=DYNAMIC にする（長い索引を付けられるようにする）。
     * COMPACT / REDUNDANT の InnoDB の表でなければ何もしない。サーバーが受け付けない（Antelope など）ときは、
     * 警告のログを残して false を返す（DYNAMIC にならなかったことは、呼び出し側が fullIndexFits() で見直す）。変えたら true
     */
    public function useDynamicRowFormat($table): bool
    {
        $info = $this->tableInfo($table);
        if (!$info || $info['ENGINE'] !== 'INNODB' || !in_array($info['ROW_FORMAT'], ['COMPACT', 'REDUNDANT'], true)) {
            return false;
        }
        // Antelope（MySQL 5.6 のファイル形式）では DYNAMIC にならないので、意味の無い表の作り直しをしない
        $fileFormat = $this->serverVariable('innodb_file_format');
        if ($fileFormat !== null && strcasecmp($fileFormat, 'Antelope') === 0) {
            $this->log('Could not change the row format to DYNAMIC', [
                'table' => $table,
                'error' => 'innodb_file_format is Antelope',
            ], 2);
            return false;
        }
        $rs = db()->query(sprintf('ALTER TABLE %s ROW_FORMAT=DYNAMIC', $this->table($table)), false);
        if ($rs === false) {
            $this->log('Could not change the row format to DYNAMIC', [
                'table' => $table,
                'errno' => (int)db()->getLastErrorNo(),
                'error' => db()->getLastError(),
            ], 2);
            return false;
        }
        // サーバーによっては、受け付けられなくても警告だけで元の形式のまま作り直す。読み直して確かめる
        $after = $this->tableInfo($table);
        if (!$after || !in_array($after['ROW_FORMAT'], ['DYNAMIC', 'COMPRESSED'], true)) {
            $this->log('The row format is not DYNAMIC after ALTER TABLE', [
                'table' => $table,
                'row_format' => $after ? $after['ROW_FORMAT'] : null,
            ], 2);
            return false;
        }
        return true;
    }

    /**
     * 表のエンジンと行の形式（大文字）。表が無ければ null
     */
    protected function tableInfo($table): ?array
    {
        $rows = $this->rows(sprintf(
            "SELECT ENGINE, ROW_FORMAT FROM INFORMATION_SCHEMA.TABLES WHERE TABLE_SCHEMA='%s' AND TABLE_NAME='%s'",
            db()->escape(db()->config['dbase']),
            db()->escape(db()->config['table_prefix'] . $table)
        ));
        if (!$rows) {
            return null;
        }
        return [
            'ENGINE' => strtoupper((string)$rows[0]['ENGINE']),
            'ROW_FORMAT' => strtoupper((string)$rows[0]['ROW_FORMAT']),
        ];
    }

    /**
     * 表の名前（TABLE_NAME）・照合順序（TABLE_COLLATION）・文字セット（CHARACTER_SET_NAME）を引く SELECT。
     * $where は INFORMATION_SCHEMA.TABLES（別名 t）への条件（値はエスケープ済みで渡す）
     *
     * 文字セットは INFORMATION_SCHEMA.COLLATIONS で引く。そこに載らない照合順序だけ、名前の最初の「_」までを
     * INFORMATION_SCHEMA.CHARACTER_SETS で引く。MariaDB 10.10 以降の文字セットに依らない照合順序は、
     * COLLATIONS に文字セットなしの名前（utf8mb4_uca1400_ai_ci は uca1400_ai_ci）で載るため。
     * 名前の頭だけで決めないのは、MySQL 8.0.28〜8.0.29 で照合順序が utf8_general_ci のまま、文字セットが utf8mb3 になるため
     */
    public static function tableCharsetQuery(string $where): string
    {
        return 'SELECT t.TABLE_NAME, t.TABLE_COLLATION, COALESCE(c.CHARACTER_SET_NAME, cs.CHARACTER_SET_NAME) AS CHARACTER_SET_NAME'
            . ' FROM INFORMATION_SCHEMA.TABLES t'
            . ' LEFT JOIN INFORMATION_SCHEMA.COLLATIONS c ON c.COLLATION_NAME = t.TABLE_COLLATION'
            . ' LEFT JOIN INFORMATION_SCHEMA.CHARACTER_SETS cs'
            . " ON cs.CHARACTER_SET_NAME = SUBSTRING_INDEX(t.TABLE_COLLATION, '_', 1)"
            . ' WHERE ' . $where;
    }

    /**
     * 表の文字セットと照合順序（文字セットの求め方は tableCharsetQuery()）。
     * 表が無ければ null。表があるのに文字セットを求められなければ例外
     *
     * @return array|null ['charset' => 文字セット, 'collation' => 照合順序]
     */
    public function tableCollation($table): ?array
    {
        $this->assertName($table);
        $rows = $this->rows(self::tableCharsetQuery(sprintf(
            "t.TABLE_SCHEMA='%s' AND t.TABLE_NAME='%s'",
            db()->escape(db()->config['dbase']),
            db()->escape(db()->config['table_prefix'] . $table)
        )));
        if (!$rows) {
            return null;
        }
        $collation = (string)$rows[0]['TABLE_COLLATION'];
        $charset = (string)$rows[0]['CHARACTER_SET_NAME'];
        if ($collation === '' || $charset === '') {
            throw new EvoMigrationException(
                sprintf('Failed to determine the character set of table %s (collation: %s).', $table, $collation ?: 'none'),
                ['table' => $table, 'collation' => $collation]
            );
        }
        return [
            'charset' => $this->assertName($charset),
            'collation' => $this->assertName($collation),
        ];
    }

    /**
     * 表の文字セットと照合順序を $source の表にそろえる（列も変換する）。
     * どちらかの表が無いか、もうそろっていれば何もしない。変えたら true
     */
    public function matchTableCollation($table, $source): bool
    {
        $current = $this->tableCollation($table);
        $target = $this->tableCollation($source);
        if (!$current || !$target || $current['collation'] === $target['collation']) {
            return false;
        }
        $this->exec(sprintf(
            'ALTER TABLE %s CONVERT TO CHARACTER SET %s COLLATE %s',
            $this->table($table),
            $target['charset'],
            $target['collation']
        ));
        $this->log('Changed the table collation', [
            'table' => $table,
            'from' => $current['collation'],
            'to' => $target['collation'],
        ]);
        return true;
    }

    /**
     * サーバー変数の値。変数が無ければ null
     */
    protected function serverVariable($name): ?string
    {
        $rows = $this->rows(sprintf("SHOW VARIABLES LIKE '%s'", db()->escape($name)));
        return $rows ? (string)$rows[0]['Value'] : null;
    }

    /**
     * 前置き長つきの索引にする。同じ列の前置き長つきの索引が、$length 以下の前置き長で既にあれば何もしない
     * （全体に付けられない環境で、今ある前置き長の索引を残すため）。作った・作り直したら true
     */
    public function addPrefixIndex($table, $name, $column, $length): bool
    {
        if (!$this->tableExists($table) || !$this->columnExists($table, $column)) {
            return false;
        }
        $current = $this->index($table, $name);
        if (
            $current
            && $current['columns'] === [$column]
            && !$current['unique']
            && $current['type'] === 'BTREE'
            && $current['sub_part'] !== null
            && $current['sub_part'] <= (int)$length
        ) {
            return false;
        }
        $parts = [];
        if ($current) {
            $parts[] = sprintf('DROP INDEX `%s`', $this->assertName($name));
        }
        $parts[] = sprintf('ADD INDEX `%s` (`%s`(%d))', $this->assertName($name), $this->assertName($column), (int)$length);
        $this->exec(sprintf('ALTER TABLE %s %s', $this->table($table), implode(', ', $parts)));
        return true;
    }

    /**
     * 索引の列（並び順）。索引や表が無ければ空
     */
    public function indexColumns($table, $index): array
    {
        $info = $this->index($table, $index);
        return $info ? $info['columns'] : [];
    }

    public function indexExists($table, $index): bool
    {
        return (bool)$this->indexColumns($table, $index);
    }

    public function primaryKey($table): array
    {
        return $this->indexColumns($table, 'PRIMARY');
    }

    /**
     * 列が無ければ足す。$definition は型以降（AFTER を含めてよい）。足したら true
     */
    public function addColumn($table, $column, $definition): bool
    {
        if (!$this->tableExists($table) || $this->columnExists($table, $column)) {
            return false;
        }
        $this->exec(sprintf(
            'ALTER TABLE %s ADD COLUMN `%s` %s',
            $this->table($table),
            $column,
            $definition
        ));
        return true;
    }

    /**
     * ロールの権限の列 `int(1) NOT NULL DEFAULT '0'` を足し、今あるロールに $value の値を入れる。
     * NULL 可で足し、NULL の行だけに値を入れてから最終形にするので、どこで止まっても流し直せば残りが行われ、
     * 入れたあとの値（利用者が外した 0）は書き換えない。列が NOT NULL なら何もしない。最終形にしたら true
     *
     * @param string $value 値を決める SQL の式（固定の文字列。例: '1'）
     */
    public function addRolePermissionColumn($column, $after, $value): bool
    {
        $current = $this->column('user_roles', $column);
        if ($current !== null && $current['IS_NULLABLE'] === 'NO') {
            return false;
        }
        if ($current === null) {
            $definition = sprintf('int(1) NULL DEFAULT NULL AFTER `%s`', $this->assertName($after));
            if (!$this->addColumn('user_roles', $column, $definition)) {
                return false;
            }
        }
        $this->exec(
            sprintf('UPDATE %1$s SET `%2$s`=%3$s WHERE `%2$s` IS NULL', $this->table('user_roles'), $this->assertName($column), $value),
            "UPDATE user_roles to allow {$column}"
        );
        return $this->modifyColumn('user_roles', $column, "int(1) NOT NULL DEFAULT '0'", 'int(1)', false, '0');
    }

    /**
     * 型・NULL 可否・既定値のどれかが最終形と違うときだけ MODIFY する。違って変えたら true
     *
     * @param string      $definition MODIFY COLUMN に渡す型以降の定義（COMMENT を含めてよい）
     * @param string      $type       最終形の COLUMN_TYPE（例: 'varchar(245)'）
     * @param bool        $nullable   最終形が NULL 可か
     * @param string|null $default    最終形の既定値（NULL が既定なら null）
     */
    public function modifyColumn($table, $column, $definition, $type, $nullable, $default): bool
    {
        if (!$this->tableExists($table)) {
            return false;
        }
        $current = $this->column($table, $column);
        if ($current === null) {
            return false;
        }

        $currentDefault = $current['COLUMN_DEFAULT'];
        if ($currentDefault !== null) {
            // MariaDB 10.2.7 以降は文字列の既定値を引用符つきで返し、NULL は文字列の NULL で返す
            if ($currentDefault === 'NULL' && $current['IS_NULLABLE'] === 'YES') {
                $currentDefault = null;
            } elseif (preg_match("/\\A'(.*)'\\z/s", $currentDefault, $m)) {
                $currentDefault = str_replace("''", "'", $m[1]);
            }
        }

        $same = $this->normalizeType($current['COLUMN_TYPE']) === $this->normalizeType($type)
            && ($current['IS_NULLABLE'] === 'YES') === (bool)$nullable
            && $currentDefault === ($default === null ? null : (string)$default);
        if ($same) {
            return false;
        }

        $this->exec(sprintf(
            'ALTER TABLE %s MODIFY COLUMN `%s` %s',
            $this->table($table),
            $column,
            $definition
        ));
        return true;
    }

    /**
     * 主キーを $columns にそろえる。外す操作と付ける操作を 1 本の ALTER にする。
     * $dropIndexes は同じ ALTER で、あれば外す索引。変えたら true
     */
    public function syncPrimaryKey($table, array $columns, array $dropIndexes = []): bool
    {
        if (!$this->tableExists($table)) {
            return false;
        }
        $parts = [];
        foreach ($dropIndexes as $index) {
            if ($this->indexExists($table, $index)) {
                $parts[] = sprintf('DROP INDEX `%s`', $this->assertName($index));
            }
        }
        $current = $this->primaryKey($table);
        if ($current !== $columns) {
            if ($current) {
                $parts[] = 'DROP PRIMARY KEY';
            }
            $parts[] = 'ADD PRIMARY KEY (' . $this->columnList($columns) . ')';
        }
        if (!$parts) {
            return false;
        }
        $this->exec(sprintf('ALTER TABLE %s %s', $this->table($table), implode(', ', $parts)));
        return true;
    }

    /**
     * 列の並び・一意か・種類（FULLTEXT か）・前置き長のあるなしが同じ索引が既にあれば何もしない。
     * 違えば既存を落として作り直す（UNIQUE にする前の重複は、呼び出し側が removeDuplicates() で除く）。変えたら true
     *
     * @param string $kind '' | 'UNIQUE' | 'FULLTEXT'
     */
    public function addIndex($table, $name, array $columns, $kind = ''): bool
    {
        if (!in_array($kind, ['', 'UNIQUE', 'FULLTEXT'], true)) {
            throw new InvalidArgumentException("Unknown index kind: {$kind}");
        }
        if (!$this->tableExists($table)) {
            return false;
        }
        $current = $this->index($table, $name);
        if (
            $current
            && $current['columns'] === $columns
            && $current['unique'] === ($kind === 'UNIQUE')
            && $current['type'] === ($kind === 'FULLTEXT' ? 'FULLTEXT' : 'BTREE')
            && !$current['prefix']
        ) {
            return false;
        }
        $this->assertName($name);
        $parts = [];
        if ($current) {
            $parts[] = sprintf('DROP INDEX `%s`', $name);
        }
        $parts[] = sprintf(
            'ADD %s `%s` (%s)',
            $kind === '' ? 'INDEX' : $kind . ' INDEX',
            $name,
            $this->columnList($columns)
        );
        $this->exec(sprintf('ALTER TABLE %s %s', $this->table($table), implode(', ', $parts)));
        return true;
    }

    public function dropIndexIfExists($table, $name): bool
    {
        if (!$this->indexExists($table, $name)) {
            return false;
        }
        $this->exec(sprintf(
            'ALTER TABLE %s DROP INDEX `%s`',
            $this->table($table),
            $this->assertName($name)
        ));
        return true;
    }

    public function dropColumnIfExists($table, $column): bool
    {
        if (!$this->tableExists($table) || !$this->columnExists($table, $column)) {
            return false;
        }
        $this->exec(sprintf(
            'ALTER TABLE %s DROP COLUMN `%s`',
            $this->table($table),
            $column
        ));
        return true;
    }

    public function dropTableIfExists($table): bool
    {
        if (!$this->tableExists($table)) {
            return false;
        }
        $this->exec('DROP TABLE ' . $this->table($table));
        return true;
    }

    /**
     * キーの列が同じ行を 1 行だけ残して消し、消した件数を返す（件数はログにも残す）。
     * 重複の組ごとに「残す行を決める → 組の行を消す → 残す行を入れ直す」で行い、一時の表は作らない。
     *
     * @param string $keepRule 残す行を決める ORDER BY の式（先頭の行を残す。例: 'priority ASC'）。
     *                         空なら、並べ替えずに読んだときの最後の行を残す（後の値で上書きしていく読み方に合わせる）
     */
    public function removeDuplicates($table, array $keyColumns, $keepRule = ''): int
    {
        if (!$this->tableExists($table)) {
            return 0;
        }
        $fullTable = $this->table($table);
        $keys = $this->columnList($keyColumns);
        $groups = $this->rows(
            "SELECT {$keys} FROM {$fullTable} GROUP BY {$keys} HAVING COUNT(*) > 1"
        );

        $removed = 0;
        foreach ($groups as $group) {
            $conditions = [];
            foreach ($keyColumns as $column) {
                $conditions[] = sprintf('`%s`<=>%s', $column, $this->literal($group[$column]));
            }
            $where = implode(' AND ', $conditions);

            $order = $keepRule === '' ? '' : ' ORDER BY ' . $keepRule;
            $rows = $this->rows(
                "SELECT * FROM {$fullTable} WHERE {$where}{$order}",
                "SELECT rows of a duplicate group in {$table}"
            );
            if (!$rows) {
                continue;
            }
            $keep = $keepRule === '' ? end($rows) : $rows[0];

            $fields = [];
            $values = [];
            foreach ($keep as $name => $value) {
                $fields[] = "`{$name}`";
                $values[] = $this->literal($value);
            }

            // InnoDB では、消したあとの入れ直しが失敗しても行を失わない（MyISAM では戻せない）
            $this->exec('START TRANSACTION');
            try {
                $this->exec("DELETE FROM {$fullTable} WHERE {$where}", "DELETE a duplicate group from {$table}");
                $this->exec(
                    sprintf(
                        'INSERT INTO %s (%s) VALUES (%s)',
                        $fullTable,
                        implode(',', $fields),
                        implode(',', $values)
                    ),
                    "INSERT the kept row into {$table}"
                );
                $this->exec('COMMIT');
            } catch (Throwable $e) {
                db()->query('ROLLBACK', false);
                throw $e;
            }
            $removed += count($rows) - 1;
        }

        if ($removed) {
            $this->log('Removed duplicate rows', [
                'table' => $table,
                'key' => $keyColumns,
                'removed' => $removed,
            ], 2);
        }
        return $removed;
    }

    /**
     * システム設定の読み書き。evo()->config や regOption() を使わず、system_settings を直接読み書きする
     * （インストーラ・CLI・管理画面のどこから呼んでも同じに動かすため）。
     * 同じ名前の行が複数あるときは、今のコードの読み方に合わせて最後の行の値を返す
     */
    public function setting($name, $default = null)
    {
        $rows = $this->rows(
            sprintf(
                "SELECT setting_value FROM %s WHERE setting_name='%s'",
                $this->table('system_settings'),
                db()->escape($name)
            ),
            "SELECT setting {$name}"
        );
        return $rows ? $rows[count($rows) - 1]['setting_value'] : $default;
    }

    public function hasSetting($name): bool
    {
        return (bool)$this->rows(sprintf(
            "SELECT 1 FROM %s WHERE setting_name='%s'",
            $this->table('system_settings'),
            db()->escape($name)
        ));
    }

    public function saveSetting($name, $value): void
    {
        if ($this->hasSetting($name)) {
            $this->exec(
                sprintf(
                    "UPDATE %s SET setting_value=%s WHERE setting_name='%s'",
                    $this->table('system_settings'),
                    $this->literal($value),
                    db()->escape($name)
                ),
                "UPDATE setting {$name}"
            );
            return;
        }
        $this->exec(
            sprintf(
                "INSERT INTO %s (setting_name, setting_value) VALUES ('%s', %s)",
                $this->table('system_settings'),
                db()->escape($name),
                $this->literal($value)
            ),
            "INSERT setting {$name}"
        );
    }

    public function deleteSetting($name): bool
    {
        if (!$this->hasSetting($name)) {
            return false;
        }
        $this->exec(sprintf(
            "DELETE FROM %s WHERE setting_name='%s'",
            $this->table('system_settings'),
            db()->escape($name)
        ));
        return true;
    }

    /**
     * 全ロールの権限を、権限の依存の表（ManagerAPI の PERMISSION_DEPENDENCIES）に合わせる（足さずに外す。#1357）。
     * ロールごとに UPDATE の直後にシステムログ（警告）へ残し（途中で失敗して流し直しても、先に外したロールの知らせが残る）、
     * 外したロールの一覧を返す。設定 role_permission_removals への書き方は、呼ぶマイグレーションが決める。
     * 列の無い権限は 0 とみなされるだけなので、外す対象にしない
     *
     * @return array<int, array{id: int, name: string, removed: string[]}>
     */
    public function removeUnmetRolePermissions(): array
    {
        if (!$this->tableExists('user_roles')) {
            return [];
        }
        $removals = [];
        foreach ($this->rows(sprintf('SELECT * FROM %s ORDER BY id', $this->table('user_roles'))) as $row) {
            $result = manager()->normalizeRolePermissions($row);
            $removed = array_values(array_filter($result['removed'], static function ($permission) use ($row) {
                return array_key_exists($permission, $row);
            }));
            if (!$removed) {
                continue;
            }
            $set = [];
            foreach ($removed as $permission) {
                $set[] = sprintf('`%s`=0', $this->assertName($permission));
            }
            $this->exec(
                sprintf('UPDATE %s SET %s WHERE id=%d', $this->table('user_roles'), implode(', ', $set), (int)$row['id']),
                'UPDATE the role permissions that lack the permissions they need'
            );
            $removal = ['id' => (int)$row['id'], 'name' => (string)$row['name'], 'removed' => $removed];
            $removals[] = $removal;
            $this->log('Removed role permissions that lack the permissions they need', ['roles' => [$removal]], 2);
        }
        return $removals;
    }

    /**
     * 配布から外したファイル（EvoRetiredFiles の一覧）を消し、結果をログに残す。消せなかったファイルは警告で知らせる
     * （残っているあいだは、設定の確認の画面も知らせる）。2 回目は何もしない。消したファイルがあれば true
     */
    public function removeRetiredFiles($group): bool
    {
        $result = EvoRetiredFiles::remove($group);
        if ($result['removed']) {
            $this->log('Removed files that are no longer distributed', [
                'group' => $group,
                'count' => count($result['removed']),
                'folder_kept' => $result['kept'],
            ]);
        }
        if ($result['failed']) {
            $this->log('Could not remove files that are no longer distributed. Delete them by hand', [
                'group' => $group,
                'files' => $result['failed'],
            ], 2);
        }
        return (bool)$result['removed'];
    }

    /**
     * @param int $type 1 = 情報、2 = 警告、3 = エラー
     */
    public function log($message, array $context = [], $type = 1): void
    {
        evo()->logEvent(0, $type, $message, 'Migration', $context);
    }

    private function assertName($name)
    {
        if (!is_string($name) || !preg_match('/\A[A-Za-z0-9_]+\z/', $name)) {
            throw new InvalidArgumentException('Invalid identifier: ' . var_export($name, true));
        }
        return $name;
    }

    private function columnList(array $columns): string
    {
        $list = [];
        foreach ($columns as $column) {
            $list[] = '`' . $this->assertName($column) . '`';
        }
        return implode(', ', $list);
    }

    private function literal($value): string
    {
        return $value === null ? 'NULL' : "'" . db()->escape((string)$value) . "'";
    }

    /**
     * MySQL 8.0.19 以降は整数型の表示幅を返さないので、比べるときは幅を除く
     */
    private function normalizeType($type): string
    {
        return preg_replace('/\A(tinyint|smallint|mediumint|int|bigint)\(\d+\)/', '$1', strtolower((string)$type));
    }
}
