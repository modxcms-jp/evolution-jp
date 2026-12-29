<?php

/**
 * 公開側のページのキャッシュ（表 page_cache）の読み書き。キー（URL など）1 つにつき 1 行で、
 * リソース ID・オブジェクト情報・本文を持つ。キーに何を入れるかと、行を使ってよいかの判断は DocumentParser が行う。
 * フルページキャッシュ（cache_type=2）のファイルは扱わない。
 *
 * 状態を持たない静的クラス。
 */
final class EvoPageCache
{
    const TABLE = '[+prefix+]page_cache';

    /**
     * @param string[] $parts 1 つでも違えば別のページになる値
     */
    public static function key(array $parts): string
    {
        return hash('sha256', serialize(array_map('strval', array_values($parts))));
    }

    /**
     * @return array|null document_id・created_at・document・content。document と content が null の行は、ID だけの行
     */
    public static function find(string $key): ?array
    {
        $rows = db()->run(
            'SELECT document_id, created_at, document, content FROM ' . self::TABLE . ' WHERE cache_key=?',
            [$key]
        );
        return $rows[0] ?? null;
    }

    /**
     * 行を書く（同じキーの行は置き換える）。$document と $content を省くと、ID だけの行になる。
     * 書けなくても表示は続けられるので、ログに残して終える（max_allowed_packet を超えた本文など）
     */
    public static function save(
        string $key,
        string $url,
        int $documentId,
        int $buildMs = 0,
        ?array $document = null,
        ?string $content = null
    ): void {
        try {
            db()->run(
                'REPLACE INTO ' . self::TABLE
                . ' (cache_key, url, document_id, created_at, build_ms, document, content) VALUES (?, ?, ?, ?, ?, ?, ?)',
                [$key, $url, $documentId, time(), $buildMs, $document === null ? null : serialize($document), $content]
            );
        } catch (EvoDbException $exception) {
            evo()->logEvent(0, 3, 'Failed to save page cache', 'Page cache', [
                'url' => $url,
                'document' => $documentId,
                'error' => $exception->getMessage(),
            ]);
        }
    }

    /**
     * すべて消す。アップデートの前（ファイルだけを入れ替えた状態）に呼ばれると表がまだ無いので、そのときは何もしない
     *
     * @return int 消した行の数。数えるのは $count を渡したときだけ
     */
    public static function clear(bool $count = false): int
    {
        if (!db()->tableExists(self::TABLE)) {
            return 0;
        }
        $deleted = $count ? (int) db()->getValue(db()->select('COUNT(*)', self::TABLE)) : 0;
        db()->truncate(self::TABLE);
        return $deleted;
    }
}
