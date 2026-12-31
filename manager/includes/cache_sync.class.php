<?php
// cache & synchronise class

require_once __DIR__ . '/filesystem.class.inc.php';
require_once __DIR__ . '/publish_schedule.class.inc.php';
require_once __DIR__ . '/element_properties.class.inc.php';

class synccache
{
    public $cachePath;
    public $showReport;
    public $aliases = [];
    public $parents = [];
    public $target;
    public $config = [];
    public $cacheRefreshTime;

    private $current_time;
    private $purgeFailures = [];
    private $previous_refresh_time = null;

    // 前の反映の時刻として使う、いちばん古い時刻。これより前の予約の日時は無いので、時刻の来た予約をすべて数える
    const REFLECT_ALL_DUE = 1;

    // サイトキャッシュのファイル。先に消さず、buildCache()・publishBasicConfig() が新しい内容で置き換える。
    // 消してから作ると、そのあいだに来た要求も作り直しを始め、プラグインのイベントや予約の時刻も読めない
    const SITE_CACHE_FILES = [
        'config.siteCache.idx.php',
        'siteCache.idx.php',
        'aliasListing.siteCache.idx.php',
        'documentMap.siteCache.idx.php',
        'plugin.siteCache.idx.php',
        'basicConfig.php',
        '.htaccess',
    ];

    // 一時ファイル（TEMP_FILE_PATTERN）を、途中で落ちた要求の残りとみなして消すまでの秒数
    const ABANDONED_TEMP_SECONDS = 3600;

    // tempnam() で作る一時ファイル。tmp は saveToFile()、bkt（bktemp）と dum（dump）はバックアップのダウンロード（Windows では先頭の 3 文字だけが使われる）
    const TEMP_FILE_PATTERN = '@^(tmp|bkt|dum)[^/]*$@';

    public function __construct()
    {
        if (!$this->target) {
            $this->target = 'pagecache,sitecache';
        }
        if (defined('MODX_CACHE_PATH')) {
            $this->cachePath = MODX_CACHE_PATH;
        }

        $this->current_time = request_time();
    }

    public function setConfig($config)
    {
        $this->config = $config;
    }

    public function setTarget($target)
    {
        $this->target = $target;
    }

    public function setCachepath($path)
    {
        $this->cachePath = rtrim($path, '/') . '/';
    }

    public function setReport($bool)
    {
        $this->showReport = $bool;
    }

    private function getParents($id, $path = '')
    { // modx:returns child's parent
        if (empty($this->aliases)) {
            $qh = db()->select(
                "id, IF(alias='', id, alias) AS alias, parent",
                '[+prefix+]site_content',
                'deleted=0 and isfolder=1'
            );
            if ($qh && db()->count($qh)) {
                while ($row = db()->getRow($qh)) {
                    $this->aliases[$row['id']] = $row['alias'];
                    $this->parents[$row['id']] = $row['parent'];
                }
            }
        }

        if (!isset($this->aliases[$id])) {
            return $path;
        }

        if ($path === '') {
            return $this->getParents($this->parents[$id], $this->aliases[$id]);
        }

        return $this->getParents(
            $this->parents[$id],
            sprintf(
                '%s/%s',
                $this->aliases[$id],
                $path
            )
        );
    }

    public function emptyCache()
    {
        global $modx;

        $instance_name = '';
        if (is_object($modx)) {
            $instance_name = get_class($modx);
        }
        if (strtolower($instance_name) !== 'documentparser') {
            global $modx;
        }

        // サイトキャッシュ（config.siteCache.idx.php）を作る前に更新時刻を進める。
        // 後にすると、キャッシュに 1 回前の時刻が残り、条件付き GET（ETag / Last-Modified）が古い内容に 304 を返す
        $this->recent_update();

        $deletedRows = EvoPageCache::clear($this->showReport == true);
        if (strpos($this->target, 'pagecache') !== false) {
            $result = $this->purgeCacheFiles() ?: [0, 0, []];
            $result[0] += $deletedRows;
            $result[1] += $deletedRows;
        }
        if (strpos($this->target, 'sitecache') !== false) {
            $this->purgeCacheFiles('siteCache');
            $this->buildCache();
        }
        $this->publishBasicConfig();

        // 消せなかったファイルは、消去 1 回につき 1 件だけログに残す（消去は止めない）
        if ($this->purgeFailures) {
            evo()->logEvent(0, 2, 'Some cache files could not be deleted.', 'Cache clear', [
                'count' => count($this->purgeFailures),
                'paths' => array_slice($this->purgeFailures, 0, 5),
            ]);
            $this->purgeFailures = [];
        }

        if (!isset($result) || $this->showReport != true) {
            return;
        }
        $this->showReport($result);
    }

