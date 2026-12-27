<?php

$this->doc = new DocAPI;
require_once MODX_CORE_PATH . 'special_pages.class.inc.php';
require_once MODX_CORE_PATH . 'publish_schedule.class.inc.php';

// 文書の作成・更新・削除と、編集画面の値の整形・権限の確認（evo()->doc）。文書を扱うコードはこちらを使う。
// ex_documentapi.php の Document クラスは本体から使われておらず、非推奨（#1085）
class DocAPI
{
    // 値が複数になる TV の型。選ばなかったときは、項目が送られないので空として扱う
    const MULTI_VALUE_TV_TYPES = ['checkbox', 'listbox-multiple', 'custom_tv'];

    // 文字数に上限のある列（manager/includes/setup/create_tables.sql の定義と同じ）。値は [警告に出す項目名の言語キー, 上限の文字数]
    const FIELD_LENGTH_LIMITS = [
        'pagetitle' => ['resource_title', 255],
        'longtitle' => ['long_title', 255],
        'description' => ['resource_description', 255],
        'menutitle' => ['resource_opt_menu_title', 255],
        'link_attributes' => ['link_attributes', 255],
        'alias' => ['resource_alias', 245],
    ];

    public $mode;

    public function __construct()
    {
    }

    public function create($f = [], $groups = [])
    {
        $f = $this->correctResourceFields($f, 'create');

        $f['editedon'] = $f['createdon'];
        $f['editedby'] = $f['createdby'];

//		$f = $this->setPubStatus($f);
        $newdocid = $this->getNewDocID();
        if ($newdocid) {
            $f['id'] = $newdocid;
        }

        $fields = [];
        foreach ($f as $k => $v) {
            if ($this->isTv($k)) {
                $fields['tv'][$k] = $v;
                continue;
            }
            $fields['doc'][$k] = $v;
        }
        $id = db()->insert(db()->escape($fields['doc']), '[+prefix+]site_content');
        if (!$id) {
            return false;
        }
        if (preg_match('@^[1-9][0-9]*$@', array_get($fields, 'doc.parent', 0))) {
            db()->update(
                ['isfolder' => 1],
                '[+prefix+]site_content',
                sprintf("id='%s'", array_get($fields, 'doc.parent')));
        }

        if (!empty($fields['tv'])) {
            foreach ($fields['tv'] as $k => $v) {
                $this->saveTV($id, $k, $v);
            }
        }

        if ($groups) {
            foreach ($groups as $group) {
                $group = (int)$group;
                if ($group < 1) {
                    continue;
                }
                db()->insert(
                    ['document_group' => $group, 'document' => $id],
                    '[+prefix+]document_groups'
                );
            }
            // DocAPI は use_udperms に関係なくグループを書くので、印も関係なく計算する
            manager()->refreshDocumentPrivateFlags($id);
        }
        evo()->clearCache();
        return $id;
    }

    // $clearCache が偽なら、キャッシュを消さない（まとめて何件も更新する呼び出し側が、最後に 1 回だけ消すため）
    public function update($f = [], $docid = 0, $where = '', $clearCache = true)
    {
        if (!preg_match('@^[1-9][0-9]*$@', $docid)) {
            return false;
        }
        if (is_string($f) && str_contains($f, '=')) {
            [$k, $v] = explode('=', $f, 2);
            $f = [
                trim($k) => trim($v)
            ];
        }
        $f['id'] = $docid;
        $f = $this->correctResourceFields($f, 'update');

        $fields = [];
        foreach ($f as $k => $v) {
            if ($this->isTv($k)) {
                $fields['tv'][$k] = $v;
                continue;
            }
            $fields['doc'][$k] = $v;
        }
        // $f = $this->setPubStatus($f);

        if (!empty($fields['doc'])) {
            $rs = db()->update(
                db()->escape(
                    $fields['doc']
                ),
                '[+prefix+]site_content',
                sprintf("%s `id`='%d'", $where, $docid)
            );
        }
        if (!empty($fields['tv'])) {
            foreach ($fields['tv'] as $k => $v) {
                $this->saveTV($docid, $k, $v);
            }
        }
        if ($clearCache) {
            evo()->clearCache();
        }
        return $rs;
    }

    /**
     * @deprecated 1.4 で非推奨、1.5 で消す。trashCheck() と trash() を使う（assets/docs/deprecations.md）。
     * 中身は trash() に任せるので、子孫もゴミ箱へ移り、OnBeforeDocFormDelete・OnDocFormDelete が出る。
     * 消せないとき（設定で使っているページ・リンクされている文書など）は移さずに false を返す
     *
     * @param int $id 省くと表示中の文書
     * @return bool ゴミ箱へ移したら true
     */
    public function delete($id = 0, $where = '')
    {
        logDeprecated('DocAPI::delete()', 'DocAPI::delete() is deprecated. Use DocAPI::trashCheck() and DocAPI::trash() instead.');
        if (!preg_match('@^[0-9]+$@', (string)$id)) {
            return false;
        }
        $id = (int)$id ?: (int)evo()->documentIdentifier;
        if (!$id) {
            return false;
        }
        $check = $this->trashCheck($id);
        if ($check['warning'] !== '') {
            evo()->logEvent(0, 2, 'DocAPI::delete(): ' . $check['warning'], 'DocAPI', ['id' => $id]);
            return false;
        }
        return $this->trash($id, $check['children']) === '';
    }

    /**
     * 公開日・公開終了日から published を決める（リソースの保存、チャンクの保存、下書きの保存と採用の共通の規則）。
     * 未来の公開日は非公開、過去の公開日は公開、公開終了日が過去なら非公開（公開日より優先）。
     * 日付が空なら 0 にして published はそのまま。日付が解釈できないかは呼び出し側が先に
     * evo()->parseDateInput() で確かめる。整数（負を含む）の値はそのまま使う
     */
    public function setPubStatus($f)
    {
        $toTime = function ($value) {
            return is_int($value) ? $value : evo()->toTimeStamp($value);
        };

        if (!isset($f['pub_date']) || empty($f['pub_date'])) {
            $f['pub_date'] = 0;
        } else {
            $f['pub_date'] = $toTime($f['pub_date']);
            if ($f['pub_date'] < request_time()) {
                $f['published'] = 1;
            } elseif ($f['pub_date'] > request_time()) {
                $f['published'] = 0;
            }
        }

        if (empty($f['unpub_date'])) {
            $f['unpub_date'] = 0;
            return $f;
        }

        $f['unpub_date'] = $toTime($f['unpub_date']);
        if ($f['unpub_date'] < request_time()) {
            $f['published'] = 0;
        }
        return $f;
    }

    /**
     * 設定で使っているページ（EvoSpecialPages::protectedSettings()）に許さない公開の状態なら、その理由の文を返す（保存と下書きの採用の共通の判定）。
     * 非公開にする、未来の公開日がある、公開終了日がある、のどれかに当たると返す。当たるページでない・問題が無ければ空文字。
     * 警告と差し戻しは呼び出し側で行う。日付はタイムスタンプ（setPubStatus() を通した値）で渡す
     */
    public function protectedPubError($id, $published, $pub_date, $unpub_date)
    {
        $setting = $this->protectedPageSetting($id);
        if ($setting === '') {
            return '';
        }
        if ($published == 0) {
            return stripcslashes(lang('cannot_unpublish_' . $setting));
        }
        if ($pub_date > request_time() || $unpub_date) {
            return stripcslashes(lang('cannot_pub_dates_' . $setting));
        }
        return '';
    }

    /**
     * 下書きに入れる値を決める（下書きの保存と採用の共通の規則）。
     * $doc は今の文書の行（type を読む）、$fields は下書きの値。REVISION::DRAFT_FIELDS の項目（前後の空白を除く。
     * 配列は捨てる）と、TV（tv<数字>・tv<数字>_prefix）のキーだけを残す。ほかの項目（エイリアス・親・テンプレートなど）は
     * 下書きで変えられないので捨てる。種類は下書きでなく今の文書の行から取る。
     * 題名が空なら、ウェブリンクは untitled_weblink、ほかは untitled_resource にする。
     * ウェブリンクの本文は referenceContentForSave() で保存の形にする。列の長さを超えた項目があれば理由を返す（tooLongReason()）。
     * 止めずに [値, 理由] を返す（理由は normalizeForSave() と同じ配列の形。無ければ [] ）。
     * DB は書かない（読むのは、ウェブリンクの本文の URL から文書の ID を引くときだけ）。
     * 管理画面だけの関数は呼ばない（予約の採用は公開側で動く）
     */
    public function draftFieldsForSave($doc, $fields)
    {
        evo()->loadExtension('REVISION');
        $values = [];
        foreach ($fields as $key => $value) {
            $key = (string)$key;
            if (in_array($key, REVISION::DRAFT_FIELDS, true)) {
                if (!is_array($value)) {
                    $values[$key] = trim((string)$value);
                }
            } elseif (preg_match('/^tv[0-9]+(_prefix)?$/', $key)) {
                $values[$key] = $value;
            }
        }

        $isReference = array_get($doc, 'type') === 'reference';
        if (isset($values['pagetitle']) && $values['pagetitle'] === '') {
            $values['pagetitle'] = lang($isReference ? 'untitled_weblink' : 'untitled_resource');
        }
        if ($isReference && isset($values['content'])) {
            $values['content'] = $this->referenceContentForSave($values['content']);
        }

        return [$values, $this->tooLongReason($values)];
    }

    /**
     * 下書きを文書へ採用するときの値を決める（今すぐ採用・予約の受け付け・予約の時刻の採用の共通の規則）。
     * 今の文書の行を読み、draftFieldsForSave() で中身の項目だけにする。下書きが空なら [[], []]。
     * 文書の行が無ければ理由 doc_missing を返す。
     * 返り値は [採用する値, 理由]（理由は normalizeForSave() と同じ配列の形。無ければ []）。
     * 警告と差し戻し・ログは呼び出し側で行う
     */
    public function draftForAdoption($docid, $draft)
    {
        $doc = db()->getRow(
            db()->select('type,template', '[+prefix+]site_content', where('id', '=', (int)$docid))
        );
        if (!$doc) {
            return [[], ['code' => 'doc_missing', 'message' => lang('error_no_results')]];
        }
        if (!$draft) {
            return [[], []];
        }
        return $this->draftFieldsForSave($doc, $draft);
    }

