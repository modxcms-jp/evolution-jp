<?php

trait DocumentParserUrlAliasTrait
{
    public function getAliasListing($id, $key = false)
    {

        if (isset($this->aliasListing[$id])) {
            if ($key) {
                return $this->aliasListing[$id][$key];
            }
            return $this->aliasListing[$id];
        }

        $rs = db()->select(
            'id,alias,isfolder,parent',
            '[+prefix+]site_content',
            where('id', '=', $id)
        );

        if (!db()->count($rs)) {
            return false;
        }

        $row = db()->getRow($rs);
        $pathInfo = [
            'id' => (int)$row['id'],
            'alias' => $row['alias'] == '' ? $row['id'] : $row['alias'],
            'parent' => (int)$row['parent'],
            'isfolder' => (int)$row['isfolder'],
        ];
        $pathInfo['path'] = '';
        if (0 < $pathInfo['parent'] && $this->config('use_alias_path') == '1') {
            $pathInfo['path'] = $this->aliasPathUnderParent($pathInfo['parent']);
        }
        if (!isset($this->tmpCache['aliasListingByParent'][$row['parent']])) {
            $this->setAliasListingByParent($row['parent']);
        }
        $this->aliasListing[$id] = $pathInfo;

        if ($key) {
            return $pathInfo[$key];
        }
        return $pathInfo;
    }

    /**
     * 親の文書の下に置く文書の path（親の path と別名をつないだもの）。
     * 親が DB に無い（親を消した、孤児の文書）ときは、データの不整合なのでシステムログに残し、
     * path を空として扱う（親ごとに 1 リクエスト 1 回だけ記録する）
     */
    private function aliasPathUnderParent($parentId)
    {
        if (isset($this->tmpCache['missingAliasParent'][$parentId])) {
            return '';
        }
        $parent = $this->getAliasListing($parentId);
        if ($parent === false) {
            $this->tmpCache['missingAliasParent'][$parentId] = true;
            $this->logEvent(
                0,
                2,
                '親の文書が見つからない文書があります。親のパスを空として URL を作りました',
                'Parser',
                ['parent' => (int)$parentId]
            );
            return '';
        }
        return $this->aliasPathBelow($parent);
    }

    /**
     * 読み込み済みの親の別名の情報から、その下に置く文書の path を作る
     */
    private function aliasPathBelow(array $parent)
    {
        if (0 < $parent['parent'] && $parent['path'] != '') {
            return $parent['path'] . '/' . $parent['alias'];
        }
        return (string)$parent['alias'];
    }

    private function setAliasListingByParent($parent_id)
    {

        if (isset($this->tmpCache['aliasListingByParent'][$parent_id])) {
            return true;
        }

        $rs = db()->select(
            'id,alias,isfolder,parent',
            '[+prefix+]site_content',
            where('parent', '=', $parent_id)
        );

        if (!db()->count($rs)) {
            return false;
        }

        while ($row = db()->getRow($rs)) {
            $this->addAliasListing($row);
        }
        $this->tmpCache['aliasListingByParent'][$parent_id] = true;
        return true;
    }

    /**
     * 読んだ文書の行（id・alias・isfolder・parent）を別名の一覧に入れる。
     * makeUrl() の前に呼ぶと、同じ親の文書すべてを読まずに済む
     */
    public function addAliasListing(array $row): void
    {
        $docid = (int)$row['id'];
        if (isset($this->aliasListing[$docid])) {
            return;
        }

        if ((int)$row['parent'] && $this->config('use_alias_path')) {
            $path = $this->aliasPathUnderParent((int)$row['parent']);
        } else {
            $path = '';
        }

        $this->aliasListing[$docid] = [
            'id' => $docid,
            'alias' => $row['alias'] == '' ? $docid : $row['alias'],
            'parent' => (int)$row['parent'],
            'isfolder' => (int)$row['isfolder'],
            'path' => $path
        ];
    }

    /**
     * 文書の親の ID。根の直下の文書は 0。削除済みの文書は親をたどらない（deleted=0 で読む）。
     * 同じ親の兄弟もまとめて読み、リクエストの中でキャッシュする。
     * 削除済みも含めて祖先をたどるなら ManagerAPI::getAncestorIds()。使い分けは assets/docs/method-index.md の「文書の木をたどる」
     */
    public function getParentID($docid)
    {

        if (!$docid) {
            return 0;
        }

        if (isset($this->parentIds[$docid])) {
            return $this->parentIds[$docid];
        }

        $rs = db()->select(
            'parent',
            '[+prefix+]site_content',
            [
                where('id', '=', $docid),
                'AND deleted=0'
            ]
        );

        if (!$rs) {
            $this->parentIds[$docid] = false;
            return false;
        }

        $parent = db()->getValue($rs);

        $this->parentIds[$docid] = $parent;
        $this->setParentIDByParent($parent);

        return $parent;
    }

