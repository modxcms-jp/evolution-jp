<?php

/**
 * TinyMCE 7 の設定「チャンクのカテゴリー」を、カテゴリーの名前（tinymce7_template_category）から id（tinymce7_template_category_id）に移す（#2294）。
 * 同じ名前のカテゴリーが見つかれば id を保存して古い行を消す。空の値は消すだけ。
 * 見つからないときは古い行を残し、警告のログを出す（TinyMCE 7 は古い行を読まないので、設定画面で選び直す）。
 * 古い行しか対象にしないので、2 回目は何も変わらない（見つからない値は同じ警告だけが出る）。
 */
return static function (EvoMigrationHelper $m) {
    $old = 'tinymce7_template_category';
    $new = 'tinymce7_template_category_id';
    if (!$m->hasSetting($old)) {
        return;
    }

    $name = trim((string)$m->setting($old));
    if ($name === '') {
        $m->deleteSetting($old);
        return;
    }

    // すでに id を選んでいるときは、その選択を残す
    if ((string)$m->setting($new, '') !== '') {
        $m->deleteSetting($old);
        return;
    }

    $rows = $m->tableExists('categories')
        ? $m->rows(
            sprintf(
                "SELECT `id` FROM %s WHERE `category`='%s' ORDER BY `id` LIMIT 1",
                $m->table('categories'),
                db()->escape($name)
            ),
            'SELECT category of tinymce7_template_category'
        )
        : [];
    if (!$rows) {
        $m->log(
            'No category has the name set in tinymce7_template_category. The setting is kept and ignored; choose the chunk category again in the TinyMCE 7 settings',
            ['count' => 1, 'name' => $name],
            2
        );
        return;
    }

    $id = (int)$rows[0]['id'];
    $m->saveSetting($new, (string)$id);
    $m->deleteSetting($old);
    $m->log('Moved the setting to a category id', ['setting' => $old, 'name' => $name, 'id' => $id]);
};
