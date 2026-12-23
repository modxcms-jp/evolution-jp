<?php

trait DocumentParserDocumentTreeTrait
{
    /**
     * name: getDocumentObject  - used by parser
     * desc: returns a document object - $method: alias, id
     */
    public function getDocumentObject($method = 'id', $identifier = '', $mode = 'direct')
    {
        if ($method === 'alias') {
            $identifier = $this->getIdFromAlias($identifier);
            if ($identifier === false) {
                return false;
            }
        }

        // 下書きを当てるのは、リクエストされた文書の prepareResponse だけ。
        // sendForward() 経由の prepareResponse（エラーページ・転送先）は別の文書なので、通常どおり出す。
        // 存在しない文書では executeParser() が prepareResponse より先に sendErrorPage() を呼ぶため、
        // previewObject の有無では見分けられない。sendForward() が印（forwardedResponse）を立て、previewObject も空にする。
        // revision の内容も同じ扱い（転送先に元の文書の内容を出さない）。revision は mode を見ず、
        // プレビュー中の文書を読むときは prepareResponse 以外の getDocumentObject でも下書きを重ねる。
        // ほかの文書（[*pagetitle:id(5)*] など）には重ねない。
        if (!$this->forwardedResponse && $mode === 'prepareResponse' && $this->isLoggedIn() && $this->hasPreviewDraftParam()) {
            // プレビュー用の下書き（a=309 が置いたもの）。保存済みの内容を黙って出さない
            $previewObject = $this->loadPreviewDraft(get_strvar('mgr_preview'), $identifier);
            if ($previewObject === false) {
                $this->logEvent(
                    0,
                    2,
                    'Preview failed: draft not found, expired or for another document. id=' . (int)$identifier,
                    'Preview Draft Not Found'
                );
                exit('Can not preview');
            }
            $this->documentIdentifier = $identifier;
            $this->previewObject = $previewObject;
        } elseif (
            !$this->forwardedResponse
            && get_strvar('revision')
            && (int)$identifier === (int)$this->documentIdentifier
        ) {
            if (!$this->isLoggedIn()) {
                $_SESSION['save_uri'] = request_uri();
                header('location:' . MODX_MANAGER_URL);
                exit;
            }

            $this->loadExtension('REVISION');
            if (!$this->previewObject) {
                $previewObject = $this->revision->getDraft($identifier);
                //tvのkeyをtv名に変更
                $tmp = [];
                foreach ($previewObject as $k => $v) {
                    $mt = [];
                    if (preg_match('/^tv([0-9]+)$/', $k, $mt)) {
                        $row = db()->getRow(
                            db()->select(
                                'name, default_text',
                                '[+prefix+]site_tmplvars',
                                where('id', '=', (int)$mt[1])
                            )
                        );
                        $k = $row['name'];
                        // 空の値は既定値で出す（採用したあとと同じ内容をプレビューで確かめられるように）
                        $v = $this->revision->tmplvarDisplayValue($v, $row['default_text']);
                    }
                    $tmp[$k] = $v;
                }
                $previewObject = $tmp;
                $this->previewObject = $previewObject;
            } else {
                $previewObject = $this->previewObject;
            }
            $this->config['cache_type'] = 0;
            $GLOBALS['cache_type'] = 0;
        } else {
            $previewObject = false;
        }

        // get document (add so)
        // 絞り込みを受けない管理者は条件なし。管理画面側の判定は ManagerAPI に置く（#1338）
        $access = '';
        if ($this->isFrontend()) {
            if (!$this->managerBypassesDocumentGroups()) {
                $_ = ['sc.privateweb=0'];
                $docgrp = $this->getUserDocGroups();
                if ($docgrp) {
                    $_[] = where_in('dg.`document_group`', $docgrp);
                }
                $access = implode(' OR ', $_);
            }
        } else {
            $access = manager()->documentAccessCondition('sc');
        }

        $conditions = [where('`sc`.`id`', '=', (int)$identifier)];
        if ($access !== '') {
            $conditions[] = 'AND';
            $conditions[] = '(' . $access . ')';
        }
        $result = db()->select(
            'sc.*',
            [
                '[+prefix+]site_content sc',
                'LEFT JOIN [+prefix+]document_groups dg ON dg.document=sc.id'
            ],
            $conditions,
            '',
            1
        );
        if (!db()->count($result)) {
            if ($this->isBackend() || $mode === 'direct') {
                return false;
            }

            // check if file is not public
            $rs = db()->select(
                'id',
                '[+prefix+]document_groups',
                where('document', '=', (int)$identifier),
                '',
                1
            );
            if (db()->count($rs)) {
                $this->sendUnauthorizedPage();
            } else {
                $this->sendErrorPage();
            }
        }

        # this is now the document :) #
        $documentObject = db()->getRow($result);
        if ($previewObject) {
            $snapObject = $documentObject;
        }
        if ($mode === 'prepareResponse') {
            $this->documentObject = &$documentObject;
        }
        $this->invokeEvent('OnLoadDocumentObject');
        $docid = $documentObject['id'];

        // load TVs and merge with document - Orig by Apodigm - Docvars
        $field = [];
        $field['tvid'] = 'tv.id';
        $field['tv.name'] = 'tv.name';
        $field['value'] = "IF(tvc.value!='',tvc.value,tv.default_text)";
        $field['tv.display'] = 'tv.display';
        $field['tv.display_params'] = 'tv.display_params';
        $field['tv.type'] = 'tv.type';
        $field['tv.caption'] = 'tv.caption';
        $from = [];
        $from[] = '[+prefix+]site_tmplvars tv';
        $from[] = 'INNER JOIN [+prefix+]site_tmplvar_templates tvtpl ON tvtpl.tmplvarid=tv.id';
        $from[] = sprintf(
            'LEFT JOIN [+prefix+]site_tmplvar_contentvalues tvc ON tvc.tmplvarid=tv.id AND tvc.contentid=%d',
            (int)$docid
        );

        if (isset($previewObject['template'])) {
            $tmp = $previewObject['template'];
        } else {
            $tmp = $documentObject['template'];
        }
        $where = sprintf("tvtpl.templateid='%d'", (int)$tmp);

        $rs = db()->select($field, $from, $where);
        $rowCount = db()->count($rs);
        if ($rowCount > 0) {
            while ($row = db()->getRow($rs)) {
                $name = $row['name'];
                if (isset($documentObject[$name])) {
                    continue;
                }
                $tmplvars[$name][] = $row['tvid'];
                $tmplvars[$name][] = $row['name'];
                $tmplvars[$name][] = $row['value'];
                $tmplvars[$name][] = $row['display'];
                $tmplvars[$name][] = $row['display_params'];
                $tmplvars[$name][] = $row['type'];
                $tmplvars[$name][] = $row['caption'];
                $tmplvars[$name]['tvid'] = $row['tvid'];
                $tmplvars[$name]['name'] = $row['name'];
                $tmplvars[$name]['value'] = $row['value'];
                $tmplvars[$name]['display'] = $row['display'];
                $tmplvars[$name]['display_params'] = $row['display_params'];
                $tmplvars[$name]['type'] = $row['type'];
                $tmplvars[$name]['caption'] = $row['caption'];
            }
            $documentObject = array_merge($documentObject, $tmplvars);
        }
        if ($previewObject) {
            foreach ($documentObject as $k => $v) {
                if (!isset($previewObject[$k])) {
                    continue;
                }
                if (!is_array($documentObject[$k])) {
                    // Priority is higher changing on OnLoadDocumentObject event.
                    if ($snapObject[$k] != $documentObject[$k]) {
                        continue;
                    }
                    $documentObject[$k] = $previewObject[$k];
                } else {
                    $documentObject[$k]['value'] = $previewObject[$k];
                }
            }
        }
        return $documentObject;
    }

