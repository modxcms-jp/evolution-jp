<?php

/**
 * install/ に残った、表の定義・イベント名・設定ファイルの雛形・SQL を流すクラス・utf8mb4 の変換のクラスを消す（#2352）。
 * どれも manager/includes/ へ移り、新しい版は読まない。上書きで更新したサイトには、古い版の中身のまま残る。
 * 対象は install/ の sqlParser.class.php・convert2utf8mb4.php・sql/create_tables.sql・sql/system_eventnames.sql・tpl/config.inc.tpl。
 *
 * 消すのは、過去の版が配布していたファイル（EvoRetiredFiles の一覧）と、空になったフォルダーだけ。install/ のほかのファイルには触らない。
 * install/ が無い・シンボリックリンクのサイトでは何もしない。2 回目は、消すものが無いので何もしない。
 */
return static function (EvoMigrationHelper $m) {
    $m->removeRetiredFiles('setup_files_2352_install');
};
