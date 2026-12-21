<?php

/**
 * install/sql/ に残った、新規インストールだけが読む初期データの SQL を消す（#485）。
 * どれも manager/includes/setup/ へ移り、新しい版は読まない。上書きで更新したサイトには、古い版の中身のまま残る。
 * 対象は install/ の sql/default_settings.sql・sql/default_settings_custom.sql・sql/sample_data.sql。
 * 利用者が手を入れた sql/default_settings_custom.sql も消える（新しい版は manager/includes/setup/ の同じ名前のファイルを読む）。
 *
 * 消すのは、過去の版が配布していたファイル（EvoRetiredFiles の一覧）と、空になったフォルダーだけ。install/ のほかのファイルには触らない。
 * install/ が無い・シンボリックリンクのサイトでは何もしない。2 回目は、消すものが無いので何もしない。
 */
return static function (EvoMigrationHelper $m) {
    $m->removeRetiredFiles('install_sql_485');
};