    /**
     * 下書きを文書へ採用する（今すぐ採用・予約の時刻の採用の共通の入口）。
     * 書くのは、文書の中身の項目（REVISION::DRAFT_FIELDS）と、呼び出し側が足した editedby、TV だけ。
     * 文書の項目は update() で、TV は下書きの tv<ID> の値を通常の保存と同じ規則（tmplvarValueForSave()）で保存する。
     * TV は、文書の今のテンプレートにあるものだけを書く（無い TV の値は捨てる）。
     * $draft は draftForAdoption() の返り値。
     * $clearCache が偽なら、キャッシュを消さない（呼び出し側が、行を消したあとに 1 回だけ消す。予約の反映）。
     * $evaluateEvalDefault が偽なら、既定値が @@EVAL の TV は既定値を評価しない（予約の反映は公開側で動くため。
     * 既定値と同じ値は、下書きを保存するとき limitDraftTmplvars() が空にしてある）
     */
    public function updateFromDraft($draft, $docid, $evaluateEvalDefault = true, $clearCache = true)
    {
        evo()->loadExtension('REVISION');
        $fields = [];
        foreach (REVISION::DRAFT_FIELDS as $key) {
            if (array_key_exists($key, $draft)) {
                $fields[$key] = $draft[$key];
            }
        }
        if (!empty($draft['editedby'])) {
            $fields['editedby'] = (int)$draft['editedby'];
        }
        $rs = $this->update($fields, $docid, '', $clearCache);
        if ($rs === false) {
            return false;
        }
        $template = (int)db()->getValue(
            db()->select('template', '[+prefix+]site_content', where('id', '=', (int)$docid))
        );
        $tmplvars = [];
        foreach ($this->templateTmplvars($template, false) as $row) {
            $key = 'tv' . $row['id'];
            if (array_key_exists($key, $draft)) {
                $tmplvars[$row['id']] = $this->tmplvarValueForSave($row, $draft[$key], $evaluateEvalDefault);
            }
        }
        if ($tmplvars) {
            $this->saveTmplvars($docid, $tmplvars);
            if ($clearCache) {
                evo()->clearCache();
            }
        }
        return $rs;
    }

    /**
     * 下書きに入れる TV の値を、通常の保存と同じ範囲に絞る。
     * テンプレートに無い TV と、今のユーザーが変えられない TV は落とす。選ばなかった複数選択の TV は、
     * 採用で空にできるよう空文字で残す（下書きの項目が無いことは「変えない」の意味にするため）。
     * テンプレートにあって今のユーザーが変えられない TV の下書きの値は、$existing（保存済みの下書き）のものを引き継ぐ。
     * 既定値と同じ値は空にしておく（通常の保存で行を作らないのと同じ。既定値が @@EVAL ならここ＝管理画面で評価して比べ、
     * 予約の反映＝公開側では評価しない。updateFromDraft()）
     */
    public function limitDraftTmplvars($fields, $existing = [])
    {
        $inTemplate = [];
        foreach ($this->templateTmplvars($fields['template'] ?? 0, false) as $row) {
            $inTemplate['tv' . $row['id']] = $row;
        }
        $allowed = [];
        foreach ($this->templateTmplvars($fields['template'] ?? 0) as $row) {
            $key = 'tv' . $row['id'];
            $allowed[$key] = true;
            if (!isset($fields[$key]) && in_array($row['type'], self::MULTI_VALUE_TV_TYPES, true)) {
                $fields[$key] = '';
            }
        }
        foreach (array_keys($fields) as $key) {
            if (preg_match('@^(tv[0-9]+)(_prefix)?$@', (string)$key, $m) && !isset($allowed[$m[1]])) {
                unset($fields[$key]);
            }
        }
        foreach ($existing as $key => $value) {
            if (isset($inTemplate[$key]) && !isset($allowed[$key])) {
                $fields[$key] = $value;
            }
        }
        foreach ($inTemplate as $key => $row) {
            if (!array_key_exists($key, $fields)) {
                continue;
            }
            // URL 型（接頭辞つき）は、通常の保存・REVISION::convertData() と同じく接頭辞をつないだ値で比べる
            $prefixKey = $key . '_prefix';
            $value = isset($fields[$prefixKey]) && !is_array($fields[$key])
                ? normalize_url_tv_value($fields[$key], $fields[$prefixKey])
                : $fields[$key];
            if ($this->tmplvarValueForSave($row, $value) === false) {
                $fields[$key] = '';
                // 接頭辞が残ると、REVISION の保存で接頭辞だけの値になるので外す
                unset($fields[$prefixKey]);
            }
        }
        return $fields;
    }

    /**
     * テンプレートに割り当てた TV の行を rank 順に返す。$checkAccess が真なら、今の管理ユーザーが変えられる TV だけ
     * （判定は ManagerAPI::tmplvarAccessCondition()。文書グループで絞らない利用者は全部）
     */
    public function templateTmplvars($template, $checkAccess = true)
    {
        $template = (int)$template;
        if (!$template) {
            return [];
        }
        $where = sprintf('tvtpl.templateid=%d', $template);
        $cond = $checkAccess ? manager()->tmplvarAccessCondition('tv') : '';
        if ($cond !== '') {
            $where .= " AND {$cond}";
        }
        $rs = db()->select(
            'DISTINCT tv.*',
            [
                '[+prefix+]site_tmplvars AS tv',
                'INNER JOIN [+prefix+]site_tmplvar_templates AS tvtpl ON tvtpl.tmplvarid = tv.id'
            ],
            $where,
            'tv.rank'
        );
        $rows = [];
        while ($row = db()->getRow($rs)) {
            $rows[] = $row;
        }
        return $rows;
    }

    /**
     * TV の値を保存する形にする。配列は '||' でつなぐ。空か既定値と同じなら false（保存せず、あれば行を消す）。
     * リソースの保存と下書きの採用の共通の規則。URL 型の接頭辞は呼び出し側で整えてから渡す。
     * $evaluateEvalDefault が偽なら、既定値が @@EVAL の TV は既定値を評価せず、比べない（空でなければ値を返す）
     */
    public function tmplvarValueForSave($row, $value, $evaluateEvalDefault = true)
    {
        if (is_array($value)) {
            $value = implode('||', $value);
        }
        $value = (string)$value;
        if (strlen($value) === 0) {
            return false;
        }
        // @@EVAL の既定値は $row を読めるので、変数名は通常の保存のときと同じにしておく
        $default = $row['default_text'];
        if (substr($default, 0, 6) === '@@EVAL') {
            if (!$evaluateEvalDefault) {
                return $value;
            }
            $default = eval(trim(substr($default, 7)));
        }
        return $value != $default ? $value : false;
    }

    /**
     * TV の値を保存する。$tmplvars は [TV の id => 値]。値が false なら行を消す（tmplvarValueForSave() の返り値）
     */
    public function saveTmplvars($docid, $tmplvars)
    {
        $docid = (int)$docid;
        $rs = db()->select(
            'id, tmplvarid',
            '[+prefix+]site_tmplvar_contentvalues',
            where('contentid', '=', $docid)
        );
        $rowIds = [];
        while ($row = db()->getRow($rs)) {
            $rowIds[$row['tmplvarid']] = $row['id'];
        }
        foreach ($tmplvars as $tmplvarid => $value) {
            $tmplvarid = (int)$tmplvarid;
            if ($value === false) {
                if (isset($rowIds[$tmplvarid])) {
                    db()->delete(
                        '[+prefix+]site_tmplvar_contentvalues',
                        where('id', '=', (int)$rowIds[$tmplvarid])
                    );
                }
                continue;
            }
            $f = db()->escape(['contentid' => $docid, 'tmplvarid' => $tmplvarid, 'value' => $value]);
            if (isset($rowIds[$tmplvarid])) {
                db()->update(
                    $f,
                    '[+prefix+]site_tmplvar_contentvalues',
                    sprintf("tmplvarid='%d' AND contentid='%d'", $tmplvarid, $docid)
                );
                continue;
            }
            db()->insert($f, '[+prefix+]site_tmplvar_contentvalues');
        }
    }

    // type : 'create' or 'update'
    private function correctResourceFields($fields,$type='create')
    {
        $keys = array_keys($fields);
        foreach ($keys as $k) {
            if (!evo()->get_docfield_type($k)) {
                unset($fields[$k]);
            }
        }

        $fields['editedon'] = request_time();

        if (empty($fields['editedby']) && $editedBy = evo()->getLoginUserID()) {
            $fields['editedby'] = $editedBy;
        }

        if ($type == 'create') {
            return $this->_fieldsForCreate($fields);
        }

        return $this->fieldsForUpdate($fields);
    }

    private function _fieldsForCreate($fields)
    {
        if (!isset($fields['published'])) {
            $fields['published'] = config('publish_default', 0);
        }
        if (array_get($fields, 'pagetitle', '') === '') {
            $fields['pagetitle'] = lang('untitled_resource');
        }
        if (!isset($fields['createdon'])) {
            $fields['createdon'] = request_time();
        }
        if (!isset($fields['createdby'])) {
            $fields['createdby'] = evo()->getLoginUserID();
            if( $fields['createdby'] === false ) {
                $fields['createdby'] = 0;
            }
        }

        if (empty($fields['publishedon']) && !empty($fields['published'])) {
            $fields['publishedon'] = $fields['editedon'];
        }
        if (empty($fields['template'])) {
            $fields['template'] = config('default_template', 0);
        }

        return $fields;
    }

    private function fieldsForUpdate($fields)
    {
        if (isset($fields['pagetitle']) && $fields['pagetitle'] === '') {
            $fields['pagetitle'] = lang('untitled_resource');
        }

        if (!empty($fields['published'])) {
            $fields['publishedon'] = request_time();
            if (empty($fields['publishedby']) && $fields['editedby']) {
                $fields['publishedby'] = $fields['editedby'];
            }
        }

        return $fields;
    }

