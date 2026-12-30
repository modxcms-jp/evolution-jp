<?php
if (!isset($modx) || !evo()->isLoggedin()) {
    exit;
}
if (!manager()->can('module.execute')) {
    alert()->setError(3);
    alert()->dumpError();
}

$id = any_intvar('id');

$tbl_site_modules = evo()->getFullTableName('site_modules');

// make sure the id's a number
if (!$id) {
    echo "Passed ID is NaN!";
    exit;
}

// 管理者以外は、use_udperms が有効なときだけ、モジュールのグループで絞る（判定は ManagerAPI::canExecuteModule()。
// サイドバーのモジュールの区画・ダッシュボード・モジュール管理の一覧の実行のメニューも同じ判定）
if (!manager()->canExecuteModule($id)) {
    alert()->setError(3);
    alert()->dumpError();
}

// 戻り先。モジュール管理（a=106）は new_module・edit_module のロールだけが開ける。実行だけのロールはダッシュボードへ戻す
$moduleListUrl = js_literal(
    manager()->canManageElement('module')
        ? EvoFormFlow::url(['a' => EvoFormFlow::screen('module', 'close')])
        : 'index.php?a=2'
);
$rs = db()->select('*', $tbl_site_modules, "id='" . $id . "'");
$limit = db()->count($rs);
if ($limit > 1) {
    echo "<script type='text/javascript'>" .
        "function jsalert(){ alert('Multiple modules sharing same unique id $id. Please contact the Site Administrator');" .
        "window.location.href={$moduleListUrl};}" .
        "setTimeout('jsalert()',100)" .
        "</script>";
    exit;
}
if ($limit < 1) {
    echo "<script type='text/javascript'>" .
        "function jsalert(){ alert('No record found for id $id');" .
        "window.location.href={$moduleListUrl};}" .
        "setTimeout('jsalert()',100)" .
        "</script>";
    exit;
}
$content = db()->getRow($rs);
evo()->moduleObject = $content;
if ($content['disabled']) {
    echo "<script type='text/javascript'>" .
        "function jsalert(){ alert('This module is disabled and cannot be executed.');" .
        "window.location.href={$moduleListUrl};}" .
        "setTimeout('jsalert()',100)" .
        "</script>";
    exit;
}

// load module configuration
require_once MODX_CORE_PATH . 'element_properties.class.inc.php';
$parameter = EvoElementProperties::runtimeValues($content);

// Set the item name for logger
sessionv('*itemname', $content['name']);

if ($parameter === null) {
    // manifest.json を読めないモジュール、requires を満たさないモジュールは実行しない（理由はモジュールの編集画面が出す）
    $unmet = evo()->refuseElement('module', $content['name'], $content);
    if ($unmet) {
        $described = EvoElementProperties::describeUnmet($unmet);
        $message = sprintf(lang('element_requires_module_not_run'), $described['required'], $described['current']);
    } else {
        $message = lang('element_manifest_module_not_run');
    }
    $output = '<p class="fail">' . hsc($message) . '</p>';
} else {
    $savedEventParams = evo()->event->saveParams();
    require_once MODX_CORE_PATH . 'element_body.class.inc.php';
    $output = evalModule((string) EvoElementBody::code('module', $content), $parameter);
    evo()->event->restoreParams($savedEventParams);
}

// モジュール出力が完全HTML(<html>を含む)なら従来どおり単独ページとして返し、
// 断片ならシェル(メニュー/ツリー)内に表示する
$isFullDocument = preg_match('/<\s*html\b/i', $output) === 1;
if ($isFullDocument) {
    if (!empty($isPaneRequest)) {
        // 断片ではないためshell.jsにフルページ遷移へフォールバックさせる
        header_remove('X-Evo-Pane');
        $isPaneRequest = false;
    }
    echo $output;
} else {
    if (empty($isPaneRequest)) {
        include_once(MODX_MANAGER_PATH . 'actions/header.inc.php');
    }
    echo $output;
    if (empty($isPaneRequest)) {
        include_once(MODX_MANAGER_PATH . 'actions/footer.inc.php');
    }
}

// evalModule
function evalModule($moduleCode, $params)
{
    // モジュールのコードが $modx を使えるよう、この関数のローカル変数に置く
    $modx = evo();
    $modx->event->params = &$params; // store params inside event object
    $modx->event->callParams = []; // モジュールの呼び出しに引数は無い
    if (is_array($params)) {
        extract($params, EXTR_SKIP);
    }
    ob_start();
    $moduleCode = trim($moduleCode);
    if (substr($moduleCode, 0, 5) === '<?php') {
        $moduleCode = substr($moduleCode, 5);
    }
    if (substr($moduleCode, -2) === '?>') {
        $moduleCode = substr($moduleCode, 0, -2);
    }
    if (function_exists('error_clear_last')) {
        error_clear_last();
    }

    $error_info = null;
    try {
        $mod = eval($moduleCode);
    } catch (\ParseError $exception) {
        $error_info = [
            'type' => E_PARSE,
            'message' => $exception->getMessage(),
            'file' => $exception->getFile(),
            'line' => $exception->getLine(),
        ];
        $mod = '';
    }
    $msg = ob_get_clean();
    if (!$error_info) {
        $error_info = error_get_last();
    }
    if ($error_info) {
        switch ($error_info['type']) {
            case E_NOTICE :
            case E_USER_NOTICE :
                $error_level = 1;
                break;
            case E_DEPRECATED :
            case E_USER_DEPRECATED :
                $error_level = 2;
                break;
            default:
                $error_level = 99;
        }
        $type = $error_info['type'];
        $file = $error_info['file'];
        $message = $error_info['message'];
        $line = $error_info['line'];
        $moduleName = $modx->moduleObject['name'] ?? 'Module';
        $willMessageQuit = config('error_reporting') === '99' || 2 < $error_level;

        if (($error_level > 1 || config('error_reporting') === '99') && !$willMessageQuit) {
            evo()->logEvent(0, $error_level > 2 ? 3 : 2, $message, $moduleName . ' - Module', [
                'error' => [
                    'type' => $type,
                    'message' => $message,
                    'file' => $file,
                    'line' => (int)$line,
                ],
            ]);
        }

        if ($willMessageQuit) {
            $modx->messageQuit('PHP Parse Error', '', true, $type, $file, $moduleName . ' - Module',
                $message, $line, $msg);
            $modx->event->alert("An error occurred while loading. Please see the event log for more information<p>" . hsc($msg) . "</p>");
        }
    }
    unset($modx->event->params);
    return $mod . $msg;
}
