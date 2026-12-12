<?php

/**
 * リンクのタグ [~ID~] の出力の設定 link_tag_url の行が無いサイトに、相対パス（rel）の行を足す。
 *
 * 既存のサイトは、[~ID~] が相対パスを出す前提（テンプレートの <base href>）で作られている。
 * 新規インストールはマイグレーションを流さないので、default.config.php の既定（abs）になる。
 * 行があれば何もしない。
 */
return static function (EvoMigrationHelper $m) {
    if ($m->hasSetting('link_tag_url')) {
        return;
    }
    $m->saveSetting('link_tag_url', 'rel');
    $m->log('Added link_tag_url as rel to keep the link tag output', ['link_tag_url' => 'rel']);
};
