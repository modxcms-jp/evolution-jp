<?php

/**
 * 同梱の要素の旧い雛形（assets/ の *.install_base.tpl。13 件）を消す。定義は各要素のディレクトリの manifest.json に移した（#2075）。
 * 上書きで更新したサイトには旧い雛形が残り、アップデーターが「外から入れた旧い雛形」として読んでしまう。
 * 同じ要素の manifest.json があれば雛形のほうは使わないが、manifest.json の版を上げたあとに古い雛形の版が混ざらないよう消す。
 *
 * 消すのは、過去の版が配布していたファイル（EvoRetiredFiles の一覧）と、空になったフォルダーだけ。
 * 利用者が足した雛形は消さない。2 回目は、消すものが無いので何もしない。
 */
return static function (EvoMigrationHelper $m) {
    $m->removeRetiredFiles('element_install_base');
};
