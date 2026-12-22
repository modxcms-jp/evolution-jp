<?php

trait DocumentParserSubParserTrait
{

    function clearCache($params = [])
    {
        global $modx;

        if (!is_array($params) && preg_match('@^[1-9][0-9]*$@', $params)) {
            $docid = $params;
            if ($modx->config('cache_type') == 2) {
                $url = evo()->config('base_url') . $modx->makeUrl($docid, '', '', 'root_rel');
                $filename = hash('crc32b', $url);
            } else {
                $filename = "docid_{$docid}";
            }

            require_once MODX_CORE_PATH . 'filesystem.class.inc.php';
            $_ = ['pages', 'pc', 'smartphone', 'tablet', 'mobile'];
            $failedPaths = [];
            foreach ($_ as $uaType) {
                $page_cache_path = MODX_CACHE_PATH . "{$uaType}/{$filename}.pageCache.php";
                if (!Filesystem::unlinkIfExists($page_cache_path)) {
                    $failedPaths[] = $page_cache_path;
                }
            }
            // 消せなかったときは、消去を止めずに 1 件だけログに残す
            if ($failedPaths) {
                $this->logEvent(0, 2, 'Some cache files could not be deleted.', 'Cache clear', [
                    'count' => count($failedPaths),
                    'paths' => $failedPaths,
                ]);
            }
        }

        if (opendir(MODX_CACHE_PATH) === false) {
            return false;
        }

        if (is_string($params) && $params === 'full') {
            $params = [];
            $params['showReport'] = false;
            $params['target'] = 'pagecache,sitecache';
        }

        $showReport = !empty($params['showReport']) ? $params['showReport'] : false;
        $target = !empty($params['target']) ? $params['target'] : 'pagecache,sitecache';

        include_once MODX_CORE_PATH . 'cache_sync.class.php';
        $sync = new synccache();
        $sync->setCachepath(MODX_CACHE_PATH);
        $sync->setReport($showReport);
        $sync->setTarget($target);
        if (!empty($params['reflectDueSchedules'])) {
            $sync->reflectDueSchedules();
        }
        $sync->emptyCache(); // first empty the cache

        return true;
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

    function getSnippetId()
    {
        global $modx;
        if ($modx->currentSnippet) {
            $snip = db()->escape($modx->currentSnippet);
            $rs = db()->select('id', '[+prefix+]site_snippets', "name='{$snip}'", '', 1);
            $row = @ db()->getRow($rs);
            if ($row['id']) {
                return $row['id'];
            }
        }
        return 0;
    }

    function getSnippetName()
    {
        return evo()->currentSnippet;
    }

    # Change current web user's password - returns true if successful, oterhwise return error message
    function changeWebUserPassword($oldPwd, $newPwd)
    {
        if (sessionv('webValidated') != 1) {
            return false;
        }

        $uid = evo()->getLoginUserID();
        $ds = db()->select('id,username,password', '[+prefix+]web_users', "`id`='{$uid}'");
        $total = db()->count($ds);
        if ($total != 1) {
            return false;
        }

        $row = db()->getRow($ds);
        if ($row['password'] == md5($oldPwd)) {
            if (strlen($newPwd) < 6) {
                return 'Password is too short!';
            }
            if ($newPwd == '') {
                return "You didn't specify a password for this user!";
            }

            $f = [];
            $f['password'] = md5($newPwd);
            $f['cachepwd'] = '';
            $f = db()->escape($f);
            db()->update($f, '[+prefix+]web_users', "id='{$uid}'");
            // 外すのは失敗回数による一時ロックだけ。管理者が付けたブロックには触らない
            $attributes = db()->getRow(
                db()->select(
                    'blockeduntil, failedlogincount',
                    '[+prefix+]web_user_attributes',
                    sprintf("internalKey='%d'", $uid)
                )
            );
            if (isTemporaryLoginLock($attributes)) {
                db()->update(
                    ['failedlogincount' => 0, 'blockeduntil' => 0],
                    '[+prefix+]web_user_attributes',
                    sprintf("internalKey='%d'", $uid)
                );
            }
            // invoke OnWebChangePassword event
            $tmp = [
                'userid' => $row['id'],
                'username' => $row['username'],
                'userpassword' => $newPwd
            ];
            evo()->invokeEvent('OnWebChangePassword', $tmp);
            return true;
        }

        return 'Incorrect password.';
    }

    # add an event listner to a plugin - only for use within the current execution cycle
    function addEventListener($evtName, $pluginName)
    {
        global $modx;
        if (!$evtName || !$pluginName) {
            return false;
        }

        if (!isset($modx->pluginEvent[$evtName])) {
            $modx->pluginEvent[$evtName] = [];
        }
        return array_push($modx->pluginEvent[$evtName], $pluginName); // return array count
    }

    # remove event listner - only for use within the current execution cycle
    function removeEventListener($evtName, $pluginName = '')
    {
        global $modx;

        if (!$evtName) {
            return false;
        }

        if ($pluginName == '') {
            unset ($modx->pluginEvent[$evtName]);
            return true;
        }

        foreach ($modx->pluginEvent[$evtName] as $key => $val) {
            if ($modx->pluginEvent[$evtName][$key] == $pluginName) {
                unset ($modx->pluginEvent[$evtName][$key]);
                return true;
            }
        }

        return false;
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

    // 文書グループの絞り込みの判定の正は ManagerAPI（bypassesDocumentGroups()・canAccessDocument()。#1338）
    function checkPermissions($docid = false, $duplicateDoc = false)
    {
        // 配列など文字列・数値でない値（id[]=1 を渡したときなど）は、権限があるとみなさない
        if (is_array($docid) || is_object($docid)) {
            return false;
        }
        if (is_string($docid) && strpos($docid, ',') !== false) {
            $docid = substr($docid, 0, strpos($docid, ','));
        }

        $allowroot = evo()->config('udperms_allowroot');

        if (manager()->bypassesDocumentGroups()) {
            return true;
        }

        if ($docid == 0 && $allowroot == 1) {
            return true;
        }

        if (!evo()->config('use_udperms')) {
            return true;
        }

        if ($docid === false) {
            return false;
        }
        // 呼び出し元がリクエスト値をそのまま渡すことがあるため、SQL へ入れる前に整数へ揃える
        $docid = (int) $docid;

        $rs = db()->select('parent', '[+prefix+]site_content', "id='{$docid}'");
        $parent = db()->getValue($rs);
        if ($duplicateDoc == true && $parent == 0 && !manager()->canPlaceAtRoot()) {
            return false; // ルートに置けないときは、ルートの文書の複製も止める
        }

        return manager()->canAccessDocument($docid);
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

    # returns true if the current web user is a member the specified groups
    function isMemberOfWebGroup($groupNames = [])
    {
        if (!is_array($groupNames)) {
            return false;
        }

        // check cache
        $grpNames = sessionv('webUserGroupNames', false);
        if (!is_array($grpNames)) {
            $uid = evo()->getLoginUserID();
            $from = '[+prefix+]webgroup_names wgn' .
                " INNER JOIN [+prefix+]web_groups wg ON wg.webgroup=wgn.id AND wg.webuser='{$uid}'";
            $rs = db()->select('wgn.name', $from);
            $grpNames = db()->getColumn('name', $rs);

            // save to cache
            $_SESSION['webUserGroupNames'] = $grpNames;
        }
        foreach ($groupNames as $k => $v) {
            if (in_array(trim($v), $grpNames, true)) {
                return true;
            }
        }
        return false;
    }

    # Returns a record for the web user
    function getWebUserInfo($uid)
    {
        // 属性の表にも列 id がある。ユーザーの ID は web_users.id なので、後ろに書いて読む
        $field = 'wua.*, wu.id, wu.username, wu.password';
        $from = '[+prefix+]web_users wu INNER JOIN [+prefix+]web_user_attributes wua ON wua.internalkey=wu.id';
        $rs = db()->select($field, $from, 'wu.id=' . (int)$uid);
        $limit = db()->count($rs);
        if ($limit == 1) {
            $row = db()->getRow($rs);
            if (!$row['usertype']) {
                $row['usertype'] = 'web';
            }
            return $row;
        }
        return false;
    }

    # Returns a record for the manager user
    function getUserInfo($uid)
    {
        $rs = db()->select(
            // 属性の表にも列 id がある。ユーザーの ID は manager_users.id なので、後ろに書いて読む
            'attrib.*, user.id, user.username, user.password',
            [
                '[+prefix+]manager_users user',
                'INNER JOIN [+prefix+]user_attributes attrib ON attrib.internalKey=user.id'
            ],
            'user.id=' . (int)$uid
        );
        if (db()->count($rs) == 1) {
            $row = db()->getRow($rs);
            if (!isset($row['usertype'])) {
                $row['usertype'] = 'manager';
            }
            if (!isset($row['failedlogins'])) {
                $row['failedlogins'] = 0;
            }
            return $row;
        }
        return false;
    }

    # Returns current user name
    function getLoginUserName($context = '')
    {
        if ($context && evo()->session($context . 'Validated')) {
            return evo()->session($context . 'Shortname');
        }

        if (evo()->isFrontend() && evo()->session('webValidated')) {
            return evo()->session('webShortname');
        }

        if (evo()->isBackend() && evo()->session('mgrValidated')) {
            return evo()->session('mgrShortname');
        }

        return false;
    }

    # Returns current login user type - web or manager
    function getLoginUserType()
    {
        if (evo()->isFrontend() && evo()->session('webValidated')) {
            return 'web';
        }

        if (evo()->isBackend() && evo()->session('mgrValidated')) {
            return 'manager';
        }

        return '';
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

    function genTokenString($seed = '')
    {
        static $tokenString = null;
        if ($tokenString) {
            return $tokenString;
        }
        if (!$seed) {
            $seed = md5(mt_rand());
        }
        $_ = str_split($seed, 5);
        $p = [];
        foreach ($_ as $v) {
            $p[] = base_convert($v, 16, 36);
        }
        $tokenString = substr(
            implode('', $p),
            0,
            12
        );
        return $tokenString;
    }

    function setCacheRefreshTime($unixtime = 0)
    {
        if ($unixtime == 0) {
            return;
        }
        if (!db()->isConnected() || !db()->tableExists('[+prefix+]system_settings')) {
            return;
        }
        include_once MODX_CORE_PATH . 'cache_sync.class.php';
        $cache = new synccache();
        $cache->setCacheRefreshTime($unixtime);
        $cache->publishBasicConfig();
    }

    function setOption($key, $value = '')
    {
        global $modx;

        $modx->config[$key] = $value;
    }

    function getOption($key, $default = null, $options = null, $skipEmpty = false)
    {
        global $modx;

        $option = $default;

        if (strpos($key, ',') !== false) {
            $key = explode(',', $key);
        }
        if (is_array($key)) {
            if (!is_array($option)) {
                $default = $option;
                $option = [];
            }
            foreach ($key as $k) {
                $k = trim($k);
                $option[$k] = $this->getOption($k, $default, $options);
            }
            return $option;
        }

        if (is_string($key) && $key) {
            if (is_array($options) && array_key_exists($key,
                    $options) && (!$skipEmpty || ($skipEmpty && $options[$key] !== ''))) {
                return $options[$key];
            }
            if (is_array($modx->config) && array_key_exists($key,
                    $modx->config) && (!$skipEmpty || ($skipEmpty && $modx->config[$key] !== ''))) {
                return $modx->config[$key];
            }
        }
        return $option;
    }

    function regOption($key, $value = '')
    {
        global $modx;

        $modx->config[$key] = $value;
        $f['setting_name'] = $key;
        $f['setting_value'] = db()->escape($value);
        $key = db()->escape($key);
        $rs = db()->select('*', '[+prefix+]system_settings', "setting_name='{$key}'");

        if (db()->count($rs) == 0) {
            db()->insert($f, '[+prefix+]system_settings');
            $diff = $modx->db->getAffectedRows();
            if (!$diff) {
                $modx->messageQuit('Error while inserting new option into database.', $modx->db->lastQuery);
                exit();
            }
        } else {
            db()->update($f, '[+prefix+]system_settings', "setting_name='{$key}'");
        }

        $modx->getSettings();
    }

    function mergeInlineFilter($content)
    {
        global $modx;

        if (strpos($content, '[+@') === false) {
            return $content;
        }

        $fstart = $modx->getMicroTime();

        $matches = $modx->getTagsFromContent($content, '[+@', '+]');
        if (!$matches) {
            return $content;
        }

        $replace = [];
        foreach ($matches['1'] as $i => $key) {
            $delim = substr($key, 0, 1);
            switch ($delim) {
                case '"':
                case '`':
                case "'":
                    if (substr_count($key, $delim) == 1) {
                        break;
                    }
                    $key = substr($key, 1);
                    [$body, $remain] = explode($delim, $key, 2);
                    $key = str_replace(':', hash('crc32b', ':'), $body) . $remain;
            }
            if (strpos($key, ':') !== false) {
                [$key, $modifiers] = explode(':', $key, 2);
            } else {
                $modifiers = false;
            }
            if (strpos($key, hash('crc32b', ':')) !== false) {
                $key = str_replace(hash('crc32b', ':'), ':', $key);
            }
            $value = $key;
            if ($modifiers !== false) {
                evo()->loadExtension('MODIFIERS');
                $value = $modx->filter->phxFilter($key, $value, $modifiers);
            }
            $replace[$i] = $value;
        }

        $content = str_replace($matches['0'], $replace, $content);
        if ($modx->debug) {
            $_ = implode(', ', $matches['0']);
            $modx->addLogEntry('$modx->' . __FUNCTION__ . "[{$_}]", $fstart);
        }
        return $content;
    }
}

if (!class_exists('SubParser')) {
    /**
     * @deprecated Use DocumentParser methods directly.
     */
    class SubParser
    {
        use DocumentParserSubParserTrait;
    }
}