    /***************************************************************************************/
    /* API functions                                                                /
    /***************************************************************************************/

    /**
     * 祖先の ID を、近い順に [子の ID => 親の ID] の形で返す。$height 段まで（既定 10）。
     * getParentID() でたどるので削除済みはたどらず、削除済みの文書を渡すと空になる。キャッシュを使い、表側でも使える。
     * 削除済みも含めて根までたどるなら ManagerAPI::getAncestorIds()。使い分けは assets/docs/method-index.md の「文書の木をたどる」
     */
    public function getParentIds($id = null, $height = 10)
    {
        if ($id === null) {
            $id = $this->documentIdentifier;
        }
        $parents = [];

        while ($id && $height) {
            $parent_id = $this->getParentID($id);
            if (!$parent_id) {
                break;
            }
            $parents[$id] = $parent_id;
            $id = $parent_id;
            $height--;
        }
        return $parents;
    }

    public function hasChildren($docid, $extraWhere = 'and deleted=0')
    {
        static $cache = [];
        if (isset($cache[$docid])) {
            return $cache[$docid];
        }

        $cache[$docid] = db()->getValue(
            db()->select(
                'count(id) as count',
                '[+prefix+]site_content',
                [
                    'parent = ' . (int)$docid,
                    $extraWhere
                ]
            )
        );

        return $cache[$docid];
    }

