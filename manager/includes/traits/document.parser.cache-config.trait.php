<?php

trait DocumentParserCacheConfigTrait
{
    // ログイン中のウェブ会員の設定（web_user_settings。getSettings()）
    private $webUserConfig = [];

    // URL から決まるページのキー。閲覧者（ログイン中の会員。qs_source に入る）と端末の種類ごとに分ける。
    // site_start は、ホスト名や言語でトップページを切り替えるサイトで、別のトップページを返さないため
    private function urlPageCacheKey(): string
    {
        return EvoPageCache::key([$this->uaType, $this->pageCacheUrl, $this->config('site_start'), $this->qs_source, $this->qs_hash]);
    }

    /**
     * 今、表示するページのキー。エラーページは URL によらず種類ごとに 1 つ（存在しない URL の数だけ行が増えないように）。
     * プラグインや sendForward() が URL とは別の文書に切り替えたときは、その ID も入れる。
     * URL だけのキーに書くと、次からプラグインを通らずに、切り替えた結果が固定される
     */
    private function pageCacheKey(): string
    {
        if (in_array((string) $this->http_status_code, ['403', '404', '503'], true)) {
            return EvoPageCache::key([$this->uaType, 'error' . $this->http_status_code]);
        }
        if ((string) $this->documentIdentifier === (string) $this->urlDocumentId) {
            return $this->urlPageCacheKey();
        }
        return EvoPageCache::key([$this->urlPageCacheKey(), $this->documentIdentifier]);
    }

