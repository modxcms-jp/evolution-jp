<?php
if (!isset($_SERVER['REQUEST_TIME_FLOAT'])) {
    $_SERVER['REQUEST_TIME_FLOAT'] = microtime(true);
}
$mstart = memory_get_usage();
include_once __DIR__ . '/define-path.php';

if (defined('IN_MANAGER_MODE')) {
    return;
}

if (($_GET['get'] ?? '') === 'captcha') { // security-lint: ignore ヘルパーを読み込む前の処理
    include_once MODX_BASE_PATH . 'manager/media/captcha/veriword.php';
    return;
}

// このリクエストで新しく作ったセッションに、MODX が自分で入れる値（evo_sid_hash）のほかに何も書かれていなければ、
// セッションの cookie を送らず、ファイルも消す。cookie とファイルは、両方残すか両方消すかのどちらかにする
// （cookie だけが残ると、初めて来たブラウザの同時のリクエストが、それぞれ別のセッションを作ってしまう）。
// cookie を持ってきた訪問者のセッションは、既存の訪問者のものなので消さない。
// ヘッダーを送ったあとは何もしない（送った時点で中身があり、cookie を出したセッションなので残す）。
// 呼ぶ所: キャッシュを返す経路の session_write_close() の前、ヘッダーを送る直前（header_register_callback）、
// 本文の無い応答（リダイレクト・304）のための shutdown。
if (!function_exists('evo_drop_empty_front_session')) {
    function evo_drop_empty_front_session()
    {
        if (headers_sent() || session_status() !== PHP_SESSION_ACTIVE || isset($_COOKIE[session_name()])) { // security-lint: ignore ヘルパーを読み込まないキャッシュの経路からも呼ぶ
            return;
        }
        if (array_diff_key($_SESSION, ['evo_sid_hash' => true])) {
            return;
        }
        session_destroy();
        $prefix = session_name() . '=';
        $cookies = array_filter(headers_list(), static function ($h) {
            return stripos($h, 'Set-Cookie:') === 0;
        });
        header_remove('Set-Cookie');
        foreach ($cookies as $h) {
            if (stripos(ltrim(substr($h, 11)), $prefix) !== 0) {
                header($h, false);
            }
        }
    }
}
// このリクエストはフルページキャッシュ（cache_type=2）の対象か。閲覧者を区別せずに配るので、未ログインで、クエリも POST の値も無い GET・HEAD だけにする。
// 読む側（下の早い返し）と書く側（DocumentParser::postProcess()）の両方で使う。
// ログインの有無はセッションで見る。セッションが無くて分からないときは対象にしない。$startSession は、まだセッションが無いときに始める処理
if (!function_exists('evo_is_full_page_cache_request')) {
    function evo_is_full_page_cache_request(?callable $startSession = null): bool
    {
        if (!in_array($_SERVER['REQUEST_METHOD'] ?? 'GET', ['GET', 'HEAD'], true)) {
            return false;
        }
        if ($_POST) { // security-lint: ignore ヘルパーを読み込まないキャッシュの経路からも呼ぶ
            return false;
        }
        if ($startSession) {
            $startSession();
        }
        return isset($_SESSION)
            && !isset($_SESSION['mgrValidated'])
            && !isset($_SESSION['webValidated'])
            && strpos($_SERVER['REQUEST_URI'] ?? '', '?') === false;
    }
}
$evoDropEmptyFrontSession = static function () {
    // 名前を変えた管理画面の URL は、このファイルから manager/ を読むので、管理画面のセッションには働かせない
    if (defined('IN_MANAGER_MODE') && IN_MANAGER_MODE === 'true') {
        return;
    }
    if (!defined('MODX_API_MODE') || !MODX_API_MODE) {
        evo_drop_empty_front_session();
    }
};
header_register_callback($evoDropEmptyFrontSession);
// 本文の無い応答は、ヘッダーをリクエストの終わりに送る。メインの処理で登録された shutdown 関数（postProcess など）のあとに回す
register_shutdown_function(static function () use ($evoDropEmptyFrontSession) {
    register_shutdown_function($evoDropEmptyFrontSession);
});

if (is_file('vendor/autoload.php')) {
    require 'vendor/autoload.php';
}

