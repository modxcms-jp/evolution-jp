<?php

/**
 * エレメント管理（a=76）を種類ごとの一覧とカテゴリー一覧に分けたので、上部メニュー「エレメント」の並びを合わせる。
 *
 * - topmenu_element が旧既定値のままのときだけ、種類ごとの一覧を並べた今の既定値にする
 * - 変えた値は書き換えない（設定そのものを廃止するマイグレーションが、値を問わず消す）
 * 2 回目は、何も書き換えない。
 */
return static function (EvoMigrationHelper $m) {
    if (!$m->tableExists('system_settings')) {
        return;
    }
    $old = 'element_management,manage_files';
    $new = 'template_list,tmplvar_list,chunk_list,snippet_list,plugin_list,category_list,manage_files';
    $value = $m->setting('topmenu_element');
    if ($value === $old) {
        $m->saveSetting('topmenu_element', $new);
        $m->log('Updated the setting', ['setting' => 'topmenu_element', 'old' => $old, 'new' => $new]);
    }
};
