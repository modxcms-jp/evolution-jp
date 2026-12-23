<?php

/**
 * 管理画面のアイコンの PNG・GIF を消す（#2357。SVG にした）。
 * 消すのは、過去の版が配布していたファイル（EvoRetiredFiles の manager_icon_images）だけ。2 回目は、消すものが無いので何もしない。
 */
return static function (EvoMigrationHelper $m) {
    $m->removeRetiredFiles('manager_icon_images');
};
