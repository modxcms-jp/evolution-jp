<?php

// db()（DBAPI）の戻り値の回帰テスト。型・並び・終わりの値・エスケープ・エラー番号を、記録した期待値と比べる。
//   docker exec -w /var/www/html <名前>-app php .github/validation/db-regression.php [--update]
//
//   --update  期待値（db-regression/expected.json）を今の結果で書き直す
//
// 検証環境のサイトの DB に、名前が dbreg_ で始まる表を作り、終わったら消す。
// 期待値は PHP と DB の版によらず 1 つ。版で変わる値（エラーの文など）は記録しない。
// 失敗が 1 件でもあれば終了コード 1 を返す
if (PHP_SAPI !== 'cli') {
    exit('CLI only.');
}

define('EVO_CLI', true);
define('MODX_API_MODE', true);
require dirname(__DIR__, 2) . '/manager/includes/cli/bootstrap.php';

const DBREG_EXPECTED = __DIR__ . '/db-regression/expected.json';
const DBREG_TABLE = '[+prefix+]dbreg_types';
const DBREG_KEYS = '[+prefix+]dbreg_keys';

// JSON にできる形にする。バイト列（UTF-8 でない文字列）は 16 進で表す
function dbreg_plain($value)
{
    if (is_string($value) && !preg_match('//u', $value)) {
        return ['hex' => bin2hex($value)];
    }
    if (is_object($value)) {
        return ['object' => get_class($value), 'values' => dbreg_plain(get_object_vars($value))];
    }
    if (is_array($value)) {
        // 並びも比べるので、キーと値の組にする（JSON のオブジェクトは数字のキーの扱いが変わる）
        $pairs = [];
        foreach ($value as $key => $item) {
            $pairs[] = [$key, dbreg_plain($item)];
        }
        return ['array' => $pairs];
    }
    return $value;
}

// 結果の代わりに、真偽値か結果のオブジェクトかだけを返す
function dbreg_kind($rs)
{
    return is_object($rs) ? 'result' : $rs;
}

function dbreg_setup(): void
{
    $engine = 'ENGINE=InnoDB DEFAULT CHARSET=utf8mb4';
    dbreg_must(sprintf('DROP TABLE IF EXISTS %s', DBREG_TABLE));
    dbreg_must(sprintf('DROP TABLE IF EXISTS %s', DBREG_KEYS));
    dbreg_must(sprintf(
        'CREATE TABLE %s (id INT NOT NULL AUTO_INCREMENT PRIMARY KEY, c_int INT, c_big BIGINT UNSIGNED, c_dec DECIMAL(10,3),'
        . ' c_float FLOAT, c_double DOUBLE, c_bit BIT(10), c_date DATE, c_datetime DATETIME, c_bin VARBINARY(20), c_text TEXT) %s',
        DBREG_TABLE,
        $engine
    ));
    dbreg_must(sprintf(
        'INSERT INTO %s VALUES'
        . " (1, -5, 18446744073709551615, 12.500, 1.5, 0.1, b'1000000001', '2026-12-28', '2026-12-28 01:02:03', x'00ff27', 'one'),"
        . " (2, 0, 0, 0, 0, 0, b'0', NULL, NULL, '', ''),"
        . ' (3, NULL, NULL, NULL, NULL, NULL, NULL, NULL, NULL, NULL, NULL)',
        DBREG_TABLE
    ));
    dbreg_must(sprintf(
        'CREATE TABLE %s (id INT NOT NULL AUTO_INCREMENT PRIMARY KEY, name VARCHAR(191) NOT NULL UNIQUE, val TEXT) %s',
        DBREG_KEYS,
        $engine
    ));
}

function dbreg_must(string $sql)
{
    $rs = db()->query(db()->replaceFullTableName($sql), false);
    if (!$rs) {
        throw new RuntimeException(db()->getLastError() . "\n" . $sql);
    }
    return $rs;
}

// SQL を流し、結果の種類とエラー番号を返す
function dbreg_try(string $sql): array
{
    $rs = db()->query(db()->replaceFullTableName($sql), false);
    return ['result' => dbreg_kind($rs), 'errno' => db()->getLastErrorNo(), 'has_message' => db()->getLastError() !== ''];
}

