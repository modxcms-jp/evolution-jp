<?php

trait DocumentParserCacheConfigTrait
{
    private function saveDBCache($category, $key, $value)
    {
        if (245 < strlen($key)) {
            return false;
        }

        db()->delete(
            '[+prefix+]system_cache',
            [
                where('cache_section', db()->escape($category)),
                and_where('cache_key', db()->escape($key))
            ]
        );

        return db()->insert(
            db()->escape(
                [
                    'cache_section'   => $category,
                    'cache_key'       => $key,
                    'cache_value'     => $value,
                    'cache_timestamp' => request_time()
                ]
            ),
            '[+prefix+]system_cache'
        );
    }

    private function getDBCache($category, $key)
    {
        $rs = db()->select(
            'cache_value',
            '[+prefix+]system_cache',
            [
                where('cache_section', '=', db()->escape($category)),
                'and',
                where('cache_key', '=', db()->escape($key))
            ]
        );
        if (!$rs) {
            return false;
        }

        return db()->getValue($rs);
    }

    public function purgeDBCache()
    {
        return db()->truncate('[+prefix+]system_cache');
    }

    private function getSiteCache()
    {
        $cache_path = MODX_CACHE_PATH . 'config.siteCache.idx.php';
        if (is_readable($cache_path)) {
            $config = include($cache_path);
        }

        if (isset($config) && $config) {
            return $config;
        }
        return false;
    }

    private function setSiteCache($config)
    {
        if (!db()->isConnected() || !db()->tableExists('[+prefix+]system_settings')) {
            return;
        }
        include_once MODX_CORE_PATH . 'cache_sync.class.php';
        $cache = new synccache();
        $cache->setCachepath(MODX_CACHE_PATH);
        $cache->setReport(false);
        $cache->setConfig($config);
        $cache->buildCache($this);
    }

    /**
     * 設定がまだ読まれていなければ DB から読み込む（「設定が空なら読む」の唯一の入口）。
     * 読み込みは 1 リクエストで 1 回だけ試す。読み込みの最中に config() が呼ばれたときや、
     * 読み込みに失敗したあとのエラー表示から config() が呼ばれたときは、読まずに既定値で答える
     */
    private function loadSettingsIfEmpty()
    {
        if ($this->config || $this->settingsLoadStarted) {
            return;
        }
        $this->getSettings();
    }

    /**
     * 言語に依らない既定の設定値（default.config.php）。1 リクエストで 1 回だけ読む
     *
     * @return array
     */
    private function defaultSettings()
    {
        static $defaults = null;
        if ($defaults === null) {
            $defaults = include MODX_CORE_PATH . 'default.config.php';
        }
        return $defaults;
    }

    // 互換の名前（Etc/GMT-9・Japan など）も正しい名前として扱う
    public function isTimezoneName(string $name): bool
    {
        return in_array($name, DateTimeZone::listIdentifiers(DateTimeZone::ALL_WITH_BC), true);
    }

    private function applySiteTimezone()
    {
        if ($this->serverTimezone === null) {
            $this->serverTimezone = date_default_timezone_get();
        }
        $name = (string)($this->config['site_timezone'] ?? '');
        if ($name === '') {
            return;
        }
        if (!$this->isTimezoneName($name)) {
            $this->logEvent(0, 2, 'Invalid site_timezone: ' . $name, 'Site timezone');
            return;
        }
        date_default_timezone_set($name);
    }

