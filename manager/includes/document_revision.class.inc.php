<?php

require_once __DIR__ . '/document_content.class.inc.php';
require_once __DIR__ . '/revision_store.class.inc.php';

/**
 * 文書の変更履歴の規則。文書の中身（EvoDocumentContent）を書く処理が、書く直前に before()、書いた直後に after() を呼ぶ。
 * 中身が変わったときだけ 1 件残る。履歴を残せなくても、文書の保存は止めない。
 * 公開側の要求からも使う（予約の採用）。状態を持たない静的クラス。決まりは assets/docs/revisions.md
 */
final class EvoDocumentRevision
{
    public const TYPE = 'document';

    /**
     * 今の内容が最新の記録と違えば残す。記録が無ければ initial、あれば、履歴を通らずに変わった内容として external。
     * 誰がいつ変えたかは分からないので、変更者は 0 にする
     *
     * @return bool 残せたら true（残すものが無いとき、記録しない設定のときも）
     */
    public static function before(int $docid): bool
    {
        return self::guard($docid, static function () use ($docid) {
            if (EvoRevisionStore::keep() === 0) {
                return;
            }
            $latest = EvoRevisionStore::latest(self::TYPE, $docid);
            self::record($docid, $latest, $latest ? 'external' : 'initial', 0);
        });
    }

    /**
     * 今の内容が最新の記録と違えば残す
     *
     * @param string $source create・edit・rename・draft・scheduled
     * @param int $userId この内容にした利用者
     * @return bool 残せたら true（残すものが無いとき、記録しない設定のときも）
     */
    public static function after(int $docid, string $source, int $userId): bool
    {
        return self::guard($docid, static function () use ($docid, $source, $userId) {
            if ($source === 'create') {
                // 使い直された ID に、前の文書の履歴が付かないように。記録しない設定でも消す
                EvoRevisionStore::deleteAll(self::TYPE, $docid);
            }
            if (EvoRevisionStore::keep() === 0) {
                return;
            }
            self::record($docid, EvoRevisionStore::latest(self::TYPE, $docid), $source, $userId);
        });
    }

    /**
     * 2 つの内容（EvoDocumentContent::read() の形）で違う項目のキー。template・項目名・tv<TV の ID> の順
     *
     * @return string[]
     */
    public static function changes(array $before, array $after): array
    {
        $keys = $before['template'] === $after['template'] ? [] : ['template'];
        foreach (EvoDocumentContent::FIELDS as $name) {
            if (($before['fields'][$name] ?? '') !== ($after['fields'][$name] ?? '')) {
                $keys[] = $name;
            }
        }
        $ids = array_keys($before['tmplvars'] + $after['tmplvars']);
        sort($ids);
        foreach ($ids as $id) {
            // null（既定値のまま）と、キーが無い（割り当てが無い）は別
            if (array_key_exists($id, $before['tmplvars']) !== array_key_exists($id, $after['tmplvars'])
                || ($before['tmplvars'][$id] ?? null) !== ($after['tmplvars'][$id] ?? null)
            ) {
                $keys[] = 'tv' . $id;
            }
        }
        return $keys;
    }

    private static function record(int $docid, ?array $latest, string $source, int $userId): void
    {
        $current = EvoDocumentContent::read($docid);
        if ($current === null) {
            return;
        }
        $content = EvoRevisionStore::encode($current);
        if (!$latest || $latest['content'] !== $content) {
            EvoRevisionStore::add(self::TYPE, $docid, $content, $source, $userId);
        }
    }

    private static function guard(int $docid, callable $work): bool
    {
        try {
            $work();
            return true;
        } catch (EvoDbException | JsonException $e) {
            evo()->logEvent(0, 3, hsc($e->getMessage()), 'Revision not recorded', ['docid' => $docid]);
            return false;
        }
    }
}
