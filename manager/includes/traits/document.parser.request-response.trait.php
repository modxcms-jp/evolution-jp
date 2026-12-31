<?php

trait DocumentParserRequestResponseTrait
{
    /**
     * プレビューのリクエストか。管理画面にログイン中で、GET の mgr_preview（管理画面からのプレビュー）があるとき。
     * ログインしていなければ通常どおりに扱う（保存済みの下書きのプレビューだけは、getDocumentObject() がログイン画面へ送る）。
     * プレビューの内容はページキャッシュに混ぜない（読まない・書かない）ので、cache_type=0 にする判断に使う。
     */
    private function isPreviewRequest()
    {
        return $this->hasPreviewParam() && $this->isLoggedIn();
    }

    /**
     * GET の mgr_preview（管理画面からのプレビュー）があるか。
     * 値は、編集中の内容なら下書きのキー（32 桁の hex）、保存済みの内容なら 1、保存済みの下書き（EvoDraftStore）なら draft。
     */
    private function hasPreviewParam()
    {
        return get_strvar('mgr_preview') !== '';
    }

    /**
     * mgr_preview が下書きのキーを指しているか（値が 1 と draft 以外）。1 は保存済みの内容のプレビューで、下書きは使わない。
     */
    private function hasPreviewDraftParam()
    {
        return $this->hasPreviewParam() && get_strvar('mgr_preview') !== '1' && !$this->isSavedDraftPreview();
    }

    /**
     * 保存済みの下書きのプレビュー（予定の一覧の「プレビュー」）か。
     */
    private function isSavedDraftPreview()
    {
        return get_strvar('mgr_preview') === 'draft';
    }

    public function executeParser()
    {
        ob_start();
        EvoLogger::pushEvent('parser.execute.start');

        $this->http_status_code = '200';

        if (serverv('REQUEST_METHOD') === 'POST' || $this->isPreviewRequest()) {
            $GLOBALS['cache_type'] = 0;
        }

        // get the settings
        $this->loadSettingsIfEmpty();

        $this->setBaseTime();
        $this->sanitizeVars();
        $this->useDocCacheForQuery();
        $this->uaType = $this->setUaType();
        $this->qs_hash = $this->genQsHash();

        if ($this->checkSiteStatus() === false) {
            $this->sendUnavailablePage();
        }

        $this->updatePublishStatus();
        // 予約の公開・公開終了でキャッシュを消すと、DB で変わっていた cache_type を取り込むので、切り替えをもう一度当てる
        $this->useDocCacheForQuery();

        $uri = $this->treatRequestUri(request_uri());
        $this->decoded_request_uri = urldecode($uri);
        $this->pageCacheUrl = $this->normalizePageCacheUrl($uri);

        if (serverv('REQUEST_METHOD') === 'POST' || $this->isPreviewRequest()) {
            $this->config['cache_type'] = 0;
            $GLOBALS['cache_type'] = 0;
        }

        $rs = $this->get_static_pages($this->decoded_request_uri);
        if ($rs === 'complete') {
            exit;
        }

        if (!$this->documentIdentifier) {
            $this->urlDocumentId = $this->getDocumentIdentifier(
                $this->decoded_request_uri
            );
            $this->documentIdentifier = $this->urlDocumentId;
        }

        if (!$this->documentIdentifier) {
            $this->sendErrorPage();
        }

        // invoke OnWebPageInit event
        $this->invokeEvent('OnWebPageInit');

        return $this->prepareResponse();
    }

    // キャッシュの方式 2 では、クエリ付きの GET・HEAD を方式 1 で扱う（値ごとにファイルが増えないように。読みも書きもこの値に従う）。
    // ほかのメソッドは方式 2 のままにして、postProcess() の「方式 2 は GET の応答だけを保存する」を効かせる
    private function useDocCacheForQuery()
    {
        if (
            $this->config('cache_type') == 2
            && strpos(request_uri(), '?') !== false
            && in_array(serverv('REQUEST_METHOD', 'GET'), ['GET', 'HEAD'], true)
        ) {
            $this->config['cache_type'] = 1;
            $GLOBALS['cache_type'] = 1;
        }
    }

    private function treatRequestUri($uri)
    {
        if (strpos($uri, '?') === false) {
            return $uri;
        }
        $qs = $this->removeTrackingParameters(getv());
        ksort($qs);
        return strstr($uri, '?', true) . '?' . http_build_query($qs);
    }

    // ページのキャッシュのキーにする URL。デコードした URL は使わない（?q=a%26b=1 と ?q=a&b=1 が同じ文字列になるため）
    private function normalizePageCacheUrl($uri)
    {
        return preg_replace_callback('@[^\x21-\x7e]@', static function ($m) {
            return rawurlencode($m[0]);
        }, rtrim($uri, '?'));
    }

    private function removeTrackingParameters($params)
    {
        // 削除するパラメータのリスト
        $trackingParameters = [
            'gclid', 'yclid', 'fbclid', 'msclkid',
            'utm_source', 'utm_medium', 'utm_campaign',
            'utm_term', 'utm_content','ldtag_cl','twclid',
            'utm_feeditemid','utm_device','hsa_cam','hsa_grp',
            'hsa_mt','hsa_src','hsa_ad','hsa_acc','hsa_net','hsa_kw','hsa_tgt','hsa_ver',
        ];

        // 特定のトラッキングパラメータを削除
        foreach ($trackingParameters as $param) {
            if (isset($params[$param])) {
                unset($params[$param]);
            }
        }
        return $params;
    }

    private function getDocumentIdentifier($uri)
    {
        if (get_intvar('id')) {
            // これまでどおり文字列で返す（documentIdentifier の型を変えない）
            return (string) get_intvar('id');
        }
        // 桁数が多く int に収まらない正の整数は、これまでどおりその値のまま（存在しない文書として 404 になる）
        $digits = get_strvar('id');
        if (preg_match('@\A[1-9][0-9]*\z@', $digits)) {
            return $digits;
        }

        $parsedUri = parse_url($uri, PHP_URL_PATH);
        if ($parsedUri === MODX_BASE_URL) {
            return $this->config('site_start');
        }

        $urlWithoutQuery = $this->getRequestQ($parsedUri);
        if ($this->config('cache_type')) {
            $row = $this->findPageCache($this->urlPageCacheKey());
            if ($row) {
                return (string) $row['document_id'];
            }
        }

        return $this->getIdFromUriPath($this->_treatAliasPath($urlWithoutQuery)) ?: 0;
    }