    public function getSettings()
    {
        $this->settingsLoadStarted = true;

        $config = $this->isFrontend() ? $this->getSiteCache() : null;
        if (!$config) {
            $rs = db()->select('setting_name,setting_value', '[+prefix+]system_settings');
            $config = [];
            while ($row = db()->getRow($rs)) {
                $config[$row['setting_name']] = $row['setting_value'];
            }
            // $this->setSiteCache($config);
        }
        // DB に無い設定（保存したことの無い設定・新しく増えた設定）を既定値で補う。
        // 行は足さない（既定の変更が届かなくなるため。00000000_baseline.php の方針と同じ）
        $this->config = array_merge($this->defaultSettings(), $config);
        $this->systemConfig = $this->config;
        $this->applySiteTimezone();
        // サイトのタイムゾーンと設定を読んだあとで、ユーザーの設定（getUserConfig()）を読む前に動かす（曜日の判定とブロックの分類が設定に頼るため）
        $this->token_auth();
        $this->rememberLogin();

        $this->config['base_path'] = MODX_BASE_PATH;
        $this->config['core_path'] = MODX_CORE_PATH;
        if (defined('MODX_BASE_URL')) {
            $this->config['base_url'] = MODX_BASE_URL;
        }
        if (defined('MODX_SITE_URL')) {
            $this->config['site_url'] = MODX_SITE_URL;
        }

        // サーバーの掃除などでキャッシュファイルが消えていたら、その場で作り直す。
        // siteCache.idx.php が無いとプラグインのイベント登録が読めず、プラグインが一切動かない。
        // 作り直し（setSiteCache()）の中から getSettings() が呼ばれても、二重には作り直さない
        static $rebuilding = false;
        if (!$rebuilding && !is_file(MODX_CACHE_PATH . 'siteCache.idx.php') && is_writable(MODX_CACHE_PATH)) {
            $rebuilding = true;
            $this->setSiteCache($config);
            $rebuilding = false;
        }
        if (is_file(MODX_CACHE_PATH . 'siteCache.idx.php')) {
            include_once(MODX_CACHE_PATH . 'siteCache.idx.php');
        }

        if (!$this->config('error_page')) {
            $this->config['error_page'] = $this->config('start_page');
        }
        if (!$this->config('unauthorized_page')) {
            $this->config['unauthorized_page'] = $this->config('error_page');
        }

        $this->config = $this->getWebUserSettings($this->config);
        $this->userConfig = $this->getUserConfig();
        foreach ($this->userConfig as $k => $v) {
            $this->config[$k] = $v;
        }

        $filemanagerPath = $this->config('filemanager_path');
        if (is_string($filemanagerPath) && strpos($filemanagerPath, '[(') !== false) {
            $this->config['filemanager_path'] = str_replace(
                '[(base_path)]',
                MODX_BASE_PATH,
                $filemanagerPath
            );
        }
        $rbBaseDir = $this->config('rb_base_dir');
        if (is_string($rbBaseDir) && strpos($rbBaseDir, '[(') !== false) {
            $this->config['rb_base_dir'] = str_replace(
                '[(base_path)]',
                MODX_BASE_PATH,
                $rbBaseDir
            );
        }
        if ($this->lastInstallTime) {
            $this->config['lastInstallTime'] = $this->lastInstallTime;
        }
        if ($this->config('legacy_cache')) {
            $this->setAliasListing();
        }
        $this->setSnippetCache();

        if ($this->config('disable_cache_at_login') && $this->isFrontEnd() && $this->isLoggedIn('mgr')) {
            $this->config['cache_type'] = 0;
            $GLOBALS['cache_type'] = 0;
        }

        $this->invokeEvent('OnGetConfig');
        return $this->config;
    }

    private function getWebUserSettings($config)
    {
        $uid = $this->getLoginUserID('web');
        if (!$uid) {
            return $config;
        }
        $result = db()->select(
            'setting_name, setting_value',
            '[+prefix+]web_user_settings',
            where('webuser', '=', $uid)
        );

        if (!$result) {
            return $config;
        }

        while ($row = db()->getRow($result)) {
            $config[$row['setting_name']] = $row['setting_value'];
        }
        return $config;
    }

    private function getUserConfig($uid = null)
    {
        if (!$uid) {
            $uid = $this->getLoginUserID('mgr');
            if (!$uid) {
                return [];
            }
        }

        static $cache = [];
        if (isset($cache[$uid])) {
            return $cache[$uid];
        }
        $cache[$uid] = false;

        if ($this->isBackend()) {
            $this->invokeEvent('OnBeforeManagerPageInit');
        }

        $result = db()->select(
            'setting_name, setting_value',
            '[+prefix+]user_settings',
            where('user', '=', $uid)
        );

        if (!$result) {
            return [];
        }

        $config = [];
        while ($row = db()->getRow($result)) {
            $config[$row['setting_name']] = $row['setting_value'];
        }
        $cache[$uid] = $config;
        return $config;
    }