    public function saveTV($doc_id, $name, $value)
    {
        static $tv = [];
        if (!isset($tv[$doc_id][$name])) {
            $rs = db()->select(
                [
                    'doc_id' => 'doc.id',
                    'tv_name' => 'var.name',
                    'tv_id' => 'tt.tmplvarid',
                    'template_id' => 'doc.template'
                ],
                [
                    '[+prefix+]site_content doc',
                    'left join [+prefix+]site_tmplvar_templates tt on tt.templateid=doc.template',
                    'left join [+prefix+]site_tmplvars var on var.id=tt.tmplvarid'
                ],
                sprintf("doc.id='%s' and tt.tmplvarid is not null", $doc_id)
            );
            while ($row = db()->getRow($rs)) {
                $tv[$row['doc_id']][$row['tv_name']] = $row;
            }
        }
        if (!isset($tv[$doc_id][$name])) {
            return;
        }
        if ($this->hasTmplvar($tv[$doc_id][$name]['tv_id'], $doc_id)) {
            db()->update(
                [
                    'value' => db()->escape($value)
                ],
                '[+prefix+]site_tmplvar_contentvalues',
                sprintf(
                    "tmplvarid='%s' AND contentid='%s'",
                    $tv[$doc_id][$name]['tv_id'],
                    $doc_id
                )
            );
            return;
        }
        db()->insert(
            [
                'tmplvarid' => $tv[$doc_id][$name]['tv_id'],
                'contentid' => $doc_id,
                'value' => db()->escape($value)
            ],
            '[+prefix+]site_tmplvar_contentvalues'
        );
    }

    private function hasTmplvar($tmplvarid, $doc_id)
    {
        $rs = db()->select(
            '*',
            '[+prefix+]site_tmplvar_contentvalues',
            sprintf(
                "tmplvarid='%s' AND contentid='%s'",
                $tmplvarid,
                $doc_id
            )
        );
        return db()->count($rs);
    }

    private function isTv($key)
    {
        static $tv = null;
        if (isset($tv[$key])) {
            return $tv[$key];
        }
        if ($tv !== null) {
            return false;
        }
        $tv = [];
        $rs = db()->select('id,name', '[+prefix+]site_tmplvars');
        while ($row = db()->getRow($rs)) {
            $tv[$row['name']] = $row['id'];
        }
        if (!isset($tv[$key])) {
            return false;
        }
        return $tv[$key];
    }

    public function initValue($form_v)
    {
        $fields = explode(
            ',',
            'id,ta,alias,type,contentType,pagetitle,longtitle,description,link_attributes,isfolder,published,pub_date,unpub_date,parent,template,menuindex,searchable,cacheable,editedby,editedon,publishedon,publishedby,richtext,content_dispo,donthit,menutitle,hidemenu,introtext'
        );
        if (isset($form_v['ta'])) {
            $form_v['content'] = $form_v['ta'];
            unset($form_v['ta']);
        }
        // ta は上で content に移しているので、content も配列を拒否する
        if (isset($form_v['content']) && is_array($form_v['content'])) {
            alert()->setError(2);
            alert()->dumpError();
        }
        foreach ($fields as $key) {
            if (!isset($form_v[$key])) {
                $form_v[$key] = '';
            }
            // フィールドは文字列だけを受ける。配列（pagetitle[]=x など）は形式違いとして拒否する
            if (is_array($form_v[$key])) {
                alert()->setError(2);
                alert()->dumpError();
            }
            $value = trim($form_v[$key]);
            switch ($key) {
                case 'id': // auto_increment
                case 'parent':
                case 'template':
                case 'menuindex':
                case 'publishedon':
                case 'publishedby':
                case 'content_dispo':
                    if (!preg_match('@^[0-9]+$@', $value)) {
                        $value = 0;
                    }
                    break;
                case 'published':
                case 'isfolder':
                case 'donthit':
                case 'hidemenu':
                case 'richtext':
                    if (!preg_match('@^[01]$@', $value)) {
                        $value = 0;
                    }
                    break;
                case 'searchable':
                case 'cacheable':
                    if (!preg_match('@^[01]$@', $value)) {
                        $value = 1;
                    }
                    break;
                case 'pub_date':
                case 'unpub_date':
                    // 空は 0。解釈できない日付は元の入力を残し、normalizeForSave() で拒否させる
                    $ts = evo()->parseDateInput($value);
                    $value = $ts === null ? $value : $ts;
                    break;
                case 'editedon':
                    $value = request_time();
                    break;
                case 'editedby':
                    if (empty($value)) {
                        $value = evo()->getLoginUserID('mgr');
                    }
                    break;
                case 'type':
                    if ($value === '') {
                        $value = 'document';
                    }
                    break;
                case 'contentType':
                    if ($value === '') {
                        $value = 'text/html';
                    }
                    break;
                case 'longtitle':
                case 'description':
                case 'link_attributes':
                case 'introtext':
                case 'menutitle':
                case 'pagetitle':
                case 'content':
                case 'alias':
                    break;
            }
            $form_v[$key] = $value;
        }
        return $form_v;
    }

    /**
     * 保存する値を決める（通常の保存の整形。下書きは中身の項目だけなので draftFieldsForSave() を通す）。
     * 入力は initValue() を通したフォームの値。エイリアスの整形・自動の付与と重複の確かめ、richtext、
     * 拡張子から contentType、ウェブリンクの本文と空の題名、末尾が / のエイリアスでフォルダにする、
     * 列の長さの確かめ（tooLongReason()）、日付の解釈と published（setPubStatus()）を行う。$mode が 'new' なら、続けて公開の権限・
     * publishedon・publishedby・createdby・createdon も決める。'edit' は決めない（今の文書の値を使う項目は publishFieldsForUpdate()）。
     * 公開の権限（$canPublish）と利用者の ID（$userId）は引数で渡す。null なら、ログイン中の利用者の値で補う
     * （公開側から呼ぶときは、閲覧者でなく操作する利用者の値を渡す）。
     * 止めずに [値, 理由] を返す（draftFieldsForSave()・draftForAdoption() と同じく、理由を値と分けて返す配列の形）。
     * 問題が無ければ [] 、あれば ['code' => 'duplicate_alias'・'invalid_date'・'too_long' のどれか, 'message' => 警告の文]。差し戻しは呼び出し側で行う。
     * 理由があるときの値は途中まで。DB は書かない。管理画面だけの関数は呼ばない（公開側からも呼べる）
     *
     * @param array $form_v initValue() を通した値
     * @param string $mode 'new' か 'edit'
     * @param bool|null $canPublish 公開の権限（publish_document）。null なら hasPermission() で補う
     * @param int|null $userId 利用者の ID。null なら getLoginUserID() で補う
     */
    public function normalizeForSave($form_v, $mode, $canPublish = null, $userId = null)
    {
        [$alias, $duplicateId] = $this->aliasForSave(
            array_get($form_v, 'id'),
            array_get($form_v, 'alias'),
            array_get($form_v, 'parent'),
            array_get($form_v, 'pagetitle'),
            $mode
        );
        $form_v['alias'] = $alias;
        if ($duplicateId) {
            return [$form_v, [
                'code' => 'duplicate_alias',
                'message' => $this->duplicateAliasMessage($duplicateId, $alias),
            ]];
        }
        if ($form_v['type'] !== 'reference' && $form_v['contentType'] !== 'text/html') {
            $form_v['richtext'] = 0;
        }

        $form_v = $this->applyAliasEnding($form_v);

        if ($form_v['type'] === 'reference') {
            $form_v['content'] = $this->referenceContentForSave($form_v['content']);
        }

        if ($form_v['pagetitle'] === '') {
            if ($form_v['type'] === 'reference') {
                $form_v['pagetitle'] = lang('untitled_weblink');
            } else {
                $form_v['pagetitle'] = lang('untitled_resource');
            }
        }

        $tooLong = $this->tooLongReason($form_v);
        if ($tooLong) {
            return [$form_v, $tooLong];
        }

        foreach (['pub_date', 'unpub_date'] as $dateField) {
            $timestamp = evo()->parseDateInput(array_get($form_v, $dateField, ''));
            // 解釈できない日付と 1970 年より前の日付は、DB に渡さず差し戻す
            if ($timestamp === null || $timestamp < 0) {
                return [$form_v, ['code' => 'invalid_date', 'message' => lang('mgrlog_dateinvalid')]];
            }
            $form_v[$dateField] = $timestamp;
        }
        // 公開日・公開終了日による published の決め方は setPubStatus() に一本化している
        $form_v = $this->setPubStatus($form_v);

        if ($mode !== 'new') {
            return [$form_v, []];
        }

        $canPublish = $canPublish ?? evo()->hasPermission('publish_document');
        $userId = $userId ?? evo()->getLoginUserID();
        if (!$canPublish) {
            $form_v['pub_date'] = 0;
            $form_v['unpub_date'] = 0;
            $form_v['published'] = 0;
        }
        $form_v['publishedon'] = $this->publishedonForSave($form_v, 0, $canPublish);
        $form_v['publishedby'] = $form_v['published'] ? $userId : 0;

        $form_v['createdby'] = $userId;
        $form_v['createdon'] = request_time();
        return [$form_v, []];
    }

    /**
     * 列の長さを超えた入力の理由を返す（無ければ []）。通常の保存と下書きの保存・採用の共通の確かめ。
     * 渡された値のうち、FIELD_LENGTH_LIMITS にある項目を文字数（mb_strlen）で確かめ、最初に超えた項目を
     * ['code' => 'too_long', 'field' => 項目名, 'message' => 警告の文] で返す。DB に渡す前に差し戻すための確かめで、
     * 厳格な SQL モードでは長すぎる値が SQL のエラー（500）になる。DB は書かない
     */
    public function tooLongReason($values)
    {
        foreach (self::FIELD_LENGTH_LIMITS as $field => [, $max]) {
            if (!isset($values[$field]) || mb_strlen((string)$values[$field], 'UTF-8') <= $max) {
                continue;
            }
            return [
                'code' => 'too_long',
                'field' => $field,
                'message' => $this->tooLongMessage($field),
            ];
        }
        return [];
    }

    /**
     * 長さの上限を超えた項目の警告の文（「"%s" is too long…」）。項目名は FIELD_LENGTH_LIMITS のキー
     */
    public function tooLongMessage($field)
    {
        [$labelKey, $max] = self::FIELD_LENGTH_LIMITS[$field];
        return sprintf(lang('field_too_long'), lang($labelKey), $max);
    }

    /**
     * 本文の Data URI の画像をファイルにするか（通常の保存・下書きの保存の共通の条件）
     */
    public function shouldConvertDataUri($fields)
    {
        return $fields['type'] !== 'reference'
            && !empty($fields['content'])
            && evo()->getConfig('convert_datauri_to_file', 1);
    }