function dbreg_all(string $mode): array
{
    $rs = db()->select('*', DBREG_TABLE, '', 'id');
    $rows = [];
    for ($i = 0; $i < 3; $i++) {
        $rows[] = db()->getRow($rs, $mode);
    }
    return ['rows' => $rows, 'after_end' => db()->getRow($rs, $mode), 'again' => db()->getRow($rs, $mode)];
}

// 例外になればそのエラー番号、ならなければ戻り値
function dbreg_catch(callable $work)
{
    try {
        return $work();
    } catch (EvoDbException $e) {
        return ['code' => $e->getCode()];
    }
}

function dbreg_roundtrip(string $value): array
{
    dbreg_must(sprintf('DELETE FROM %s', DBREG_KEYS));
    $id = db()->insert(db()->escape(['name' => 'rt', 'val' => $value]), DBREG_KEYS);
    $stored = db()->getValue('val', DBREG_KEYS, "id='{$id}'");
    db()->update(db()->escape(['val' => $value . '!']), DBREG_KEYS, where('id', '=', $id));
    return [
        'escaped' => db()->escape($value),
        'insert' => $stored === $value,
        'update' => db()->getValue('val', DBREG_KEYS, "id='{$id}'") === $value . '!',
        'where' => db()->count(db()->select('id', DBREG_KEYS, where('val', '=', db()->escape($value . '!')))),
    ];
}