    private function getCache($id)
    {
        if (!$this->config('cache_type')) { // jp-edition only
            return '';
        }

        switch ($this->http_status_code) {
            case '404':
                $filename = 'error404';
                break;
            case '403':
                $filename = 'error403';
                break;
            case '503':
                $filename = 'error503';
                break;
            default:
                $filename = "{$this->uri_parent_dir}docid_{$id}{$this->qs_hash}";
        }

        $cacheFile = sprintf(
            '%s/%s/%s.pageCache.php',
            MODX_CACHE_PATH,
            $this->uaType,
            $filename
        );

        if ($this->session('mgrValidated') || postv()) {
            $this->config['cache_type'] = '1';
            $GLOBALS['cache_type'] = 1;
        }

        if ($this->config('cache_ttl') && is_file($cacheFile)) {
            $timestamp = filemtime($cacheFile);
            $timestamp += $this->config('cache_ttl');
            if ($timestamp < request_time()) {
                @unlink($cacheFile);
                $this->documentGenerated = 1;
                return '';
            }
        }

        if ($this->config('cache_type') == 2 && $this->http_status_code != 404) {
            $this->documentGenerated = 1;
            return '';
        }

        if (is_file($cacheFile)) {
            $flContent = file_get_contents($cacheFile, false);
        }

        if (!is_file($cacheFile) || !$flContent) {
            $this->documentGenerated = 1;
            return '';
        }

        $this->documentGenerated = 0;

        if (strpos($flContent, '<?php') === 0) {
            $flContent = substr($flContent, strpos($flContent, '?>') + 2);
        }
        $isErrorCache = in_array($filename, ['error404', 'error403', 'error503'], true);
        if (!$isErrorCache) {
            // 元のクエリが今のリクエストと合わないキャッシュ（古い形を含む）は使わず、作り直す
            $qsLine = 'qs:' . $this->qs_source . "\n";
            if (strncmp($flContent, $qsLine, strlen($qsLine)) !== 0) {
                $this->documentGenerated = 1;
                return '';
            }
            $flContent = substr($flContent, strlen($qsLine));
        }
        $a = explode('<!--__MODxCacheSpliter__-->', $flContent, 2);
        if (count($a) == 1) {
            return $a[0];
        }

        $docObj = unserialize(trim($a[0]), ['allowed_classes' => false]); // rebuild document object
        if (!is_array($docObj)) {
            // cache_type=2 で保存したキャッシュは、先頭が contentType で本文が出力全体なので、そのまま返す
            return $a[1];
        }
        // add so - check page security(管理者(managerBypassesDocumentGroups)は通す)
        // エラーページは、キャッシュを使わないときも prepareResponse() でアクセス権を確かめないので、ここでも確かめない
        if (
            $this->http_status_code != 404
            && !$this->managerBypassesDocumentGroups()
            && $docObj['privateweb']
            && isset($docObj['__MODxDocGroups__'])
        ) {
            $pass = false;
            $usrGrps = $this->getUserDocGroups();
            $docGrps = explode(',', $docObj['__MODxDocGroups__']);
            // check is user has access to doc groups
            if (is_array($usrGrps) && $usrGrps) {
                foreach ($usrGrps as $k => $v) {
                    $v = trim($v);
                    if (in_array($v, $docGrps)) {
                        $pass = true;
                        break;
                    }
                }
            }
            // diplay error pages if user has no access to cached doc
            if (!$pass) {
                $total = 0;
                if ($this->config('unauthorized_page')) {
                    // check if file is not public
                    $rs = db()->select(
                        'id',
                        '[+prefix+]document_groups',
                        where('document', '=', $id),
                        '',
                        1
                    );
                    $total = db()->count($rs);
                }

                if ($total) {
                    $this->sendUnauthorizedPage();
                } else {
                    $this->sendErrorPage();
                }
                exit;
            }
        }

        // Grab the Scripts
        if (isset($docObj['__MODxSJScripts__'])) {
            $this->sjscripts = $docObj['__MODxSJScripts__'];
        }
        if (isset($docObj['__MODxJScripts__'])) {
            $this->jscripts = $docObj['__MODxJScripts__'];
        }

        $this->documentObject = $docObj;
        return $a[1]; // return document content
    }