    private function purgeCacheFiles($target = 'pageCache')
    {
        if (!defined('MODX_BASE_PATH') || !strlen(MODX_BASE_PATH)) {
            return false;
        }
        if (strpos($this->cachePath, MODX_BASE_PATH) !== 0) {
            return false;
        }

        if ($target === 'pageCache') {
            $pattern = '@\.pageCache\.php$@';
        } else {
            $pattern = '@\.*$@';
        }

        $files = $this->getFileList($this->cachePath, $pattern);
        $files = array_reverse($files);

        $filesincache = ($files && $files[0] !== $pattern) ? count($files) : 0;

        if (!$filesincache) {
            return [0, 0, []];
        }
        $deletedfiles = [];
        $failures = [];
        $cachedir_len = strlen($this->cachePath);
        while ($file_path = array_shift($files)) {
            $name = substr($file_path, $cachedir_len);
            if (in_array($name, $deletedfiles)) {
                continue;
            }
            if (in_array($name, self::SITE_CACHE_FILES, true) || $this->isBeingWritten($file_path, $name)) {
                continue;
            }
            $rs = null;
            if (is_dir($file_path)) {
                $rs = Filesystem::deleteTree($file_path, $failures);
            } elseif (is_file($file_path)) {
                $rs = Filesystem::unlinkIfExists($file_path, $reason);
                if (!$rs) {
                    $failures[$file_path] = $reason;
                }
            }
            if ($rs) {
                $deletedfiles[] = $name;
            }
        }
        $this->purgeFailures = array_merge($this->purgeFailures, array_keys($failures));
        return [$filesincache, count($deletedfiles), $deletedfiles];
    }

    // 別の要求が書いている途中の一時ファイルか。消すと、その要求の rename() や読み出しが失敗する
    private function isBeingWritten($path, $name)
    {
        if (!preg_match(self::TEMP_FILE_PATTERN, $name) || !is_file($path)) {
            return false;
        }
        // 調べるあいだに rename() で無くなることがある（そのときは消すものが無い）
        $mtime = @filemtime($path);
        return $mtime === false || time() - self::ABANDONED_TEMP_SECONDS < $mtime;
    }

    public function showReport($info)
    {
        [$filesincache, $deletedfilesincache, $deletedfiles] = $info;
        // finished cache stuff.
        if (0 < $filesincache) {
            echo sprintf(lang('refresh_cache'), $filesincache, $deletedfilesincache);
        } else {
            echo '<p>削除対象のページキャッシュはありません。</p>';
        }

        if (!$deletedfiles) {
            return;
        }
        echo sprintf('<p>%s</p><ul style="margin-bottom:1em;">', lang('cache_files_deleted'));
        foreach ($deletedfiles as $i => $deletedfile) {
            echo sprintf('<li>%s</li>', $deletedfile);
        }
        echo '</ul>';
    }

    private function recent_update()
    {
        $f = [
            'setting_value' => $this->current_time,
            'setting_name' => 'recent_update'
        ];
        $rs = db()->select(
            'setting_name,setting_value',
            '[+prefix+]system_settings',
            "setting_name='recent_update'"
        );
        if (db()->count($rs)) {
            db()->update($f, '[+prefix+]system_settings', "setting_name='recent_update'");
        } else {
            db()->insert($f, '[+prefix+]system_settings');
        }
        // 読み込み済みの設定も合わせる（このあと書くキャッシュが DB と同じ時刻になるように）
        evo()->config['recent_update'] = $this->current_time;
        if ($this->config) {
            $this->config['recent_update'] = $this->current_time;
        }
    }