    /**
     * 同じ親を持つ文書の ID（自分を含む）。削除済みは除く。使い分けは assets/docs/method-index.md の「文書の木をたどる」
     */
    public function getSiblingIds($docid)
    {
        static $cache = [];
        if (isset($cache[$docid])) {
            return $cache[$docid];
        }
        $parent_id = $this->getParentID($docid);
        $rs = db()->select(
            'id',
            '[+prefix+]site_content',
            sprintf("parent='%s' and deleted=0", $parent_id)
        );
        $siblings = [];
        while ($row = db()->getRow($rs)) {
            $siblings[] = $row['id'];
        }
        $cache[$docid] = $siblings;
        return $siblings;
    }

    public function getSiblings($docid)
    {
        return $this->getSiblingIds($docid);
    }

    /**
     * 子孫の ID を、キーが「パス/別名」の配列で返す。$depth 段まで（既定 10、null は 1 段、0 以下は制限なし）。
     * 削除済みは除き、公開・非公開では絞らない。並びは親ごとに menuindex の順で深さ優先。
     * 削除済みも含めて子孫を集めるなら DocAPI::descendants()。直下の子の行（列の値）が要るなら
     * getActiveChildren()・getDocumentChildren()。使い分けは assets/docs/method-index.md の「文書の木をたどる」
     */
    public function getChildIds($id, $depth = 10, $children = [])
    {
        static $cached = [];
        // 文書の id として読めない値（空・数字以外を含む・'05' など）は、これまでどおり子なしとする
        if (!is_int($id) && !(is_string($id) && preg_match('/\A(0|[1-9][0-9]*)\z/', $id))) {
            return [];
        }
        $id = (int) $id;
        // null は、これまでどおり 1 段だけ（0 以下は深さの制限なし）
        $depth = $depth === null ? 1 : (int) $depth;
        // 結果を決めるのは $id と $depth だけ。$children は呼び出し側が先に集めた分で、最後に重ねる
        $cacheKey = "{$id}|{$depth}";
        if (!isset($cached[$cacheKey])) {
            $cached[$cacheKey] = $this->collectChildIds($id, $depth);
        }
        if (!$cached[$cacheKey]) {
            return [];
        }
        if (!$children) {
            return $cached[$cacheKey];
        }
        // キーが重なったときは、こちらで見つけた値を優先する
        return array_replace($children, $cached[$cacheKey]);
    }

    /**
     * $id の下の文書を、キーが「パス/別名」、値が id の配列で返す。
     * 並びは、親ごとに menuindex の順で、深さ優先。$depth が 0 以下なら深さの制限なし
     */
    private function collectChildIds($id, $depth)
    {
        static $hasChildren = null;

        if ($hasChildren === null) {
            $hasChildren = [];
            $rs = db()->select('DISTINCT(parent)', '[+prefix+]site_content', 'deleted=0');
            while ($row = db()->getRow($rs)) {
                $hasChildren[$row['parent']] = true;
            }
        }

        if (!isset($hasChildren[$id])) {
            return [];
        }

        // 下の階層を 1 段ずつまとめて読む（問い合わせは階層の数だけ。読むのは $id の下だけ）。
        // 別名（aliasListing）も、読んだ行と親の path から埋め、文書ごとに問い合わせない
        if (0 < $id) {
            $this->getAliasListing($id);
        }
        $useAliasPath = $this->config('use_alias_path') == '1';
        $byParent = [];
        $level = [$id];
        $remaining = $depth;
        while ($level && ($depth <= 0 || 0 < $remaining--)) {
            $rs = db()->select(
                'id,parent,alias,isfolder',
                '[+prefix+]site_content',
                sprintf('deleted=0 AND parent IN (%s)', implode(',', $level)),
                'parent, menuindex'
            );
            $level = [];
            while ($row = db()->getRow($rs)) {
                $docid = (int) $row['id'];
                $parent = (int) $row['parent'];
                $byParent[$parent][] = $row['id'];
                if (isset($hasChildren[$docid])) {
                    $level[] = $docid;
                }
                if (isset($this->aliasListing[$docid])) {
                    continue;
                }
                $path = '';
                if ($parent && $useAliasPath) {
                    if (!isset($this->aliasListing[$parent])) {
                        continue; // 親の別名が分からないときは getAliasListing() に任せる
                    }
                    $path = $this->aliasPathBelow($this->aliasListing[$parent]);
                }
                $this->aliasListing[$docid] = [
                    'id' => $docid,
                    'alias' => $row['alias'] == '' ? $docid : $row['alias'],
                    'parent' => $parent,
                    'isfolder' => (int) $row['isfolder'],
                    'path' => $path
                ];
            }
        }

        return $this->buildChildIds($byParent, $id, $depth);
    }

