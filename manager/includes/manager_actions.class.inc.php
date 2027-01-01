<?php

/**
 * 管理画面の画面・処理の番号（URL の a）ごとの定義。manager/index.php の振り分けと、操作ログの名前の正本。
 *
 * 権限（ManagerAPI::ROUTE_OPERATIONS）・CSRF の確かめ（csrfProtectedActions()）・保存後の戻り先（EvoFormFlow）は、ここには書かない。
 */
final class EvoManagerActions
{
    /**
     * - file: 読むファイル（manager/ から）。無い番号は、index.php の switch が扱う
     * - layout: ヘッダーとフッターを付ける（シェルの断片の応答では付けない）
     * - remember: 直前の画面として覚える（エラーの画面などの「戻る」の行き先）
     * - log: false なら、index.php で操作ログに書かない（書かない理由は行末）
     * - name: 操作ログとエラーの画面に出す名前。無い番号は「Idle (unknown)」になる
     */
    private const ACTIONS = [
        1 => ['log' => false, 'name' => 'Loading the menu or tree'],
        2 => ['file' => 'actions/main/welcome.static.php', 'layout' => true, 'remember' => true, 'log' => false, 'name' => 'Viewing home page/ online users'],
        3 => ['file' => 'actions/document/document_data.static.php', 'layout' => true, 'remember' => true, 'name' => 'Viewing data for resource'],
        4 => ['file' => 'actions/document/mutate_content.dynamic.php', 'layout' => true, 'remember' => true, 'name' => 'Creating a resource'],
        5 => ['file' => 'processors/document/save_resource.processor.php', 'name' => 'Saving resource'],
        6 => ['file' => 'processors/document/delete_content.processor.php', 'name' => 'Deleting resource'],
        7 => ['file' => 'actions/wait.static.php', 'layout' => true, 'log' => false, 'name' => 'Waiting while MODx cleans up'],
        8 => ['file' => 'processors/logout.processor.php', 'name' => 'Logged out'],
        9 => ['file' => 'actions/tool/help.static.php', 'layout' => true, 'remember' => true, 'name' => 'Viewing help'],
        11 => ['file' => 'actions/permission/mutate_user.dynamic.php', 'layout' => true, 'remember' => true, 'name' => 'Creating a user'],
        12 => ['file' => 'actions/permission/mutate_user.dynamic.php', 'layout' => true, 'remember' => true, 'name' => 'Editing user'],
        13 => ['file' => 'actions/report/logging.static.php', 'layout' => true, 'remember' => true, 'name' => 'Viewing logging'],
        16 => ['file' => 'actions/element/mutate_templates.dynamic.php', 'layout' => true, 'remember' => true, 'name' => 'Editing template'],
        17 => ['file' => 'actions/tool/mutate_settings.dynamic.php', 'layout' => true, 'remember' => true, 'name' => 'Editing settings'],
        19 => ['file' => 'actions/element/mutate_templates.dynamic.php', 'layout' => true, 'remember' => true, 'name' => 'Creating a new template'],
        20 => ['file' => 'processors/template/save_template.processor.php', 'name' => 'Saving template'],
        21 => ['file' => 'processors/template/delete_template.processor.php', 'name' => 'Deleting template'],
        22 => ['file' => 'actions/element/mutate_snippet.dynamic.php', 'layout' => true, 'remember' => true, 'name' => 'Editing Snippet'],
        23 => ['file' => 'actions/element/mutate_snippet.dynamic.php', 'layout' => true, 'remember' => true, 'name' => 'Creating a new Snippet'],
        24 => ['file' => 'processors/snippet/save_snippet.processor.php', 'name' => 'Saving Snippet'],
        25 => ['file' => 'processors/element/delete_element.processor.php', 'name' => 'Deleting Snippet'],
        26 => ['file' => 'actions/main/refresh_site.dynamic.php', 'layout' => true, 'remember' => true, 'name' => 'Refreshing site'],
        27 => ['file' => 'actions/document/mutate_content.dynamic.php', 'layout' => true, 'remember' => true, 'name' => 'Editing resource'],
        28 => ['file' => 'actions/permission/mutate_password.dynamic.php', 'layout' => true, 'remember' => true, 'name' => 'Changing password'],
        30 => ['file' => 'processors/save_settings.processor.php', 'name' => 'Saving settings'],
        31 => ['file' => 'actions/element/file_manager.static.php', 'layout' => true, 'remember' => true, 'name' => 'Using file manager'],
        32 => ['file' => 'processors/permission/save_user.processor.php', 'name' => 'Saving user'],
        33 => ['file' => 'processors/permission/delete_user.processor.php', 'name' => 'Deleting user'],
        34 => ['file' => 'processors/permission/save_password.processor.php', 'name' => 'Saving new password'],
        35 => ['file' => 'actions/permission/mutate_role.dynamic.php', 'layout' => true, 'remember' => true, 'name' => 'Editing role'],
        36 => ['file' => 'processors/permission/save_role.processor.php', 'name' => 'Saving role'],
        37 => ['file' => 'processors/permission/delete_role.processor.php', 'name' => 'Deleting role'],
        38 => ['file' => 'actions/permission/mutate_role.dynamic.php', 'layout' => true, 'remember' => true, 'name' => 'Creating new role'],
        40 => ['file' => 'actions/permission/access_permissions.dynamic.php', 'layout' => true, 'remember' => true, 'name' => 'Editing Access Permissions'],
        41 => ['file' => 'processors/permission/access_groups.processor.php', 'name' => 'Editing Access Permissions'],
        51 => ['file' => 'actions/document/move_document.dynamic.php', 'layout' => true, 'remember' => true, 'name' => 'Moving resource'],
        52 => ['file' => 'processors/document/move_document.processor.php', 'name' => 'Moved resource'],
        53 => ['file' => 'actions/report/sysinfo.static.php', 'layout' => true, 'remember' => true, 'name' => 'Viewing system info'],
        54 => ['file' => 'processors/db/optimize_table.processor.php', 'name' => 'Optimizing a table'],
        61 => ['file' => 'processors/document/publish_content.processor.php', 'name' => 'Publishing a resource'],
        62 => ['file' => 'processors/document/unpublish_content.processor.php', 'name' => 'Un-publishing a resource'],
        63 => ['file' => 'processors/document/undelete_content.processor.php', 'name' => 'Un-deleting a resource'],
        64 => ['file' => 'processors/document/remove_content.processor.php', 'name' => 'Removing deleted content'],
        67 => ['file' => 'processors/remove_locks.processor.php', 'name' => 'Removing locks'],
        70 => ['file' => 'actions/report/site_schedule.static.php', 'layout' => true, 'remember' => true, 'name' => 'Viewing site schedule'],
        71 => ['file' => 'actions/main/search.static.php', 'layout' => true, 'remember' => true, 'name' => 'Searching'],
        72 => ['file' => 'actions/document/mutate_content.dynamic.php', 'layout' => true, 'remember' => true, 'name' => 'Adding a weblink'],
        74 => ['file' => 'actions/permission/mutate_user_pf.dynamic.php', 'layout' => true, 'remember' => true, 'name' => 'Changing personal preferences'],
        75 => ['file' => 'actions/permission/user_management.static.php', 'layout' => true, 'remember' => true, 'name' => 'User/ role management'],
        77 => ['file' => 'actions/element/mutate_htmlsnippet.dynamic.php', 'layout' => true, 'remember' => true, 'name' => 'Creating a new Chunk (HTML Snippet)'],
        78 => ['file' => 'actions/element/mutate_htmlsnippet.dynamic.php', 'layout' => true, 'remember' => true, 'name' => 'Editing Chunk (HTML Snippet)'],
        79 => ['file' => 'processors/chunk/save_htmlsnippet.processor.php', 'name' => 'Saving Chunk (HTML Snippet)'],
        80 => ['file' => 'processors/element/delete_element.processor.php', 'name' => 'Deleting Chunk (HTML Snippet)'],
        83 => ['file' => 'actions/tool/export_site.static.php', 'layout' => true, 'remember' => true, 'name' => 'Exporting a resource to HTML'],
        84 => ['file' => 'actions/element/resource_selector.static.php', 'remember' => true, 'name' => 'Load Element Selector'],
        86 => ['file' => 'actions/permission/role_management.static.php', 'layout' => true, 'remember' => true, 'name' => 'Role management'],
        87 => ['file' => 'actions/permission/mutate_web_user.dynamic.php', 'layout' => true, 'remember' => true, 'name' => 'Create new web user'],
        88 => ['file' => 'actions/permission/mutate_web_user.dynamic.php', 'layout' => true, 'remember' => true, 'name' => 'Editing web user'],
        89 => ['file' => 'processors/permission/save_web_user.processor.php', 'name' => 'Saving web user'],
        90 => ['file' => 'processors/permission/delete_web_user.processor.php', 'name' => 'Deleting web user'],
        91 => ['file' => 'actions/permission/web_access_permissions.dynamic.php', 'layout' => true, 'remember' => true, 'name' => 'Editing Web Access Permissions'],
        92 => ['file' => 'processors/permission/web_access_groups.processor.php', 'name' => 'Editing Access Permissions'],
        93 => ['file' => 'actions/tool/bkmanager.static.php', 'remember' => true, 'name' => 'Backup Manager'],
        94 => ['file' => 'processors/document/duplicate_content.processor.php', 'name' => 'Duplicate resource'],
        96 => ['file' => 'processors/element/duplicate_element.processor.php', 'name' => 'Duplicate Template'],
        97 => ['file' => 'processors/element/duplicate_element.processor.php', 'name' => 'Duplicate Chunk (HTML Snippet)'],
        98 => ['file' => 'processors/element/duplicate_element.processor.php', 'name' => 'Duplicate Snippet'],
        99 => ['file' => 'actions/permission/web_user_management.static.php', 'layout' => true, 'remember' => true, 'name' => 'Manage Web Users'],
        100 => ['file' => 'actions/element/mutate_plugin_priority.dynamic.php', 'layout' => true, 'remember' => true, 'name' => 'Previewing resource'],
        101 => ['file' => 'actions/element/mutate_plugin.dynamic.php', 'layout' => true, 'remember' => true, 'name' => 'Create new plugin'],
        102 => ['file' => 'actions/element/mutate_plugin.dynamic.php', 'layout' => true, 'remember' => true, 'name' => 'Edit plugin'],
        103 => ['file' => 'processors/plugin/save_plugin.processor.php', 'name' => 'Saving plugin'],
        104 => ['file' => 'processors/element/delete_element.processor.php', 'name' => 'Delete plugin'],
        105 => ['file' => 'processors/element/duplicate_element.processor.php', 'name' => 'Duplicate plugin'],
        106 => ['file' => 'actions/element/modules.static.php', 'layout' => true, 'remember' => true, 'name' => 'Viewing Modules'],
        107 => ['file' => 'actions/element/mutate_module.dynamic.php', 'layout' => true, 'remember' => true, 'name' => 'Create new module'],
        108 => ['file' => 'actions/element/mutate_module.dynamic.php', 'layout' => true, 'remember' => true, 'name' => 'Edit module'],
        109 => ['file' => 'processors/module/save_module.processor.php', 'name' => 'Saving module'],
        110 => ['file' => 'processors/element/delete_element.processor.php', 'name' => 'Delete module'],
        111 => ['file' => 'processors/element/duplicate_element.processor.php', 'name' => 'Duplicate module'],
        112 => ['file' => 'processors/module/execute_module.processor.php', 'remember' => true, 'name' => 'Execute module'],
        113 => ['file' => 'actions/element/mutate_module_resources.dynamic.php', 'layout' => true, 'remember' => true, 'name' => 'Manage module dependencies'],
        114 => ['file' => 'actions/report/eventlog.dynamic.php', 'layout' => true, 'remember' => true, 'name' => 'View system log'],
        117 => ['file' => 'actions/element/mutate_template_tv_rank.dynamic.php', 'layout' => true, 'remember' => true, 'name' => 'Editing tv rank'],
        118 => ['name' => 'Call settings ajax include'],
        120 => ['file' => 'actions/document/resources_list.static.php', 'layout' => true, 'remember' => true, 'name' => 'Viewing Resources List'],
        121 => ['file' => 'processors/document/batch_content.processor.php', 'name' => 'Batch operation on resources'],
        127 => ['file' => 'actions/document/revision.dynamic.php', 'layout' => true],
        128 => ['file' => 'processors/document/save_draft_content.processor.php'],
        129 => ['file' => 'processors/document/publish_draft_content.processor.php'],
        130 => ['file' => 'processors/document/delete_draft_content.processor.php'],
        131 => ['file' => 'actions/document/mutate_draft.dynamic.php', 'layout' => true, 'remember' => true],
        132 => ['file' => 'actions/document/mutate_draft.dynamic.php', 'layout' => true],
        133 => ['file' => 'actions/document/publish_draft.dynamic.php', 'layout' => true],
        134 => ['file' => 'processors/document/unpublish_draft_content.processor.php'],
        135 => ['file' => 'actions/document/parent_picker.dynamic.php', 'name' => 'Selecting parent resource'],
        136 => ['file' => 'actions/report/login_history.static.php', 'layout' => true, 'remember' => true, 'name' => 'Viewing login history'],
        138 => ['file' => 'actions/element/element_list.static.php', 'layout' => true, 'remember' => true, 'name' => 'Viewing templates'],
        139 => ['file' => 'actions/element/element_list.static.php', 'layout' => true, 'remember' => true, 'name' => 'Viewing template variables'],
        140 => ['file' => 'actions/element/element_list.static.php', 'layout' => true, 'remember' => true, 'name' => 'Viewing chunks'],
        141 => ['file' => 'actions/element/element_list.static.php', 'layout' => true, 'remember' => true, 'name' => 'Viewing snippets'],
        142 => ['file' => 'actions/element/element_list.static.php', 'layout' => true, 'remember' => true, 'name' => 'Viewing plugins'],
        143 => ['file' => 'actions/element/category_list.static.php', 'layout' => true, 'remember' => true, 'name' => 'Viewing categories'],
        144 => ['file' => 'processors/element/element_operation.processor.php', 'log' => false, 'name' => 'Changing elements from the list'], // 1 件ごとに、element_operation.processor.php が ID と名前つきで書く
        145 => ['file' => 'processors/document/undo_document.processor.php', 'log' => false, 'name' => 'Undoing resource move or deletion'], // 1 件ごとに、undo_document.processor.php が ID と名前つきで書く
        146 => ['file' => 'processors/document/place_document.processor.php', 'log' => false, 'name' => 'Moving resource in the tree'], // 動かしたときだけ、place_document.processor.php が ID と名前つきで書く
        147 => ['file' => 'processors/document/rename_document.processor.php', 'log' => false, 'name' => 'Renaming resource in the tree'], // 変えたときだけ、rename_document.processor.php が ID と名前つきで書く
        148 => ['file' => 'processors/element/rename_element.processor.php', 'log' => false, 'name' => 'Renaming element in the tree'], // 変えたときだけ、rename_element.processor.php が ID と名前つきで書く
        149 => ['file' => 'actions/element/element_trash.static.php', 'layout' => true, 'remember' => true, 'name' => 'Viewing element trash'],
        150 => ['file' => 'processors/element/element_trash.processor.php', 'log' => false, 'name' => 'Restoring elements from the trash'], // 1 件ごとに、element_trash.processor.php が ID と名前つきで書く
        151 => ['file' => 'actions/permission/api_tokens.static.php', 'layout' => true, 'remember' => true, 'name' => 'Viewing API tokens'],
        152 => ['file' => 'processors/permission/api_token.processor.php', 'log' => false, 'name' => 'Issuing or revoking an API token'], // api_token.processor.php がトークンの ID と名前つきで書く
        153 => ['file' => 'processors/element/element_body.processor.php', 'name' => 'Switching the code of a bundled element'],
        154 => ['file' => 'actions/document/document_revisions.static.php', 'name' => 'Viewing resource revisions'],
        155 => ['file' => 'processors/document/document_revision.processor.php', 'log' => false, 'name' => 'Restoring or deleting resource revisions'], // 変えたときだけ、document_revision.processor.php が ID つきで書く
        200 => ['file' => 'actions/report/phpinfo.static.php', 'layout' => true, 'remember' => true, 'name' => 'Viewing phpInfo()'],
        201 => ['file' => 'actions/report/styleguide.static.php', 'layout' => true, 'name' => 'Viewing style guide'],
        202 => ['name' => 'Viewing style guide sample'],
        300 => ['file' => 'actions/element/mutate_tmplvars.dynamic.php', 'layout' => true, 'remember' => true, 'name' => 'Create Template Variable'],
        301 => ['file' => 'actions/element/mutate_tmplvars.dynamic.php', 'layout' => true, 'remember' => true, 'name' => 'Edit Template Variable'],
        302 => ['file' => 'processors/tmplvars/save_tmplvars.processor.php', 'name' => 'Save Template Variable'],
        303 => ['file' => 'processors/tmplvars/delete_tmplvars.processor.php', 'name' => 'Delete Template Variable'],
        304 => ['file' => 'processors/element/duplicate_element.processor.php', 'name' => 'Duplicate Template Variable'],
        305 => ['file' => 'processors/backup/restore.processor.php', 'name' => 'Restore SQL data dump'],
        306 => ['file' => 'processors/backup/download.processor.php', 'name' => 'Download SQL data dump'],
        307 => ['file' => 'processors/backup/snapshot.processor.php', 'name' => 'Create SQL snapshot'],
        308 => ['file' => 'processors/export_site.processor.php', 'name' => 'HTML export job'],
        309 => ['file' => 'processors/document/preview_draft.processor.php', 'name' => 'Preview draft'],
        310 => ['file' => 'processors/check_update.processor.php', 'log' => false, 'name' => 'Check for a new version'], // 新しいバージョンの確認。人の操作ではなく、ダッシュボードが呼ぶ
        311 => ['file' => 'actions/tool/system_update.static.php', 'layout' => true, 'remember' => true, 'name' => 'Viewing the system update'],
        312 => ['file' => 'processors/system_update.processor.php', 'name' => 'Checking for the system update'],
        313 => ['file' => 'processors/system_update.processor.php', 'log' => false, 'name' => 'Updating the site from the manager'], // 差し替えのあとは書けないので、system_update.processor.php が先に書く
        501 => ['file' => 'processors/delete_category.processor.php', 'name' => 'Delete category'],
        502 => ['file' => 'processors/rename_category.processor.php', 'name' => 'Rename category'],
        998 => ['layout' => true, 'remember' => true, 'log' => false, 'name' => 'Custom action with style'],
        999 => ['remember' => true, 'log' => false, 'name' => 'Custom action'],
    ];

