<?php
if (!function_exists('apply_manager_style_defaults')) {
    function apply_manager_style_defaults(string $themePath, array $overrides = []): void
    {
        // $_lang は、外部のテーマの config.php・welcome.php がファイルのスコープで読む場合に備えて global に残す
        global $modx, $_style, $_lang;

        if (!isset($modx) || !evo()->isLoggedin()) {
            exit;
        }

        $config = array_merge([
            'tab_your_info' => 1,
            'tab_online' => 1,
            'iconResources' => 1,
            'iconNewDoc' => 1,
            'iconSearch' => 1,
            'iconElements' => 1,
            'iconSettings' => 1,
            'iconFileManager' => 1,
            'iconEventLog' => 1,
            'iconSysInfo' => 1,
            'iconHelp' => 1,
            'manager_menu_height' => 86,
        ], $overrides);

        $configPath = "{$themePath}/config.php";
        if (is_file($configPath)) {
            $configFromFile = include $configPath;
            if (is_array($configFromFile)) {
                $config = array_merge($config, $configFromFile);
            }
        }

        // ホーム画面の部品。テーマに welcome.php があればそれを、無ければ共通のものを使う
        $welcomePath = "{$themePath}/welcome.php";
        include_once is_file($welcomePath) ? $welcomePath : __DIR__ . '/welcome.php';

        if ($config['manager_menu_height'] !== null) {
            $menuHeight = (int)$config['manager_menu_height'];
            if (config('manager_menu_height') === null || (int)config('manager_menu_height') < $menuHeight) {
                $modx->config['manager_menu_height'] = (string)$menuHeight;
            }
        }

        if ($config['tab_your_info'] == 1) tabYourInfo();
        if ($config['tab_online'] == 1) tabOnlineUser();

        if ($config['iconResources'] == 1) iconResources();
        if ($config['iconNewDoc'] == 1) iconNewDoc();
        if ($config['iconSearch'] == 1) iconSearch();

        if ($config['iconElements'] == 1) iconElements();
        if ($config['iconFileManager'] == 1) iconFileManager();

        if ($config['iconSettings'] == 1) iconSettings();
        if ($config['iconEventLog'] == 1) iconEventLog();
        if ($config['iconSysInfo'] == 1) iconSysInfo();
        if ($config['iconHelp'] == 1) iconHelp();

        // Tree Menu Toolbar
        $_style['add_doc_tree'] = '<img src="' . manager_style_image('icons/page_add.png') . '" />';
        $_style['add_weblink_tree'] = '<img src="' . manager_style_image('icons/link_add.png') . '" />';
        $_style['collapse_tree'] = '<img src="' . manager_style_image('icons/arrow_up.png') . '" />';
        $_style['empty_recycle_bin'] = '<img src="' . manager_style_image('icons/trash_full.png') . '" />';
        $_style['empty_recycle_bin_empty'] = '<img src="' . manager_style_image('icons/trash.png') . '" />';
        $_style['expand_tree'] = '<img src="' . manager_style_image('icons/arrow_down.png') . '" />';
        $_style['hide_tree'] = '<img src="' . manager_style_image('icons/application_side_contract.png') . '" />';
        $_style['refresh_tree'] = '<img src="' . manager_style_image('icons/refresh.png') . '" />';
        $_style['show_tree'] = manager_style_image('icons/application_side_expand.png');
        $_style['sort_tree'] = '<img src="' . manager_style_image('icons/sort.png') . '" />';
        $_style['auto_collapse_tree'] = '<img src="' . manager_style_image('icons/tree_focus.svg') . '" />';
        $_style['pin_tree'] = '<img src="' . manager_style_image('icons/pin.svg') . '" />';

        // Tree Icons
        $_style['tree_blanknode'] = manager_style_image('tree/empty.png');
        $_style['tree_deletedpage'] = manager_style_image('tree/deletedpage.png');
        $_style['tree_folder'] = manager_style_image('tree/folder.png');
        $_style['tree_deletedfolder'] = manager_style_image('tree/deletedfolder.png');
        $_style['tree_folderopen'] = manager_style_image('tree/folderopen.png');
        $_style['tree_folder_secure'] = manager_style_image('tree/application_double_key.png');
        $_style['tree_folderopen_secure'] = manager_style_image('tree/application_double_key.png');
        $_style['tree_globe'] = manager_style_image('tree/globe.png');
        $_style['tree_linkgo'] = manager_style_image('tree/link_go.png');
        $_style['tree_minusnode'] = manager_style_image('tree/minusnode.png');
        $_style['tree_page'] = manager_style_image('tree/page.png');
        $_style['tree_page_home'] = manager_style_image('tree/application_home.png');
        $_style['tree_page_404'] = manager_style_image('tree/application_404.png');
        $_style['tree_page_hourglass'] = manager_style_image('tree/application_hourglass.png');
        $_style['tree_page_info'] = manager_style_image('tree/application_info.png');
        $_style['tree_page_blank'] = manager_style_image('tree/application.png');
        $_style['tree_page_css'] = manager_style_image('tree/application_css.png');
        $_style['tree_page_html'] = manager_style_image('tree/page.png');
        $_style['tree_page_xml'] = manager_style_image('tree/application_xml.png');
        $_style['tree_page_js'] = manager_style_image('tree/application_js.png');
        $_style['tree_page_rss'] = manager_style_image('tree/application_rss.png');
        $_style['tree_page_pdf'] = manager_style_image('tree/application_pdf.png');
        $_style['tree_page_word'] = manager_style_image('tree/application_word.png');
        $_style['tree_page_excel'] = manager_style_image('tree/application_excel.png');
        $_style['tree_page_jpg'] = manager_style_image('tree/picture.png');
        $_style['tree_page_png'] = manager_style_image('tree/picture.png');
        $_style['tree_page_gif'] = manager_style_image('tree/picture.png');
        $_style['tree_plusnode'] = manager_style_image('tree/plusnode.png');
        $_style['tree_showtree'] = '<img src="' . manager_style_image('tree/sitemap.png') . '" align="absmiddle" />';
        $_style['tree_weblink'] = manager_style_image('tree/link_go.png');
        $_style['tree_draft'] = manager_style_image('tree/pencil.png');
        $_style['tree_draft_failed'] = manager_style_image('icons/error.png');

        $_style['tree_page_secure'] = manager_style_image('tree/application_key.png');
        $_style['tree_page_blank_secure'] = manager_style_image('tree/application_html_secure.png');
        $_style['tree_page_css_secure'] = manager_style_image('tree/application_css_secure.png');
        $_style['tree_page_html_secure'] = manager_style_image('tree/application_html_secure.png');
        $_style['tree_page_xml_secure'] = manager_style_image('tree/application_xml_secure.png');
        $_style['tree_page_js_secure'] = manager_style_image('tree/application_js_secure.png');
        $_style['tree_page_rss_secure'] = manager_style_image('tree/application_rss_secure.png');
        $_style['tree_page_pdf_secure'] = manager_style_image('tree/application_pdf_secure.png');
        $_style['tree_page_word_secure'] = manager_style_image('tree/application_word_secure.png');
        $_style['tree_page_excel_secure'] = manager_style_image('tree/application_excel_secure.png');

        // Icons
        $_style['icons_add'] = manager_style_image('icons/add.png');
        $_style['icons_cal'] = manager_style_image('icons/cal.gif');
        $_style['icons_cal_nodate'] = manager_style_image('icons/cal_nodate.gif');
        $_style['icons_cancel'] = manager_style_image('icons/stop.png');
        $_style['icons_close'] = manager_style_image('icons/stop.png');
        $_style['icons_delete'] = manager_style_image('icons/delete.png');
        $_style['icons_delete_document'] = manager_style_image('icons/delete.png');
        $_style['icons_delete_complete'] = manager_style_image('icons/trash_full.png');
        $_style['icons_resource_overview'] = manager_style_image('icons/page_white_magnify.png');
        $_style['icons_resource_duplicate'] = manager_style_image('icons/page_white_copy.png');
        $_style['icons_edit_document'] = manager_style_image('icons/write.png');
        $_style['icons_email'] = manager_style_image('icons/email.png');
        $_style['icons_folder'] = manager_style_image('icons/folder.png');
        $_style['icons_home'] = manager_style_image('icons/home.gif');
        $_style['icons_information'] = manager_style_image('icons/information.png');
        $_style['icons_loading_doc_tree'] = manager_style_image('icons/information.png');
        $_style['icons_modules'] = manager_style_image('icons/32x/modules.gif');
        $_style['icons_move_document'] = manager_style_image('icons/page_white_go.png');
        $_style['icons_new_document'] = manager_style_image('icons/page_white_add.png');
        $_style['icons_new_weblink'] = manager_style_image('icons/world_link.png');
        $_style['icons_preview_resource'] = manager_style_image('icons/page_white_magnify.png');
        $_style['icons_publish_document'] = manager_style_image('icons/clock_play.png');
        $_style['icons_refresh'] = manager_style_image('icons/refresh.png');
        $_style['icons_save'] = manager_style_image('icons/save.png');
        $_style['icons_set_parent'] = manager_style_image('icons/stick.gif');
        $_style['icons_table'] = manager_style_image('icons/table.gif');
        $_style['icons_undelete_resource'] = manager_style_image('icons/b092.gif');
        $_style['icons_unpublish_resource'] = manager_style_image('icons/clock_stop.png');
        $_style['icons_user'] = manager_style_image('icons/vcard.png');
        $_style['icons_view_document'] = manager_style_image('icons/context_view.gif');
        $_style['icons_weblink'] = manager_style_image('icons/world_link.png');
        $_style['icons_working'] = manager_style_image('icons/exclamation.png');
        $_style['sort'] = manager_style_image('icons/sort.png');
        $_style['icons_date'] = manager_style_image('icons/date.gif');

        // Indicators
        $_style['icons_tooltip'] = manager_style_image('icons/b02.gif');
        $_style['icons_tooltip_over'] = manager_style_image('icons/b02_trans.gif');

        // Large Icons
        $_style['icons_backup_large'] = manager_style_image('icons/32x/backup.png');
        $_style['icons_modules_large'] = manager_style_image('icons/32x/modules.gif');
        $_style['icons_resources_large'] = manager_style_image('icons/32x/resources.png');
        $_style['icons_elements_large'] = manager_style_image('icons/32x/elements.png');
        $_style['icons_security_large'] = manager_style_image('icons/32x/users.png');
        $_style['icons_webusers_large'] = manager_style_image('icons/32x/users.png');
        $_style['icons_sysinfo_large'] = manager_style_image('icons/32x/info.png');
        $_style['icons_search_large'] = manager_style_image('icons/32x/search.png');
        $_style['icons_log_large'] = manager_style_image('icons/32x/log.png');
        $_style['icons_files_large'] = manager_style_image('icons/32x/files.png');
        $_style['icons_help_large'] = manager_style_image('icons/32x/help.png');

        // Miscellaneous
        $_style['ajax_loader'] = '<p>' . lang('loading_page') . '</p><p><span class="evo-loading-spinner" aria-hidden="true"></span></p>';
        $_style['tx'] = manager_style_image('misc/_tx_.gif');
    }
}