    private function buildChildIds(array $byParent, $parent, $depth)
    {
        $children = [];
        $depth--;
        foreach ($byParent[$parent] ?? [] as $docid) {
            $key = trim(
                sprintf(
                    '%s/%s',
                    $this->getAliasListing($docid, 'path'),
                    $this->getAliasListing($docid, 'alias')
                ),
                '/'
            );
            $children[$key] = $docid;
            if ($depth) {
                $children += $this->buildChildIds($byParent, (int) $docid, $depth);
            }
        }
        return $children;
    }

    public function getDocuments(
        $ids = [],
        $published = 1,
        $deleted = 0,
        $fields = '*',
        $extra_where = '',
        $sort = 'menuindex',
        $dir = 'ASC',
        $limit = ''
    ) {
        if (!$ids) {
            return false;
        }

        if (is_string($ids)) {
            $ids = explode(',', $ids);
        }

        foreach ($ids as $i => $id) {
            $ids[$i] = trim($id);
        }

        $where = [];
        if ($this->getUserDocGroups()) {
            $where[] = sprintf('sc.id IN (%s)', implode(',', $ids));
            if ($published !== null) {
                $where[] = sprintf('AND sc.published=%d', $published);
            }
            $where[] = sprintf('AND sc.deleted=%d', $deleted);

            if ($this->isFrontend()) {
                if (!$this->managerBypassesDocumentGroups()) {
                    $where[] = sprintf(
                        'AND (sc.privateweb=0 OR dg.document_group IN (%s))',
                        implode(',', $this->getUserDocGroups())
                    );
                }
            } else {
                $cond = manager()->documentAccessCondition('sc');
                if ($cond !== '') {
                    $where[] = 'AND ' . $cond;
                }
            }
            if ($extra_where) {
                $where[] = sprintf('AND %s', $extra_where);
            }
            $where[] = 'GROUP BY sc.id';

            $result = db()->select(
                'DISTINCT ' . $this->join(',', explode(',', $fields), 'sc.'),
                [
                    '[+prefix+]site_content sc',
                    'LEFT JOIN [+prefix+]document_groups dg on dg.document=sc.id'
                ],
                $where,
                $sort ? sprintf('sc.%s %s', $sort, $dir) : '',
                $limit
            );
        } else {
            $where[] = sprintf('id IN (%s)', implode(',', $ids));
            if ($published !== null) {
                $where[] = sprintf('AND published=%d', $published);
            }
            $where[] = sprintf('AND deleted=%d', $deleted);

            if ($this->isFrontend()) {
                if (!$this->managerBypassesDocumentGroups()) {
                    $where[] = 'AND privateweb=0';
                }
            } else {
                $cond = manager()->documentAccessCondition('');
                if ($cond !== '') {
                    $where[] = 'AND ' . $cond;
                }
            }
            if ($extra_where) {
                $where[] = sprintf('AND %s', $extra_where);
            }
            $where[] = 'GROUP BY id';

            $result = db()->select(
                'DISTINCT ' . $fields,
                '[+prefix+]site_content',
                $where,
                $sort ? sprintf('%s %s', $sort, $dir) : '',
                $limit
            );
        }

        $docs = [];
        while ($row = db()->getRow($result)) {
            $docs[] = $row;
        }
        return $docs;
    }

    public function getDocument($id = 0, $fields = '*', $published = 1, $deleted = 0)
    {
        if (!$id) {
            return false;
        }

        $docs = $this->getDocuments([$id], $published, $deleted, $fields, '', '', '', 1);

        if ($docs != false) {
            return $docs['0'];
        }
        return false;
    }

    public function getField($field = 'content', $docid = '')
    {
        static $doc = [], $cached = [];

        if ($docid === '' && isset($this->documentIdentifier)) {
            $docid = $this->documentIdentifier;
        } elseif (!preg_match('@^[0-9]+$@', $docid)) {
            $docid = $this->getIdFromAlias($docid);
        }

        if (!$docid) {
            return false;
        }

        if (isset($cached[$docid][$field])) {
            return $cached[$docid][$field];
        }

        if (!isset($doc[$docid])) {
            $doc[$docid] = $this->getDocumentObject('id', $docid);
        }

        if (isset($doc[$docid][$field]) && is_array($doc[$docid][$field])) {
            $cached[$docid][$field] = $this->tvProcessor($doc[$docid][$field]);
            return $cached[$docid][$field];
        }
        $cached[$docid][$field] = array_get(
            $doc,
            sprintf(
                '%s.%s',
                $docid,
                $field
            )
        );
        return $cached[$docid][$field];
    }

