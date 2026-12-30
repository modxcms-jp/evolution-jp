<?php

/**
 * 同梱の要素の、配布から外した古いファイル（assets/ の下の説明書・画像と、読まなくなった PHP・JS・CSS）を消す。
 * 上書きで更新したサイトには残り、直接 URL で開ける PHP もある。
 *
 * 消すのは、過去の版が配布していたファイル（EvoRetiredFiles の一覧）と、空になったフォルダーだけ。
 * 利用者が名前で呼べる設定・拡張、過去の同梱の本体が読むファイル、利用者が足したファイルは残る。
 * 2 回目は、消すものが無いので何もしない。
 */
return static function (EvoMigrationHelper $m) {
    $m->removeRetiredFiles('bundled_element_old_files');
};
