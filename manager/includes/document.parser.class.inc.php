<?php

/**
 * MODX Document Parser
 * Function: This class contains the main document parsing functions
 *
 */

require_once(__DIR__ . '/initialize.inc.php');
if (is_file(MODX_BASE_PATH . 'assets/helpers.php')) {
    require_once(MODX_BASE_PATH . 'assets/helpers.php');
}
require_once(__DIR__ . '/system.event.class.inc.php');
require_once(__DIR__ . '/logger.class.php');
require_once MODX_CORE_PATH . 'error_reporting.class.inc.php';
require_once(__DIR__ . '/traits/document.parser.subparser.trait.php');

class DocumentParser
{
    use DocumentParserSubParserTrait;

    // ページのキャッシュのファイルの先頭に置く終了の行（直接開かれたときに中身を出さない）。index.php の早い返しも同じ文字列で照合する
    const PAGE_CACHE_GUARD = '<?php header("HTTP/1.0 404 Not Found");exit; ?>';
    public $version;
    public $db; // db object
    public $event, $Event; // event object
    public $pluginEvent = [];
    public $config = [];
    public $userConfig = [];
    // 利用者ごとの設定を重ねる前のシステム設定（getSettings()。systemConfig() で読む）
    private $systemConfig = [];
    public $rs;
    public $result;
    public $sql;
    public $table_prefix;
    public $debug;
    public $q;
    public $documentIdentifier;
    public $documentGenerated;
    public $documentContent;
    public $documentOutput;
    public $tstart;
    public $mstart;
    public $maxParserPasses;
    public $documentObject = [];
    public $templateObject = [];
    public $snippetObjects = [];
    public $moduleObject = [];
    public $export;
    public $stopOnNotice;
    public $executedQueries;
    public $queryTime;
    public $currentSnippet;
    public $currentSnippetCode;
    /** 動かさなかった要素（キーは種類と名前。値は満たさなかったバージョンの要件で、読めないときは空の配列。refuseElement() が 1 回の要求で 1 件だけ記録するための控え） */
    private $refusedElements = [];
    public $aliases;
    public $entrypage;
    public $dumpSQL;
    public $dumpSnippets;
    public $dumpPlugins;
    public $dumpSnippetsCode = [];
    public $chunkCache;
    public $snippetCache;
    public $contentTypes; // 以前のキャッシュ（siteCache.idx.php）が代入するため宣言を残す
    public $dumpSQLCode = [];
    public $ph;
    public $placeholders = [];
    public $sjscripts = [];
    public $jscripts = [];
    public $loadedjscripts = [];
    public $documentMap = [];
    public $documentListing = [];
    public $forwards = 3;
    public $referenceListing;
    public $childrenList = [];
    public $safeMode;
    public $qs_hash;
    // qs_hash の元になった値。キャッシュの中に入れ、読むときに今のリクエストと照合する
    private $qs_source = '';
    public $cacheRefreshTime;
    public $error_reporting;
    public $http_status_code;
    public $decoded_request_uri;
    public $dbConfig;
    public $pluginCache;
    public $aliasListing = [];
    public $SystemAlertMsgQueque;
    public $uaType;
    public $functionLog = [];
    public $currentSnippetCall;
    public $currentErrorContext;
    /** @var OldFunctions */
    public $old;
    public $forwardedResponse = false; //sendForward() 経由の prepareResponse か（リクエストされた文書ではない）
    public $previewObject = ''; //プレビュー用の下書き（a=309 が置いたもの、または revision の内容）を保存
    public $snipLapCount;
    // parseDocumentSource() が周回ごとに、タグの解析の前にかける処理（preprocessPass() が上から順にかける）。
    // 'marker' が書かれているときだけ、'args' を付けて次のどちらかを呼ぶ
    // - 'apply': 周回でかける処理
    // - 'forecast': 差し込む値に次の周回で起きることを、parsableTags() が予想するときの処理。副作用が無いものだけを書く。
    //   条件分岐は、条件の評価でスニペットなどが動くので評価しない。どの枝が残るか分からないので、中のタグは数えない
    private const PASS_PREPROCESSES = [
        [
            'marker' => '<@IF',
            'apply' => 'mergeConditionalTagsContent',
            'forecast' => 'withoutConditionalTagsContent',
            'args' => [],
        ],
        [
            'marker' => '<!--@IF',
            'apply' => 'mergeConditionalTagsContent',
            'forecast' => 'withoutConditionalTagsContent',
            'args' => [],
        ],
        [
            'marker' => '<!--@IGNORE:BEGIN-->',
            'apply' => 'ignoreCommentedTagsContent',
            'forecast' => 'ignoreCommentedTagsContent',
            'args' => [],
        ],
        [
            'marker' => '<!--@IGNORE-->',
            'apply' => 'ignoreCommentedTagsContent',
            'forecast' => 'ignoreCommentedTagsContent',
            'args' => ['<!--@IGNORE-->', '<!--@ENDIGNORE-->'],
        ],
        [
            'marker' => '<!--@MODX:',
            'apply' => 'mergeCommentedTagsContent',
            'forecast' => 'mergeCommentedTagsContent',
            'args' => [],
        ],
    ];
    // いま展開している途中の値（withExpansion() のキー => 警告に出す名前）と、警告を残した循環
    private $expanding = [];
    private $reportedExpansionCycles = [];
    // 解析の途中で、外から値を持ち込んだもの（タグから動かしたスニペット、チャンクのタグを含む値を差し込んだプレースホルダー）を、
    // 「名前?中身のハッシュ」で起きた順に控える。チャンクの循環を、これらを挟まない範囲で見るのに使う（withChunkExpansion()）
    private $expansionCrossings = [];
    // 展開している途中のチャンク（名前ごと）の、タグの解析を始めたときの $expansionCrossings の数
    private $chunkExpansionStarts = [];
    // 中のタグを解析せずに差し込んだ値（insertedValue()）。「タグ|値のハッシュ」=> ['label' => 警告に出す名前,
    // 'tags' => 値に書かれているタグ]
    private $insertedValues = [];
    // タグ => そのタグに今差し込んでいる値（$insertedValues のキー。タグの値が入れ替わると、前の値の分は外す）
    private $insertedKeys = [];
    public $chunkieCache;
    public $template_path;
    public $lastInstallTime;
    public $aliaslist = [];
    public $parentIds = [];
    public $aliasPath = [];
    public $tmpCache = [];
    public $docid;
    public $doc;
    public $uri_parent_dir;
    public $manager;
    public $user_allowed_docs;
    public $mail;
    public $table;
    public $sub;
    public $phpass;
    public $revision;
    public $revisionObject;
    public $filter;
    public $tvfilter;
    // sanitizeVars() が $_REQUEST を無害化したか。anyv() が返す値を同じく無害化するために見る
    public $requestSanitized = false;
    // 権限が無く転送したときの元の文書 id（sendUnauthorizedPage()）。ログインフォームの戻り先に使う
    public $unauthorizedDocumentId = 0;

    // getSettings() が site_timezone で上書きする前の PHP の時間帯（php.ini・config.inc.php・extra.config.php で決まったもの）
    public $serverTimezone = null;

    private $baseTime = ''; //タイムマシン(基本は現在時間)
    private $loggedMagicCalls = []; // __call() で記録済みのメソッド名（1 リクエストで 1 件にまとめる）
    private $settingsLoadStarted = false; // 設定の読み込みを始めたら true（config() からの再入と、失敗後の再試行を防ぐ）

    public function __get($property_name)
    {
        if (isset($this->config[$property_name])) {
            return $this->config[$property_name];
        }

        $this->logEvent(
            0,
            1,
            '$modx-&gt;{$property_name} is undefined property',
            'Call undefined property'
        );
        return '';
    }

    public function __call($method_name, $arguments)
    {
        $this->loadExtension('DeprecatedAPI');
        $is_deprecated = method_exists($this->old, $method_name);

        $this->loadSettingsIfEmpty();

        // 定義の無いメソッドは検出レベルに関係なく、非推奨のメソッドは検出レベル 2・99 のときだけ残す。
        // 1 リクエストの中では、同じメソッド名につき 1 件にまとめる
        $key = strtolower($method_name);
        $should_log = !$is_deprecated || 1 < (int)$this->config('error_reporting');
        if ($should_log && !isset($this->loggedMagicCalls[$key])) {
            $this->loggedMagicCalls[$key] = true;
            if ($is_deprecated) {
                $error_type = 1;
                $title = 'Call deprecated method';
                $msg = $this->htmlspecialchars("\$modx->{$method_name}() is deprecated function");
            } else {
                $error_type = 3;
                $title = 'Call undefined method';
                $msg = $this->htmlspecialchars("\$modx->{$method_name}() is undefined function");
            }
            $info = debug_backtrace(DEBUG_BACKTRACE_IGNORE_ARGS, 1);
            $m = [];
            $m[] = $msg;
            if ($this->currentSnippet) {
                $m[] = 'Snippet - ' . $this->currentSnippet;
            } elseif (!empty($this->event->activePlugin)) {
                $m[] = 'Plugin - ' . $this->event->activePlugin;
            }
            $m[] = $this->decoded_request_uri;
            $m[] = str_replace('\\', '/', $info[0]['file'] ?? '') . '(line:' . ($info[0]['line'] ?? '') . ')';
            $msg = implode('<br />', $m);
            $this->logEvent(0, $error_type, $msg, $title);
        }

        if ($is_deprecated) {
            return call_user_func_array([$this->old, $method_name], $arguments);
        }
        return '';
    }

    public function __construct()
    {
        if ($this->isLoggedIn()) {
            ini_set('display_errors', 1);
        }
        if (!defined('MODX_SETUP_PATH')) {
            // 種類で絞らずに受ける。E_NOTICE・E_DEPRECATED は phpError() が控えて PHP の標準の処理へ渡す
            set_error_handler([&$this, 'phpError']);
        }
        mb_internal_encoding('utf-8');
        $this->loadExtension('DBAPI'); // load DBAPI class
        $this->loadExtension('DocumentAPI');
        if ($this->isBackend()) {
            $this->loadExtension('ManagerAPI');
        }

        // events
        $this->event = new SystemEvent();
        $this->Event = &$this->event; //alias for backward compatibility
        $this->ph = &$this->placeholders;
        $this->docid = &$this->documentIdentifier;

        $this->maxParserPasses = 10; // max number of parser recursive loops or passes
        $this->debug = false;
        $this->dumpSQL = false;
        $this->dumpSnippets = false; // feed the parser the execution start time
        $this->dumpPlugins = false;
        $this->snipLapCount = 0;
        $this->stopOnNotice = false;
        $this->safeMode = false;
        // set track_errors ini variable
        ini_set('track_errors', '1');
        $this->error_reporting = 1;
        // Don't show PHP errors to the public
        if ($this->isLoggedIn()) {
            ini_set('display_errors', '1');
        } elseif (!defined('MODX_API_MODE')) {
            ini_set('display_errors', '0');
        }

        if (!isset($this->tstart)) {
            $this->tstart = serverv('REQUEST_TIME_FLOAT');
        }
        if (!isset($this->mstart)) {
            $this->mstart = memory_get_usage();
        }

        // Backwards compatibility: $modx->sub historically referenced the parser itself.
        // The alias creates a circular reference but is retained for legacy integrations.
        $this->sub = $this;
    }

    /*
     * loads an extension from the extenders folder
     *
     * @param $extname Extension name
     * @return bool or Object
     *
     */
    public function loadExtension($extname)
    {
        $extname = strtolower($extname);

        switch ($extname) {
            case 'dbapi': // Database API
            case 'managerapi': // Manager API
            case 'docapi': // Resource API
                require_once(MODX_CORE_PATH . "extenders/ex_" . $extname . ".php");
                return true;
            case 'revision':
            case 'phpass':
                require_once(MODX_CORE_PATH . "extenders/ex_" . $extname . ".php");
                return true;
            case 'documentapi': // Document API
                include_once(MODX_CORE_PATH . "extenders/ex_" . $extname . ".php");
                return true;
            case 'subparser':
                // The subparser helpers now live directly on the parser, but return true for legacy calls.
                return true;
            case 'modifiers': //Modfires
            case 'phx':
            case 'filter':
                // 設定を読む前に修飾子が使われたとき（index.php を API モードで読み込んだ外部スクリプトなど）は、
                // 部品を読み込む前に設定を読む。OnGetConfig のプラグインが修飾子を使っても、
                // 部品の読み込みの途中（$this->filter が未設定）で呼ばれないようにするため
                $this->loadSettingsIfEmpty();
                include_once(MODX_CORE_PATH . 'extenders/ex_modifiers.php');
                return true;
            case 'deprecatedapi':
                include_once(MODX_CORE_PATH . 'extenders/ex_deprecated.php');
                return '';
            case 'modxmailer': // PHPMailer
                include_once(MODX_CORE_PATH . 'extenders/ex_modxmailer.php');
                $this->mail = new MODxMailer;
                return true;
            case 'configmediation':
                include_once(MODX_CORE_PATH . 'extenders/ex_configmediation.php');
                return new CONFIG_MEDIATION($this);
            default:
                return false;
        }
    }

    /**
     * プレビューのリクエストか。管理画面にログイン中で、GET の mgr_preview（管理画面からのプレビュー）か revision（リビジョン）があるとき。
     * ログインしていなければ mgr_preview は無視し、通常どおりに扱う。
     * プレビューの内容はページキャッシュに混ぜない（読まない・書かない）ので、cache_type=0 にする判断に使う。
     */
    private function isPreviewRequest()
    {
        if (!$this->isLoggedIn()) {
            return false;
        }
        return $this->hasPreviewParam() || get_strvar('revision') !== '';
    }

    /**
     * GET の mgr_preview（管理画面からのプレビュー）があるか。
     * 値は、編集中の内容なら下書きのキー（32 桁の hex）、保存済みの内容なら 1。
     */
    private function hasPreviewParam()
    {
        return get_strvar('mgr_preview') !== '';
    }

    /**
     * mgr_preview が下書きのキーを指しているか（値が 1 以外）。1 は保存済みの内容のプレビューで、下書きは使わない。
     */
    private function hasPreviewDraftParam()
    {
        return $this->hasPreviewParam() && get_strvar('mgr_preview') !== '1';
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
        // 予約の公開・公開終了でキャッシュを消すと設定を読み直すので、切り替えをもう一度当てる
        $this->useDocCacheForQuery();

        $this->decoded_request_uri = urldecode(
            $this->treatRequestUri(request_uri())
        );
        $_ = ltrim(
            substr(request_uri(), 0, strrpos(request_uri(), '/')) . '/',
            '/'
        );
        if (strpos($_, '?') !== false) {
            $_ = substr($_, 0, strpos($_, '?'));
        }
        $this->uri_parent_dir = $_;

        if (serverv('REQUEST_METHOD') === 'POST' || $this->isPreviewRequest()) {
            $this->config['cache_type'] = 0;
            $GLOBALS['cache_type'] = 0;
        }

        $rs = $this->get_static_pages($this->decoded_request_uri);
        if ($rs === 'complete') {
            exit;
        }

        if (!$this->documentIdentifier) {
            $this->documentIdentifier = $this->getDocumentIdentifier(
                $this->decoded_request_uri
            );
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
        $docId = $this->getDBCache('docid_by_uri', $urlWithoutQuery);
        if ($docId) {
            return $docId;
        }

        $docId = $this->getIdFromAlias($this->_treatAliasPath($urlWithoutQuery));

        if (!$docId) {
            return 0;
        }

        $this->saveDBCache('docid_by_uri', $urlWithoutQuery, $docId);

        return $docId;
    }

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

    private function _treatAliasPath($q)
    {
        $pos = strrpos($q, '/');
        if ($pos) {
            $path = substr($q, 0, $pos);
            $alias = substr($q, $pos + 1);
        } else {
            $path = '';
            $alias = $q;
        }

        $prefix = $this->config('friendly_url_prefix');
        $suffix = $this->config('friendly_url_suffix');
        if ($prefix && strpos($q, $prefix) !== false) {
            $alias = preg_replace('@^' . preg_quote($prefix, '@') . '@', '', $alias);
        }
        if ($suffix && strpos($q, $suffix) !== false) {
            $alias = preg_replace('@' . preg_quote($suffix, '@') . '$@', '', $alias);
        }

        if ($pos) {
            return "{$path}/{$alias}";
        }

        return $alias;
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
                $_SERVER[$key] = $this->hsc($_SERVER[$key]);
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
        if (!$this->server('QUERY_STRING')) {
            return '';
        }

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
        // 同じファイル名になるリクエスト（/alias.html と /index.php?id=N など）は同じ値にする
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
        $content = $this->cleanUpMODXTags($content);
        $content = $this->rewriteUrls($content);

        if (strpos($content, '\{') !== false) {
            $content = $this->RecoveryEscapedTags($content);
        } elseif (strpos($content, '\[') !== false) {
            $content = $this->RecoveryEscapedTags($content);
        }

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
        $content = $this->normalizeSiteStartUrl($content);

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
                && !($this->config('cache_type') == 2 && ($this->doc('privateweb') || $this->isLoggedIn('web')))
                && !($this->config('cache_type') == 2 && serverv('REQUEST_METHOD', 'GET') !== 'GET')
            ) {
                // cache_type=2 のフルページキャッシュは閲覧者を区別せず配信されるため、
                // アクセス制御(privateweb)されたページと、ウェブ会員ログイン中のリクエストは保存しない。
                // 読む側は GET・HEAD で返すので、書く側は GET の応答だけを保存する(POST・PUT・DELETE などは保存しない)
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

                // 読む側が今のリクエストと照合する、元のクエリ（タイプ 1）・URL（タイプ 2）
                $cacheGuard = '';
                $cacheSource = '';
                switch ($this->config('cache_type')) {
                    case '1':
                        $cacheGuard = self::PAGE_CACHE_GUARD;
                        $cacheSource = 'qs:' . $this->qs_source . "\n";
                        $cacheContent = serialize($this->documentObject);
                        $cacheContent .= "<!--__MODxCacheSpliter__-->{$this->documentContent}";
                        $filename = "{$this->uri_parent_dir}docid_{$docid}{$this->qs_hash}";
                        break;
                    case '2':
                        $cacheGuard = self::PAGE_CACHE_GUARD;
                        $cacheSource = request_uri() . "\n";
                        $cacheContent = serialize($this->doc('contentType'));
                        $cacheContent .= "<!--__MODxCacheSpliter__-->{$this->documentOutput}";
                        $filename = hash('crc32b', request_uri());
                        break;
                }

                // エラーページは URL に関わらず 1 ファイルなので、元の URL は照合しない
                switch ($this->http_status_code) {
                    case '404':
                        $filename = 'error404';
                        $cacheSource = '';
                        break;
                    case '403':
                        $filename = 'error403';
                        $cacheSource = '';
                        break;
                    case '503':
                        $filename = 'error503';
                        $cacheSource = '';
                        break;
                }
                $cacheContent = $cacheGuard . $cacheSource . $cacheContent;

                $path = MODX_CACHE_PATH . $this->uaType;
                if ($this->config('cache_type') == 1) {
                    $path = MODX_CACHE_PATH . sprintf("%s/%s", $this->uaType, $this->uri_parent_dir);
                }
                if ($this->ensureDir($path)) {
                    $cacheFile = MODX_CACHE_PATH . sprintf('%s/%s.pageCache.php', $this->uaType, $filename);
                    if (!$this->saveToFile($cacheFile, $cacheContent)) {
                        $this->logEvent(0, 3, 'Failed to save page cache', 'Page cache', ['path' => $cacheFile]);
                    }
                } else {
                    $this->logEvent(0, 3, 'Failed to create cache directory', 'Page cache', ['path' => $path]);
                }
            }
            // Useful for example to external page counters/stats packages
            $this->invokeEvent('OnWebPageComplete');
            // end post processing
        } catch (Throwable $exception) {
            $this->logPostProcessThrowable($exception);
            throw $exception;
        }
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

