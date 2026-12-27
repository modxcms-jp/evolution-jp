<?php

require_once __DIR__ . '/dashboard.class.php';
require_once __DIR__ . '/dashboard_site_cards.class.php';
require_once __DIR__ . '/manager_system_menu.class.php';
require_once __DIR__ . '/resource_icon.class.php';
require_once __DIR__ . '/../element_list.class.inc.php';
require_once __DIR__ . '/../system_log.viewer.inc.php';

/**
 * ダッシュボードの標準のカード。並べるもの・順・置く場所・権限は register() の表 1 か所で決める。
 * どのカードも、出すものが無ければ空を返す（枠ごと出さない）
 */
final class ManagerDashboardCards
{
    /** 「最近編集したリソース」に出す件数 */
    private const RECENT_LIMIT = 8;

    /** ログイン中とみなす、最後の操作からの秒数 */
    private const ONLINE_SECONDS = 1200;

    /** 「要対応」に数えるエラーの期間（秒） */
    private const ERROR_SECONDS = 86400;

    /**
     * @param string $configWarnings 設定の確認の警告の HTML（無ければ空）
     */
    public static function register(ManagerDashboard $dashboard, string $configWarnings): void
    {
        $more = static function (int $action): array {
            return ['url' => "index.php?a={$action}", 'label' => lang('dashboard_more')];
        };
        $canChange = evo()->hasPermission('change_password');

        $cards = [
            'attention' => [
                'title' => lang('dashboard_attention'), 'column' => 'top', 'hideable' => false,
                'body' => static function () use ($configWarnings): string {
                    return self::errors() . $configWarnings;
                },
            ],
            'welcome' => [
                'title' => lang('dashboard_welcome'), 'column' => 'top', 'closable' => true,
                'body' => [self::class, 'welcome'],
            ],
            'recent' => [
                'title' => lang('activity_title'), 'column' => 'main',
                'allowed' => manager()->can('document.view'),
                'body' => [self::class, 'recent'],
            ],
            'views' => [
                'title' => lang('dashboard_views'), 'column' => 'main',
                'allowed' => EvoPageViews::enabled() && manager()->can('document.view'),
                'body' => [ManagerDashboardSiteCards::class, 'views'],
            ],
            'popular' => [
                'title' => lang('dashboard_popular'), 'column' => 'main',
                'allowed' => EvoPageViews::enabled() && manager()->can('document.view'),
                'body' => [ManagerDashboardSiteCards::class, 'popular'],
            ],
            // 公開していないリソースの URL も出うるので、開けるリソースを絞られている利用者には出さない
            'missing' => [
                'title' => lang('dashboard_missing'), 'column' => 'main',
                'allowed' => EvoPageViews::enabled() && manager()->can('document.view') && manager()->visibleDocumentsCondition() === '1=1',
                'body' => [ManagerDashboardSiteCards::class, 'missing'],
            ],
            'trend' => [
                'title' => lang('dashboard_trend'), 'column' => 'main',
                'allowed' => manager()->can('document.view'),
                'body' => [ManagerDashboardSiteCards::class, 'trend'],
            ],
            'operations' => [
                'title' => lang('dashboard_operations'), 'column' => 'main',
                'allowed' => evo()->hasPermission('logs'), 'link' => $more(13),
                'body' => [ManagerDashboardSiteCards::class, 'operations'],
            ],
            'status' => [
                'title' => lang('dashboard_status'), 'column' => 'side',
                'allowed' => manager()->can('document.view'),
                'body' => [ManagerDashboardSiteCards::class, 'status'],
            ],
            'schedule' => [
                'title' => lang('dashboard_schedule'), 'column' => 'side',
                'allowed' => evo()->hasPermission('view_schedule'), 'link' => $more(70),
                'body' => [ManagerDashboardSiteCards::class, 'schedule'],
            ],
            'folders' => [
                'title' => lang('dashboard_folders'), 'column' => 'side',
                'allowed' => manager()->can('document.view'),
                'body' => [ManagerDashboardSiteCards::class, 'folders'],
            ],
            'online' => [
                'title' => lang('onlineusers_title'), 'column' => 'side',
                'body' => [self::class, 'online'],
            ],
            'account' => [
                'title' => lang('yourinfo_title'), 'column' => 'side',
                'link' => $canChange ? ['url' => 'index.php?a=74', 'label' => lang('profile')] : null,
                'body' => [self::class, 'account'],
            ],
            'system' => [
                'title' => lang('view_sysinfo'), 'column' => 'side',
                'allowed' => evo()->hasPermission('logs'), 'link' => ['url' => 'index.php?a=53', 'label' => lang('dashboard_details')],
                'body' => [ManagerDashboardSiteCards::class, 'system'],
            ],
        ];
        foreach ($cards as $name => $card) {
            $dashboard->add($name, $card);
        }
    }

