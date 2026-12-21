<?php

/**
 * 上部メニューの「レポート」に「ログイン履歴」（view_login_history）を加える。
 * topmenu_reports が旧既定値のままのときだけ今の既定値にする（変えた値は残す。設定 topmenu_* は 20261219_100000_retire_topmenu_settings が消す）。
 *
 * このマイグレーションがあることで、既存のサイトがアップデーターへ送られ、
 * manager/includes/setup/create_tables.sql が表 manager_login_log を作る（表はここでは作らない）。
 * 2 回目は、書き換える値がないので何もしない。
 */
return static function (EvoMigrationHelper $m) {
    if (!$m->tableExists('system_settings')) {
        return;
    }
    $old = 'site_schedule,eventlog_viewer,view_logging,view_sysinfo';
    $new = 'site_schedule,eventlog_viewer,view_logging,view_login_history,view_sysinfo';
    if ($m->setting('topmenu_reports') === $old) {
        $m->saveSetting('topmenu_reports', $new);
        $m->log('Updated the setting', ['setting' => 'topmenu_reports', 'old' => $old, 'new' => $new]);
    }
};
