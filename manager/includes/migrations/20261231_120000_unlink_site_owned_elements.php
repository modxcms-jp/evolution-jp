<?php

/**
 * 登録したあとはサイトのものになる同梱のチャンク・テンプレート・TV を、manifest.json から切り離す（`manifest_path` を NULL にする）。
 * どれも DB だけで動き、アップデートで入れ直さない。名前・内容・バージョンは変えない。
 *
 * mm_rules は ManagerManager のフォルダーに移したので、`assets/chunks/mm_rules/` の配布ファイルを消す。
 * 2 回目は、対象の行もファイルも無いので何もしない。
 */
return static function (EvoMigrationHelper $m) {
    $paths = [
        'site_htmlsnippets' => 'assets/chunks/mm_rules/manifest.json',
        'site_templates' => 'assets/templates/bootstrap/manifest.json',
        'site_tmplvars' => 'assets/tvs/documentTags/manifest.json',
    ];
    foreach ($paths as $table => $path) {
        if (!$m->tableExists($table) || !$m->columnExists($table, 'manifest_path')) {
            continue;
        }
        $m->exec(
            sprintf("UPDATE %s SET `manifest_path`=NULL WHERE `manifest_path`='%s'", $m->table($table), db()->escape($path)),
            "Unlink the site-owned elements of {$table} from manifest.json"
        );
    }
    $m->removeRetiredFiles('mm_rules_chunk');
};