    /** 直近のエラーの件数 */
    private static function errors(): string
    {
        if (!evo()->hasPermission('view_eventlog')) {
            return '';
        }
        $found = SystemLogViewer::countSince(MODX_BASE_PATH . 'temp/logs/system/', 'error', request_time() - self::ERROR_SECONDS);
        if (!$found['count']) {
            return '';
        }
        return sprintf(
            '<p class="dashboard-alert"><strong>%s</strong> <a href="index.php?a=114&amp;level=%s">%s</a></p>',
            hsc(sprintf(lang($found['more'] ? 'dashboard_errors_or_more' : 'dashboard_errors'), $found['count'])),
            urlencode(SystemLogViewer::minLevelFilter('error')),
            hsc(lang('eventlog'))
        );
    }

    /** 基本の操作と、管理の画面への入口 */
    public static function welcome(): string
    {
        $icon = static function (string $name): string {
            return manager_style_image_file("icons/large/{$name}.svg");
        };
        $can = static function (string $permission): bool {
            return (bool)evo()->hasPermission($permission);
        };
        // [出すか, 名前, URL, 画像, 別のタブで開くか]
        $groups = [
            'dashboard_start' => [
                [manager()->canCreateDocumentUnder(0), lang('add_resource'), 'index.php?a=4', $icon('newdoc')],
                [$can('view_document'), lang('view_child_resources_in_container'), 'index.php?a=120', $icon('resources')],
                [manager()->canOpenRoute(71), lang('search_resource'), 'index.php?a=71', $icon('search')],
                [$can('file_manager'), lang('manage_files'), 'index.php?a=31', $icon('files')],
            ],
            'elements' => array_map(static function (array $entrance): array {
                return [true, $entrance['label'], $entrance['url'], $entrance['icon']];
            }, array_values(EvoElementList::entrances())),
            'dashboard_manage' => [
                [$can('settings'), lang('edit_settings'), 'index.php?a=17', $icon('settings')],
                [manager()->can('user.edit'), lang('user_management_title'), 'index.php?a=75', $icon('users')],
                [manager()->can('webuser.edit'), lang('web_user_management_title'), 'index.php?a=99', $icon('users')],
                [$can('bk_manager'), lang('bk_manager'), 'index.php?a=93', $icon('backup')],
                [$can('view_eventlog'), lang('eventlog'), 'index.php?a=114', $icon('log')],
                [$can('logs'), lang('view_sysinfo'), 'index.php?a=53', $icon('info')],
            ],
            'help' => [
                [$can('help'), lang('dashboard_help_screen'), 'index.php?a=9', $icon('help')],
                [true, lang('dashboard_docs'), 'https://modx.jp/docs/', $icon('help'), true],
            ],
        ];

        $html = '';
        foreach ($groups as $label => $links) {
            $items = '';
            foreach ($links as $link) {
                if (!$link[0]) {
                    continue;
                }
                $items .= sprintf(
                    '<li><a href="%s"%s><img src="%s" alt="">%s</a></li>',
                    hsc($link[2]),
                    empty($link[4]) ? '' : ' target="_blank" rel="noopener"',
                    hsc($link[3]),
                    hsc($link[1])
                );
            }
            if ($items !== '') {
                $html .= '<div><h3>' . hsc(lang($label)) . "</h3><ul>{$items}</ul></div>";
            }
        }
        // アクセス集計は、始められる人にだけ案内する
        $hint = '';
        if (!EvoPageViews::enabled() && $can('settings')) {
            $hint = sprintf('<p class="dashboard-hint">%s <a href="index.php?a=17">%s</a></p>', hsc(lang('dashboard_views_hint')), hsc(lang('edit_settings')));
        }
        return "<div class=\"dashboard-welcome\">{$html}</div>{$hint}";
    }

