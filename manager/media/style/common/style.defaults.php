<?php
require_once MODX_CORE_PATH . 'element_types.class.inc.php';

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

        // ツリーの上のボタンの帯
        foreach (
            [
                'add_doc_tree' => 'document_add',
                'add_weblink_tree' => 'weblink_add',
                'collapse_tree' => 'collapse',
                'expand_tree' => 'expand',
                'auto_collapse_tree' => 'tree_focus',
                'empty_recycle_bin' => 'trash_full',
                'empty_recycle_bin_empty' => 'trash',
                'refresh_tree' => 'refresh',
                'sort_tree' => 'sort',
                'pin_tree' => 'pin',
                'hide_tree' => 'pane_hide',
            ] as $key => $file
        ) {
            $_style[$key] = '<img src="' . manager_style_image_file("icons/{$file}.svg") . '" alt="" />';
        }

        // リソースのアイコン（ResourceIcon。種類ごとの色の面で描き、枠線は付けない）。自前の images/ を持つテーマに無い画像は、共通の画像を使う
        foreach (
            [
                'tree_folder' => 'folder',
                'tree_page' => 'page',
                'tree_page_home' => 'home',
                'tree_page_404' => 'error',
                'tree_page_unavailable' => 'unavailable',
                'tree_page_unauthorized' => 'unauthorized',
                'tree_page_css' => 'css',
                'tree_page_xml' => 'xml',
                'tree_page_js' => 'js',
                'tree_page_rss' => 'rss',
                'tree_page_pdf' => 'pdf',
                'tree_page_word' => 'word',
                'tree_page_excel' => 'excel',
                'tree_page_image' => 'image',
                'tree_weblink' => 'link',
                // 右下に重ねる印
                'tree_badge_private' => 'badge_private',
                'tree_badge_draft' => 'badge_draft',
                'tree_badge_scheduled' => 'badge_scheduled',
            ] as $key => $file
        ) {
            $_style[$key] = manager_style_image_file("tree/{$file}.svg");
        }
        $_style['tree_showtree'] = '<img src="' . manager_style_image_file('tree/sitemap.svg') . '" />';

        // メニュー・ボタンの小さいアイコン（16×16。灰色の線で、消す操作だけ赤）
        foreach (
            [
                'tree_draft_failed' => 'warning',
                'sort' => 'sort',
                'icons_cal_nodate' => 'calendar_clear',
                'icons_delete' => 'delete',
                'icons_delete_complete' => 'delete_complete',
                'icons_edit_document' => 'edit',
                'icons_information' => 'info',
                'icons_lock' => 'lock',
                'icons_move_document' => 'document_move',
                'icons_new_document' => 'document_add',
                'icons_preview_resource' => 'preview',
                'icons_publish_document' => 'publish',
                'icons_refresh' => 'refresh',
                'icons_rename' => 'rename',
                'icons_resource_duplicate' => 'duplicate',
                'icons_run' => 'run',
                'icons_save' => 'download',
                'icons_set_parent' => 'pick',
                'icons_table' => 'list',
                'icons_tooltip' => 'help',
                'icons_undelete_resource' => 'restore',
                'icons_unpublish_resource' => 'unpublish',
                'icons_user' => 'user',
                'icons_weblink' => 'weblink',
            ] as $key => $file
        ) {
            $_style[$key] = manager_style_image_file("icons/{$file}.svg");
        }

        // ダッシュボードの大きいアイコン（32×32。種類ごとの色の面で描き、枠線は付けない）
        foreach (
            [
                'icons_newdoc_large' => 'newdoc',
                'icons_resources_large' => 'resources',
                'icons_search_large' => 'search',
                'icons_modules' => 'modules',
                'icons_modules_large' => 'modules',
                'icons_files_large' => 'files',
                'icons_settings_large' => 'settings',
                'icons_log_large' => 'log',
                'icons_sysinfo_large' => 'info',
                'icons_security_large' => 'users',
                'icons_webusers_large' => 'users',
                'icons_backup_large' => 'backup',
                'icons_help_large' => 'help',
            ] as $key => $file
        ) {
            $_style[$key] = manager_style_image_file("icons/large/{$file}.svg");
        }
        // 種類ごとの一覧のアイコン（EvoElementTypes の list.icon）。大きいほうはダッシュボード、小さいほうは一覧の行
        foreach (EvoElementTypes::listTypes() as $type) {
            $name = EvoElementTypes::get($type)['list']['icon'];
            $_style["icons_{$name}_large"] = manager_style_image_file("icons/large/{$name}.svg");
            $_style["icons_{$name}"] = manager_style_image_file("icons/{$name}.svg");
        }

        // Miscellaneous
        $_style['ajax_loader'] = '<p>' . lang('loading_page') . '</p><p><span class="evo-loading-spinner" aria-hidden="true"></span></p>';
        $_style['tx'] = manager_style_image_path('misc') . '_tx_.gif';
    }
}