function dbreg_cases(): array
{
    $cases = [];
    foreach (['assoc', 'num', 'both', 'object'] as $mode) {
        $cases["row-{$mode}"] = static function () use ($mode) {
            return dbreg_all($mode);
        };
    }
    $cases['row-duplicate-names'] = static function () {
        $sql = "SELECT 1 AS a, 2 AS b, 'x' AS a";
        return [
            'assoc' => db()->getRow($sql, 'assoc'),
            'num' => db()->getRow($sql, 'num'),
            'both' => db()->getRow($sql, 'both'),
            'object' => db()->getRow($sql, 'object'),
        ];
    };
    // 番号だけの列名は、番号の添字と重なる
    $cases['row-numeric-names'] = static function () {
        $sql = "SELECT 'a' AS `1`, 'b' AS `0`, 'c' AS `x`";
        return [
            'assoc' => db()->getRow($sql, 'assoc'),
            'num' => db()->getRow($sql, 'num'),
            'both' => db()->getRow($sql, 'both'),
            'object' => db()->getRow($sql, 'object'),
        ];
    };
    $cases['row-expressions'] = static function () {
        return db()->getRow("SELECT 1+1 AS i, 1.50 AS d, 1e3 AS f, NULL AS n, COUNT(*) AS c, SUM(id) AS s, AVG(id) AS a FROM "
            . db()->replaceFullTableName(DBREG_TABLE));
    };
    // 桁の多い小数と、指数の表し方
    $cases['row-doubles'] = static function () {
        dbreg_must('INSERT INTO ' . DBREG_TABLE . ' (id, c_float, c_double) VALUES (4, 0.1234567, 0.1234567890123456), (5, 1e20, 1e20), (6, 1e-7, -1e-7), (7, 16777216, 123456789012345680)');
        return [
            'columns' => db()->getRows(db()->select('c_float,c_double', DBREG_TABLE, 'id>3', 'id'), 'num'),
            'expressions' => db()->getRow("SELECT 0.1e0 + 0.2e0 AS a, 1e0/3 AS b, SUM(c_text) AS c, 1e15 AS d FROM " . db()->replaceFullTableName(DBREG_TABLE) . ' WHERE id=2', 'num'),
        ];
    };
    $cases['seek'] = static function () {
        $rs = db()->select('id', DBREG_TABLE, '', 'id');
        $out = ['first' => db()->getValue($rs), 'count' => db()->count($rs)];
        $out['seek0'] = db()->dataSeek($rs, 0);
        $out['rewound'] = [db()->getValue($rs), db()->getValue($rs)];
        $out['seek2'] = db()->dataSeek($rs, 2);
        $out['last'] = db()->getValue($rs);
        $out['end'] = db()->getRow($rs);
        $out['seek1'] = db()->dataSeek($rs, 1);
        $out['second'] = db()->getRow($rs, 'both');
        $out['out_of_range'] = db()->dataSeek($rs, 3);
        $out['count_after'] = db()->count($rs);
        return $out;
    };
    $cases['seek-forward-first'] = static function () {
        $rs = db()->select('id', DBREG_TABLE, '', 'id');
        return [db()->dataSeek($rs, 1), db()->getValue($rs), db()->dataSeek($rs, 0), db()->getValue($rs)];
    };
    // 大きい結果は、最後まで読める。読み終えた行に戻ろうとしたら、違う行を返さずに例外にする
    $cases['seek-large'] = static function () {
        $rs = db()->query('SELECT a.id, REPEAT(a.id, 1000000) AS v FROM (' . implode(' UNION ALL ', array_map(static function ($i) {
            return "SELECT {$i} AS id";
        }, range(1, 9))) . ') AS a ORDER BY a.id');
        $ids = [];
        while ($row = db()->getRow($rs)) {
            $ids[] = $row['id'] . ':' . strlen($row['v']);
        }
        try {
            $rewound = db()->dataSeek($rs, 0);
        } catch (LogicException $e) {
            $rewound = get_class($e);
        }
        return ['ids' => $ids, 'rewound' => $rewound, 'out_of_range' => db()->dataSeek($rs, 9)];
    };
    // 廃止した名前は、黙って null にせず例外にする
    $cases['removed-properties'] = static function () {
        $out = [];
        foreach ([
            'conn' => static function () {
                return db()->conn;
            },
            'num_rows' => static function () {
                return db()->query('SELECT 1')->num_rows;
            },
            'isset' => static function () {
                return isset(db()->query('SELECT 1')->num_rows);
            },
            'foreach' => static function () {
                foreach (db()->query('SELECT 1') as $row) {
                    return $row;
                }
                return 'empty';
            },
        ] as $name => $read) {
            try {
                $out[$name] = $read();
            } catch (LogicException $e) {
                $out[$name] = $e->getMessage();
            }
        }
        return $out;
    };
    $cases['empty-result'] = static function () {
        $rs = db()->select('*', DBREG_TABLE, 'id=99');
        return [
            'kind' => dbreg_kind($rs),
            'count' => db()->count($rs),
            'fields' => db()->numFields($rs),
            'row' => db()->getRow($rs),
            'rows' => db()->getRows($rs),
            'array' => db()->makeArray($rs),
            'value' => db()->getValue($rs),
            'seek' => db()->dataSeek($rs, 0),
        ];
    };
    $cases['helpers'] = static function () {
        $sql = db()->replaceFullTableName('SELECT id, c_int, c_text FROM ' . DBREG_TABLE . ' ORDER BY id');
        return [
            'names' => db()->getColumnNames($sql),
            'column' => db()->getColumn('id', $sql),
            'rows' => db()->getRows($sql, 'num'),
            'array' => db()->makeArray(db()->query($sql)),
            'xml' => db()->getXML($sql),
            'object' => db()->getObject('dbreg_types', 'id=1'),
            'object_none' => db()->getObject('dbreg_types', 'id=99'),
            'object_sql' => db()->getObjectSql($sql),
            'objects' => db()->getObjects('dbreg_types', 'id<3', 'id DESC'),
            'exists' => [db()->tableExists(DBREG_TABLE), db()->tableExists('[+prefix+]dbreg_none')],
            'field_exists' => [db()->fieldExists('c_int', DBREG_TABLE), db()->fieldExists('c_none', DBREG_TABLE)],
            'grid' => db()->getHTMLGrid($sql, ['columns' => 'ID,Int,Text']),
        ];
    };
    // 値を分けて渡す書き方。値がそのまま往復し、SQL として読まれない
    // 1 行ずつ読む。途中でやめたあとも、失敗したあとも、次の SQL を実行できる
    $cases['stream'] = static function () {
        $out = ['rows' => iterator_to_array(db()->stream('SELECT * FROM ' . DBREG_TABLE . ' ORDER BY id'), false)];
        foreach (db()->stream('SELECT id FROM ' . DBREG_TABLE . ' ORDER BY id') as $row) {
            $out['first'] = $row;
            break;
        }
        $out['after_break'] = db()->getValue('SELECT 5');
        $out['failure'] = dbreg_catch(static function () {
            foreach (db()->stream('SELECT missing FROM ' . DBREG_TABLE) as $row) {
                return $row;
            }
            return 'no error';
        });
        $out['after_failure'] = db()->getValue('SELECT 6');
        $out['count_after'] = db()->count(db()->select('id', DBREG_TABLE));
        // 60MB の結果を読むあいだ、使うメモリは 10MB も増えない
        $before = memory_get_usage();
        $used = $read = 0;
        foreach (db()->stream("SELECT REPEAT('x', 1000000) AS v FROM information_schema.columns LIMIT 60") as $row) {
            $read += strlen($row['v']);
            $used = max($used, memory_get_usage() - $before);
        }
        $out['large'] = ['read' => $read, 'small_memory' => $used < 10000000];
        return $out;
    };
    // 読んでいる途中で接続が切れたら、読めた分で終わらずに例外になる
    $cases['stream-lost'] = static function () {
        $id = (int) db()->getValue('SELECT CONNECTION_ID()');
        $other = new DBAPI(db()->hostname, db()->dbase, db()->username, db()->password, db()->table_prefix);
        $other->connect();
        $read = 0;
        $lost = dbreg_catch(static function () use ($id, $other, &$read) {
            foreach (db()->stream("SELECT REPEAT('x', 1000000) AS v FROM information_schema.columns LIMIT 200") as $row) {
                if ($read++ === 0) {
                    $other->query("KILL {$id}", false);
                }
            }
            return 'no error';
        });
        db()->disconnect();
        db()->connect();
        dbreg_must("SET SESSION sql_mode='STRICT_TRANS_TABLES'");
        return ['exception' => $lost !== 'no error', 'all_rows' => $read === 200, 'again' => db()->getValue('SELECT 7')];
    };
    $cases['run'] = static function () {
        $out = [
            'rows' => db()->run('SELECT id, c_int, c_big, c_dec, c_bit, c_datetime, c_bin, c_text FROM ' . DBREG_TABLE . ' WHERE id < ? ORDER BY id LIMIT ?', [3, 2]),
            'none' => db()->run('SELECT id FROM ' . DBREG_TABLE . ' WHERE c_text = ?', ["' OR 1=1 -- "]),
            'types' => db()->run('SELECT ? AS n, ? AS b, ? AS s, ? AS q', [null, true, 'x', "a'b\\c?😀"]),
            'update' => db()->run('UPDATE ' . DBREG_TABLE . ' SET c_text = ? WHERE id = ?', ['two', 2]),
            'affected' => db()->getAffectedRows(),
        ];
        foreach ([
            'unknown_column' => ['SELECT c_none FROM ' . DBREG_TABLE, []],
            'missing_value' => ['SELECT id FROM ' . DBREG_TABLE . ' WHERE id = ?', []],
            'extra_value' => ['SELECT id FROM ' . DBREG_TABLE . ' WHERE id IN (?)', [1, 2]],
            'array' => ['SELECT ?', [[1]]],
        ] as $name => [$sql, $values]) {
            try {
                $out[$name] = db()->run($sql, $values);
            } catch (EvoDbException $e) {
                // 値の数が合わないときの番号は、PHP の版で変わる
                $out[$name] = in_array($name, ['missing_value', 'extra_value'], true) ? 'exception' : ['code' => $e->getCode()];
            }
        }
        // 失敗のあとも、今までの書き方がそのまま使える
        $out['after'] = db()->getValue('SELECT 7');
        return $out;
    };
    $cases['table'] = static function () {
        $keys = db()->table('dbreg_keys');
        $values = ["it's \"q\" `b`", 'a\\b\\\'', '😀', '', '0', "' OR 1=1 -- "];
        db()->table('dbreg_keys')->whereAll()->delete();
        $ids = [];
        foreach ($values as $i => $value) {
            $ids[] = db()->table('dbreg_keys')->insert(['name' => "k{$i}", 'val' => $value]);
        }
        $out = ['ids' => $ids === range($ids[0], $ids[0] + 5), 'stored' => db()->table('dbreg_keys')->orderBy('id')->column('val') === $values];
        foreach ($values as $i => $value) {
            $out['found'][] = db()->table('dbreg_keys')->where('val', $value)->column('name');
        }
        // 整数の 0 を渡しても、数字で始まらない文字列には一致しない
        $out['zero'] = db()->table('dbreg_keys')->where('val', 0)->column('name');
        $out['in'] = db()->table('dbreg_keys')->whereIn('name', ['k1', 'k3', 'none'])->orderBy('name', 'desc')->column('name');
        $out['in_empty'] = db()->table('dbreg_keys')->whereIn('name', [])->get();
        $out['not_in'] = db()->table('dbreg_keys')->whereNotIn('name', ['k1', 'k3'])->count();
        $out['like'] = db()->table('dbreg_keys')->where('name', 'like', 'k%')->orderBy('name')->limit(2)->offset(1)->column('name');
        $out['first'] = db()->table('dbreg_keys')->orderBy('name')->first(['name']);
        $out['first_none'] = db()->table('dbreg_keys')->where('name', 'none')->first();
        $out['value'] = [$keys->where('name', 'k4')->value('val'), db()->table('dbreg_keys')->where('name', 'none')->value('val')];
        $out['exists'] = [$keys->exists(), db()->table('dbreg_keys')->where('name', 'none')->exists()];
        $out['update'] = [$keys->update(['val' => null]), $keys->update(['val' => null])];
        $out['null'] = [db()->table('dbreg_keys')->where('val', null)->column('name'), db()->table('dbreg_keys')->where('val', '!=', null)->count()];
        $out['delete'] = [$keys->delete(), db()->table('dbreg_keys')->count()];
        return $out;
    };
    $cases['two-results'] = static function () {
        $a = db()->select('id', DBREG_TABLE, '', 'id');
        $first = db()->getValue($a);
        $b = db()->select('id', DBREG_TABLE, '', 'id DESC');
        return [$first, db()->getValue($b), db()->getValue($a), db()->getValue($b)];
    };
    $cases['free-result'] = static function () {
        $rs = db()->select('id', DBREG_TABLE, '', 'id');
        db()->getRow($rs);
        db()->freeResult($rs);
        return db()->getValue('SELECT 7');
    };
    foreach ([
        'plain' => 'abc',
        'quotes' => "it's \"q\" `b`",
        'backslash' => 'a\\b\\\'c\\',
        'control' => "nul\0 cr\r lf\n sub\x1a tab\t",
        'multibyte' => '表示 𠮷野家 😀',
        'placeholders' => 'a ? b :name ::x ?? \'?\' :1',
        'percent' => '100% %s %d _',
        'comment' => '-- x # y /* z */ ; SELECT 1',
        'empty' => '',
    ] as $name => $value) {
        $cases["roundtrip-{$name}"] = static function () use ($value) {
            return dbreg_roundtrip($value);
        };
    }
    $cases['escape-types'] = static function () {
        return [
            'null' => db()->escape(null),
            'int' => db()->escape(12),
            'float' => db()->escape(1.5),
            'true' => db()->escape(true),
            'false' => db()->escape(false),
            'empty_array' => db()->escape([]),
            'nested' => db()->escape(['a' => "x'y", 'b' => [null, 3, "\\"]]),
        ];
    };
    $cases['escape-no-backslash'] = static function () {
        dbreg_must("SET SESSION sql_mode='STRICT_TRANS_TABLES,NO_BACKSLASH_ESCAPES'");
        try {
            $value = "a'b\"c\\d";
            return ['escaped' => db()->escape($value), 'roundtrip' => db()->getValue("SELECT '" . db()->escape($value) . "'") === $value];
        } finally {
            dbreg_must("SET SESSION sql_mode='STRICT_TRANS_TABLES'");
        }
    };
    $cases['write-results'] = static function () {
        $keys = db()->replaceFullTableName(DBREG_KEYS);
        dbreg_must("TRUNCATE TABLE {$keys}");
        $out = [];
        $out['insert'] = [db()->insert(['name' => 'a', 'val' => '1'], DBREG_KEYS), db()->getAffectedRows(), db()->getInsertId()];
        $out['insert_null'] = [db()->insert(['name' => 'n', 'val' => null], DBREG_KEYS), db()->getValue("SELECT val FROM {$keys} WHERE name='n'")];
        $out['insert_two'] = [dbreg_kind(db()->query("INSERT INTO {$keys} (name,val) VALUES ('b','2'),('c','3')")), db()->getAffectedRows(), db()->getInsertId()];
        $out['ignore_new'] = [db()->insert_ignore(['name' => 'd', 'val' => '4'], DBREG_KEYS), db()->getAffectedRows()];
        $out['ignore_dup'] = [db()->insert_ignore(['name' => 'd', 'val' => '5'], DBREG_KEYS), db()->getAffectedRows()];
        $out['replace_dup'] = [db()->replace(['name' => 'd', 'val' => '6'], DBREG_KEYS), db()->getAffectedRows()];
        $out['insert_select'] = [db()->insert('name,val', DBREG_KEYS, "CONCAT(name,'x'),val", DBREG_KEYS, "name='a'"), db()->getAffectedRows()];
        $out['update_change'] = [db()->update(['val' => '9'], DBREG_KEYS, "name IN ('a','b')"), db()->getAffectedRows()];
        $out['update_same'] = [db()->update(['val' => '9'], DBREG_KEYS, "name IN ('a','b')"), db()->getAffectedRows()];
        $out['update_none'] = [db()->update(['val' => '9'], DBREG_KEYS, "name='zz'"), db()->getAffectedRows()];
        $out['insert_id_after_update'] = db()->getInsertId();
        $out['save_insert'] = db()->save(['name' => 's', 'val' => '1'], DBREG_KEYS, "name='s'") > 0;
        $out['save_update'] = db()->save(['val' => '2'], DBREG_KEYS, "name='s'");
        $out['select_affected'] = [dbreg_kind(db()->query("SELECT * FROM {$keys}")), db()->getAffectedRows() === db()->count(db()->query("SELECT * FROM {$keys}"))];
        $out['delete'] = [db()->delete(DBREG_KEYS, "name IN ('a','b')"), db()->getAffectedRows()];
        $out['truncate'] = db()->truncate(DBREG_KEYS);
        $out['set'] = dbreg_kind(db()->query('SET @dbreg=1'));
        $out['optimize'] = dbreg_kind(db()->optimize(DBREG_KEYS));
        return $out;
    };
    $cases['transaction'] = static function () {
        $keys = db()->replaceFullTableName(DBREG_KEYS);
        dbreg_must("DELETE FROM {$keys}");
        dbreg_must('START TRANSACTION');
        dbreg_must("INSERT INTO {$keys} (name) VALUES ('t')");
        $inside = db()->getValue("SELECT COUNT(*) FROM {$keys}");
        dbreg_must('ROLLBACK');
        dbreg_must('START TRANSACTION');
        dbreg_must("INSERT INTO {$keys} (name) VALUES ('u')");
        dbreg_must('COMMIT');
        return [$inside, db()->getColumn('name', "SELECT name FROM {$keys}")];
    };
    $cases['errors'] = static function () {
        $table = DBREG_TABLE;
        $keys = DBREG_KEYS;
        dbreg_must("DELETE FROM {$keys}");
        dbreg_must("INSERT INTO {$keys} (name) VALUES ('dup')");
        return [
            'syntax' => dbreg_try('SELEC 1'),
            'no_column' => dbreg_try("SELECT c_none FROM {$table}"),
            'no_table' => dbreg_try('SELECT 1 FROM [+prefix+]dbreg_none'),
            'duplicate' => dbreg_try("INSERT INTO {$keys} (name) VALUES ('dup')"),
            'add_column' => dbreg_try("ALTER TABLE {$table} ADD COLUMN c_int INT"),
            'null' => dbreg_try("INSERT INTO {$keys} (name) VALUES (NULL)"),
            // 行を読む途中で起きるエラー
            'while_reading' => dbreg_try("SELECT (SELECT id FROM {$table}) AS v"),
            'cleared' => dbreg_try('SELECT 1'),
        ];
    };
    // エラーは、次に SQL を流すまで読める（間に escape() などを挟んでも消えない）
    $cases['error-kept'] = static function () {
        $error = static function () {
            return [db()->getLastErrorNo(), db()->getLastError() !== ''];
        };
        dbreg_must('INSERT INTO ' . DBREG_KEYS . " (name) VALUES ('dup')");
        $out = [];
        db()->query(db()->replaceFullTableName('INSERT INTO ' . DBREG_KEYS . " (name) VALUES ('dup')"), false);
        $out['affected'] = db()->getAffectedRows();
        db()->escape("a'b");
        db()->getVersion();
        db()->getInsertId();
        $out['query'] = $error();
        db()->getValue('SELECT 1');
        $out['next_query'] = $error();
        // messageQuit() は、error_reporting の設定が 0 のとき止まらずに戻る
        $saved = evo()->error_reporting;
        evo()->error_reporting = 0;
        try {
            $out['insert_result'] = db()->insert(['name' => 'dup'], DBREG_KEYS);
            $out['insert'] = $error();
        } finally {
            evo()->error_reporting = $saved;
        }
        return $out;
    };
    // 1 回の query() では 1 文しか実行しない
    $cases['multi-statement'] = static function () {
        $keys = DBREG_KEYS;
        dbreg_must("DELETE FROM {$keys}");
        dbreg_must("INSERT INTO {$keys} (name) VALUES ('keep')");
        return [
            'select' => dbreg_try("SELECT 1; DELETE FROM {$keys}"),
            'write' => dbreg_try("INSERT INTO {$keys} (name) VALUES ('x'); DELETE FROM {$keys}"),
            'names' => db()->getColumn('name', db()->replaceFullTableName("SELECT name FROM {$keys}")),
            'trailing' => dbreg_try('SELECT 1;'),
        ];
    };
    // 空の SQL は実行できない（PHP 7.4 は false を返し、8 以降は ValueError を投げる）
    $cases['empty-sql'] = static function () {
        try {
            return db()->query('', false) === false ? 'refused' : 'accepted';
        } catch (ValueError $e) {
            return 'refused';
        }
    };
    $cases['reconnect'] = static function () {
        $out = ['before' => db()->isConnected()];
        db()->disconnect();
        $out['closed'] = db()->isConnected();
        $out['query_closed'] = db()->query('SELECT 1', false);
        $out['escape_reconnects'] = db()->escape("a'b");
        $out['connected'] = db()->isConnected();
        $out['value'] = db()->getValue('SELECT 5');
        dbreg_must("SET SESSION sql_mode='STRICT_TRANS_TABLES'");
        return $out;
    };
    $cases['select-db'] = static function () {
        $dbase = db()->dbase;
        return [
            'missing' => db()->select_db('dbreg_no_such_database'),
            'errno' => db()->getLastErrorNo() !== 0,
            'has_message' => db()->getLastError() !== '',
            'still_usable' => db()->count(db()->select('id', DBREG_TABLE)),
            'back' => db()->select_db($dbase),
            'empty' => db()->select_db(''),
            'current' => db()->getValue('SELECT DATABASE()') === $dbase,
        ];
    };
    $cases['connection-charset'] = static function () {
        $saved = db()->charset;
        $variables = "SELECT @@character_set_client, @@character_set_results, @@character_set_connection = @@character_set_database";
        try {
            db()->charset = 'dbreg_none';
            $out = ['unknown' => db()->applyConnectionCharset(), 'errno' => db()->getLastErrorNo()];
            db()->charset = '';
            $out['empty'] = db()->applyConnectionCharset();
            db()->charset = 'latin1';
            $out['latin1'] = [db()->applyConnectionCharset(), db()->getRow($variables, 'num')];
        } finally {
            db()->charset = $saved;
            db()->applyConnectionCharset();
        }
        $out['restored'] = db()->getRow($variables, 'num')[0] === $saved;
        return $out;
    };
    // ホスト名にポートを付けた接続
    $cases['connect-port'] = static function () {
        $host = db()->hostname;
        $out = [];
        foreach (['3306', '3999'] as $port) {
            db()->disconnect();
            db()->hostname = "{$host}:{$port}";
            $out[$port] = (bool) db()->connect('', '', '', '', 2);
            if (!db()->isConnected()) {
                db()->hostname = $host;
                db()->connect();
            }
        }
        $out['value'] = db()->getValue('SELECT 5');
        dbreg_must("SET SESSION sql_mode='STRICT_TRANS_TABLES'");
        return $out;
    };
    $cases['connect-failure'] = static function () {
        $saved = [db()->hostname, db()->username, db()->password, db()->dbase];
        db()->disconnect();
        $out = ['connected' => (bool) db()->connect('', 'dbreg_nobody', 'wrong')];
        $out['is_connected'] = db()->isConnected();
        $out['has_message'] = db()->getLastError() !== '';
        // 画面に出る connectError には、DB のユーザー名を入れない
        $out['public_message'] = db()->connectError;
        [db()->hostname, db()->username, db()->password, db()->dbase] = $saved;
        $out['again'] = (bool) db()->connect();
        $out['message_after'] = db()->getLastError();
        dbreg_must("SET SESSION sql_mode='STRICT_TRANS_TABLES'");
        return $out;
    };
    return $cases;
}

