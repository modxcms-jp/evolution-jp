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
require_once(__DIR__ . '/traits/document.parser.tv.trait.php');
require_once(__DIR__ . '/traits/document.parser.log-error.trait.php');
require_once(__DIR__ . '/traits/document.parser.utility.trait.php');
require_once(__DIR__ . '/traits/document.parser.misc.trait.php');
require_once(__DIR__ . '/traits/document.parser.url-alias.trait.php');
require_once(__DIR__ . '/traits/document.parser.document-tree.trait.php');
require_once(__DIR__ . '/traits/document.parser.element-exec.trait.php');
require_once(__DIR__ . '/traits/document.parser.tag-parse.trait.php');

class DocumentParser
{
    use DocumentParserSubParserTrait;
    use DocumentParserTvTrait;
    use DocumentParserLogErrorTrait;
    use DocumentParserUtilityTrait;
    use DocumentParserMiscTrait;
    use DocumentParserUrlAliasTrait;
    use DocumentParserDocumentTreeTrait;
    use DocumentParserElementExecTrait;
    use DocumentParserTagParseTrait;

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
        if (!init::in_installer()) {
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

        $docId = $this->getIdFromUriPath($this->_treatAliasPath($urlWithoutQuery));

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

        require_once MODX_CORE_PATH . 'manager_login.class.inc.php';
        EvoManagerLogin::establish($user);

        EvoManagerLogin::rememberUsername((string) $user['username'], (bool) get_strvar('rememberme'));

        $this->recordLoginAttempt('auth_token', (int) $userid, (string) $user['username']);
    }

    /**
     * セッションが切れた管理画面の GET の要求を、ログイン状態の維持の cookie でログインし直す（#1893）。
     * cookie の名前の式の正本は EvoRememberLogin::cookieName()。クラスを読まずに判定するため、ここにも書く
     */
    private function rememberLogin()
    {
        if (sessionv('mgrValidated') || !is_get()) {
            return;
        }
        if (cookiev('__Secure-' . session_name() . '_remember') === null) {
            return;
        }
        require_once MODX_CORE_PATH . 'remember_login.class.inc.php';
        EvoRememberLogin::attempt();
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

    public function getConfig($name = '', $default = '')
    {
        return $this->config($name, $default);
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

    public function getDocGroups()
    {
        return $this->getUserDocGroups();
    }

    public function changePassword($o, $n)
    {
        return $this->changeWebUserPassword($o, $n);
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
}