    public function getPageInfo($docid = 0, $activeOnly = 1, $fields = 'id, pagetitle, description, alias')
    {
        if (!$docid || !preg_match('/^[1-9][0-9]*$/', $docid)) {
            return false;
        }

        // get document groups for current user
        if ($this->isFrontend()) {
            $access = "sc.privateweb='0'";
            $docgrp = $this->getUserDocGroups();
            if ($docgrp) {
                $access .= sprintf(' OR dg.document_group IN (%s)', implode(',', $docgrp));
            }
        } else {
            // 管理画面側の判定は ManagerAPI に置く（#1338）
            $access = manager()->documentAccessCondition('sc');
        }

        $result = db()->select(
            $this->join(
                ',',
                explode(
                    ',',
                    preg_replace("/\s/", '', $fields)
                ),
                'sc.'
            ),
            [
                '[+prefix+]site_content sc',
                'LEFT JOIN [+prefix+]document_groups dg on dg.document=sc.id'
            ],
            sprintf(
                "(sc.id='%s' %s) %s",
                $docid,
                ($activeOnly == 1) ? "AND sc.published=1 AND sc.deleted='0'" : '',
                $access !== '' ? "AND ({$access})" : ''
            ),
            '',
            1
        );
        return db()->getRow($result);
    }

    public function getParent($pid = -1, $activeOnly = 1, $fields = 'id, pagetitle, description, alias, parent')
    {
        if (!$pid) {
            return false;
        }
        if ($pid == -1) {
            if ($this->doc('parent') == 0) {
                return false;
            }
            return $this->getPageInfo(
                $this->doc('parent'),
                $activeOnly,
                $fields
            );
        }

        // 文書が無い・取れないときは、親が無いときと同じく false
        $child = $this->getPageInfo($pid, $activeOnly, 'parent');
        if (!$child || empty($child['parent'])) {
            return false;
        }
        return $this->getPageInfo($child['parent'], $activeOnly, $fields);
    }

    public function doc($key = null, $default = null)
    {
        if (!$this->documentObject) {
            return $default;
        }
        if (strpos($key, '*') === 0 || strpos($key, '.*') !== false) {
            $value = $default;
            array_set($this->documentObject, $key, $value);
            return $value;
        }
        return array_get($this->documentObject, $key, $default);
    }

    public function get_docfield_type($field_name = '')
    {
        $type = [];
        $type['datetime'] = 'published,createdon,editedon,publishedon,deletedon,pub_date,unpub_date';
        $type['title'] = 'pagetitle,longtitle,menutitle';
        $type['content'] = 'content,description,introtext';
        $type['user'] = 'createdby,editedby,publishedby,deletedby';
        $type['permission'] = 'privateweb,privatemgr';
        $type['navi'] = 'alias,menuindex,hidemenu,link_attributes,alias_visible';
        $type['document'] = 'id,parent,isfolder,template,type,contentType,content_dispo';
        $type['status'] = 'richtext,searchable,cacheable,deleted,donthit';

        if (in_array($field_name, explode(',', $type['datetime']), true)) {
            return 'datetime';
        }

        if (in_array($field_name, explode(',', $type['title']), true)) {
            return 'title';
        }

        if (in_array($field_name, explode(',', $type['content']), true)) {
            return 'content';
        }

        if (in_array($field_name, explode(',', $type['user']), true)) {
            return 'user';
        }

        if (in_array($field_name, explode(',', $type['permission']), true)) {
            return 'permission';
        }

        if (in_array($field_name, explode(',', $type['navi']), true)) {
            return 'navi';
        }

        if (in_array($field_name, explode(',', $type['document']), true)) {
            return 'document';
        }

        if (in_array($field_name, explode(',', $type['status']), true)) {
            return 'status';
        }

        return false;
    }

    function getDocumentChildrenTVars(
        $parentid   = 0,
        $tvidnames  = '*',
        $published  = 1,
        $docsort    = 'menuindex',
        $docsortdir = 'ASC',
        $tvfields   = '*',
        $tvsort     = 'rank',
        $tvsortdir  = 'ASC'
    )
    {
        global $modx;

        $docs = $modx->getDocumentChildren(
            $parentid,
            $published,
            0,
            '*',
            '',
            $docsort,
            $docsortdir
        );
        if (!$docs) {
            return false;
        }

        foreach ($docs as $doc) {
            $result[] = $modx->getTemplateVars(
                $tvidnames,
                $tvfields,
                $doc['id'],
                $published
            );
        }
        return $result;
    }

    function getDocumentChildrenTVarOutput(
        $parentid = 0,
        $tvidnames = '*',
        $published = 1,
        $docsort = 'menuindex',
        $docsortdir = 'ASC'
    )
    {
        global $modx;

        $docs = $modx->getDocumentChildren($parentid, $published, 0, '*', '', $docsort, $docsortdir);
        if (!$docs) {
            return false;
        }

        $result = [];
        foreach ($docs as $doc) {
            $tvs = $modx->getTemplateVarOutput($tvidnames, $doc['id'], $published, '', '');
            if ($tvs) {
                $result[$doc['id']] = $tvs;
            } // Use docid as key - netnoise 2006/08/14
        }
        return $result;
    }

