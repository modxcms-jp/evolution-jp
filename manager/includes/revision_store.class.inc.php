<?php

/**
 * 変更履歴の行（site_revisions）の読み書き。行の追加と削除はここだけで行い、行の中身は変えない。
 * 何の履歴か（$type と $targetId）と、中身の配列の意味は、呼び出し側が決める。文書の規則は EvoDocumentRevision。
 * 状態を持たない静的クラス。決まりは assets/docs/revisions.md
 */
final class EvoRevisionStore
{
    /** 設定 revision_keep の上限 */
    public const MAX_KEEP = 100;

    private const TABLE = '[+prefix+]site_revisions';

    /**
     * 今の内容のほかに残す、過去の内容の数（設定 revision_keep）。0 なら記録しない
     */
    public static function keep(): int
    {
        return max(0, min(self::MAX_KEEP, (int)config('revision_keep')));
    }

    /**
     * 最新の行。無ければ null。content は JSON の文字列のまま（encode() の結果と比べられる）
     */
    public static function latest(string $type, int $targetId): ?array
    {
        return db()->run(
            'SELECT * FROM ' . self::TABLE . ' WHERE type=? AND target_id=? ORDER BY id DESC LIMIT 1',
            [$type, $targetId]
        )[0] ?? null;
    }

    public static function find(int $id): ?array
    {
        return db()->run('SELECT * FROM ' . self::TABLE . ' WHERE id=?', [$id])[0] ?? null;
    }

    /**
     * 新しい順のすべての行。content は大きいので含めない（find() で 1 件ずつ読む）
     */
    public static function all(string $type, int $targetId): array
    {
        return db()->run(
            'SELECT id, source, restored_from, createdon, createdby FROM ' . self::TABLE
            . ' WHERE type=? AND target_id=? ORDER BY id DESC',
            [$type, $targetId]
        );
    }

    /**
     * 1 件足し、件数の上限を超えた古い行を消す
     *
     * @param int $createdby その内容にした利用者。分からなければ 0
     * @return int 足した行の ID
     */
    public static function add(string $type, int $targetId, string $content, string $source, int $createdby, int $restoredFrom = 0): int
    {
        $id = db()->table('site_revisions')->insert([
            'type' => $type,
            'target_id' => $targetId,
            'content' => $content,
            'source' => $source,
            'restored_from' => $restoredFrom,
            'createdon' => request_time(),
            'createdby' => $createdby,
        ]);
        // 今の内容の 1 件と、過去の keep() 件の次
        $oldest = db()->run(
            'SELECT id FROM ' . self::TABLE . ' WHERE type=? AND target_id=? ORDER BY id DESC LIMIT 1 OFFSET ' . (self::keep() + 1),
            [$type, $targetId]
        );
        if ($oldest) {
            db()->run('DELETE FROM ' . self::TABLE . ' WHERE type=? AND target_id=? AND id<=?', [$type, $targetId, (int)$oldest[0]['id']]);
        }
        return $id;
    }

    /**
     * @param int[] $ids
     * @return int 消した数
     */
    public static function delete(array $ids): int
    {
        return $ids ? db()->table('site_revisions')->whereIn('id', $ids)->delete() : 0;
    }

    public static function deleteAll(string $type, int $targetId): void
    {
        db()->table('site_revisions')->where('type', $type)->where('target_id', $targetId)->delete();
    }

    /**
     * すべての履歴を消す（履歴の無いバックアップを戻したとき）
     */
    public static function clear(): int
    {
        return db()->table('site_revisions')->whereAll()->delete();
    }

    /**
     * 文書の行が無い履歴を消す（履歴だけのバックアップを戻したとき）
     */
    public static function deleteWithoutDocument(): int
    {
        return db()->run(
            'DELETE r FROM ' . self::TABLE . ' r LEFT JOIN [+prefix+]site_content c ON c.id=r.target_id'
            . " WHERE r.type='document' AND c.id IS NULL"
        );
    }

    /**
     * 中身を、行に入れる文字列にする。同じ配列（キーの順も）なら同じ文字列になる
     *
     * @throws JsonException 文字コードの壊れた値があるとき
     */
    public static function encode(array $content): string
    {
        return json_encode($content, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_THROW_ON_ERROR);
    }

    /**
     * @throws JsonException 行が壊れているとき
     */
    public static function decode(string $content): array
    {
        return json_decode($content, true, 512, JSON_THROW_ON_ERROR);
    }
}
