<?php

/**
 * 見つからなかったページ（404）の集計の表 missing_pages を足す。表は manager/includes/setup/create_tables.sql が作り、
 * ここでは何もしない（このマイグレーションがあることで、既存のサイトがアップデーターへ送られる）。
 */
return static function (EvoMigrationHelper $m) {
};
