<?php

/**
 * 管理画面のテーマの、使わなくなった画像を消す（#1675。配布 zip を小さくするために外した）。
 * 消すのは、過去の版が配布していたファイル（EvoRetiredFiles の manager_style_unused_images）だけ。2 回目は、消すものが無いので何もしない。
 */
return static function (EvoMigrationHelper $m) {
    $m->removeRetiredFiles('manager_style_unused_images');
};