    public function updatePublishStatus()
    {
        $cache_path = MODX_CACHE_PATH . 'basicConfig.php';
        if ($this->cacheRefreshTime === null || $this->cacheRefreshTime === '') {
            if (is_file($cache_path)) {
                global $cacheRefreshTime;
                include_once($cache_path);
                $this->cacheRefreshTime = $cacheRefreshTime;
            } else {
                $this->cacheRefreshTime = 0;
            }
        }
        $timeNow = (int)$this->server('REQUEST_TIME', 0);

        if ($timeNow < $this->cacheRefreshTime || $this->cacheRefreshTime == 0) {
            return;
        }

        require_once MODX_CORE_PATH . 'publish_schedule.class.inc.php';
        $publishWhere = sprintf('%s AND pub_date<=%d', EvoPublishSchedule::publishWhere($timeNow), $timeNow);
        $unpublishWhere = sprintf('%s AND unpub_date<=%d', EvoPublishSchedule::unpublishWhere(), $timeNow);

        // 時刻が来た下書きの予約を反映する。OnDocPublished は、実際に反映した文書にだけ出す
        $draft_ids = $this->updateDraft();

        // now, check for documents that need publishing
        $pub_ids = [];
        $rs = db()->select('id', '[+prefix+]site_content', $publishWhere);
        while ($row = db()->getRow($rs)) {
            $pub_ids[] = $row['id'];
        }
        if ($pub_ids) {
            $rs = db()->update(
                'published=1, publishedon=pub_date',
                '[+prefix+]site_content',
                sprintf('id in (%s)', implode(',', $pub_ids))
            );
        }

        // now, check for documents that need un-publishing
        $unpub_ids = [];
        $rs = db()->select('id', '[+prefix+]site_content', $unpublishWhere);
        while ($row = db()->getRow($rs)) {
            $unpub_ids[] = $row['id'];
        }
        if ($unpub_ids) {
            $rs = db()->update(
                'published=0, publishedon=0',
                '[+prefix+]site_content',
                sprintf('id in (%s)', implode(',', $unpub_ids))
            );
        }

        // now, check for chunks that need publishing
        db()->update('published=1', '[+prefix+]site_htmlsnippets', $publishWhere);

        // now, check for chunks that need un-publishing
        db()->update('published=0', '[+prefix+]site_htmlsnippets', $unpublishWhere);

        // 時刻の来た予約は反映したので、このあとの作り直しで引き継がせない（反映できない下書きで作り直しを繰り返さない）
        $this->cacheRefreshTime = 0;
        $this->clearCache();

        if ($this->config('legacy_cache')) {
            $this->setAliasListing();
        }

        if ($pub_ids) {
            $tmp = ['docid' => $pub_ids, 'type' => 'scheduled'];
            $this->invokeEvent('OnDocPublished', $tmp);
        }
        if ($draft_ids) {
            $tmp = ['docid' => $draft_ids, 'type' => 'draftScheduled'];
            $this->invokeEvent('OnDocPublished', $tmp);
        }
        if ($unpub_ids) {
            $tmp = ['docid' => $unpub_ids, 'type' => 'scheduled'];
            $this->invokeEvent('OnDocUnPublished', $tmp);
        }
    }

    public function getConfig($name = '', $default = '')
    {
        return $this->config($name, $default);
    }

    public function config($key = null, $default = null)
    {
        // インストール中は DB の設定が無いので読まない。それ以外は DB から読み、
        // 読み込みの最中（getSettings() の途中で呼ばれたとき）だけ既定値で答える
        if (!$this->config && !init::in_installer()) {
            $this->loadSettingsIfEmpty();
        }
        if (!$this->config) {
            $this->config = $this->defaultSettings();
        }
        if (($this->config['site_url'] ?? '') === '[(site_url)]') {
            $this->config['site_url'] = MODX_SITE_URL;
        }
        if (($this->config['base_url'] ?? '') === '[(base_url)]') {
            $this->config['base_url'] = MODX_BASE_URL;
        }
        if (is_string($key) && (strpos($key, '*') === 0 || strpos($key, '.*') !== false)) {
            $value = $default;
            $this->setConfig(str_replace(['.*', '*'], '', $key), $value);
            return $value;
        }
        return array_get($this->config, $key, $default);
    }

    /**
     * システム設定の値。config() と違い、利用者ごとの設定（user_settings・web_user_settings）の上書きを重ねる前の値を返す。
     * 利用者が自分の設定で変えられては困る判定（読んでよい場所など）に使う
     */
    public function systemConfig($key, $default = null)
    {
        if (!$this->systemConfig) {
            $this->config();
        }
        return array_get($this->systemConfig, $key, $default);
    }

    public function setConfig($key, $value)
    {
        array_set($this->config, $key, $value);
    }

    public function saveConfig($key, $value)
    {
        return db()->save(
            [
                'setting_name' => $key,
                'setting_value' => $value
            ],
            db()->getFullTableName('system_settings'),
            sprintf("setting_name='%s'", db()->escape($key))
        );
    }

    public function conf_var($key = null, $default = null)
    {
        return $this->config($key, $default);
    }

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
}
