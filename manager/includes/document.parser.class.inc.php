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
require_once MODX_CORE_PATH . 'page_cache.class.inc.php';
require_once(__DIR__ . '/traits/document.parser.tv.trait.php');
require_once(__DIR__ . '/traits/document.parser.log-error.trait.php');
require_once(__DIR__ . '/traits/document.parser.utility.trait.php');
require_once(__DIR__ . '/traits/document.parser.misc.trait.php');
require_once(__DIR__ . '/traits/document.parser.url-alias.trait.php');
require_once(__DIR__ . '/traits/document.parser.document-tree.trait.php');
require_once(__DIR__ . '/traits/document.parser.element-exec.trait.php');
require_once(__DIR__ . '/traits/document.parser.tag-parse.trait.php');
require_once(__DIR__ . '/traits/document.parser.request-response.trait.php');
require_once(__DIR__ . '/traits/document.parser.auth-user.trait.php');
require_once(__DIR__ . '/traits/document.parser.cache-config.trait.php');

class DocumentParser
{
    use DocumentParserTvTrait;
    use DocumentParserLogErrorTrait;
    use DocumentParserUtilityTrait;
    use DocumentParserMiscTrait;
    use DocumentParserUrlAliasTrait;
    use DocumentParserDocumentTreeTrait;
    use DocumentParserElementExecTrait;
    use DocumentParserTagParseTrait;
    use DocumentParserRequestResponseTrait;
    use DocumentParserAuthUserTrait;
    use DocumentParserCacheConfigTrait;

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
    // qs_hash の元になった値。qs_hash は短いハッシュで重なりうるので、ページのキャッシュのキーにはこちらも入れる
    private $qs_source = '';
    private $pageCacheUrl = '';
    private $pageCacheRows = [];
    private $pageBuildMs = 0;
    /** URL から決まった文書の ID。表示する文書（documentIdentifier）は、このあとプラグインが変えることがある */
    private $urlDocumentId;
    public $cacheRefreshTime;
    public $error_reporting;
    /** @var callable|null messageQuit() が記録のあとに出す HTML の代わりに、応答を出す処理（api.php が JSON を出すのに使う） */
    public $errorResponder;
    /** @var callable|null 画面の警告（webAlertAndQuit()・alert()->dumpError()）の代わりに、理由の文を受け取って応答を出す処理（api.php が使う） */
    public $alertResponder;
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
    public $previewObject = ''; //プレビュー用の下書き（a=309 が置いたもの、または保存済みの下書き）を保存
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
    // 警告を残した、組にならない条件分岐のタグ（reportUnpairedCTags()）
    private $reportedUnpairedCTags = [];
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
    public $manager;
    public $user_allowed_docs;
    public $mail;
    public $table;
    public $sub;
    public $phpass;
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

    // 参照で返すのは、読み込みの前の $modx->snippetCache['名前'] = … を、そのまま変数に書くため
    public function &__get($property_name)
    {
        // deferSnippetCache() が外した変数。ここで読み込んで元に戻すので、次からはここを通らない
        if ($property_name === 'snippetCache') {
            $this->snippetCache = [];
            $this->setSnippetCache();
            return $this->snippetCache;
        }

        $value = '';
        if (isset($this->config[$property_name])) {
            $value = $this->config[$property_name];
            return $value;
        }

        $this->logEvent(
            0,
            1,
            "\$modx-&gt;{$property_name} is undefined property",
            'Call undefined property'
        );
        return $value;
    }

    // __get() が返せるものとそろえる。そろっていないと、$modx->設定名 ?? 既定値 が、設定があっても既定値になる
    public function __isset($property_name)
    {
        return $property_name === 'snippetCache' || isset($this->config[$property_name]);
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
}