    private function setParentIDByParent($parent)
    {
        static $cached = [];
        if (isset($cached[$parent])) {
            return;
        }
        $cached[$parent] = false;

        $rs = db()->select(
            'id',
            '[+prefix+]site_content',
            [
                where('parent', '=', $parent),
                'AND deleted=0'
            ]
        );

        if (!$rs) {
            return;
        }

        while ($row = db()->getRow($rs)) {
            $this->parentIds[$row['id']] = $parent;
        }

        $cached[$parent] = true;

        return;
    }

    /**
     * $docid から親をたどり、$top の直下にある祖先の ID（$top が 0 なら根の直下の文書）。
     * $docid が $top の直下なら $docid 自身を返す。getParentID() でたどるので削除済みはたどらない。20 段で打ち切る。
     * 使い分けは assets/docs/method-index.md の「文書の木をたどる」
     */
    public function getUltimateParentId($docid = null, $top = 0)
    {
        if ($docid === null) {
            $docid = $this->documentIdentifier;
        }

        static $cached = [];
        $cachedKey = $docid . ',' . $top;
        if (isset($cached[$cachedKey])) {
            return $cached[$cachedKey];
        }

        $i = 0;
        while ($docid && $i < 20) {
            if ($top == $this->getParentID($docid)) {
                break;
            }
            $docid = $this->getParentID($docid);
            $i++;
        }

        $cached[$cachedKey] = $docid;
        return $docid;
    }

    private function _getReferenceListing()
    {
        $rs = db()->select(
            'id,content',
            '[+prefix+]site_content',
            "type='reference'"
        );
        if (!db()->count($rs)) {
            $this->referenceListing = [];
            return [];
        }
        $rows = db()->makeArray($rs);
        $referenceListing = [];
        foreach ($rows as $row) {
            $content = trim($row['content']);
            if (
                (strpos($content, '[') !== false || strpos($content, '{') !== false)
                &&
                strpos($content, '[~') === false
            ) {
                $content = $this->parseDocumentSource($content);
            } elseif (strpos($content, '[~') === 0) {
                $content = substr($content, 2, -2);
                if (strpos($content, '[') !== false || strpos($content, '{') !== false) {
                    $content = $this->parseDocumentSource($content);
                }
            }
            $referenceListing[$row['id']] = $content;
        }
        $this->referenceListing = $referenceListing;
        return $referenceListing;
    }

