<?php

require_once __DIR__ . '/publish_schedule.class.inc.php';

/**
 * 文書の下書きの行（1 つの文書に 1 件）の読み書きと状態。使い方と状態の意味は assets/docs/drafts.md。
 * 表の列の名前と値を知るのはこのクラスだけにし、外へは次の形の行で渡す（値は文字列）:
 * docid・status（DRAFT / SCHEDULED / FAILED）・content・pub_date・failure_code・failure_field・editedon・editedby・
 * content_hash（DB が計算した中身のハッシュ。読んだときから変わっていないかを条件にするのに使う）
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

    // 予約の採用に失敗した行は、列では status='draft' と、description のこの接頭辞・理由のコード（・項目名）で表す
    private const FAILURE_PREFIX = 'adopt_failed:';
    private const INTERRUPTED = 'interrupted';

    private const TABLE = '[+prefix+]site_revision';
    private const ROW_WHERE = "element='resource' AND version=0 AND elmid=?";
    private const HASH = "SHA2(COALESCE(content, ''), 256)";
    // 読んだときの content_hash と同じかの条件。文字列のまま比べると、接続の照合順序の違いでエラーになるので、バイト列で比べる
    private const SAME_CONTENT = 'UNHEX(' . self::HASH . ')=UNHEX(?)';

    /**
     * 文書の下書きの行。無ければ null
     */
    public static function find(int $docid): ?array
    {
        $rows = db()->run(
            'SELECT elmid, status, description, content, pub_date, editedon, editedby, ' . self::HASH . ' AS content_hash'
            . ' FROM ' . self::TABLE . ' WHERE ' . self::ROW_WHERE,
            [$docid]
        );
        return $rows ? self::toRow($rows[0]) : null;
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
        $checksum = hash('crc32b', $content);
        $editedon = request_time();
        $editedby = (int)evo()->getLoginUserID();
        db()->run(
            'INSERT INTO ' . self::TABLE . ' (element, elmid, version, status, content, checksum, editedon, editedby)'
            . " VALUES ('resource', ?, 0, 'draft', ?, ?, ?, ?)"
            . ' ON DUPLICATE KEY UPDATE content=?, checksum=?, editedon=?, editedby=?',
            [$docid, $content, $checksum, $editedon, $editedby, $content, $checksum, $editedon, $editedby]
        );
    }

    /**
     * 読んだときから変わっていない行の中身を入れ替える。最後に保存した日時と利用者は変えない
     *
     * @return bool 入れ替えたら true。読んだあとに変わっていたら false
     */
    public static function replaceContent(array $row, array $values): bool
    {
        $content = serialize($values);
        return db()->run(
            'UPDATE ' . self::TABLE . ' SET content=?, checksum=? WHERE ' . self::ROW_WHERE . ' AND ' . self::SAME_CONTENT,
            [$content, hash('crc32b', $content), (int)$row['docid'], $row['content_hash']]
        ) === 1;
    }

    /**
     * 状態を問わず消す
     */
    public static function delete(int $docid): void
    {
        db()->run("DELETE FROM " . self::TABLE . " WHERE element='resource' AND elmid=?", [$docid]);
    }

    /**
     * 採用を予約する。失敗の理由は消える
     */
    public static function schedule(int $docid, int $pubDate): void
    {
        db()->run(
            'UPDATE ' . self::TABLE . " SET status='standby', description='', pub_date=? WHERE " . self::ROW_WHERE,
            [$pubDate, $docid]
        );
    }

    /**
     * 予約を取り消して、ふつうの下書きに戻す。pub_date は、次に予約するときの初期値として残す
     */
    public static function cancelSchedule(int $docid): void
    {
        db()->run(
            'UPDATE ' . self::TABLE . " SET status='draft' WHERE " . self::ROW_WHERE . " AND status='standby'",
            [$docid]
        );
    }

    /**
     * 時刻の来た予約の文書の ID
     *
     * @return int[]
     */
    public static function dueIds(int $now): array
    {
        $rows = db()->run(
            'SELECT elmid FROM ' . self::TABLE . ' WHERE version=0 AND ' . EvoPublishSchedule::draftWhere() . ' AND pub_date<=?',
            [$now]
        );
        return array_map('intval', array_column($rows, 'elmid'));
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
            'UPDATE ' . self::TABLE . " SET status='draft', description=? WHERE " . self::ROW_WHERE
            . ' AND ' . EvoPublishSchedule::draftWhere() . ' AND pub_date<=?',
            [self::FAILURE_PREFIX . self::INTERRUPTED, $docid, $now]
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
            'UPDATE ' . self::TABLE . ' SET description=? WHERE ' . self::ROW_WHERE . " AND status='draft' AND description=?",
            [self::failureText($code, $field), $docid, self::FAILURE_PREFIX . self::INTERRUPTED]
        );
    }

    /**
     * claimDue() で取った行を、採用が済んだあとに片付ける。採用した中身のままなら消す。
     * 採用の途中に保存し直されていれば、その中身はまだ文書に無いので、ふつうの下書きとして残す
     */
    public static function finishClaim(array $row): void
    {
        $docid = (int)$row['docid'];
        $interrupted = self::FAILURE_PREFIX . self::INTERRUPTED;
        $where = self::ROW_WHERE . " AND status='draft' AND description=?";
        $deleted = db()->run(
            'DELETE FROM ' . self::TABLE . " WHERE {$where} AND " . self::SAME_CONTENT,
            [$docid, $interrupted, $row['content_hash']]
        );
        if ($deleted === 0) {
            db()->run('UPDATE ' . self::TABLE . " SET description='' WHERE {$where}", [$docid, $interrupted]);
        }
    }

    /**
     * 今すぐ採用が済んだ行を消す。採用の途中に保存や予約で変わった行は残す
     */
    public static function deleteUnchanged(array $row): void
    {
        $where = self::ROW_WHERE . ' AND pub_date=? AND ' . self::SAME_CONTENT;
        $values = [(int)$row['docid'], (int)$row['pub_date'], $row['content_hash']];
        if ($row['status'] === self::SCHEDULED) {
            $where .= " AND status='standby'";
        } elseif ($row['status'] === self::FAILED) {
            $where .= " AND status<>'standby' AND description=?";
            $values[] = self::failureText($row['failure_code'], $row['failure_field']);
        } else {
            $where .= " AND status<>'standby' AND NOT " . self::failedWhere();
        }
        db()->run('DELETE FROM ' . self::TABLE . " WHERE {$where}", $values);
    }

    /**
     * 予約の採用に失敗した行の条件。$alias は表の別名（無ければ空）
     */
    public static function failedWhere(string $alias = ''): string
    {
        $p = $alias === '' ? '' : $alias . '.';
        return sprintf(
            "(%1\$sstatus='draft' AND %1\$selement='resource' AND LEFT(%1\$sdescription, %2\$d)='%3\$s')",
            $p,
            strlen(self::FAILURE_PREFIX),
            self::FAILURE_PREFIX
        );
    }

    /**
     * ツリー・子リソースの一覧の問い合わせに足す列。文書（$docAlias）の下書きが予約の採用に失敗した行なら 1、ほかは 0（別名 adopt_failed）。
     * 呼び出し側は、列 $alias.status（rev.status）を式にせず素の列で選び、この列を足して、
     * adopt_failed が 1 なら状態を 'failed' として扱う。status を式に置き換えたり、description を GROUP BY に入れたり、
     * 集約（MAX）にしたりすると、ONLY_FULL_GROUP_BY の MySQL で DISTINCT の ORDER BY（sc.editedon など）が通らなくなるため
     */
    public static function failedSelectExpr(string $docAlias): string
    {
        return sprintf(
            'EXISTS(SELECT 1 FROM %s AS rf WHERE rf.elmid=%s.id AND %s) AS adopt_failed',
            db()->getFullTableName('site_revision'),
            $docAlias,
            self::failedWhere('rf')
        );
    }

    /**
     * 表の行（elmid・status・description と、ほかの列）を、このクラスの行の形にする。
     * 一覧のように、ほかの表とつないで読んだ行に使う。渡した行のほかの列は残す
     */
    public static function toRow(array $columns): array
    {
        $status = $columns['status'] === 'standby' ? self::SCHEDULED : self::DRAFT;
        $code = '';
        $field = '';
        $description = (string)$columns['description'];
        if ($status === self::DRAFT && strpos($description, self::FAILURE_PREFIX) === 0) {
            $status = self::FAILED;
            [$code, $field] = explode(':', substr($description, strlen(self::FAILURE_PREFIX)), 2) + [1 => ''];
        }
        $row = ['docid' => $columns['elmid'], 'status' => $status, 'failure_code' => $code, 'failure_field' => $field] + $columns;
        unset($row['elmid'], $row['description']);
        return $row;
    }

    private static function failureText(string $code, string $field): string
    {
        return self::FAILURE_PREFIX . $code . ($field === '' ? '' : ':' . $field);
    }
}
