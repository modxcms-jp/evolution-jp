<?php

/**
 * 廃止した設定「管理画面のメニュー」（topmenu_site・topmenu_element・topmenu_security・topmenu_user・topmenu_tools・topmenu_reports）の行を消す。
 * メニューのタブと項目の並びは、本体（manager/frames/menu.php）が決める（assets/docs/deprecations.md）。
 *
 * - 行は値を問わず消す
 * - 値が、これまでの既定値のどれかと同じなら（前後の空白と * を除いて比べる）、情報のログだけを残す
 * - 違う値（空を含む）は、利用者が変えた値なので、元の値を警告のログに残す
 * 既定値の一覧は、書いた時点の値（default.config.php からは消えるため）。
 * 2 回目は、行が無いので何もしない。
 */
return static function (EvoMigrationHelper $m) {
    if (!$m->tableExists('system_settings')) {
        return;
    }
    $defaults = [
        'topmenu_site' => [
            'home,preview,refresh_site,search,resource_list,add_resource,add_weblink',
            'home,preview,refresh_site,search,add_resource,add_weblink',
            'home,preview,refresh_site,resource_list,add_resource,add_weblink',
        ],
        'topmenu_element' => [
            'template_list,tmplvar_list,chunk_list,snippet_list,plugin_list,category_list,manage_files',
            'template_list,tmplvar_list,chunk_list,snippet_list,plugin_list,element_list,manage_files',
            'element_management,manage_files,manage_metatags',
            'element_management,manage_files',
        ],
        'topmenu_security' => [
            'user_manage,web_user_manage,role_manage,manager_permissions,web_permissions,remove_locks',
        ],
        'topmenu_user' => [
            'change_user_pf,change_password',
            'change_user_pf,change_password,messages',
        ],
        'topmenu_tools' => [
            'bk_manager,export_site,edit_settings',
            'bk_manager,import_site,export_site,edit_settings',
            'bk_manager,export_site,import_site,edit_settings',
            'bk_manager,import_site,export_site,search,edit_settings',
        ],
        'topmenu_reports' => [
            'site_schedule,eventlog_viewer,view_logging,view_login_history,view_sysinfo',
            'site_schedule,eventlog_viewer,view_logging,view_sysinfo',
        ],
    ];
    foreach ($defaults as $name => $known) {
        if (!$m->hasSetting($name)) {
            continue;
        }
        $value = (string)$m->setting($name);
        $names = [];
        foreach (explode(',', $value) as $item) {
            $item = trim(trim($item), '* ');
            if ($item !== '') {
                $names[] = $item;
            }
        }
        if (in_array(implode(',', $names), $known, true)) {
            $m->log(sprintf('Removing retired setting %s', $name), ['value' => $value]);
        } else {
            $m->log(
                sprintf(
                    'Removing retired setting %s. The manager menu is now decided by the core,'
                    . ' so this custom value is no longer used. Use role permissions to hide menu items',
                    $name
                ),
                ['value' => $value],
                2
            );
        }
        $m->deleteSetting($name);
    }
};
