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

function manager_system_log_manager_action(): array
{
    static $actions = null;

    if ($actions === null) {
        $actions = [];
        if (is_file(MODX_CORE_PATH . 'actionlist.inc.php')) {
            include MODX_CORE_PATH . 'actionlist.inc.php';
            $actions = globalv('action_list', []);
        }
    }

    $action = (int)(manager()->action ?? 0);

    return [
        'id' => $action,
        'name' => $actions[$action] ?? '',
    ];
}

function manager_system_log_trace(array $trace): array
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

function manager_log_uncaught_throwable(Throwable $exception): void
{
    try {
        $logger = new EvoLogger();
        $logger->critical($exception->getMessage(), [
            'source' => 'Manager action',
            'exception' => [
                'class' => get_class($exception),
                'message' => $exception->getMessage(),
                'file' => $exception->getFile(),
                'line' => $exception->getLine(),
                'trace' => manager_system_log_trace($exception->getTrace()),
            ],
            'manager_action' => manager_system_log_manager_action(),
            'memory_limit' => ini_get('memory_limit'),
            'memory_usage' => memory_get_usage(),
            'memory_peak_usage' => memory_get_peak_usage(),
            'cache_status' => 'n/a',
        ]);
    } catch (Throwable $loggingException) {
        error_log('Failed to write uncaught throwable to system log: ' . $loggingException->getMessage());
    }
}

function manager_log_shutdown_fatal(): void
{
    $error = error_get_last();
    if (!is_array($error)) {
        return;
    }

    $fatalTypes = [
        E_ERROR,
        E_PARSE,
        E_CORE_ERROR,
        E_COMPILE_ERROR,
    ];
    if (!in_array((int)($error['type'] ?? 0), $fatalTypes, true)) {
        return;
    }

    // メモリ不足の Fatal でも案内を出せるよう、ログの値は上げる前に取り、使用量に余裕を足す
    $memoryLimitBefore = ini_get('memory_limit');
    manager_extend_memory_limit_for_shutdown();

    try {
        $file = (string)($error['file'] ?? '');
        $line = (int)($error['line'] ?? 0);
        $source = manager_read_source_line($file, $line);

        $logger = new EvoLogger();
        $logger->critical((string)($error['message'] ?? 'Fatal error'), [
            'source' => 'Manager shutdown',
            'fatal' => [
                'type' => manager_system_log_error_type((int)($error['type'] ?? 0)),
                'number' => (int)($error['type'] ?? 0),
                'message' => (string)($error['message'] ?? ''),
                'file' => $file,
                'line' => $line,
                'source' => $source,
            ],
            'manager_action' => manager_system_log_manager_action(),
            'memory_limit' => $memoryLimitBefore,
            'memory_usage' => memory_get_usage(),
            'memory_peak_usage' => memory_get_peak_usage(),
            'cache_status' => 'n/a',
        ]);
    } catch (Throwable $loggingException) {
        error_log('Failed to write fatal error to system log: ' . $loggingException->getMessage());
    }

    manager_render_shutdown_fatal();
}

function manager_extend_memory_limit_for_shutdown(): void
{
    if (ini_get('memory_limit') === '-1') {
        return;
    }
    $target = memory_get_usage(true) + 32 * 1024 * 1024;
    if ($target > ini_size_to_bytes(ini_get('memory_limit'))) {
        ini_set('memory_limit', (string)$target);
    }
}

// Fatal のときの画面。権限のある人には PHP の標準の表示が詳細として出ているので、セーフモードのボタンだけ足す
function manager_render_shutdown_fatal(): void
{
    try {
        if (globalv('isRawSystemLogRequest') || !evo() || !evo()->isLoggedin()) {
            return;
        }
        if (!headers_sent()) {
            http_response_code(500);
        }
        echo manager_error_guide_applies() ? manager_error_guide_html() : manager_safe_mode_button_html();
    } catch (Throwable $e) {
        error_log('Failed to render fatal error guide: ' . $e->getMessage());
    }
}

function manager_system_log_error_type(int $type): string
{
    $types = [
        E_ERROR => 'ERROR',
        E_PARSE => 'PARSING ERROR',
        E_CORE_ERROR => 'CORE ERROR',
        E_CORE_WARNING => 'CORE WARNING',
        E_COMPILE_ERROR => 'COMPILE ERROR',
        E_COMPILE_WARNING => 'COMPILE WARNING',
    ];

    return $types[$type] ?? '';
}