    /**
     * 直下の子の行。文書グループの権限で絞る（表側は privateweb、管理画面は documentAccessCondition()）。
     * 公開・非公開でも削除済みでも絞らない。$where を渡すと、その条件だけを使う。
     * 公開中で削除されていない子だけなら getActiveChildren()。使い分けは assets/docs/method-index.md の「文書の木をたどる」
     */
    function getAllChildren(
        $id = 0,
        $sort = 'menuindex',
        $dir = 'ASC',
        $fields = 'id, pagetitle, description, parent, alias, menutitle',
        $where = false
    )
    {
        global $modx;
        static $cache = [];

        // 引数の型と並びをそのまま残すキーにする（ハッシュにすると別の引数が同じキーになりうる）
        $cacheKey = serialize([(string) $id, $sort, $dir, $fields, $where]);
        if (isset($cache[$cacheKey])) {
            return $cache[$cacheKey];
        }

        // modify field names to use sc. table reference
        $fields = $modx->join(',', explode(',', $fields), 'sc.');
        $sort = $modx->join(',', explode(',', $sort), 'sc.');

        // build query
        $from = '[+prefix+]site_content sc LEFT JOIN [+prefix+]document_groups dg on dg.document = sc.id';
        if ($where === false) {
            if ($modx->isFrontend()) {
                // 絞り込みを受けない管理者は条件なし（#1338）
                $access = '';
                if (!$modx->managerBypassesDocumentGroups()) {
                    $access = 'sc.privateweb=0';
                    if ($modx->getUserDocGroups()) {
                        $access .= sprintf(
                            ' OR dg.document_group IN (%s)',
                            implode(',', $modx->getUserDocGroups())
                        );
                    }
                }
            } else {
                $access = manager()->documentAccessCondition('sc');
            }
            $where = sprintf('sc.parent=%d', $id);
            if ($access !== '') {
                $where .= " AND ({$access})";
            }
            $where .= ' GROUP BY sc.id';
        }
        $orderby = "{$sort} {$dir}";
        $result = db()->select("DISTINCT {$fields}", $from, $where, $orderby);
        $resourceArray = [];
        while ($row = db()->getRow($result)) {
            $resourceArray[] = $row;
        }

        $cache[$cacheKey] = $resourceArray;

        return $resourceArray;
    }

    /**
     * 直下の子の行のうち、公開中で削除されていないもの。文書グループの権限で絞る。
     * 公開・削除の状態を引数で選ぶなら getDocumentChildren()。使い分けは assets/docs/method-index.md の「文書の木をたどる」
     */
    function getActiveChildren(
        $id = 0,
        $sort = 'menuindex',
        $dir = 'ASC',
        $fields = 'id, pagetitle, description, parent, alias, menutitle'
    )
    {
        global $modx;
        static $cache = [];

        // 引数の型と並びをそのまま残すキーにする（ハッシュにすると別の引数が同じキーになりうる）
        $cacheKey = serialize([(string) $id, $sort, $dir, $fields]);
        if (isset($cache[$cacheKey])) {
            return $cache[$cacheKey];
        }
        $where = [
            sprintf('sc.parent=%d', $id),
            'AND sc.published=1',
            'AND sc.deleted=0'
        ];
        if ($modx->isFrontend()) {
            if ($modx->getUserDocGroups()) {
                $where[] = sprintf(
                    "AND (sc.privateweb=0 OR dg.document_group IN (%s))",
                    implode(',', $modx->getUserDocGroups())
                );
            } else {
                $where[] = 'AND sc.privateweb=0';
            }
        } else {
            $cond = manager()->documentAccessCondition('sc');
            if ($cond !== '') {
                $where[] = 'AND ' . $cond;
            }
        }
        $where[] = "GROUP BY sc.id";

        $resourceArray = $modx->getAllChildren($id, $sort, $dir, $fields, $where);

        $cache[$cacheKey] = $resourceArray;

        return $resourceArray;
    }

