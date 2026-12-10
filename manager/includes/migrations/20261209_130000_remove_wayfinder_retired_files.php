<?php

/**
 * Wayfinder の configs/ の、配布から外したファイル（breadcrumb.class.inc.php・default.config.php.blank）を消す（#2151）。
 * 上書きで更新したサイトには残る。WFBC は Wayfinder 本体に移し、default.config.php は読まなくなった。
 *
 * 消すのは、過去の版が配布していたファイル（EvoRetiredFiles の一覧）と、空になったフォルダーだけ。
 * サイトが作った default.config.php や、利用者が足したプリセットは消さない。2 回目は、消すものが無いので何もしない。
 */
return static function (EvoMigrationHelper $m) {
    $m->removeRetiredFiles('wayfinder_2151');
};
