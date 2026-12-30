<?php

require_once __DIR__ . '/element_manifest.class.inc.php';
require_once __DIR__ . '/element_types.class.inc.php';
require_once __DIR__ . '/db_tables.class.inc.php';

/**
 * エレメントのゴミ箱。削除したエレメントの行と関連の行（EvoElementTypes の relations）を element_trash・
 * element_trash_relations へ移し、同じ ID で戻す。
 *
 * - 移す・戻す・完全に消すは、1 件ごとに 1 つのトランザクションで行う。「書く → 件数を確かめる → 元を消す」の順で、
 *   失敗したら取り消してシステムログに残す
 * - 削除のイベント・権限・CSRF・キャッシュの消去・管理操作ログは呼び出し側が受け持つ。exit・出力・リダイレクトをしない
 * - 状態を持たない静的クラス
 */
final class EvoElementTrash
{
    /** 1 つの INSERT にまとめる行の数と文の長さの目安（max_allowed_packet を超えないため） */
    private const BATCH_ROWS = 200;
    private const BATCH_BYTES = 524288;

    private const JSON_FLAGS = JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_THROW_ON_ERROR;

    /**
     * ゴミ箱へ移して、ゴミ箱の行の id を返す。行が無い id は何も変えずに 0。
     * 移せなければ（ゴミ箱の表が無いときを含む）null で、元の行は残る
     */
    public static function trash(string $type, int $id): ?int
    {
        $definition = EvoElementTypes::get($type);
        if (!$definition || $id < 1) {
            return null;
        }

        return self::transaction("Failed to move {$type} {$id} to the trash", static function () use ($type, $id, $definition) {
            $table = db()->getFullTableName($definition['table']);
            $row = db()->getRow(self::run("SELECT * FROM {$table} WHERE id={$id} FOR UPDATE"));
            if (!$row) {
                return 0;
            }

            self::insert(db()->getFullTableName('element_trash'), [[
                'type' => $type,
                'element_id' => $id,
                'name' => $row[$definition['name_field']],
                'data' => json_encode($row, self::JSON_FLAGS),
                'deletedon' => (int) request_time(),
                'deletedby' => (int) evo()->getLoginUserID(),
            ]]);
            $trashId = (int) db()->getInsertId();

            foreach ($definition['relations'] as $relation) {
                $relationTable = db()->getFullTableName($relation['table']);
                $rs = self::run("SELECT * FROM {$relationTable} WHERE `{$relation['key']}`={$id} FOR UPDATE");
                self::insert(db()->getFullTableName('element_trash_relations'), (static function () use ($rs, $trashId, $relation) {
                    while ($related = db()->getRow($rs)) {
                        yield [
                            'trash_id' => $trashId,
                            'table_name' => $relation['table'],
                            'data' => json_encode($related, self::JSON_FLAGS),
                        ];
                    }
                })(), db()->count($rs));
                self::run("DELETE FROM {$relationTable} WHERE `{$relation['key']}`={$id}");
            }
            self::run("DELETE FROM {$table} WHERE id={$id}");
            return $trashId;
        });
    }

    /**
     * 戻せないゴミ箱の行と理由（ゴミ箱の行の id => 理由の文。エスケープ前）。空なら戻せる
     *
     * @param int[] $trashIds
     * @return array<int, string>
     */
    public static function problems(array $trashIds): array
    {
        $problems = [];
        $table = db()->getFullTableName('element_trash');
        foreach (array_map('intval', $trashIds) as $trashId) {
            $entry = db()->getRow(db()->query("SELECT * FROM {$table} WHERE id={$trashId}"));
            $problem = self::problemOf($entry ?: null);
            if ($problem !== '') {
                $problems[$trashId] = $problem;
            }
        }
        return $problems;
    }