    /**
     * 直下の子の行。公開・削除の状態を $published・$deleted で選び、文書グループの権限で絞る。
     * $customWhere は SQL にそのまま入るので、呼び出し側で値を安全にしてから渡す。使い分けは assets/docs/method-index.md の「文書の木をたどる」
     */
    function getDocumentChildren(
        $parentid = 0,
        $published = 1,
        $deleted = 0,
        $fields = '*',
        $customWhere = '',
        $sort = 'menuindex',
        $dir = 'ASC',
        $limit = ''
    )
    {
        global $modx;

        // modify field names to use sc. table reference
        $fields = $modx->join(',', explode(',', $fields), 'sc.');

        $from = '[+prefix+]site_content sc LEFT JOIN [+prefix+]document_groups dg on dg.document = sc.id';

        if ($modx->isFrontend()) {
            $access = 'sc.privateweb=0';
            if ($docgrp = $modx->getUserDocGroups()) {
                $access .= sprintf(' OR dg.document_group IN (%s)', implode(',', $docgrp));
            }
        } else {
            // 管理画面側の判定は ManagerAPI に置く（#1338）
            $access = manager()->documentAccessCondition('sc');
        }

        $_ = [];
        $_[] = sprintf('sc.parent=%d', $parentid);
        $_[] = sprintf('sc.published=%d', $published);
        $_[] = sprintf('sc.deleted=%d', $deleted);
        if ($customWhere != '') {
            $_[] = $customWhere;
        }
        if ($access != '') {
            $_[] = "({$access})";
        }
        $where = implode(' AND ', $_) . ' GROUP BY sc.id';

        if (strpos($sort, ',') !== false) {
            $orderby = $modx->join(',', explode(',', $sort), 'sc.');
        } else {
            $orderby = "{$sort} {$dir}";
        }

        $result = db()->select("DISTINCT {$fields}", $from, $where, $orderby, $limit);
        $resourceArray = [];
        while ($row = db()->getRow($result)) {
            $resourceArray[] = $row;
        }
        return $resourceArray;
    }

    /**
     * プレビュー用の一時的な下書きの置き場（セッション preview_drafts）の決まり。
     * 書く storePreviewDraft() と読む loadPreviewDraft() はこの 1 組だけを使う。
     */
    private static function previewDraftPolicy()
    {
        return ['max' => 5, 'ttl' => 3600];
    }

    /**
     * 編集中の値を getPreviewObject() と同じ規則で変換し、プレビュー用の下書きとして置く。
     *
     * @param int   $docid 対象の文書 ID
     * @param array $input 編集フォームの値
     * @param string|null $reuseKey 使い回すキー。同じ文書の下書きとして本人のセッションにあれば内容を上書きして同じキーを返し、無い・形が違う・別文書・期限切れなら新しいキーを作る
     * @return string 32 桁の hex のキー
     * @throws RuntimeException 下書きを作れないとき
     */
    public function storePreviewDraft($docid, array $input, $reuseKey = null)
    {
        $policy = self::previewDraftPolicy();
        $drafts = $this->purgePreviewDrafts((array)sessionv('preview_drafts'));

        $data = $this->getPreviewObject($input);
        if (!$data) {
            // 変換に失敗すると空が返る。空の下書きを置くと保存済みのページが黙って出る
            throw new RuntimeException('Failed to build the preview draft');
        }
        if (
            is_string($reuseKey)
            && preg_match('/^[0-9a-f]{32}$/', $reuseKey)
            && isset($drafts[$reuseKey])
            && (int)$drafts[$reuseKey]['docid'] === (int)$docid
        ) {
            $key = $reuseKey;
            // 上書きしたものは新しい扱いにするため、末尾へ移す
            unset($drafts[$key]);
        } else {
            $key = bin2hex(random_bytes(16));
        }
        $drafts[$key] = [
            'docid' => (int)$docid,
            'created' => time(),
            'data' => $data,
        ];
        // 上限を超えたら古いものから消す（連想配列は挿入順を保つ）
        while (count($drafts) > $policy['max']) {
            reset($drafts);
            unset($drafts[key($drafts)]);
        }
        sessionv('*preview_drafts', $drafts);

        return $key;
    }

    /**
     * プレビュー用の下書きを読む。無い・期限切れ・文書が違うときは false。
     *
     * @param string $key   storePreviewDraft() が返したキー
     * @param int    $docid プレビューしようとしている文書の ID
     * @return array|false
     */
    public function loadPreviewDraft($key, $docid)
    {
        if (!is_string($key) || !preg_match('/^[0-9a-f]{32}$/', $key)) {
            return false;
        }
        $all = (array)sessionv('preview_drafts');
        $drafts = $this->purgePreviewDrafts($all);
        if ($drafts !== $all) {
            sessionv('*preview_drafts', $drafts);
        }
        if (!isset($drafts[$key]) || (int)$drafts[$key]['docid'] !== (int)$docid) {
            return false;
        }
        return (array)$drafts[$key]['data'];
    }

