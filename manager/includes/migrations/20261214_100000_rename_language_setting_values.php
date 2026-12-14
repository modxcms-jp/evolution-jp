<?php

/**
 * 言語の設定（manager_language・fe_editor_lang）の値を、言語ファイルの名前から言語のコードに移す（#2144）。
 * japanese-utf8・japanese-euc → ja、english → en（大文字・小文字は区別しない）。
 * japanese-euc は 1.0.x が配布した日本語のファイルで、今は読めずに英語になっている。同じ選択を新しい名前に移す。
 *
 * 対象は、グローバル設定（system_settings）と、ユーザーごとの設定（user_settings）。
 * 同じ選択の新しい名前に移すだけで、ほかの値（外から入れた german など）は書き換えない。
 * 言語のコードの形に合わない値が残るときは、警告のログで知らせる（管理画面は英語になる。設定で選び直す）。
 * 値を書き換えないので、2 回目は移す値が無く、警告だけが同じ内容で出る。
 */
return static function (EvoMigrationHelper $m) {
    $map = ['japanese-utf8' => 'ja', 'japanese-euc' => 'ja', 'english' => 'en'];
    $names = ['manager_language', 'fe_editor_lang'];
    // 言語のコードの形。流れた時点の判定を固定するため、DocumentParser::isLanguageCode() は呼ばずにここに書く
    $codePattern = '/\A[a-z]{2,3}(?:-[A-Za-z0-9]{2,8})*\z/';

    foreach ($names as $name) {
        $current = $m->setting($name);
        if ($current === null) {
            continue;
        }
        $current = (string)$current;
        $new = $map[strtolower($current)] ?? null;
        if ($new !== null) {
            $m->saveSetting($name, $new);
            $m->log('Updated the setting', ['setting' => $name, 'old' => $current, 'new' => $new]);
        } elseif ($current !== '' && !preg_match($codePattern, $current)) {
            $m->log(
                'The setting is not a language code. The manager shows English until it is chosen again',
                ['setting' => $name, 'value' => $current],
                2
            );
        }
    }

    if (!$m->tableExists('user_settings')) {
        return;
    }
    $in = "'" . implode("','", db()->escape($names)) . "'";
    foreach ($map as $old => $new) {
        $m->exec(
            sprintf(
                "UPDATE %s SET `setting_value`='%s' WHERE `setting_name` IN (%s) AND LOWER(`setting_value`)='%s'",
                $m->table('user_settings'),
                db()->escape($new),
                $in,
                db()->escape($old)
            ),
            "UPDATE language settings of user_settings {$old}"
        );
        $updated = (int)db()->getAffectedRows();
        if ($updated) {
            $m->log('Updated language settings of user settings', ['old' => $old, 'new' => $new, 'rows' => $updated]);
        }
    }

    $unknown = [];
    $rows = $m->rows(
        sprintf(
            "SELECT `user`, `setting_name`, `setting_value` FROM %s WHERE `setting_name` IN (%s)",
            $m->table('user_settings'),
            $in
        ),
        'SELECT language settings of user_settings'
    );
    foreach ($rows as $row) {
        if ($row['setting_value'] !== '' && !preg_match($codePattern, $row['setting_value'])) {
            $unknown[$row['setting_name']][] = (int)$row['user'];
        }
    }
    foreach ($unknown as $name => $users) {
        $m->log(
            'The user setting is not a language code. The manager shows English until it is chosen again',
            ['setting' => $name, 'users' => $users],
            2
        );
    }
};