    /**
     * ウェブリンクの本文を保存する形にする。改行・< を含むなら空、URL なら文書の ID、それ以外はタグを除く
     */
    public function referenceContentForSave($content)
    {
        $content = (string)$content;
        if (strpos($content, "\n") !== false || strpos($content, '<') !== false) {
            return '';
        }
        if (!empty($content) && !preg_match('{^[1-9][0-9]+$}', $content)) {
            return evo()->getIdFromUrl($content) ?: strip_tags($content);
        }
        return $content;
    }

    /**
     * エイリアスを保存する形にする（整形・自動の付与）。重複は、見つかった文書の ID を返すだけで、止めない。
     * friendly_urls が無効なら整形だけ。automatic_alias が 1 なら題名から、2 ならフォルダ内の連番を付ける。
     * 返り値は [エイリアス, 重複した文書の ID（無ければ 0）]
     */
    public function aliasForSave($id, $alias, $parent, $pagetitle, $mode = 'new')
    {
        if ($alias) {
            $alias = evo()->stripAlias($alias);
        }
        if (!evo()->config('friendly_urls')) {
            return [$alias, 0];
        }

        if (!$parent) {
            $parent = '0';
        }
        if ($alias && !evo()->config('allow_duplicate_alias')) {
            // 保存する形（末尾の / と、更新では friendly_url_suffix を外した値）で重複を確かめる。返すのは整形後のまま
            $saved = $this->aliasAsSaved($alias, $mode);
            return [$alias, $saved === '' ? 0 : $this->findDuplicateAlias($id, $saved, $parent)];
        }

        if ($alias || !evo()->config('automatic_alias')) {
            return [$alias, 0];
        }
        $i = evo()->config('automatic_alias');
        if ($i == 1) {
            return [manager()->get_alias_from_title($id, $pagetitle), 0];
        }
        if ($i == 2) {
            return [manager()->get_alias_num_in_folder($id, $parent), 0];
        }
        return [$alias, 0];
    }

    // エイリアスの終わりの形で決まる項目を決める。拡張子（.css など）なら contentType、末尾が / ならフォルダーにして / を外す
    // （末尾が / のときは、拡張子とみなさない）
    private function applyAliasEnding($form_v)
    {
        $types = [
            '.xml' => 'text/xml',
            '.rss' => 'application/rss+xml',
            '.css' => 'text/css',
            '.js' => 'text/javascript',
            '.txt' => 'text/plain',
        ];
        $pos = strrpos($form_v['alias'], '.');
        if ($pos !== false && $form_v['contentType'] === 'text/html') {
            $form_v['contentType'] = $types[substr($form_v['alias'], $pos)] ?? 'text/html';
        }
        if (substr($form_v['alias'], -1) === '/') {
            $form_v['alias'] = $this->stripFolderSlash($form_v['alias']);
            $form_v['isfolder'] = 1;
        }
        return $form_v;
    }

    // 保存されるときの形のエイリアス（末尾が / なら外す。更新では friendly_url_suffix も外す）
    private function aliasAsSaved($alias, $mode)
    {
        if (substr($alias, -1) === '/') {
            $alias = $this->stripFolderSlash($alias);
        }
        return $mode === 'edit' ? $this->stripFriendlyUrlSuffix($alias) : $alias;
    }

    // 末尾が / のエイリアス（フォルダーにする指定）から / を外して整形し直す
    private function stripFolderSlash($alias)
    {
        return evo()->stripAlias(trim($alias, '/'));
    }

    /**
     * 同じエイリアスの別の文書の ID を返す（無ければ 0）。use_alias_path が有効なら同じ親の中、無効なら全体で探す。
     * エイリアスが数字だけ（alias_as_docid()）なら、その数字を ID に持ち、エイリアスが空の文書も重複とみなす
     * （その文書の URL がこのエイリアスになるため）。
     * どちらも $id の文書自身は除く（新規の文書は $id が 0 か空で、除く文書はない）。
     * allow_duplicate_alias の設定はここでは見ない（呼ぶ側で確かめる）
     */
    public function findDuplicateAlias($id, $alias, $parent)
    {
        $others = sprintf('id<>%d', (int) $id);
        if (evo()->config('use_alias_path')) {
            $others .= sprintf(' AND parent=%d', (int) $parent);
        }
        $docid = db()->getValue(
            db()->select(
                'id',
                '[+prefix+]site_content',
                sprintf("%s AND alias='%s'", $others, db()->escape($alias)),
                '',
                1
            )
        );
        $aliasId = alias_as_docid($alias);
        if ($docid < 1 && $aliasId) {
            $docid = db()->getValue(
                db()->select(
                    'id',
                    '[+prefix+]site_content',
                    sprintf("%s AND alias='' AND id=%d", $others, $aliasId),
                    '',
                    1
                )
            );
        }
        return (int) $docid;
    }

    // エイリアスの重複の警告の文（findDuplicateAlias() が見つけた文書の ID と、重複したエイリアス）
    public function duplicateAliasMessage($docid, $alias)
    {
        return sprintf(lang('duplicate_alias_found'), $docid, $alias);
    }

    /**
     * 更新の保存で、公開の権限と今の文書の値から決める項目（published・unpub_date・publishedon・publishedby・pub_date）を返す。
     * 公開の権限が無い利用者は、今の値のまま。$f は normalizeForSave() の値、$existing は今の文書の行。
     * 項目は順に決め、あとの項目は先に決めた値を使う。
     * $canPublish・$userId は引数で渡す。null なら hasPermission('publish_document')・getLoginUserID() で補う
     */
    public function publishFieldsForUpdate($f, $existing, $canPublish = null, $userId = null)
    {
        $canPublish = $canPublish ?? evo()->hasPermission('publish_document');
        $userId = $userId ?? evo()->getLoginUserID();
        $f['published'] = $canPublish ? $f['published'] : $existing['published'];
        $f['unpub_date'] = $canPublish ? $f['unpub_date'] : $existing['unpub_date'];
        $f['publishedon'] = $this->publishedonForSave($f, $existing['publishedon'], $canPublish);
        $f['publishedby'] = $this->publishedbyForSave($f, $existing, $canPublish, $userId);
        $f['pub_date'] = $this->pubDateForSave($f, $existing, $canPublish);
        return $f;
    }

    /**
     * 保存する publishedon。公開の権限が無ければ $timestamp（今の値）のまま。過去の公開日があればその日、
     * 公開のままなら今の値、非公開なら 0、新たに公開するなら今の時刻。$canPublish が null なら hasPermission() で補う
     */
    public function publishedonForSave($f, $timestamp, $canPublish = null)
    {
        $canPublish = $canPublish ?? evo()->hasPermission('publish_document');
        if (!$canPublish) {
            return $timestamp;
        }

        if ($f['published'] && $f['pub_date'] && $f['pub_date'] <= request_time()) {
            return $f['pub_date'];
        }

        if (0 < $timestamp && $f['published']) {
            return $timestamp;
        }

        if (!$f['published']) {
            return 0;
        }

        return request_time();
    }

    private function publishedbyForSave($f, $existing, $canPublish, $userId)
    {
        if (!$canPublish) {
            return $existing['publishedby'];
        }

        if ($f['published'] && $f['pub_date'] && $f['pub_date'] <= request_time()) {
            return $existing['publishedby'];
        }

        if (0 < $existing['publishedon'] && $f['published']) {
            return $existing['publishedby'];
        }

        if (!$f['published']) {
            return 0;
        }

        return $userId;
    }

    private function pubDateForSave($f, $existing, $canPublish)
    {
        if (!$canPublish) {
            return $existing['pub_date'];
        }
        if (!evo()->config('auto_pub_date')) {
            return $f['pub_date'];
        }
        if ($f['pub_date']) {
            return $f['pub_date'];
        }
        if (!$f['published']) {
            return 0;
        }
        return $f['publishedon'];
    }

    // 更新の保存で、エイリアスの末尾の friendly_url_suffix を外す（重複の確かめのあとに行う）
    public function stripFriendlyUrlSuffix($alias)
    {
        $suffix = evo()->conf_var('friendly_url_suffix');
        $len = strlen($suffix);
        if (substr($alias, -$len) === $suffix) {
            return substr($alias, 0, -$len);
        }
        return $alias;
    }

    /**
     * 文書の isfolder を決める。子が 1 つでもあれば '1'、なければ $isfolder のまま。
     * 子を数えられなかったとき（クエリの失敗）は false を返す
     */
    public function isfolderForSave($id, $isfolder)
    {
        $rs = db()->select('COUNT(id) AS count', '[+prefix+]site_content', where('parent', '=', (int)$id));
        if (!$rs) {
            return false;
        }
        $row = db()->getRow($rs);
        return $row['count'] > 0 ? '1' : $isfolder;
    }

    // 親を isfolder=1 にする（親が無ければ何もしない）。更新に失敗したら false
    public function markAsFolder($parent)
    {
        $parent = (int)$parent;
        if (!$parent) {
            return true;
        }
        return (bool)db()->update(
            'isfolder=1',
            '[+prefix+]site_content',
            where('id', '=', $parent)
        );
    }

    /**
     * 子が無くなった前の親を isfolder=0 にする。子が残っていれば何もしない。
     * 失敗したときは理由の文、成功したか何もしなかったときは空文字を返す
     */
    public function unmarkEmptyFolder($parent)
    {
        $parent = (int)$parent;
        $rs = db()->select('COUNT(id) as total', '[+prefix+]site_content', where('parent', '=', $parent));
        if (!$rs) {
            return "An error occured while attempting to find the old parents' children.";
        }
        $row = db()->getRow($rs);
        if ($row['total']) {
            return '';
        }
        $rs = db()->update(
            'isfolder = 0',
            '[+prefix+]site_content',
            where('id', '=', $parent)
        );
        return $rs ? '' : 'An error occured while attempting to change the old parent to a regular document.';
    }

    public function getNewDocID()
    {
        $docIdIncrementMethod = (int)config('docid_incrmnt_method', 0);

        if ($docIdIncrementMethod === 1) {
            $rs = db()->select(
                'MIN(T0.id)+1',
                '[+prefix+]site_content AS T0 LEFT JOIN [+prefix+]site_content AS T1 ON T0.id + 1 = T1.id',
                'T1.id IS NULL'
            );
            return db()->getValue($rs);
        }

        if ($docIdIncrementMethod === 2) {
            $rs = db()->select(
                'MAX(id)+1',
                '[+prefix+]site_content'
            );
            return db()->getValue($rs);
        }
        return false;
    }