    /**
     * 同じ ID で元の表へ戻し、ゴミ箱から消す。
     * 相手が元の表にもゴミ箱にも無い関連の行は戻さずに数える（skipped）。
     * カテゴリーが無くなっていればカテゴリーなし（0）で、親が完全に消えていれば親なし（0）で戻す（detached）。
     * 同じファイルにも保存している行がほかにあれば、ファイルへの保存を外して戻す（unlinked）。
     * 親がゴミ箱にあるものは戻さない
     *
     * @return array{ok: bool, error: string, type: string, id: int, name: string, skipped: int, detached: bool, unlinked: bool}
     *         error は戻せない理由の文（エスケープ前。戻せたら空文字）
     */
    public static function restore(int $trashId): array
    {
        $result = ['ok' => false, 'error' => '', 'type' => '', 'id' => 0, 'name' => '', 'skipped' => 0, 'detached' => false, 'unlinked' => false];

        $restored = self::transaction("Failed to restore the trash entry {$trashId}", static function () use ($trashId, $result) {
            $trash = db()->getFullTableName('element_trash');
            // 同じ行を同時に 2 回戻さないようにロックする
            $entry = db()->getRow(self::run("SELECT * FROM {$trash} WHERE id={$trashId} FOR UPDATE"));
            $result['error'] = self::problemOf($entry ?: null);
            if ($result['error'] !== '') {
                return $result;
            }

            $definition = EvoElementTypes::get($entry['type']);
            $id = (int) $entry['element_id'];
            $row = self::restorableColumns(
                ['id' => $id] + self::decode($entry['data']),
                self::columns($definition['table'])
            );
            if (!empty($row['category']) && !self::rowExists('categories', (int) $row['category'])) {
                $row['category'] = 0;
            }
            $parent = self::parentId($definition, $row);
            if ($parent && !self::rowExists($definition['table'], $parent)) {
                $row[$definition['parent_field']] = 0;
                $result['detached'] = true;
            }
            $path = (string) ($row['manifest_path'] ?? '');
            if (EvoElementManifest::isSitePath($path) && self::manifestPathInUse($definition['table'], $path)) {
                $row['manifest_path'] = '';
                $result['unlinked'] = true;
            }
            self::insert(db()->getFullTableName($definition['table']), [$row]);

            foreach ($definition['relations'] as $relation) {
                $result['skipped'] += self::restoreRelation($trashId, $id, $relation);
            }
            self::deleteEntry($trashId);

            return ['ok' => true, 'type' => $entry['type'], 'id' => $id, 'name' => $entry['name']] + $result;
        });

        return $restored ?? ['error' => lang('element_trash_failed')] + $result;
    }

    /**
     * ゴミ箱から完全に消す。戻せない。無い id は飛ばす。SQL が通らなければそこで止めて false
     *
     * @param int[] $trashIds
     */
    public static function purge(array $trashIds): bool
    {
        foreach (array_map('intval', $trashIds) as $trashId) {
            $done = self::transaction("Failed to purge the trash entry {$trashId}", static function () use ($trashId) {
                $trash = db()->getFullTableName('element_trash');
                $entry = db()->getRow(self::run("SELECT type, element_id FROM {$trash} WHERE id={$trashId} FOR UPDATE"));
                if (!$entry) {
                    return true;
                }
                self::deleteEntry($trashId);
                self::deleteLeftoverRelations($entry['type'], (int) $entry['element_id']);
                return true;
            });
            if ($done !== true) {
                return false;
            }
        }
        return true;
    }

    /**
     * ゴミ箱の行（新しく削除した順）。$type が空なら全部の種類
     *
     * @return array[] id・type・element_id・name・category・parent（親の無い種類は 0）・deletedon・deletedby
     */
    public static function rows(string $type = ''): array
    {
        $where = $type === '' ? '' : sprintf("WHERE type='%s'", db()->escape($type));
        $rs = db()->query(sprintf(
            'SELECT * FROM %s %s ORDER BY deletedon DESC, id DESC',
            db()->getFullTableName('element_trash'),
            $where
        ));
        $rows = [];
        while ($row = db()->getRow($rs)) {
            $data = self::decode($row['data']);
            $row['category'] = (int) ($data['category'] ?? 0);
            $row['parent'] = self::parentId(EvoElementTypes::get($row['type']) ?? [], ['id' => $row['element_id']] + $data);
            unset($row['data']);
            $rows[] = $row;
        }
        return $rows;
    }

    /**
     * まとめて戻す順の、ゴミ箱の行の id。一緒に戻す親は、子より先にする
     *
     * @param array[] $entries rows() の行
     * @return int[]
     */
    public static function restoreOrder(array $entries): array
    {
        $byElement = [];
        foreach ($entries as $entry) {
            $byElement["{$entry['type']}:{$entry['element_id']}"] = $entry;
        }
        $order = [];
        $visited = [];
        $visit = static function (array $entry) use (&$visit, &$order, &$visited, $byElement) {
            $id = (int) $entry['id'];
            if (isset($visited[$id])) {
                return;
            }
            $visited[$id] = true;
            $parent = $byElement["{$entry['type']}:{$entry['parent']}"] ?? null;
            if ($parent !== null) {
                $visit($parent);
            }
            $order[] = $id;
        };
        foreach ($entries as $entry) {
            $visit($entry);
        }
        return $order;
    }