    public function publishBasicConfig()
    {
        $this->recent_update();
        $config = $this->_get_settings();

        $content = [];
        $content[] = '<?php';
        $content[] = sprintf(
            '$recent_update = %s; // %s',
            (int) $this->current_time,
            date('Y-m-d H:i:s', (int) $this->current_time)
        );

        $cacheRefreshTime = $this->getCacheRefreshTime();
        $content[] = sprintf(
            '$cacheRefreshTime = %s; // %s',
            (int) $cacheRefreshTime,
            date('Y-m-d H:i:s', (int) $cacheRefreshTime)
        );

        // index.php の早い返し（フルページキャッシュと条件付き GET）は、セッション名が無いとログイン中の人を見分けられない。
        // 名前が分からないときは早い返しを使う設定を書かず、通常の処理に回す
        $session_name = $this->getSessionName();
        if ($session_name !== '') {
            $content[] = sprintf('$site_sessionname = %s;', var_export($session_name, true));
            $content[] = sprintf('$cache_type = %s;', (int) evo()->systemConfig('cache_type', 1));
            // 早い返しが session_start() の前に渡す、セッションの cookie の属性。secure は接続ごとに決まるので含めない。
            // path は書き出さず、早い返しは今までどおり php.ini の既定（/）にする
            $cookie_params = init::session_cookie_params();
            unset($cookie_params['path']);
            $content[] = sprintf(
                '$site_cookie_params = [%s];',
                implode(', ', array_map(
                    static function ($key, $value) {
                        return var_export($key, true) . ' => ' . var_export($value, true);
                    },
                    array_keys($cookie_params),
                    $cookie_params
                ))
            );
            if (evo()->systemConfig('conditional_get')) {
                $content[] = sprintf(
                    '$conditional_get = %s;',
                    var_export((string) evo()->systemConfig('conditional_get'), true)
                );
            }
        } elseif (evo()->systemConfig('cache_type', 1) == 2 || evo()->systemConfig('conditional_get')) {
            evo()->logEvent(
                0,
                2,
                'The session name is unknown, so the full page cache and the conditional GET are disabled'
                . ' until the cache is rebuilt from the web (e.g. "Refresh site" in the manager).',
                'Cache'
            );
        }

        $content[] = sprintf(
            '$site_status = %s;',
            (int) evo()->systemConfig('site_status', 1)
        );
        $content[] = sprintf('$api_enabled = %d;', (int) evo()->systemConfig('api_enabled', 0));
        $content[] = sprintf(
            '$error_reporting = %s;',
            var_export((string) evo()->systemConfig('error_reporting', 1), true)
        );

        // 書き出したときのコードの版（index.php のフルページキャッシュの早い返しが、コードの版と照らす）
        $versionFile = MODX_BASE_PATH . 'manager/includes/version.inc.php';
        if (is_file($versionFile)) {
            include $versionFile;
            if (!empty($modx_version) && is_string($modx_version)) {
                $content[] = sprintf('$cache_version = %s;', var_export($modx_version, true));
            }
        }

        // サイトのURL（init::fixed_site_url() が、パーサより前にこの行を読む）。
        // URL の決定にパスは使わないので、スキーム・ホスト・ポートだけを書く（パスの文字でエスケープが入らないように）
        $fixed_site_url = init::normalize_site_url(array_get($config, 'fixed_site_url', ''));
        if ($fixed_site_url !== '') {
            $content[] = sprintf('$fixed_site_url = %s;', var_export($fixed_site_url, true));
        }

        // 管理画面の URL の名前（index.php の振り分けと init::manager_url_name() が、この行を読む）。
        // 変えていないサイトには書かず、index.php が振り分けのためのファイルを読まないようにする
        require_once __DIR__ . '/manager_url.inc.php';
        $manager_url_name = EvoManagerUrl::resolveName(null, array_get($config, 'manager_url_name'), MODX_BASE_PATH);
        if ($manager_url_name !== EvoManagerUrl::DEFAULT_NAME) {
            $content[] = sprintf('$manager_url_name = %s;', var_export($manager_url_name, true));
        }

        $base_url = array_get($config, 'base_url');
        if ($base_url && strpos($base_url, '[(') === false) {
            $content[] = sprintf(
                '$base_url = %s;',
                var_export((string) $base_url, true)
            );
        }

        if (!evo()->saveToFile($this->cachePath . 'basicConfig.php', implode("\n", $content))) {
            exit_with_error(sprintf('Cannot open file (%sbasicConfig.php)', $this->cachePath));
        }
    }

    /**
     * セッション名。CLI では、今ある basicConfig.php の値を引き継ぐ。分からなければ空文字。
     * 名前は Web サーバーから見たパスで決まるため、CLI では計算しない（コンテナの中と外などでパスが違うことがある）
     */
    private function getSessionName()
    {
        if (PHP_SAPI !== 'cli') {
            return cms_session_name();
        }

        // include すると、あとの include_once が読み込まなくなるので、該当の行だけを読む
        $path = $this->cachePath . 'basicConfig.php';
        if (
            is_file($path)
            && preg_match('/^\$site_sessionname = \'([^\'\\\\]+)\';$/m', (string) file_get_contents($path), $m)
        ) {
            return $m[1];
        }
        return '';
    }

