<?php
if (!isset($modx) || !evo()->isLoggedin()) {
    exit;
}

// 送り先はバックアップの画面の非表示の iframe。失敗は、親の画面が iframe の読み込みで #evoBackupError を読んで知らせる
$backupFailed = function ($message) {
    header('Content-Type: text/html; charset=UTF-8');
    echo '<!DOCTYPE html><html><head><meta charset="UTF-8"></head><body><p id="evoBackupError">'
        . hsc($message) . '</p></body></html>';
    exit;
};
if (!evo()->hasPermission('bk_manager')) {
    $backupFailed(lang('error_no_privileges'));
}

require_once MODX_CORE_PATH . 'backup_manager.class.inc.php';

// スナップショットの一覧からのダウンロード。保存先のファイルの先頭の行（EvoSnapshotStore::GUARD）を除いた
// ダンプを、スナップショットの名前（.sql）で渡す
if (post_choicevar('mode', ['snapshot'], '') === 'snapshot') {
    $store = (new EvoBackupManager())->store();
    $name = post_strvar('filename');
    $path = $store->path($name);
    $stream = $path === false ? false : EvoSnapshotStore::open($path);
    if ($stream === false) {
        $backupFailed(lang('bkmgr_restore_invalid_file'));
    }
    header('Expires: 0');
    header('Cache-Control: private');
    header('Pragma: cache');
    header('Content-Type: application/download');
    header('Content-Length: ' . (filesize($path) - ftell($stream)));
    // 以前からあるファイルは、ヘッダーに書けない字（日本語・空白・引用符）を名前に含むことがある
    header('Content-Disposition: attachment; filename="' . ($store->isValidFilename($name) ? $name : EvoBackupManager::downloadName()) . '"');
    fpassthru($stream);
    fclose($stream);
    exit;
}

$requested = postv('chk', []);
// 書き終えてからヘッダーを送る（失敗したときに壊れたファイルをダウンロードさせない）
$path = (new EvoBackupManager())->writeDownload(is_array($requested) ? $requested : [], post_boolvar('droptables'));
if ($path === 'no_tables') {
    $backupFailed(lang('bkmgr_backup_no_tables'));
}
if ($path === 'failed') {
    $backupFailed(lang('bkmgr_backup_failed'));
}
header('Expires: 0');
header('Cache-Control: private');
header('Pragma: cache');
header('Content-Type: application/download');
header('Content-Length: ' . filesize($path));
header('Content-Disposition: attachment; filename="' . EvoBackupManager::downloadName() . '"');
readfile($path);
unlink($path);
exit;