    // MODX のタグの記号（[[ ]]・{{ }}・[* *] など）の間に空白を入れ、タグとして解析されないようにする。
    // 何度かけても結果は変わらない
    private static function breakTagDelimiters($value)
    {
        static $search = ['[[', ']]', '[!', '!]', '[*', '*]', '[(', ')]', '{{', '}}', '[+', '+]', '[~', '~]', '[^', '^]'];
        static $replace = null;
        if ($replace === null) {
            $replace = [];
            foreach ($search as $delimiter) {
                [$open, $close] = str_split($delimiter, 1);
                $replace[] = " {$open} {$close} ";
            }
        }

        return str_replace($search, $replace, $value);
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

    public function join($delim = ',', $array = [], $prefix = '')
    {
        foreach ($array as $i => $v) {
            $array[$i] = $prefix . trim($v);
        }
        return implode($delim, $array);
    }

    // "a, b,,c" => ['a','b','c']; drops anything that is not a plain column name
    private function columnNames($list)
    {
        return array_values(array_filter(
            array_map('trim', explode(',', (string)$list)),
            function ($v) {
                return preg_match('/^[a-z_][a-z0-9_]*$/i', $v) === 1;
            }
        ));
    }

    public function getMicroTime()
    {
        [$usec, $sec] = explode(' ', microtime());
        return ((float)$usec + (float)$sec);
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

    private function token_auth()
    {
        $authToken = get_strvar('auth_token');
        if (!$authToken) {
            return null;
        }
        if (!$this->db) {
            $this->loadExtension('DBAPI');
        }
        $rs = db()->select(
            'user',
            '[+prefix+]user_settings',
            [
                where('setting_name', '=', 'auth_token'),
                'AND',
                where('setting_value', '=', db()->escape($authToken))
            ]
        );
        if (!$rs) {
            return false;
        }
        $userid = db()->getValue($rs);
        // トークンに一致するユーザーがいなければ、セッションに触れる前に終える
        if (!$userid) {
            $this->recordLoginAttempt('invalid_token', 0, '');
            return false;
        }
        $user = $this->getUserINfo($userid);
        if (!$user) {
            $this->recordLoginAttempt('invalid_token', 0, '');
            return false;
        }

        // フォームのログインと同じ確かめ（ブロック・IP・曜日）を通らなければ、セッションを作らない
        $denial = managerLoginDenialReason($userid);
        if ($denial) {
            $this->recordLoginAttempt($denial, (int) $userid, (string) $user['username']);
            return false;
        }

        session_regenerate_id(true);

        $_SESSION['usertype'] = 'manager'; // user is a backend user

        // get permissions
        $_SESSION['mgrShortname'] = $user['username'];
        $_SESSION['mgrFullname'] = $user['fullname'];
        $_SESSION['mgrEmail'] = $user['email'];
        $_SESSION['mgrValidated'] = 1;
        $_SESSION['mgrInternalKey'] = $userid;
        $_SESSION['mgrFailedlogins'] = $user['failedlogincount'];
        $_SESSION['mgrLogincount'] = $user['logincount']; // login count
        $_SESSION['mgrRole'] = $user['role'];
        if (!$this->manager) {
            $this->loadExtension('ManagerAPI');
        }
        $_SESSION['mgrPermissions'] = $this->manager->getMgrPermissions($user['role']);
        // successful login so reset fail count and update key values
        db()->update(
            [
                'failedlogincount' => 0,
                'logincount' => $user['logincount'] + 1,
                'lastlogin' => $user['thislogin'],
                'thislogin' => request_time(),
                'sessionid' => session_id()
            ],
            $this->getFullTableName('user_attributes'),
            'internalKey=' . (int)$userid
        );

        $_SESSION['mgrLastlogin'] = request_time();
        // 表側のセッションの古い作成時刻を引き継がず、インストール前のセッション判定に切られないようにする
        $_SESSION['modx.session.created.time'] = request_time();
        $_SESSION['mgrDocgroups'] = $this->manager->getMgrDocgroups($userid);

        $_SESSION['modx.mgr.session.cookie.lifetime'] = get_strvar('rememberme')
            ? (int)($this->config['session.cookie.lifetime'] ?? 0)
            : 0
        ;
        setcookie(
            'modx_remember_manager',
            $user['username'],
            [
                'expires' => get_strvar('rememberme')
                    ? (int) strtotime('+1 month')
                    : request_time() - 3600,
                'path' => MODX_BASE_URL,
                'domain' => '',
                'secure' => init::is_ssl(),
                'httponly' => true,
                'samesite' => 'Lax' // クロスサイト保護に推奨
            ]
        );

        $this->recordLoginAttempt('auth_token', (int) $userid, (string) $user['username']);

        if ($this->hasPermission('remove_locks')) {
            $this->manager->remove_locks();
        }
    }

    /**
     * token_auth() のログインの試みをログイン履歴に残す（トークンが無い要求では、記録のクラスを読まない）。
     * 設定を読む前に動くので、古い行の削除（EvoLoginLog::prune()）はここでは呼ばない
     */
    private function recordLoginAttempt($reason, $internalKey, $username)
    {
        require_once MODX_CORE_PATH . 'login_log.class.inc.php';
        EvoLoginLog::record($reason, $internalKey, $username);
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

    // check for manager login session
    public function isLoggedIn($context = 'mgr')
    {
        if (stripos($context, 'm') === 0) {
            return $this->session('mgrValidated');
        }
        if (stripos($context, 'w') === 0) {
            return $this->session('webValidated');
        }
        return false;
    }

    public function getUserFromName($username)
    {
        // 2 つの表に同じ名前の列 id がある。ユーザーの ID は manager_users.id なので、後ろに書いて読む
        $field = 'ua.*, mu.id, mu.username, mu.password';
        $from = [
            '[+prefix+]manager_users mu',
            'LEFT JOIN [+prefix+]user_attributes ua ON ua.internalKey=mu.id'
        ];
        $rs = db()->select(
            $field,
            $from,
            sprintf("BINARY mu.username='%s'", db()->escape($username))
        );

        $total = db()->count($rs);

        if (!$total && config('login_by') !== 'username' && strpos($username, '@') !== false) {
            $rs = db()->select(
                $field,
                $from,
                sprintf("BINARY ua.email='%s'", db()->escape($username))
            );
            $total = db()->count($rs);
        }

        if ($total != 1) {
            return false;
        }

        return db()->getRow($rs);
    }

    public function checkSession()
    {
        return $this->isLoggedin();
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

    private function verifyBearerToken() {
        // エクスポートは専用のヘッダー X-Evo-Export-Token で送る（Authorization は Basic 認証に使うため）。
        // 無ければ、これまでどおり Authorization: Bearer を見る。本体のエクスポートはもう送らないが、saveBearerToken() は public で、
        // 外部のツールが発行して Bearer で取りに来ている場合があるので残す（Basic 認証の場所では Authorization が使えない点に注意）
        $token = trim((string)serverv('HTTP_X_EVO_EXPORT_TOKEN'));
        if ($token === '') {
            $auth = $this->getAuthorizationHeader();
            if ($auth === '' || !preg_match('/Bearer\s+(.+)/', $auth, $matches)) {
                return false;
            }
            $token = $matches[1];
        }

        $rs = db()->select(
            'setting_value',
            '[+prefix+]system_settings',
            where('setting_name', '=', 'bearer_token')
        );
        $hashedBearerToken = db()->getValue($rs);
        if (!$hashedBearerToken) {
            return false;
        }

        $rs = db()->select(
            'setting_value',
            '[+prefix+]system_settings',
            where('setting_name', '=', 'bearer_token_expire')
        );
        $bearerTokenExpire = db()->getValue($rs);
        if (!$bearerTokenExpire || $bearerTokenExpire < request_time()) {
            return false;
        }

        return hash_equals((string)$hashedBearerToken, hash('sha256', $token));
    }

    /**
     * リクエストの Authorization ヘッダーを返す。無ければ空文字列。
     * getallheaders() は送られたとおりの大文字小文字で返すので、名前は区別せずに探す。
     * PHP-FPM などでは Authorization が PHP に渡らず、$_SERVER にだけ入ることがある。
     */
    private function getAuthorizationHeader()
    {
        if (function_exists('getallheaders')) {
            foreach ((array)getallheaders() as $name => $value) {
                if (strcasecmp($name, 'authorization') === 0 && $value !== '') {
                    return (string)$value;
                }
            }
        }
        foreach (['HTTP_AUTHORIZATION', 'REDIRECT_HTTP_AUTHORIZATION'] as $key) {
            $value = serverv($key);
            if ($value) {
                return (string)$value;
            }
        }
        return '';
    }

    /**
     * ベアラートークンを取り消す（期限を過去にし、ハッシュを空にする）。
     */
    public function revokeBearerToken()
    {
        db()->save(
            ['setting_name' => 'bearer_token', 'setting_value' => ''],
            '[+prefix+]system_settings',
            where('setting_name', '=', 'bearer_token')
        );
        db()->save(
            ['setting_name' => 'bearer_token_expire', 'setting_value' => request_time() - 1],
            '[+prefix+]system_settings',
            where('setting_name', '=', 'bearer_token_expire')
        );
    }

    public function saveBearerToken($token, $expire = null)
    {
        // トークンは乱数なので、遅いハッシュは要らず sha256 で保存する
        $hashedToken = hash('sha256', (string)$token);
        if (!$expire) {
            $expire = request_time() + 60 * 60 * 24 * 30; // 30 days
        }

        db()->save(
            ['setting_name' => 'bearer_token', 'setting_value' => $hashedToken],
            '[+prefix+]system_settings',
            where('setting_name', '=', 'bearer_token')
        );
        db()->save(
            ['setting_name' => 'bearer_token_expire', 'setting_value' => $expire],
            '[+prefix+]system_settings',
            where('setting_name', '=', 'bearer_token_expire')
        );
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

    public function getTagsFromContent($content, $left = '[+', $right = '+]')
    {
        static $cached = [];

        $key = hash('crc32b', $content . '|' . $left . '|' . $right);
        if (isset($cached[$key])) {
            return $cached[$key];
        }
        $_ = $this->_getTagsFromContent($content, $left, $right);
        if (!$_) {
            return [];
        }
        $tags = [[], []];
        foreach ($_ as $v) {
            $tags[0][] = $left . $v . $right;
            $tags[1][] = $v;
        }
        $cached[$key] = $tags;
        return $tags;
    }

    private function _getTagsFromContent($content, $left = '[+', $right = '+]')
    {
        if (strpos($content, $left) === false) {
            return [];
        }

        $spacer = hash('crc32b', '<<<MODX>>>');
        $content = $this->escaped_content($content, $left, $spacer);

        $lp = explode($left, $content);
        $piece = [];
        foreach ($lp as $lc => $lv) {
            if ($lc !== 0) {
                $piece[] = $left;
            }
            if (strpos($lv, $right) === false) {
                $piece[] = $lv;
                continue;
            }
            $rp = explode($right, $lv);
            foreach ($rp as $rc => $rv) {
                if ($rc !== 0) {
                    $piece[] = $right;
                }
                $piece[] = $rv;
            }
        }
        // 閉じ記号ごとに直前の未対の開きと組にし、ほかの組に含まれない組だけをタグにする。
        // 組にならなかった開きは文字として残る。
        $open = [];
        $pairs = [];
        foreach ($piece as $i => $v) {
            if ($v === $left) {
                $open[] = $i;
                continue;
            }
            if ($v !== $right || !$open) {
                continue;
            }
            $start = array_pop($open);
            while ($pairs && end($pairs)[0] > $start) {
                array_pop($pairs); // 今の組に含まれる
            }
            $pairs[] = [$start, $i];
        }

        $tags = [];
        foreach ($pairs as $pair) {
            $tag = '';
            for ($i = $pair[0] + 1; $i < $pair[1]; $i++) {
                $tag .= $piece[$i];
            }
            $tags[] = $tag;
        }

        if (!$tags) {
            return [];
        }

        foreach ($tags as $i => $tag) {
            if (strpos($tag, $spacer) === false) {
                continue;
            }
            $tags[$i] = str_replace($spacer, '', $tag);
        }
        return $tags;
    }

    private function escaped_content($content, $left, $spacer)
    {
        if ($left === '{{') {
            if (strpos($content, ';}}') !== false) {
                $content = str_replace(';}}', sprintf(';}%s}', $spacer), $content);
            }
            if (strpos($content, '{{}}') !== false) {
                $content = str_replace('{{}}', sprintf('{%s{}%s}', $spacer, $spacer), $content);
            }
        }
        if ($left === '[[') {
            if (strpos($content, ']]]]') !== false) {
                $content = str_replace(']]]]', sprintf(']]%s]]', $spacer), $content);
            }
            if (strpos($content, ']]]') !== false) {
                $content = str_replace(']]]', sprintf(']%s]]', $spacer), $content);
            }
        }

        $pos['<![CDATA['] = strpos($content, '<![CDATA[');
        if ($pos['<![CDATA[']) {
            $pos[']]>'] = strpos($content, ']]>');
        }
        if ($pos['<![CDATA['] !== false && $pos[']]>'] !== false) {
            $content = substr($content, 0, $pos['<![CDATA['])
                . substr($content, $pos['<![CDATA['] + 9, $pos[']]>'] - ($pos['<![CDATA['] + 9))
                . substr($content, $pos[']]>'] + 3);
        }
        return $content;
    }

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
            $docid = (int)$row['id'];
            if (isset($this->aliasListing[$docid])) {
                continue;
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
        $this->tmpCache['aliasListingByParent'][$parent_id] = true;
        return true;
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

    // mod by Raymond
    public function mergeDocumentContent($content, $ph = false, $convertValue = true)
    {

        if (strpos($content, '<@LITERAL>') !== false) {
            $content = $this->escapeLiteralTagsContent($content);
        }

        if (strpos($content, '[*') === false) {
            return $content;
        }

        if (!isset($this->documentIdentifier)) {
            return $content;
        }

        if (!isset($this->documentObject) || empty($this->documentObject)) {
            return $content;
        }

        $fstart = $this->getMicroTime();

        $ownValues = !$ph;
        if (!$ph) {
            $ph = $this->documentObject;
            // dummy phx
            $ph['phx'] = '';
            $ph['dummy'] = '';
        }

        $matches = $this->getTagsFromContent($content, '[*', '*]');
        if (!$matches) {
            return $content;
        }

        foreach ($matches[1] as $i => $key) {
            if (strpos($key, '#') === 0) {
                $key = substr($key, 1);
            }

            [$key, $modifiers] = $this->splitKeyAndFilter($key);

            if (strpos($key, '|') !== false) {
                $keys = explode('|', $key);
                foreach ($keys as $k) {
                    if (!empty($ph[$k])) {
                        $key = $k;
                        break;
                    }
                }
            }

            if (strpos($key, '@') !== false) {
                [$key, $context] = explode('@', $key, 2);
            } else {
                $context = false;
            }

            if (!isset($ph[$key]) && $modifiers) {
                $ph[$key] = '';
            }
            if (!isset($ph[$key]) && !$context) {
                continue;
            }

            if ($context) {
                $value = $this->_contextValue(
                    sprintf('%s@%s', $key, $context),
                    $this->doc('parent')
                );
            } else {
                $value = $ph[$key];
            }

            if (is_array($value)) {
                if ($modifiers === 'raw') {
                    $value = $value['value'];
                } else {
                    $value = $this->tvProcessor($value);
                }
            }

            if (strpos($value, '@') === 0 && $this->config('enable_bindings') == 1) {
                $value = $this->atBind($value);
            }

            if ($modifiers !== false) {
                $value = $this->applyFilter($value, $modifiers, $key);
            } elseif ($convertValue) {
                $value = $this->getReadableValue($key, $value);
            }

            // 配列は str_replace の置換値に使用不可（PHP 8.1+ TypeError）。整数・ブール等のスカラーは文字列化して通す
            if (is_array($value)) {
                continue;
            }
            if ($ownValues) {
                $value = $this->insertedValue($matches[0][$i], $value);
            }
            $content = str_replace($matches[0][$i], (string) $value, $content);
        }

        if ($this->debug) {
            $_ = implode(', ', $matches[0]);
            $this->addLogEntry('$modx->' . __FUNCTION__ . "[{$_}]", $fstart);
        }
        return $content;
    }

    private function splitKeyAndFilter($key)
    {
        $key = ltrim($key);
        // @FILE:パス の : はバインディングの区切りなので、修飾子はパスより後ろの : から取る
        $offset = strpos($key, '@FILE:') === 0 ? strlen('@FILE:') : 0;
        $pos = strpos($key, ':', $offset);
        if ($pos === false) {
            return [trim($key), false];
        }

        return [trim(substr($key, 0, $pos)), trim(substr($key, $pos + 1))];
    }

    private function getReadableValue($key, $value)
    {
        if ($this->get_docfield_type($key) === 'datetime') {
            return $this->toDateFormat($value);
        }
        if ($this->get_docfield_type($key) === 'user') {
            $user = $this->getUserInfo($value);
            return is_array($user) ? $user['username'] : '';
        }
        return $value;
    }

    private function _contextValue($key, $parent = false)
    {
        if (preg_match('/@\d+\/u/', $key)) {
            $key = str_replace(['@', '/u'], ['@u(', ')'], $key);
        }
        [$key, $str] = explode('@', $key, 2);

        [$context, $option] = array_pad(explode('(', $str, 2), 2, '');
        if ($option !== '') {
            $option = trim($option, ')(\'"`');
        }

        switch (strtolower($context)) {
            case 'site_start':
                $docid = $this->config('site_start');
                break;
            case 'parent':
            case 'p':
                $docid = $parent;
                if ($docid == 0) {
                    $docid = $this->config('site_start');
                }
                break;
            case 'ultimateparent':
            case 'uparent':
            case 'up':
            case 'u':
                if (strpos($str, '(') !== false) {
                    $top = trim(
                        substr(
                            $str,
                            strpos($str, '(')
                        ),
                        '()"\''
                    );
                } else {
                    $top = 0;
                }
                $docid = $this->getUltimateParentId($this->documentIdentifier, $top);
                break;
            case 'alias':
                $str = substr($str, strpos($str, '('));
                $str = trim($str, '()"\'');
                $docid = $this->getIdFromAlias($str);
                break;
            case 'inherit':
                $docid = $this->inheritDocId($key, $this->documentIdentifier);
                break;
            case 'prev':
                if (!$option) {
                    $option = 'menuindex,ASC';
                } elseif (strpos($option, ',') === false) {
                    $option .= ',ASC';
                }
                [$by, $dir] = explode(',', $option, 2);
                $children = $this->getActiveChildren($parent, $by, $dir);
                $find = false;
                $prev = false;
                foreach ($children as $row) {
                    if ($row['id'] == $this->documentIdentifier) {
                        $find = true;
                        break;
                    }
                    $prev = $row;
                }
                if ($find) {
                    if (isset($prev[$key])) {
                        return $prev[$key];
                    }
                    // 先頭の文書には前が無い
                    $docid = $prev ? $prev['id'] : '';
                } else {
                    $docid = '';
                }
                break;
            case 'next':
                if (!$option) {
                    $option = 'menuindex,ASC';
                } elseif (strpos($option, ',') === false) {
                    $option .= ',ASC';
                }
                [$by, $dir] = explode(',', $option, 2);
                $children = $this->getActiveChildren($parent, $by, $dir);
                $find = false;
                $next = false;
                foreach ($children as $row) {
                    if ($find) {
                        $next = $row;
                        break;
                    }
                    if ($row['id'] == $this->documentIdentifier) {
                        $find = true;
                    }
                }
                if ($find) {
                    if (isset($next[$key])) {
                        return $next[$key];
                    }
                    // 末尾の文書には次が無い
                    $docid = $next ? $next['id'] : '';
                } else {
                    $docid = '';
                }
                break;
            default:
                $docid = $str;
        }

        if (preg_match('@^[1-9][0-9]*$@', $docid)) {
            // 文書に無いフィールドは、文書が見つからないときと同じく空にする
            return $this->getField($key, $docid) ?? '';
        }
        return '';
    }

    public function inheritDocId($key, $docId)
    {
        $currentId = $docId;
        while ($currentId != 0) {
            $doc = $this->getDocumentObject('id', $currentId);
            if (!is_array($doc)) {
                break;
            }
            if (isset($doc[$key])) {
                $value = is_array($doc[$key]) ? $doc[$key]['value'] : $doc[$key];
                if ($value !== '' && strpos($value, '@INHERIT') !== 0) {
                    return $currentId;
                }
            }
            $currentId = $this->getParentID($currentId);
        }
        return $docId;
    }

    public function addLogEntry($fname, $fstart)
    {
        $tend = $this->getMicroTime();
        $totaltime = $tend - $fstart;
        $fname = $this->htmlspecialchars($fname);
        $msg = sprintf('%2.4fs, %s', $totaltime, $fname);
        $this->functionLog[] = $msg;
    }

    public function mergeSettingsContent($content, $ph = false)
    {
        if (strpos($content, '<@LITERAL>') !== false) {
            $content = $this->escapeLiteralTagsContent($content);
        }
        if (strpos($content, '[(') === false) {
            return $content;
        }

        $fstart = $this->getMicroTime();

        $ownValues = !$ph;
        if (!$ph) {
            $ph = $this->config;
        }

        $matches = $this->getTagsFromContent($content, '[(', ')]');
        if (!$matches) {
            return $content;
        }

        foreach ($matches[1] as $i => $key) {
            [$key, $modifiers] = $this->splitKeyAndFilter($key);

            if (isset($ph[$key])) {
                $value = $ph[$key];
            } else {
                continue;
            }

            if ($modifiers !== false) {
                $value = $this->applyFilter($value, $modifiers, $key);
            }
            // 配列は str_replace の置換値に使用不可（PHP 8.1+ TypeError）。整数・ブール等のスカラーは文字列化して通す
            if (is_array($value)) {
                continue;
            }
            if ($ownValues) {
                $value = $this->insertedValue($matches[0][$i], $value);
            }
            $content = str_replace($matches[0][$i], (string) $value, $content);
        }

        if ($this->debug) {
            $_ = implode(', ', $matches[0]);
            $this->addLogEntry('$modx->' . __FUNCTION__ . "[{$_}]", $fstart);
        }
        return $content;
    }

    /**
     * 値の展開（チャンクの中身・修飾子の前の解析）を $expand で行い、その結果を返す。$key は値を表す名前。
     * 同じ値を展開している途中なら循環なので、$expand を呼ばずに警告を残して空を返す（その箇所は空になる）。
     * $label は警告の「展開の順」に出す名前
     */
    public function withExpansion($key, $label, callable $expand)
    {
        if (isset($this->expanding[$key])) {
            $this->reportExpansionCycle($key, $label, $this->expanding);
            return '';
        }
        $this->expanding[$key] = $label;
        try {
            return $expand();
        } finally {
            unset($this->expanding[$key]);
        }
    }

    /**
     * 中のタグを解析せずに差し込む値 $value を、タグ $tag（`[*content*]` などタグの全体）の値として控えて返す。
     * 差し込んだ値の中のタグは、あとの周回（parseDocumentSource() などの繰り返し）で読まれるので、展開の途中かどうかを
     * 呼び出しの入れ子（withExpansion()）では見られない。代わりに、控えた値に書かれているタグを、その値の展開の続きとして扱う。
     * 最後に差し込んだのと同じ値で、その値の続きをたどると同じタグに戻るなら循環なので、警告を残して空を返す（その箇所は空になる）。
     * 同じタグに前と違う値を差し込んだら、前の値の控えは外す（今の値の続きだけをたどる）
     */
    private function insertedValue($tag, $value)
    {
        $value = (string) $value;
        if (!preg_match('/\[[*(\[!+]|\{\{/', $value)) {
            $this->forgetInsertedValues($tag);
            return $value;
        }
        // 値がタグそのもの（あとの周回で読み直すように、自分の呼び出しだけを返すスニペットなど）なら、何も差し込まれないので数えない
        if ($this->withCachedSnippetTags($value) === $tag) {
            return $value;
        }

        $key = "{$tag}|" . md5($value);
        $this->forgetInsertedValues($tag, $key);
        if (!isset($this->insertedValues[$key])) {
            $this->insertedValues[$key] = [
                'label' => mb_strimwidth($tag, 0, 80, '…', 'UTF-8'),
                'tags' => $this->parsableTags($value),
            ];
            $this->insertedKeys[$tag] = $key;
            return $value;
        }

        $visited = [];
        $trail = $this->insertedTrailTo($tag, $key, $visited);
        if ($trail === null) {
            return $value;
        }
        $this->reportExpansionCycle($key, $this->insertedValues[$key]['label'], $trail);
        return '';
    }

    // タグ $tag の控えのうち、$keepKey 以外を外す
    private function forgetInsertedValues($tag, $keepKey = null)
    {
        $oldKey = $this->insertedKeys[$tag] ?? null;
        if ($oldKey === null || $oldKey === $keepKey) {
            return;
        }
        unset($this->insertedValues[$oldKey], $this->insertedKeys[$tag]);
    }

    // 控えた値 $key から、書かれているタグの値をたどって、タグ $tag に戻るまでの道（キー => 警告に出す名前）。戻らなければ null
    private function insertedTrailTo($tag, $key, array &$visited)
    {
        $visited[$key] = true;
        $trail = [$key => $this->insertedValues[$key]['label']];
        foreach ($this->insertedValues[$key]['tags'] as $child) {
            if ($child === $tag) {
                return $trail;
            }
            $childKey = $this->insertedKeys[$child] ?? null;
            if ($childKey === null || isset($visited[$childKey])) {
                continue;
            }
            $rest = $this->insertedTrailTo($tag, $childKey, $visited);
            if ($rest !== null) {
                return $trail + $rest;
            }
        }
        return null;
    }

    // [!snippet!] は、解析の前に [[snippet]] に書き換えられる。タグを見比べるときは、書き換えたあとの形にそろえる
    private function withCachedSnippetTags($content)
    {
        return str_replace(['[!', '!]'], ['[[', ']]'], $content);
    }

    /**
     * 周回の前処理を、PASS_PREPROCESSES の上から順に $content にかける。
     * $use は 'apply'（parseDocumentSource() の周回）か 'forecast'（parsableTags() の予想）
     */
    private function preprocessPass($content, $use)
    {
        foreach (self::PASS_PREPROCESSES as $step) {
            if (strpos($content, $step['marker']) !== false) {
                $content = $this->{$step[$use]}($content, ...$step['args']);
            }
        }
        return $content;
    }

    // 条件分岐（<@IF:…> から <@ENDIF> まで。<!--@IF の書き方を含む）を、条件を評価せずに、中身ごと除く
    private function withoutConditionalTagsContent($content)
    {
        $content = $this->_prepareCTag($content);
        $matches = $this->getTagsFromContent($content, '<@IF:', '<@ENDIF>');
        return $matches ? str_replace($matches[0], '', $content) : $content;
    }

    // $content に書かれている、解析されるタグ（引数の中に書かれたものを含む。タグの全体の並び）
    private function parsableTags($content)
    {
        // <@LITERAL> の中は解析されない。ほかは、次の周回の前処理で起きることを予想する
        $content = $this->escapeLiteralTagsContent($content);
        $content = $this->preprocessPass($content, 'forecast');
        $content = $this->withCachedSnippetTags($content);
        $tags = [];
        foreach ([['[*', '*]'], ['[(', ')]'], ['{{', '}}'], ['[[', ']]'], ['[+', '+]']] as [$left, $right]) {
            $matches = $this->getTagsFromContent($content, $left, $right);
            foreach ($matches[0] ?? [] as $i => $tag) {
                $tags[] = $tag;
                // 違う種類のタグは、入れ子の中でも上の切り出しで見つかる。同じ種類の入れ子だけ、中をもう一度見る
                if (strpos($matches[1][$i], $left) !== false) {
                    $tags = array_merge($tags, $this->parsableTags($matches[1][$i]));
                }
            }
        }
        return array_values(array_unique($tags));
    }

    // $expanding は、展開している途中の値（キー => 警告に出す名前）を、たどった順に並べたもの
    private function reportExpansionCycle($key, $label, array $expanding)
    {
        // 循環は、戻ってきた値から今の位置まで。同じ値の組を巡る循環と、同じ名前の組を巡る循環は 1 件にまとめる
        // （入り口が違うだけの a → b → a と b → a → b、同じ値を別の修飾子で読むもの、修飾子の引数の切り出し方が違うだけのもの）
        $cycle = array_slice($expanding, array_search($key, array_keys($expanding), true));
        $chain = array_values($cycle);
        $chain[] = $label;
        $reported = false;
        foreach ([array_keys($cycle), $chain] as $members) {
            $members = array_unique($members);
            sort($members);
            $cycleKey = "{$this->documentIdentifier}|" . implode("\n", $members);
            $reported = $reported || isset($this->reportedExpansionCycles[$cycleKey]);
            $this->reportedExpansionCycles[$cycleKey] = true;
        }
        if ($reported) {
            return;
        }

        $this->logEvent(
            0,
            2,
            sprintf(
                'タグの展開が循環しているため、その箇所を空にしました。文書ID: %s / 展開の順: %s',
                $this->documentIdentifier,
                implode(' → ', $chain)
            ),
            'Parser',
            ['document_identifier' => $this->documentIdentifier, 'chain' => $chain]
        );
    }

    // sendForward() は展開の途中で別の解析を始めて戻らないので、その前に展開の控えを空にする
    private function resetExpansions()
    {
        $this->expanding = [];
        $this->chunkExpansionStarts = [];
        $this->insertedValues = [];
        $this->insertedKeys = [];
    }

    // 解析の途中で外から値を持ち込んだもの（スニペットの呼び出し、チャンクのタグを含むプレースホルダーの値）を控える。
    // $label は警告に出す名前、$identity は同じ持ち込みかを見分ける中身
    private function noteExpansionCrossing($label, $identity)
    {
        $this->expansionCrossings[] = "{$label}?" . md5($identity);
    }

    /**
     * チャンクの中身を $expand で展開する。展開している途中の同じチャンクに戻ったら循環（空を返す）。
     * ただし、外側の同じチャンクのタグを解析し始めてから外の値を持ち込んでいれば（noteExpansionCrossing()）、
     * そこから来た呼び出しとして別に数える（引数に書いたスニペットの出力やプレースホルダーの値に、外側と同じチャンクが
     * ある書き方）。同じものを挟んで戻るのを繰り返したら循環。
     * $crossingsAtStart は、このタグの引数を解析する前の $expansionCrossings の数
     */
    private function withChunkExpansion($name, $crossingsAtStart, callable $expand)
    {
        $outerStarts = $this->chunkExpansionStarts[$name] ?? [];
        $crossed = $outerStarts ? array_slice($this->expansionCrossings, end($outerStarts)) : [];
        $key = "chunk:{$name}";
        $label = "{{{$name}}}";
        if ($crossed) {
            $key .= '|' . md5(implode("\n", $crossed));
            foreach ($crossed as $i => $crossing) {
                $crossed[$i] = substr($crossing, 0, strrpos($crossing, '?'));
            }
            $label = implode(' → ', $crossed) . " → {$label}";
        }
        $this->chunkExpansionStarts[$name][] = $crossingsAtStart;
        try {
            return $this->withExpansion($key, $label, $expand);
        } finally {
            array_pop($this->chunkExpansionStarts[$name]);
        }
    }

    public function mergeChunkContent($content, $ph = false)
    {
        if (strpos($content, '{{ ') !== false) {
            $content = str_replace(['{{ ', ' }}'], ['\{\{ ', ' \}\}'], $content);
        }
        if (strpos($content, '<@LITERAL>') !== false) {
            $content = $this->escapeLiteralTagsContent($content);
        }
        if (strpos($content, '{{') === false) {
            return $content;
        }

        $fstart = $this->getMicroTime();

        $ownValues = !$ph;
        if (!$ph) {
            $ph = $this->chunkCache;
        }

        $matches = $this->getTagsFromContent($content, '{{', '}}');
        if (!$matches) {
            return $content;
        }

        foreach ($matches[1] as $i => $key) {
            $snip_call = $this->_split_snip_call($key);
            $key = $snip_call['name'];
            $crossingsAtStart = count($this->expansionCrossings);
            $params = $this->getParamsFromString($snip_call['params']);

            [$key, $modifiers] = $this->splitKeyAndFilter($key);

            if (!isset($ph[$key])) {
                $ph[$key] = $this->getChunk($key);
            }
            $value = $ph[$key];
            if ($value === null) {
                continue;
            }

            // チャンクの中身は、ここで自分を呼んで展開し切る。展開の途中で同じチャンクに戻ったら空にする
            $value = $this->withChunkExpansion($key, $crossingsAtStart, function () use ($value, $params) {
                $value = $this->mergePlaceholderContent($value, $params);
                $value = $this->mergeConditionalTagsContent($value);
                $value = $this->mergeDocumentContent($value);
                $value = $this->mergeSettingsContent($value);
                return $this->mergeChunkContent($value);
            });

            if ($modifiers !== false) {
                $value = $this->applyFilter($value, $modifiers, $key);
            }

            // 配列は str_replace の置換値に使用不可（PHP 8.1+ TypeError）。整数・ブール等のスカラーは文字列化して通す
            if (is_array($value)) {
                continue;
            }
            if ($ownValues) {
                $value = $this->insertedValue($matches[0][$i], $value);
            }
            $content = str_replace($matches[0][$i], (string) $value, $content);
        }

        if ($this->debug) {
            $_ = implode(', ', $matches[0]);
            $this->addLogEntry('$modx->' . __FUNCTION__ . "[{$_}]", $fstart);
        }
        return $content;
    }

    // Added by Raymond
    public function mergePlaceholderContent($content, $ph = false)
    {

        if (strpos($content, '<@LITERAL>') !== false) {
            $content = $this->escapeLiteralTagsContent($content);
        }

        if (strpos($content, '[+') === false) {
            return $content;
        }

        $fstart = $this->getMicroTime();

        $ownValues = !$ph;
        if (!$ph) {
            $ph = $this->placeholders;
        }

        $content = $this->mergeConditionalTagsContent($content);
        $content = $this->mergeDocumentContent($content);
        $content = $this->mergeSettingsContent($content);
        $matches = $this->getTagsFromContent($content, '[+', '+]');
        if (!$matches) {
            return $content;
        }
        foreach ($matches[1] as $i => $key) {

            [$key, $modifiers] = $this->splitKeyAndFilter($key);

            if (isset($ph[$key])) {
                $value = $ph[$key];
            } elseif ($key === 'phx') {
                $value = '';
            } else {
                continue;
            }

            if ($modifiers !== false) {
                $modifiers = $this->mergePlaceholderContent($modifiers);
                $value = $this->applyFilter($value, $modifiers, $key);
            }
            // 配列は str_replace の置換値に使用不可（PHP 8.1+ TypeError）。整数・ブール等のスカラーは文字列化して通す
            if (is_array($value)) {
                continue;
            }
            if (is_string($value) && strpos($value, '{{') !== false) {
                $this->noteExpansionCrossing("[+{$key}+]", $value);
            }
            if ($ownValues) {
                $value = $this->insertedValue($matches[0][$i], $value);
            }
            $content = str_replace($matches[0][$i], (string) $value, $content);
        }
        if ($this->debug) {
            $_ = implode(', ', $matches[0]);
            $this->addLogEntry('$modx->' . __FUNCTION__ . "[{$_}]", $fstart);
        }
        return $content;
    }

    public function mergeCommentedTagsContent($content, $left = '<!--@MODX:', $right = '-->')
    {
        if (strpos($content, $left) === false) {
            return $content;
        }

        $fstart = $this->getMicroTime();

        $matches = $this->getTagsFromContent($content, $left, $right);
        if (empty($matches)) {
            return $content;
        }

        foreach ($matches[1] as $i => $v) {
            $matches[1][$i] = trim($v);
        }
        $content = str_replace($matches[0], $matches[1], $content);

        if ($this->debug) {
            $this->addLogEntry('$modx->' . __FUNCTION__, $fstart);
        }
        return $content;
    }

    public function ignoreCommentedTagsContent($content, $left = '<!--@IGNORE:BEGIN-->', $right = '<!--@IGNORE:END-->')
    {
        if (strpos($content, $left) === false) {
            return $content;
        }

        $matches = $this->getTagsFromContent($content, $left, $right);
        if ($matches) {
            foreach ($matches[0] as $i => $v) {
                $addBreakMatches[$i] = $v . "\n";
            }
            $content = str_replace($addBreakMatches, '', $content);
            if (strpos($content, $left) !== false) {
                $content = str_replace($matches[0], '', $content);
            }
        }
        return $content;
    }

    public function escapeLiteralTagsContent($content, $left = '<@LITERAL>', $right = '<@ENDLITERAL>')
    {
        if (strpos($content, $left) === false) {
            return $content;
        }

        $matches = $this->getTagsFromContent($content, $left, $right);
        $tags = explode(',', '{{,}},[[,]],[!,!],[*,*],[(,)],[+,+],[~,~],[^,^]');
        $rTags = $this->_getEscapedTags($tags);
        if (!empty($matches)) {
            foreach ($matches[1] as $i => $v) {
                $v = str_replace($tags, $rTags, $v);
                $content = str_replace($matches[0][$i], $v, $content);
            }
        }
        return $content;
    }

    public function mergeConditionalTagsContent(
        $content,
        $iftag = '<@IF:',
        $elseiftag = '<@ELSEIF:',
        $elsetag = '<@ELSE>',
        $endiftag = '<@ENDIF>'
    ) {
        $fstart = $this->getMicroTime();

        $content = $this->_prepareCTag($content, $iftag, $elseiftag, $elsetag, $endiftag);
        if (strpos($content, $iftag) === false) {
            return $content;
        }

        $sp = '#' . hash('crc32b', 'ConditionalTags' . request_time()) . '#';
        // 本文の <? はすべて（<?XML・<?PHP・<?=・<? など、short_open_tag で開始タグになり得るもの）eval の前に目印へ逃がす
        $content = str_replace(['<?', '?>'], ["{$sp}b", "{$sp}e"], $content);

        // 条件は文字列リテラルとして埋め込まず、配列の添字で参照する（エスケープ漏れで PHP として読まれないように）
        $ctagCmds = [];
        foreach (['<@IF:' => 'if', '<@ELSEIF:' => 'elseif'] as $tag => $keyword) {
            $pieces = explode($tag, $content);
            $content = array_shift($pieces);
            foreach ($pieces as $split) {
                [$cmd, $text] = array_pad(explode('>', $split, 2), 2, '');
                $ctagCmds[] = $cmd;
                $index = count($ctagCmds) - 1;
                $content .= "<?php {$keyword}(\$this->_parseCTagCMD(\$ctagCmds[{$index}])): ?>{$text}";
            }
        }

        $content = str_replace(['<@ELSE>', '<@ENDIF>'], ['<?php else:?>', '<?php endif;?>'], $content);
        ob_start();
        eval('?>' . $content);
        $content = ob_get_clean();
        $content = str_replace(["{$sp}b", "{$sp}e"], ['<?', '?>'], $content);
        if ($this->debug) {
            $this->addLogEntry('$modx->' . __FUNCTION__, $fstart);
        }
        return $content;
    }

    private function _prepareCTag(
        $content,
        $iftag = '<@IF:',
        $elseiftag = '<@ELSEIF:',
        $elsetag = '<@ELSE>',
        $endiftag = '<@ENDIF>'
    ) {
        if (strpos($content, '<!--@IF ') !== false) {
            $content = str_replace('<!--@IF ', $iftag, $content);
        } // for jp
        if (strpos($content, '<!--@IF:') !== false) {
            $content = str_replace('<!--@IF:', $iftag, $content);
        }
        if (strpos($content, $iftag) === false) {
            return $content;
        }
        if (strpos($content, '<!--@ELSEIF:') !== false) {
            $content = str_replace('<!--@ELSEIF:', $elseiftag, $content);
        } // for jp
        if (strpos($content, '<!--@ELSE-->') !== false) {
            $content = str_replace('<!--@ELSE-->', $elsetag, $content);
        }  // for jp
        if (strpos($content, '<!--@ENDIF-->') !== false) {
            $content = str_replace('<!--@ENDIF-->', $endiftag, $content);
        }    // for jp
        if (strpos($content, '<@ENDIF-->') !== false) {
            $content = str_replace('<@ENDIF-->', $endiftag, $content);
        }
        $tags = [$iftag, $elseiftag, $elsetag, $endiftag];
        $content = str_ireplace($tags, $tags, $content); // Change to capital letters
        return $content;
    }

    private function _parseCTagCMD($cmd)
    {
        if (strpos($cmd, '[!') !== false) {
            $cmd = str_replace(['[!', '!]'], ['[[', ']]'], $cmd);
        }
        $safe = 0;
        while ($safe < 20) {
            if (strpos($cmd, '[') === false && strpos($cmd, '{') === false) {
                break;
            }
            $bt = $cmd;
            if (strpos($cmd, '[*') !== false) {
                $cmd = $this->mergeDocumentContent($cmd);
            }
            if (strpos($cmd, '[(') !== false) {
                $cmd = $this->mergeSettingsContent($cmd);
            }
            if (strpos($cmd, '{{') !== false) {
                $cmd = $this->mergeChunkContent($cmd);
            }
            if (strpos($cmd, '[[') !== false) {
                $cmd = $this->evalSnippets($cmd);
            }
            if (strpos($cmd, '[+') !== false && strpos($cmd, '[[') === false) {
                $cmd = $this->mergePlaceholderContent($cmd);
            }
            if ($bt === $cmd) {
                break;
            }
            $safe++;
        }
        $cmd = $this->cleanUpMODXTags($cmd);
        $cmd = trim($cmd);
        $cmd = rtrim($cmd, '-');
        $cmd = str_replace([' and ', ' or '], ['&&', '||'], strtolower($cmd));
        $token = preg_split('@(&&|\|\|)@', $cmd, -1, PREG_SPLIT_DELIM_CAPTURE);
        $cmd = [];
        foreach ($token as $i => $v) {
            $v = trim($v);
            if ($i % 2 == 0) {
                $reverse = (strpos($v, '!') === 0);
                if ($reverse) {
                    $v = ltrim($v, '!');
                }

                if (empty($v)) {
                    $v = 0;
                } elseif (preg_match('@^-?[0-9]+$@', $v)) {
                    $v = (int)$v;
                } elseif (preg_match('@^[0-9<>=/ \-+*()%]*$@', $v)) {
                    $v = eval("return {$v};");
                } elseif (trim($v, "' ") == '') {
                    $v = 0;
                } elseif (trim($v, '" ') == '') {
                    $v = 0;
                } else {
                    $v = 1;
                }

                if ($reverse) {
                    $v = (int)!$v;
                }
                $v = 0 < $v ? '1' : '0';
            }
            $cmd[] = $v;
        }
        $cmd = implode('', $cmd);
        $cmd = (int)eval("return {$cmd};");

        return $cmd;
    }

    public function mergeBenchmarkContent($content)
    {
        if (strpos($content, '^]') === false) {
            return $content;
        }

        if ($this->debug) {
            $this->addLogEntry('$modx->' . __FUNCTION__, $this->getMicroTime());
        }

        $totalTime = ($this->getMicroTime() - $this->tstart);

        try {
            return str_replace(
                ['[^q^]', '[^qt^]', '[^p^]', '[^t^]', '[^s^]', '[^m^]', '[^f^]'],
                [
                    isset($this->executedQueries) ? $this->executedQueries : 0,
                    sprintf('%2.4f s', $this->queryTime),
                    sprintf('%2.4f s', ($totalTime - $this->queryTime)),
                    sprintf('%2.4f s', $totalTime),
                    ($this->documentGenerated || !$this->config('cache_type')) ? 'database' : 'full_cache',
                    $this->nicesize(memory_get_peak_usage() - $this->mstart),
                    count(get_included_files())
                ],
                $content
            );
        } catch (\Throwable $throwable) {
            $this->logEvent(
                0,
                3,
                sprintf(
                    '%s (content length: %d)',
                    $this->htmlspecialchars($throwable->getMessage()),
                    strlen($content)
                ),
                'Benchmark placeholders'
            );
        }

        return $content;
    }

    public function evalPlugin($pluginCode, $params, $errorReporting = EvoErrorReporting::INHERIT)
    {
        $modx = &$this;
        $modx->event->params = $params; // store params inside event object
        if (is_array($params)) {
            extract($params, EXTR_SKIP);
            $modx->event->cm->setParams($params);
        }

        $pluginCode = preg_replace('{^<\?php}u', '', trim($pluginCode));
        $resolvedLevel = $this->resolveErrorReportingLevel($errorReporting);
        $contextState = $this->enterErrorContext('Plugin', $this->event->activePlugin ?? '', $resolvedLevel);

        ob_start();
        try {
            $return = eval($pluginCode);
        } catch (\Throwable $throwable) {
            ob_end_clean();
            $this->handleElementThrowable('Plugin', $this->event->activePlugin ?? '', $throwable);
            return '';
        }

        $echo = ob_get_clean();
        $lastError = $this->lastElementError();

        if ($this->shouldProcessBufferedError($resolvedLevel['level'], $lastError)) {
            $this->processBufferedError('Plugin', $lastError, $echo);
        }

        $this->leaveErrorContext($contextState);

        error_clear_last();

        return (($echo === false) ? '' : $echo) . ($return ?? '');
    }

    /** スニペットに渡す引数の 'true'・'false'（大文字・小文字を問わない）を真偽値にする */
    public function castBooleanParams(array $params): array
    {
        foreach ($params as $k => $v) {
            if (!is_string($v)) {
                continue;
            }
            $v = strtolower($v);
            if ($v === 'false') {
                $params[$k] = false;
            } elseif ($v === 'true') {
                $params[$k] = true;
            }
        }
        return $params;
    }

    /**
     * スニペットのコードを評価する。今のスニペットの名前・コード（currentSnippet・currentSnippetCall・currentSnippetCode）は、
     * 呼び出し側が enterSnippet() で設定し、leaveSnippet() で戻す。
     * ローカル変数は評価するコードから見えるので、ここには変数を増やさない
     */
    public function evalSnippet($phpcode, $params, $errorReporting = EvoErrorReporting::INHERIT)
    {
        $phpcode = trim($phpcode);
        if (empty($phpcode)) {
            return '';
        }

        $modx = &$this;
        $fstart = $this->getMicroTime();

        if (is_array($params)) {
            $params = $this->castBooleanParams($params);
        }

        $modx->event->params = $params; // store params inside event object
        if (is_array($params)) {
            extract($params, EXTR_SKIP);
        }

        $resolvedLevel = $this->resolveErrorReportingLevel($errorReporting);
        $contextState = $this->enterErrorContext('Snippet', $this->currentSnippet ?? '', $resolvedLevel);

        ob_start();
        try {
            if (strpos($phpcode, ';') !== false || strpos(trim($phpcode), "\n") !== false) {
                $return = eval($phpcode);
            } else {
                $return = $phpcode($params);
            }
        } catch (\Throwable $throwable) {
            ob_end_clean();
            $this->handleElementThrowable('Snippet', $this->currentSnippet ?? '', $throwable);
            return '';
        }

        $echo = ob_get_clean();
        $lastError = $this->lastElementError();

        if ($this->shouldProcessBufferedError($resolvedLevel['level'], $lastError)) {
            $this->processBufferedError('Snippet', $lastError, $echo);
        }

        $this->leaveErrorContext($contextState);

        if ($this->debug) {
            $this->addLogEntry($this->currentSnippetCall, $fstart);
        }

        error_clear_last();

        if (is_array($return) || is_object($return)) {
            return $return;
        }

        return (($echo === false) ? '' : $echo) . ($return ?? '');
    }

    /**
     * 今のエレメントの実行中の最後のエラー。入れ子のエレメントが始まる前に外側の文脈へ預けた分
     * （enterErrorContext()）は、そのあとにエラーが無ければそれを返す
     */
    private function lastElementError()
    {
        return error_get_last() ?? ($this->currentErrorContext['pendingError'] ?? null);
    }

    private function resolveErrorReportingLevel($requested)
    {
        return EvoErrorReporting::resolve(
            $requested,
            (string)$this->config('error_reporting', EvoErrorReporting::DEFAULT_LEVEL)
        );
    }

    private function enterErrorContext($type, $name, array $resolved)
    {
        $previousErrorReporting = $this->error_reporting;
        $previousPhpErrorReporting = error_reporting($resolved['mask']);

        $this->error_reporting = $resolved['level'];
        $previousContext = $this->currentErrorContext;
        // error_get_last() はエラーを 1 件しか持たない。外側のエレメントの実行中に出ていたエラーは、
        // 外側の文脈に預けてから消す（leaveErrorContext() で外側の文脈ごと戻る）。
        // OPcache が有効だと、include したファイルのコンパイル時の警告は set_error_handler() を通らず
        // error_get_last() にだけ残るので、消すと記録の手がかりが無くなる
        $pending = error_get_last();
        if ($pending !== null && is_array($previousContext)) {
            $previousContext['pendingError'] = $pending;
        }
        error_clear_last();
        $this->currentErrorContext = [
            'type' => $type,
            'name' => $name,
            'requested' => $resolved['requested'],
            'effective' => $resolved['effective'],
            'level' => $resolved['level'],
            'global' => $resolved['global'],
            'compatibility' => $resolved['compatibility'],
            'pendingError' => null,
            // phpError() を通った最後の E_NOTICE・E_DEPRECATED と、報告する設定だったか
            'notedError' => null,
        ];

        return [
            'error_reporting' => $previousErrorReporting,
            'php_error_reporting' => $previousPhpErrorReporting,
            'context' => $previousContext,
        ];
    }

    private function leaveErrorContext(array $state)
    {
        if (array_key_exists('error_reporting', $state)) {
            $this->error_reporting = $state['error_reporting'];
        }
        if (array_key_exists('php_error_reporting', $state)) {
            error_reporting($state['php_error_reporting']);
        }
        $this->currentErrorContext = $state['context'];
    }

    /**
     * エレメントの実行後に残ったエラー（lastElementError()）を記録するか。出力にエラー文が混ざったかでは決めない
     * （display_errors はログインしているときだけ有効なので、訪問者のリクエストでは出力に出ない）。
     * - phpError() を通ったもの（E_NOTICE・E_DEPRECATED）: 控えた「報告する設定だったか」に従う。@ で抑えたものは扱わない
     * - 通らなかったもの（OPcache がコンパイルしたファイルの警告など、ユーザーのハンドラを通らないもの）: 今の段階で報告する種類なら扱う。
     *   @include で読んだファイルのコンパイル時の警告は、PHP 8.0〜8.4 で OPcache が有効だとハンドラを通らず @ の有無が残らないので扱う
     */
    private function shouldProcessBufferedError($level, $errorInfo)
    {
        if ($level <= 0 || empty($errorInfo)) {
            return false;
        }
        $noted = $this->currentErrorContext['notedError'] ?? null;
        if (
            $noted !== null
            && $noted['type'] === $errorInfo['type']
            && $noted['message'] === $errorInfo['message']
            && $noted['file'] === $errorInfo['file']
            && $noted['line'] === $errorInfo['line']
        ) {
            return $noted['reported'];
        }
        return (error_reporting() & $errorInfo['type']) !== 0;
    }

    private function processBufferedError($type, array $errorInfo, $echo)
    {
        // E_STRICT は PHP 8.4 で参照するだけで非推奨の通知が出る（PHP 7 以降は発生しない）ため扱わない
        $errorSeverity = $errorInfo['type'] === E_DEPRECATED ? 2 : 3;

        if ($this->error_reporting > 1 || $errorSeverity > 2) {
            if ($echo === false) {
                $echo = 'ob_get_contents() error';
            }
            $errorMessage = $errorInfo['message'] ?? '';
            $this->messageQuit(
                'PHP Parse Error',
                '',
                true,
                $errorInfo['type'],
                $errorInfo['file'],
                $type,
                $errorMessage,
                $errorInfo['line'],
                $echo
            );
            if ($this->isBackend()) {
                $this->event->alert(
                    sprintf(
                        'An error occurred while loading. Please see the event log for more information.<p>%s</p>',
                        hsc($echo)
                    )
                );
            }
        }
    }

    private function handleElementThrowable($type, $name, \Throwable $throwable)
    {
        $source = $type;
        if ($name !== '') {
            $source .= ' - ' . $name;
        }

        $message = sprintf('%s: %s', get_class($throwable), $throwable->getMessage());

        $this->messageQuit(
            'Uncaught Throwable',
            '',
            true,
            E_ERROR,
            $throwable->getFile(),
            $source,
            $message,
            $throwable->getLine()
        );
    }

    public function evalSnippets($content)
    {
        if (strpos($content, '[[') === false) {
            return $content;
        }

        $matches = $this->getTagsFromContent($content, '[[', ']]');
        if (!$matches) {
            return $content;
        }

        $this->snipLapCount++;
        if ($this->dumpSnippets) {
            $tpl = '<legend><b style="color: #821517;">PARSE LAP %s</b></legend>';
            $tpl = '<fieldset style="margin:1em;">' . $tpl . '<div style="width:100%;text-align:left;">';
            $this->dumpSnippetsCode[] = sprintf($tpl, $this->snipLapCount);
        }

        foreach ($matches[1] as $i => $call) {
            if (strpos($call, '$_') === 0) {
                if (strpos($content, '_PHX_INTERNAL_') === false) {
                    $value = $this->_getSGVar($call);
                } else {
                    $value = $matches[0][$i];
                }
                // 配列は str_replace の置換値に使用不可（PHP 8.1+ TypeError）。整数・ブール等のスカラーは文字列化して通す
                if (is_array($value)) {
                    continue;
                }
                $content = str_replace($matches[0][$i], (string) $value, $content);
                continue;
            }
            if (stripos($call, '@include:') === 0) {
                // 読むファイルの場所と種類は、バインドの @INCLUDE と同じ判定に従う
                $value = $this->atBindInclude('@INCLUDE ' . trim(substr($call, strlen('@include:'))));
                $content = str_replace($matches[0][$i], is_scalar($value) ? (string) $value : '', $content);
                continue;
            }
            $value = $this->insertedValue($matches[0][$i], $this->_get_snip_result($call));
            $content = str_replace($matches[0][$i], $value, $content);
        }

        if ($this->dumpSnippets) {
            $this->dumpSnippetsCode[] = '</div></fieldset>';
        }

        return $content;
    }

    /**
     * スニペットを動かす前に、今のスニペットの名前を設定し、前の値を返す。
     * 終わったら leaveSnippet() に渡して戻す（中で別のスニペットが動いても、外側の名前に戻る）
     */
    private function enterSnippet($snippetName)
    {
        $previous = [
            'snippet' => $this->currentSnippet,
            'call' => $this->currentSnippetCall,
            'code' => $this->currentSnippetCode,
            'event' => $this->event->saveParams(),
        ];
        $this->event->callParams = [];
        $this->currentSnippet = $snippetName;
        $this->currentSnippetCall = $snippetName;
        return $previous;
    }

    private function leaveSnippet(array $previous)
    {
        $this->currentSnippet = $previous['snippet'];
        $this->currentSnippetCall = $previous['call'];
        $this->currentSnippetCode = $previous['code'];
        $this->event->restoreParams($previous['event']);
    }

    public function runSnippet($snippetName, $params = [])
    {
        $previous = $this->enterSnippet($snippetName);

        if (isset($this->snippetCache[$snippetName])) {
            // manifest.json を読めないスニペットは動かさない（キャッシュの Props が null）
            if (
                array_key_exists($snippetName . 'Props', $this->snippetCache)
                && $this->snippetCache[$snippetName . 'Props'] === null
            ) {
                $this->refuseElement('snippet', $snippetName);
                $this->leaveSnippet($previous);

                return '';
            }
            // load default params/properties
            $parameters = array_merge(
                $this->parseProperties(
                    $this->snippetCache[$snippetName . 'Props']
                ),
                $params
            );
            // run snippet
            $errorReporting = $this->snippetCache[$snippetName . 'ErrorReporting'] ?? EvoErrorReporting::INHERIT;
            $this->currentSnippetCode = $this->snippetCache[$snippetName];
            $this->event->callParams = is_array($params) ? $params : [];
            $result = $this->evalSnippet(
                $this->snippetCache[$snippetName],
                $parameters,
                $errorReporting
            );
            $this->leaveSnippet($previous);

            return $result;
        }

        // not in cache so let's check the db
        $esc_name = db()->escape($snippetName);
        // error_reporting 列はアップデーターで足す。DB の更新前でも動くよう、列を指定せずに読む
        $result = db()->select('*', '[+prefix+]site_snippets', "name='{$esc_name}'");
        if (db()->count($result) == 1) {
            $row = db()->getRow($result);
            $phpCode = $this->snippetCache[$snippetName] = $row['snippet'];
            $properties = $this->snippetCache["{$snippetName}Props"] = $this->runtimeProperties($row);
            $this->snippetCache["{$snippetName}ErrorReporting"] = $row['error_reporting'] ?? EvoErrorReporting::INHERIT;
            if ($properties === null) {
                $this->refuseElement('snippet', $snippetName, $row);
                $this->leaveSnippet($previous);

                return '';
            }
        } else {
            $phpCode = $this->snippetCache[$snippetName] = "return false;";
            $properties = '';
            $this->snippetCache["{$snippetName}Props"] = '';
            $this->snippetCache["{$snippetName}ErrorReporting"] = EvoErrorReporting::INHERIT;
        }
        // load default params/properties
        $parameters = $this->parseProperties($properties);
        $parameters = array_merge($parameters, $params);
        // run snippet
        $errorReporting = $this->snippetCache["{$snippetName}ErrorReporting"] ?? EvoErrorReporting::INHERIT;
        $this->currentSnippetCode = $phpCode;
        $this->event->callParams = is_array($params) ? $params : [];
        $result = $this->evalSnippet($phpCode, $parameters, $errorReporting);

        $this->leaveSnippet($previous);

        return $result;
    }

    private function _getSGVar($value)
    { // Get super globals
        $key = $value;
        [$key, $modifiers] = $this->splitKeyAndFilter($key);
        [$raw, $modifiers] = $this->splitRawModifier($modifiers);

        $key = str_replace(['(', ')'], ["['", "']"], $key);
        $session = null;
        if (strpos($key, '$_SESSION') !== false) {
            $session = $_SESSION;
            if (isset($session['mgrFormValues'])) {
                unset($session['mgrFormValues']);
            }
            if (isset($session['token'])) {
                unset($session['token']);
            }
        }
        if ($session !== null && $key === '$_SESSION') {
            $value = print_r($session, true);
        } elseif ($this->isSuperGlobalAccessor($key) && strpos($key, '[') !== false) {
            $value = $this->fetchSuperGlobalValue($key, $session);
        } elseif ($this->isSuperGlobalAccessor($key)) {
            $source = $this->getSuperGlobalSource(substr($key, 2), $session);
            $value = (is_array($source) && count($source) > 0) ? print_r($source, true) : '';
        } else {
            $value = '';
        }

        $name = $this->superGlobalName($key);
        // タグの記号を崩す対象（GET・POST・REQUEST・COOKIE・SERVER）と、HTML エスケープの対象（GET・POST・REQUEST）を分ける。
        // COOKIE・SERVER の値は HTML エスケープしない（今までの出力を変えない。タグの記号だけ崩す）。
        // SERVER は HTTP_*・REQUEST_URI・QUERY_STRING などリクエストから来る値を含み、起動時の sanitizeVars() は
        // その一部（4 キー）を hsc() するだけでタグの記号を崩さない。SERVER_NAME などサーバーの値にタグの記号は
        // ふつう含まれず、崩しても実害が無いので、キーで分けず SERVER 全体を対象にする
        $breakTags = in_array($name, ['GET', 'POST', 'REQUEST', 'COOKIE', 'SERVER'], true);
        $escapeHtml = in_array($name, ['GET', 'POST', 'REQUEST'], true);
        if ($breakTags) {
            // 差し込む値にタグの記号を残さない。起動時と同じ無害化を、設定（sanitize_gpc）や
            // フロントの $_POST かどうかに依らずかける。修飾子が値をタグとして解析する前にかける。
            // COOKIE は起動時に同じ無害化を受けていて（sanitize_gpc 有効時）、重ねてかけても結果は変わらない。
            // SERVER の一部は起動時に hsc() だけを受けている（タグの記号は残る）
            $values = [$value];
            $this->sanitize_gpc($values);
            $value = $values[0];
        }

        if ($modifiers !== false) {
            // タグの記号を崩す対象の値は、修飾子を 1 つ当てるたびに結果のタグの記号を崩す（:urldecode などで戻したタグを、
            // 続く :summary などが解析しないため）。修飾子が作った文字参照は崩さないよう、タグの記号だけにする
            $value = $this->applyFilter($value, $modifiers, $key, $breakTags);
        }

        // HTML エスケープの対象は、HTML として解釈されないように、修飾子の後でエスケープする（:raw のときはしない）。
        // 修飾子を当てたときは、:hsc などで既にエスケープした文字参照を二重にしない（double_encode = false）
        if ($escapeHtml && !$raw) {
            $value = hsc($value, ENT_QUOTES | ENT_SUBSTITUTE | ENT_HTML401, null, $modifiers === false);
        }

        return $value;
    }

    // 値（配列なら中の文字列すべて）のタグの記号を崩す。文字列でない値はそのまま返す
    public function breakTagDelimitersRecursive($value)
    {
        if (!is_array($value)) {
            return is_string($value) ? self::breakTagDelimiters($value) : $value;
        }
        array_walk_recursive($value, static function (&$item) {
            if (is_string($item)) {
                $item = self::breakTagDelimiters($item);
            }
        });

        return $value;
    }

    // 最初の修飾子が raw なら、[[$_GET[...]]] などの自動のエスケープを外す。残りの修飾子はそのまま使う
    private function splitRawModifier($modifiers)
    {
        if ($modifiers === false) {
            return [false, false];
        }
        if ($modifiers === 'raw') {
            return [true, false];
        }
        if (strpos($modifiers, 'raw:') === 0) {
            $rest = substr($modifiers, strlen('raw:'));
            return [true, $rest === '' ? false : $rest];
        }

        return [false, $modifiers];
    }

    private function isSuperGlobalAccessor($key)
    {
        return $this->superGlobalName($key) !== '';
    }

    // '$_GET[...]' の 'GET' のように、タグが指すスーパーグローバルの名前を返す。当たらなければ空文字
    private function superGlobalName($key)
    {
        return $this->matchSuperGlobal($key)[1] ?? '';
    }

    private function matchSuperGlobal($key)
    {
        if (!preg_match('/^\$_(GET|POST|REQUEST|SESSION|COOKIE|SERVER)(\[.*)?$/s', $key, $matches)) {
            return [];
        }

        return $matches;
    }

    private function fetchSuperGlobalValue($key, $session)
    {
        $matches = $this->matchSuperGlobal($key);
        if (!$matches) {
            return '';
        }

        $target = $matches[1];
        $path = $this->convertBracketToDot($matches[2] ?? '');
        $superGlobal = $this->getSuperGlobalSource($target, $session);

        if ($path === '') {
            return $superGlobal;
        }

        return array_get($superGlobal, $path, '');
    }

    private function convertBracketToDot($path)
    {
        if ($path === '') {
            return '';
        }

        preg_match_all("/\[['\"]?([^'\"\]]+)['\"]?\]/", $path, $matches);

        return empty($matches[1]) ? '' : implode('.', $matches[1]);
    }

    private function getSuperGlobalSource($key, $session)
    {
        switch ($key) {
            case 'GET':
                return getv();
            case 'POST':
                return postv();
            case 'REQUEST':
                // $_REQUEST は php.ini の設定次第で cookie を含むので、GET・POST だけを読む anyv() を使う
                return anyv();
            case 'SESSION':
                return $session ?? $_SESSION;
            case 'COOKIE':
                return cookiev();
            case 'SERVER':
                return $_SERVER;
        }

        return [];
    }

    private function _get_snip_result($piece)
    {
        if (ltrim($piece) !== $piece) {
            return '';
        }

        $snip_call = $this->_split_snip_call($piece);

        [$key, $modifiers] = $this->splitKeyAndFilter($snip_call['name']);

        $snippetObject = $this->_getSnippetObject($key);
        if (!$snippetObject) {
            return '';
        }
        // manifest.json を読めないスニペットは動かさない（キャッシュの Props が null）
        if (array_key_exists('properties', $snippetObject) && $snippetObject['properties'] === null) {
            $this->refuseElement('snippet', $key);
            return '';
        }

        $snip_call['name'] = $key;
        $previous = $this->enterSnippet($key);

        // current params
        $params = $this->getParamsFromString($snip_call['params']);
        // 呼び出しに書いた引数だけ（既定値と合わせる前）
        $this->event->callParams = $params;

        if (isset($snippetObject['properties'])) {
            if (is_array($snippetObject['properties'])) {
                $default_params = $snippetObject['properties'];
            } else {
                $default_params = $this->parseProperties($snippetObject['properties']);
            }
            $params = array_merge($default_params, $params);
        }
        $this->noteExpansionCrossing("[[{$key}]]", serialize($params));
        $errorReporting = $snippetObject['error_reporting'] ?? EvoErrorReporting::INHERIT;
        $this->currentSnippetCode = $snippetObject['content'];
        $value = $this->evalSnippet($snippetObject['content'], $params, $errorReporting);
        $this->leaveSnippet($previous);

        if ($modifiers !== false) {
            $value = $this->applyFilter($value, $modifiers, $key);
        }

        // 配列は str_replace の置換値や出力に使用不可（PHP 8.1+ TypeError）。タグの出力としては空にする
        if (is_array($value)) {
            $value = '';
        }

        if ($this->dumpSnippets) {
            $tpl = '<div style="background-color:#fff;padding:1em;border:1px solid #ccc;border-radius:8px;margin-bottom:1em;">%s</div>';
            $piece = sprintf($tpl, nl2br(str_replace(' ', '&nbsp;', $this->htmlspecialchars('[[' . $piece . ']]'))));
            $params = sprintf($tpl, nl2br(str_replace(' ', '&nbsp;', $this->htmlspecialchars(print_r($params, true)))));
            $code = sprintf($tpl, nl2br(str_replace(' ', '&nbsp;', $this->htmlspecialchars($value))));
            $this->dumpSnippetsCode[] = sprintf(
                '<fieldset style="margin-bottom:1em;"><legend><b>Output of %s</b></legend>%s%s%s</fieldset>',
                $key,
                $piece,
                $params,
                $code
            );
        }
        return $value;
    }

    private function getParamsFromString($string = '') // _snipParamsToArray()
    {
        if (empty($string)) {
            return [];
        }

        if (strpos($string, '&_PHX_INTERNAL_') !== false) {
            $string = str_replace(['&_PHX_INTERNAL_091_&', '&_PHX_INTERNAL_093_&'], ['[', ']'], $string);
        }

        $_ = $this->documentOutput;
        $this->documentOutput = $string;
        $this->invokeEvent('OnParseDocument');
        $string = $this->documentOutput;
        $this->documentOutput = $_;

        $_tmp = $string;
        $_tmp = ltrim($_tmp, '?&');
        $temp_params = [];
        $params = [];
        $key = '';
        $value = null;
        while ($_tmp !== '') {
            $bt = $_tmp;
            $char = substr($_tmp, 0, 1);
            $_tmp = substr($_tmp, 1);

            if ($char === '=') {
                $_tmp = trim($_tmp);
                $delim = substr($_tmp, 0, 1);
                if (in_array($delim, ['"', "'", '`'])) {
                    $delimParts = explode($delim, $_tmp, 3);
                    $value = $delimParts[1] ?? '';
                    $_tmp = $delimParts[2] ?? '';
                    while (strpos(trim($_tmp), '//') === 0) {
                        $_ = $_tmp;
                        $_tmp = strstr(trim($_tmp), "\n");
                        if ($_tmp === $_) {
                            break;
                        }
                    }
                    $i = 0;
                    while ($delim === '`' && substr(trim($_tmp), 0, 1) !== '&' && 1 < substr_count($_tmp, '`')) {
                        [$inner, $outer, $_tmp] = explode('`', $_tmp, 3);
                        $value .= "`{$inner}`{$outer}";
                        $i++;
                        if (20 < $i) {
                            exit('The nest of values are hard to read. Please use three different quotes.');
                        }
                    }
                    if ($i && $delim === '`') {
                        $value = rtrim($value, '`');
                    }
                } elseif (strpos($_tmp, '&') !== false) {
                    [$value, $_tmp] = explode('&', $_tmp, 2);
                    $value = trim($value);
                } else {
                    $value = $_tmp;
                    $_tmp = '';
                }
            } elseif ($char === '&') {
                if (trim($key) !== '') {
                    $value = '1';
                } else {
                    continue;
                }
            } elseif ($_tmp === '') {
                $key .= $char;
                $value = '1';
            } elseif ($key !== '' || trim($char) !== '') {
                $key .= $char;
            }

            if (isset($value) && $value !== null) {
                if (strpos($key, 'amp;') !== false) {
                    $key = str_replace('amp;', '', $key);
                }
                $key = trim($key);
                if (strpos($value, '[!') !== false) {
                    $value = str_replace(['[!', '!]'], ['[[', ']]'], $value);
                }
                $value = $this->mergeDocumentContent($value);
                $value = $this->mergeSettingsContent($value);
                $value = $this->mergeChunkContent($value);
                $value = $this->evalSnippets($value);
                if (strpos($value, '@CODE:') === false) {
                    $value = $this->mergePlaceholderContent($value);
                }

                $temp_params[][$key] = $value;
                $key = '';
                $value = null;

                $_tmp = ltrim($_tmp, " ,\t");
                if (strpos($_tmp, '//') === 0) {
                    $_tmp = strstr($_tmp, "\n");
                }
            }

            if ($_tmp === $bt) {
                $key = trim($key);
                if ($key !== '') {
                    $temp_params[][$key] = '';
                }
                break;
            }
        }
        // スニペットコールのパラメータを配列にも対応
        foreach ($temp_params as $p) {
            $k = key($p);
            if (substr($k, -2) === '[]') {
                $k = substr($k, 0, -2);
                $params[$k][] = current($p);
            } elseif (strpos($k, '[') !== false && substr($k, -1) === ']') {
                [$k, $subk] = explode('[', $k, 2);
                $params[$k][substr($subk, 0, -1)] = current($p);
            } else {
                $params[$k] = current($p);
            }
        }

        return $params;
    }

    private function _getSplitPosition($str)
    {
        $pos = false;
        $closeOpt = false;
        $maybePos = false;
        $inFilter = false;
        $qpos = strpos($str, '?');
        $strlen = strlen($str);
        for ($i = 0; $i < $strlen; $i++) {
            $c = substr($str, $i, 1);
            $cc = substr($str, $i, 2);
            if (!$inFilter) {
                if ($c === ':') {
                    $inFilter = true;
                } elseif ($c === '?') {
                    $pos = $i;
                } elseif ($c === ' ') {
                    $maybePos = $i;
                } elseif ($c === '&' && $maybePos) {
                    $pos = $maybePos;
                } elseif ($c === '&' && !$qpos) {
                    $pos = $i;
                } elseif ($c === "\n") {
                    $pos = $i;
                } else {
                    $pos = false;
                }
            } else {
                if ($cc == $closeOpt) {
                    $closeOpt = false;
                } elseif ($c == $closeOpt) {
                    $closeOpt = false;
                } elseif ($closeOpt) {
                    continue;
                } elseif ($cc === "('") {
                    $closeOpt = "')";
                } elseif ($cc === '("') {
                    $closeOpt = '")';
                } elseif ($cc === '(`') {
                    $closeOpt = '`)';
                } elseif ($c === '(') {
                    $closeOpt = ')';
                } elseif ($c === '?') {
                    $pos = $i;
                } elseif (
                    $c === ' '
                    && $qpos === false
                ) {
                    $pos = $i;
                } else {
                    $pos = false;
                }
            }
            if ($pos) {
                break;
            }
        }

        return $pos;
    }

    private function _split_snip_call($call)
    {
        $spacer = hash('crc32b', 'dummy');
        if (strpos($call, ']]>') !== false) {
            $call = str_replace(']]>', "]{$spacer}]>", $call);
        }

        $splitPosition = $this->_getSplitPosition($call);

        if ($splitPosition !== false) {
            $name = substr($call, 0, $splitPosition);
            $params = substr($call, $splitPosition + 1);
        } else {
            $name = $call;
            $params = '';
        }

        $snip['name'] = trim($name);
        if (strpos($params, $spacer) !== false) {
            $params = str_replace("]{$spacer}]>", ']]>', $params);
        }
        $snip['params'] = ltrim($params, "?& \t\n");

        return $snip;
    }

    private function _getSnippetObject($snip_name)
    {
        if (!isset($this->snippetCache[$snip_name])) {
            return false;
        }
        $snippetObject['name'] = $snip_name;
        $snippetObject['content'] = $this->snippetCache[$snip_name];

        // Props が null（manifest.json を読めない）のときも運ぶ
        if (array_key_exists($snip_name . 'Props', $this->snippetCache)) {
            $snippetObject['properties'] = $this->snippetCache[$snip_name . 'Props'];
        }

        if (isset($this->snippetCache[$snip_name . 'ErrorReporting'])) {
            $snippetObject['error_reporting'] = $this->snippetCache[$snip_name . 'ErrorReporting'];
        }

        return $snippetObject;
    }

    /** 全部のスニペットを DB から読む。要求の始め（getSettings()）と、サイトのキャッシュを消したあと（synccache）に呼ぶ */
    public function setSnippetCache()
    {
        // error_reporting 列はアップデーターで足す。DB の更新前でも動くよう、列を指定せずに読む
        $rs = db()->select('*', '[+prefix+]site_snippets');
        while ($row = db()->getRow($rs)) {
            $name = $row['name'];
            $this->snippetCache[$name] = $row['snippet'];
            $this->snippetCache["{$name}Props"] = $this->runtimeProperties($row);
            $this->snippetCache["{$name}ErrorReporting"] = $row['error_reporting'] ?? EvoErrorReporting::INHERIT;
        }
    }

    private function getPluginCache()
    {
        $plugins = @include(MODX_CACHE_PATH . 'plugin.siteCache.idx.php');

        if ($plugins) {
            $this->pluginCache = $plugins;
        }

        return false;
    }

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

    /**
     * name: parseDocumentSource - used by parser
     * desc: return document source aftering parsing tvs, snippets, chunks, etc.
     */
    public function parseDocumentSource($source)
    {
        $orgDocumentOutput = $this->documentOutput;
        $i = 0;
        while ($i < $this->maxParserPasses) {
            $bt = md5($source);
            // invoke OnParseDocument event
            $this->documentOutput = $source; // store source code so plugins can
            $this->invokeEvent('OnParseDocument'); // work on it via $modx->documentOutput
            $source = $this->documentOutput;

            $source = $this->preprocessPass($source, 'apply');

            if (strpos($source, '[+@') !== false) {
                $source = $this->mergeInlineFilter($source);
            }
            if (strpos($source, '[*') !== false) {
                $source = $this->mergeDocumentContent($source);
            }
            if (strpos($source, '[(') !== false) {
                $source = $this->mergeSettingsContent($source);
            }
            if (strpos($source, '{{') !== false) {
                $source = $this->mergeChunkContent($source);
            }
            if (strpos($source, '[[') !== false) {
                $source = $this->evalSnippets($source);
            }
            if (
                strpos($source, '[+') !== false
                && !$this->getTagsFromContent($source, '[[', ']]')
            ) {
                $source = $this->mergePlaceholderContent($source);
            }

            if (strpos($source, '[~') !== false && strpos($source, '[~[+') === false) {
                $source = $this->rewriteUrls($source);
            }

            if ($bt === md5($source)) {
                break;
            }

            $i++;
        }
        $this->documentOutput = $orgDocumentOutput; //Return to original output
        return $source;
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

    # Returns true if user has the currect permission
    function hasPermission($key = null)
    {

        if ($this->session('mgrPermissions')) {
            if (!$key) {
                return print_r(sessionv('mgrPermissions'), true);
            }
            return ($this->session('mgrPermissions.' . $key) == 1);
        }
        return false;
    }

    # Returns true if parser is executed in backend (manager) mode
    function isBackend()
    {
        return defined('IN_MANAGER_MODE') && IN_MANAGER_MODE == 'true';
    }

    # Returns true if parser is executed in frontend mode
    function isFrontend()
    {
        return !(defined('IN_MANAGER_MODE') && IN_MANAGER_MODE == 'true');
    }

    /**
     * 公開側で、管理画面にログイン中の利用者が文書グループの絞り込みを受けないか（#1338）。
     * 定義は ManagerAPI::bypassesDocumentGroups()。ログインしていない閲覧では ManagerAPI を読み込まない。
     * 公開側の privateweb の判定に使い、use_udperms は見ない（管理画面側は ManagerAPI::documentAccessCondition()）
     *
     * @return bool
     */
    public function managerBypassesDocumentGroups()
    {
        return (bool)$this->isLoggedIn('mgr') && manager()->bypassesDocumentGroups();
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
                if ($this->config('friendly_alias_urls')) {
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

    public function getConfig($name = '', $default = '')
    {
        return $this->config($name, $default);
    }

    public function getChunk($chunk_name)
    {
        $chunk_name = trim($chunk_name);
        if ($chunk_name === '') {
            return false;
        }

        if (isset($this->chunkCache[$chunk_name])) {
            return $this->_return_chunk_value(
                $chunk_name,
                $this->chunkCache[$chunk_name],
                true
            );
        }

        if (strpos($chunk_name, '@FILE') === 0) {
            return $this->_return_chunk_value(
                $chunk_name,
                $this->atBindFile($chunk_name),
                false
            );
        }

        return $this->_return_chunk_value(
            $chunk_name,
            !$this->hasChunk($chunk_name) ? '' : $this->chunkCache[$chunk_name],
            false
        );
    }

    public function hasChunk($chunk_name)
    {
        static $db = null;
        if ($db === null) {
            $db = [];
            $rs = db()->select(
                'name,snippet,published',
                '[+prefix+]site_htmlsnippets',
                'published=1'
            );
            while ($row = db()->getRow($rs)) {
                $db[$row['name']] = $row;
                $this->chunkCache[$row['name']] = $row['snippet'];
            }
        }
        return isset($db[$chunk_name]);
    }

    private function _return_chunk_value($chunk_name, $value, $isCache)
    {
        $params = [
            'name' => $chunk_name,
            'value' => $value,
            'isCache' => $isCache
        ];
        $this->invokeEvent('OnCallChunk', $params);
        return $value;
    }

    public function parseChunk($chunkName, $ph, $left = '{', $right = '}', $mode = 'chunk')
    {
        if (!is_array($ph)) {
            return false;
        }

        $tpl = ($mode === 'chunk') ? $this->getChunk($chunkName) : $chunkName;

        if (strpos($tpl, '{{') !== false) {
            return $this->parseText($tpl, $ph, '{{', '}}');
        }
        return $this->parseText($tpl, $ph, $left, $right);
    }

    public function parseText($tpl = '', $ph = [], $left = '[+', $right = '+]', $execModifier = true)
    {
        if (is_array($tpl) && !is_array($ph)) {
            [$tpl, $ph] = [$ph, $tpl];
        } // ditto->paginate()

        if (is_array($tpl)) {
            $tpl = implode('', $tpl);
        }

        if (strpos($tpl, '@') === 0) {
            $tpl = $this->atBind($tpl);
        }

        if (!$ph || !$tpl) {
            return $tpl;
        }

        if (strpos($tpl, '<@LITERAL>') !== false) {
            $tpl = $this->escapeLiteralTagsContent($tpl);
        }
        $matches = $this->getTagsFromContent($tpl, $left, $right);
        if (!$matches) {
            return $tpl;
        }

        foreach ($matches[1] as $i => $key) {
            if (strpos($key, ':') !== false && $execModifier) {
                [$key, $modifiers] = $this->splitKeyAndFilter($key);
            } else {
                $modifiers = false;
            }

            if (strpos($key, '@') !== false) {
                [$key, $context] = explode('@', $key, 2);
            } else {
                [$key, $context] = [$key, ''];
            }

            if (!isset($ph['parent'])) {
                $ph['parent'] = false;
            }

            if ($key === '') {
                $key = 'value';
            }

            if (!isset($ph[$key]) && !$context) {
                continue;
            } elseif ($context) {
                $value = $this->_contextValue("{$key}@{$context}", $ph['parent']);
            } else {
                $value = $ph[$key];
            }

            if ($modifiers !== false) {
                if (strpos($modifiers, $left) !== false) {
                    $modifiers = $this->parseText($modifiers, $ph, $left, $right);
                }
                $value = $this->applyFilter($value, $modifiers, $key);
            }
            // 配列は str_replace の置換値に使用不可（PHP 8.1+ TypeError）。整数・ブール等のスカラーは文字列化して通す
            if (is_array($value)) {
                continue;
            }
            $tpl = str_replace($matches[0][$i], (string) $value, $tpl);
        }

        return $tpl;
    }

    public function parseList($tpl = '', $multiPH = [])
    {

        if (empty($multiPH) || empty($tpl)) {
            return $tpl;
        }
        if (strpos($tpl, '@') === 0) {
            $tpl = $this->atBind($tpl);
        }

        foreach ($multiPH as $ph) {
            $_[] = $this->parseText($tpl, $ph);
        }
        return implode("\n", $_);
    }

    public function toDateFormat($timestamp = 0, $mode = '')
    {
        switch ($this->config('datetime_format', 'YYYY/mm/dd')) {
            case 'YYYY/mm/dd':
                $dateFormat = '%Y/%m/%d';
                break;
            case 'dd-mm-YYYY':
                $dateFormat = '%d-%m-%Y';
                break;
            case 'mm/dd/YYYY':
                $dateFormat = '%m/%d/%Y';
                break;
            default:
                $dateFormat = '%Y/%m/%d';
        }

        // 書式だけを返すときは $timestamp を見ない
        if ($mode == 'formatOnly') {
            return $dateFormat;
        }

        if ($timestamp === null || $timestamp === '') {
            return '';
        }

        if (!is_numeric($timestamp)) {
            $timestamp = trim((string)$timestamp);
        }

        if ($timestamp === '' || ($timestamp == 0 && $mode === '')) {
            return '';
        }

        $timestamp = (int)$timestamp;

        if (empty($mode)) {
            return $this->mb_strftime($dateFormat . " %H:%M:%S", $timestamp);
        }
        if ($mode == 'dateOnly') {
            return $this->mb_strftime($dateFormat, $timestamp);
        }
        return '';
    }

    public function toTimeStamp($str, $default = '')
    {
        if ($str === null || $str === '') {
            return $default;
        }

        if (!is_numeric($str)) {
            $str = trim((string)$str);
        }

        if ($str === '') {
            return $default;
        }
        if (preg_match('@^[0-9]+$@', $str)) {
            return $str;
        }

        // 日付のあとは、空白 1 つと「時[:分[:秒]]」（各 1〜2 桁）だけを受け付け、ほかは解釈できない日付にする
        $time = '(?: (?<H>[0-9]{1,2})(?::(?<M>[0-9]{1,2})(?::(?<S>[0-9]{1,2}))?)?)?';
        switch ($this->config('datetime_format', 'YYYY/mm/dd')) {
            case 'YYYY/mm/dd':
                $date = '(?<Y>[0-9]{4})/(?<m>[0-9]{2})/(?<d>[0-9]{2})';
                break;
            case 'dd-mm-YYYY':
                $date = '(?<d>[0-9]{2})-(?<m>[0-9]{2})-(?<Y>[0-9]{4})';
                break;
            case 'mm/dd/YYYY':
                $date = '(?<m>[0-9]{2})/(?<d>[0-9]{2})/(?<Y>[0-9]{4})';
                break;
            default:
                return $default;
        }
        if (!preg_match("@^{$date}{$time}$@D", $str, $match)) {
            return '';
        }
        // 時刻を省いた入力は 0 時 0 分 0 秒
        [$Y, $m, $d, $H, $M, $S] = [(int)$match['Y'], (int)$match['m'], (int)$match['d'], (int)($match['H'] ?? 0), (int)($match['M'] ?? 0), (int)($match['S'] ?? 0)];
        // 存在しない月日・時刻（13 月、2 月 30 日、25 時など）は、mktime() に繰り上げさせず解釈できない日付にする
        if (!checkdate($m, $d, $Y) || $H > 23 || $M > 59 || $S > 59) {
            return '';
        }
        $timeStamp = mktime($H, $M, $S, $m, $d, $Y);
        // 32bit の PHP は、表せない日時（1901〜2038 年の外）で false を返す。0（空）と区別できるよう解釈できない日付にする
        return $timeStamp === false ? '' : $timeStamp;
    }

    /**
     * 日付の入力を、DB の日時の列（signed int）に入れるタイムスタンプにする。保存の前の確かめは、すべてこれで行う。
     * 空（空白だけを含む）は 0、解釈できない日付（toTimeStamp() が空文字を返すもの）と、
     * 列に入らない日時（1901〜2038 年の外）は null を返す。整数と整数の文字列（負を含む。保存済みの時刻）は
     * そのまま、範囲だけを確かめる（dateInputValue() と同じ見分け方）
     *
     * @param mixed $value 入力欄の文字列、または保存済みの時刻
     */
    public function parseDateInput($value): ?int
    {
        if (is_int($value)) {
            $timestamp = $value;
        } else {
            if ($value === null) {
                return 0;
            }
            if (!is_scalar($value)) {
                return null;
            }
            $value = trim((string)$value);
            if ($value === '') {
                return 0;
            }
            if (preg_match('/^-?[0-9]+$/', $value)) {
                // 整数に収まらない桁（32bit の PHP では 11 桁など）は、(int) で上限に丸めず解釈できない値にする
                $timestamp = $value + 0;
                if (!is_int($timestamp)) {
                    return null;
                }
            } else {
                $timestamp = $this->toTimeStamp($value);
                if ($timestamp === '') {
                    return null;
                }
                $timestamp = (int)$timestamp;
            }
        }
        if ($timestamp < -2147483648 || 2147483647 < $timestamp) {
            return null;
        }
        return $timestamp;
    }

    public function mb_strftime($format = '%Y/%m/%d', $timestamp = '')
    {
        global $_lc;

        if (stripos($format, '%a') !== false) {
            $this->loadLexicon('locale');
        }

        if (isset($_lc['days.short'])) {
            $a = explode(',', $_lc['days.short']);
        } else {
            $a = explode(',', 'Sun, Mon, Tue, Wed, Thu, Fri, Sat');
        }
        if (isset($_lc['days.wide'])) {
            $A = explode(',', $_lc['days.wide']);
        } else {
            $A = explode(',', 'Sunday,Monday,Tuesday,Wednesday,Thursday,Friday,Saturday');
        }

        if ($timestamp === '') {
            return '';
        }

        $date = new DateTime();
        $date->setTimestamp($timestamp);

        $w = $date->format('w');
        $ampm = ($date->format('H') < 12) ? 'am' : 'pm';
        $p = ['am' => 'AM', 'pm' => 'PM'];
        $P = ['am' => 'am', 'pm' => 'pm'];

        if (strpos(PHP_OS, 'WIN') === 0) {
            $format = str_replace('%-', '%#', $format);
        }

        $replacements = [
            '%a' => $a[$w],
            '%A' => $A[$w],
            '%p' => $p[$ampm],
            '%P' => $P[$ampm],
            '%Y' => $date->format('Y'),
            '%y' => $date->format('y'),
            '%m' => $date->format('m'),
            '%B' => $date->format('F'),
            '%b' => $date->format('M'),
            '%d' => $date->format('d'),
            '%e' => $date->format('j'),
            '%H' => $date->format('H'),
            '%I' => $date->format('h'),
            '%M' => $date->format('i'),
            '%S' => $date->format('s'),
            '%w' => $date->format('w'),
            '%j' => $date->format('z'),
            '%U' => $date->format('W'),
            '%W' => $date->format('W'),
            '%C' => floor($date->format('Y') / 100),
            '%u' => $date->format('N'),
            '%V' => $date->format('W'),
            '%z' => $date->format('O'),
            '%Z' => $date->format('T'),
            '%G' => $date->format('o'),
            '%g' => $date->format('y'),
            '%c' => $date->format('c'),
            '%x' => $date->format('Y-m-d'),
            '%X' => $date->format('H:i:s'),
            '%%' => '%',
            '%-m' => $date->format('n'),
            '%-d' => $date->format('j'),
            '%曜' => ['日', '月', '火', '水', '木', '金', '土'][$date->format('w')],
            // 必要に応じて他のフォーマットも追加
        ];

        return strtr($format, $replacements);
    }

    #::::::::::::::::::::::::::::::::::::::::
    # Added By: Raymond Irving - MODx
    #

    // Modified by Raymond for TV - Orig Modified by Apodigm - DocVars
    # returns a single TV record. $idnames - can be an id or name that belongs the template that the current document is using
    public function getTemplateVar($idname = '', $fields = '*', $docid = '', $published = 1)
    {
        if ($idname == '') {
            return false;
        }

        $result = $this->getTemplateVars([$idname], $fields, $docid, $published, '', '');
        return ($result != false) ? $result['0'] : false;
    }

    # returns an array of TV records. $idnames - can be an id or name that belongs the template that the current document is using
    public function getTemplateVars($idnames = '*', $fields = '*', $docid = '', $published = 1, $sort = 'rank', $dir = 'ASC')
    {
        // get document record
        if ($docid === '' && $this->documentIdentifier) {
            $docid = $this->documentIdentifier;
        }

        // プレビューのテンプレートを当てるのは、プレビュー中の文書だけ（ほかの文書は自分のテンプレートの TV を引く）
        if (array_get($this->previewObject, 'template') && $docid == $this->documentIdentifier) {
            $resource = $this->getDocument($docid, '*', null); //Ignore published when the preview.
            $resource['template'] = $this->previewObject['template'];
        } elseif ($docid == $this->documentIdentifier) {
            $resource = $this->documentObject;
        } else {
            $resource = $this->getDocument($docid, '*', $published);
        }

        if (!$resource) {
            return false;
        }
        // "tv1,tv2" is a list of names (the SQL below matches a single name otherwise)
        if (is_string($idnames) && $idnames !== '*' && strpos($idnames, ',') !== false) {
            $idnames = array_values(array_filter(array_map('trim', explode(',', $idnames)), 'strlen'));
            if (!$idnames) {
                return false;
            }
        }
        // names to match the built-in fields (pagetitle etc.); $idnames is quoted for SQL below
        $names = is_array($idnames) ? $idnames : explode(',', (string)$idnames);
        if (!$resource['template']) {
            $result = [];
            foreach ($resource as $key => $value) {
                // TVs merged into documentObject are arrays: not built-in fields
                if (is_array($value)) {
                    continue;
                }
                if ($idnames === '*' || in_array($key, $names)) {
                    $result[] = ['name' => $key, 'value' => $value];
                }
            }
            return $result;
        }

        // column names only ("*", "" or anything else falls back to all columns)
        $columns = $this->columnNames($fields);
        $fields = sprintf(
            "%s, IF(tvc.value!='',tvc.value,tv.default_text) as value",
            $columns ? $this->join(',', $columns, 'tv.') : 'tv.*'
        );
        $sort = $this->columnNames($sort);
        $dir = strtoupper(trim((string)$dir)) === 'DESC' ? 'DESC' : 'ASC';

        if (is_array($idnames) && !empty($idnames)) {
            // every element is a tv.name; positive integers are also looked up as tv.id
            // (a TV can be named with digits only, e.g. "2024")
            $ids = [];
            $tvNames = [];
            foreach ($idnames as $idname) {
                if (preg_match('@^[1-9][0-9]*$@', (string)$idname)) {
                    $ids[] = (int)$idname;
                }
                $tvNames[] = db()->escape($idname);
            }
            $conditions = [];
            if ($ids) {
                $conditions[] = sprintf('tv.id IN (%s)', implode(',', $ids));
            }
            if ($tvNames) {
                $conditions[] = sprintf("tv.name IN ('%s')", implode("','", $tvNames));
            }
            $where = sprintf('(%s)', implode(' OR ', $conditions));
        } elseif ($idnames === '*') {
            $where = 'tv.id<>0';
        } elseif (preg_match('@^[1-9][0-9]*$@', $idnames)) {
            $where = sprintf('tv.id=%s', $idnames);
        } elseif (strpos($idnames, "'") === 0) {
            $where = sprintf("tv.name IN (%s)", $idnames);
        } else {
            $where = sprintf("tv.name='%s'", db()->escape($idnames));
        }

        $result = [];
        $rs = db()->select(
            $fields,
            [
                '[+prefix+]site_tmplvars tv',
                'INNER JOIN [+prefix+]site_tmplvar_templates tvtpl  ON tvtpl.tmplvarid = tv.id',
                sprintf(
                    "LEFT JOIN [+prefix+]site_tmplvar_contentvalues tvc ON tvc.tmplvarid=tv.id AND tvc.contentid='%d'",
                    (int)$docid
                )
            ],
            sprintf('%s AND tvtpl.templateid=%d', $where, (int)$resource['template']),
            $sort ? sprintf('%s %s', $this->join(',', $sort, 'tv.'), $dir) : ''
        );
        while ($row = db()->getRow($rs)) {
            $result[] = $row;
        }

        // get default/built-in template variables
        ksort($resource);
        foreach ($resource as $key => $value) {
            // TVs merged into documentObject are arrays and come from the query above
            if (is_array($value)) {
                continue;
            }
            if ($idnames === '*' || in_array($key, $names)) {
                $result[] = ['name' => $key, 'value' => $value];
            }
        }
        return $result;
    }

    # returns an associative array containing TV rendered output values. $idnames - can be an id or name that belongs the template that the current document is using
    function getTemplateVarOutput($idnames = '*', $docid = '', $published = 1, $sep = '')
    {
        if (is_array($idnames) && empty($idnames)) {
            return false;
        }

        if (is_string($idnames) && strpos($idnames, ',') !== false) {
            $idnames = explode(',', $idnames);
        }
        $vars = ($idnames == '*' || is_array($idnames)) ? $idnames : [$idnames];
        if (!preg_match('@^[1-9][0-9]*$@', $docid)) {
            $docid = $this->documentIdentifier;
        }
        $result = $this->getTemplateVars($vars, '*', $docid, $published, '', ''); // remove sort for speed
        if ($result == false) {
            return false;
        }

        $output = [];
        foreach ($result as $row) {
            if (!empty($this->previewObject[$row['name']]) && $docid == $this->documentIdentifier) {
                //Load preview
                $row['value'] = $this->previewObject[$row['name']];
            }

            // built-in fields (pagetitle etc.) have no display format
            if (!isset($row['type']) && !is_array($row['value'])) {
                $output[$row['name']] = $row['value'];
                continue;
            }

            if (!is_array($row['value'])) {
                $row['docid'] = $docid;
                if (isset($row['sep'])) {
                    $row['sep'] = $row['sep'];
                }
                $output[$row['name']] = $this->tvProcessor($row);
            } else {
                $row['value']['docid'] = $docid;
                $row['value']['sep'] = $sep;
                $output[$row['name']] = $this->tvProcessor($row['value']);
            }
        }
        return $output;
    }

    # returns the full table name based on db settings
    public function getFullTableName($tbl)
    {
        return db()->getFullTableName($tbl);
    }

    # return placeholder value
    public function ph($name = null, $default = '')
    {
        if (!$name) {
            return $this->placeholders;
        }
        return $this->placeholders[$name] ?? $default;
    }

    # sets a value for a placeholder
    public function setPh($name, $value)
    {
        $this->placeholders[$name] = $value;
    }

    # return placeholder value
    public function getPlaceholder($name = null, $default = '')
    {
        return $this->ph($name, $default);
    }

    # sets a value for a placeholder
    public function setPlaceholder($name, $value)
    {
        $this->setPh($name, $value);
    }

    # set arrays or object vars as placeholders
    public function toPlaceholders($ph, $prefix = '')
    {
        if (is_object($ph)) {
            $ph = get_object_vars($ph);
        }
        if (is_array($ph)) {
            foreach ($ph as $key => $value) {
                $this->toPlaceholder($key, $value, $prefix);
            }
        }
    }

    public function toPlaceholder($key, $value, $prefix = '')
    {
        if (is_array($value) || is_object($value)) {
            $this->toPlaceholders(
                $value,
                sprintf('%s%s.', $prefix, $key)
            );
            return;
        }
        $this->setPlaceholder(
            sprintf('%s%s', $prefix, $key),
            $value
        );
    }

    # returns the virtual relative path to the manager folder
    public function getManagerPath()
    {
        return MODX_BASE_URL . 'manager/';
    }

    # returns the virtual relative path to the cache folder
    # Returns current user id
    public function getLoginUserID($context = '')
    {
        if ($context && sessionv("{$context}Validated")) {
            return sessionv("{$context}InternalKey");
        }

        if ($this->isFrontend() && sessionv('webValidated')) {
            return sessionv('webInternalKey');
        }

        if ($this->isBackend() && sessionv('mgrValidated')) {
            return sessionv('mgrInternalKey', 0);
        }

        return false;
    }

    # Returns an array of document groups that current user is assigned to.
    # This function will first return the web user doc groups when running from frontend otherwise it will return manager user's docgroup
    # Set $resolveIds to true to return the document group names
    public function getUserDocGroups($resolveIds = false)
    {
        $dg = []; // add so
        $dgn = [];

        if (sessionv('webDocgroups') && sessionv('webValidated') && $this->isFrontend()) {
            $dg = sessionv('webDocgroups');
            if (sessionv('webDocgrpNames')) {
                $dgn = sessionv('webDocgrpNames'); //add so
            }
        }

        if (
            sessionv('mgrDocgroups') && sessionv('mgrValidated')
            && ($this->isBackend() || config('allow_mgr2web'))
        ) {
            $dg = array_merge($dg, sessionv('mgrDocgroups'));
            if (sessionv('mgrDocgrpNames')) {
                $dgn = array_merge($dgn, sessionv('mgrDocgrpNames'));
            }
        }

        if (!$resolveIds) {
            return $dg;
        }

        if (!$dg || $dgn) {
            return $dgn; // add so
        }

        if (!$dg || !is_array($dg)) {
            return false;
        }

        $ds = db()->select(
            'name',
            '[+prefix+]documentgroup_names',
            where_in('id', $dg)
        );

        $dgn = [];
        $i = 1;
        while ($row = db()->getRow($ds)) {
            $dgn[$i] = $row['name'];
            $i++;
        }
        // cache docgroup names to session
        if ($this->isFrontend()) {
            $_SESSION['webDocgrpNames'] = $dgn;
        } else {
            $_SESSION['mgrDocgrpNames'] = $dgn;
        }
        return $dgn;
    }

    # Remove unwanted html tags and snippet, settings and tags
    public function stripTags($html, $allowed = '')
    {
        $t = strip_tags($html, $allowed);
        $t = preg_replace('~\[\*(.*?)\*]~', '', $t); //tv
        $t = preg_replace('~\[\[(.*?)]]~', '', $t); //snippet
        $t = preg_replace('~\[!(.*?)!]~', '', $t); //snippet
        $t = preg_replace('~\[\((.*?)\)]~', '', $t); //settings
        $t = preg_replace('~\[\+(.*?)\+]~', '', $t); //placeholders
        $t = preg_replace('~{{(.*?)}}~', '', $t); //chunks
        return $t;
    }

    # remove all event listners - only for use within the current execution cycle
    public function removeAllEventListener()
    {
        unset($this->pluginEvent);
        $this->pluginEvent = [];
    }

    # invoke an event. $extParams - hash array: name=>value
    public function invokeEvent($evtName, &$extParams = [])
    {
        $fstart = $this->getMicroTime();
        $return = true;
        if ($this->safeMode) {
            $return = false;
        }
        if (!$evtName) {
            $return = false;
        }
        if (!isset($this->pluginEvent[$evtName])) {
            $return = false;
        }
        if (
            isset($this->pluginEvent[$evtName])
            &&
            count($this->pluginEvent[$evtName]) == 0
        ) {
            $return = [];
        }
        if (empty($return)) {
            if ($this->debug) {
                $this->addLogEntry('$modx->' . __FUNCTION__ . "({$evtName})", $fstart);
            }
            return $return;
        }

        if (!$this->pluginCache) {
            $this->getPluginCache();
        }

        $preState = $this->event->saveState();
        $this->event->name = $evtName;
        $results = [];
        foreach ($this->pluginEvent[$evtName] as $pluginName) {
            $fstart = $this->getMicroTime();
            $pluginName = stripslashes($pluginName);

            // reset event object
            $this->event->_resetEventObject();
            $preCm = $this->event->cm;
            $this->event->cm = $this->loadExtension('ConfigMediation');

            // get plugin code and properties
            $pluginCode = $this->getPluginCode($pluginName);
            $pluginProperties = $this->getPluginProperties($pluginName);
            // manifest.json を読めないプラグインは動かさない（キャッシュの Props が null）
            if ($pluginProperties === null) {
                $this->refuseElement('plugin', $pluginName);
                $this->event->cm = $preCm;
                continue;
            }
            $pluginErrorReporting = $this->pluginCache[$pluginName . 'ErrorReporting'] ?? EvoErrorReporting::INHERIT;

            // load default params/properties
            $parameter = $this->parseProperties($pluginProperties);
            if (!empty($extParams)) {
                foreach ($extParams as $k => $v) {
                    $parameter[$k] = $v;
                }
            }

            // eval plugin
            $this->event->activePlugin = $pluginName;
            $this->event->callParams = is_array($extParams) ? $extParams : [];
            $output = $this->evalPlugin($pluginCode, $parameter, $pluginErrorReporting);
            if ($output) {
                $this->event->cm->addOutput($output);
            }
            $this->event->activePlugin = '';
            if ($this->debug) {
                $this->addLogEntry('$modx->' . __FUNCTION__ . "({$evtName},{$pluginName})", $fstart);
            }

            $this->event->setAllGlobalVariables();
            if ($this->event->_output != '') {
                $results[] = $this->event->_output;
            } /* deprecation */
            if ($this->event->cm->hasOutput) {
                $results[] = $this->event->cm->showOutput();
            }
            foreach ($extParams as $key => $val) {
                $tmp = $this->event->cm->getParam($key);
                if ($val != $tmp) {
                    $extParams[$key] = $tmp;
                }
            }
            $cm = $this->event->cm;
            unset($cm);
            $this->event->cm = $preCm;
            if ($this->event->_propagate != true) {
                break;
            }
        }
        $this->event->restoreState($preState);
        return $results;
    }

    private function getPluginCode($pluginName)
    {
        if (!isset($this->pluginCache[$pluginName])) {
            $this->setPluginCache($pluginName);
        }
        return $this->pluginCache[$pluginName];
    }

    private function getPluginProperties($pluginName)
    {
        if (!array_key_exists("{$pluginName}Props", $this->pluginCache)) {
            $this->setPluginCache($pluginName);
        }
        return $this->pluginCache["{$pluginName}Props"];
    }

    private function setPluginCache($pluginName)
    {
        if (isset($this->pluginCache[$pluginName])) {
            $this->pluginCache["{$pluginName}Props"] = '';
            if (!isset($this->pluginCache["{$pluginName}ErrorReporting"])) {
                $this->pluginCache["{$pluginName}ErrorReporting"] = EvoErrorReporting::INHERIT;
            }
            return;
        }
        // error_reporting 列はアップデーターで足す。DB の更新前でも動くよう、列を指定せずに読む
        $result = db()->select(
            '*',
            '[+prefix+]site_plugins',
            [
                where('name', '=', db()->escape($pluginName)),
                'AND disabled=0'
            ]
        );
        if (db()->count($result) == 1) {
            $row = db()->getRow($result);
            $code = $row['plugincode'];
            $properties = $this->runtimeProperties($row);
            if ($properties === null) {
                // 動かさない理由を、読んだ行から記録する（invokeEvent() の飛ばす所は、記録済みなら何もしない）
                $this->refuseElement('plugin', $pluginName, $row);
            }
            $errorReporting = $row['error_reporting'] ?? EvoErrorReporting::INHERIT;
        } else {
            $code = 'return false;';
            $properties = '';
            $errorReporting = EvoErrorReporting::INHERIT;
        }
        $this->pluginCache[$pluginName] = $code;
        $this->pluginCache["{$pluginName}Props"] = $properties;
        $this->pluginCache["{$pluginName}ErrorReporting"] = $errorReporting;
    }

    /**
     * DB の行（properties・manifest_path）から、実行時に渡す既定の引数の配列を作る。
     * manifest.json の既定値と設定値を合わせたもので、プラグインのキャッシュ（plugin.siteCache.idx.php）にもこの配列を入れる。
     * manifest.json を読めない行は null（その要素は実行しない）
     */
    private function runtimeProperties(array $row): ?array
    {
        require_once MODX_CORE_PATH . 'element_properties.class.inc.php';
        return EvoElementProperties::runtimeValues($row);
    }

    /**
     * 動かさない要素（キャッシュの Props が null）の記録。manifest.json を読めない要素と、manifest.json の requires
     * （本体・PHP のバージョン）を満たさない要素。種類と名前の組ごとに、1 回の要求で 1 件だけエラー（type 3）を残す。
     * 文は理由で分ける（満たさないときは、要るバージョンと今のバージョン。キャッシュが古いときは、キャッシュを消すこと）。
     * 読めない理由と満たさない理由は、管理画面（要素の編集画面）が出す
     *
     * $row は、理由を調べる DB の行（properties・manifest_path）。呼び出し元が行を持っているときは渡す。
     * 渡さない（キャッシュの経路で行を持たない）ときだけ、名前で引き直す（プラグインは有効な行だけ）
     *
     * @param string $type 要素の種類（EvoElementTypes のキー）
     * @return array 満たさないバージョンの要件（EvoElementProperties::unmetRequirements() の形）。それ以外の理由のときは空の配列
     */
    public function refuseElement(string $type, string $name, ?array $row = null): array
    {
        $key = $type . "\0" . $name;
        if (isset($this->refusedElements[$key])) {
            return $this->refusedElements[$key];
        }
        require_once MODX_CORE_PATH . 'element_properties.class.inc.php';
        $info = EvoElementProperties::inspect($row ?? $this->elementRow($type, $name));
        $unmet = $this->refusedElements[$key] = $info['unmet'];
        $context = ['type' => $type, 'name' => $name];
        if ($unmet) {
            $described = EvoElementProperties::describeUnmet($unmet);
            $message = 'manifest.json の requires を満たさないため、要素を実行しませんでした。要るバージョン: '
                . $described['required'] . '（今のバージョン: ' . $described['current'] . '）';
            $context += ['required' => $described['required'], 'current' => $described['current']];
        } elseif ($info['state'] === 'manifest') {
            // 読めて、要件も満たしているのに、キャッシュの Props が null（manifest.json を直したあと、キャッシュが古い）
            $message = 'キャッシュが古いため、要素を実行しませんでした。manifest.json は読めて要件も満たしています。キャッシュを消してください';
        } else {
            $message = 'manifest.json を読めないため、要素を実行しませんでした。要素の編集画面の「プロパティ」タブで理由を確かめてください';
        }
        evo()->logEvent(0, 3, $message, 'Element manifest', $context);
        return $unmet;
    }

    /** キャッシュの経路で行を持たないときに、要素の行（properties・manifest_path）を名前で引く。無ければ空の行（プラグインは有効な行だけ） */
    private function elementRow(string $type, string $name): array
    {
        require_once MODX_CORE_PATH . 'element_properties.class.inc.php';
        $definition = EvoElementTypes::get($type);
        if (!$definition) {
            return [];
        }
        $where = [where('name', '=', db()->escape($name))];
        if ($type === 'plugin') {
            $where[] = 'AND disabled=0';
        }
        return db()->getRow(db()->select('properties,manifest_path', "[+prefix+]{$definition['table']}", $where)) ?: [];
    }

    /**
     * プロパティを、実行時に渡す引数の配列にする。
     * 配列ならそのまま、JSON の文字列（DB の properties 列の形）なら定義の既定値と設定値を合わせたもの、
     * 旧形式の文字列（`&名前=ラベル;型;値`）なら今までの読み方で返す
     */
    public function parseProperties($propertyString)
    {
        if (is_array($propertyString)) {
            return $propertyString;
        }
        if (!$propertyString) {
            return [];
        }
        if (strpos(ltrim($propertyString), '{') === 0) {
            require_once MODX_CORE_PATH . 'element_properties.class.inc.php';
            $decoded = EvoElementProperties::decode($propertyString);
            if (!$decoded['legacy']) {
                return EvoElementProperties::effective($decoded['definitions'] ?? [], $decoded['values']);
            }
        }

        $parameter = [];
        $tmpParams = explode('&', $propertyString);
        foreach ($tmpParams as $tmpParam) {
            $pTmp = explode('=', $tmpParam, 2);
            if (count($pTmp) < 2) {
                continue;
            }

            $paramName = trim($pTmp[0]);
            $paramValue = trim($pTmp[1]);
            if ($paramName === '' || $paramValue === '') {
                continue;
            }

            $pvTmp = explode(';', $paramValue);
            $pvTmp = array_pad($pvTmp, 4, '');
            if ($pvTmp[1] === 'list' && $pvTmp[3] !== '') {
                $parameter[$paramName] = $pvTmp[3]; // list default
            } elseif ($pvTmp[1] !== 'list' && $pvTmp[2] !== '') {
                $parameter[$paramName] = $pvTmp[2];
            }
        }
        foreach ($parameter as $k => $v) {
            $parameter[$k] = str_replace(['%3D', '%26'], ['=', '&'], $v);
        }
        return $parameter;
    }

    /*
    * Template Variable Display Format
    * Created by Raymond Irving Feb, 2005
    */
    // Added by Raymond 20-Jan-2005
    public function tvProcessor($value, $format = '', $paramstring = '', $name = '', $tvtype = '', $docid = '', $sep = '')
    {
        $modx = &$this;

        if (is_array($value)) {
            if (isset($value['docid'])) {
                $docid = $value['docid'];
            }
            if (isset($value['sep'])) {
                $sep = $value['sep'];
            }
            $format = $value['display'];
            $paramstring = $value['display_params'];
            $name = $value['name'];
            $tvtype = $value['type'];
            $value = $value['value'];
        }
        // process any TV commands in value
        $docid = (int)$docid ? (int)$docid : $this->documentIdentifier;
        switch ($tvtype) {
            case 'dropdown':
            case 'listbox':
            case 'listbox-multiple':
            case 'checkbox':
            case 'option':
                // バインディングが無効のときは、コマンドにあたる値だけをほかの型と同じ扱いにする。
                // コマンドにあたらない @ で始まる値は、そのまま残す
                $bindings_enabled = $this->config('enable_bindings') == 1;
                $src = $bindings_enabled ? $tvtype : 'docform';
                $values = explode('||', $value);
                foreach ($values as $i => $v) {
                    if (strpos($v, '<?php') === 0) {
                        $v = "@@EVAL\n" . substr($v, 6);
                    }
                    if (strpos($v, '@') !== 0) {
                        continue;
                    }
                    if (!$bindings_enabled) {
                        $command = $this->splitTVCommand($v);
                        if ($command[0] === null) {
                            continue;
                        }
                    }
                    $values[$i] = $this->ProcessTVCommand($v, $name, $docid, $src);
                }
                $value = implode('||', $values);
                break;
            default:
                $src = 'docform';
                if (strpos($value, '@') === 0) {
                    $value = $this->ProcessTVCommand($value, $name, $docid, $src);
                }
        }

        $params = [];
        if ($paramstring) {
            $cp = explode('&', $paramstring);
            foreach ($cp as $v) {
                $ar = explode('=', trim($v));
                if (!is_array($ar) || count($ar) != 2) {
                    continue;
                }
                if (strpos($ar[1], '%') !== false) {
                    $params[$ar[0]] = $this->decodeParamValue($ar[1]);
                } else {
                    $params[$ar[0]] = $ar[1];
                }
            }
        }

        if (!$value) {
            if ($format !== 'custom_widget' && $format !== 'richtext' && $format !== 'datagrid') {
                return $value;
            }

            if ($format === 'datagrid' && ($params['egmsg'] ?? '') === '') {
                return '';
            }
        }

        $id = "tv{$name}";
        $o = '';
        switch ($format) {
            case 'image':
            case 'delim': // display as delimitted list
            case 'string':
            case 'date':
            case 'dateonly':
            case 'hyperlink':
            case 'htmltag':
            case 'richtext':
            case 'unixtime':
            case 'datagrid':
            case 'htmlentities':
            case 'custom_widget':
                $o = include MODX_CORE_PATH . 'docvars/outputfilter/' . $format . '.inc.php';
                break;
            default:
                if (db()->isResult($value)) {
                    $value = $this->parseInput($value);
                }
                if ($tvtype === 'checkbox' || $tvtype === 'listbox-multiple') {
                    // add separator
                    $value = explode('||', $value);
                    $value = implode($sep, $value);
                }
                $o = $value;
                break;
        }
        return $o;
    }

    // $breakTags が true なら、修飾子を 1 つ当てるたびに結果のタグの記号を崩す（リクエストの値のタグで使う）
    public function applyFilter($value = '', $modifiers = false, $key = '', $breakTags = false)
    {
        if ($modifiers === false || $modifiers === 'raw') {
            return $value;
        }
        $this->loadExtension('MODIFIERS');
        return $this->filter->phxFilter($key, $value, trim($modifiers), $breakTags);
    }

    public function addSnippet($name, $phpCode, $params = [])
    {
        if (strpos($phpCode, '@') === 0) {
            $phpCode = $this->atBind($phpCode);
        }
        $this->snippetCache["#{$name}"] = $phpCode;
        $this->snippetCache["#{$name}Props"] = $params;
    }

    public function addChunk($name, $text)
    {
        if (strpos($text, '@') === 0) {
            $text = $this->atBind($text);
        }
        $this->chunkCache['#' . $name] = $text;
    }

    public function addFilter($name, $phpCode)
    {
        $this->snippetCache['phx:' . $name] = $phpCode;
        $this->snippetCache['phx:' . $name . 'Props'] = '';
    }

    public function cleanUpMODXTags($content = '')
    {
        $_ = ['[* *]', '[( )]', '{{ }}', '[[ ]]', '[+ +]'];
        foreach ($_ as $brackets) {
            [$left, $right] = explode(' ', $brackets);
            if (strpos($content, $left) === false) {
                continue;
            }
            $matches = $this->getTagsFromContent($content, $left, $right);
            if (!$matches || empty($matches[0])) {
                continue;
            }
            $content = str_replace($matches[0], '', $content);
        }
        if (strpos($content, '<!---->') !== false) {
            $content = str_replace('<!---->', '', $content);
        }
        return $content;
    }

    // - deprecated db functions
    public function dbConnect()
    {
        db()->connect();
        $this->rs = $this->db->conn;
    }

    public function dbQuery($sql)
    {
        return db()->query($sql);
    }

    public function recordCount($rs)
    {
        return db()->count($rs);
    }

    public function fetchRow($rs, $mode = 'assoc')
    {
        return db()->getRow($rs, $mode);
    }

    public function affectedRows($rs)
    {
        return db()->getAffectedRows($rs);
    }

    public function insertId($rs)
    {
        return db()->getInsertId($rs);
    }

    public function dbClose()
    {
        db()->disconnect();
    }

    public function putChunk($chunkName)
    {
        return $this->getChunk($chunkName);
    }

    public function getDocGroups()
    {
        return $this->getUserDocGroups();
    }

    public function changePassword($o, $n)
    {
        return $this->changeWebUserPassword($o, $n);
    }

    public function parsePlaceholder($src = '', $ph = [], $left = '[+', $right = '+]', $mode = 'ph')
    {
        return $this->parseText($src, $ph, $left, $right, $mode);
    }


    /***************************************************************************************/
    /* End of API functions                                       */
    /***************************************************************************************/

    public function phpError($nr, $text, $file, $line)
    {
        // E_NOTICE・E_DEPRECATED はここでは扱わず、PHP の標準の処理へ渡す（error_get_last() に残る）。
        // エレメントの実行中なら、その時点で報告する設定だったか（@ で抑えていれば false）を控え、
        // 実行後に shouldProcessBufferedError() が記録するかを決める
        if ($nr === E_NOTICE || $nr === E_DEPRECATED) {
            if (is_array($this->currentErrorContext)) {
                $this->currentErrorContext['notedError'] = [
                    'type' => $nr,
                    'message' => $text,
                    'file' => $file,
                    'line' => $line,
                    'reported' => (error_reporting() & $nr) !== 0,
                ];
            }
            return false;
        }
        // CLI環境であれば処理をスキップ
        if (php_sapi_name() == 'cli') {
            return true;
        }
        // PHP 8 では @ を付けても error_reporting() は 0 にならない（4437 などになる）ため、ビットで判定する
        if ($nr == 0 || !(error_reporting() & $nr)) {
            return true;
        }
        if ($this->stopOnNotice == false) {
            switch ($nr) {
                case E_NOTICE:
                case E_USER_NOTICE:
                    if ($this->error_reporting <= 2) {
                        return true;
                    }
                    break;
                case E_DEPRECATED:
                case E_USER_DEPRECATED:
                    if ($this->error_reporting <= 1) {
                        return true;
                    }
                    break;
                default:
                    if ($this->error_reporting === 0) {
                        return true;
                    }
            }
        }

        if (is_readable($file)) {
            $source = file($file);
            $source = $source[$line - 1];
        } else {
            $source = '';
        } //Error $nr in $file at $line: <div><code>$source</code></div>
        $result = $this->messageQuit('PHP Parse Error', '', true, $nr, $file, $source, $text, $line);
        if ($result === false) {
            exit();
        }
        return $result;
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

    public function nicesize($size)
    {
        $size = (float) $size;
        $a = ['B', 'KB', 'MB', 'GB', 'TB', 'PB'];
        $pos = 0;
        while ($size >= 1024) {
            $size /= 1024;
            $pos++;
        }
        return round($size, 2) . ' ' . $a[$pos];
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
                    if (!preg_match('@^[1-9][0-9]*$@', db()->escape($alias))) {
                        return false;
                    }
                    $rs = db()->select(
                        'id',
                        '[+prefix+]site_content',
                        sprintf(
                            "deleted=0 AND parent='%s' AND id='%s'",
                            $parent,
                            db()->escape($alias)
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
        if (!$row) {
            if (!preg_match('@^[1-9][0-9]*$@', db()->escape($aliasPath))) {
                return false;
            }
            $rs = db()->select(
                'id',
                '[+prefix+]site_content',
                [
                    where('id', '=', $aliasPath),
                    'AND deleted=0'
                ]
            );
            $row = db()->getRow($rs);
        }
        if (!$row) {
            return false;
        }

        $cache[$aliasPath] = $row['id'];
        return $row['id'];
    }

    public function getIdFromUrl($url = '')
    {
        $url = preg_replace(
            '@' . preg_quote((string)$this->config('friendly_url_suffix'), '@') . '$@',
            '',
            trim($url)
        );
        if (strpos($url, '/') === 0) {
            $url = preg_replace('@^' . preg_quote(MODX_BASE_URL, '@') . '@', '', $url);
        }
        if (substr($url, 0, 4) === 'http') {
            $url = preg_replace('@^' . preg_quote(MODX_SITE_URL, '@') . '@', '', $url);
        }
        return $this->getIdFromAlias(trim($url, '/'));
    }

    /*
     * ディレクトリを作る(既にあれば何もしない)
     *
     * 同時に別のリクエストが同じディレクトリを作っても警告を出さない。
     *
     * @param $dir 作るディレクトリ
     * @return bool 使える状態なら true
     */
    protected function ensureDir($dir)
    {
        return is_dir($dir) || @mkdir($dir, 0777, true) || is_dir($dir);
    }

    /*
     * ファイル作成
     *
     * 一時ファイルを作成後、リネームしてファイルを作成する。
     * file_put_contentでファイル作成中に max_execution_time が経過するとファイルを破壊することがあるため。
     * 入力はチェックしないため注意。APIとしての利用は非推奨。
     *
     * @param $filename 保存先のパスとファイル名
     * @param $data     保存内容
     * @return bool
     *
     */
    public function saveToFile($filename, $data)
    {
        if (!$filename) {
            return false;
        }

        $tmp = tempnam(rtrim(MODX_CACHE_PATH, '/'), 'tmp');
        if (is_file($tmp)) {
            chmod($tmp, 0666);
        }

        if (@file_put_contents($tmp, $data, LOCK_EX) && @rename($tmp, $filename)) {
            // OPcache の確認間隔（revalidate_freq）の間は古い版が使われ、basicConfig.php の recent_update が古いままになる
            if (function_exists('opcache_invalidate')) {
                @opcache_invalidate($filename, true);
            }
            return true;
        }
        if (is_file($tmp)) {
            @unlink($tmp);
        }
        return false;
    }

    /*
     * 基準時間の設定
     *
     * 引数がない場合は現在の時間を設定。
     * 次の条件を満たす場合 GET・POST の baseTime が利用される。
     *
     * ・引数がない
     * ・ログイン状態
     * ・GET・POST に baseTime が存在する
     *
     * @param $t 時間(Unixtime or 日付フォーマット)
     * @return bool
     *
     */
    private function setBaseTime($t = '')
    {
        if (!$t) {
            $baseTime = anyv('baseTime', '');
            if (!empty($baseTime) && $this->isLoggedin()) {
                $t = $baseTime;
            } else {
                $this->baseTime = request_time();
                return true;
            }
        }
        if (self::isInt($t, 1)) {
            $this->baseTime = $t;
        } else {
            $tmp = $this->toTimeStamp($t);
            if (empty($tmp)) {
                return false;
            }
            $this->baseTime = $tmp;
        }
        return true;
    }

    //内部サポート用Class
    //※APIとしては提供しない
    //※量が増えたり使い勝手が悪かったら別Class等にするかも
    /*
     * 数値確認
     *
     * @param $param 入力値
     * @param $min   最小値(default:null)
     * @param $max   最大値(default:null)
     * @return bool
     *
     */
    private static function isInt($param, $min = null, $max = null)
    {
        if (!preg_match('/\A[0-9]+\z/', $param)) {
            return false;
        }
        if ($min !== null && preg_match('/\A[0-9]+\z/', $min) && $param < $min) {
            return false;
        }
        if ($max !== null && preg_match('/\A[0-9]+\z/', $max) && $param > $max) {
            return false;
        }
        return true;
    }

    public function gotoSetup()
    {
        if (strpos(serverv('SCRIPT_NAME', ''), 'install/index.php') !== false) {
            return false;
        }

        if (strpos(serverv('SCRIPT_NAME', ''), 'install/connection.') !== false) {
            return false;
        }

        if (is_file(MODX_BASE_PATH . 'install/index.php')) {
            header(
                sprintf('Location: %sinstall/index.php?action=mode', MODX_SITE_URL)
            );
            exit();
        }

        exit('Not installed.');
    }

    public function htmlspecialchars($str, $flags = ENT_QUOTES | ENT_SUBSTITUTE | ENT_HTML401, $encode = null, $double_encode = true)
    {
        return $this->hsc($str, $flags, $encode, $double_encode);
    }

    public function hsc($str, $flags = ENT_QUOTES | ENT_SUBSTITUTE | ENT_HTML401, $encode = null, $double_encode = true)
    {
        if ($str === null) {
            return '';
        }

        if (is_object($str)) {
            return $str;
        }

        if (is_array($str)) {
            foreach ($str as $k => $v) {
                $str[$k] = $this->hsc($v, $flags, $encode, $double_encode);
            }

            return $str;
        }

        if ($encode === null) {
            $encode = $this->config('modx_charset', 'utf-8');
        }

        if (!is_string($str)) {
            if (is_bool($str)) {
                $str = $str ? '1' : '';
            } else {
                $str = (string) $str;
            }
        }

        $ent_str = htmlspecialchars($str, $flags, $encode, $double_encode);

        if ($str !== '' && $ent_str === '') {
            $ent_str = $this->hsc(
                mb_convert_encoding(
                    $str,
                    $encode,
                    ['ASCII', 'ISO-2022-JP', 'UTF-8', 'EUC-JP', 'SJIS']
                ),
                $flags,
                $encode,
                $double_encode
            );
        }

        return $ent_str;
    }

    public function reload()
    {
        $url = $this->makeUrl($this->docid);
        $this->sendRedirect($url);
        exit;
    }

    /**
     * 新しいファイルのパーミッション（設定 new_file_permissions）。
     * 新しいファイルのパーミッションの正本。ほかの場所で計算しない
     *
     * @return int
     */
    public function newFilePermissions()
    {
        return $this->newPermissions('file');
    }

    /**
     * 新しいディレクトリのパーミッション（設定 new_folder_permissions）。
     * 新しいディレクトリのパーミッションの正本。ほかの場所で計算しない
     *
     * @return int
     */
    public function newFolderPermissions()
    {
        return $this->newPermissions('folder');
    }

    /**
     * 新しく作るファイル・ディレクトリのパーミッションを chmod() などに渡せる値で返す。
     * 設定が 3〜4 桁の 8 進数で 0 でないときはその値、
     * それ以外（空・0・読めない値）は default.config.php の既定値を使う。
     * 保存時（save_settings.processor.php）は 3 桁のとき先頭に 0 を足すだけで値を確かめないので、読むときに確かめる
     *
     * @param string $type 'file' か 'folder'
     * @return int
     */
    private function newPermissions($type)
    {
        $key = "new_{$type}_permissions";
        $value = trim((string) $this->config($key));
        if (preg_match('/^[0-7]{3,4}$/', $value) && octdec($value) > 0) {
            return octdec($value);
        }
        return octdec($this->defaultSettings()[$key]);
    }

    /**
     * アップロードされたファイルを保存する。
     *
     * @param string $tmp_path 一時ファイル
     * @param string $target_path 保存先のフルパス(最後の要素は sanitizeFilename() で無害化される)
     * @param bool $resize false のとき、画像を image_limit_width で縮小しない(利用者が大きさを決めた画像用)
     * @return bool
     */
    public function move_uploaded_file($tmp_path, $target_path, $resize = true)
    {
        $target_path = str_replace('\\', '/', $target_path);

        // ファイル名のサニタイズ処理を追加
        $target_path = $this->sanitizeUploadedFilename($target_path);

        $new_file_permissions = $this->newFilePermissions();

        $img = $resize ? getimagesize($tmp_path) : false;

        if ($img) {
            return $this->resizeImage($tmp_path, $img, $target_path);
        }

        if (move_uploaded_file($tmp_path, $target_path)) {
            // パーミッションを変えられない環境(IIS や一部の NFS/ACL)でも、保存できていれば成功として扱う
            @chmod($target_path, $new_file_permissions);
            return true;
        }

        return false;
    }

    /**
     * フルパスのうち、最後の要素（ファイル名）だけを sanitizeFilename() で無害化する
     *
     * @param string $filepath フルパス
     * @return string 無害化したフルパス
     */
    public function sanitizeUploadedFilename($filepath)
    {
        // basename() / dirname() はロケールによってマルチバイトの名前を崩すことがあるため使わない
        $filepath = str_replace('\\', '/', (string) $filepath);
        $pos = strrpos($filepath, '/');
        if ($pos === false) {
            return $this->sanitizeFilename($filepath);
        }

        return substr($filepath, 0, $pos) . '/' . $this->sanitizeFilename(substr($filepath, $pos + 1));
    }

    /**
     * ファイル名・フォルダー名（パスの 1 要素）を無害化する。
     * アップロード・フォルダー作成・名前の変更など、利用者が名前を決める処理はすべてここを通す。
     *
     * - 既定（clean_uploaded_filename=0）: 日本語などのマルチバイト文字は残し、次を除く
     *   制御文字・パスの区切り・Windows で使えない記号（: * ? " < > |）と、URL を切る # % は _ に置き換え、
     *   文字の向きの制御文字・ゼロ幅文字は取り除く。Normalizer があれば NFC にそろえる
     * - clean_uploaded_filename=1、または UTF-8 として正しくない名前: 英数字と . _ - だけにする
     * - 先頭のドット・空白と、末尾の空白・ドットは取り除く
     *
     * 拡張子の確かめ（許可リスト）は呼び出し側で、この関数を通した後の名前に対して行う。
     *
     * @param string $name ファイル名・フォルダー名（ディレクトリを含まない）
     * @param bool $fallback 空になったとき、日時と乱数の名前にする（false なら空文字を返す）
     * @return string 無害化した名前
     */
    public function sanitizeFilename($name, $fallback = true)
    {
        // 前後の空白・ドットは、置き換えで _ になる前に除く（置き換えた後にも除く）
        $name = rtrim(ltrim((string) $name, ' .'), ' .');
        $asciiOnly = $this->config('clean_uploaded_filename') == 1 || !mb_check_encoding($name, 'UTF-8');

        if (!$asciiOnly) {
            if (class_exists('Normalizer')) {
                $normalized = Normalizer::normalize($name, Normalizer::FORM_C);
                if (is_string($normalized)) {
                    $name = $normalized;
                }
            }
            // 文字の向きの制御文字（拡張子の偽装に使われる）とゼロ幅文字は、見えないので取り除く
            $name = preg_replace('/[\x{200B}-\x{200F}\x{202A}-\x{202E}\x{2066}-\x{2069}\x{FEFF}]/u', '', $name);
            // 制御文字（C0・DEL・C1）、パスの区切り、Windows で使えない記号と、
            // URL に生のまま入れると切れる # ? %（フラグメント・クエリ・エンコードの始まり）
            $name = preg_replace('/[\x{0000}-\x{001F}\x{007F}-\x{009F}\/\\\\:*?"<>|#%]/u', '_', $name);
        } else {
            $lastDot = strrpos($name, '.');
            if ($this->config('clean_uploaded_filename') == 1) {
                // 拡張子を除いた部分だけを OnStripAlias（無ければ strip_tags）に通す
                $name = $lastDot === false
                    ? $this->stripAlias($name, ['file_manager'])
                    : $this->stripAlias(substr($name, 0, $lastDot), ['file_manager']) . substr($name, $lastDot);
            }
            $name = preg_replace('/[^a-zA-Z0-9._-]/', '_', $name);
        }

        // 先頭のドット（.htaccess などの隠しファイル）と空白、末尾の空白とドットを除く
        $name = rtrim(ltrim($name, ' .'), ' .');

        if ($name === '' && $fallback) {
            $name = sprintf('%s-%s', date('Ymd'), substr(md5(uniqid(mt_rand(), true)), 0, 8));
        }

        return $name;
    }

    private function resizeImage($tmp_path, $img, $target_path)
    {
        $limitWidth = $this->config('image_limit_width');
        // 縮められるのは GD で読み書きする JPEG・PNG・GIF だけ。ほかの形式（TIFF・PSD・ICO・BMP など）は縮めずにそのまま保存する
        $resizable = [IMAGETYPE_JPEG, IMAGETYPE_PNG, IMAGETYPE_GIF];
        // 上限は表示上の幅で判定する(Orientation 5〜8 の JPEG は、ファイル上の幅と高さが入れ替わる)
        $orientation = (($img[2] ?? null) === IMAGETYPE_JPEG) ? jpeg_exif_orientation($tmp_path) : 1;
        [$displayWidth, $displayHeight] = image_display_size_by_orientation($img[0], $img[1], $orientation);
        $cannotResize = !$limitWidth || $displayWidth <= $limitWidth || empty($img[2]) || !in_array($img[2], $resizable, true);
        $limitHeight = $cannotResize ? 0 : max(1, (int)(($displayHeight / $displayWidth) * $limitWidth));
        // 読み込む元の画像の向きのままで縮める大きさ
        [$newWidth, $newHeight] = image_display_size_by_orientation($limitWidth, $limitHeight, $orientation);
        // 読み込むメモリが足りない巨大な画像は、致命的エラーで止まらないよう縮めずにそのまま保存する
        if (!$cannotResize && !gd_can_load_image($img[0], $img[1], $img[2], $newWidth, $newHeight)) {
            $cannotResize = true;
            $this->logEvent(
                0, 2, 'Image not resized: not enough memory', 'move_uploaded_file',
                ['file' => basename($target_path), 'width' => $img[0], 'height' => $img[1], 'limit_width' => $limitWidth, 'memory_limit' => ini_get('memory_limit')]
            );
        }
        if ($cannotResize) {
            $moved = move_uploaded_file($tmp_path, $target_path);
            if (!$moved) {
                return false;
            }
            // パーミッションを変えられなくても、保存できていれば成功として扱う
            @chmod(
                $target_path, $this->newFilePermissions()
            );
            return true;
        }

        switch ($img[2]) {
            case IMAGETYPE_JPEG:
                $source = imagecreatefromjpeg($tmp_path);
                break;
            case IMAGETYPE_PNG:
                $source = imagecreatefrompng($tmp_path);
                break;
            case IMAGETYPE_GIF:
                $source = imagecreatefromgif($tmp_path);
                break;
            default:
                return false;
        }

        $new_image = imagecreatetruecolor($newWidth, $newHeight);

        imagecopyresampled(
            $new_image, $source, 0, 0, 0, 0, $newWidth, $newHeight, $img[0], $img[1]
        );
        // 向きを反映する前に元の画像を手放す(回転で縮小した大きさの画像がもう 1 枚できるため。imagedestroy() は PHP 8.5 で非推奨)
        unset($source);
        // 縮めてから向きを画素に反映する(書き出すと EXIF は残らないため)
        $new_image = gd_apply_orientation($new_image, $orientation);
        switch ($img[2]) {
            case IMAGETYPE_JPEG:
                $rs = imagejpeg($new_image, $target_path);
                break;
            case IMAGETYPE_PNG:
                $rs = imagepng($new_image, $target_path);
                break;
            case IMAGETYPE_GIF:
                $rs = imagegif($new_image, $target_path);
                break;
        }

        if (!$rs) {
            return false;
        }

        // パーミッションを変えられなくても、保存できていれば成功として扱う
        @chmod($target_path, $this->newFilePermissions());
        return true;
    }

    public function server($key = null, $default = null)
    {
        if (!isset($_SERVER)) {
            return $default;
        }
        return array_get($_SERVER, strtoupper($key), $default);
    }

    public function server_var($key = null, $default = null)
    {
        return $this->server($key, $default);
    }

    public function session($key = null, $default = null)
    {
        if (strpos($key, '*') === 0) {
            $_SESSION[ltrim($key, '*')] = $default;
            return $default;
        }
        if (!isset($_SESSION)) {
            return $default;
        }
        return array_get($_SESSION, $key, $default);
    }

    public function session_var($key = null, $default = null)
    {
        return $this->session($key, $default);
    }

    public function global_var($key = null, $default = null)
    {
        if (strpos($key, '*') === 0 || strpos($key, '.*') !== false) {
            $value = $default;
            array_set($GLOBALS, $key, $value);
            return $value;
        }
        if (!isset($GLOBALS)) {
            return $default;
        }
        return array_get($GLOBALS, $key, $default);
    }

    public function config($key = null, $default = null)
    {
        // インストール中は DB の設定が無いので読まない。それ以外は DB から読み、
        // 読み込みの最中（getSettings() の途中で呼ばれたとき）だけ既定値で答える
        if (!$this->config && !defined('MODX_SETUP_PATH')) {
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

    public function output($string = null)
    {
        if ($string !== null) {
            $this->documentOutput = $string;
        }
        return $this->documentOutput;
    }

    public function conf_var($key = null, $default = null)
    {
        return $this->config($key, $default);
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

    // End of class.
    /**
     * HTML タグを組み立てる。属性値も中身もエスケープしない。
     * DB や設定の値は、呼び出し側で hsc() してから渡す。中身には HTML を渡せる。
     */
    public function html_tag($tag_name, $attrib = [], $content = null)
    {
        $tag_name = trim($tag_name, '<>');
        if (!$attrib && !$content) {
            return sprintf('<%s>', $tag_name);
        }
        if (is_array($attrib)) {
            foreach ($attrib as $k => $v) {
                if ($v === null) {
                    $attrib[$k] = sprintf('%s', $k);
                } elseif (is_bool($v)) {
                    $attrib[$k] = sprintf('%s="%s"', $k, (int)$v);
                } elseif ($v === '') {
                    unset($attrib[$k]);
                } else {
                    $attrib[$k] = sprintf('%s="%s"', $k, $v);
                }
            }
        }
        if ($content === null) {
            return sprintf('<%s %s>', $tag_name, implode(' ', $attrib));
        }
        if (is_array($content)) {
            $content = implode("\n", $content);
        }
        return sprintf(
            '<%s%s>%s</%s>',
            $tag_name,
            $attrib ? ' ' . implode(' ', $attrib) : '',
            $content,
            $tag_name
        );
    }

    public function real_ip()
    {
        return real_ip();
    }
}
