<?php
$this->revision = new REVISION;

class REVISION
{
    // 下書きが持つ文書の項目（中身だけ）。ほかに TV（tv<TV の ID>）を持つ。
    // 保存（convertData()）も読み込み（getDraft()）も、この一覧と tv<数字> のキーだけを通す。
    // エイリアス・親・テンプレート・公開の欄などは通常の保存で変える
    const DRAFT_FIELDS = [
        'pagetitle',
        'longtitle',
        'description',
        'introtext',
        'content',
        'menutitle',
        'link_attributes',
    ];

    // 予約の採用に失敗した下書きは、status='draft' に戻し、description にこの接頭辞と理由のコードを入れて表す。
    // 理由のコード: too_long（詳細は項目名）・deleted（文書がごみ箱にある）・interrupted（途中で止まった）・unreadable（下書きを読めない）
    const ADOPT_FAILED_PREFIX = 'adopt_failed:';

    public $hasDraft;
    public $hasInherit;
    public $hasPending;
    public $hasAutoDraft;
    public $hasStandby;
    public $hasPrivate;

    public function __construct() {}

    public function getRevision($elmid)
    {
        $rs = db()->select(
            '*',
            '[+prefix+]site_revision',
            sprintf("elmid='%s'", $elmid)
        );
        $rev = [];
        while ($row = db()->getRow($rs)) {
            if ($row['version'] === 'inherit') {
                $rev['inherit'] = unserialize($row['content']);
            } else {
                $rev[$row['status']] = unserialize($row['content']);
            }
        }

        return $rev;
    }

    public function getRevisionObject($elmid, $elm = 'resource', $addContent = '')
    {
        $rs = $this->_setStatus($elmid, $elm);
        if (!$rs) {
            return false;
        }
        if ($addContent && !is_array($addContent)) {
            $addContent = explode(',', $addContent);
        }

        $rs = db()->select(
            '*',
            '[+prefix+]site_revision',
            sprintf("elmid='%s' AND element='%s'", $elmid, $elm)
        );
        $obj = [];
        while ($row = db()->getRow($rs)) {
            foreach ($row as $k => $v) {
                if ($k !== 'content') {
                    $obj[$k] = $v;
                    continue;
                }
                if (!$addContent) {
                    continue;
                }
                $tmp = unserialize($v);
                foreach ($addContent as $k2) {
                    if (!isset($tmp[$k2])) {
                        continue;
                    }
                    $obj[$k2] = $tmp[$k2];
                }
            }
        }

        return $obj;
    }

    /**
     * 下書きの TV の値を、下書きの画面・プレビューに出す値にする。空は既定値（$defaultText）。
     * 下書きの保存で、既定値と同じ値は空にしてある（DocAPI::limitDraftTmplvars()）。採用すると行が無くなり既定値になるので、それと同じに出す
     */
    public function tmplvarDisplayValue($value, $defaultText)
    {
        return $value === '' ? $defaultText : $value;
    }

    public function getDraft($elmid)
    {
        $rs = db()->select(
            '*',
            '[+prefix+]site_revision',
            sprintf("elmid='%s' AND version='0'", $elmid)
        );
        $row = db()->getRow($rs);

        return $this->draftFromRow($row ?: []) ?: [];
    }

    /**
     * 下書きの行から、下書きの中身（DRAFT_FIELDS と tv<数字> のキーだけ）を取り出す。
     * 中身が空なら []。シリアライズが壊れていて読めなければ false（通知や例外にしない。公開側の要求からも呼ばれる）。
     * クラスのオブジェクトは復元しない
     */
    public function draftFromRow($row)
    {
        $content = array_get($row, 'content');
        if (!$content) {
            return [];
        }
        $draft = @unserialize($content, ['allowed_classes' => false]);
        if ($draft === false || !is_array($draft)) {
            return false;
        }

        return $this->narrowDraft($draft);
    }

    /**
     * 下書きを予約する（status='standby'・採用の日時・失敗の理由を消す）
     */
    public function reserve($elmid, $pub_date)
    {
        return db()->update(
            [
                'pub_date' => (int)$pub_date,
                'status' => 'standby',
                'description' => '',
            ],
            '[+prefix+]site_revision',
            sprintf("elmid='%d' AND element='resource'", (int)$elmid)
        );
    }

    /**
     * 予約の採用のために行を取る。予約（standby）の行だけを、失敗の状態（理由 interrupted＝途中で止まった）にする。
     * 1 文の UPDATE で切り替え、変わった行が 1 のときだけ真を返す。同時に来たほかの要求が先に取った行は偽になる（ロック）。
     * 採用が途中で止まっても行は予約でなくなっているので、次の要求は試さず、理由が残る。成功したら呼び出し側が行を消す
     */
    public function claimForAdoption($internalKey)
    {
        db()->update(
            [
                'status' => 'draft',
                'description' => db()->escape(self::ADOPT_FAILED_PREFIX . 'interrupted'),
            ],
            '[+prefix+]site_revision',
            sprintf("internalKey=%d AND status='standby'", (int)$internalKey)
        );

        return db()->getAffectedRows() === 1;
    }