    /**
     * URL のパスから friendly_url_prefix と friendly_url_suffix を外し、エイリアス（か ID）のパスにする。
     * makeUrl() は <親のパス>/<接頭辞><エイリアス><接尾辞か /> の形に組み立てるので、接頭辞は最後の部分だけに付く
     */
    private function _treatAliasPath($q)
    {
        $prefix = (string)$this->config('friendly_url_prefix');
        $suffix = (string)$this->config('friendly_url_suffix');
        if ($suffix !== '') {
            $q = preg_replace('@' . preg_quote($suffix, '@') . '\z@', '', $q);
        }
        $path = trim($q, '/');
        if ($prefix !== '') {
            $path = preg_replace('@(\A|/)' . preg_quote($prefix, '@') . '(?=[^/]+\z)@', '$1', $path);
        }

        return $path;
    }

    private function getRequestQ($uri)
    {
        if (strpos($uri, '?') !== false) {
            $uri = strstr($uri, '?', true);
        }

        if ($uri === MODX_BASE_URL . 'index.php') {
            return '/';
        }

        return '/' . substr($uri, strlen(MODX_BASE_URL));
    }

    private function sanitizeVars()
    {
        if (strpos(urldecode(serverv('QUERY_STRING', '')), chr(0)) !== false) {
            exit();
        }

        if (!$this->config('sanitize_gpc')) {
            return;
        }
        foreach (['PHP_SELF', 'HTTP_USER_AGENT', 'HTTP_REFERER', 'QUERY_STRING'] as $key) {
            if (isset($_SERVER[$key])) {
                $_SERVER[$key] = $this->hsc(self::breakTagDelimiters($_SERVER[$key]));
            } else {
                $_SERVER[$key] = null;
            }
        }
        $this->sanitize_gpc($_GET); // security-lint: ignore 起動時の無害化（参照で書き換える）
        if ($this->isBackend()) {
            if (session_id() === '' || $this->session('mgrPermissions.save_document') != 1) {
                $this->sanitize_gpc($_POST); // security-lint: ignore 起動時の無害化（参照で書き換える）
            }
        }
        $this->sanitize_gpc($_COOKIE); // security-lint: ignore 起動時の無害化（参照で書き換える）
        $this->sanitize_gpc($_REQUEST); // security-lint: ignore 起動時の無害化（参照で書き換える）
        $this->requestSanitized = true;
    }

    private function setUaType()
    {
        if (!$this->config('individual_cache') || $this->config('cache_type') == 2) {
            return 'pages';
        }
        return device();
    }

    private function genQsHash()
    {
        $qs = $this->removeTrackingParameters(getv());
        if (isset($qs['id'])) {
            unset($qs['id']);
        }
        $qs_query = '';
        if (0 < count($qs)) {
            ksort($qs);
            $qs_query = http_build_query($qs);
            $qs_hash = '_' . hash('crc32b', $qs_query);
        } else {
            $qs_hash = '';
        }
        $userID = $this->getLoginUserID('web');
        $this->qs_source = ($qs_query === '' && !$userID) ? '' : "{$qs_query}^{$userID}";
        if ($userID) {
            return hash('crc32b', sprintf('%s^%s^', $qs_hash, $userID));
        }

        return $qs_hash;
    }

    public function prepareResponse()
    {
        // we now know the method and identifier, let's check the cache
        $this->documentContent = $this->getCache($this->documentIdentifier);
        $cacheChecked = ($this->documentContent != '');
        if ($cacheChecked) {
            $params = ['useCache' => true];
            $this->invokeEvent('OnLoadWebPageCache', $params); // invoke OnLoadWebPageCache  event
            if ($params['useCache'] != true) {  //no use cache
                $this->config['cache_type'] = 0;
                $GLOBALS['cache_type'] = 0;
                $this->documentContent = '';
                EvoLogger::pushEvent('cache.disabled', ['id' => $this->documentIdentifier]);
            } else {
                EvoLogger::pushEvent('cache.hit', ['id' => $this->documentIdentifier]);
            }
        }

        if ($this->documentContent == '') {
            if (!$cacheChecked) {
                if ($this->config('cache_type')) {
                    EvoLogger::pushEvent('cache.miss', ['id' => $this->documentIdentifier]);
                } else {
                    EvoLogger::pushEvent('cache.disabled', ['id' => $this->documentIdentifier]);
                }
            }
            // get document object
            if ($this->documentObject) {
                $_ = $this->documentObject;
            }
            $this->documentObject = $this->getDocumentObject(
                'id',
                $this->documentIdentifier,
                'prepareResponse'
            );
            if (isset($_)) {
                $this->documentObject = array_merge((array)$_, $this->documentObject);
            }

            // キャッシュ有効を外したページは、304 で手元の内容を使われないよう、早い返しが付けたヘッダーを外す
            // （スニペットと OnLoadWebDocument 以降のプラグインが付けるヘッダーを消さないよう、それらが動く前に外す）
            if ($this->config('conditional_get') && $this->doc('cacheable') != 1) {
                header_remove('ETag');
                header_remove('Last-Modified');
            }

            // validation routines
            if ($this->checkSiteStatus() === false) {
                if (!$this->config('site_unavailable_page')) {
                    header("Content-Type: text/html; charset={$this->config('modx_charset')}");
                    $tpl = '<!DOCTYPE html><head><title>[+site_unavailable_message+]</title><body>[+site_unavailable_message+]';
                    $content = $this->parseText($tpl, $this->config);
                    header('Content-Length: ' . strlen($content));
                    exit($content);
                }
            }

            if ($this->http_status_code == '200') {
                if ($this->doc('published') == 0) {
                    if (!$this->hasPermission('view_unpublished')) {
                        $this->sendErrorPage();
                    }
                    if (!$this->checkPermissions($this->documentIdentifier)) {
                        $this->sendErrorPage();
                    }
                } elseif ($this->doc('deleted') == 1) {
                    $this->sendErrorPage();
                }
            }
            // check whether it's a reference
            if ($this->doc('type') === 'reference') {
                $url = $this->doc('content');
                if (preg_match('@^[0-9]+$@', $url)) {
                    $url = $this->makeUrl($url);
                }
                $url = trim($this->parseDocumentSource($url));
                $this->sendRedirect($url, 0, '', 'HTTP/1.0 301 Moved Permanently');
                return;
            }
            // check if we should not hit this document
            if ($this->doc('donthit') == 1) {
                $this->config['track_visitors'] = 0;
            }

            if (is_file(MODX_BASE_PATH . 'assets/templates/autoload.php')) {
                $modx = &$this;
                include_once(MODX_BASE_PATH . 'assets/templates/autoload.php');
            }

            // get the template and start parsing!
            $this->documentContent = $this->_getTemplateCode($this->documentObject);

            // invoke OnLoadWebDocument event
            $this->invokeEvent('OnLoadWebDocument');

            // Parse document source
            $this->documentContent = $this->parseDocumentSource($this->documentContent);
            // キャッシュから返すときにトップページの URL を作らずに済むよう、保存する前に直す。
            // [!…!] のあるページは、展開したあとに outputContent() で直す
            if (strpos($this->documentContent, '[!') === false) {
                $this->documentContent = $this->normalizeSiteStartUrl($this->documentContent);
            }
            $this->pageBuildMs = (int) round((microtime(true) - serverv('REQUEST_TIME_FLOAT')) * 1000);
        }
        // tell PHP to call postProcess when it shuts down
        // （private のメソッドは、PHP 7.4 では配列の callable だと終了時にクラスの外から呼ばれて __call に落ちるので、クロージャで呼ぶ）
        register_shutdown_function(function () {
            $this->postProcess();
        });
        return $this->outputContent();
    }