    private function purgePreviewDrafts(array $drafts)
    {
        $limit = time() - self::previewDraftPolicy()['ttl'];
        foreach ($drafts as $key => $draft) {
            if (!is_array($draft) || (int)($draft['created'] ?? 0) < $limit) {
                unset($drafts[$key]);
            }
        }
        return $drafts;
    }

    /**
     * 時刻が来た下書きの予約を文書へ反映し、反映した文書の ID を返す
     */
    function updateDraft()
    {
        $now = (int)serverv('REQUEST_TIME', 0);

        require_once MODX_CORE_PATH . 'publish_schedule.class.inc.php';
        $rs = db()->select(
            '*',
            '[+prefix+]site_revision',
            sprintf('%s AND pub_date<=%d', EvoPublishSchedule::draftWhere(), $now)
        );

        if (!db()->count($rs)) {
            return [];
        }

        evo()->loadExtension('REVISION');
        evo()->loadExtension('DocAPI');
        $updated = [];
        while ($row = db()->getRow($rs)) {
            $docid = (int)$row['elmid'];
            $draftid = (int)$row['internalKey'];
            // 先に行を失敗の状態（理由 interrupted）にしてから採用する。切り替えられなければ、ほかの要求が先に取ったので飛ばす。
            // 採用の途中で SQL のエラーなどで止まっても、行は予約でないので次の要求は試さず、理由が残る
            if (!evo()->revision->claimForAdoption($draftid)) {
                continue;
            }
            // 最初の SELECT と取るまでのあいだに下書きが保存し直されていても、取った時点の中身で採用する
            $row = db()->getRow(db()->select('*', '[+prefix+]site_revision', sprintf('internalKey=%d', $draftid)));
            if (!$row) {
                continue;
            }
            $log = ['docid' => $docid, 'draftid' => $draftid];

            // 中身が空の下書きは、今すぐ採用と同じく、文書を更新せずイベントも出さずに行を消す
            $draftValues = evo()->revision->draftFromRow($row);
            if ($draftValues === false) {
                evo()->revision->markAdoptFailed($draftid, 'unreadable');
                evo()->logEvent(0, 3, 'The draft could not be read.', 'Draft update failed', $log + ['reason' => 'unreadable']);
                continue;
            }
            if (!$draftValues) {
                db()->delete('[+prefix+]site_revision', sprintf('internalKey=%d', $draftid));
                continue;
            }
            // ごみ箱に入った文書の予約は採用しない（行が無いときは、次の draftForAdoption() の doc_missing に任せる）
            $deleted = db()->getValue(
                db()->select('deleted', '[+prefix+]site_content', where('id', '=', $docid))
            );
            if ((string)$deleted === '1') {
                evo()->revision->markAdoptFailed($draftid, 'deleted');
                evo()->logEvent(0, 2, 'The document is in the trash.', 'Draft update skipped', $log + ['reason' => 'deleted']);
                continue;
            }
            // 今すぐ採用と同じく、下書きの中身の項目だけを採用する値にする
            [$draft, $reason] = evo()->doc->draftForAdoption($docid, $draftValues);
            if ($reason) {
                if ($reason['code'] === 'doc_missing') {
                    // 文書が外から消されていた。どの画面からも開けない行なので消す
                    db()->delete('[+prefix+]site_revision', sprintf('internalKey=%d', $draftid));
                    evo()->logEvent(0, 2, 'The document of the draft does not exist.', 'Draft update skipped', $log + ['reason' => 'doc_missing']);
                    continue;
                }
                evo()->revision->markAdoptFailed($draftid, $reason['code'], (string)array_get($reason, 'field', ''));
                evo()->logEvent(0, 3, $reason['message'], 'Draft update failed', $log + ['reason' => $reason['code']]);
                continue;
            }
            // 予約の採用には操作する人がいないので、下書きを最後に保存した利用者にする（editedon は採用の時刻になる）
            $draft['editedby'] = (int)$row['editedby'];

            // 公開側で動くので、TV の既定値の @@EVAL は評価しない（既定値と同じ値は、下書きの保存で空にしてある）
            if (evo()->doc->updateFromDraft($draft, $docid, false, false) !== false) {
                db()->delete('[+prefix+]site_revision', sprintf('internalKey=%d', $draftid));
                $updated[] = $docid;
            } else {
                evo()->logEvent(0, 3, 'Update failed.', 'Draft update error', $log + ['reason' => 'interrupted']);
            }
        }

        return $updated;
    }

    function setdocumentMap()
    {
        global $modx;

        $fields = 'id, parent';
        $rs = db()->select($fields, '[+prefix+]site_content', 'deleted=0', 'parent, menuindex');
        $modx->documentMap = [];
        while ($row = db()->getRow($rs)) {
            $modx->documentMap[] = [$row['parent'] => $row['id']];
        }
    }
}