    // 1 回のリクエストで、同じキーは 1 度だけ引く（ID を決めるときと本文を返すときに使う）
    private function findPageCache(string $key): ?array
    {
        if (!array_key_exists($key, $this->pageCacheRows)) {
            $this->pageCacheRows[$key] = EvoPageCache::find($key);
        }
        return $this->pageCacheRows[$key];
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

    private function rebuildBasicConfig(array $config): void
    {
        if (init::in_installer() || !db()->isConnected() || !db()->tableExists('[+prefix+]system_settings')) {
            return;
        }
        include_once MODX_CORE_PATH . 'cache_sync.class.php';
        $cache = new synccache();
        $cache->setCachepath(MODX_CACHE_PATH);
        $cache->setConfig($config);
        // 前に予約を反映した時刻は、消えたファイルにしか無い
        $cache->reflectDueSchedules();
        $cache->publishBasicConfig();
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
        // セッションを始めない入口（API）では、cookie や URL の値でログインしない
        if (!defined('MODX_SESSIONLESS')) {
            $this->token_auth();
            $this->rememberLogin();
        }

        $this->config = $this->applyRuntimeValues($this->config);

        // サーバーの掃除などでキャッシュファイルが消えていたら、その場で作り直す。
        // siteCache.idx.php が無いとプラグインのイベント登録が読めず、プラグインが一切動かない。
        // 作り直し（setSiteCache()）の中から getSettings() が呼ばれても、二重には作り直さない
        static $rebuilding = false;
        if (!$rebuilding && !is_file(MODX_CACHE_PATH . 'siteCache.idx.php') && is_writable(MODX_CACHE_PATH)) {
            $rebuilding = true;
            $this->setSiteCache($config);
            $rebuilding = false;
        }
        // basicConfig.php が無いと、「サイトのURL」と「管理画面の URL」の設定が効かない。
        // CLI では作らない（セッション名が分からず、早い返しを使わない設定になるため）
        if (!$rebuilding && PHP_SAPI !== 'cli' && !is_file(MODX_CACHE_PATH . 'basicConfig.php') && is_writable(MODX_CACHE_PATH)) {
            $rebuilding = true;
            $this->rebuildBasicConfig($config);
            $rebuilding = false;
        }
        if (is_file(MODX_CACHE_PATH . 'siteCache.idx.php')) {
            include_once(MODX_CACHE_PATH . 'siteCache.idx.php');
        }

        $this->config = $this->fillSpecialPages($this->config);

        $this->webUserConfig = $this->getWebUserConfig();
        $this->config = array_replace($this->config, $this->webUserConfig);
        $this->userConfig = $this->getUserConfig();
        foreach ($this->userConfig as $k => $v) {
            $this->config[$k] = $v;
        }

        $this->config = $this->expandBasePath($this->config);
        if ($this->lastInstallTime) {
            $this->config['lastInstallTime'] = $this->lastInstallTime;
        }
        if ($this->config('legacy_cache')) {
            $this->setAliasListing();
        }
        $this->deferSnippetCache();

        if ($this->config('disable_cache_at_login') && $this->isFrontEnd() && $this->isLoggedIn('mgr')) {
            $this->config['cache_type'] = 0;
            $GLOBALS['cache_type'] = 0;
        }

        $this->invokeEvent('OnGetConfig');
        return $this->config;
    }

    // 実行時に決まる値を重ねる（DB の値より勝つ）
    private function applyRuntimeValues(array $settings): array
    {
        $settings['base_path'] = MODX_BASE_PATH;
        $settings['core_path'] = MODX_CORE_PATH;
        if (defined('MODX_BASE_URL')) {
            $settings['base_url'] = MODX_BASE_URL;
        }
        if (defined('MODX_SITE_URL')) {
            $settings['site_url'] = MODX_SITE_URL;
        }
        return $settings;
    }

    private function fillSpecialPages(array $settings): array
    {
        if (empty($settings['error_page'])) {
            $settings['error_page'] = $settings['start_page'] ?? null;
        }
        if (empty($settings['unauthorized_page'])) {
            $settings['unauthorized_page'] = $settings['error_page'];
        }
        return $settings;
    }

    private function expandBasePath(array $settings): array
    {
        foreach (['filemanager_path', 'rb_base_dir'] as $key) {
            if (isset($settings[$key]) && is_string($settings[$key])) {
                $settings[$key] = str_replace('[(base_path)]', MODX_BASE_PATH, $settings[$key]);
            }
        }
        return $settings;
    }

    /**
     * 読み込んだあとで DB のサイトの設定を読み直したとき（キャッシュの作り直し）に、値を合わせる。
     * config を置き換えるのは、前に読んだ値から変わった項目だけ。利用者ごとの設定と、setConfig() などで
     * この要求が変えた値は残す。利用者ごとの設定がある項目は、サイトの値が変わっても利用者の値のまま
     *
     * @param array $stored system_settings の全部の行（名前 => 値）
     */
    public function refreshSettings(array $stored): void
    {
        $resolve = function (array $settings): array {
            return $this->expandBasePath($this->fillSpecialPages($this->applyRuntimeValues($settings)));
        };
        $previous = $this->systemConfig ? $resolve($this->systemConfig) : [];
        $this->systemConfig = array_merge($this->defaultSettings(), $stored);
        $userSettings = array_replace($this->webUserConfig, (array) $this->userConfig);

        foreach ($resolve($this->systemConfig) as $key => $value) {
            if (array_key_exists($key, $userSettings)) {
                continue;
            }
            if (array_key_exists($key, $previous) && $previous[$key] === $value) {
                continue;
            }
            $this->config[$key] = $value;
        }
    }

    private function getWebUserConfig(): array
    {
        $uid = $this->getLoginUserID('web');
        if (!$uid) {
            return [];
        }
        $result = db()->select(
            'setting_name, setting_value',
            '[+prefix+]web_user_settings',
            where('webuser', '=', $uid)
        );

        if (!$result) {
            return [];
        }

        $config = [];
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

        if ($this->session('mgrValidated') || postv()) {
            $this->config['cache_type'] = '1';
            $GLOBALS['cache_type'] = 1;
        }

        if ($this->config('cache_type') == 2 && $this->http_status_code != 404) {
            $this->documentGenerated = 1;
            return '';
        }

        $row = $this->findPageCache($this->pageCacheKey());
        $ttl = (int) $this->config('cache_ttl');
        if (!$row || (string) $row['content'] === '' || ($ttl && $row['created_at'] + $ttl < request_time())) {
            $this->documentGenerated = 1;
            return '';
        }
        $docObj = unserialize($row['document'], ['allowed_classes' => false]);
        $this->documentGenerated = 0;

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
        return $row['content'];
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
        require_once MODX_CORE_PATH . 'draft_adoption.class.inc.php';
        $draft_ids = EvoDraftAdoption::adoptDue($timeNow);

        $pub_ids = $this->applyDueDocuments('published=1, publishedon=pub_date', $publishWhere);
        $unpub_ids = $this->applyDueDocuments('published=0, publishedon=0', $unpublishWhere);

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

    /**
     * 時刻の来た予約の文書を更新し、この要求が変えた文書の ID を返す。
     * 条件つきの UPDATE で 1 件ずつ変えるので、同時に来たほかの要求が先に変えた文書は含まない（イベントを重ねて出さない）
     */
    private function applyDueDocuments(string $set, string $where): array
    {
        $ids = [];
        foreach (db()->run("SELECT id FROM [+prefix+]site_content WHERE {$where}") as $row) {
            if (db()->run("UPDATE [+prefix+]site_content SET {$set} WHERE id=? AND {$where}", [$row['id']]) === 1) {
                $ids[] = $row['id'];
            }
        }
        return $ids;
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