    private function _getTemplateCode($documentObject)
    {
        if (!$documentObject['template']) {
            return '[*content*]';
        } // use blank template

        $rs = db()->select('id,parent,content', '[+prefix+]site_templates');
        $_ = [];
        while ($row = db()->getRow($rs)) {
            $_[$row['id']] = $row;
        }

        $parentIds = [];
        $template_id = $documentObject['template'];
        $i = 0;
        while ($i < 10) {
            $parentIds[] = $template_id;
            $template_id = $_[$template_id]['parent'];
            $i++;
            if (!$template_id) {
                break;
            }
        }
        $parentIds = array_reverse($parentIds);
        $parents = [];
        foreach ($parentIds as $template_id) {
            $content = $_[$template_id]['content'];
            if (strpos($content, '@') === 0) {
                $content = $this->atBind($content);
            }
            $parents[] = $content;
        }
        $content = array_shift($parents);
        if (strpos($content, '<@IF:') !== false) {
            $content = $this->mergeConditionalTagsContent($content);
        }
        if (!$parents) {
            return $content;
        }

        while ($child_content = array_shift($parents)) {
            if (strpos($content, '[*content*]') !== false) {
                $content = str_replace('[*content*]', $child_content, $content);
            }
            if (strpos($content, '[*#content*]') !== false) {
                $content = str_replace('[*#content*]', $child_content, $content);
            }
            if (strpos($content, '[*content:') !== false) {
                $matches = $this->getTagsFromContent($content, '[*content:', '*]');
                if ($matches[0]) {
                    $modifiers = $matches[1][0];
                    $child_content = $this->applyFilter($child_content, $modifiers);
                    $content = str_replace($matches[0][0], $child_content, $content);
                }
            }
        }

        return $content;
    }

    private function mergeScripts($content)
    {
        if ($this->documentGenerated != 1) {
            return $content;
        }
        if ($this->doc('cacheable') != 1) {
            return $content;
        }
        if ($this->doc('type') !== 'document') {
            return $content;
        }
        if ($this->doc('published') != 1) {
            return $content;
        }

        if ($this->sjscripts) {
            $this->documentObject['__MODxSJScripts__'] = $this->sjscripts;
        }
        if ($this->jscripts) {
            $this->documentObject['__MODxJScripts__'] = $this->jscripts;
        }
        return $content;
    }

    /**
     * トップページの URL（index.php?id=1 や別名の URL）を MODX_SITE_URL に揃える
     *
     * URL がそこで終わっているか、# や ? が続くときだけ置き換える（index.php?id=101 や about-us の先頭を巻き込まない）
     */
    private function normalizeSiteStartUrl($content)
    {
        $start_url = $this->makeUrl($this->config('site_start'), '', '', 'rel');
        if (!$start_url) {
            return $content;
        }
        $unstrict_url = MODX_SITE_URL . $start_url;
        if (strpos($content, $unstrict_url) === false) {
            return $content;
        }
        return preg_replace(
            '@' . preg_quote($unstrict_url, '@') . '(?=["\'\s<>#?)]|$)@',
            MODX_SITE_URL,
            $content
        );
    }

