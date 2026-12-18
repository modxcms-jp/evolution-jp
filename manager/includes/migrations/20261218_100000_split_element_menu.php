<?php

/**
 * エレメント管理（a=76）を種類ごとの一覧とカテゴリー一覧に分けたので、上部メニュー「エレメント」の並びを合わせる。
 *
 * - topmenu_element が旧既定値のままのときだけ、種類ごとの一覧を並べた今の既定値にする
 * - 変えた値は書き換えない。その中に element_management があれば、足せる項目の名前を警告のログに残す
 *   （残った element_management は、メニューの項目が無いので表示されない）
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
        return;
    }

    // メニュー（manager/frames/menu.php の buildMenu()）と同じ読み方で、項目の名前に分ける
    $names = [];
    foreach (explode(',', (string) $value) as $name) {
        $names[] = trim(trim($name), '* ');
    }
    if (in_array('element_management', $names, true)) {
        $m->log(
            'The menu item element_management was removed with the Manage Elements screen.'
            . ' Add these names to the setting to show the element list screens',
            [
                'setting' => 'topmenu_element',
                'value' => $value,
                'names' => 'template_list,tmplvar_list,chunk_list,snippet_list,plugin_list,category_list',
            ],
            2
        );
    }
};