    public function setCacheRefreshTime($unixtime)
    {
        $this->cacheRefreshTime = $unixtime;
    }

    /**
     * 前の反映の時刻を当てにできないとき（アップデート・マイグレーションのあと）に、作り直しの前に呼ぶ。
     * 時刻の来た予約はどれも反映されていないものとして数え、残っていれば次のリクエストで反映させる
     */
    public function reflectDueSchedules()
    {
        $this->previous_refresh_time = self::REFLECT_ALL_DUE;
    }

    /**
     * キャッシュを作り直さずに保存したあと、予約の反映の時刻が今より早くなるときだけ basicConfig.php を書き直す
     */
    public function publishSoonerRefreshTime()
    {
        $next = $this->getCacheRefreshTime();
        $current = (int) $this->previousRefreshTime();
        if (!$next || ($current && $current <= $next)) {
            return;
        }
        $this->publishBasicConfig();
    }

    /**
     * 次に予約を反映する時刻。updatePublishStatus() はこの時刻を過ぎた最初のリクエストで反映する。
     * 時刻の来た予約がまだ反映されていなければ、その時刻（過去）を返し、次のリクエストで反映させる
     */
    private function getCacheRefreshTime()
    {
        $due = $this->dueRefreshTime();
        if ($due) {
            return $due;
        }

        $time = [(int) $this->cacheRefreshTime];
        foreach ($this->scheduleColumns() as [$table, $field, $where]) {
            $time[] = (int) $this->minTime(
                $table,
                $field,
                sprintf('%s AND %d < %s', $where, $this->current_time, $field)
            );
        }

        $time = array_filter($time, function ($v) {
            return $this->current_time < $v;
        });

        return $time ? min($time) : 0;
    }

    /**
     * 前のキャッシュに書いた反映の時刻を過ぎていて、そのあとに時刻が来た予約が反映されていなければ、その時刻を返す。
     * 前の反映の時刻より前の日付だけが残る文書（非公開にした文書の古い公開日など）は数えない
     */
    private function dueRefreshTime()
    {
        $previous = (int) $this->previousRefreshTime();
        if ($previous <= 0 || $this->current_time < $previous) {
            return 0;
        }

        foreach ($this->scheduleColumns() as [$table, $field, $where]) {
            $pending = $this->minTime(
                $table,
                $field,
                sprintf('%s AND %d <= %s AND %s <= %d', $where, $previous, $field, $field, $this->current_time)
            );
            if ($pending) {
                return $previous;
            }
        }
        return 0;
    }

    /**
     * 前のキャッシュに書いた反映の時刻。reflectDueSchedules() を呼んであれば、その値。読み込み済みなら DocumentParser の値を使う。
     * updatePublishStatus() は反映を済ませたあとに 0 にするので、反映の直後の作り直しでは引き継がない
     */
    private function previousRefreshTime()
    {
        if ($this->previous_refresh_time !== null) {
            return $this->previous_refresh_time;
        }
        if (isset(evo()->cacheRefreshTime) && evo()->cacheRefreshTime !== '') {
            return evo()->cacheRefreshTime;
        }

        // include すると、あとの include_once が読み込まなくなるので、該当の行だけを読む
        $path = $this->cachePath . 'basicConfig.php';
        $this->previous_refresh_time = 0;
        if (
            is_file($path)
            && preg_match('/^\$cacheRefreshTime = (\d+);/m', (string) file_get_contents($path), $m)
        ) {
            $this->previous_refresh_time = (int) $m[1];
        }
        return $this->previous_refresh_time;
    }

    /**
     * 予約の列（EvoPublishSchedule::columns()）。アップデートの前（ファイルだけを入れ替えた状態）に呼ばれると
     * 下書きの表や、チャンクの予約の列（1.0.6J より後に追加）がまだ無いので、無いものは除く。
     * アップデートの最後のキャッシュの消去で計算し直す
     */
    private function scheduleColumns(): array
    {
        return array_filter(EvoPublishSchedule::columns($this->current_time), static function (array $column): bool {
            [$table, $field] = $column;
            return $table === 'site_content' || db()->fieldExists($field, "[+prefix+]{$table}");
        });
    }

