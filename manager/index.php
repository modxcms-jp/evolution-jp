<?php
if (!isset($_SERVER['REQUEST_TIME_FLOAT'])) {
    $_SERVER['REQUEST_TIME_FLOAT'] = microtime(true);
}
$mstart = memory_get_usage();

define(
    'IN_MANAGER_MODE',
    'true'
);  // we use this to make sure files are accessed through the manager instead of seperately.
define('MODX_MANAGER_PATH', str_replace('\\', '/', __DIR__) . '/');

include_once('../index.php');
$self_path = str_replace('\\', '/', __FILE__);
$self_dir = str_replace('/index.php', '', $self_path);
$mgr_dir = substr($self_dir, strrpos($self_dir, '/') + 1);
$site_mgr_path = MODX_CACHE_PATH . 'siteManager.php';

if (!is_file($site_mgr_path)) {
    $src = "<?php\n";
    $src .= "define('MGR_DIR', '{$mgr_dir}');\n";
    if (!file_put_contents($site_mgr_path, $src)) {
        exit('siteManager.php write error');
    }
    define('MGR_DIR', $mgr_dir);
} else {
    include_once($site_mgr_path);
}

$core_path = MODX_BASE_PATH . 'manager/includes/';
$incPath = $core_path;

if (is_file(MODX_BASE_PATH . 'autoload.php')) {
    include_once MODX_BASE_PATH . 'autoload.php';
}

// initiate the content manager class
include_once(MODX_BASE_PATH . 'manager/includes/document.parser.class.inc.php');
$modx = new DocumentParser;
$modx->mstart = $mstart;
$modx->safeMode = 0;
$modx->mstart = $mstart;
if (is_file(MODX_CACHE_PATH . 'basicConfig.php')) {
    include_once MODX_CACHE_PATH . 'basicConfig.php';
}
$modx->cacheRefreshTime = $cacheRefreshTime ?? 0;
$modx->error_reporting = $error_reporting ?? 1;

evo()->loadExtension('ManagerAPI');

require_once MODX_CORE_PATH . 'manager_error_log.inc.php';
require_once MODX_CORE_PATH . 'manager_actions.class.inc.php';
// 以降の Fatal（OnGetConfig・accesscontrol 内を含む）でも、ログと案内を出す
register_shutdown_function('manager_log_shutdown_fatal');

// セーフモードは OnGetConfig（getSettings() の最後）より前に効かせる。
// OnGetConfig のプラグインが壊れていても、エラーの画面のボタンでセーフモードに入れば、管理画面（アップデート待ちならアップデーター）へ進めるように
manager_sync_safe_mode();
manager_sync_error_display();

$modx->getSettings();

// include_once the language file
$modx->loadLexicon('manager');

// send the charset header
header(sprintf('Content-Type: text/html; charset=%s', config('modx_charset', 'utf-8')));

// 画面の振り分けの番号 a は、リンクのクエリとフォームの hidden の両方から届くので、any_intvar で 1 回だけ読む。
// 正の整数だけを番号として受け、先頭の 0・数字以外を含む値・配列は、番号として当てはまらない値（0）にする。
// 当てはまらない値は、下の振り分けで「未実装」の画面に進み、画面の側でも拒否される
$requestedAction = any_intvar('a');
// a が指定されたか（値は見ない。'0'・空は未指定と同じ扱い）
$isActionSpecified = (bool) anyv('a');
manager()->action = anyv('a') === null ? 1 : $requestedAction;
if (!$isActionSpecified && !sessionv('mgrForgetPassword')) {
    manager()->action = 2;
}

// accesscontrol.php checks to see if the user is logged in. If not, a log in form is shown
include_once(MODX_CORE_PATH . 'accesscontrol.inc.php');

$managerSafeModeUpdated = manager_apply_safe_mode_request();
// accesscontrol.inc.php が読み直した権限で、もう一度そろえる
manager_sync_safe_mode();
manager_sync_error_display();

if ($managerSafeModeUpdated && postv('manager_safe_mode_redirect') === '1') {
    header('Location: ' . MODX_MANAGER_URL);
    exit;
}

// double check the session
if (sessionv('mgrValidated') === null) {
    exit('Not Logged In!');
}