    public function makeUrl($id = '', $alias = '', $args = '', $scheme = 'full', $ignoreReference = false)
    {
        static $cached = [];

        if ($id == 0) {
            $id = $this->config('site_start');
        } elseif ($id == '') {
            // 今の文書。API モードなどで文書が無いときはトップページ
            $id = $this->documentIdentifier ?: $this->config('site_start');
        }

        // 引数の型と並びをそのまま残すキーにする（ハッシュにすると別の引数が同じキーになりうる）
        $cacheKey = serialize([(string) $id, $alias, $args, $scheme, (bool) $ignoreReference]);
        if (isset($cached[$cacheKey])) {
            return $cached[$cacheKey];
        }

        $cached[$cacheKey] = false;

        if (!preg_match('@^[0-9]+$@', $id)) {
            $this->messageQuit(
                sprintf(
                    "'%s' is not numeric and may not be passed to makeUrl()",
                    $id
                )
            );
        }

        if (!isset($this->referenceListing)) {
            $this->_getReferenceListing();
        }

        if (!isset($this->referenceListing[$id]) || $ignoreReference) {
            $orgId = null;
            $type = 'document';
        } else {
            $type = 'reference';
            if (!preg_match('/^[0-9]+$/', $this->referenceListing[$id])) {
                $cached[$cacheKey] = $this->referenceListing[$id];
                return $this->referenceListing[$id];
            }
            $orgId = $id;
            $id = $this->referenceListing[$id];
        }

        if (
            $id == $this->config('site_start')
            &&
            (strpos($scheme, 'f') === 0 || strpos($scheme, 'a') === 0)
        ) {
            $makeurl = '';
        } elseif (!$this->config('friendly_urls')) {
            $makeurl = "index.php?id={$id}";
        } else {
            $alPath = '';
            $al = null;
            if (!$alias) {
                $al = $this->getAliasListing($orgId ? $orgId : $id);
                $alias = $orgId ? $orgId : $id;
                if (!$this->friendlyUrlUsesId()) {
                    if (!$al || !$al['alias']) {
                        return false;
                    }
                    if ($al['path']) {
                        $_ = explode('/', $al['path'] . '/');
                        foreach ($_ as $i => $v) {
                            $_[$i] = urlencode($v);
                        }
                        $alPath = implode('/', $_);
                    } else {
                        $alPath = '';
                    }

                    $alias = urlencode($al['alias']);
                }
            }

            $f_url_suffix = $this->friendlyUrlSuffix($id, $alias, ($al['isfolder'] ?? 0) == 1);
            $makeurl = $alPath . $this->config('friendly_url_prefix') . $alias . $f_url_suffix;
        }

        if (strpos($scheme, 'f') === 0) {
            $url = $this->config('site_url') . $makeurl;
        } elseif (in_array($scheme, ['http', '0'])) {
            $site_url = $this->config('site_url');
            if (strpos($site_url, 'http://') !== 0) {
                $url = 'http' . substr($site_url, strpos($site_url, ':')) . $makeurl;
            } else {
                $url = $site_url . $makeurl;
            }
        } elseif (in_array($scheme, ['https', 'ssl', '1'])) {
            $site_url = $this->config('site_url');
            if (strpos($site_url, 'https://') !== 0) {
                $site_url = 'https' . substr($site_url, strpos($site_url, ':'));
            }
            $url = "{$site_url}{$makeurl}";
        } elseif (strpos($scheme, 'a') === 0) {
            $url = MODX_BASE_URL . $makeurl;
        } else {
            $url = $makeurl;
        }

        if ($args) {
            if (is_array($args)) {
                $args = http_build_query($args);
            }
            $url .= sprintf(
                '%s%s',
                (strpos($url, '?') === false) ? '?' : '&',
                ltrim($args, '?&')
            );
        }

        $params = [
            'id' => $id,
            'alias' => $alias,
            'args' => $args,
            'scheme' => $scheme,
            'url' => &$url,
            'type' => $type,
            'orgId' => $orgId
        ];
        $this->event->vars = $params;
        $rs = $this->invokeEvent('OnMakeUrl', $params);
        $this->event->vars = [];
        if ($rs) {
            $url = end($rs);
        }
        if ($url != $params['url']) {
            $url = $params['url'];
        }

        $cached[$cacheKey] = $url;

        return $url;
    }

    /**
     * フレンドリー URL の文書の部分に、エイリアスでなく文書の ID を使うか（friendly_alias_urls が「いいえ」）。
     * makeUrl() は親のパスを付けずに <ID> の URL を作り、getIdFromUriPath() はそれを ID で引く
     */
    public function friendlyUrlUsesId()
    {
        return $this->config('friendly_urls') && !$this->config('friendly_alias_urls');
    }

    /**
     * フレンドリー URL の別名の後ろに付ける文字（makeUrl() と、投稿画面のエイリアス欄の表示が使う）。
     * suffix_mode が「はい」で別名に「.」があれば付けない。フォルダで make_folders が「はい」なら「/」（サイトの開始ページは除く）。
     * それ以外は friendly_url_suffix
     */
    public function friendlyUrlSuffix($id, $alias, $isFolder)
    {
        if (strpos((string)$alias, '.') !== false && $this->config('suffix_mode')) {
            return '';
        }
        if ($isFolder && $this->config('make_folders') && $id != $this->config('site_start')) {
            return '/';
        }
        return (string)$this->config('friendly_url_suffix');
    }