    /**
     * ゴミ箱の表がまだ無いサイト（アップデートの表の作成の前）では空。管理画面のどの画面でも呼ばれるので、
     * 表が無くても画面を止めない
     *
     * @return array<string, int> 種類 => ゴミ箱の件数。0 件の種類は含まれない
     */
    public static function counts(): array
    {
        if (!EvoDbTables::exists(EvoDbTables::name('element_trash'))) {
            return [];
        }
        $rs = db()->query(sprintf(
            'SELECT type, COUNT(*) AS n FROM %s GROUP BY type',
            db()->getFullTableName('element_trash')
        ));
        $counts = [];
        while ($row = db()->getRow($rs)) {
            $counts[$row['type']] = (int) $row['n'];
        }
        return $counts;
    }

    /**
     * 種類と名前が同じゴミ箱の行のうち、新しく削除した 1 件。無ければ null。
     * プラグインは、有効なまま削除した行があれば、その中で新しいものを返す（同じ名前の無効な行は、入れ直しで残った控え）。
     * ゴミ箱の表がまだ無いサイト（アップデートの表の作成の前）でも null
     *
     * @return array|null id・type・element_id・name・deletedon・deletedby・disabled（無効にしたプラグインを削除した行か）
     */
    public static function find(string $type, string $name): ?array
    {
        if (!EvoDbTables::exists(EvoDbTables::name('element_trash'))) {
            return null;
        }
        $rs = db()->query(sprintf(
            "SELECT id, type, element_id, name, data, deletedon, deletedby FROM %s WHERE type='%s' AND name='%s'"
            . ' ORDER BY deletedon DESC, id DESC' . ($type === 'plugin' ? '' : ' LIMIT 1'),
            db()->getFullTableName('element_trash'),
            db()->escape($type),
            db()->escape($name)
        ));
        $rows = [];
        while ($row = db()->getRow($rs)) {
            $row['disabled'] = $type === 'plugin' && (int) (self::decode($row['data'])['disabled'] ?? 0) !== 0;
            unset($row['data']);
            $rows[] = $row;
        }
        return self::preferEnabled($rows);
    }

    /** 有効なまま削除した最初の行。無ければ最初の行。行が無ければ null */
    private static function preferEnabled(array $rows): ?array
    {
        foreach ($rows as $row) {
            if (!$row['disabled']) {
                return $row;
            }
        }
        return $rows[0] ?? null;
    }

    /**
     * 行のうち、今の表にある列だけ。ゴミ箱に入れたあとに増えた列は、表の既定値になる
     *
     * @param string[] $columns 書ける列
     */
    private static function restorableColumns(array $row, array $columns): array
    {
        return array_intersect_key($row, array_flip($columns));
    }

    /**
     * 戻す関連の行を選ぶ
     *
     * @param array[] $rows ゴミ箱の関連の行（書ける列だけ）
     * @param array|null $target 定義の target（column・restricts）。null なら全部戻す
     * @param array<int, true> $available 相手がある値
     * @param array<int, true> $present 同じ行がすでにある値（複合の主キーの関連だけ）
     * @return array{rows: array[], skipped: int} skipped は相手が無くて戻さない行の数
     */
    private static function selectRelationRows(array $rows, ?array $target, array $available, array $present): array
    {
        if ($target === null) {
            return ['rows' => $rows, 'skipped' => 0];
        }
        $selected = [];
        $skipped = 0;
        foreach ($rows as $row) {
            $value = (int) $row[$target['column']];
            if (isset($present[$value])) {
                continue;
            }
            // 利用を絞る行の 0 は「どのグループにも許さない」で、相手を持たない
            if (isset($available[$value]) || (!empty($target['restricts']) && $value === 0)) {
                $selected[] = $row;
            } else {
                $skipped++;
            }
        }
        // 利用を絞る行は、1 件も残らないと制限なし（全員に開く）になるので、どのグループにも許さない行を残す
        if (!empty($target['restricts']) && $rows && !$selected) {
            $selected[] = [$target['column'] => 0] + $rows[0];
        }
        return ['rows' => $selected, 'skipped' => $skipped];
    }

    /**
     * VALUES の組を、行の数か長さの目安で区切る
     *
     * @param iterable<string> $tuples
     * @return Generator<int, string[]>
     */
    private static function batches(iterable $tuples): Generator
    {
        $batch = [];
        $bytes = 0;
        foreach ($tuples as $tuple) {
            $batch[] = $tuple;
            $bytes += strlen($tuple);
            if (count($batch) >= self::BATCH_ROWS || $bytes >= self::BATCH_BYTES) {
                yield $batch;
                $batch = [];
                $bytes = 0;
            }
        }
        if ($batch) {
            yield $batch;
        }
    }

