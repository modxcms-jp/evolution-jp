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

        $icon_path = manager_style_image_path('icons');
        $tree_path = manager_style_image_path('tree');
        $misc_path = manager_style_image_path('misc');

        // Tree Menu Toolbar
        $_style['add_doc_tree'] = '<img src="' . $icon_path . 'page_add.png" />';
        $_style['add_weblink_tree'] = '<img src="' . $icon_path . 'link_add.png" />';
        $_style['collapse_tree'] = '<img src="' . $icon_path . 'arrow_up.png" />';
        $_style['empty_recycle_bin'] = '<img src="' . $icon_path . 'trash_full.png" />';
        $_style['empty_recycle_bin_empty'] = '<img src="' . $icon_path . 'trash.png" />';
        $_style['expand_tree'] = '<img src="' . $icon_path . 'arrow_down.png" />';
        $_style['hide_tree'] = '<img src="' . $icon_path . 'application_side_contract.png" />';
        $_style['refresh_tree'] = '<img src="' . $icon_path . 'refresh.png" />';
        $_style['show_tree'] = $icon_path . 'application_side_expand.png';
        $_style['sort_tree'] = '<img src="' . $icon_path . 'sort.png" />';
        $_style['auto_collapse_tree'] = '<img src="' . $icon_path . 'tree_focus.svg" />';
        $_style['pin_tree'] = '<img src="' . $icon_path . 'pin.svg" />';

        // Tree Icons
        $_style['tree_blanknode'] = $tree_path . 'empty.png';
        $_style['tree_deletedpage'] = $tree_path . 'deletedpage.png';
        $_style['tree_folder'] = $tree_path . 'folder.png';
        $_style['tree_deletedfolder'] = $tree_path . 'deletedfolder.png';
        $_style['tree_folderopen'] = $tree_path . 'folderopen.png';
        $_style['tree_folder_secure'] = $tree_path . 'application_double_key.png';
        $_style['tree_folderopen_secure'] = $tree_path . 'application_double_key.png';
        $_style['tree_globe'] = $tree_path . 'globe.png';
        $_style['tree_linkgo'] = $tree_path . 'link_go.png';
        $_style['tree_minusnode'] = $tree_path . 'minusnode.png';
        $_style['tree_page'] = $tree_path . 'page.png';
        $_style['tree_page_home'] = $tree_path . 'application_home.png';
        $_style['tree_page_404'] = $tree_path . 'application_404.png';
        $_style['tree_page_hourglass'] = $tree_path . 'application_hourglass.png';
        $_style['tree_page_info'] = $tree_path . 'application_info.png';
        $_style['tree_page_blank'] = $tree_path . 'application.png';
        $_style['tree_page_css'] = $tree_path . 'application_css.png';
        $_style['tree_page_html'] = $tree_path . 'page.png';
        $_style['tree_page_xml'] = $tree_path . 'application_xml.png';
        $_style['tree_page_js'] = $tree_path . 'application_js.png';
        $_style['tree_page_rss'] = $tree_path . 'application_rss.png';
        $_style['tree_page_pdf'] = $tree_path . 'application_pdf.png';
        $_style['tree_page_word'] = $tree_path . 'application_word.png';
        $_style['tree_page_excel'] = $tree_path . 'application_excel.png';
        $_style['tree_page_jpg'] = $tree_path . 'picture.png';
        $_style['tree_page_png'] = $tree_path . 'picture.png';
        $_style['tree_page_gif'] = $tree_path . 'picture.png';
        $_style['tree_plusnode'] = $tree_path . 'plusnode.png';
        $_style['tree_showtree'] = '<img src="' . $tree_path . 'sitemap.png" align="absmiddle" />';
        $_style['tree_weblink'] = $tree_path . 'link_go.png';
        $_style['tree_draft'] = $tree_path . 'pencil.png';
        $_style['tree_draft_failed'] = $icon_path . 'error.png';

        $_style['tree_page_secure'] = $tree_path . 'application_key.png';
        $_style['tree_page_blank_secure'] = $tree_path . 'application_html_secure.png';
        $_style['tree_page_css_secure'] = $tree_path . 'application_css_secure.png';
        $_style['tree_page_html_secure'] = $tree_path . 'application_html_secure.png';
        $_style['tree_page_xml_secure'] = $tree_path . 'application_xml_secure.png';
        $_style['tree_page_js_secure'] = $tree_path . 'application_js_secure.png';
        $_style['tree_page_rss_secure'] = $tree_path . 'application_rss_secure.png';
        $_style['tree_page_pdf_secure'] = $tree_path . 'application_pdf_secure.png';
        $_style['tree_page_word_secure'] = $tree_path . 'application_word_secure.png';
        $_style['tree_page_excel_secure'] = $tree_path . 'application_excel_secure.png';

        // Icons
        $_style['icons_add'] = $icon_path . 'add.png';
        $_style['icons_cal'] = $icon_path . 'cal.gif';
        $_style['icons_cal_nodate'] = $icon_path . 'cal_nodate.gif';
        $_style['icons_cancel'] = $icon_path . 'stop.png';
        $_style['icons_close'] = $icon_path . 'stop.png';
        $_style['icons_delete'] = $icon_path . 'delete.png';
        $_style['icons_delete_document'] = $icon_path . 'delete.png';
        $_style['icons_delete_complete'] = $icon_path . 'trash_full.png';
        $_style['icons_resource_overview'] = $icon_path . 'page_white_magnify.png';
        $_style['icons_resource_duplicate'] = $icon_path . 'page_white_copy.png';
        $_style['icons_edit_document'] = $icon_path . 'write.png';
        $_style['icons_email'] = $icon_path . 'email.png';
        $_style['icons_folder'] = $icon_path . 'folder.png';
        $_style['icons_home'] = $icon_path . 'home.gif';
        $_style['icons_information'] = $icon_path . 'information.png';
        $_style['icons_loading_doc_tree'] = $icon_path . 'information.png';
        $_style['icons_modules'] = $icon_path . '32x/modules.gif';
        $_style['icons_move_document'] = $icon_path . 'page_white_go.png';
        $_style['icons_new_document'] = $icon_path . 'page_white_add.png';
        $_style['icons_new_weblink'] = $icon_path . 'world_link.png';
        $_style['icons_preview_resource'] = $icon_path . 'page_white_magnify.png';
        $_style['icons_publish_document'] = $icon_path . 'clock_play.png';
        $_style['icons_refresh'] = $icon_path . 'refresh.png';
        $_style['icons_save'] = $icon_path . 'save.png';
        $_style['icons_set_parent'] = $icon_path . 'stick.gif';
        $_style['icons_table'] = $icon_path . 'table.gif';
        $_style['icons_undelete_resource'] = $icon_path . 'b092.gif';
        $_style['icons_unpublish_resource'] = $icon_path . 'clock_stop.png';
        $_style['icons_user'] = $icon_path . 'vcard.png';
        $_style['icons_view_document'] = $icon_path . 'context_view.gif';
        $_style['icons_weblink'] = $icon_path . 'world_link.png';
        $_style['icons_working'] = $icon_path . 'exclamation.png';
        $_style['sort'] = $icon_path . 'sort.png';
        $_style['icons_date'] = $icon_path . 'date.gif';

        // Indicators
        $_style['icons_tooltip'] = $icon_path . 'b02.gif';
        $_style['icons_tooltip_over'] = $icon_path . 'b02_trans.gif';

        // Large Icons
        $_style['icons_backup_large'] = $icon_path . '32x/backup.png';
        $_style['icons_modules_large'] = $icon_path . '32x/modules.gif';
        $_style['icons_resources_large'] = $icon_path . '32x/resources.png';
        $_style['icons_elements_large'] = $icon_path . '32x/elements.png';
        // 種類ごとの一覧のアイコン（EvoElementTypes の list.icon）。自前の images/ を持つテーマにファイルが無ければ、共通の画像を使う
        foreach (EvoElementTypes::listTypes() as $type) {
            $name = EvoElementTypes::get($type)['list']['icon'];
            $file = "{$icon_path}32x/{$name}.png";
            $_style["icons_{$name}_large"] = is_file(MODX_MANAGER_PATH . $file)
                ? $file
                : "media/style/common/images/icons/32x/{$name}.png";
        }
        $_style['icons_security_large'] = $icon_path . '32x/users.png';
        $_style['icons_webusers_large'] = $icon_path . '32x/users.png';
        $_style['icons_sysinfo_large'] = $icon_path . '32x/info.png';
        $_style['icons_search_large'] = $icon_path . '32x/search.png';
        $_style['icons_log_large'] = $icon_path . '32x/log.png';
        $_style['icons_files_large'] = $icon_path . '32x/files.png';
        $_style['icons_help_large'] = $icon_path . '32x/help.png';

        // Miscellaneous
        $_style['ajax_loader'] = '<p>' . lang('loading_page') . '</p><p><span class="evo-loading-spinner" aria-hidden="true"></span></p>';
        $_style['tx'] = $misc_path . '_tx_.gif';
    }
}