    public function rewriteUrls($content)
    {
        if (strpos($content, '[~') === false) {
            return $content;
        }

        if (!isset($this->referenceListing)) {
            $this->referenceListing = $this->_getReferenceListing();
        }

        $matches = $this->getTagsFromContent($content, '[~', '~]');
        if (!$matches) {
            return $content;
        }

        $replace = [];
        $links = [];
        // 存在しない URL の 404 の応答は、相対パスだと本文のリンクが次の存在しない URL になるため、設定にかかわらずルート相対にする
        $useAbs = $this->config('link_tag_url') === 'abs' || $this->isNotFoundResponse();
        foreach ($matches[1] as $i => $key) {
            $key_org = $key;
            $key = $this->evalSnippets(
                $this->mergeChunkContent(
                    $this->mergeSettingsContent(
                        $this->mergeDocumentContent(
                            trim($key)
                        )
                    )
                )
            );

            if (strpos($key, '?') === false) {
                $args = '';
            } else {
                [$key, $args] = explode('?', $key, 2);
            }

            if (strpos($key, ':') !== false) {
                [$key, $modifiers] = $this->splitKeyAndFilter($key);
            } else {
                $modifiers = false;
            }

            if ($key === '') {
                $value = '';
            } elseif (preg_match('/^[0-9]+$/', $key)) {
                if (isset($this->referenceListing[$key]) && preg_match('/^[0-9]+$/', $this->referenceListing[$key])) {
                    $docid = $this->referenceListing[$key];
                } else {
                    $docid = $key;
                }
                $links[$i] = [
                    'docid' => $docid,
                    'args' => $args,
                    'modifiers' => $modifiers,
                    'key' => $key,
                    'key_org' => $key_org,
                ];
                if (!$useAbs) {
                    $replace[$i] = $this->makeLinkTagUrl($links[$i], 'rel');
                }
                continue;
            } else {
                $value = $this->getIdFromAlias($key);
                if (!$value) {
                    $value = '';
                }
            }

            if ($modifiers !== false) {
                $value = $this->applyFilter($value, $modifiers, $key);
            }
            $replace[$i] = $value;
        }
        if (!$useAbs || !$links) {
            return str_replace($matches[0], $replace, $content);
        }

        // ルート相対パスのとき、出現位置ごとに必要な形式の URL だけを生成する。同じタグ・同じ形式は 1 回だけ生成して再利用する
        $built = [];
        foreach ($matches[0] as $i => $tag) {
            if (!isset($links[$i])) {
                $content = str_replace($tag, $replace[$i], $content);
                continue;
            }
            $parts = explode($tag, $content);
            $content = array_shift($parts);
            foreach ($parts as $part) {
                $form = $this->isLinkTagAfterPath($content) ? 'rel' : 'abs';
                if (!isset($built[$tag][$form])) {
                    $built[$tag][$form] = $this->makeLinkTagUrl($links[$i], $form);
                }
                $content .= $built[$tag][$form] . $part;
            }
        }
        return $content;
    }

    /**
     * リンクタグ 1 つ分の URL を生成する（$form は makeUrl() の scheme: abs / rel）。修飾子を適用し、生成できないときはログに記録する
     */
    private function makeLinkTagUrl(array $link, $form)
    {
        // makeUrl() はエスケープしない URL を返す。[~ ~] は HTML に出力するため & を &amp; に変換する
        $value = preg_replace('/&(?!amp;)/', '&amp;', (string)$this->makeUrl($link['docid'], '', $link['args'], $form));
        if (!$value) {
            $this->logEvent(
                0,
                '1',
                $this->parseText(
                    [
                        'Can not parse linktag [+linktag+]',
                        '<a href="index.php?a=27&id=[+docid+]">[+request_uri+]</a>',
                        MODX_SITE_URL
                    ],
                    [
                        'linktag' => sprintf('[~%s~]', $link['key_org']),
                        'request_uri' => $this->decoded_request_uri,
                        'docid' => $this->documentIdentifier
                    ]
                ),
                "Missing parse link tag(ResourceID:{$this->documentIdentifier})"
            );
        }
        if ($link['modifiers'] !== false) {
            $value = $this->applyFilter($value, $link['modifiers'], $link['key']);
        }
        return $value;
    }

    /**
     * リンクタグの直前がパスの途中か判定する。直前が「/」、または [(site_url)]・[(base_url)] のタグなら、
     * 相対パスで出力して「/」の重複を防ぐ
     */
    private function isLinkTagAfterPath($before)
    {
        return substr($before, -1) === '/'
            || substr($before, -12) === '[(site_url)]'
            || substr($before, -12) === '[(base_url)]';
    }

    /**
     * Format alias to be URL-safe. Strip invalid characters.
     *
     * @param string Alias to be formatted
     * @return string Safe alias
     */
    public function stripAlias($alias, $browserID = '')
    {
        // let add-ons overwrite the default behavior
        $params = ['alias' => &$alias, 'browserID' => $browserID];
        $this->event->vars = $params;
        $_ = $alias;
        $results = $this->invokeEvent('OnStripAlias', $params);
        $this->event->vars = [];
        if ($alias !== $_) {
            $this->event->output($alias);
        }

        //if multiple plugins are registered, only the last one is used
        if ($results) {
            return end($results);
        }

        return strip_tags($alias);
    }

