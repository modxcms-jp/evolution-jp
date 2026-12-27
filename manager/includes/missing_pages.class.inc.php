<?php

require_once __DIR__ . '/db_tables.class.inc.php';

/**
 * 見つからなかったページ（404）の集計。表 missing_pages に「日・URL・回数・サイト内のリンク元」だけを持つ。
 * 訪問者のブラウザーがエラーページを表示したときの知らせを、EvoPageViews::handleRequest() から受け取る。
 * 説明は assets/docs/page-views.md の「見つからなかったページ」。
 */
final class EvoMissingPages
{
    private const TABLE = '[+prefix+]missing_pages';

    /** 残す URL の長さの上限（% で符号化した形）。表の列の長さと同じ */
    private const MAX_LENGTH = 1000;

    /** 1 日に残す URL の種類の上限。でたらめな URL を送り続けられても、表を膨らませない */
    private const DAILY_LIMIT = 500;

    /** 1 回の表示を数える。$source はサイト内のリンク元（無ければ ''） */
    public static function record(string $path, string $source, int $now): void
    {
        if (!self::isPath($path)) {
            return;
        }
        $day = date('Y-m-d', $now);
        $source = self::isPath($source) && $source !== $path ? $source : '';
        // リンク元の分からない表示で、分かっているリンク元を消さない
        $update = 'views=views+1' . ($source === '' ? '' : sprintf(",source='%s'", db()->escape($source)));
        $table = EvoDbTables::name('missing_pages');
        db()->query(sprintf("UPDATE `%s` SET %s WHERE viewed_on='%s' AND path_hash='%s'", $table, $update, $day, md5($path)));
        if (db()->getAffectedRows() > 0) {
            return;
        }
        if ((int)db()->getValue(db()->select('COUNT(*)', self::TABLE, "viewed_on='{$day}'")) >= self::DAILY_LIMIT) {
            return;
        }
        // 同じ URL の知らせが同時に来たときは、後のほうが足し算になる
        db()->query(sprintf(
            "INSERT INTO `%s` (viewed_on, path_hash, path, source, views) VALUES ('%s', '%s', '%s', '%s', 1) ON DUPLICATE KEY UPDATE %s",
            $table,
            $day,
            md5($path),
            db()->escape($path),
            db()->escape($source),
            $update
        ));
    }

    /** サイト内の URL のパスか。クエリは、フレンドリー URL を使わないときの index.php?id=数字 だけを認める */
    public static function isPath(string $path): bool
    {
        return strlen($path) <= self::MAX_LENGTH
            && preg_match('@^/(?!/)[!-~]*$@D', $path)
            && !preg_match('@[#\\\\]@', $path)
            && preg_match('@^[^?]*(?:/index\.php\?id=[0-9]{1,10})?$@D', $path);
    }

    /** 画面に出す形（% の符号化を戻す）。文字として読めないものは、符号化したまま */
    public static function label(string $path): string
    {
        $label = rawurldecode($path);
        return preg_match('/^[^\p{C}]*$/Du', $label) ? $label : $path;
    }

    /**
     * $first（Y-m-d）から後に多かった URL
     *
     * @return array[] ['path', 'source', 'total']（多い順。source は最後に分かったサイト内のリンク元。無ければ ''）
     */
    public static function ranking(string $first, int $limit): array
    {
        $rs = db()->select(
            'path_hash, MAX(path) AS path, SUM(views) AS total',
            self::TABLE,
            sprintf("viewed_on>='%s' GROUP BY path_hash", db()->escape($first)),
            'total DESC, path_hash ASC',
            $limit
        );
        $rows = [];
        while ($row = db()->getRow($rs)) {
            $rows[] = $row;
        }
        foreach ($rows as $index => $row) {
            $rows[$index]['source'] = (string)db()->getValue(db()->select(
                'source',
                self::TABLE,
                sprintf("path_hash='%s' AND viewed_on>='%s' AND source<>''", db()->escape($row['path_hash']), db()->escape($first)),
                'viewed_on DESC',
                1
            ));
        }
        return $rows;
    }

    /** $before（Y-m-d）より前の行を、$limit 行まで消す */
    public static function prune(string $before, int $limit): void
    {
        db()->delete(self::TABLE, sprintf("viewed_on<'%s'", db()->escape($before)), 'viewed_on', (string)$limit);
    }
}
