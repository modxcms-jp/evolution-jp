<?php

require_once __DIR__ . '/document_content.class.inc.php';
require_once __DIR__ . '/revision_store.class.inc.php';

/**
 * 文書の変更履歴の規則。文書の中身（EvoDocumentContent）を書く処理が、書く直前に before()、書いた直後に after() を呼ぶ。
 * 中身が変わったときだけ 1 件残る。履歴を残せなくても、文書の保存は止めない。
 * 公開側の要求からも使う（予約の採用）。状態を持たない静的クラス。決まりは assets/docs/revisions.md
 * 復元と削除の、権限と編集中の確かめは呼び出し側が受け持つ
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
     * @param string $source create・edit・rename・draft・scheduled・restore
     * @param int $userId この内容にした利用者
     * @param int $restoredFrom 復元のとき、元の記録の ID
     * @return bool 残せたら true（残すものが無いとき、記録しない設定のときも）
     */
    public static function after(int $docid, string $source, int $userId, int $restoredFrom = 0): bool
    {
        return self::guard($docid, static function () use ($docid, $source, $userId, $restoredFrom) {
            if ($source === 'create') {
                // 使い直された ID に、前の文書の履歴が付かないように。記録しない設定でも消す
                EvoRevisionStore::deleteAll(self::TYPE, $docid);
            }
            if (EvoRevisionStore::keep() === 0) {
                return;
            }
            self::record($docid, EvoRevisionStore::latest(self::TYPE, $docid), $source, $userId, $restoredFrom);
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

    /**
     * 内容（EvoDocumentContent::read() の形）のハッシュ。画面を開いてから内容が変わったかを、復元の前に確かめる
     */
    public static function hash(array $content): string
    {
        return hash('sha256', EvoRevisionStore::encode($content));
    }

    /**
     * $revision の内容へ戻せる項目のキー。今の内容と違う項目のうち、テンプレートと、どちらかで割り当ての無い TV を除いたもの。
     * ウェブリンクに変えた文書では、リンク先にならない本文（HTML）も除く
     *
     * @return string[]
     */
    public static function restorableKeys(int $docid, array $revision, array $current): array
    {
        evo()->loadExtension('DocAPI');
        $isBrokenLink = $revision['fields']['content'] !== ''
            && db()->table('site_content')->where('id', $docid)->value('type') === 'reference'
            && evo()->doc->referenceContentForSave($revision['fields']['content']) === '';
        return array_values(array_filter(self::changes($revision, $current), static function (string $key) use ($revision, $current, $isBrokenLink) {
            if ($key === 'content') {
                return !$isBrokenLink;
            }
            $id = (int)substr($key, 2);
            return in_array($key, EvoDocumentContent::FIELDS, true)
                || (array_key_exists($id, $revision['tmplvars']) && array_key_exists($id, $current['tmplvars']));
        }));
    }

    /**
     * 選んだ項目を過去の内容へ戻す。文書・TV・履歴は、すべて書けるか、どれも変わらないかのどちらか。
     * 書く前に OnBeforeDocFormSave、書いたあとに OnDocFormSave（mode は upd）を出す
     *
     * @param string[] $keys 戻す項目（restorableKeys() のうち）
     * @param string $baseHash 画面を開いたときの今の内容の hash()。変わっていたら戻さない
     * @return array 戻せない理由（['code' => …, 'message' => …]）。戻したら []
     */
    public static function restore(int $revisionId, array $keys, string $baseHash, int $userId): array
    {
        $revision = EvoRevisionStore::find($revisionId);
        if (!$revision || $revision['type'] !== self::TYPE) {
            return self::denial('not_found', 'revision_not_found');
        }
        if (EvoRevisionStore::keep() === 0) {
            return self::denial('disabled', 'revision_disabled');
        }
        $docid = (int)$revision['target_id'];
        $row = db()->table('site_content')->where('id', $docid)->first();
        if (!$row || $row['deleted']) {
            return self::denial('deleted', 'revision_restore_deleted');
        }
        $current = EvoDocumentContent::read($docid);
        if (self::hash($current) !== $baseHash) {
            return self::denial('changed', 'revision_restore_changed');
        }
        $content = EvoRevisionStore::decode($revision['content']);
        if (!$keys || array_diff($keys, self::restorableKeys($docid, $content, $current))) {
            return self::denial('invalid_fields', 'revision_restore_invalid_fields');
        }
        evo()->loadExtension('DocAPI');
        $fields = array_intersect_key($content['fields'], array_flip($keys));
        $reason = evo()->doc->tooLongReason($fields);
        if ($reason) {
            return $reason;
        }

        // イベントの TV の値と saveTmplvars() は、行が無いことを false で表す
        $toStored = static function (?string $value) {
            return $value ?? false;
        };
        $currentTmplvars = array_map($toStored, $current['tmplvars']);
        $tmplvars = $currentTmplvars;
        foreach ($content['tmplvars'] as $id => $value) {
            if (in_array('tv' . $id, $keys, true)) {
                $tmplvars[$id] = $toStored($value);
            }
        }
        $param = ['mode' => 'upd', 'id' => $docid, 'doc_vars' => $fields + $row, 'tv_vars' => $tmplvars];
        evo()->invokeEvent('OnBeforeDocFormSave', $param);
        // プラグインが変えた値も、中身の範囲だけを使う
        $fields = array_diff_assoc(array_intersect_key($param['doc_vars'], $current['fields']), $current['fields']);
        $tmplvars = array_filter(
            array_intersect_key($param['tv_vars'], $currentTmplvars),
            static function ($value, $id) use ($currentTmplvars) {
                return $value !== $currentTmplvars[$id];
            },
            ARRAY_FILTER_USE_BOTH
        );

        $code = self::write($docid, $fields, $tmplvars, $baseHash, $userId, $revisionId);
        if ($code !== '') {
            return self::denial($code, 'revision_restore_' . $code);
        }
        evo()->clearCache(['target' => 'pagecache']);
        evo()->event->vars = ['mode' => 'upd', 'id' => $docid];
        evo()->invokeEvent('OnDocFormSave', evo()->event->vars);
        return [];
    }

    /**
     * 過去の履歴を消す。今の内容と同じ最新の 1 件は残す（ページにまだ載っている内容なので）
     *
     * @param int $revisionId 1 件だけ消すとき、その ID。0 ならすべて
     * @return int 消した数
     */
    public static function delete(int $docid, int $revisionId = 0): int
    {
        $ids = array_map('intval', array_column(EvoRevisionStore::all(self::TYPE, $docid), 'id'));
        if ($ids && EvoRevisionStore::decode(EvoRevisionStore::find($ids[0])['content']) === EvoDocumentContent::read($docid)) {
            array_shift($ids);
        }
        return EvoRevisionStore::delete($revisionId ? array_intersect($ids, [$revisionId]) : $ids);
    }

    private static function denial(string $code, string $langKey): array
    {
        return ['code' => $code, 'message' => lang($langKey)];
    }

    /**
     * 復元の書き込み。$baseHash を、行をロックしてからもう一度確かめる。
     * SQL のエラーは、ふつうはその場で処理が終わり、接続が切れて取り消される
     *
     * @return string 書けなかった理由（changed・failed）。書けたら空文字
     */
    private static function write(int $docid, array $fields, array $tmplvars, string $baseHash, int $userId, int $revisionId): string
    {
        $code = 'failed';
        $error = 'The document could not be updated.';
        try {
            self::transaction('START TRANSACTION');
            db()->run('SELECT id FROM [+prefix+]site_content WHERE id=? FOR UPDATE', [$docid]);
            db()->run('SELECT id FROM [+prefix+]site_tmplvar_contentvalues WHERE contentid=? FOR UPDATE', [$docid]);
            if (self::hash(EvoDocumentContent::read($docid) ?? []) !== $baseHash) {
                $code = 'changed';
            } elseif (self::before($docid)
                && EvoDocumentContent::writeFields($docid, $fields)
                && evo()->doc->saveTmplvars($docid, $tmplvars)
                && self::after($docid, 'restore', $userId, $revisionId)
            ) {
                self::transaction('COMMIT');
                return '';
            }
        } catch (EvoDbException | JsonException $e) {
            $error = $e->getMessage();
        }
        db()->query('ROLLBACK', false);
        if ($code === 'failed') {
            evo()->logEvent(0, 3, hsc($error), 'Revision not restored', ['docid' => $docid, 'revision' => $revisionId]);
        }
        return $code;
    }

    private static function transaction(string $sql): void
    {
        if (db()->query($sql, false) === false) {
            throw new EvoDbException(db()->getLastError());
        }
    }

    private static function record(int $docid, ?array $latest, string $source, int $userId, int $restoredFrom = 0): void
    {
        $current = EvoDocumentContent::read($docid);
        if ($current === null) {
            return;
        }
        $content = EvoRevisionStore::encode($current);
        if (!$latest || $latest['content'] !== $content) {
            EvoRevisionStore::add(self::TYPE, $docid, $content, $source, $userId, $restoredFrom);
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