    public function getIdFromAlias($aliasPath = '')
    {
        static $cache = [];

        $aliasPath = trim($aliasPath, '/');

        if (isset($cache[$aliasPath])) {
            return $cache[$aliasPath];
        }

        $cache[$aliasPath] = false;

        if (empty($aliasPath)) {
            return $this->config('site_start');
        }

        if ($this->config('use_alias_path')) {
            if (strpos($aliasPath, '/') !== false) {
                $_a = explode('/', $aliasPath);
            } else {
                $_a = [$aliasPath];
            }

            $parent = 0;
            foreach ($_a as $alias) {
                $rs = db()->select(
                    'id',
                    '[+prefix+]site_content',
                    sprintf(
                        "deleted=0 AND parent='%s' AND alias=BINARY '%s'",
                        $parent,
                        db()->escape($alias)
                    )
                );
                if (!db()->count($rs)) {
                    if (!alias_as_docid($alias)) {
                        return false;
                    }
                    $rs = db()->select(
                        'id',
                        '[+prefix+]site_content',
                        sprintf(
                            "deleted=0 AND parent='%s' AND id=%d",
                            $parent,
                            alias_as_docid($alias)
                        )
                    );
                }
                $row = db()->getRow($rs);
                if (!$row) {
                    return false;
                }
                $parent = $row['id'];
            }
            $cache[$aliasPath] = $parent;
            return $parent;
        }

        $rs = db()->select(
            'id',
            '[+prefix+]site_content',
            [
                where('alias', '=', db()->escape($aliasPath)),
                'AND deleted=0'
            ],
            'parent, menuindex'
        );
        $row = db()->getRow($rs);
        if ($row) {
            $docId = $row['id'];
        } elseif (alias_as_docid($aliasPath)) {
            $docId = $this->undeletedDocumentId(alias_as_docid($aliasPath));
        } else {
            return false;
        }
        if (!$docId) {
            return false;
        }

        $cache[$aliasPath] = $docId;
        return $docId;
    }

    private function undeletedDocumentId($id)
    {
        $rs = db()->select(
            'id',
            '[+prefix+]site_content',
            [
                where('id', '=', (int) $id),
                'AND deleted=0'
            ]
        );
        $row = db()->getRow($rs);
        if (!$row) {
            return false;
        }

        return $row['id'];
    }

    public function getIdFromUrl($url = '')
    {
        $url = trim($url);
        if (strpos($url, '/') === 0) {
            $url = preg_replace('@^' . preg_quote(MODX_BASE_URL, '@') . '@', '', $url);
        }
        if (substr($url, 0, 4) === 'http') {
            $url = preg_replace('@^' . preg_quote(MODX_SITE_URL, '@') . '@', '', $url);
        }
        return $this->getIdFromUriPath($this->_treatAliasPath($url));
    }

    /**
     * URL のパス（接頭辞・接尾辞を外したもの）の文書の ID。
     * makeUrl() が作る <ID> の URL は親のパスもエイリアスも持たないので、friendlyUrlUsesId() のときは先に ID で引き、
     * 無ければエイリアスのパスとして探す（getIdFromAlias()）
     */
    private function getIdFromUriPath($path)
    {
        $docId = alias_as_docid(trim($path, '/'));
        if ($docId && $this->friendlyUrlUsesId()) {
            $found = $this->undeletedDocumentId($docId);
            if ($found) {
                return $found;
            }
        }

        return $this->getIdFromAlias($path);
    }

    function setAliasListing()
    {
        global $modx;

        $aliasListingCachePath = MODX_CACHE_PATH . 'aliasListing.siteCache.idx.php';
        if (!$modx->aliasListing && is_file($aliasListingCachePath)) {
            $aliases = include $aliasListingCachePath;
            if ($aliases) {
                $modx->aliasListing = $aliases;
            }
        }

        $documentMapCachePath = MODX_CACHE_PATH . 'documentMap.siteCache.idx.php';
        if (!$modx->documentMap && is_file($documentMapCachePath)) {
            $documentMap = include MODX_CACHE_PATH . 'documentMap.siteCache.idx.php';
            if ($documentMap) {
                $modx->documentMap = $documentMap;
            }
        }
        return false;
    }
}
