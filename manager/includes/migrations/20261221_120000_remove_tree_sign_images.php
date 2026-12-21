<?php

/**
 * リソースツリーの開閉の＋－の画像を消す（#2356。開閉の印を tree.css が描く山形にした）。
 * 消すのは、過去の版が配布していたファイル（EvoRetiredFiles の tree_sign_images）だけ。2 回目は、消すものが無いので何もしない。
 */
return static function (EvoMigrationHelper $m) {
    $m->removeRetiredFiles('tree_sign_images');
};