    private function minTime($table_name, $field_name, $where)
    {
        $rs = db()->select(
            sprintf('MIN(%s) AS result', $field_name),
            '[+prefix+]' . $table_name,
            $where
        );
        if (!$rs) {
            return 0;
        }
        return db()->getValue($rs);
    }

    /**
     * build siteCache file
     * @return boolean success
     */
    public function buildCache()
    {
        global $modx;

        // invoke OnBeforeCacheUpdate event
        evo()->invokeEvent('OnBeforeCacheUpdate');

        $config = $this->_get_settings(); // get settings
        $this->cache_put_contents('config.siteCache.idx.php', $config);

        $content = "<?php\n";
        $content .= "if(!defined('MODX_BASE_PATH') || strpos(str_replace('\\\\','/',__FILE__), MODX_BASE_PATH)!==0) exit;\n";
        $content .= $this->_get_events();   // WRITE system event triggers
        $content .= "\n";
        $content = str_replace(["\x0d\x0a", "\x0a", "\x0d"], "\x0a", $content);


        if (!evo()->saveToFile($this->cachePath . 'siteCache.idx.php', $content)) {
            exit_with_error(sprintf('siteCache.idx.php - %s', lang('file_not_saved')));
        }

        $legacy_cache = evo()->systemConfig('legacy_cache');
        if ($legacy_cache) {
            $this->_legacy_cache();
        }
        $this->cache_put_contents('aliasListing.siteCache.idx.php', $legacy_cache ? $modx->aliasListing : []);
        $this->cache_put_contents('documentMap.siteCache.idx.php', $legacy_cache ? $modx->documentMap : []);
        $this->reloadChunks();
        $this->reloadSnippets();
        $this->cache_put_contents('plugin.siteCache.idx.php', $this->_get_plugins());

        evo()->saveToFile($this->cachePath . '.htaccess', "order deny,allow\ndeny from all\n");

        // invoke OnCacheUpdate event
        evo()->invokeEvent('OnCacheUpdate');

        return true;
    }

    private function cache_put_contents($filename, $content)
    {
        if (!$content) {
            // 書くものが無ければ、前の内容を残さない
            if (!Filesystem::unlinkIfExists($this->cachePath . $filename)) {
                $this->purgeFailures[] = $this->cachePath . $filename;
            }
            return;
        }
        if (is_array($content)) {
            $content = var_export($content, 'true');
            if (strpos($filename, 'documentMap') !== false) {
                $content = str_replace(
                    ["\n", '),'],
                    ['', "),\n"],
                    $content
                );
            }
            $content = sprintf("<?php \n return %s;", $content);
            if (strpos($filename, 'documentMap') !== false) {
                $content = str_replace('return array (', "return array (\n", $content);
            }
        }

        $cache_path = $this->cachePath . $filename;

        if (evo()->saveToFile($cache_path, $content)) {
            return;
        }

        if (PHP_SAPI === 'cli' || !defined('IN_MANAGER_MODE')) {
            exit_with_error(sprintf('%s - %s', $cache_path, lang('file_not_saved')));
        }

        header('Content-Type: text/html; charset=' . evo()->config('modx_charset', 'utf-8'));
        echo manager_theme_stylesheets();
        exit(sprintf(
            '<div class="section"><div class="sectionBody">%s - %s</div></div>',
            $cache_path,
            lang('file_not_saved')
        ));
    }

    /**
     * ファイルに書き出すサイトの設定。読み直した値は DocumentParser にも知らせる。
     * この作り直しの判断（legacy_cache など）は、利用者ごとの設定に左右されないように systemConfig() で読む
     */
    private function _get_settings()
    {
        if ($this->config) {
            return $this->config;
        }

        $rs = db()->select('setting_name,setting_value', '[+prefix+]system_settings');
        $config = [];
        while ($row = db()->getRow($rs)) {
            $config[$row['setting_name']] = $row['setting_value'];
        }
        evo()->refreshSettings($config);
        return $config;
    }

    private function _legacy_cache()
    {
        global $modx;

        $rs = db()->select(
            "IF(alias='', id, alias) AS alias, id, parent, isfolder",
            '[+prefix+]site_content',
            'deleted=0',
            'parent, menuindex'
        );
        $modx->aliasListing = [];
        $modx->documentMap = [];
        while ($row = db()->getRow($rs)) {
            $modx->aliasListing[$row['id']] = [
                'id' => $row['id'],
                'alias' => $row['alias'],
                'path' => $this->alias_path($row['parent']),
                'parent' => $row['parent'],
                'isfolder' => $row['isfolder']
            ];
            $modx->documentMap[] = [$row['parent'] => $row['id']];
        }
    }