    /** 1 件の関連の表を戻し、戻さなかった行の数を返す */
    private static function restoreRelation(int $trashId, int $id, array $relation): int
    {
        $rs = self::run(sprintf(
            "SELECT data FROM %s WHERE trash_id=%d AND table_name='%s' ORDER BY id",
            db()->getFullTableName('element_trash_relations'),
            $trashId,
            db()->escape($relation['table'])
        ));
        if (!db()->count($rs)) {
            return 0;
        }

        // 自動採番の id は写さない。id の無い表は主キーが複合で、同じ行は書けない
        $columns = self::columns($relation['table']);
        $composite = !in_array('id', $columns, true);
        $columns = array_values(array_diff($columns, ['id']));

        $rows = [];
        while ($related = db()->getRow($rs)) {
            $rows[] = self::restorableColumns(self::decode($related['data']), $columns);
        }

        $target = $relation['target'];
        $available = $present = [];
        if ($target !== null) {
            $available = self::availableTargets($target['of'], array_column($rows, $target['column']));
            if ($composite) {
                $rs = self::run(sprintf(
                    'SELECT `%s` FROM %s WHERE `%s`=%d FOR UPDATE',
                    $target['column'],
                    db()->getFullTableName($relation['table']),
                    $relation['key'],
                    $id
                ));
                while ($existing = db()->getRow($rs)) {
                    $present[(int) $existing[$target['column']]] = true;
                }
            }
        }

        $selected = self::selectRelationRows($rows, $target, $available, $present);
        self::insert(db()->getFullTableName($relation['table']), $selected['rows']);
        return $selected['skipped'];
    }

    /**
     * 相手がある値。相手がエレメントの種類なら、ゴミ箱にあるものも含む（戻すまで効かないだけ）
     *
     * @param string $of エレメントの種類か、表の名前（接頭辞なし）
     * @return array<int, true>
     */
    private static function availableTargets(string $of, array $values): array
    {
        $ids = implode(',', array_unique(array_map('intval', $values))) ?: '0';
        $element = EvoElementTypes::get($of);
        $queries = [sprintf(
            'SELECT id FROM %s WHERE id IN (%s)',
            db()->getFullTableName($element['table'] ?? $of),
            $ids
        )];
        if ($element) {
            $queries[] = sprintf(
                "SELECT element_id AS id FROM %s WHERE type='%s' AND element_id IN (%s)",
                db()->getFullTableName('element_trash'),
                db()->escape($of),
                $ids
            );
        }

        $available = [];
        foreach ($queries as $query) {
            $rs = self::run($query);
            while ($row = db()->getRow($rs)) {
                $available[(int) $row['id']] = true;
            }
        }
        return $available;
    }

    /**
     * 完全に消すエレメントを指したまま元の表に残る関連の行を消す（相手を戻したときに書いた行）。
     * 同じ ID のエレメントが元の表かゴミ箱にあるときは、その行かもしれないので消さない
     */
    private static function deleteLeftoverRelations(string $type, int $id): void
    {
        $definition = EvoElementTypes::get($type);
        if (!$definition) {
            return;
        }
        $inUse = db()->getRow(self::run(sprintf(
            "SELECT (SELECT COUNT(*) FROM %s WHERE id=%d) + (SELECT COUNT(*) FROM %s WHERE type='%s' AND element_id=%d) AS n",
            db()->getFullTableName($definition['table']),
            $id,
            db()->getFullTableName('element_trash'),
            db()->escape($type),
            $id
        )));
        if ((int) $inUse['n']) {
            return;
        }
        foreach ($definition['relations'] as $relation) {
            self::run(sprintf(
                'DELETE FROM %s WHERE `%s`=%d',
                db()->getFullTableName($relation['table']),
                $relation['key'],
                $id
            ));
        }
    }