    private function outputContent($noEvent = false)
    {
        $content = $this->documentContent;
        $content = $this->mergeScripts($content);
        $content = $this->parseNonCachedSnippets($content);
        $content = $this->mergeRegisteredClientStartupScripts($content);
        $content = $this->mergeRegisteredClientScripts($content);
        $content = $this->finishTags($content);

        if ($this->dumpSQLCode) {
            $content = preg_replace(
                '@(</body>)@i',
                implode("\n", $this->dumpSQLCode) . "\n\\1",
                $content
            );
        }

        if ($this->dumpSnippetsCode) {
            $content = preg_replace(
                '@(</body>)@i',
                implode("\n", $this->dumpSnippetsCode) . "\n\\1",
                $content
            );
        }
        if ($content !== $this->documentContent) {
            $content = $this->normalizeSiteStartUrl($content);
        }

        $this->documentOutput = $content;

        // invoke OnLogPageView event
        if ($this->config('track_visitors') == 1) {
            $this->invokeEvent('OnLogPageHit');
        }

        // invoke OnWebPagePrerender event
        if (!$noEvent) {
            $this->invokeEvent('OnWebPagePrerender');
        }

        echo $this->mergeBenchmarkContent($this->documentOutput);

        if ($this->debug) {
            $this->recDebugInfo();
        }

        $ob_get = ob_get_clean();
        if (defined('IN_PARSER_MODE') && constant('IN_PARSER_MODE') == 'true') {
            header(
                sprintf(
                    'Content-Type: %s; charset=%s',
                    array_get($this->documentObject, 'contentType', 'text/html'),
                    $this->config('modx_charset')
                )
            );
            header('Content-Length: ' . strlen($ob_get));
            if ($this->doc('content_dispo') == 1) {
                if ($this->doc('alias')) {
                    $name = $this->doc('alias');
                } else {
                    // strip title of special characters
                    $name = $this->doc('pagetitle');
                    $name = strip_tags($name);
                    $name = preg_replace('/&.+?;/', '', $name); // kill entities
                    $name = preg_replace('/\s+/', '-', $name);
                    $name = preg_replace('|-+|', '-', $name);
                    $name = trim($name, '-');
                }
                header('Content-Disposition: attachment; filename=' . $name);
            }
        }
        return $ob_get;
    }

    // 展開の仕上げ。残ったタグを消し、[~id~] を URL にして、\[\[ などを記号に戻す
    private function finishTags($content)
    {
        $content = $this->cleanUpMODXTags($content);
        $content = $this->rewriteUrls($content);

        if (strpos($content, '\{') !== false || strpos($content, '\[') !== false) {
            $content = $this->RecoveryEscapedTags($content);
        }
        return $content;
    }

    /**
     * executeParser() を通らない公開の入口（API）で、DB の文書を読む前に呼ぶ。
     * 公開側のページと同じく、基準の時刻を決め、リクエストの値を無害化し、時刻の来た予約を反映する。
     * ページのキャッシュは、この要求では読み書きしない
     */
    public function preparePublicRead(): void
    {
        $this->setBaseTime();
        $this->sanitizeVars();
        $this->updatePublishStatus();
        // 予約の反映でキャッシュを消すと、DB で変わっていた cache_type を取り込むので、そのあとで切り替える
        $this->config['cache_type'] = 0;
        $GLOBALS['cache_type'] = 0;
    }

    /**
     * 文書の項目を 1 つ、テンプレートを使わずに、公開側のページと同じ展開で返す
     *
     * @param array $documentObject getDocumentObject() の戻り値
     * @return array [展開した値, キャッシュしてよいか（[!…!] が無い）]
     */
    public function renderDocumentField(array $documentObject, string $field): array
    {
        $identifier = $this->documentIdentifier;
        $original = $this->documentObject;
        $this->documentIdentifier = (string) $documentObject['id'];
        $this->documentObject = $documentObject;
        // 前の文書の展開の控えで、循環と判定しないようにする
        $this->resetExpansions();
        try {
            $content = $this->parseDocumentSource("[*{$field}*]");
            $cacheable = strpos($content, '[!') === false;
            $content = $this->finishTags($this->parseNonCachedSnippets($content));
            return [$this->normalizeSiteStartUrl($content), $cacheable];
        } finally {
            $this->documentIdentifier = $identifier;
            $this->documentObject = $original;
        }
    }

    private function RecoveryEscapedTags($contents)
    {
        $tags = explode(',', '{{,}},[[,]],[!,!],[*,*],[(,)],[+,+],[~,~],[^,^]');
        $rTags = $this->_getEscapedTags($tags);
        $contents = str_replace($rTags, $tags, $contents);
        return $contents;
    }

    private function _getEscapedTags($tags)
    {
        $rTags = [];
        foreach ($tags as $tag) {
            $rTags[] = '\\' . $tag[0] . '\\' . $tag[1];
        }
        return $rTags;
    }

    private function parseNonCachedSnippets($contents)
    {
        if (strpos($contents, '[!') === false) {
            return $contents;
        }
        if ($this->config('cache_type') == 2) {
            $this->config['cache_type'] = 1;
            $GLOBALS['cache_type'] = 1;
        }

        $i = 0;
        while ($i < $this->maxParserPasses) {
            if (strpos($contents, '[!') === false) {
                break;
            }
            $bt = $contents;
            $contents = str_replace(['[!', '!]'], ['[[', ']]'], $contents);
            $contents = $this->parseDocumentSource($contents);
            if ($bt == $contents) {
                break;
            }
            $i++;
        }
        return $contents;
    }

    /**
     * 今の応答をフルページキャッシュ（cache_type=2）に保存してよいか。
     * リクエストの条件は、読む側（index.php の早い返し）と同じ関数で見る。index.php を通らない入口には関数が無く、読む側も無いので保存しない。
     * 書く側だけの条件は、アクセス制御（privateweb）の無いページであることと、GET の応答であること（読む側は HEAD にも返す）
     */
    private function canSaveFullPageCache()
    {
        return function_exists('evo_is_full_page_cache_request')
            && evo_is_full_page_cache_request()
            && serverv('REQUEST_METHOD', 'GET') === 'GET'
            && !$this->doc('privateweb');
    }