// 未適用のマイグレーションがあるときは、どの画面からも入れない（ログアウトは通す）。
// 未ログインはここまでに accesscontrol.inc.php で止まっているので、インストーラーとのループは起きない
if ((int) manager()->action !== 8 && manager()->isUpdatePending()) {
    if (isEvoPaneRequest() || serverv('HTTP_X_REQUESTED_WITH') === 'XMLHttpRequest') {
        // 画面の部分読み込みや AJAX には、ページ全体を読み直させる（読み直した先で下の分岐に入る）
        header('X-Evo-Login: required');
        exit;
    }
    $canUpdate = evo()->hasPermission('settings');
    if ($canUpdate && is_file(MODX_BASE_PATH . 'install/index.php')) {
        header('Location: ' . MODX_SITE_URL . 'install/');
        exit;
    }
    // install/ が無いサイト（ファイルだけ差し替えた）では、settings 権限のある人にアップデーターを置くよう案内する。
    // ほかの人にはメンテナンスの表示。文言は、旧い言語の名前の読み替えを持つ evo_update_pending_lexicon() で引く
    include_once MODX_MANAGER_PATH . 'includes/update_guard.php';
    $pendingLexicon = evo_update_pending_lexicon();
    header(serverv('SERVER_PROTOCOL', 'HTTP/1.1') . ' 503 Service Unavailable', true, 503);
    header('Retry-After: 600');
    echo '<!DOCTYPE html><html><head><meta charset="' . hsc(config('modx_charset', 'utf-8')) . '">'
        . '<meta name="viewport" content="width=device-width, initial-scale=1">'
        . '<title>' . hsc($pendingLexicon['update_in_progress_title'] ?? '') . '</title></head>'
        . '<body style="font-family:sans-serif;text-align:center;padding:4rem 1rem;">'
        . '<h1>' . hsc($pendingLexicon['update_in_progress_title'] ?? '') . '</h1>'
        . '<p>' . hsc($pendingLexicon[$canUpdate ? 'update_upload_installer_message' : 'update_in_progress_message'] ?? '') . '</p>'
        . '</body></html>';
    exit;
}

// include_once the style variables file
$theme_dir = MODX_BASE_PATH . 'manager/media/style/' . $modx->conf_var('manager_theme') . '/';
if (is_file($theme_dir . 'style.php')) {
    include_once $theme_dir . 'style.php';
}

// check if user is allowed to access manager interface
// ユーザー設定が重なった後の値（allow_manager_access は user_settings の項目）
$allowManagerAccess = config('allow_manager_access');
if ($allowManagerAccess !== null && $allowManagerAccess == 0) {
    include_once(MODX_CORE_PATH . 'manager.lockout.inc.php');
}

// include_once the error handler
include_once(MODX_CORE_PATH . 'error.class.inc.php');
$e = new errorHandler;

// Initialize System Alert Message Queque
if (!isset($_SESSION['SystemAlertMsgQueque'])) {
    $_SESSION['SystemAlertMsgQueque'] = [];
}
$modx->SystemAlertMsgQueque = &$_SESSION['SystemAlertMsgQueque'];

// a 未指定時はダッシュボードを既定表示にする。パスワードを忘れた人のログインだけはパスワード変更の画面へ送る
if (!$isActionSpecified && !alert()->hasError()) {
    if (sessionv('mgrForgetPassword')) {
        header('Location: ' . MODX_MANAGER_URL . 'index.php?a=28');
        exit;
    }
}

// OK, let's retrieve the action directive from the request
// GET と POST の両方で a が送られたか（値は見ない。どちらの値で振り分けるかが曖昧なので拒否する）
if (getv('a') && postv('a')) {
    alert()->setError(100);
    alert()->dumpError();
} else {
    $modx->manager->action = $isActionSpecified ? ($requestedAction ?: '') : (int)manager()->action;
}

if (
    manager_is_dashboard_action()
    && is_get()
    && !isEvoPaneRequest()
) {
    $canonicalQuery = [];
    parse_str((string)parse_url(request_uri(), PHP_URL_QUERY), $canonicalQuery);
    unset($canonicalQuery['a']);
    $canonicalUrl = MODX_MANAGER_URL;
    if (!empty($canonicalQuery)) {
        $canonicalUrl .= '?' . http_build_query($canonicalQuery);
    }
    $canonicalPath = (string)parse_url($canonicalUrl, PHP_URL_PATH);
    $canonicalQueryString = (string)parse_url($canonicalUrl, PHP_URL_QUERY);
    $currentPath = (string)parse_url(request_uri(), PHP_URL_PATH);
    $currentQueryString = http_build_query($canonicalQuery);
    if ($currentPath !== $canonicalPath || $currentQueryString !== $canonicalQueryString) {
        header('Location: ' . $canonicalUrl);
        exit;
    }
}

manager()->setView(manager()->action);

// invoke OnManagerPageInit event
// If you would like to output $evtOutOnMPI , set $action to 999 or 998 in Plugin.
//   ex)$modx->event->setGlobalVariable('action',999);
$tmp = ["action" => manager()->action];
$evtOutOnMPI = evo()->invokeEvent("OnManagerPageInit", $tmp);

$action_path = MODX_MANAGER_PATH . 'actions/';
$prc_path = MODX_MANAGER_PATH . 'processors/';
$isRawSystemLogRequest = (int)manager()->action === 114 && (getv('ajax') === 'entries' || getv('download') === '1');

