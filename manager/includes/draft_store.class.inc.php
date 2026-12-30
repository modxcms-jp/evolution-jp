<?php

require_once __DIR__ . '/publish_schedule.class.inc.php';

/**
 * 文書の下書きの行（1 つの文書に 1 件）の読み書きと状態。使い方と状態の意味は assets/docs/drafts.md。
 * 状態（status・pub_date）と失敗の理由（failure_code・failure_field）を書くのは、このクラスだけにする。
 * 行は、表 site_drafts の列に content_hash（DB が計算した中身のハッシュ。読んだときから変わっていないかを条件にするのに使う）を足した配列で渡す（値は文字列）。
 *
 * 採用の規則（値の整形・文書への書き込み）は EvoDraftAdoption が持つ。公開側の要求からも使う。
 * 状態を持たない静的クラス。
 */
final class EvoDraftStore
{
    /**
     * 下書きが持つ文書の項目。ほかに TV（tv<TV の ID>）を持つ。
     * エイリアス・親・テンプレート・公開の欄などは通常の保存で変える
     */
    const FIELDS = [
        'pagetitle',
        'longtitle',
        'description',
        'introtext',
        'content',
        'menutitle',
        'link_attributes',
    ];

    const DRAFT = 'draft';
    const SCHEDULED = 'scheduled';
    const FAILED = 'failed';

    private const INTERRUPTED = 'interrupted';

    private const TABLE = '[+prefix+]site_drafts';
    private const HASH = 'SHA2(content, 256)';
    // 読んだときの content_hash と同じかの条件。文字列のまま比べると、接続の照合順序の違いでエラーになるので、バイト列で比べる
    private const SAME_CONTENT = 'UNHEX(' . self::HASH . ')=UNHEX(?)';
    // claimDue() で取ったままの行。値は [文書の ID, INTERRUPTED]
    private const CLAIMED = "docid=? AND status='failed' AND failure_code=?";

    /**
     * 文書の下書きの行。無ければ null
     */
    public static function find(int $docid): ?array
    {
        $rows = db()->run(
            'SELECT *, ' . self::HASH . ' AS content_hash FROM ' . self::TABLE . ' WHERE docid=?',
            [$docid]
        );
        return $rows ? $rows[0] : null;
    }

    /**
     * 文書の下書きの中身。無い・壊れているときは []
     */
    public static function content(int $docid): array
    {
        $row = self::find($docid);
        return $row ? (self::decode($row) ?: []) : [];
    }

    /**
     * 行の中身を配列にする（FIELDS と tv<数字> のキーだけ。古い下書きの余分な項目は落とす）。空なら []。
     * 壊れていて読めなければ false（通知や例外にしない。公開側の要求からも呼ばれる）。クラスのオブジェクトは復元しない
     *
     * @return array|false
     */
    public static function decode(array $row)
    {
        if ((string)$row['content'] === '') {
            return [];
        }
        $values = @unserialize($row['content'], ['allowed_classes' => false]);
        if (!is_array($values)) {
            return false;
        }
        return array_filter($values, static function ($key) {
            return in_array($key, self::FIELDS, true) || preg_match('/\Atv[0-9]+\z/', (string)$key);
        }, ARRAY_FILTER_USE_KEY);
    }

    /**
     * 中身を保存する。行が無ければふつうの下書きとして作り、あれば状態・予約の日時・失敗の理由を変えない。
     * 予約を外すときは、先に cancelSchedule() を呼ぶ。
     * 行の有無を見てから書き分けると、その間に採用が行を消したときに保存が失われるので、1 文で書く
     */
    public static function save(int $docid, array $values): void
    {
        $content = serialize($values);
        $row = self::find($docid);
        if ($row && $row['content'] === $content) {
            return;
        }
        $editedon = request_time();
        $editedby = (int)evo()->getLoginUserID();
        db()->run(
            'INSERT INTO ' . self::TABLE . ' (docid, content, editedon, editedby) VALUES (?, ?, ?, ?)'
            . ' ON DUPLICATE KEY UPDATE content=?, editedon=?, editedby=?',
            [$docid, $content, $editedon, $editedby, $content, $editedon, $editedby]
        );
    }