    /**
     * 失敗の理由を書く（description を adopt_failed:<コード> か adopt_failed:<コード>:<詳細> にする）
     */
    public function markAdoptFailed($internalKey, $code, $detail = '')
    {
        $reason = self::ADOPT_FAILED_PREFIX . $code . ($detail !== '' ? ':' . $detail : '');

        return db()->update(
            ['description' => db()->escape($reason)],
            '[+prefix+]site_revision',
            sprintf('internalKey=%d', (int)$internalKey)
        );
    }

    /**
     * 予約の採用に失敗した下書きの行の条件。$alias は表の別名（無ければ空）
     */
    public static function adoptFailedWhere($alias = '')
    {
        $p = $alias === '' ? '' : $alias . '.';

        return sprintf(
            "%sstatus='draft' AND %selement='resource' AND LEFT(%sdescription, %d)='%s'",
            $p,
            $p,
            $p,
            strlen(self::ADOPT_FAILED_PREFIX),
            self::ADOPT_FAILED_PREFIX
        );
    }

    /**
     * ツリー・子リソースの一覧の問い合わせに足す列。文書（$docAlias）の下書きが予約の採用に失敗した行なら 1、ほかは 0（別名 adopt_failed）。
     * 呼び出し側は、列 $alias.status（rev.status）を式にせず今までどおり素の列で選び、この列を足して、
     * adopt_failed が 1 なら状態を 'failed' として扱う。status を式に置き換えたり、description を GROUP BY に入れたり、
     * 集約（MAX）にしたりすると、ONLY_FULL_GROUP_BY の MySQL で DISTINCT の ORDER BY（sc.editedon など）が通らなくなるため。
     * GROUP BY sc.id,rev.status のままでよい
     */
    public static function failedSelectExpr($docAlias)
    {
        return sprintf(
            'EXISTS(SELECT 1 FROM %s AS rf WHERE rf.elmid=%s.id AND %s) AS adopt_failed',
            db()->getFullTableName('site_revision'),
            $docAlias,
            self::adoptFailedWhere('rf')
        );
    }

    /**
     * 行から失敗の理由を読む。失敗の行でなければ []
     * @return array{code?: string, detail?: string}
     */
    public static function adoptFailure($row)
    {
        $description = (string)array_get($row, 'description');
        if (
            array_get($row, 'status') !== 'draft'
            || strpos($description, self::ADOPT_FAILED_PREFIX) !== 0
        ) {
            return [];
        }
        $parts = explode(':', substr($description, strlen(self::ADOPT_FAILED_PREFIX)), 2);

        return ['code' => $parts[0], 'detail' => $parts[1] ?? ''];
    }

    /**
     * 失敗の理由を、画面に出す文にする。知らないコードは interrupted と同じ文
     */
    public static function adoptFailureMessage($failure)
    {
        $code = array_get($failure, 'code');
        if ($code === 'too_long') {
            evo()->loadExtension('DocAPI');
            $limits = DocAPI::FIELD_LENGTH_LIMITS;
            $field = array_get($failure, 'detail');
            if (isset($limits[$field])) {
                return sprintf(lang('field_too_long'), lang($limits[$field][0]), $limits[$field][1]);
            }
        }
        if (in_array($code, ['deleted', 'unreadable'], true)) {
            return lang('draft_adopt_failed_' . $code);
        }

        return lang('draft_adopt_failed_interrupted');
    }

    public function save($elmid = '', $resource = [], $status = 'inherit')
    {
        if (!$elmid) {
            return '';
        }

        $input = $this->convertData($resource);
        $input['status'] = $status;

        $rs = db()->select(
            '*',
            '[+prefix+]site_revision',
            sprintf("elmid='%s'", $elmid),
            'version DESC'
        );
        $exists_data = db()->getRow($rs);
        $total = db()->count($rs);
        $revision_content = serialize($input);
        $checksum = hash('crc32b', $revision_content);
        if (
            $total
            && $exists_data['checksum'] === $checksum
            && $exists_data['status'] == $status
        ) {
            return 'nochange';
        }
        $f = [
            'elmid' => $elmid,
            'status' => $status,
            'content' => db()->escape($revision_content),
            'element' => 'resource',
            'editedon' => request_time(),
            'editedby' => evo()->getLoginUserID(),
            'checksum' => $checksum,
            'version' => ($status === 'inherit') ? $total + 1 : 0,
        ];

        if ($total) {
            db()->update(
                $f,
                '[+prefix+]site_revision',
                sprintf("elmid='%s'", $elmid)
            );
        } else {
            db()->insert($f, '[+prefix+]site_revision');
        }

        return $total ? 'upd' : 'new';
    }