// header/footerを介さず自前で完全な<html>を出力するアクション。
// 断片(#mainPaneへの差し込み)にすると入れ子文書になり表示・JSが壊れるため、
// 常にフルページ応答とし、shell.js側のフルリロードにフォールバックさせる。
// a=84(resource selector) は自前で完全HTMLを出力する。
// a=100(プラグイン優先度)・a=117(TVソート順)は本文断片出力に対応済みのため対象外
$evoShellFullDocumentActions = [84];

// AJAXシェル(shell.js)からの断片要求: header/footerを出力せずアクション本文のみ返す
$isPaneRequest = !$isRawSystemLogRequest
    && !in_array((int)manager()->action, $evoShellFullDocumentActions, true)
    && isEvoPaneRequest();
if ($isPaneRequest) {
    header('X-Evo-Pane: 1');
    header('X-Evo-Action: ' . (int)manager()->action);
}

try {

// 画面・断片の入口を開けるか（表は ManagerAPI::ROUTE_OPERATIONS。表に無い入口は、それぞれの画面・処理の先頭で確かめる）
if (!manager()->canOpenRoute((int)manager()->action, any_strvar('f'))) {
    alert()->setError(3);
    alert()->dumpError();
}

// 画面・処理の番号ごとの定義（読むファイル・ヘッダーとフッター・操作ログ）
$actionDefinition = EvoManagerActions::definition(manager()->action);
$hasLayout = !empty($actionDefinition['layout']) && !$isRawSystemLogRequest && !$isPaneRequest;

if ($hasLayout) {
    include_once($action_path . 'header.inc.php');
}

if (isset($actionDefinition['file'])) {
    include_once MODX_MANAGER_PATH . $actionDefinition['file'];
} else {
    switch (manager()->action) {
        case 1: // シェルの部品（メニュー・縦の帯・ツリー・ノード・モジュール・エレメントの行）と ajax.php
            $frame = anyv('f');
            if ($frame !== null) {
                if (!in_array($frame, ['tree', 'menu', 'nodes', 'activity_bar', 'modules', 'element_nodes', 'element_categories', 'palette', 'search_results', 'theme', 'dashboard'], true)) {
                    return;
                }
                // ツリーの行（nodes・element_nodes）・選択肢（element_categories）・コマンドパレットの候補（palette）・検索の結果（search_results）・テーマの保存（theme）・ダッシュボードの表示の保存（dashboard）のほかはシェルの部品で、単独のページとしては動かない（メニューやツリーの操作が互いを前提にしている）。
                // シェルの断片の要求（shell.js の reloadPartial）以外は、シェルのトップへ送る（URL を直接開いた・古いブックマークなど）
                if (!$isPaneRequest && !in_array($frame, ['nodes', 'element_nodes', 'element_categories', 'palette', 'search_results', 'theme', 'dashboard'], true)) {
                    header('Location: ' . MODX_MANAGER_URL);
                    exit;
                }
                include_once MODX_MANAGER_PATH . 'frames/' . $frame . '.php';
            } elseif (getv('ajaxa') !== null) {
                include(MODX_MANAGER_PATH . 'ajax.php');
            } // ajax-action
            break;
        case 118: // call settings ajax include
            ob_clean();
            include_once "{$core_path}mutate_settings.ajax.php";
            break;
        case 202: // スタイルガイドの見本の本体（iframe の中。header を通さず完全な HTML を返す）
            include_once($action_path . 'report/styleguide_sample.static.php');
            exit;
        case 998: // Output of OnManagerPageInit with Header/Footer
        case 999: // Output of OnManagerPageInit
            if (is_array($evtOutOnMPI)) {
                echo implode('', $evtOutOnMPI);
            }
            break;
        default: // default action: show not implemented message
            // say that what was requested doesn't do anything yet
            if (!$isPaneRequest) {
                include_once($action_path . 'header.inc.php');
            }
            echo "
                <div class='section'>
                <div class='sectionHeader'>" . lang('functionnotimpl') . "</div>
                <div class='sectionBody'>
                    <p>" . lang('functionnotimpl_message') . "</p>
                </div>
                </div>
            ";
            if (!$isPaneRequest) {
                include_once($action_path . 'footer.inc.php');
            }
    }
}

if ($hasLayout) {
    include_once($action_path . 'footer.inc.php');
}

// AJAX断片応答にもfooter.inc.php相当の後処理を出力する(footer.inc.phpと共通のヘルパーを使用)
if ($isPaneRequest) {
    evoRenderPaneFooterExtras();
}

// 操作を記録する
if (!$isRawSystemLogRequest && ($actionDefinition['log'] ?? true)) {
    include_once(MODX_CORE_PATH . 'log.class.inc.php');
    $log = new logHandler;
    $log->initAndWriteLog();
}
} catch (Throwable $exception) {
    manager_log_uncaught_throwable($exception);
    manager_render_uncaught_error($exception, $isRawSystemLogRequest);
    exit;
}

unset($_SESSION['itemname']); // clear this, because it's only set for logging purposes