    public function fixTvNest($form_v)
    {
        if (isset($form_v['ta'])) {
            $form_v['content'] = $form_v['ta'];
            unset($form_v['ta']);
        }
        foreach ($form_v as $k => $v) {
            if (is_array($v)) {
                continue;
            }
            $form_v[$k] = str_replace(
                '[*' . $k . '*]',
                '[ *' . $k . '* ]',
                $v
            );
        }
        return $form_v;
    }

    public function canSaveDraft()
    {
        return 1;
    }

    /**
     * そのリソースが当たる設定名（EvoSpecialPages::protectedSettings()）。当たらなければ空文字
     */
    public function protectedPageSetting($id)
    {
        $id = (int)$id;
        if (!$id) {
            return '';
        }
        foreach (EvoSpecialPages::protectedSettings() as $setting) {
            if ($id === (int)evo()->config($setting)) {
                return $setting;
            }
        }
        return '';
    }

    /**
     * 削除を止める警告の言語キー。当たらなければ空文字。
     * $asChild が真なら、そのリソースが子孫にあって親の削除を止めるときの言語キー（文の中に ID の %d を持つ）
     */
    public function deleteGuardKey($id, $asChild = false)
    {
        $setting = $this->protectedPageSetting($id);
        if ($setting === '') {
            return '';
        }
        return ($asChild ? 'cannot_delete_child_' : 'cannot_delete_') . $setting;
    }

    /**
     * 非公開にするのを止める警告の言語キー。当たらなければ空文字
     */
    public function unpublishGuardKey($id)
    {
        $setting = $this->protectedPageSetting($id);
        return $setting === '' ? '' : 'cannot_unpublish_' . $setting;
    }

    /**
     * 非公開にできるかを確かめる（設定で使っているページは非公開にできない）。利用者の権限は見ない。何も変えない
     *
     * @param int $id
     * @return string 止める理由の文言（画面の警告と同じ）。空なら非公開にできる
     */
    public function unpublishCheck($id)
    {
        $guardKey = $this->unpublishGuardKey($id);
        return $guardKey === '' ? '' : stripcslashes(lang($guardKey));
    }

    /**
     * 文書の操作の確認の文言（document-actions.js の operations の表が言語キーで引く）。警告の文言は EvoSpecialPages::protectedSettings() から組み立てる
     */
    const ACTION_LANG_KEYS = [
        'confirm_delete_resource', 'confirm_delete_resource_children', 'confirm_batch_delete',
        'confirm_batch_publish', 'confirm_batch_unpublish',
        'confirm_publish', 'confirm_unpublish', 'confirm_resource_duplicate', 'confirm_undelete',
        'confirm_purge_resource', 'confirm_purge_resource_children',
    ];

    /**
     * document-actions.js へ渡す設定（header.inc.php が EvoDocumentActions.config に入れる）。
     * ids は「設定名 => リソースの ID」、lang は「言語キー => 文言」、menu は右クリックメニューの状態での出し分け（DocumentMenu::stateConfig()）
     */
    public function actionConfig()
    {
        $ids = [];
        $keys = self::ACTION_LANG_KEYS;
        foreach (EvoSpecialPages::protectedSettings() as $setting) {
            $ids[$setting] = (int)evo()->config($setting);
            $keys[] = 'cannot_delete_' . $setting;
            $keys[] = 'cannot_unpublish_' . $setting;
        }
        $lang = [];
        foreach ($keys as $key) {
            $lang[$key] = stripcslashes(lang($key));
        }
        include_once(MODX_CORE_PATH . 'controls/document_menu.class.php');
        return js_value(['ids' => $ids, 'lang' => $lang, 'menu' => DocumentMenu::stateConfig()]);
    }

    /**
     * 削除していない子があるか（削除で一緒に削除される子の有無。isfolder の設定とは別）
     */
    public function hasLiveChildren($id)
    {
        return (bool)$this->idsWithLiveChildren([$id]);
    }

    /**
     * 渡した ID のうち、削除していない子を持つものの ID の配列（一覧の行など、まとめて調べるとき用）
     */
    public function idsWithLiveChildren(array $ids)
    {
        return $this->idsWithChildren($ids, true);
    }

    /**
     * 渡した ID のうち、子を持つものの ID の配列。$liveOnly が false ならゴミ箱の子も数える
     */
    public function idsWithChildren(array $ids, $liveOnly = false)
    {
        $ids = array_filter(array_map('intval', $ids));
        if (!$ids) {
            return [];
        }
        $rs = db()->select(
            'DISTINCT parent',
            '[+prefix+]site_content',
            sprintf('parent IN (%s)%s', implode(',', $ids), $liveOnly ? " AND deleted='0'" : '')
        );
        $result = [];
        while ($row = db()->getRow($rs)) {
            $result[] = (int)$row['parent'];
        }
        return $result;
    }

    /**
     * リソース $id の子孫すべて（ゴミ箱のものも含む）を「ID => ゴミ箱にあるか」で返す。$id 自身は含まない
     * （parent が循環していても含まない）。$id が 0 ならサイトの全リソース。
     * evo()->getChildIds() はゴミ箱のリソースを含まないので、DB を 1 段ずつたどる。
     * 使い分けは assets/docs/method-index.md の「文書の木をたどる」
     */
    public function descendants($id)
    {
        $id = (int)$id;
        $found = [$id => true];
        $level = [$id];
        while ($level) {
            $rs = db()->select('id, deleted', '[+prefix+]site_content', sprintf('parent IN (%s)', implode(',', $level)));
            $level = [];
            while ($row = db()->getRow($rs)) {
                if (!isset($found[(int)$row['id']])) {
                    $found[(int)$row['id']] = (bool)$row['deleted'];
                    $level[] = (int)$row['id'];
                }
            }
        }
        unset($found[$id]);
        return $found;
    }

    /**
     * ゴミ箱にあるリソースの ID の配列（ゴミ箱を空にするときの対象）
     */
    public function trashedIds()
    {
        $rs = db()->select('id', '[+prefix+]site_content', 'deleted=1');
        $ids = [];
        while ($row = db()->getRow($rs)) {
            $ids[] = (int)$row['id'];
        }
        return $ids;
    }

    /**
     * ゴミ箱のリソース $id を完全に削除するときの対象（$id と子孫）を集め、消せるかを確かめる。何も消さない。
     * 子孫を残すと親の無いリソースになるので、完全な削除は子孫ごと行う。$id がゴミ箱に無いとき、
     * ゴミ箱に無い子孫（個別に復活させたものなど）があるときは、消せない理由を返す。
     * 利用者の権限は見ない（管理画面の処理は、呼び出し側で checkPermissions() などを確かめる）。
     *
     * @param int $id
     * @return array ['warning' => 消せない理由（空なら消せる）, 'ids' => $id と子孫の ID（重なりなし。$id が先頭）, 'parent' => $id の親]
     *     ids と parent は warning があっても返す（呼び出し側が、理由を見せる前に対象の権限を確かめられるように）。
     *     $id のリソースが無いときは ids が空
     */
    public function purgeCheck($id)
    {
        $id = (int)$id;
        $target = db()->getRow(db()->select('parent, deleted', '[+prefix+]site_content', 'id=' . $id));
        if (!$target) {
            return ['warning' => '', 'ids' => [], 'parent' => 0];
        }
        $descendants = $this->descendants($id);
        $liveId = array_search(false, $descendants, true);
        if (!(int)$target['deleted']) {
            $warning = sprintf('ID: %d %s', $id, lang('not_deleted'));
        } elseif ($liveId !== false) {
            $warning = sprintf(lang('cannot_purge_live_child'), $liveId);
        } else {
            $warning = '';
        }
        return [
            'warning' => $warning,
            'ids' => array_merge([$id], array_keys($descendants)),
            'parent' => (int)$target['parent'],
        ];
    }

    /**
     * ゴミ箱のリソースを完全に削除する（元に戻せない）。1 件（purgeCheck() の ids）でも、ゴミ箱の全件（trashedIds()）でも、ここを通す。
     * 文書グループとの結び付き・テンプレート変数の値・下書きの行も消す。ゴミ箱に無いリソースは、ID を渡しても消さない。
     * OnBeforeEmptyTrash・OnEmptyTrash を発火し、消す ID を ids で渡す（OnBeforeEmptyTrash のプラグインは ids を書き換えられる）。
     * 権限・消せるかの確かめと、キャッシュの消去（evo()->clearCache()）は呼び出し側が行う。
     *
     * @param array $ids 消すリソースの ID
     * @return bool 消せたら true（$ids が空のときも true）
     */
    public function purge(array $ids)
    {
        $ids = array_values(array_unique(array_map('intval', $ids)));
        evo()->event->vars['ids'] = &$ids;
        evo()->invokeEvent('OnBeforeEmptyTrash', evo()->event->vars);

        $result = true;
        if ($ids) {
            $content = evo()->getFullTableName('site_content');
            $trashed = sprintf('%s.id IN (%s) AND %s.deleted=1', $content, implode(',', array_map('intval', $ids)), $content);
            // リソースの行を消す前に、結び付いた行を消す（リソースの ID は別のリソースで使い回されうる）。値は「表 => リソースの ID の列と追加の条件」
            $related = [
                'document_groups' => ['document', ''],
                'site_tmplvar_contentvalues' => ['contentid', ''],
                'site_revision' => ['elmid', " AND %s.element='resource'"],
            ];
            foreach ($related as $name => [$column, $extra]) {
                $table = evo()->getFullTableName($name);
                db()->query(sprintf(
                    'DELETE %1$s FROM %1$s INNER JOIN %2$s ON %2$s.id = %1$s.%3$s WHERE %4$s%5$s',
                    $table,
                    $content,
                    $column,
                    $trashed,
                    sprintf($extra, $table)
                ));
            }
            $result = (bool)db()->delete($content, sprintf('id IN (%s) AND deleted=1', implode(',', array_map('intval', $ids))));
        }
        if ($result) {
            EvoAccessLog::detachDeletedDocuments($ids);
            evo()->invokeEvent('OnEmptyTrash', evo()->event->vars);
        }
        evo()->event->vars = [];
        return $result;
    }