    private function postProcess()
    {
        EvoLogger::pushEvent('parser.post_process.start');
        try {
            // if the current document was generated, cache it!
            if (
                $this->documentGenerated == 1
                && $this->doc('cacheable') == 1
                && $this->doc('type') === 'document'
                && $this->doc('published') == 1
                && in_array((string)$this->config('cache_type'), ['1', '2'], true)
                && ($this->config('cache_type') != 2 || $this->canSaveFullPageCache())
            ) {
                $docid = $this->documentIdentifier;
                $param = ['makeCache' => true];
                // invoke OnBeforeSaveWebPageCache event
                $this->invokeEvent('OnBeforeSaveWebPageCache', $param);

                if ($param['makeCache'] != true) {
                    return;
                }
                if (!in_array((string)$this->config('cache_type'), ['1', '2'], true)) {
                    return;
                }

                // get and store document groups inside document object. Document groups will be used to check security on cache pages
                $dsq = db()->select(
                    'document_group',
                    '[+prefix+]document_groups',
                    where('document', '=', $docid)
                );
                $docGroups = db()->getColumn('document_group', $dsq);

                // Attach Document Groups and Scripts
                if (is_array($docGroups)) {
                    $this->documentObject['__MODxDocGroups__'] = implode(',', $docGroups);
                }

                if ($this->config('cache_type') == 2 && $this->http_status_code == 200) {
                    $this->saveFullPageCache();
                } else {
                    EvoPageCache::save(
                        $this->pageCacheKey(),
                        $this->pageCacheUrl,
                        (int) $docid,
                        $this->pageBuildMs,
                        $this->documentObject,
                        $this->documentContent
                    );
                }
            } elseif ($this->canSaveDocumentIdOnly()) {
                EvoPageCache::save($this->pageCacheKey(), $this->pageCacheUrl, (int) $this->documentIdentifier);
            }
            // Useful for example to external page counters/stats packages
            $this->invokeEvent('OnWebPageComplete');
            // end post processing
        } catch (Throwable $exception) {
            $this->logPostProcessThrowable($exception);
            throw $exception;
        }
    }

    // フルページキャッシュ（cache_type=2）のファイルを書く。index.php の早い返しが、先頭の行を今の URL と照合してから返す
    private function saveFullPageCache(): void
    {
        $path = MODX_CACHE_PATH . $this->uaType;
        if (!$this->ensureDir($path)) {
            $this->logEvent(0, 3, 'Failed to create cache directory', 'Page cache', ['path' => $path]);
            return;
        }
        $content = self::PAGE_CACHE_GUARD . request_uri() . "\n" . serialize($this->doc('contentType'))
            . "<!--__MODxCacheSpliter__-->{$this->documentOutput}";
        $cacheFile = $path . '/' . hash('crc32b', request_uri()) . '.pageCache.php';
        if (!$this->saveToFile($cacheFile, $content)) {
            $this->logEvent(0, 3, 'Failed to save page cache', 'Page cache', ['path' => $cacheFile]);
        }
    }

    // キャッシュしないページで、次から URL の別名をたどらずに済むよう、ID だけの行を書くか。
    // クエリ付きの URL では書かない（検索のように値が変わり続ける URL で、行ばかり増えるため）
    private function canSaveDocumentIdOnly(): bool
    {
        return $this->config('cache_type')
            && $this->http_status_code == 200
            && $this->urlDocumentId
            && (string) $this->documentIdentifier === (string) $this->urlDocumentId
            && strpos($this->pageCacheUrl, '?') === false
            && $this->findPageCache($this->urlPageCacheKey()) === null;
    }

    private function logPostProcessThrowable(Throwable $exception): void
    {
        try {
            $trace = $exception->getTrace();
            // Normalize trace to exclude args for security (args may contain sensitive data)
            $normalizedTrace = function_exists('frontend_system_log_trace')
                ? frontend_system_log_trace($trace)
                : $this->normalizeTraceFrames($trace);

            $logger = new EvoLogger();
            $logger->critical($exception->getMessage(), [
                'source' => 'postProcess execution',
                'exception' => [
                    'class' => get_class($exception),
                    'message' => $exception->getMessage(),
                    'file' => $exception->getFile(),
                    'line' => $exception->getLine(),
                    'trace' => $normalizedTrace,
                ],
                'memory_limit' => ini_get('memory_limit'),
                'memory_usage' => memory_get_usage(),
                'memory_peak_usage' => memory_get_peak_usage(),
                'cache_status' => function_exists('frontend_collect_cache_status')
                    ? frontend_collect_cache_status()
                    : 'unknown',
            ]);
        } catch (Throwable $loggingException) {
            error_log('Failed to write postProcess throwable to system log: ' . $loggingException->getMessage());
        }
    }

    private function normalizeTraceFrames(array $trace): array
    {
        $frames = [];
        foreach ($trace as $frame) {
            $frames[] = [
                'file' => $frame['file'] ?? '',
                'line' => (int)($frame['line'] ?? 0),
                'function' => $frame['function'] ?? '',
                'class' => $frame['class'] ?? '',
            ];
        }
        return $frames;
    }

    public function sanitize_gpc(&$target, $count = 0)
    {
        if (!$target) {
            return [];
        }
        $flattened = $this->flattenToString($target);
        // 崩す対象（タグの記号・<script・&#数字;）に使う文字を 1 つも含まない値は、何もせずに返す。
        // タグの記号はどれも [ ] { } のどれかを含むので、{{ }} や閉じる側だけの値も素通しさせない
        if (strpbrk($flattened, '[]{}<#') === false) {
            return '';
        }

        array_walk_recursive($target, static function (&$value) {
            $value = self::breakTagDelimiters($value);
            $value = str_ireplace('<script', 'sanitized_by_modx<s cript', $value);
            $value = preg_replace('/&#(\d+);/', 'sanitized_by_modx& #$1', $value);
        });
        return $target;
    }

    private function flattenToString($value)
    {
        if (!is_array($value)) {
            return (string) $value;
        }

        $result = '';
        array_walk_recursive($value, static function ($item) use (&$result) {
            $result .= (string) $item;
        });

        return $result;
    }