    private static function problemOf(?array $entry): string
    {
        $definition = $entry ? EvoElementTypes::get($entry['type']) : null;
        if (!$definition) {
            return lang('element_op_problem_missing');
        }
        $id = (int) $entry['element_id'];
        if (self::rowExists($definition['table'], $id)) {
            return sprintf(lang('element_trash_problem_id'), $id);
        }
        $parent = self::parentId($definition, ['id' => $id] + self::decode($entry['data']));
        if ($parent && !self::rowExists($definition['table'], $parent)) {
            $trashedParent = db()->getValue(db()->query(sprintf(
                "SELECT name FROM %s WHERE type='%s' AND element_id=%d ORDER BY deletedon DESC, id DESC LIMIT 1",
                db()->getFullTableName('element_trash'),
                db()->escape($entry['type']),
                $parent
            )));
            if ($trashedParent !== false && $trashedParent !== null) {
                return sprintf(lang('element_trash_problem_parent'), $trashedParent);
            }
        }
        // 名前の重複を禁じる範囲は保存と同じ（プラグインは有効なものどうしだけ）
        $among = [];
        if ($entry['type'] === 'plugin') {
            if ((int) (self::decode($entry['data'])['disabled'] ?? 0) !== 0) {
                return '';
            }
            $among = ['disabled' => 0];
        }
        if (manager()->elementNameExists($entry['type'], $entry['name'], 0, $among)) {
            return sprintf(lang('element_trash_problem_name'), $entry['name']);
        }
        return '';
    }

    /** 行が指す親の id。親の無い種類・親なし・自分自身は 0 */
    private static function parentId(array $definition, array $row): int
    {
        $field = $definition['parent_field'] ?? null;
        $parent = $field === null ? 0 : (int) ($row[$field] ?? 0);
        return $parent === (int) $row['id'] ? 0 : $parent;
    }

    private static function manifestPathInUse(string $table, string $path): bool
    {
        return (bool) db()->getRow(self::run(sprintf(
            "SELECT id FROM %s WHERE manifest_path='%s' LIMIT 1",
            db()->getFullTableName($table),
            db()->escape($path)
        )));
    }

    private static function rowExists(string $table, int $id): bool
    {
        return (bool) db()->getValue(db()->query(sprintf(
            'SELECT COUNT(*) FROM %s WHERE id=%d',
            db()->getFullTableName($table),
            $id
        )));
    }

    private static function deleteEntry(int $trashId): void
    {
        self::run(sprintf('DELETE FROM %s WHERE trash_id=%d', db()->getFullTableName('element_trash_relations'), $trashId));
        self::run(sprintf('DELETE FROM %s WHERE id=%d', db()->getFullTableName('element_trash'), $trashId));
    }

    private static function decode(string $json): array
    {
        return json_decode($json, true, 512, JSON_THROW_ON_ERROR);
    }

    /** @return string[] 表の今の列 */
    private static function columns(string $table): array
    {
        $rs = self::run('SHOW COLUMNS FROM ' . db()->getFullTableName($table));
        $columns = [];
        while ($row = db()->getRow($rs)) {
            $columns[] = $row['Field'];
        }
        return $columns;
    }

    /**
     * 行（列 => 値。null は SQL の NULL）をまとめて INSERT し、書けた件数を確かめる。
     *
     * @param iterable<array> $rows 同じ列を持つ行
     * @param int|null $expected 書くはずの件数。配列を渡すときは省ける
     */
    private static function insert(string $table, iterable $rows, ?int $expected = null): void
    {
        $expected = $expected ?? count($rows);
        $columns = '';
        $tuples = (static function () use ($rows, &$columns) {
            foreach ($rows as $row) {
                $columns = '`' . implode('`,`', array_keys($row)) . '`';
                $values = [];
                foreach ($row as $value) {
                    $values[] = $value === null ? 'NULL' : "'" . db()->escape((string) $value) . "'";
                }
                yield '(' . implode(',', $values) . ')';
            }
        })();

        $written = 0;
        foreach (self::batches($tuples) as $batch) {
            self::run("INSERT INTO {$table} ({$columns}) VALUES " . implode(',', $batch));
            $written += db()->getAffectedRows();
        }
        if ($written !== $expected) {
            throw new RuntimeException("Wrote {$written} of {$expected} rows into {$table}");
        }
    }

    /**
     * 失敗を例外にする。db()->insert()・delete() は失敗で画面を出して終了し、取り消しと知らせができないので使わない
     */
    private static function run(string $sql)
    {
        $result = db()->query($sql, false);
        if ($result === false) {
            throw new RuntimeException(db()->getLastError());
        }
        return $result;
    }

    /**
     * トランザクションの中で $work を実行して、その戻り値を返す。失敗したら取り消してログに残し、null
     */
    private static function transaction(string $title, callable $work)
    {
        try {
            self::run('START TRANSACTION');
            $result = $work();
            self::run('COMMIT');
            return $result;
        } catch (Throwable $e) {
            db()->query('ROLLBACK', false);
            evo()->logEvent(0, 3, hsc("{$title}: {$e->getMessage()}"), 'Element trash');
            return null;
        }
    }
}