    /*
     * 文書の状態を変える操作（ゴミ箱へ移す・ゴミ箱から戻す・公開・非公開）。
     * 管理画面の 1 件の操作（a=6・63・61・62）と一覧からの一括の操作（a=121）が使う。
     * 利用者の権限（delete_document などと、文書グループ・許可するリソースの範囲）は見ないので、呼び出し側で確かめる
     * （管理画面の処理は manager()->isDocumentInScope() など）。確かめる *Check() は更新せず、操作する側は確かめたあとの文書に使う
     */

    /**
     * ゴミ箱へ移せるかを確かめ、一緒に移す子孫を集める（文書があってゴミ箱に無いか・設定で使っているページ・リンクされているか・子孫）。何も変えない
     *
     * @param int $id
     * @return array ['warning' => 止める理由（空なら移せる）, 'children' => 一緒に移す子孫の ID（深さ優先の並び）]
     */
    public function trashCheck($id)
    {
        $id = (int)$id;
        $doc = db()->getRow(db()->select('deleted', '[+prefix+]site_content', 'id=' . $id));
        if (!$doc) {
            return ['warning' => sprintf('ID: %d %s', $id, lang('error_no_results')), 'children' => []];
        }
        // 移し直すと deletedon だけが変わり、一緒に移した子孫と時刻が分かれて、戻すときに子孫が残る
        if ((int)$doc['deleted']) {
            return ['warning' => sprintf('ID: %d %s', $id, lang('already_deleted')), 'children' => []];
        }
        $guardKey = $this->deleteGuardKey($id);
        if ($guardKey !== '') {
            return ['warning' => stripcslashes(lang($guardKey)), 'children' => []];
        }
        $linked = $this->linkedBy($id);
        if ($linked) {
            return [
                'warning' => sprintf(stripcslashes(lang('cannot_delete_linked_by')), implode(', ', $linked)),
                'children' => [],
            ];
        }
        $visited = [$id => true];
        return $this->trashChildren($id, $visited);
    }

    /**
     * ゴミ箱に無い子孫を集める。設定で使っているページがあれば、移せない理由を返す。
     * $visited は見た ID（parent が循環していても止まるように。descendants() と同じ）
     */
    private function trashChildren($parent, array &$visited)
    {
        $children = [];
        $rs = db()->select('id', '[+prefix+]site_content', sprintf("parent=%d AND deleted='0'", (int)$parent));
        while ($row = db()->getRow($rs)) {
            if (isset($visited[(int)$row['id']])) {
                continue;
            }
            $visited[(int)$row['id']] = true;
            $guardKey = $this->deleteGuardKey($row['id'], true);
            if ($guardKey !== '') {
                return ['warning' => sprintf(stripcslashes(lang($guardKey)), $row['id']), 'children' => []];
            }
            $children[] = (int)$row['id'];
            $sub = $this->trashChildren($row['id'], $visited);
            if ($sub['warning'] !== '') {
                return $sub;
            }
            $children = array_merge($children, $sub['children']);
        }
        return ['warning' => '', 'children' => $children];
    }

    /**
     * 本文に [~id~] を書いて $id へリンクしている、ゴミ箱に無い文書の ID
     */
    private function linkedBy($id)
    {
        $rs = db()->select('id', '[+prefix+]site_content', sprintf("content LIKE '%%[~%d~]%%' AND deleted='0'", (int)$id));
        $ids = [];
        while ($row = db()->getRow($rs)) {
            $ids[] = (int)$row['id'];
        }
        return $ids;
    }

    /**
     * 文書と子孫をゴミ箱へ移し、OnBeforeDocFormDelete・OnDocFormDelete を発火する。キャッシュの消去は呼び出し側が行う
     *
     * @param int $id
     * @param array $children trashCheck() が返した子孫の ID
     * @return string プラグインに止められたときは理由。移したときは空
     */
    public function trash($id, array $children)
    {
        $id = (int)$id;
        $children = array_map('intval', $children);
        $params = ['id' => $id, 'children' => $children, 'enableProcess' => true];
        evo()->invokeEvent('OnBeforeDocFormDelete', $params);
        if ($params['enableProcess'] == false) {
            return 'The deletion process was interrupted by plugin.';
        }

        $field = [
            'deleted' => '1',
            'deletedby' => (int)evo()->getLoginUserID(),
            'deletedon' => request_time(),
        ];
        if ($children && !db()->update($field, '[+prefix+]site_content', sprintf('id IN (%s)', implode(',', $children)))) {
            exit("Something went wrong while trying to set the document's children to deleted status...");
        }
        if (!db()->update($field, '[+prefix+]site_content', 'id=' . $id)) {
            exit('Something went wrong while trying to set the document to deleted status...');
        }

        $params = ['id' => $id, 'children' => $children];
        evo()->invokeEvent('OnDocFormDelete', $params);
        return '';
    }

    /**
     * ゴミ箱から戻す対象を集める。何も変えない。
     * 子孫は、$id と一緒にゴミ箱へ移したもの（deletedon が同じもの）。親がゴミ箱にあれば、ゴミ箱にある先祖も戻す
     * （戻した文書がゴミ箱の文書の下に残らないように。先祖のほかの子はゴミ箱に残す）
     *
     * @param int $id
     * @return array ['warning' => 戻せない理由（ゴミ箱に無いとき。空なら戻せる）, 'children' => 一緒に戻す子孫の ID,
     *     'ancestors' => 一緒に戻す先祖の ID（近い順）, 'parent' => $id の親]
     */
    public function restoreCheck($id)
    {
        $id = (int)$id;
        $doc = db()->getRow(db()->select('parent, deleted, deletedon', '[+prefix+]site_content', 'id=' . $id));
        if (!$doc || !(int)$doc['deleted']) {
            return ['warning' => sprintf('ID: %d %s', $id, lang('not_deleted')), 'children' => [], 'ancestors' => [], 'parent' => 0];
        }
        $visited = [$id => true];
        $children = $this->restoreChildren($id, (int)$doc['deletedon'], $visited);
        return [
            'warning' => '',
            'children' => $children,
            'ancestors' => $this->trashedAncestors((int)$doc['parent'], [$id => true]),
            'parent' => (int)$doc['parent'],
        ];
    }

    /**
     * $deletedon に一緒にゴミ箱へ移した子孫。$visited は見た ID（parent が循環していても止まるように）
     */
    private function restoreChildren($parent, $deletedon, array &$visited)
    {
        $children = [];
        $rs = db()->select('id', '[+prefix+]site_content', sprintf('parent=%d AND deleted=1 AND deletedon=%d', $parent, $deletedon));
        while ($row = db()->getRow($rs)) {
            if (isset($visited[(int)$row['id']])) {
                continue;
            }
            $visited[(int)$row['id']] = true;
            $children[] = (int)$row['id'];
            $children = array_merge($children, $this->restoreChildren((int)$row['id'], $deletedon, $visited));
        }
        return $children;
    }

    /**
     * $parent から上へたどり、ゴミ箱にある先祖の ID を近い順に返す。
     * $visited は見た ID（戻す文書自身を入れて渡す。parent が循環していても止まり、自身を先祖に含めない）
     */
    private function trashedAncestors($parent, array $visited = [])
    {
        $ancestors = [];
        while ($parent && !isset($visited[$parent])) {
            $visited[$parent] = true;
            $row = db()->getRow(db()->select('parent, deleted', '[+prefix+]site_content', 'id=' . (int)$parent));
            if (!$row) {
                break;
            }
            if ((int)$row['deleted']) {
                $ancestors[] = $parent;
            }
            $parent = (int)$row['parent'];
        }
        return $ancestors;
    }

    /**
     * 文書と子孫・先祖をゴミ箱から戻し、OnBeforeDocFormUnDelete・OnDocFormUnDelete を発火する。キャッシュの消去は呼び出し側が行う。
     * イベントの children は今までどおり子孫、ancestors は一緒に戻す先祖
     *
     * @param int $id
     * @param array $children restoreCheck() の children
     * @param array $ancestors restoreCheck() の ancestors
     * @return string プラグインに止められたときは理由。戻したときは空
     */
    public function restore($id, array $children, array $ancestors = [])
    {
        $id = (int)$id;
        $children = array_map('intval', $children);
        $ancestors = array_map('intval', $ancestors);
        $params = ['id' => $id, 'children' => $children, 'ancestors' => $ancestors, 'enableProcess' => true];
        evo()->invokeEvent('OnBeforeDocFormUnDelete', $params);
        if ($params['enableProcess'] == false) {
            return 'The undeletion process was interrupted by plugin.';
        }

        $field = ['deleted' => '0', 'deletedby' => '0', 'deletedon' => '0'];
        $others = array_merge($ancestors, $children);
        if ($others && !db()->update($field, '[+prefix+]site_content', sprintf('id IN (%s)', implode(',', $others)))) {
            exit("Something went wrong while trying to set the document's children to undeleted status...");
        }
        if (!db()->update($field, '[+prefix+]site_content', 'id=' . $id)) {
            exit('Something went wrong while trying to set the document to undeleted status...');
        }

        $params = ['id' => $id, 'children' => $children, 'ancestors' => $ancestors];
        evo()->invokeEvent('OnDocFormUnDelete', $params);
        return '';
    }

    /**
     * 文書の移動（親の変更）。管理画面の移動（a=52）と、移動の取り消し（EvoDocumentUndo）が使う。
     * 利用者の権限と移動先の確かめは見ないので、呼び出し側で先に確かめる（manager()->moveDenial()）
     */

    /**
     * $parent の下へ移すと同じエイリアスになる文書を返す。何も変えない。
     * 移動先にすでにある文書との重なりと、移動する文書どうしの重なりを、DB の照合順序で 1 度に見る。
     * 移動する文書どうしの組は、先に出てきた文書を相手として、あとの文書だけを返す
     *
     * @param int[] $ids 移動する文書
     * @param int $parent 移動先
     * @return array [['doc_id' => 移動する文書, 'target_id' => 重なる相手, 'alias' => エイリアス], ...]（エイリアスの重複を許す設定なら空）
     */
    public function moveAliasConflicts(array $ids, $parent)
    {
        if (evo()->config('allow_duplicate_alias')) {
            return [];
        }
        $ids = array_map('intval', $ids);
        $parent = (int)$parent;
        $movingIds = implode(',', $ids);
        $conflicts = [];
        foreach ($ids as $i => $id) {
            $alias = (string)db()->getValue(
                db()->select("IF(alias='', id, alias) AS alias", '[+prefix+]site_content', 'id=' . $id)
            );
            $same = sprintf("alias='%s'", db()->escape($alias));
            // エイリアスが空の文書の URL は ID になる。文字列のまま id と比べると、MySQL が「31-foo」を 31 と読む
            $aliasId = alias_as_docid($alias);
            if ($aliasId) {
                $same = sprintf("(%s OR (alias='' AND id=%d))", $same, $aliasId);
            }
            $rs = db()->select(
                'id',
                '[+prefix+]site_content',
                "((parent={$parent} AND id NOT IN ({$movingIds})) OR (id IN ({$movingIds}) AND id<>{$id}))"
                . " AND {$same}"
            );
            while ($row = db()->getRow($rs)) {
                $pos = array_search((int)$row['id'], $ids, true);
                if ($pos !== false && $i < $pos) {
                    continue; // 組の相手があとに出てくる文書は、その文書のほうで返す
                }
                $conflicts[] = ['doc_id' => $id, 'target_id' => $row['id'], 'alias' => $alias];
                break;
            }
        }
        return $conflicts;
    }

