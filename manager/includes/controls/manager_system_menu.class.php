<?php

/**
 * ヘッダーの「システム」とユーザーのメニュー（manager/frames/menu.php）。コマンドパレットの候補にも使う。
 * 並べるものと、その順・権限は groups()・userItems() の表 1 か所で決める
 */
class ManagerSystemMenu
{
    /**
     * 今の利用者が使えるものだけの、項目のまとまり（あいだに区切り線を出す）。項目の無いまとまりは返さない
     *
     * @return array[] ['label' => エスケープ前の、読み上げ用の名前（空なら名前なし）, 'items' => [キー => ['label' => エスケープ前の名前, 'href' => URL, 'action' => 画面の番号, 'attributes' => 属性の名前 => 値]]]
     */
    public static function groups(): array
    {
        $useGroups = config('use_udperms') == 1;

        $groups = [
            ['label' => '', 'items' => [
                'refresh_site' => self::item(lang('clear_cache'), 26, evo()->hasPermission('empty_cache'), ['data-evo-post' => '']),
            ]],
            ['label' => lang('users'), 'items' => [
                'user_manage' => self::item(lang('manager_users'), 75, manager()->can('user.edit')),
                'web_user_manage' => self::item(lang('web_users'), 99, manager()->can('webuser.edit')),
                'role_manage' => self::item(lang('roles'), 86, manager()->can('role.edit')),
                'manager_permissions' => self::item(lang('user_groups'), 40,
                    $useGroups && evo()->hasPermission('access_permissions')),
                'web_permissions' => self::item(lang('web_user_groups'), 91,
                    $useGroups && evo()->hasPermission('web_access_permissions')),
            ]],
            ['label' => lang('tools'), 'items' => [
                'bk_manager' => self::item(lang('backup_restore'), 93, evo()->hasPermission('bk_manager')),
                'export_site' => self::item(lang('export_static_html'), 83, evo()->hasPermission('export_static')),
                'remove_locks' => self::item(lang('remove_locks'), 67, evo()->hasPermission('remove_locks'), [
                    'data-evo-post' => '',
                    // 言語ファイルの \n を改行に戻す。属性の値は HTML として出る（csrf.js）
                    'data-evo-confirm' => nl2br(hsc(stripcslashes(lang('confirm_remove_locks')))),
                    'data-evo-confirm-title' => lang('remove_locks'),
                ]),
                'edit_settings' => self::item(lang('system_settings'), 17, evo()->hasPermission('settings')),
                'update_diagnosis' => self::item(lang('update_diagnosis'), 311, evo()->hasPermission('settings')),
            ]],
            ['label' => lang('reports'), 'items' => [
                'eventlog_viewer' => self::item(lang('system_log'), 114, evo()->hasPermission('view_eventlog')),
                'view_logging' => self::item(lang('manager_actions'), 13, evo()->hasPermission('logs')),
                'view_login_history' => self::item(lang('login_history'), 136, evo()->hasPermission('logs')),
                'view_sysinfo' => self::item(lang('system_info'), 53, evo()->hasPermission('logs')),
            ]],
        ];

        $usable = [];
        foreach ($groups as $group) {
            $group['items'] = array_filter($group['items']);
            if ($group['items']) {
                $usable[] = $group;
            }
        }
        return $usable;
    }

    /**
     * ヘッダーのユーザーのメニューのうち、画面を開くもの（ログアウトを除く）。形は groups() の items と同じ
     *
     * @return array[]
     */
    public static function userItems(): array
    {
        $canChange = evo()->hasPermission('change_password');
        return array_filter([
            'profile' => self::item(lang('profile'), 74, $canChange),
            'change_password' => self::item(lang('change_password'), 28, $canChange),
            'help' => self::item(lang('help'), 9, evo()->hasPermission('help')),
        ]);
    }

    /**
     * @return array|null 使えない項目は null
     */
    private static function item(string $label, int $action, $allowed, array $attributes = []): ?array
    {
        if (!$allowed) {
            return null;
        }
        return ['label' => $label, 'action' => $action, 'href' => "index.php?a={$action}", 'attributes' => $attributes];
    }
}