$cache_type = 1;
$cacheRefreshTime = 0;
$site_sessionname = '';
$site_cookie_params = null;
$site_status = '1';
$cache_version = '';
if (is_file(MODX_CACHE_PATH . 'basicConfig.php')) {
    // /api/… の要求は api.php からもう一度このファイルを通り、上の既定値に戻るので、include_once にしない
    include MODX_CACHE_PATH . 'basicConfig.php';
}

// これはページのキャッシュの互換のための判定で、アップデート待ちの判定ではない。
// 未適用のマイグレーションがあっても、アップデートの前に作られたページが返ることがある（判定は下の update_guard.php）
// コードとキャッシュの版が違うとき（ファイルを入れ替えてアップデートする前など）は早い返しをせず、通常の処理に回す
$code_version = (static function () {
    $versionFile = MODX_BASE_PATH . 'manager/includes/version.inc.php';
    if (!is_file($versionFile)) {
        return '';
    }
    include $versionFile;
    return isset($modx_version) && is_string($modx_version) ? $modx_version : '';
})();

$site_base_url = substr($_SERVER['SCRIPT_NAME'] ?? '', 0, strrpos($_SERVER['SCRIPT_NAME'] ?? '', '/') + 1);

// 管理画面の URL を変えたサイトでは、その URL を manager/ の入口へ振り分ける。条件付き GET とページのキャッシュより前に分ける。
// URL が「1 段の名前」か「1 段の名前 + PHP」の形でなければ、文字列の比較だけで抜ける。
// 名前がシステム設定（basicConfig.php）にも .env にも無いサイトでは、新しいファイルを読まない
if (!defined('MODX_API_MODE')
    && preg_match('@\A' . preg_quote($site_base_url, '@') . '[a-z0-9_-]+(?:/(?:[a-z0-9_./]*\.php)?)?(?:\z|\?)@', $_SERVER['REQUEST_URI'] ?? '')
    && (isset($manager_url_name) || getenv('MANAGER_URL_NAME') !== false || is_file(MODX_BASE_PATH . '.env'))) {
    include_once MODX_BASE_PATH . 'manager/includes/manager_url.inc.php';
    $manager_route = EvoManagerUrl::route($_SERVER['REQUEST_URI'], $site_base_url, MODX_BASE_PATH, $manager_url_name ?? null);
    if (isset($manager_route['redirect'])) {
        header('Location: ' . $manager_route['redirect'], true, 302);
        return;
    }
    if (isset($manager_route['entry'])) {
        // 入口の PHP は、ウェブサーバーが直接開いたときと同じく、そのフォルダーからの相対パスでほかのファイルを読む
        $manager_entry = MODX_BASE_PATH . 'manager/' . $manager_route['entry'];
        chdir(dirname($manager_entry));
        // 上の $code_version が読んだので、このあとの require_once は version.inc.php を飛ばす。
        // 管理画面が使う $modx_version などを、ここでグローバルに入れる
        include MODX_BASE_PATH . 'manager/includes/version.inc.php';
        // nosemgrep: php.lang.security.injection.tainted-filename.tainted-filename -- entry は EvoManagerUrl::ENTRIES の値だけ
        require $manager_entry;
        return;
    }
}

// API が有効なら、API の URL（/api/v1/… の形）は api.php に渡す。条件付き GET とページのキャッシュより前に分ける。
// basicConfig.php がまだ無くて分からないときも渡す（api.php が設定を確かめる）
if (($api_enabled ?? 1) && !defined('MODX_API_MODE') && strpos($_SERVER['REQUEST_URI'] ?? '', '/api/') !== false) {
    include_once MODX_BASE_PATH . 'manager/includes/api_router.class.inc.php';
    if (EvoApiRouter::isApiUrl($_SERVER['REQUEST_URI'], $site_base_url)) {
        require MODX_BASE_PATH . 'api.php';
        return;
    }
}