    /**
     * 文書を $parent の下へ移す（親・並び順・editedby の更新と、移動先・元の親の isfolder の手当て）。
     * 移動のイベントはない。キャッシュの消去は呼び出し側が行う
     *
     * @param int[] $ids 確かめたあとの文書
     * @param int $parent 移動先
     * @param array $restore 移動を取り消すときの、元の値。文書の ID => ['menuindex' => 並び順, 'editedby' => editedby]（origins の形）。
     *     指定のない文書は、渡した順に移動先の末尾へ置き（auto_menuindex がオフなら 0 から）、editedby はログイン中の利用者にする
     * @return array ['error' => 途中で失敗した理由（空なら移した）, 'moved' => 実際に移した文書の ID,
     *     'origins' => [文書の ID => ['parent' => 移す前の親, 'menuindex' => 移す前の並び順, 'editedby' => 移す前の editedby]]]
     */
    public function move(array $ids, $parent, array $restore = [])
    {
        $ids = array_values(array_unique(array_map('intval', $ids)));
        $parent = (int)$parent;
        $origins = [];
        $moved = [];
        $rs = db()->select('id, parent, menuindex, editedby', '[+prefix+]site_content', sprintf('id IN (%s)', implode(',', $ids)));
        if (!$rs) {
            return ['error' => "An error occured while attempting to find the resources' current parents.", 'moved' => [], 'origins' => []];
        }
        while ($row = db()->getRow($rs)) {
            $origins[(int)$row['id']] = [
                'parent' => (int)$row['parent'],
                'menuindex' => (int)$row['menuindex'],
                'editedby' => (int)$row['editedby'],
            ];
        }

        // 移動先を先にフォルダーにしておく（あとの更新が途中で止まっても、子が入った親が isfolder=0 のままにならない）
        if (!$this->markAsFolder($parent)) {
            return ['error' => 'An error occured while attempting to change the new parent to a folder.', 'moved' => [], 'origins' => []];
        }

        $next = 0;
        if (evo()->config('auto_menuindex') === null || evo()->config('auto_menuindex')) {
            $next = (int)db()->getValue(
                db()->select('max(menuindex)', '[+prefix+]site_content', where('parent', '=', $parent))
            ) + 1;
        }
        $userId = (int)evo()->getLoginUserID();
        foreach ($ids as $id) {
            $fields = [
                'parent' => $parent,
                'editedby' => isset($restore[$id]) ? (int)$restore[$id]['editedby'] : $userId,
                'menuindex' => isset($restore[$id]) ? (int)$restore[$id]['menuindex'] : $next++,
            ];
            if (!db()->update($fields, '[+prefix+]site_content', where('id', '=', $id))) {
                return [
                    'error' => 'An error occured while attempting to move the resource to the new parent.',
                    'moved' => $moved,
                    'origins' => $origins,
                ];
            }
            $moved[] = $id;
        }

        // 子が残らない元の親は、フォルダーでなくする
        foreach (array_unique(array_column($origins, 'parent')) as $oldParent) {
            $error = $this->unmarkEmptyFolder($oldParent);
            if ($error !== '') {
                return ['error' => $error, 'moved' => $moved, 'origins' => $origins];
            }
        }
        return ['error' => '', 'moved' => $moved, 'origins' => $origins];
    }

    /**
     * 文書を、同じ親の文書 $refId のすぐ前か後ろへ並べ替える（menuindex の更新）。前・後ろはリソースツリーの並びでの向きで、
     * 並びが menuindex のときだけ使える。番号の決め方は EvoSiblingOrder。ほかの兄弟は必要な分だけ番号をずらす
     * （見えない兄弟も含む。ずらした兄弟の editedby・editedon は変えない）。
     * イベントはない。権限の確かめ（並べ替えでも、親の下に置ける権限）とキャッシュの消去は呼び出し側が行う
     *
     * @param int $id 並べ替える文書
     * @param int $refId 隣にする文書
     * @param bool $after $refId の後ろなら true、前なら false
     * @return array ['error' => 失敗した理由（空なら並べ替えた）, 'changed' => 番号を書き換えたか,
     *     'menuindex' => 文書の新しい番号, 'shift' => [ずらした量 => [兄弟の ID => 元の番号]]]
     */
    public function placeBeside(int $id, int $refId, bool $after): array
    {
        require_once MODX_CORE_PATH . 'controls/resource_tree.class.php';
        require_once MODX_CORE_PATH . 'sibling_order.class.inc.php';

        $failed = ['error' => lang('tree_place_failed'), 'changed' => false, 'menuindex' => 0, 'shift' => []];
        $sort = ResourceTree::sortKey();
        if ($id === $refId || strpos($sort, 'menuindex ') !== 0) {
            return $failed;
        }
        $parent = (int)db()->getValue(db()->select('parent', '[+prefix+]site_content', 'id=' . $refId));
        $siblings = [];
        $rs = db()->select('sc.id, sc.menuindex', '[+prefix+]site_content AS sc', 'sc.parent=' . $parent, ResourceTree::orderBy());
        while ($row = db()->getRow($rs)) {
            $siblings[(int)$row['id']] = (int)$row['menuindex'];
        }
        if (!isset($siblings[$id], $siblings[$refId])) {
            return $failed;
        }
        $current = $siblings[$id];
        $order = array_keys($siblings);
        if (array_search($id, $order, true) === array_search($refId, $order, true) + ($after ? 1 : -1)) {
            return ['error' => '', 'changed' => false, 'menuindex' => $current, 'shift' => []];
        }

        unset($siblings[$id]);
        $at = array_search($refId, array_keys($siblings), true) + ($after ? 1 : 0);
        $plan = EvoSiblingOrder::plan($siblings, $at, $sort === 'menuindex DESC', $current);
        // 途中で止まっても兄弟の順が崩れないよう、遠い側（ずらす量の小さいほう）から書く
        ksort($plan['shift']);
        foreach ($plan['shift'] as $delta => $shifted) {
            if (!$this->shiftMenuindex(array_keys($shifted), $delta)) {
                return $failed;
            }
        }
        $fields = ['menuindex' => $plan['menuindex'], 'editedby' => (int)evo()->getLoginUserID()];
        if (!db()->update($fields, '[+prefix+]site_content', 'id=' . $id)) {
            return $failed;
        }
        return ['error' => '', 'changed' => true] + $plan;
    }

    /**
     * 文書の並び順の番号を $delta だけずらす。並べ替え（placeBeside()）と、その取り消し（EvoDocumentUndo）が使う
     *
     * @param int[] $ids
     * @param int $delta 戻すときは負
     * @return bool
     */
    public function shiftMenuindex(array $ids, int $delta): bool
    {
        return !$ids || (bool)db()->update(
            sprintf('menuindex=menuindex%+d', $delta),
            '[+prefix+]site_content',
            sprintf('id IN (%s)', implode(',', array_map('intval', $ids)))
        );
    }

    /**
     * 文書の名前（題名・メニュータイトル・エイリアスのどれか 1 つ）だけを変えて保存する。リソースツリーの「名前を変更」（a=147）が使う。
     * 値の整形・重複と長さの確かめ・イベント（OnBeforeDocFormSave・OnDocFormSave）・キャッシュの消去は、編集画面の保存と同じ決まりで行う。
     * イベントに渡す doc_vars は保存する文書の全項目、tv_vars はテンプレート変数の今の値で、プラグインが変えた分も保存する。
     * 公開の状態と日付は変えない。権限・編集中の人の確かめは呼び出し側が行う
     *
     * @param int $id
     * @param string $field pagetitle・menutitle・alias のどれか（ResourceTree::renameField()）
     * @param string $value 新しい名前。前後の空白は除き、改行は空白にする。空なら何も変えない
     * @return array ['error' => 保存しなかった理由（空なら成功）, 'changed' => 何か変わったか]
     */
    public function rename(int $id, string $field, string $value): array
    {
        $failed = ['error' => lang('tree_rename_failed'), 'changed' => false];
        $unchanged = ['error' => '', 'changed' => false];
        $current = db()->getRow(db()->select('*', '[+prefix+]site_content', 'id=' . $id));
        if (!$current || !in_array($field, ['pagetitle', 'menutitle', 'alias'], true)) {
            return $failed;
        }
        $value = trim(str_replace(["\r\n", "\n", "\r"], ' ', $value));
        if ($value === '') {
            return $unchanged;
        }

        $fields = [$field => $value];
        if ($field === 'alias') {
            [$fields, $error] = $this->renamedAliasFields($current, $value);
            if ($error !== '') {
                return ['error' => $error, 'changed' => false];
            }
        }
        if (!$this->changedValues($current, $fields)) {
            return $unchanged;
        }
        $tooLong = $this->tooLongReason($fields);
        if ($tooLong) {
            return ['error' => $tooLong['message'], 'changed' => false];
        }

        $tmplvars = $this->storedTmplvars($id, $current['template']);
        $param = ['mode' => 'upd', 'id' => $id, 'doc_vars' => $fields + $current, 'tv_vars' => $tmplvars];
        evo()->invokeEvent('OnBeforeDocFormSave', $param);

        $changes = $this->changedValues($current, $param['doc_vars']);
        $changedTmplvars = $this->changedValues($tmplvars, $param['tv_vars']);
        if (!$changes && !$changedTmplvars) {
            return $unchanged;
        }
        if (isset($changes['parent'])) {
            $error = $this->renamedParentError($id, (int)$changes['parent'], (string)$param['doc_vars']['alias']);
            if ($error !== '') {
                return ['error' => $error, 'changed' => false];
            }
        }
        // 変わった項目が TV だけでも、編集日時と編集者は更新する
        if (!$this->update($changes, $id, '', false)) {
            return $failed;
        }
        if ($changedTmplvars) {
            $this->saveTmplvars($id, $changedTmplvars);
        }
        if (isset($changes['parent'])) {
            $this->markAsFolder($changes['parent']);
            $this->unmarkEmptyFolder($current['parent']);
        }
        $inSiteCache = array_intersect_key($changes, ['published' => 1, 'alias' => 1, 'parent' => 1, 'isfolder' => 1]);
        evo()->clearCache(['target' => $inSiteCache ? 'sitecache' : 'pagecache']);

        evo()->event->vars = ['mode' => 'upd', 'id' => $id];
        evo()->invokeEvent('OnDocFormSave', evo()->event->vars);
        return ['error' => '', 'changed' => true];
    }

