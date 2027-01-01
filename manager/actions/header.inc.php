<?php
global $modx;
if (!isset($modx) || !evo()->isLoggedin()) {
    exit;
}

// AJAX断片応答(X-Evo-Pane)では<html>・メニュー・ツリーを出力しない。
// 出力すると#mainPane内に入れ子で挿入され、画面崩れとローディング残りの原因になる。
// processorやerrorHandler::dumpError()など、自前でheader/footerを読み込む箇所もここで吸収する
if (evoIsPaneResponse()) {
    return;
}

// 共通のメニューの JS・CSS は、このページが読む（ContextMenu::render() は出さない）
include_once MODX_CORE_PATH . 'controls/contextmenu.php';
ContextMenu::markAssetsLoaded();

// invoke OnManagerRegClientStartupHTMLBlock event
$evtOut = evo()->invokeEvent('OnManagerMainFrameHeaderHTMLBlock');
require_once MODX_MANAGER_PATH . 'media/browser/evo/lib/BrowserModules.php';
?>
<!DOCTYPE html>
<html lang="<?= globalv('modx_lang_attribute', 'en') ?>" dir="<?= globalv('modx_textdir', 'ltr') ?>">

<head>
    <title data-format="<?= hsc(manager_title('{screen}')) ?>" data-site-only="<?= hsc(manager_title()) ?>"><?= hsc(manager_title()) ?></title>
    <meta charset="<?= hsc(evo()->config('modx_charset')) ?>">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <!-- ファイルブラウザ（断片として差し込む ES モジュール）の import に版を付ける。どのモジュールよりも前に置く -->
    <?= BrowserModules::importMap() ?>
    <?= csrfTokenMeta() ?>
    <?= manager_theme_stylesheets() ?>
    <link rel="stylesheet" type="text/css" href="<?= manager_asset('media/style/common/shell.css') ?>" />
    <link rel="stylesheet" type="text/css" href="<?= manager_asset('media/style/common/selection-dock.css') ?>" />
    <link rel="stylesheet" type="text/css" href="<?= manager_asset('media/style/common/notice.css') ?>" />
    <?php
    // ツリーを細くするとき、元の幅を割る数（shell.css の tree-narrow）
    $treeNarrow = manager_tree_narrow();
    ?>
    <style>
        :root {
            --shell-tree-width: <?= (int)$modx->config('manager_tree_width', 260) ?>px;
<?php if ($treeNarrow): ?>
            --shell-tree-narrow: <?= $treeNarrow ?>;
<?php endif; ?>
        }
    </style>
    <!-- OnManagerMainFrameHeaderHTMLBlock -->
    <?php if (is_array($evtOut)) {
        echo implode("\n", $evtOut);
    } ?>
    <script src="<?= manager_asset('media/script/evo-tooltip.js') ?>" type="text/javascript"></script>
    <script src="<?= manager_asset('media/script/evo-dialog.js') ?>" type="text/javascript"></script>
    <script src="<?= manager_asset('media/script/evo-notice.js') ?>" type="text/javascript"></script>
    <script type="text/javascript" src="<?= manager_asset('media/script/tabpane.js') ?>"></script>
    <!-- CSRFトークン自動付与。shell.jsがform.submitを退避するため先に読み込む -->
    <script type="text/javascript" src="<?= manager_asset('media/script/csrf.js') ?>"></script>
    <!-- jQuery 置き換え用の共通部品（Evo.ready / Evo.fetch / Evo.post） -->
    <script type="text/javascript" src="<?= manager_asset('media/script/evo.js') ?>"></script>
    <script type="text/javascript" src="<?= manager_asset('media/script/shell.js') ?>"></script>
    <script type="text/javascript" src="<?= manager_asset('media/script/sidebar.js') ?>"></script>
    <script type="text/javascript" src="<?= manager_asset('media/script/command-palette.js') ?>"></script>
    <script type="text/javascript" src="<?= manager_asset('media/script/resource-search.js') ?>"></script>
    <!-- 右クリックメニューの部品。document-actions.js とツリー（applyState()）が使うので、先に読む -->
    <script type="text/javascript" src="<?= manager_asset('media/script/context-menu.js') ?>"></script>
    <!-- 削除の入口（ツリーの右クリックメニュー・投稿画面・リソースの画面・一覧）が共通で使う -->
    <script type="text/javascript" src="<?= manager_asset('media/script/document-actions.js') ?>"></script>
    <script type="text/javascript" src="<?= manager_asset('media/browser/evo-file-picker.js') ?>"></script>
    <script type="text/javascript">
        // 旧フレーム参照(top.main / parent.main)互換: シェルではmainは自ウィンドウ
        window.main = window;
        // 完全な HTML に差し替わった画面（モジュール）の target="main" が、同じタブに届くようにする。iframe の名前は変えない
        if (window === window.top) {
            window.name = 'main';
        }

        if (window.EvoShell) {
            EvoShell.unsavedMessage = <?= js_literal(lang('warning_not_saved')) ?>;
            EvoShell.moreActionsLabel = <?= js_literal(lang('more_actions')) ?>;
            EvoShell.modalScreens = <?= js_value(array_values(ManagerAPI::MODAL_SCREENS)) ?>;
            EvoShell.closeLabel = <?= js_literal(lang('close')) ?>;
            EvoShell.networkErrorMessage = <?= js_literal(lang('shell_network_error')) ?>;
            EvoShell.sessionExpiredMessage = <?= js_literal(lang('shell_session_expired')) ?>;
            EvoShell.saveRejectedMessage = <?= js_literal(lang('shell_save_rejected')) ?>;
            EvoShell.sessionLostMessage = <?= js_literal(lang('shell_session_lost')) ?>;
            EvoShell.sessionRenewedMessage = <?= js_literal(lang('shell_session_renewed')) ?>;
            EvoShell.paneDirtyMessage = <?= js_literal(lang('shell_pane_dirty')) ?>;
        }
        EvoDialog.cancelLabel = <?= js_literal(lang('cancel')) ?>;
        EvoDialog.closeLabel = <?= js_literal(lang('close')) ?>;
        EvoNotice.closeLabel = <?= js_literal(lang('close')) ?>;
        <?php evo()->loadExtension('DocAPI'); ?>
        EvoDocumentActions.config = <?= evo()->doc->actionConfig() ?>;

        var treeopen = <?= $modx->config('tree_pane_open_default', 1) ?>;

        var documentDirty = false;
        var dontShowWorker = false;
        var baseurl = '<?= MODX_BASE_URL ?>';

        Evo.ready(function () {
            // メニュー/ツリー部品のscriptが定義済みになった後に初期化する
            if (treeopen === 0 && window.mainMenu) mainMenu.hideTreeFrame();
            // tree.ca は既定(開く)へここで戻さない。Evo.ready は画面のスクリプトより後に動き、
            // 移動などの画面が設定した値を上書きしてしまう。戻すのは shell.js の applyFragment()
            // (画面のスクリプトより前) と media/script/resource-tree.js (ツリーの読み込み時) が行う
        });

        // 編集系アクションで入力変更時にdocumentDirtyを立てる。
        // AJAX遷移後の断片にも適用できるよう関数化し、shell.jsからも呼ばれる
        // 同じ関数を渡すため、再バインドしても二重には登録されない
        function evoMarkDirty() {
            documentDirty = true;
        }

        window.evoBindDirtyTracking = function (action) {
            switch (parseInt(action, 10)) {
                case 27:
                case 4:
                case 87:
                case 88:
                case 11:
                case 12:
                case 28:
                case 38:
                case 35:
                case 16:
                case 19:
                case 22:
                case 23:
                case 77:
                case 78:
                case 107:
                case 108:
                case 113:
                case 100:
                case 101:
                case 102:
                case 300:
                case 301:
                    var mainPane = document.getElementById('mainPane');
                    if (mainPane) {
                        mainPane.querySelectorAll('input,textarea,select').forEach(function (el) {
                            if (!el.matches('#field_template,#which_editor,#after_save')) {
                                el.addEventListener('change', evoMarkDirty);
                            }
                        });
                    }
                    gotosave = false;
                    break;
            }
        };

        Evo.ready(function() {
            evoBindDirtyTracking(<?= (int)manager()->action ?>);
        });

        Evo.ready(function() {
            var preLoader = document.getElementById('preLoader');
            if (preLoader) preLoader.style.display = 'none';
        });

        window.addEventListener('beforeunload', function(e) {
            if (documentDirty || (window.EvoShell && EvoShell.isModalUnsaved())) {
                // 戻り値だけでは確認が出ないため、preventDefault と returnValue も使う
                var message = window.EvoShell ? window.EvoShell.unsavedMessage : <?= js_literal(lang('warning_not_saved')) ?>;
                e.preventDefault();
                e.returnValue = message;
                return message;
            }
            var actions = document.getElementById('actions');
            if (actions) actions.style.display = 'none';
            document.querySelectorAll('input,textarea,select').forEach(function (el) {
                el.classList.add('readonly');
            });
            var preLoader = document.getElementById('preLoader');
            if (preLoader) preLoader.style.display = '';
            if (!dontShowWorker && top.mainMenu) top.mainMenu.work();
        });
    </script>