    /** 画面・処理は無いが、名前だけを残す番号（過去の操作ログと、画面の番号以外で記録する操作） */
    private const NAMES_ONLY = [
        14 => 'Editing a parser',
        15 => 'Saving a parser',
        18 => 'Viewing Credits :)',
        42 => 'Editing Access Permissions',
        43 => 'Editing Access Permissions',
        44 => 'Editing Access Permissions',
        45 => 'Idle',
        46 => 'Editing Access Permissions',
        47 => 'Editing Access Permissions',
        48 => 'Editing Access Permissions',
        49 => 'Editing Access Permissions',
        50 => 'Editing Access Permissions',
        56 => 'Refresh resource tree',
        57 => 'Refresh menu',
        58 => 'Logged in',
        59 => 'About MODX',
        60 => 'Emptying Recycle Bin',
        68 => 'Viewing site logging',
        69 => 'Viewing online visitors',
        73 => 'Editing a weblink',
        95 => 'Importing resources from HTML',
        119 => 'Editing user profile',
        137 => 'Generating element manifest',
    ];

    /**
     * 番号の定義。無い番号は空の配列
     *
     * @param int|string $action
     */
    public static function definition($action): array
    {
        return self::ACTIONS[(string)$action] ?? [];
    }

    /** @return array<int, string> 番号 => 名前 */
    public static function names(): array
    {
        $names = self::NAMES_ONLY;
        foreach (self::ACTIONS as $number => $definition) {
            if (isset($definition['name'])) {
                $names[$number] = $definition['name'];
            }
        }
        return $names;
    }
}