    // 名前の変更で、エイリアスから決まる項目（alias・contentType・isfolder）を編集画面の保存と同じ決まりで作る。返り値は [項目, 理由]
    private function renamedAliasFields(array $current, string $value): array
    {
        // 使える文字が無いと空になる。空のまま渡すと、自動のエイリアス（automatic_alias）に置き換わる
        if ((string)evo()->stripAlias($value) === '') {
            return [[], lang('tree_rename_bad_alias')];
        }
        [$alias, $duplicateId] = $this->aliasForSave($current['id'], $value, $current['parent'], $current['pagetitle'], 'edit');
        if ($duplicateId) {
            return [[], $this->duplicateAliasMessage($duplicateId, $alias)];
        }
        $fields = $this->applyAliasEnding([
            'alias' => $alias,
            'contentType' => $current['contentType'],
            'isfolder' => $current['isfolder'],
        ]);
        $fields['alias'] = (string)$this->stripFriendlyUrlSuffix($fields['alias']);
        return [$fields, $fields['alias'] === '' ? lang('tree_rename_bad_alias') : ''];
    }

    // 名前の変更の途中で OnBeforeDocFormSave のプラグインが親を変えたとき、その親の下に置けない理由（置けるなら空）
    private function renamedParentError(int $id, int $parent, string $alias): string
    {
        $message = manager()->invalidParentMessage([$id], $parent);
        if ($message !== '' || $alias === '' || !evo()->config('friendly_urls')
            || !evo()->config('use_alias_path') || evo()->config('allow_duplicate_alias')) {
            return $message;
        }
        $duplicateId = $this->findDuplicateAlias($id, $alias, $parent);
        return $duplicateId ? $this->duplicateAliasMessage($duplicateId, $alias) : '';
    }

    // 今の利用者が変えられる TV の、保存されている値（TV の id => 値。保存されていなければ false）。saveTmplvars() に渡せる形
    private function storedTmplvars(int $id, $template): array
    {
        $stored = [];
        $rs = db()->select('tmplvarid, value', '[+prefix+]site_tmplvar_contentvalues', 'contentid=' . $id);
        while ($row = db()->getRow($rs)) {
            $stored[$row['tmplvarid']] = $row['value'];
        }
        $values = [];
        foreach ($this->templateTmplvars($template) as $row) {
            $values[$row['id']] = $stored[$row['id']] ?? false;
        }
        return $values;
    }

    // $after のうち、$before と値が違うもの（DB の値は文字列なので、文字列で比べる。false と空文字は同じとみなす）
    private function changedValues(array $before, array $after): array
    {
        return array_filter($after, function ($value, $key) use ($before) {
            return !array_key_exists($key, $before) || (string)$value !== (string)$before[$key];
        }, ARRAY_FILTER_USE_BOTH);
    }

    /**
     * 文書の公開側の URL（サイトのルートからの相対。エンコードしない）を、DB に保存されている値から組み立てる。
     * 移動などの前後で URL が変わったかを、同じ要求の中で比べるためのもの（makeUrl() は結果を要求のあいだ覚えるので、
     * 変わったあとの URL を返さない）。組み立て方は makeUrl() と同じ。OnMakeUrl のプラグインが作る URL は見ない。
     * 画面に URL を出すときは makeUrl() を使う
     *
     * @param int[] $ids
     * @return array<int, string> ID => URL。フレンドリー URL が無効なら空（URL は ID だけで決まり、変わらない）。
     *     サイトの開始ページ・外部の URL へのウェブリンク・存在しない文書は、入れない（場所によって変わる URL を持たない）
     */
    public function urlPaths(array $ids): array
    {
        if (!evo()->config('friendly_urls')) {
            return [];
        }
        $useAlias = !evo()->friendlyUrlUsesId();
        $usePath = $useAlias && evo()->config('use_alias_path') == '1';
        $paths = [];
        foreach (array_unique(array_map('intval', $ids)) as $id) {
            $row = db()->getRow(db()->select('alias, parent, isfolder, type, content', '[+prefix+]site_content', 'id=' . $id));
            if (!$row || $id === (int)evo()->config('site_start')) {
                continue;
            }
            if ($row['type'] === 'reference' && !preg_match('@^(\[~)?[0-9]+(~\])?$@', trim($row['content']))) {
                continue;
            }
            $alias = $useAlias && $row['alias'] !== '' ? $row['alias'] : (string)$id;
            $path = evo()->config('friendly_url_prefix') . $alias
                . evo()->friendlyUrlSuffix($id, $alias, (int)$row['isfolder'] === 1);
            $ancestors = $usePath ? manager()->getAncestorIds($id) : [];
            foreach ($ancestors as $ancestor) {
                $ancestorAlias = (string)db()->getValue(
                    db()->select("IF(alias='', id, alias)", '[+prefix+]site_content', 'id=' . (int)$ancestor)
                );
                $path = $ancestorAlias . '/' . $path;
            }
            $paths[$id] = $path;
        }
        return $paths;
    }

    /**
     * 文書を公開し、キャッシュを消してから、1 件ずつ OnDocPublished（type=manual）を発火する（予約の公開と同じ順）。
     * 未来の公開日と、過ぎた公開終了日は外す
     *
     * @param array $ids 確かめたあとの文書の ID
     */
    public function publish(array $ids)
    {
        $ids = array_values(array_unique(array_map('intval', $ids)));
        $now = request_time();
        foreach ($ids as $id) {
            $doc = db()->getRow(db()->select('pub_date, unpub_date', '[+prefix+]site_content', 'id=' . $id));
            $field = [
                'published' => 1,
                'publishedby' => (int)evo()->getLoginUserID(),
                'publishedon' => $now,
                'editedon' => $now,
                'editedby' => (int)evo()->getLoginUserID(),
            ] + EvoPublishSchedule::manualDates(true, (int)($doc['pub_date'] ?? 0), (int)($doc['unpub_date'] ?? 0), $now);
            if (!db()->update($field, '[+prefix+]site_content', 'id=' . $id)) {
                exit('An error occured while attempting to publish the document.');
            }
        }
        evo()->clearCache();
        foreach ($ids as $id) {
            $params = ['docid' => $id, 'type' => 'manual'];
            evo()->invokeEvent('OnDocPublished', $params);
        }
    }

    /**
     * 文書を非公開にし、1 件ずつ OnDocUnPublished（type=manual）を発火してから、キャッシュを消す。
     * 過ぎた公開日は外す（予約の反映で公開し直さないように）。すでに未公開の文書は、何も変えず、イベントも出さない
     *
     * @param array $ids 確かめたあとの文書の ID（unpublishCheck() が理由を返すものは渡さない）
     */
    public function unpublish(array $ids)
    {
        $ids = array_values(array_unique(array_map('intval', $ids)));
        $now = request_time();
        foreach ($ids as $id) {
            $doc = db()->getRow(db()->select('published, pub_date', '[+prefix+]site_content', 'id=' . $id));
            // すでに未公開なら、最後に編集した人も変えない（未公開の文書を開けるかは editedby で決まる）
            if (!$doc || !(int)$doc['published']) {
                continue;
            }
            $field = [
                'published' => 0,
                'publishedby' => 0,
                'publishedon' => 0,
                'editedon' => $now,
                'editedby' => (int)evo()->getLoginUserID(),
            ] + EvoPublishSchedule::manualDates(false, (int)$doc['pub_date'], 0, $now);
            if (!db()->update($field, '[+prefix+]site_content', 'id=' . $id)) {
                exit('An error occured while attempting to unpublish the document.');
            }
            $params = ['docid' => $id, 'type' => 'manual'];
            evo()->invokeEvent('OnDocUnPublished', $params);
        }
        evo()->clearCache();
    }

    /**
     * @deprecated 1.4 で非推奨、1.5 で消す。manager()->can('document.move') を使う
     */
    public function canMoveDoc()
    {
        return $this->deprecatedCan('canMoveDoc', 'document.move');
    }

    /**
     * @deprecated 1.4 で非推奨、1.5 で消す。manager()->can('document.duplicate') を使う
     */
    public function canCopyDoc()
    {
        return $this->deprecatedCan('canCopyDoc', 'document.duplicate');
    }

    /**
     * @deprecated 1.4 で非推奨、1.5 で消す。manager()->can('document.delete') を使う
     */
    public function canDeleteDoc()
    {
        return $this->deprecatedCan('canDeleteDoc', 'document.delete');
    }

    /**
     * @deprecated 1.4 で非推奨、1.5 で消す。manager()->can('document.create') を使う
     */
    public function canCreateDoc()
    {
        return $this->deprecatedCan('canCreateDoc', 'document.create');
    }

    /**
     * @deprecated 1.4 で非推奨、1.5 で消す。manager()->can('document.edit') を使う
     */
    public function canEditDoc()
    {
        return $this->deprecatedCan('canEditDoc', 'document.edit');
    }

    /**
     * 非推奨の can*Doc() の中身。警告を残し、判定は ManagerAPI の操作の表（can()）に任せる（assets/docs/deprecations.md）
     */
    private function deprecatedCan(string $method, string $operation): bool
    {
        logDeprecated(
            "DocAPI::{$method}()",
            "DocAPI::{$method}() is deprecated. Use manager()->can('{$operation}') instead."
        );
        return manager()->can($operation);
    }

    public function existsDoc($id = 0)
    {
        $rs = db()->select('id', '[+prefix+]site_content', where('id', $id));
        return db()->count($rs) != 0;
    }
}