    /** 最近編集したリソース。ほかの人の編集があるときだけ、全員のものと切り替えられる */
    public static function recent(): string
    {
        $userId = (int)evo()->getLoginUserID();
        $mine = self::recentRows("sc.editedby={$userId}");
        $everyone = self::recentRows('sc.editedon>0');
        $hasOthers = (bool)array_filter($everyone, static function (array $row) use ($userId): bool {
            return (int)$row['editedby'] !== $userId;
        });
        if (!$hasOthers) {
            return $mine ? self::recentList($mine, false) : '';
        }
        $panels = [
            'mine' => [lang('dashboard_recent_mine'), $mine ? self::recentList($mine, false) : '<p>' . hsc(lang('no_activity_message')) . '</p>'],
            'everyone' => [lang('dashboard_recent_everyone'), self::recentList($everyone, true)],
        ];
        $first = $mine ? 'mine' : 'everyone';
        $switch = $bodies = '';
        foreach ($panels as $key => [$label, $body]) {
            $switch .= sprintf(
                '<label><input type="radio" name="dashboardRecent" value="%s"%s><span>%s</span></label>',
                $key,
                $key === $first ? ' checked' : '',
                hsc($label)
            );
            $bodies .= "<div class=\"dashboard-recent__panel\" data-panel=\"{$key}\">{$body}</div>";
        }
        return sprintf(
            '<div class="dashboard-recent"><div class="dashboard-switch" role="radiogroup" aria-label="%s">%s</div>%s</div>',
            hsc(lang('activity_title')),
            $switch,
            $bodies
        );
    }

    private static function recentRows(string $where): array
    {
        $rs = db()->select(
            'sc.id,sc.type,sc.contentType,sc.pagetitle,sc.isfolder,sc.published,sc.deleted,sc.pub_date,sc.privateweb,sc.privatemgr,'
            . 'sc.editedon,sc.editedby,mu.username',
            '[+prefix+]site_content sc LEFT JOIN [+prefix+]manager_users mu ON mu.id=sc.editedby',
            "sc.deleted=0 AND {$where} AND " . manager()->visibleDocumentsCondition('sc'),
            'sc.editedon DESC, sc.id DESC',
            self::RECENT_LIMIT
        );
        $rows = [];
        while ($row = db()->getRow($rs)) {
            $rows[] = $row;
        }
        return $rows;
    }

    private static function recentList(array $rows, bool $withUser): string
    {
        $action = evo()->hasPermission('edit_document') ? 27 : 3;
        $html = '';
        foreach ($rows as $row) {
            $html .= sprintf(
                '<li>%s<a href="index.php?a=%d&amp;id=%d">%s</a><small>[%d]</small><span class="dashboard-list__note">%s%s</span></li>',
                ResourceIcon::html($row),
                $action,
                $row['id'],
                hsc($row['pagetitle']),
                $row['id'],
                $withUser && (string)$row['username'] !== '' ? hsc($row['username']) . ' ' : '',
                hsc(self::shortTime((int)$row['editedon']))
            );
        }
        return "<ul class=\"dashboard-list\">{$html}</ul>";
    }

    /** 今日なら時刻だけ、ほかの日は日付だけ */
    public static function shortTime(int $timestamp): string
    {
        return date('Ymd', $timestamp) === date('Ymd', request_time())
            ? date('H:i', $timestamp)
            : evo()->toDateFormat($timestamp, 'dateOnly');
    }

    /** 自分のほかに、管理画面を使っている人 */
    public static function online(): string
    {
        $rs = db()->select(
            'username,lasthit',
            '[+prefix+]active_users',
            sprintf('lasthit>%d AND internalKey!=%d', request_time() - self::ONLINE_SECONDS, evo()->getLoginUserID()),
            'lasthit DESC'
        );
        $html = '';
        while ($row = db()->getRow($rs)) {
            $html .= sprintf(
                '<li><span>%s</span><span class="dashboard-list__note">%s</span></li>',
                hsc($row['username']),
                date('H:i', (int)$row['lasthit'])
            );
        }
        return $html === '' ? '' : "<ul class=\"dashboard-list\">{$html}</ul>";
    }

    public static function account(): string
    {
        $lastLogin = sessionv('mgrLastlogin');
        return self::facts([
            lang('yourinfo_username') => evo()->getLoginUserName(),
            lang('yourinfo_role') => sessionv('mgrPermissions.name'),
            lang('yourinfo_previous_login') => $lastLogin ? evo()->toDateFormat($lastLogin) : '-',
            lang('yourinfo_total_logins') => (int)sessionv('mgrLogincount', 0) + 1,
        ]);
    }

    /** @param array $rows 見出し => 値（エスケープ前） */
    public static function facts(array $rows): string
    {
        $html = '';
        foreach ($rows as $label => $value) {
            $html .= '<div><dt>' . hsc($label) . '</dt><dd>' . hsc((string)$value) . '</dd></div>';
        }
        return "<dl class=\"dashboard-facts\">{$html}</dl>";
    }
}