$update = in_array('--update', array_slice($argv, 1), true);
$actual = [];
try {
    dbreg_must("SET SESSION sql_mode='STRICT_TRANS_TABLES'");
    foreach (dbreg_cases() as $name => $case) {
        dbreg_setup();
        // JSON を通して、期待値のファイルと同じ形にする
        $actual[$name] = json_decode(json_encode(dbreg_plain($case()), JSON_UNESCAPED_UNICODE | JSON_THROW_ON_ERROR), true);
    }
} finally {
    foreach ([DBREG_TABLE, DBREG_KEYS] as $table) {
        db()->query(db()->replaceFullTableName("DROP TABLE IF EXISTS {$table}"), false);
    }
}

if ($update) {
    if (!is_dir(dirname(DBREG_EXPECTED))) {
        mkdir(dirname(DBREG_EXPECTED));
    }
    $lines = [];
    foreach ($actual as $name => $value) {
        $lines[] = '    ' . json_encode($name) . ': ' . json_encode($value, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
    }
    file_put_contents(DBREG_EXPECTED, "{\n" . implode(",\n", $lines) . "\n}\n");
    echo count($actual) . " 件の期待値を書いた\n";
    exit(0);
}

$expected = json_decode((string) file_get_contents(DBREG_EXPECTED), true);
if (!is_array($expected)) {
    fwrite(STDERR, "期待値を読めない: " . DBREG_EXPECTED . "\n");
    exit(1);
}
$failed = 0;
foreach (array_unique(array_merge(array_keys($expected), array_keys($actual))) as $name) {
    $want = $expected[$name] ?? null;
    $got = $actual[$name] ?? null;
    if (isset($expected[$name], $actual[$name]) && $want === $got) {
        continue;
    }
    $failed++;
    echo "NG {$name}\n";
    echo '  期待: ' . json_encode($want, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES) . "\n";
    echo '  実際: ' . json_encode($got, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES) . "\n";
}
printf("PHP %s / DB %s: %d 件中 %d 件が違う\n", PHP_VERSION, db()->getVersion(), count($expected), $failed);
exit($failed ? 1 : 0);
