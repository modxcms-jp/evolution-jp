<?php

/**
 * 以前の形の DB のスナップショット（保存先の <名前>.sql）を、今の形（<名前>.<乱数>.php。先頭の行が PHP の処理を終える）に
 * 置き換える。.htaccess が効かないサーバーで、以前のスナップショットも URL から読めないようにする（assets/docs/backup.md）。
 *
 * 対象は、設定の保存先（snapshot_path）、既定の保存先（temp/backup/）、1.0 系の置き場所（assets/backup/）。サイトの外・スナップショット専用でないフォルダは触らない
 * （EvoSnapshotStore::problem()）。一覧に出る名前・時刻・並びは変わらない。
 * 置き換えられなかったファイルと、専用でないフォルダに残る .sql は、件数だけを警告のログに書いて先へ進む（アップデートは止めない）。
 * 2 回目は、以前の形のファイルが残っていなければ何もしない。途中で止まったあとの 2 回目は、残りだけを置き換える。
 */
return static function (EvoMigrationHelper $m) {
    require_once MODX_CORE_PATH . 'backup_manager.class.inc.php';

    // 保存先の判定は、DB の設定値で行う（アップデーターの中でも CLI でも同じ判定にする）
    $rbBaseDir = (string) $m->setting('rb_base_dir', '');
    $stores = [];
    foreach ([(string) $m->setting('snapshot_path', ''), '', EvoSnapshotStore::LEGACY_DIR] as $value) {
        $store = new EvoSnapshotStore($value, $rbBaseDir);
        $stores[$store->dir()] = $store;
    }
    $converted = 0;
    $failed = 0;
    $skipped = 0;
    foreach ($stores as $dir => $store) {
        // スナップショット専用でないフォルダは触らないが、.sql が残っていれば知らせる（黙って飛ばさない）
        if ($store->problem() === EvoSnapshotStore::SHARED) {
            $skipped += count(glob($dir . '*.sql') ?: []);
            continue;
        }
        foreach ($store->legacyFiles() as $file) {
            EvoBackupManager::extendTimeLimit();
            if (EvoSnapshotStore::convertLegacyFile($dir . $file) === false) {
                $failed++;
                continue;
            }
            $converted++;
        }
    }
    // ログは推測できる場所にあるので、保存先とファイルの名前は書かない
    if ($converted) {
        $m->log('Converted snapshots (.sql) to the protected file form (.php).', ['converted' => $converted]);
    }
    if ($failed) {
        $m->log(
            'Some snapshots (.sql) could not be converted to the protected file form and were left as they are. '
            . 'Check the snapshot directory for remaining .sql files and that it is writable, '
            . 'then download and delete them, or protect the directory on the server.',
            ['failed' => $failed],
            2
        );
    }
    if ($skipped) {
        $m->log(
            'The snapshot directory is shared with other files, so its .sql files were not converted to the protected file form. '
            . 'Move the snapshots to a directory used only for snapshots, or delete them after downloading.',
            ['skipped' => $skipped],
            2
        );
    }
};
