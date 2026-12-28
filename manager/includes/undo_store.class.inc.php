<?php

/**
 * 「元に戻す」の控えと、その番号を持つ知らせ。リソース（EvoDocumentUndo）とエレメント（EvoElementTrashList）が使う。
 *
 * 控えはセッションに置き、ブラウザへは控えを引く番号（1 回だけ使える乱数）だけを渡すので、
 * 番号を書き換えても、自分のセッションの控えにないものは動かせない。
 * $key はセッションの入れ物の名前で、使う側ごとに分ける
 */
final class EvoUndoStore
{
    /** $key ごとに残す控えの数（古いものから捨てる） */
    private const KEEP = 10;

    /** 控えて、番号を返す */
    public static function remember(string $key, array $entry): string
    {
        $token = bin2hex(random_bytes(16));
        $entries = sessionv($key, []);
        $entries[$token] = $entry;
        sessionv('*' . $key, array_slice($entries, -self::KEEP, null, true));
        return $token;
    }

    /**
     * 番号の控えを取り出す。取り出した控えは削除する（1 回だけ使える）
     *
     * @return array|null 控え。なければ null
     */
    public static function take(string $key, string $token): ?array
    {
        $entries = sessionv($key, []);
        if ($token === '' || !isset($entries[$token])) {
            return null;
        }
        $entry = $entries[$token];
        unset($entries[$token]);
        sessionv('*' . $key, $entries);
        return $entry;
    }

    /** take() で取り出した控えを、同じ番号で戻す。何も変えずに断ったあと、もう一度使えるようにするため */
    public static function putBack(string $key, string $token, array $entry): void
    {
        sessionv('*' . $key, sessionv($key, []) + [$token => $entry]);
    }

    /** 「元に戻す」のボタンつきの知らせ。$url はボタンを押したときに POST する URL（エスケープ前） */
    public static function notice(string $message, string $url): void
    {
        manager()->notice($message, ['label' => lang('notice_undo'), 'post' => $url]);
    }
}
