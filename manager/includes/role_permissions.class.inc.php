<?php

/**
 * ロールの権限（user_roles の列）の一覧の正。ロールの編集画面と保存の処理が、同じ一覧を読む。
 * 権限を足すときは、ここと setup/create_tables.sql の列をそろえる（tests/Unit/RolePermissionsTest.php が突き合わせる）。
 * 権限どうしの依存は ManagerAPI の PERMISSION_DEPENDENCIES
 */
final class EvoRolePermissions
{
    /** 文字の欄の文字数の上限（user_roles の列の長さ） */
    public const TEXT_LENGTHS = ['name' => 50, 'description' => 255];

    /** 編集画面に並べる群。1 段ずつの配列で、値は GROUPS のキー */
    public const LAYOUT = [
        ['general', 'content'],
        ['template', 'snippet', 'chunk', 'plugin'],
        ['module'],
        ['user', 'web_user', 'document_group', 'role'],
        ['event_log', 'config'],
    ];

    /**
     * 群 => title（見出しの言語キー）・permissions（権限 => 定義。画面に出す順）。
     * 定義は label（表示名の言語キー）、fixed（いつもオンで、画面で外せない）、
     * default_on（新規のロールで最初からオン）、desc（説明の言語キー）
     */
    public const GROUPS = [
        'general' => [
            'title' => 'page_data_general',
            'permissions' => [
                'frames' => ['label' => 'role_frames', 'fixed' => true],
                'home' => ['label' => 'role_home', 'fixed' => true],
                'logout' => ['label' => 'role_logout', 'fixed' => true],
                'help' => ['label' => 'role_help'],
                'action_ok' => ['label' => 'role_actionok', 'fixed' => true],
                'error_dialog' => ['label' => 'role_errors', 'fixed' => true],
                'about' => ['label' => 'role_about', 'fixed' => true],
                'credits' => ['label' => 'role_credits', 'fixed' => true],
                'change_password' => ['label' => 'role_change_password'],
                'save_password' => ['label' => 'role_save_password'],
                'issue_api_token' => ['label' => 'role_issue_api_token', 'desc' => 'role_issue_api_token_desc'],
            ],
        ],
        'content' => [
            'title' => 'role_content_management',
            'permissions' => [
                'view_document' => ['label' => 'role_view_docdata', 'fixed' => true],
                'new_document' => ['label' => 'role_create_doc'],
                'edit_document' => ['label' => 'role_edit_doc'],
                'save_document' => ['label' => 'role_save_doc'],
                'publish_document' => ['label' => 'role_publish_doc'],
                'move_document' => ['label' => 'role_move_doc'],
                'delete_document' => ['label' => 'role_delete_doc'],
                'empty_trash' => ['label' => 'role_empty_trash'],
                'empty_cache' => ['label' => 'role_cache_refresh'],
                'view_unpublished' => ['label' => 'role_view_unpublished'],
                'view_schedule' => ['label' => 'publishing_schedule'],
            ],
        ],
        'template' => [
            'title' => 'role_template_management',
            'permissions' => [
                'new_template' => ['label' => 'role_create_template'],
                'edit_template' => ['label' => 'role_edit_template'],
                'save_template' => ['label' => 'role_save_template'],
                'delete_template' => ['label' => 'role_delete_template'],
            ],
        ],
        'snippet' => [
            'title' => 'role_snippet_management',
            'permissions' => [
                'new_snippet' => ['label' => 'role_create_snippet'],
                'edit_snippet' => ['label' => 'role_edit_snippet'],
                'save_snippet' => ['label' => 'role_save_snippet'],
                'delete_snippet' => ['label' => 'role_delete_snippet'],
            ],
        ],
        'chunk' => [
            'title' => 'role_chunk_management',
            'permissions' => [
                'new_chunk' => ['label' => 'role_create_chunk'],
                'edit_chunk' => ['label' => 'role_edit_chunk'],
                'save_chunk' => ['label' => 'role_save_chunk'],
                'delete_chunk' => ['label' => 'role_delete_chunk'],
            ],
        ],
        'plugin' => [
            'title' => 'role_plugin_management',
            'permissions' => [
                'new_plugin' => ['label' => 'role_create_plugin'],
                'edit_plugin' => ['label' => 'role_edit_plugin'],
                'save_plugin' => ['label' => 'role_save_plugin'],
                'delete_plugin' => ['label' => 'role_delete_plugin'],
            ],
        ],
        'module' => [
            'title' => 'role_module_management',
            'permissions' => [
                'new_module' => ['label' => 'role_new_module'],
                'edit_module' => ['label' => 'role_edit_module'],
                'save_module' => ['label' => 'role_save_module'],
                'delete_module' => ['label' => 'role_delete_module'],
                'exec_module' => ['label' => 'role_run_module'],
            ],
        ],
        'user' => [
            'title' => 'role_user_management',
            'permissions' => [
                'new_user' => ['label' => 'role_new_user'],
                'edit_user' => ['label' => 'role_edit_user'],
                'save_user' => ['label' => 'role_save_user'],
                'delete_user' => ['label' => 'role_delete_user'],
            ],
        ],
        'web_user' => [
            'title' => 'role_web_user_management',
            'permissions' => [
                'new_web_user' => ['label' => 'role_new_web_user'],
                'edit_web_user' => ['label' => 'role_edit_web_user'],
                'save_web_user' => ['label' => 'role_save_web_user'],
                'delete_web_user' => ['label' => 'role_delete_web_user'],
            ],
        ],
        'document_group' => [
            'title' => 'role_udperms',
            'permissions' => [
                'access_permissions' => ['label' => 'role_access_persmissions'],
                'web_access_permissions' => ['label' => 'role_web_access_persmissions'],
            ],
        ],
        'role' => [
            'title' => 'role_role_management',
            'permissions' => [
                'new_role' => ['label' => 'role_new_role'],
                'edit_role' => ['label' => 'role_edit_role'],
                'save_role' => ['label' => 'role_save_role'],
                'delete_role' => ['label' => 'role_delete_role'],
            ],
        ],
        'event_log' => [
            'title' => 'role_eventlog_management',
            'permissions' => [
                'view_eventlog' => ['label' => 'role_view_eventlog'],
                'delete_eventlog' => ['label' => 'role_delete_eventlog'],
            ],
        ],
        'config' => [
            'title' => 'role_config_management',
            'permissions' => [
                'logs' => ['label' => 'role_view_logs'],
                'settings' => ['label' => 'role_edit_settings'],
                'file_manager' => ['label' => 'role_file_manager'],
                'file_upload' => ['label' => 'role_file_upload', 'default_on' => true, 'desc' => 'role_file_upload_desc'],
                'file_edit' => ['label' => 'role_file_edit', 'default_on' => true, 'desc' => 'role_file_edit_desc'],
                'bk_manager' => ['label' => 'role_bk_manager'],
                'export_static' => ['label' => 'role_export_static'],
                'remove_locks' => ['label' => 'role_remove_locks'],
            ],
        ],
    ];

    /** 列だけが残っていて、本体が使わない権限。画面に出さず、保存すると 0 になる */
    public const UNUSED = ['edit_parser', 'save_parser'];

    /**
     * 保存する権限の列名
     *
     * @return string[]
     */
    public static function names(): array
    {
        $names = self::UNUSED;
        foreach (self::GROUPS as $group) {
            $names = array_merge($names, array_keys($group['permissions']));
        }
        return $names;
    }
}
