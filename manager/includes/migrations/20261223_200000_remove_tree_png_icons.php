<?php

/**
 * リソースのアイコンの PNG を消す（#2335。SVG にした）。
 * 消すのは、過去の版が配布していたファイル（EvoRetiredFiles の tree_png_icons）だけ。2 回目は、消すものが無いので何もしない。
 */
return static function (EvoMigrationHelper $m) {
    $m->removeRetiredFiles('tree_png_icons');
};