    private function get_static_pages($filepath)
    {
        if (strpos($filepath, '?') !== false) {
            $filepath = strstr($filepath, '?', true);
        }
        $filepath = substr($filepath, strlen(MODX_BASE_URL));
        if (substr($filepath, -1) === '/' || $filepath === '') {
            $filepath .= 'index.html';
        }
        $filepath = sprintf("%stemp/public_html/%s", MODX_BASE_PATH, $filepath);
        if (is_file($filepath) === false) {
            return false;
        }

        $ext = strtolower(substr($filepath, strrpos($filepath, '.')));
        $get_mime_type = function ($ext) use ($filepath) {
            if (in_array($ext, ['.html', '.htm'])) {
                return 'text/html';
            }
            if (in_array($ext, ['.xml', '.rdf'])) {
                return 'text/xml';
            }
            if ($ext === '.css') {
                return 'text/css';
            }
            if ($ext === '.js') {
                return 'text/javascript';
            }
            if ($ext === '.txt') {
                return 'text/plain';
            }
            if (in_array($ext, ['.jpg', '.jpeg', '.png', '.gif'])) {
                return $this->getMimeType($filepath);
            }
            if ($ext === '.ico') {
                return 'image/x-icon';
            }

            return 'text/html';
        };

        $content = file_get_contents($filepath);
        if ($content) {
            EvoLogger::pushEvent('cache.static.hit');
            $this->documentOutput = $this->parseDocumentSource($content);
            $this->invokeEvent('OnWebPagePrerender');
            header("Content-type: " . $get_mime_type($ext));
            header('Content-Length: ' . strlen($this->documentOutput));
            echo $this->documentOutput;
            $this->invokeEvent('OnWebPageComplete');
            return 'complete';
        }

        return false;
    }

    // check if site is offline
    private function checkSiteStatus()
    {
        // site online
        if ($this->config('site_status')) {
            return true;
        }

        // ベアラトークンを確認
        if ($this->verifyBearerToken()) {
            return true;
        }
        // site offline but launched via the manager
        if ($this->isLoggedin()) {
            return true;
        }

        // site is offline
        return false;
    }

    public function mergeRegisteredClientScripts($content)
    {
        if (!$this->jscripts) {
            return $content;
        }
        return str_ireplace(
            '</body>',
            implode("\n", $this->jscripts) . "\n</body>",
            $content
        );
    }

    public function mergeRegisteredClientStartupScripts($content)
    {
        if (!$this->sjscripts) {
            return $content;
        }
        return str_ireplace(
            '</head>',
            implode("\n", $this->sjscripts) . "\n</head>",
            $content
        );
    }

    public function getRegisteredClientScripts()
    {
        return implode("\n", $this->jscripts);
    }

    public function getRegisteredClientStartupScripts()
    {
        return implode("\n", $this->sjscripts);
    }

    public function gotoSetup()
    {
        if (strpos(serverv('SCRIPT_NAME', ''), 'install/index.php') !== false) {
            return false;
        }

        if (strpos(serverv('SCRIPT_NAME', ''), 'install/connection.') !== false) {
            return false;
        }

        // CLI ではリダイレクトが効かないので、インストールの手順を案内して止める
        if (PHP_SAPI === 'cli') {
            exit_with_error('This site is not installed. Run php evo.php install (see php evo.php install --help).');
        }

        if (is_file(MODX_BASE_PATH . 'install/index.php')) {
            header(
                sprintf('Location: %sinstall/index.php?action=mode', MODX_SITE_URL)
            );
            exit();
        }

        exit('Not installed.');
    }

    public function reload()
    {
        $url = $this->makeUrl($this->docid);
        $this->sendRedirect($url);
        exit;
    }

    public function output($string = null)
    {
        if ($string !== null) {
            $this->documentOutput = $string;
        }
        return $this->documentOutput;
    }

    function sendRedirect($url = '', $count_attempts = 0, $type = 'REDIRECT_HEADER', $responseCode = '')
    {
        global $modx;

        if ($modx->debug) {
            register_shutdown_function([& $modx, 'recDebugInfo']);
        }

        if (empty($url)) {
            $url = $modx->makeUrl($modx->documentIdentifier, '', '', 'full');
        } elseif (preg_match('@^[1-9][0-9]*$@', $url)) {
            $url = $modx->makeUrl($url, '', '', 'full');
        } else {
            if (strpos($url, '[') !== false || strpos($url, '{{') !== false) {
                $url = $modx->parseDocumentSource($url);
            }

            if (strpos($url, '?') === 0) {
                $url = $modx->makeUrl($modx->documentIdentifier, '', $url, 'full');
            } elseif (preg_match('@^[1-9][0-9]*$@', $url)) {
                $url = $modx->makeUrl($url);
            } elseif (preg_match('@^[1-9][0-9]*\?@', $url)) {
                [$url, $args] = explode('?', $url, 2);
                $url = $modx->makeUrl($url, '', $args, 'full');
            }

            if (strpos($url, '[~') !== false) {
                $url = $modx->rewriteUrls($url);
            }
            // [~ ~] は HTML 用に & を &amp; にして返すので、転送先の URL では & に戻す
            $url = str_replace('&amp;', '&', $url);
        }

        if ($count_attempts == 1) {
            // append the redirect count string to the url
            $currentNumberOfRedirects = get_uintvar('err', 0);
            if ($currentNumberOfRedirects > 3) {
                $modx->messageQuit(
                    "Redirection attempt failed - please ensure the document you're trying to redirect to exists. <p>Redirection URL: <i>{$url}</i></p>"
                );
                exit;
            }

            $currentNumberOfRedirects += 1;
            if (strpos($url, '?') > 0) {
                $url .= '&';
            } else {
                $url .= '?';
            }
            $url .= "err={$currentNumberOfRedirects}";
        }
        if ($type === 'REDIRECT_REFRESH') {
            $header = "Refresh: 0;URL={$url}";
        } elseif ($type !== 'REDIRECT_META') {
            // check if url has /$base_url
            if (substr($url, 0, 2) !== '//' && substr($url, 0, strlen(MODX_BASE_URL)) == MODX_BASE_URL) {
                // サイトのURLを付けて、Location: を絶対 URL にする
                $url = MODX_SITE_URL . substr($url, strlen(MODX_BASE_URL));
            } elseif ($url !== '' && !preg_match('@^([a-z][a-z0-9+.-]*:|/|[?#])@i', $url)) {
                // 相対パスはサイトのURL基準にして、Location: を絶対 URL にする
                $url = MODX_SITE_URL . $url;
            }
            if (strpos($url, "\n") === false) {
                $header = 'Location: ' . $url;
            } else {
                $modx->messageQuit('No newline allowed in redirect url.');
            }
        } else {
            echo '<META HTTP-EQUIV="Refresh" CONTENT="0; URL=' . hsc($url) . '" />';
            exit;
        }

        if (strpos($responseCode, '301') !== false) {
            header($header, true, 301);
            exit;
        }
        if (strpos($responseCode, '302') !== false) {
            header($header, true, 302);
            exit;
        }
        if (strpos($responseCode, '303') !== false) {
            header($header, true, 303);
            exit;
        }
        if (strpos($responseCode, '307') !== false) {
            header($header, true, 307);
            exit;
        }
        if ($responseCode) {
            header($header, true, $responseCode);
            exit;
        }
        header($header);
        exit;
    }

