<?php

/**
 * 以前の形のログ（temp/logs/<種類>/YYYY/MM/<種類>-YYYY-MM-DD.log と .log.<世代>）を、今の形
 * （<種類>-YYYY-MM-DD[.<世代>].<乱数>.php。先頭の行が PHP の処理を終える）に置き換える。
 * .htaccess が効かないサーバーで、以前のログも URL から読めないようにする（assets/docs/file-storage.md の決まり 5）。
 * 以前のログは名前（日付）を推測でき、保存日数（system_log_keep_days）が 0 のサイトでは消えずに残るため、消えるのを待たずに置き換える。
 *
 * 対象はシステムログ（system）とインストールのログ（install）。画面と CLI に表示される名前・日付・並び・時刻は変わらない。
 * 置き換えられなかったファイルは、件数だけを警告のログに書いて先へ進む（アップデートは止めない）。
 * 2 回目は、以前の形のファイルが残っていなければ何もしない。途中で止まったあとの 2 回目は、残りだけを置き換える。
 */
return static function (EvoMigrationHelper $m) {
    require_once MODX_CORE_PATH . 'log_file.class.inc.php';

    // シンボリックリンクのフォルダには入らない
    $collect = static function ($dir, $depth) use (&$collect) {
        $found = [];
        foreach (@scandir($dir) ?: [] as $entry) {
            if ($entry === '.' || $entry === '..' || is_link($dir . $entry)) {
                continue;
            }
            if (is_dir($dir . $entry)) {
                if ($depth < 3) {
                    $found = array_merge($found, $collect($dir . $entry . '/', $depth + 1));
                }
                continue;
            }
            $parsed = EvoLogFile::parse($entry);
            if ($parsed && $parsed['legacy']) {
                $found[] = $dir . $entry;
            }
        }
        return $found;
    };

    $converted = 0;
    $failed = 0;
    foreach ($collect(MODX_BASE_PATH . 'temp/logs/', 0) as $legacy) {
        if (EvoLogFile::convertLegacy($legacy) === false) {
            $failed++;
            continue;
        }
        $converted++;
    }
    if ($converted) {
        $m->log('Converted log files (.log) to the protected file form (.php).', ['converted' => $converted]);
    }
    if ($failed) {
        $m->log(
            'Some log files (.log) could not be converted to the protected file form and were left as they are. '
            . 'Check that temp/logs/ is writable, then delete the remaining .log files, or protect the directory on the server.',
            ['failed' => $failed],
            2
        );
    }
};
