<?php

/**
 * リンクタグ [~ID~] の出力形式の設定 link_tag_url が存在しないサイトに、従来の設定値の相対パス（rel）を追加する。
 *
 * 既存のサイトは、[~ID~] を相対パスで出力する前提（テンプレートの <base href>）で作られている。
 * 新規インストールではマイグレーションを実行しないため、default.config.php の既定値（abs）になる。
 * 設定が存在する場合は何もしない。
 */
return static function (EvoMigrationHelper $m) {
    if ($m->hasSetting('link_tag_url')) {
        return;
    }
    $m->saveSetting('link_tag_url', 'rel');
    $m->log('Added link_tag_url as rel to keep the link tag output', ['link_tag_url' => 'rel']);
};