    /**
     * 読んだときから変わっていない行の中身を入れ替える。最後に保存した日時と利用者は変えない
     *
     * @return bool 入れ替えたら true。読んだあとに変わっていたら false
     */
    public static function replaceContent(array $row, array $values): bool
    {
        return db()->run(
            'UPDATE ' . self::TABLE . ' SET content=? WHERE docid=? AND ' . self::SAME_CONTENT,
            [serialize($values), (int)$row['docid'], $row['content_hash']]
        ) === 1;
    }

    /**
     * 状態を問わず消す
     */
    public static function delete(int $docid): void
    {
        db()->table('site_drafts')->where('docid', $docid)->delete();
    }

    /**
     * 採用を予約する。失敗の理由は消える
     */
    public static function schedule(int $docid, int $pubDate): void
    {
        db()->run(
            'UPDATE ' . self::TABLE . " SET status='scheduled', pub_date=?, failure_code='', failure_field='' WHERE docid=?",
            [$pubDate, $docid]
        );
    }

    /**
     * 予約を取り消して、ふつうの下書きに戻す。pub_date は、次に予約するときの初期値として残す
     */
    public static function cancelSchedule(int $docid): void
    {
        db()->run('UPDATE ' . self::TABLE . " SET status='draft' WHERE docid=? AND status='scheduled'", [$docid]);
    }

    /**
     * 時刻の来た予約の文書の ID
     *
     * @return int[]
     */
    public static function dueIds(int $now): array
    {
        $rows = db()->run(
            'SELECT docid FROM ' . self::TABLE . ' WHERE ' . EvoPublishSchedule::draftWhere() . ' AND pub_date<=?',
            [$now]
        );
        return array_map('intval', array_column($rows, 'docid'));
    }

    /**
     * 時刻の来た予約を採用するために行を取る。先に失敗の状態（理由 interrupted＝途中で止まった）にし、読み直した行を返す。
     * 1 文の UPDATE で切り替えるので、同時に来た要求のうち 1 つだけが取れる。
     * 採用が途中で止まっても行は予約でなくなっているので、次の要求は試さず、理由が残る。
     * 済んだら finishClaim()、採用できなければ markFailed() を呼ぶ
     *
     * @return array|null 取れなければ null
     */
    public static function claimDue(int $docid, int $now): ?array
    {
        $claimed = db()->run(
            'UPDATE ' . self::TABLE . " SET status='failed', failure_code=?, failure_field='' WHERE docid=?"
            . ' AND ' . EvoPublishSchedule::draftWhere() . ' AND pub_date<=?',
            [self::INTERRUPTED, $docid, $now]
        );
        if ($claimed !== 1) {
            return null;
        }
        // 取ってから読むまでの間に、消して作り直された下書きは採用しない
        $row = self::find($docid);
        return $row && $row['status'] === self::FAILED && $row['failure_code'] === self::INTERRUPTED ? $row : null;
    }

    /**
     * claimDue() で取った行に、採用できなかった理由を書く。取ったあとに予約し直した行は変えない
     */
    public static function markFailed(int $docid, string $code, string $field = ''): void
    {
        db()->run(
            'UPDATE ' . self::TABLE . ' SET failure_code=?, failure_field=? WHERE ' . self::CLAIMED,
            [$code, $field, $docid, self::INTERRUPTED]
        );
    }

    /**
     * claimDue() で取った行を、採用が済んだあとに片付ける。採用した中身のままなら消す。
     * 採用の途中に保存し直されていれば、その中身はまだ文書に無いので、ふつうの下書きとして残す
     */
    public static function finishClaim(array $row): void
    {
        $claimed = [(int)$row['docid'], self::INTERRUPTED];
        $deleted = db()->run(
            'DELETE FROM ' . self::TABLE . ' WHERE ' . self::CLAIMED . ' AND ' . self::SAME_CONTENT,
            array_merge($claimed, [$row['content_hash']])
        );
        if ($deleted === 0) {
            db()->run('UPDATE ' . self::TABLE . " SET status='draft', failure_code='' WHERE " . self::CLAIMED, $claimed);
        }
    }

    /**
     * 今すぐ採用が済んだ行を消す。採用の途中に保存や予約で変わった行は残す
     */
    public static function deleteUnchanged(array $row): void
    {
        db()->run(
            'DELETE FROM ' . self::TABLE . ' WHERE docid=? AND status=? AND pub_date=? AND ' . self::SAME_CONTENT,
            [(int)$row['docid'], $row['status'], (int)$row['pub_date'], $row['content_hash']]
        );
    }
}
