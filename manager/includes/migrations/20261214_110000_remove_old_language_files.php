<?php

/**
 * 言語ファイルの旧い名前（english.inc.php・japanese-utf8.inc.php など）のファイルを消す（#2144）。
 * 言語のコード（ja・en）への改名で使わなくなった。上書きで更新したサイトには残る。
 * 管理画面・インストーラー・同梱の要素（DocManager・Ditto・eForm・TinyMCE 7）の 6 グループ。
 *
 * 消すのは、過去の版が配布していたファイル（EvoRetiredFiles の一覧）と、空になったフォルダーだけ。
 * 外から入れた言語ファイル（german.inc.php など）は消さない。2 回目は、消すものが無いので何もしない。
 */
return static function (EvoMigrationHelper $m) {
    $m->removeRetiredFiles('lang_names_2144_manager');
    $m->removeRetiredFiles('lang_names_2144_install');
    $m->removeRetiredFiles('lang_names_2144_docmanager');
    $m->removeRetiredFiles('lang_names_2144_ditto');
    $m->removeRetiredFiles('lang_names_2144_eform');
    $m->removeRetiredFiles('lang_names_2144_tinymce7');
};