    function sendForward($id, $responseCode = '')
    {
        global $modx;

        if ($modx->forwards) {
            $modx->forwards--;
            $modx->documentIdentifier = $id;
            $modx->forwardedResponse = true;
            $modx->previewObject = '';
            $modx->resetExpansions();
            if ($responseCode) {
                header($responseCode);
            }
            echo $modx->prepareResponse();
            exit;
        }
        $modx->messageQuit("Internal Server Error id={$id}");
        header('HTTP/1.0 500 Internal Server Error');
        echo '<h1>ERROR: Too many forward attempts!</h1><p>The request could not be completed due to too many unsuccessful forward attempts.</p>';
        exit;
    }

    function sendUnavailablePage()
    {
        global $modx;

        $dist = evo()->config('site_unavailable_page') ?: evo()->config('site_start');

        $modx->http_status_code = '503';
        $modx->sendForward($dist, 'HTTP/1.0 503 Service Unavailable');
    }

    // 存在しない URL への応答として、エラーページ（http_status_code が '404' の転送）を出力している最中か
    protected function isNotFoundResponse()
    {
        return evo()->forwardedResponse && (string) evo()->http_status_code === '404';
    }

    // エラーページの応答の中で再びエラーページが要るときは、転送を繰り返さず最小の 404 を返して終える
    private function exitIfErrorPageFailed()
    {
        if (!$this->isNotFoundResponse()) {
            return;
        }
        header(serverv('SERVER_PROTOCOL', 'HTTP/1.1') . ' 404 Not Found', true, 404);
        header('Content-Type: text/html; charset=utf-8');
        echo '<!DOCTYPE html><html><head><title>404 Not Found</title></head><body><h1>404 Not Found</h1></body></html>';
        exit;
    }

    function sendErrorPage()
    {
        global $modx;

        $this->exitIfErrorPageFailed();
        evo()->invokeEvent('OnPageNotFound');

        $modx->http_status_code = '404';
        evo()->sendForward(
            evo()->config('error_page') ? evo()->config('error_page') : evo()->config('site_start'),
            evo()->server('SERVER_PROTOCOL', '') . ' 404 Not Found'
        );
    }

    function sendUnauthorizedPage()
    {
        global $modx;

        $this->exitIfErrorPageFailed();
        if (evo()->forwardedResponse && in_array((string) evo()->http_status_code, ['403', '503'], true)) {
            // 権限外告知のページやメンテナンス中ページの転送先が出せなかったときは、エラーページへ回す
            $this->sendErrorPage();
            return;
        }
        // invoke OnPageUnauthorized event
        // ログインフォーム（WebLogin）の戻り先は unauthorizedDocumentId から読む。
        // $_REQUEST['refurl'] は本体では読まない。$_REQUEST を直接読むプラグインやスニペットのために残す
        $modx->unauthorizedDocumentId = (int) $modx->documentIdentifier;
        $_REQUEST['refurl'] = $modx->documentIdentifier; // security-lint: ignore 互換のための書き込み（$_REQUEST を直接読む外部のコード向け）
        evo()->invokeEvent('OnPageUnauthorized');

        if (evo()->config('unauthorized_page')) {
            $dist = evo()->config('unauthorized_page');
        } elseif (evo()->config('error_page')) {
            $dist = evo()->config('error_page');
        } else {
            $dist = evo()->config('site_start');
        }
        $modx->http_status_code = '403';
        $modx->sendForward($dist, 'HTTP/1.1 403 Forbidden');
    }

    function regClientCSS($src, $media = '')
    {
        global $modx;

        if (empty($src) || isset ($modx->loadedjscripts[$src])) {
            return;
        }

        $nextpos = max(array_merge([0], array_keys($modx->sjscripts))) + 1;

        $modx->loadedjscripts[$src] = [
            'startup' => true,
            'version' => '0',
            'pos' => $nextpos
        ];

        if (strpos(strtolower($src), '<style') !== false
                || strpos(strtolower($src), '<link') !== false) {
            $modx->sjscripts[$nextpos] = $src;
            return;
        }

        $modx->sjscripts[$nextpos] = sprintf(
            '<link rel="stylesheet" type="text/css" href="%s" %s/>',
            $src,
            $media ? sprintf('media="%s" ', $media) : ''
        );
    }