</head>

<?php
// クロームレスモード: QuickManager等がiframeへ埋め込む際は、
// 旧mainフレーム相当のコンテンツのみを返し、メニュー/ツリー/SPA機能を出さない
$evoShellChromeless = (bool)anyv('quickmanager') || getv('chromeless') === '1';
?>
<body id="<?= preg_replace('@[^a-zA-Z0-9_-]@', '', get_strvar('f', 'mainpane')) ?: 'mainpane' ?>" class="<?= $evoShellChromeless ? '' : 'evo-shell' ?><?= !$evoShellChromeless && $treeNarrow ? ' tree-narrow' : '' ?><?= !$evoShellChromeless && config('manager_activity_bar') === 'top' ? ' activity-bar-top' : '' ?><?= globalv('modx_textdir') === 'rtl' ? ' rtl' : '' ?>">
    <script type="text/javascript">
        // 旧ondragstart="return false"(body属性)相当。画像・リンク・選択テキストの
        // ネイティブドラッグを防ぐ。ただしbody属性方式はD&Dソート(dragdrop-sort.js)の
        // dragstartまでバブリングで潰すため、draggable明示要素は除外して許可する
        document.body.addEventListener('dragstart', function (e) {
            var el = e.target && e.target.nodeType === 1 ? e.target : e.target.parentElement;
            if (el && el.closest && el.closest('[draggable="true"]')) {
                return;
            }
            e.preventDefault();
        });
