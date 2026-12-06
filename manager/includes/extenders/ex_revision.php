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

        $draft = array_get($row, 'content') ? unserialize($row['content'])
            : [];
        if (!$draft) {
            return [];
        }

        return $this->narrowDraft($draft);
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