    # Registers Client-side JavaScript     - these scripts are loaded at the end of the page unless $startup is true
    function regClientScript(
        $src,
        $options = ['name' => '', 'version' => '0', 'plaintext' => false],
        $startup = false
    )
    {
        global $modx;

        if (empty($src)) {
            return;
        } // nothing to register

        if (!is_array($options)) {
            if (is_bool($options)) {
                $options = ['plaintext' => $options];
            } elseif (is_string($options)) {
                $options = ['name' => $options];
            } else {
                $options = [];
            }
        }
        $name = isset($options['name']) ? strtolower($options['name']) : '';
        $version = $options['version'] ?? '0';
        $plaintext = $options['plaintext'] ?? false;
        $key = $name ? $name : $src;

        $useThisVer = true;
        if (isset($modx->loadedjscripts[$key])) { // a matching script was found
            // if existing script is a startup script, make sure the candidate is also a startup script
            if ($modx->loadedjscripts[$key]['startup']) {
                $startup = true;
            }

            if (empty($name)) {
                $useThisVer = false; // if the match was based on identical source code, no need to replace the old one
            } else {
                $useThisVer = version_compare($modx->loadedjscripts[$key]['version'], $version, '<');
            }

            if ($useThisVer) {
                if ($startup == true && $modx->loadedjscripts[$key]['startup'] == false) {
                    // remove old script from the bottom of the page (new one will be at the top)
                    unset($modx->jscripts[$modx->loadedjscripts[$key]['pos']]);
                } else {
                    // overwrite the old script (the position may be important for dependent scripts)
                    $overwritepos = $modx->loadedjscripts[$key]['pos'];
                }
            } else {
                // Use the original version
                if ($startup == true && $modx->loadedjscripts[$key]['startup'] == false) {
                    // need to move the exisiting script to the head
                    $version = $modx->loadedjscripts[$key][$version];
                    $src = $modx->jscripts[$modx->loadedjscripts[$key]['pos']];
                    unset($modx->jscripts[$modx->loadedjscripts[$key]['pos']]);
                } else {
                    return;
                }
                // the script is already in the right place
            }
        }

        if ($useThisVer && $plaintext != true && (strpos(strtolower($src), "<script") === false)) {
            $src = "\t" . '<script type="text/javascript" src="' . $src . '"></script>';
        }

        if ($startup) {
            $pos = $overwritepos ?? max(array_merge([0], array_keys($modx->sjscripts))) + 1;
            $modx->sjscripts[$pos] = $src;
        } else {
            $pos = $overwritepos ?? max(array_merge([0], array_keys($modx->jscripts))) + 1;
            $modx->jscripts[$pos] = $src;
        }
        $modx->loadedjscripts[$key]['version'] = $version;
        $modx->loadedjscripts[$key]['startup'] = $startup;
        $modx->loadedjscripts[$key]['pos'] = $pos;
    }

    function regClientStartupHTMLBlock($html)
    { // Registers Client-side Startup HTML block
        $options = ['plaintext' => true];
        $startup = true;
        $this->regClientScript($html, $options, $startup);
    }

    function regClientHTMLBlock($html)
    { // Registers Client-side HTML block
        $options = ['plaintext' => true];
        $startup = false;
        $this->regClientScript($html, $options, $startup);
    }

    # Registers Startup Client-side JavaScript - these scripts are loaded at inside the <head> tag
    function regClientStartupScript($src, $options = ['name' => '', 'version' => '0', 'plaintext' => false])
    {
        $startup = true;
        $this->regClientScript($src, $options, $startup);
    }

    /**
     * $alertResponder があれば、出力の控えを捨てて理由の文を渡し、終わる。無ければ何もしない（画面の警告を出す）
     */
    public function quitWithAlertResponder(string $message): void
    {
        if (!$this->alertResponder) {
            return;
        }
        while (ob_get_level() > 0) {
            ob_end_clean();
        }
        ($this->alertResponder)($message);
        exit;
    }

    /**
     * Displays a javascript alert message in the web browser and quit
     *
     * @param string $msg Message to show
     * @param string $url URL to redirect to
     */
    function webAlertAndQuit($msg, $url = "")
    {
        global $modx, $modx_manager_charset;
        $modx->quitWithAlertResponder((string)$msg);
        // メッセージと URL は <script> 内の JS 文字列リテラルとして埋め込む（js_literal()。addslashes() では </script> などを防げない）。
        // 'javascript:' で始まる $url は、呼び出し側が意図して渡す JS としてそのまま使う
        if (strpos(strtolower($url), 'javascript:') === 0) {
            $fnc = substr($url, 11);
        } elseif ($url) {
            $fnc = 'window.location.href=' . js_literal($url) . ';';
        } elseif (sessionv('previous_request_uri') !== null) {
            $fnc = 'window.location.href=' . js_literal(sessionv('previous_request_uri')) . ';';
        } else {
            $fnc = "history.back(-1);";
        }
        $msg = js_literal($msg);
        echo "<html><head>
            <title>MODX :: Alert</title>
            <meta http-equiv=\"Content-Type\" content=\"text/html; charset={$modx_manager_charset};\">
            " . manager_theme_stylesheets() . "
            <script>
                function __alertQuit() {
                    alert(" . $msg . ");
                    {$fnc}
                }
                window.setTimeout('__alertQuit();',100);
            </script>
            </head><body>
            </body></html>";
        exit;
    }

    function getPreviewObject($input = [])
    {
        global $modx;

        try {
            if ($modx->previewObject) {
                return $modx->previewObject;
            }

            if (!isset($input['id']) || empty($input['id'])) {
                $input['id'] = evo()->config('site_start');
            }

            $modx->documentIdentifier = $input['id'];

            $rs = db()->select(
                'id,name,type,display,display_params',
                '[+prefix+]site_tmplvars'
            );
            $tvname = [];
            while ($row = db()->getRow($rs)) {
                $tvid = 'tv' . $row['id'];
                $tvname[$tvid] = ['name' => $row['name'], 'type' => $row['type']];
            }

        foreach ($input as $k => $v) {
            if (isset($tvname[$k])) {
                if (is_array($v)) {
                    $v = implode('||', $v);
                }
                $name = $tvname[$k]['name'];
                $prefix_key = "{$k}_prefix";
                if (($tvname[$k]['type'] ?? '') === 'url' && isset($input[$prefix_key])) {
                    $v = normalize_url_tv_value($v, $input[$prefix_key]);
                }
                unset($input[$k]);
                $input[$name] = $v;
                continue;
            }
            if ($k === 'ta') {
                $input['content'] = $v;
                unset($input['ta']);
            }
        }

        // フォームに無い日付（下書きの画面など）は足さず、文書の値のままにする
        foreach (['pub_date', 'unpub_date', 'publishedon'] as $dateKey) {
            if (array_key_exists($dateKey, $input)) {
                $input[$dateKey] = evo()->toTimeStamp($input[$dateKey]);
            }
        }

        $modx->previewObject = $input;

            return $modx->previewObject;

        } catch (Throwable $e) {
            $modx->logEvent(
                0,
                3,
                "getPreviewObject: Error occurred - " . $e->getMessage() . " in " . $e->getFile() . " line " . $e->getLine(),
                'getPreviewObject - Error'
            );
            return [];
        }
    }
}
