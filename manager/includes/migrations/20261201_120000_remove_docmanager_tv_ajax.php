<?php

/**
 * 配布から外した Doc Manager の assets/modules/docmanager/tv.ajax.php を消す。
 * この入口はモジュールの実行（a=112）を通らないので、モジュールのグループによる制限（ManagerAPI::canExecuteModule()）が効かない。
 * 上書きで更新したサイトには残って動くので消す。TV の入力欄の読み込みは、モジュールの実行の中で行う。
 *
 * 消すのは、過去の版が配布していたファイル（EvoRetiredFiles の一覧）だけ。2 回目は、消すものが無いので何もしない。
 */
return static function (EvoMigrationHelper $m) {
    $m->removeRetiredFiles('docmanager_tv_ajax');
};