    public function delete($elmid = '', $status = '*')
    {
        if (!$elmid) {
            return 0;
        }

        return db()->delete(
            '[+prefix+]site_revision',
            $status === '*'
                ? sprintf("elmid='%s'", $elmid)
                : sprintf("elmid='%s' AND status='%s'", $elmid, $status)
        );
    }

    /**
     * フォームの値から、下書きに入れる値を作る。DRAFT_FIELDS と tv<数字> のキーだけを残す。
     * 本文は ta（編集画面の本文の欄）か content。送られなかった項目は入れない（既定値で埋めない）。
     * TV は配列なら '||' でつなぎ、接頭辞（tv<数字>_prefix）があれば通常の保存と同じ値（URL 型）にする
     */
    private function convertData($doc = [])
    {
        $input = [];
        foreach (self::DRAFT_FIELDS as $key) {
            if ($key === 'content') {
                $value = array_get($doc, 'content', array_get($doc, 'ta'));
            } else {
                $value = array_get($doc, $key);
            }
            if ($value !== null) {
                $input[$key] = $value;
            }
        }
        foreach ($doc as $k => $v) {
            if (!preg_match('/^tv[0-9]+$/', (string)$k)) {
                continue;
            }
            if (array_get($doc, $k . '_prefix') === null) {
                $input[$k] = is_array($v) ? implode('||', $v) : $v;
                continue;
            }
            // URL 型は通常の保存と同じ値にする
            $input[$k] = normalize_url_tv_value($v, $doc[$k . '_prefix']);
        }

        return $input;
    }

    /**
     * 保存済みの下書きを、DRAFT_FIELDS と tv<数字> のキーだけにする（読み込み用。値は変えない）。
     * 古い下書き（文書の 22 項目を持つ）も、中身の項目だけになる
     */
    private function narrowDraft($draft)
    {
        $input = [];
        foreach ($draft as $k => $v) {
            if (in_array($k, self::DRAFT_FIELDS, true) || preg_match('/^tv[0-9]+$/', (string)$k)) {
                $input[$k] = $v;
            }
        }
        return $input;
    }

    private function _setStatus($elmid, $elm = 'resource')
    {
        $rs = db()->select(
            '*',
            '[+prefix+]site_revision',
            sprintf("elmid='%s' AND element='%s'", $elmid, $elm)
        );
        if (!$rs) {
            return false;
        }

        $this->hasDraft = 0;
        $this->hasInherit = 0;
        $this->hasPending = 0;
        $this->hasAutoDraft = 0;
        $this->hasStandby = 0;
        $this->hasPrivate = 0;
        while ($row = db()->getRow($rs)) {
            if ($row['status'] === 'draft') {
                $this->hasDraft = 1;
            } elseif ($row['status'] === 'inherit') {
                $this->hasInherit = 1;
            } elseif ($row['status'] === 'pending') {
                $this->hasPending = 1;
            } elseif ($row['status'] === 'auto-draft') {
                $this->hasAutoDraft = 1;
            } elseif ($row['status'] === 'standby') {
                $this->hasStandby = 1;
            } elseif ($row['status'] === 'private') {
                $this->hasPrivate = 1;
            }
        }
        return true;
    }

    public function getRevisionStatus($elmid)
    {
        $rs = db()->select(
            '*',
            '[+prefix+]site_revision',
            sprintf(
                "elmid='%s' AND version='0'",
                $elmid
            )
        );
        $row = db()->getRow($rs);
        if (array_get($row, 'status')) {
            return $row['status'];
        }

        return 'nodraft';
    }

    public function getFormFromDraft($id)
    {
        $data = $this->getDraft($id);
        $form = [];
        foreach ($data as $k => $v) {
            $form[] = evo()->parseText(
                '<input type="hidden" name="[+name+]" value="[+value+]" />',
                [
                    'name' => $k,
                    'value' => hsc($v),
                ]
            );
        }

        return implode("\n", $form);
    }

    /*
    *  公開予定から下書きに変更
    *  (複数公開/複数下書きの仕様は未考慮)
    */
    public function chStandbytoDraft($elmid, $type = 'resource')
    {
        if (!$elmid) {
            return false;
        }

        return db()->update(
            ['status' => 'draft'],
            '[+prefix+]site_revision',
            sprintf(
                "element='%s' AND elmid='%s'",
                db()->escape($type),
                $elmid
            )
        );
    }

    public function convertTvid2Tvname($input)
    {
        $rs = db()->select('id,name', '[+prefix+]site_tmplvars');
        while ($row = db()->getRow($rs)) {
            $tvname['tv' . $row['id']] = $row['name'];
        }

        foreach ($input as $k => $v) {
            if (!isset($tvname[$k])) {
                continue;
            }
            unset($input[$k]);
            $input[$tvname[$k]] = $v;
        }
        if (isset($input['ta'])) {
            $input['content'] = $input['ta'];
            unset($input['ta']);
        }

        return $input;
    }
}