    private function alias_path($parent_id)
    {
        if (!evo()->systemConfig('friendly_urls')) {
            return $parent_id;
        }
        if (evo()->systemConfig('use_alias_path')) {
            return $this->getParents($parent_id);
        }
        return '';
    }

    // チャンクとスニペットは要求ごとに DB から読む（ファイルには書き出さない）。この要求の残りの処理が、消去の前の中身を使わないように読み直す
    private function reloadChunks()
    {
        global $modx;

        // published 列はアップデーターで足す（1.0.6J 以前の DB には無い）。DB の更新前でも動くよう、列を指定せずに読む
        $rs = db()->select('*', '[+prefix+]site_htmlsnippets');
        $modx->chunkCache = [];
        while ($row = db()->getRow($rs)) {
            if ((string) ($row['published'] ?? 1) !== '1') {
                continue;
            }
            $modx->chunkCache[$row['name']] = $row['snippet'];
        }
    }

    private function reloadSnippets()
    {
        global $modx;

        $modx->snippetCache = [];
        $modx->setSnippetCache();
    }

    private function _get_plugins()
    {
        global $modx;

        // error_reporting 列はアップデーターで足す。DB の更新前でも動くよう、列を指定せずに読む
        $rs = db()->select(
            '*',
            '[+prefix+]site_plugins',
            'disabled=0'
        );
        $modx->pluginCache = [];
        while ($row = db()->getRow($rs)) {
            $name = db()->escape($row['name']);
            require_once MODX_CORE_PATH . 'element_body.class.inc.php';
            $modx->pluginCache[$name] = EvoElementBody::code('plugin', $row);
            $modx->pluginCache[$name . 'Props'] = EvoElementProperties::runtimeValues($row);
            $modx->pluginCache[$name . 'ErrorReporting'] = $row['error_reporting'] ?? EvoErrorReporting::INHERIT;
        }
        return $modx->pluginCache;
    }

    private function _get_events()
    {
        $rs = db()->select(
            'sysevt.name as `evtname`, plugs.name as plgname',
            [
                '[+prefix+]system_eventnames sysevt',
                'INNER JOIN [+prefix+]site_plugin_events pe ON pe.evtid = sysevt.id',
                'INNER JOIN [+prefix+]site_plugins plugs ON plugs.id = pe.pluginid'
            ],
            'plugs.disabled=0',
            'sysevt.name,pe.priority'
        );
        $_ = ['$e = &$this->pluginEvent;'];
        $events = [];
        while ($row = db()->getRow($rs)) {
            $evtname = $row['evtname'];
            if (!isset($events[$evtname])) {
                $events[$evtname] = [$row['plgname']];
            } else {
                $events[$evtname][] = $row['plgname'];
            }
        }
        foreach ($events as $evtname => $pluginnames) {
            $_[] = sprintf(
                "\$e['%s'] = array('%s');",
                $evtname,
                implode(
                    "','",
                    str_replace(
                        ["\\", "'"],
                        ["\\\\", "\\'"],
                        $pluginnames
                    )
                )
            );
        }
        return implode("\n", $_) . "\n";
    }

    private function getFileList($dir, $pattern = '@\.*$@')
    {
        $dir = rtrim($dir, '/');
        if ($dir === '' || !is_dir($dir)) {
            return [];
        }

        $flags = FilesystemIterator::SKIP_DOTS | FilesystemIterator::CURRENT_AS_FILEINFO;

        try {
            $iterator = new RecursiveIteratorIterator(
                new RecursiveDirectoryIterator($dir, $flags),
                RecursiveIteratorIterator::SELF_FIRST,
                // 一覧を取るあいだに、別の要求の消去がフォルダーを消すことがある
                RecursiveIteratorIterator::CATCH_GET_CHILD
            );
        } catch (UnexpectedValueException $exception) {
            return [];
        }

        $list = [];
        foreach ($iterator as $fileInfo) {
            $path = $fileInfo->getPathname();
            if ($fileInfo->isDir()) {
                $list[] = $path;
                continue;
            }

            if (preg_match($pattern, $path)) {
                $list[] = $path;
            }
        }

        return $list;
    }
}
