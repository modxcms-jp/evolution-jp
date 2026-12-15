<?php

/**
 * 廃止した設定「フロントエンドエディターの言語」（fe_editor_lang）の行を消す。
 * 読んでいたのは TinyMCE 3 だけで、TinyMCE 7 は管理画面の言語（manager_language）を使う（assets/docs/deprecations.md）。
 * 行が無ければ何もしない。
 */
return static function (EvoMigrationHelper $m) {
    if (!$m->hasSetting('fe_editor_lang')) {
        return;
    }
    $m->log('Removing retired setting fe_editor_lang', ['value' => (string)$m->setting('fe_editor_lang')]);
    $m->deleteSetting('fe_editor_lang');
};
