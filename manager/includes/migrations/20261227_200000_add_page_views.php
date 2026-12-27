<?php

/**
 * ページの表示回数の表 page_views を足す。表は manager/includes/setup/create_tables.sql が作り、ここでは作らない
 * （このマイグレーションがあることで、既存のサイトがアップデーターへ送られる）。
 * 「アクセスログを記録」（track_visitors）を「はい」にしていたサイトは、本体の記録も始まるので、ログで知らせる。
 */
return static function (EvoMigrationHelper $m) {
    if ((string)$m->setting('track_visitors') === '1') {
        $m->log('Page views are now recorded by the core because track_visitors is on', ['setting' => 'track_visitors']);
    }
};
