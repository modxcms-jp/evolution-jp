<?php

/**
 * 以前の形の DB のスナップショット（保存先の <名前>.sql）を、今の形（<名前>.<乱数>.php。先頭の行が PHP の処理を終える）に
 * 置き換える。.htaccess が効かないサーバーで、以前のスナップショットも URL から読めないようにする（assets/docs/backup.md）。
 *
 * 対象は、設定の保存先（snapshot_path）と既定の保存先（temp/backup/）。サイトの外・スナップショット専用でないフォルダは触らない
 * （EvoSnapshotStore::problem()）。一覧に出る名前・時刻・並びは変わらない。
 * 置き換えられなかったファイルは残し、警告のログを書いて先へ進む（アップデートは止めない）。
 * 2 回目は、以前の形のファイルが残っていなければ何もしない。途中で止まったあとの 2 回目は、残りだけを置き換える。
 */
return static function (EvoMigrationHelper $m) {
    require_once MODX_CORE_PATH . 'backup_manager.class.inc.php';

    $stores = [];
    foreach ([new EvoSnapshotStore((string) $m->setting('snapshot_path', '')), new EvoSnapshotStore('')] as $store) {
        $stores[$store->dir()] = $store;
    }
    foreach ($stores as $dir => $store) {
        $converted = 0;
        $failed = [];
        foreach ($store->legacyFiles() as $file) {
            EvoBackupManager::extendTimeLimit();
            if (EvoSnapshotStore::convertLegacyFile($dir . $file) === false) {
                $failed[] = $file;
                continue;
            }
            $converted++;
        }
        if ($converted) {
            $m->log('Converted snapshots (.sql) to the protected file form (.php).', [
                'snapshot_path' => $dir,
                'converted' => $converted,
            ]);
        }
        if ($failed) {
            $m->log(
                'Some snapshots (.sql) could not be converted to the protected file form and were left as they are. '
                . 'Check that the snapshot directory is writable, then download and delete them, or protect the directory on the server.',
                ['snapshot_path' => $dir, 'files' => $failed],
                2
            );
        }
    }
};