if (isset($conditional_get) && $conditional_get == 1) {
    include_once(MODX_BASE_PATH . "manager/includes/conditional_get.inc.php");
}
if (!defined('MODX_API_MODE')
    && $cache_type == 2
    && $site_status != 0
    && $code_version !== ''
    && $cache_version === $code_version
    && $site_sessionname !== ''
    && (time() < $cacheRefreshTime || $cacheRefreshTime == 0)) {
    $startSession = static function () use ($site_sessionname, $site_cookie_params) {
        // conditional_get.inc.php が 304 を返さずに戻ったときは、セッションが始まっている
        if (session_status() === PHP_SESSION_ACTIVE) {
            return;
        }
        session_name($site_sessionname);
        session_cache_limiter('');
        if ($site_cookie_params !== null) {
            // init::session_set_cookie_params() と、secure 以外は同じ値（path は今までどおり php.ini の既定）。secure は接続ごとに決まるので、ここで判定する
            $site_cookie_params['secure'] = strtolower((string)($_SERVER['HTTPS'] ?? '')) === 'on'
                || ($_SERVER['HTTP_X_FORWARDED_PROTO'] ?? '') === 'https';
            session_set_cookie_params($site_cookie_params);
        }
        session_start();
    };
    if (evo_is_full_page_cache_request($startSession)) {
        $request_uri = $_SERVER['REQUEST_URI'] ?? '';
        $target = MODX_CACHE_PATH . 'pages/' . hash('crc32b', $request_uri) . '.pageCache.php';
        // nosemgrep: php.lang.security.injection.tainted-filename.tainted-filename -- ファイル名は REQUEST_URI の crc32b（16 進 8 桁）だけ
        $output = is_file($target) ? file_get_contents($target) : false;
        // 先頭の終了の行のあとに書いてある元の URL が今のリクエストと同じときだけ使う（古い形は作り直す）
        // 先頭は DocumentParser::PAGE_CACHE_GUARD と同じ文字列（パーサーを読み込む前に動くので、定数でなく文字列で書く）
        $source = '<?php header("HTTP/1.0 404 Not Found");exit; ?>' . $request_uri . "\n";
        if ($output !== false && strncmp($output, $source, strlen($source)) === 0) {
            evo_drop_empty_front_session();
            session_write_close();
            [$head, $output] = explode('<!--__MODxCacheSpliter__-->', substr($output, strlen($source)), 2);
            if (strpos($head, '"text/html";') === false) {
                $type = unserialize($head);
                header('Content-Type:' . $type . '; charset=utf-8');
            } else header('Content-Type:text/html; charset=utf-8');
            $msize = memory_get_peak_usage() - $mstart;
            $units = ['B', 'KB', 'MB'];
            $pos = 0;
            while ($msize >= 1024) {
                $msize /= 1024;
                $pos++;
            }
            $msize = round($msize, 2) . ' ' . $units[$pos];
            $totalTime = (microtime(true) - $_SERVER['REQUEST_TIME_FLOAT']);
            $totalTime = sprintf('%2.4f s', $totalTime);
            $incs = get_included_files();
            $r = ['[^q^]' => '0', '[^qt^]' => '0s', '[^p^]' => $totalTime, '[^t^]' => $totalTime, '[^s^]' => 'bypass_cache', '[^m^]' => $msize, '[^f^]' => count($incs)];
            $output = strtr($output, $r);
            if (is_file(MODX_BASE_PATH . 'autoload.php'))
                $loaded_autoload = include MODX_BASE_PATH . 'autoload.php';
            if ($output !== false) {
                echo $output;
                exit;
            }
        }
        unset($output);
    }
}
if (!isset($loaded_autoload) && is_file(MODX_BASE_PATH . 'autoload.php')) {
    include_once MODX_BASE_PATH . 'autoload.php';
}

if (is_file(MODX_BASE_PATH . '.env')) {
    require_once MODX_BASE_PATH . 'manager/includes/dotenv-loader.php';
    $dotenv = new Dotenv(MODX_BASE_PATH . '.env');
    $dotenv->load();
}
// initiate a new document parser
include_once MODX_BASE_PATH . 'manager/includes/document.parser.class.inc.php';
$evo = new DocumentParser;
$modx =& $evo;

$evo->mstart = $mstart;
$evo->cacheRefreshTime = $cacheRefreshTime;
if (isset($error_reporting)) {
    $evo->error_reporting = $error_reporting;
}

if (evo()->isFrontend()) {
    include_once MODX_MANAGER_PATH . 'includes/update_guard.php';
    evo_guard_update_pending($modx);
}

require_once MODX_BASE_PATH . 'manager/includes/frontend_error_log.inc.php';

// execute the parser if index.php was not included
if (defined('IN_PARSER_MODE') && IN_PARSER_MODE === 'true') {
    try {
        $result = $evo->executeParser();
        echo $result;
    } catch (Throwable $exception) {
        frontend_log_uncaught_throwable($exception);
        frontend_render_uncaught_error();
    }
}