function manager_read_source_line(string $file, int $line): string
{
    if ($file === '' || $line <= 0 || !is_readable($file)) {
        return '';
    }

    try {
        $sourceFile = new SplFileObject($file, 'r');
        $sourceFile->seek($line - 1);
        return (string)$sourceFile->current();
    } catch (Throwable $e) {
        return '';
    }
}

function manager_render_uncaught_error(Throwable $exception, bool $isRawSystemLogRequest): void
{
    if ($isRawSystemLogRequest) {
        if (!headers_sent()) {
            http_response_code(500);
            header(sprintf('Content-Type: application/json; charset=%s', config('modx_charset', 'utf-8')));
        }
        echo json_encode([
            'success' => false,
            'message' => 'A fatal manager error occurred. See the system log for details.',
            'exception' => [
                'class' => get_class($exception),
            ],
        ], JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
        return;
    }

    if (!headers_sent()) {
        http_response_code(500);
    }

    if (manager_error_guide_applies()) {
        echo manager_error_guide_html();
        return;
    }

    $message = hsc(str_replace(MODX_BASE_PATH, '{BASE_PATH}/', $exception->getMessage()));
    $file = hsc(str_replace(MODX_BASE_PATH, '{BASE_PATH}/', $exception->getFile()));
    $line = (int)$exception->getLine();
    $source = hsc(manager_read_source_line($exception->getFile(), $line));
    $action = manager_system_log_manager_action();
    $requestUri = hsc(serverv('REQUEST_URI', ''));
    $referer = hsc(serverv('HTTP_REFERER', ''));
    $userAgent = hsc(serverv('HTTP_USER_AGENT', ''));
    $ip = hsc(serverv('REMOTE_ADDR', ''));

    echo manager_safe_mode_button_html();
    echo '<div role="alert">';
    echo '<h3 style="color:red">&laquo; MODX Manager Error &raquo;</h3>';
    echo '<p>MODX encountered the following error while processing the manager request:</p>';
    echo '<p><b style="color:red;">&laquo; Uncaught ' . hsc(get_class($exception)) . ' &raquo;</b></p>';
    echo '<p><b>PHP error debug</b></p>';
    if ($message !== '') {
        echo '<div style="font-weight:bold;border:1px solid #ccc;padding:8px;color:#333;background-color:#ffffcd;">Error : ' . $message . '</div>';
    }
    echo '<table border="0" cellpadding="1" cellspacing="0">';
    echo '<tr><td valign="top">ErrorType[num] : </td><td>UNCAUGHT EXCEPTION[' . hsc(get_class($exception)) . ']</td></tr>';
    echo '<tr><td valign="top">File : </td><td>' . $file . '</td></tr>';
    echo '<tr><td valign="top">Line : </td><td>' . $line . '</td></tr>';
    if ($source !== '') {
        echo '<tr><td valign="top">Source : </td><td><code>' . $source . '</code></td></tr>';
    }
    echo '<tr><td colspan="2"><b>Basic info</b></td></tr>';
    echo '<tr><td valign="top">REQUEST_URI : </td><td>' . $requestUri . '</td></tr>';
    echo '<tr><td valign="top">Manager action : </td><td>' . (int)$action['id'] . ' - ' . hsc($action['name']) . '</td></tr>';
    echo '<tr><td valign="top">Referer : </td><td>' . $referer . '</td></tr>';
    echo '<tr><td valign="top">User Agent : </td><td>' . $userAgent . '</td></tr>';
    echo '<tr><td valign="top">IP : </td><td>' . $ip . '</td></tr>';
    echo '</table>';
    echo '<p><b>Backtrace</b></p>';
    echo '<table border="0" cellpadding="1" cellspacing="0">';
    foreach (manager_system_log_trace($exception->getTrace()) as $index => $frame) {
        $traceFile = hsc(str_replace(MODX_BASE_PATH, '{BASE_PATH}/', $frame['file']));
        $traceLine = (int)$frame['line'];
        $traceCall = hsc(trim(($frame['class'] ? $frame['class'] . '::' : '') . $frame['function']));
        echo '<tr><td valign="top">' . ($index + 1) . '&nbsp;</td><td>' . $traceCall . '()<br />' . $traceFile . ' on line ' . $traceLine . '</td></tr>';
    }
    echo '</table>';
    echo '</div>';
}

try {

// 画面・断片の入口を開けるか（表は ManagerAPI::ROUTE_OPERATIONS。表に無い入口は、それぞれの画面・処理の先頭で確かめる）
if (!manager()->canOpenRoute((int)manager()->action, any_strvar('f'))) {
    alert()->setError(3);
    alert()->dumpError();
}

// Now we decide what to do according to the action request. This is a BIG list :)

if (in_array(manager()->action, [
    2,
    3,
    120,
    4,
    72,
    27,
    132,
    131,
    51,
    133,
    7,
    87,
    88,
    11,
    12,
    74,
    28,
    38,
    35,
    16,
    19,
    22,
    23,
    78,
    77,
    18,
    26,
    106,
    107,
    108,
    113,
    100,
    101,
    102,
    117,
    127,
    200,
    201,
    31,
    40,
    91,
    17,
    53,
    13,
    10,
    70,
    71,
    59,
    75,
    99,
    86,
    138,
    139,
    140,
    141,
    142,
    143,
    149,
    83,
    95,
    9,
    300,
    301,
    114,
    136,
    998
]) && !$isRawSystemLogRequest && !$isPaneRequest) {
    include_once($action_path . 'header.inc.php');
}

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
    case 2: // get the home page
        include_once($action_path . 'main/welcome.static.php');
        break;
    case 3: // get the page to show document's data
        include_once($action_path . 'document/document_data.static.php');
        break;
    case 120: // get the mutate page for changing content
        include_once($action_path . 'document/resources_list.static.php');
        break;
    case 4: // get the mutate page for adding content
    case 72: // get the weblink page
    case 27: // get the mutate page for changing content
        include_once($action_path . 'document/mutate_content.dynamic.php');
        break;
    case 132: // get the mutate page for changing draft content
    case 131: // get the mutate page for changing draft content
        include_once($action_path . 'document/mutate_draft.dynamic.php');
        break;
    case 5: // get the save processor
        include_once($prc_path . 'document/save_resource.processor.php');
        break;
    case 6: // get the delete processor
        include_once($prc_path . 'document/delete_content.processor.php');
        break;
    case 63: // get the undelete processor

        include_once($prc_path . 'document/undelete_content.processor.php');
        break;
    case 51: // get the move action
        include_once($action_path . 'document/move_document.dynamic.php');
        break;
    case 52: // get the move document processor
        include_once($prc_path . 'document/move_document.processor.php');
        break;
    case 135: // get the parent resource picker (modal)
        include_once($action_path . 'document/parent_picker.dynamic.php');
        break;
    case 121: // get the batch processor (delete / publish / unpublish checked resources)
        include_once($prc_path . 'document/batch_content.processor.php');
        break;
    case 145: // 移動・削除を元に戻す（知らせの「元に戻す」）
        include_once($prc_path . 'document/undo_document.processor.php');
        break;
    case 146: // リソースを別の親の下へ置く（リソースツリーのドラッグ）
        include_once($prc_path . 'document/place_document.processor.php');
        break;
    case 147: // リソースの名前を変える（リソースツリーの「名前を変更」）
        include_once($prc_path . 'document/rename_document.processor.php');
        break;
    case 61: // get the processor for publishing content
        include_once($prc_path . 'document/publish_content.processor.php');
        break;
    case 62: // get the processor for publishing content
        include_once($prc_path . 'document/unpublish_content.processor.php');
        break;
    case 133: // get the mutate page for changing draft content
        include_once($action_path . 'document/publish_draft.dynamic.php');
        break;
    case 134: // get the processor for unpublishing draft content
        include_once($prc_path . 'document/unpublish_draft_content.processor.php');
        break;
    case 7: // get the wait page (so the tree can reload)
        include_once($action_path . 'wait.static.php');
        break;
    case 8: // get the logout processor
        include_once($prc_path . 'logout.processor.php');
        break;
    case 87: // get the new web user page
    case 88: // get the edit web user page
        include_once($action_path . 'permission/mutate_web_user.dynamic.php');
        break;
    case 89: // get the save web user processor
        include_once($prc_path . 'permission/save_web_user.processor.php');
        break;
    case 90: // get the delete web user page
        include_once($prc_path . 'permission/delete_web_user.processor.php');
        break;
    case 11: // get the new user page
    case 12: // get the edit user page
        include_once($action_path . 'permission/mutate_user.dynamic.php');
        break;
    case 32: // get the save user processor
        include_once($prc_path . 'permission/save_user.processor.php');
        break;
    case 74: // get the edit user profile page
        include_once($action_path . 'permission/mutate_user_pf.dynamic.php');
        break;
    case 28: // get the change password page
        include_once($action_path . 'permission/mutate_password.dynamic.php');
        break;
    case 34: // get the save new password page
        include_once($prc_path . 'permission/save_password.processor.php');
        break;
    case 33: // get the delete user page
        include_once($prc_path . 'permission/delete_user.processor.php');
        break;
        // role management
    case 38: // get the new role page
    case 35: // get the edit role page
        include_once($action_path . 'permission/mutate_role.dynamic.php');
        break;
    case 36: // get the save role page
        include_once($prc_path . 'permission/save_role.processor.php');
        break;
    case 37: // get the delete role page
        include_once($prc_path . 'permission/delete_role.processor.php');
        break;
    case 16: // get the edit template action
    case 19: // get the new template action
        include_once($action_path . 'element/mutate_templates.dynamic.php');
        break;
    case 20: // get the save processor
        include_once($prc_path . 'template/save_template.processor.php');
        break;
    case 21: // get the delete processor
        include_once($prc_path . 'template/delete_template.processor.php');
        break;
    case 96: // get the duplicate template processor
        include_once($prc_path . 'element/duplicate_element.processor.php');
        break;
    case 117:
        // change the tv rank for selected template
        include_once($action_path . 'element/mutate_template_tv_rank.dynamic.php');
        break;
    case 22: // get the edit snippet action
    case 23: // get the new snippet action
        include_once($action_path . 'element/mutate_snippet.dynamic.php');
        break;
    case 24: // get the save processor
        include_once($prc_path . 'snippet/save_snippet.processor.php');
        break;
    case 25: // get the delete processor
        include_once($prc_path . 'element/delete_element.processor.php');
        break;
    case 98: // get the duplicate processor
        include_once($prc_path . 'element/duplicate_element.processor.php');
        break;
    case 78: // get the edit snippet action
    case 77: // get the new chunk action
        include_once($action_path . 'element/mutate_htmlsnippet.dynamic.php');
        break;
    case 79: // get the save processor
        include_once($prc_path . 'chunk/save_htmlsnippet.processor.php');
        break;
    case 80: // get the delete processor
        include_once($prc_path . 'element/delete_element.processor.php');
        break;
    case 97: // get the duplicate processor
        include_once($prc_path . 'element/duplicate_element.processor.php');
        break;
    case 26: // get the cache emptying processor
        include_once($action_path . 'main/refresh_site.dynamic.php');
        break;
    case 106: // get module management
        include_once($action_path . 'element/modules.static.php');
        break;
    case 107: // get the new modul
    case 108: // get the edit module action
        include_once($action_path . 'element/mutate_module.dynamic.php');
        break;
    case 109: // get the save processor
        include_once($prc_path . 'module/save_module.processor.php');
        break;
    case 110: // get the delete processor
        include_once($prc_path . 'element/delete_element.processor.php');
        break;
    case 111: // get the duplicate processor
        include_once($prc_path . 'element/duplicate_element.processor.php');
        break;
    case 112:
        // execute/run the module
        include_once($prc_path . 'module/execute_module.processor.php');
        break;
    case 113: // get the module resources (dependencies) action
        include_once($action_path . 'element/mutate_module_resources.dynamic.php');
        break;
    case 100: // change the plugin priority
        include_once($action_path . 'element/mutate_plugin_priority.dynamic.php');
        break;
    case 101: // get the new plugin action
    case 102: // get the edit plugin action
        include_once($action_path . 'element/mutate_plugin.dynamic.php');
        break;
    case 103: // get the save processor
        include_once($prc_path . 'plugin/save_plugin.processor.php');
        break;
    case 104: // get the delete processor
        include_once($prc_path . 'element/delete_element.processor.php');
        break;
    case 105: // get the duplicate processor
        include_once($prc_path . 'element/duplicate_element.processor.php');
        break;
    case 127: // get review action
        include_once($action_path . 'document/revision.dynamic.php');
        break;
    case 128: // save draft action
        include_once($prc_path . 'document/save_draft_content.processor.php');
        break;
    case 129: // publish draft action
        include_once($prc_path . 'document/publish_draft_content.processor.php');
        break;
    case 130: // delete draft action
        include_once($prc_path . 'document/delete_draft_content.processor.php');
        break;
        // view phpinfo
    case 200: // show phpInfo
        include_once($action_path . 'report/phpinfo.static.php');
        break;
    case 201: // スタイルガイド（部品の見本を並べる確認用の画面）
        include_once($action_path . 'report/styleguide.static.php');
        break;
    case 202: // スタイルガイドの見本の本体（iframe の中。header を通さず完全な HTML を返す）
        include_once($action_path . 'report/styleguide_sample.static.php');
        exit;
        // file manager
    case 31: // get the page to manage files
        include_once($action_path . 'element/file_manager.static.php');
        break;
    case 40: // access permissions
        include_once($action_path . 'permission/access_permissions.dynamic.php');
        break;
    case 91:
        include_once($action_path . 'permission/web_access_permissions.dynamic.php');
        break;
    case 41: // access groups processor
        include_once($prc_path . 'permission/access_groups.processor.php');
        break;
    case 92:
        include_once($prc_path . 'permission/web_access_groups.processor.php');
        break;
    case 17: // get the settings editor
        include_once($action_path . 'tool/mutate_settings.dynamic.php');
        break;
    case 118: // call settings ajax include
        ob_clean();
        include_once "{$core_path}mutate_settings.ajax.php";
        break;
    case 30: // get the save settings processor
        include_once($prc_path . 'save_settings.processor.php');
        break;
    case 53: // get the settings editor
        include_once($action_path . 'report/sysinfo.static.php');
        break;
    case 54: // get the table optimizer/truncate processor
        include_once($prc_path . 'db/optimize_table.processor.php');
        break;
    case 13: // view logging
        include_once($action_path . 'report/logging.static.php');
        break;
    case 136: // view login history
        include_once($action_path . 'report/login_history.static.php');
        break;
    case 137: // generate manifest.json of an element
        include_once($prc_path . 'element/generate_manifest.processor.php');
        break;
    case 64: // get the Recycle bin emptier
        include_once($prc_path . 'document/remove_content.processor.php');
        break;
    case 67: // get the lock remover
        include_once($prc_path . 'remove_locks.processor.php');
        break;
    case 70: // get the schedule page
        include_once($action_path . 'report/site_schedule.static.php');
        break;
    case 71: // get the search page
        include_once($action_path . 'main/search.static.php');
        break;
    case 75: // User management
        include_once($action_path . 'permission/user_management.static.php');
        break;
    case 99:
        include_once($action_path . 'permission/web_user_management.static.php');
        break;
    case 86:
        include_once($action_path . 'permission/role_management.static.php');
        break;
    case 138: // テンプレート一覧
    case 139: // テンプレート変数一覧
    case 140: // チャンク一覧
    case 141: // スニペット一覧
    case 142: // プラグイン一覧
        include_once($action_path . 'element/element_list.static.php');
        break;
    case 144: // エレメントの一覧からの、まとめての操作（削除・カテゴリーの変更・有効と無効・公開と非公開）
        include_once($prc_path . 'element/element_operation.processor.php');
        break;
    case 149: // エレメントのゴミ箱
        include_once($action_path . 'element/element_trash.static.php');
        break;
    case 150: // エレメントのゴミ箱の操作（元に戻す・完全に削除・空にする）
        include_once($prc_path . 'element/element_trash.processor.php');
        break;
    case 148: // エレメントの名前を変える（エレメントツリーの「名前を変更」）
        include_once($prc_path . 'element/rename_element.processor.php');
        break;
    case 143: // カテゴリー一覧（名前の変更・削除）
        include_once($action_path . 'element/category_list.static.php');
        break;
    case 83: // Export to file
        include_once($action_path . 'tool/export_site.static.php');
        break;
    case 84: // Resource Selector
        include_once($action_path . 'element/resource_selector.static.php');
        break;
    case 93: // Backup Manager
        # header and footer will be handled interally
        include_once($action_path . 'tool/bkmanager.static.php');
        break;
    case 305: // Backup Manager
        include_once($prc_path . 'backup/restore.processor.php');
        break;
    case 306: // Backup Manager: download
        include_once($prc_path . 'backup/download.processor.php');
        break;
    case 307: // Backup Manager
        include_once($prc_path . 'backup/snapshot.processor.php');
        break;
    case 308: // HTML export job (JSON)
        include_once($prc_path . 'export_site.processor.php');
        break;
    case 309: // preview draft (JSON)
        include_once($prc_path . 'document/preview_draft.processor.php');
        break;
    case 94: // get the duplicate processor
        include_once($prc_path . 'document/duplicate_content.processor.php');
        break;
    case 9: // get the help page
        include_once($action_path . 'tool/help.static.php');
        break;
        // Template Variables - Based on Apodigm's Docvars
    case 300: // get the new document variable action
    case 301: // get the edit document variable action
        include_once($action_path . 'element/mutate_tmplvars.dynamic.php');
        break;
    case 302: // get the save processor
        include_once($prc_path . 'tmplvars/save_tmplvars.processor.php');
        break;
    case 303: // get the delete processor
        include_once($prc_path . 'tmplvars/delete_tmplvars.processor.php');
        break;
    case 304: // get the duplicate processor
        include_once($prc_path . 'element/duplicate_element.processor.php');
        break;
    case 114: // System log viewer
        include_once($action_path . 'report/eventlog.dynamic.php');
        break;
    case 501: //delete category
        include_once($prc_path . 'delete_category.processor.php');
        break;
    case 502: // rename category
        include_once($prc_path . 'rename_category.processor.php');
        break;
    case 998: //Output of OnManagerPageInit with Header/Footer
        if (is_array($evtOutOnMPI)) {
            echo implode('', $evtOutOnMPI);
        }
        break;
    case 999: //Output of OnManagerPageInit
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

if (in_array(manager()->action, [2, 3, 120, 4, 72, 27, 132, 131, 51, 133, 7, 87, 88, 11, 12, 74, 28, 38, 35, 16, 19, 117, 22, 23, 78, 77, 26, 106, 107, 108, 113, 100, 101, 102, 127, 200, 31, 40, 91, 17, 53, 13, 10, 70, 71, 75, 99, 86, 138, 139, 140, 141, 142, 143, 149, 83, 95, 9, 300, 301, 114, 136, 998]) && !$isRawSystemLogRequest && !$isPaneRequest) {
    include_once($action_path . 'footer.inc.php');
}

// AJAX断片応答にもfooter.inc.php相当の後処理を出力する(footer.inc.phpと共通のヘルパーを使用)
if ($isPaneRequest) {
    evoRenderPaneFooterExtras();
}

// 操作を記録する（シェルの部品の再取得 a=1 など、下に挙げた操作は記録しない）
switch (manager()->action) {
    case 1:
    case 7:
    case 2:
    case 998:
    case 999:
    case 144: // 1 件ごとに、element_operation.processor.php が ID と名前つきで書く
    case 145: // 1 件ごとに、undo_document.processor.php が ID と名前つきで書く
    case 146: // 動かしたときだけ、place_document.processor.php が ID と名前つきで書く
    case 147: // 変えたときだけ、rename_document.processor.php が ID と名前つきで書く
    case 148: // 変えたときだけ、rename_element.processor.php が ID と名前つきで書く
    case 150: // 1 件ごとに、element_trash.processor.php が ID と名前つきで書く
        break;
    default:
        if (!$isRawSystemLogRequest) {
            include_once(MODX_CORE_PATH . 'log.class.inc.php');
            $log = new logHandler;
            $log->initAndWriteLog();
        }
}
} catch (Throwable $exception) {
    manager_log_uncaught_throwable($exception);
    manager_render_uncaught_error($exception, $isRawSystemLogRequest);
    exit;
}

unset($_SESSION['itemname']); // clear this, because it's only set for logging purposes