<?php if (!$evoShellChromeless): ?>
        EvoSidebar.initDrawer();
<?php endif; ?>
    </script>
    <div id="preLoader">
        <div class="preLoaderText"><?= style('ajax_loader') ?></div>
    </div>
<?php
if (!$evoShellChromeless) {
    // シェル: 旧framesetのメニュー/ツリーを同一ページの部品として描画する
    $tmp = ['action' => manager()->action];
    evo()->invokeEvent('OnManagerPreFrameLoader', $tmp);

    // 部品を独立スコープで実行し、部品側のローカル変数($tpl,$ph等)が
    // 後続のアクションファイル(同一スコープで実行される)を汚染しないようにする
    $evoShellIncludePartial = static function (string $evoShellPartialPath): void {
        // 部品が読むグローバル変数だけを明示する。設定値は config() で読む
        global $modx, $_lang, $modx_version, $modx_branch, $modx_full_appname, $modx_textdir, $modx_manager_charset;
        include_once $evoShellPartialPath;
    };
    $evoShellIncludePartial(MODX_MANAGER_PATH . 'frames/menu.php');
    $evoShellIncludePartial(MODX_MANAGER_PATH . 'frames/activity_bar.php');
    // サイドバー。幅・開閉・細くする設定はこの箱が受け持ち、中の区画（data-sidebar-view）がそれぞれスクロールする（shell.css）
    echo '<div id="evoSidebar">' . "\n";
    $evoShellIncludePartial(MODX_MANAGER_PATH . 'frames/tree.php');
    $evoShellIncludePartial(MODX_MANAGER_PATH . 'frames/elements.php');
    $evoShellIncludePartial(MODX_MANAGER_PATH . 'frames/modules.php');
    $evoShellIncludePartial(MODX_MANAGER_PATH . 'frames/files.php');
    $evoShellIncludePartial(MODX_MANAGER_PATH . 'frames/search.php');
    echo '</div>' . "\n";
    unset($evoShellIncludePartial);
    // ツリーの欄の幅のつまみ。閉じているときは左端の帯になり、押すと開く（shell.js の initTreeResizer()）
    echo '<div id="evoTreeResizer" data-show-label="' . hsc(lang('show_sidebar')) . '" data-narrow-restore-label="' . hsc(lang('tree_narrow_restore_hint')) . '"></div>' . "\n";

    $tmp = ['action' => manager()->action];
    evo()->invokeEvent('OnManagerFrameLoader', $tmp);
}
// footer.inc.phpが</main>を出力してよいかの目印(header.inc.phpを介さず
// 独自に<html>を出力するアクションが将来追加された場合、footerだけが呼ばれるため)
if (!defined('EVO_SHELL_MAIN_OPENED')) {
    define('EVO_SHELL_MAIN_OPENED', true);
}
?>
    <main id="mainPane">
