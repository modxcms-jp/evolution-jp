<?php
/**
 * ファイル管理(a=31)。ファイルブラウザ(manager/media/browser/evo/)を、管理モードで、メインの領域に出す。
 * 画面を出すだけで、読み書きはすべて API(api.php)が受ける。開くフォルダと、選んで見せるファイルは folder と select で指定する(ルートからの相対パス)。
 */
if (!isset($modx) || !evo()->isLoggedin()) {
    exit;
}

require_once MODX_MANAGER_PATH . 'media/browser/evo/lib/BrowserConfig.php';
require_once MODX_MANAGER_PATH . 'media/browser/evo/lib/PathGuard.php';
require_once MODX_MANAGER_PATH . 'media/browser/evo/lib/BrowserScope.php';
require_once MODX_MANAGER_PATH . 'media/browser/evo/lib/ManageScope.php';
require_once MODX_MANAGER_PATH . 'media/browser/evo/lib/BrowserView.php';

$fb_config = new BrowserConfig(evo());
// 管理モードを使ってよいかは API と同じ条件(ManageScope::authorize())。画面を出すだけで、API の認可の代わりにはならない
$fb_scope = ManageScope::authorize(evo());
if (is_array($fb_scope)) {
    alert()->setError(3);
    alert()->dumpError();
}

$fb_folder = get_strvar('folder');
$fb_select = get_strvar('select');

echo BrowserView::managePane(
    BrowserView::jsConfig(evo(), $fb_config, [
        'entry' => 'manage',
        'apiUrl' => 'media/browser/evo/api.php',
        'apiParams' => ['scope' => 'manage'],
        'initialFolder' => $fb_folder,
        'initialSelect' => $fb_select,
        'rootLabel' => $fb_scope->rootLabel(),
        'maxUploadSize' => $fb_scope->maxUploadSize(),
        'canUpload' => $fb_scope->allows('file_upload'),
        'canModify' => $fb_scope->allows('file_edit'),
    ]),
    lang('file_manager')
);
