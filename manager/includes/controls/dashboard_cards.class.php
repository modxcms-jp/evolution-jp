<?php

require_once __DIR__ . '/dashboard.class.php';
require_once __DIR__ . '/dashboard_site_cards.class.php';
require_once __DIR__ . '/manager_system_menu.class.php';
require_once __DIR__ . '/resource_icon.class.php';
require_once __DIR__ . '/../element_list.class.inc.php';
require_once __DIR__ . '/../system_log.viewer.inc.php';
require_once __DIR__ . '/../migrator.class.inc.php';
require_once __DIR__ . '/../update_check.class.inc.php';

/**
 * ダッシュボードの標準のカード。並べるもの・順・置く場所・権限は register() の表 1 か所で決める。
 * どのカードも、出すものが無ければ空を返す（枠ごと出さない）
 */
final class ManagerDashboardCards
{
    /** 「最近編集したリソース」に出す件数 */
    private const RECENT_LIMIT = 5;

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

        $canView = manager()->can('document.view');
        $cards = [
            'shortcuts' => [
                'title' => lang('dashboard_shortcuts'), 'place' => 'bar',
                'body' => [self::class, 'shortcuts'],
            ],
            'update' => [
                'place' => 'top', 'allowed' => evo()->hasPermission('settings'),
                'body' => [self::class, 'update'],
            ],
            'attention' => [
                'place' => 'top',
                'body' => static function () use ($configWarnings): string {
                    return self::errors() . $configWarnings;
                },
            ],
            'welcome' => [
                'title' => lang('dashboard_welcome'), 'place' => 'top', 'closable' => true,
                'body' => [self::class, 'welcome'],
            ],
            'trend' => [
                'title' => lang('dashboard_trend'), 'icon' => self::icon('chart'),
                'allowed' => $canView,
                'body' => [ManagerDashboardSiteCards::class, 'trend'],
            ],
            'status' => [
                'title' => lang('dashboard_status'), 'icon' => self::icon('layers'),
                'allowed' => $canView,
                'body' => [ManagerDashboardSiteCards::class, 'status'],
            ],
            'folders' => [
                'title' => lang('dashboard_folders'), 'icon' => self::icon('folder'),
                'allowed' => $canView,
                'body' => [ManagerDashboardSiteCards::class, 'folders'],
            ],
            'recent' => [
                'title' => lang('activity_title'), 'icon' => self::icon('document'),
                'allowed' => $canView,
                'body' => [self::class, 'recent'],
            ],
            'operations' => [
                'title' => lang('dashboard_operations'), 'icon' => self::icon('history'),
                'allowed' => evo()->hasPermission('logs'), 'link' => $more(13),
                'body' => [ManagerDashboardSiteCards::class, 'operations'],
            ],
            'schedule' => [
                'title' => lang('dashboard_schedule'), 'icon' => self::icon('calendar'),
                'allowed' => evo()->hasPermission('view_schedule'), 'link' => $more(70),
                'body' => [ManagerDashboardSiteCards::class, 'schedule'],
            ],
            'account' => [
                'title' => lang('yourinfo_title'), 'icon' => self::icon('user'), 'place' => 'info',
                'link' => $canChange ? ['url' => 'index.php?a=74', 'label' => lang('profile')] : null,
                'body' => [self::class, 'account'],
            ],
            'system' => [
                'title' => lang('system_info'), 'icon' => self::icon('gear'), 'place' => 'info',
                'allowed' => evo()->hasPermission('logs'), 'link' => ['url' => 'index.php?a=53', 'label' => lang('dashboard_details')],
                'body' => [ManagerDashboardSiteCards::class, 'system'],
            ],
            'online' => [
                'title' => lang('onlineusers_title'), 'icon' => self::icon('users'), 'place' => 'info',
                'body' => [self::class, 'online'],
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
            '<p class="dashboard-alert">%s<strong>%s</strong> <a href="index.php?a=114&amp;level=%s">%s</a></p>',
            ManagerDashboard::icon(self::icon('notice')),
            hsc(sprintf(lang($found['more'] ? 'dashboard_errors_or_more' : 'dashboard_errors'), $found['count'])),
            urlencode(SystemLogViewer::minLevelFilter('error')),
            hsc(lang('eventlog'))
        );
    }

    /** 新しいバージョンの知らせ。確認の記録を読むだけで、通信しない */
    public static function update(): string
    {
        if (EvoUpdateCheck::mode() === 'invalid') {
            return self::updateRow(sprintf(lang('dashboard_update_invalid'), getenv(EvoUpdateCheck::SETTING)));
        }
        $current = EvoMigrator::codeVersion();
        $notice = (new EvoUpdateCheck())->notice($current, (string)config(EvoUpdateCheck::CLOSED_SETTING, ''));
        $html = '';
        if ($notice['same'] !== null) {
            $version = EvoReleaseSource::tagVersion($notice['same']);
            $html .= self::updateRow(sprintf(lang('dashboard_update_available'), $version, $current), $notice['same'], true);
        }
        if ($notice['other'] !== null) {
            $version = EvoReleaseSource::tagVersion($notice['other']);
            $html .= self::updateRow(sprintf(lang('dashboard_update_other_series'), $version), $notice['other']);
        }
        return $html;
    }

    /**
     * 知らせの 1 行。$tag があれば、リリースノートと手順へのリンクと、この行を閉じる × を付ける
     *
     * @param string $message エスケープ前
     * @param bool $updatable 「システムアップデート」の画面で扱う知らせ（今と同じ系列）か
     */
    private static function updateRow(string $message, ?string $tag = null, bool $updatable = false): string
    {
        $links = $close = '';
        if ($updatable) {
            $links .= sprintf('<a href="index.php?a=311">%s</a>', hsc(lang('system_update')));
        }
        if ($tag !== null) {
            foreach ([
                'dashboard_update_notes' => EvoReleaseSource::notesUrl($tag),
                'dashboard_update_howto' => 'https://modx.jp/docs/update.html',
            ] as $label => $url) {
                $links .= sprintf('<a href="%s" target="_blank" rel="noopener">%s</a>', hsc($url), hsc(lang($label)));
            }
            $close = sprintf(
                '<form class="dashboard-card__close" method="post" action="%s" data-refetch-ok>'
                . '<input type="hidden" name="update_tag" value="%s"><button type="submit" aria-label="%3$s" title="%3$s">×</button></form>',
                ManagerDashboard::SAVE_URL,
                hsc($tag),
                hsc(sprintf(lang('dashboard_hide_card'), 'MODX Evolution ' . EvoReleaseSource::tagVersion($tag)))
            );
        }
        return sprintf(
            '<div class="dashboard-alert dashboard-alert--update">%s<div class="dashboard-alert__body"><strong>%s</strong>%s</div>%s</div>',
            ManagerDashboard::icon(self::icon('notice')),
            hsc($message),
            $links,
            $close
        );
    }

    private static function icon(string $name): string
    {
        return manager_asset("media/style/common/images/icons/dashboard/{$name}.svg");
    }

    /** よく使う操作のボタンと、ほかの画面への入口の一覧 */
    public static function shortcuts(): string
    {
        $icon = static function (string $name): string {
            return manager_style_image_file("icons/large/{$name}.svg");
        };
        $can = static function (string $permission): bool {
            return (bool)evo()->hasPermission($permission);
        };
        // [出すか, 名前, URL, 画像, 別のタブで開くか]
        $actions = [
            [manager()->canCreateDocumentUnder(0), lang('new_resource'), 'index.php?a=4', $icon('newdoc')],
            [$can('view_document'), lang('view_child_resources_in_container'), 'index.php?a=120', $icon('resources')],
            [manager()->canOpenRoute(71), lang('search_resource'), 'index.php?a=71', $icon('search')],
            [$can('file_manager'), lang('file_manager'), 'index.php?a=31', $icon('files')],
        ];
        $groups = [
            'elements' => array_map(static function (array $entrance): array {
                return [true, $entrance['label'], $entrance['url'], $entrance['icon']];
            }, array_values(EvoElementList::entrances())),
            'dashboard_manage' => [
                [$can('settings'), lang('system_settings'), 'index.php?a=17', $icon('settings')],
                [manager()->can('user.edit'), lang('manager_users'), 'index.php?a=75', $icon('users')],
                [manager()->can('webuser.edit'), lang('web_users'), 'index.php?a=99', $icon('users')],
                [$can('bk_manager'), lang('backup_restore'), 'index.php?a=93', $icon('backup')],
                [$can('view_eventlog'), lang('eventlog'), 'index.php?a=114', $icon('log')],
                [$can('logs'), lang('system_info'), 'index.php?a=53', $icon('info')],
            ],
            'help' => [
                [$can('help'), lang('help'), 'index.php?a=9', $icon('help')],
                [true, lang('dashboard_guide_docs'), 'https://modx.jp/docs/', $icon('help'), true],
            ],
        ];

        $anchor = static function (array $link, string $class = ''): string {
            return sprintf(
                '<a href="%s"%s%s><img src="%s" alt="">%s</a>',
                hsc($link[2]),
                $class === '' ? '' : " class=\"{$class}\"",
                empty($link[4]) ? '' : ' target="_blank" rel="noopener"',
                hsc($link[3]),
                hsc($link[1])
            );
        };
        $allowed = static function (array $links): array {
            return array_filter($links, static function (array $link): bool {
                return (bool)$link[0];
            });
        };

        $buttons = $menu = '';
        foreach ($allowed($actions) as $index => $link) {
            $buttons .= $anchor($link, $index === 0 ? 'button primary' : 'button');
        }
        foreach ($groups as $label => $links) {
            $items = '';
            foreach ($allowed($links) as $link) {
                $items .= '<li>' . $anchor($link) . '</li>';
            }
            if ($items !== '') {
                $menu .= '<div><h3>' . hsc(lang($label)) . "</h3><ul>{$items}</ul></div>";
            }
        }
        return $buttons . sprintf(
            '<details class="dashboard-menu" name="dashboard-menu"><summary class="button">%s</summary><div class="dashboard-menu__panel dashboard-screens">%s</div></details>',
            hsc(lang('dashboard_other')),
            $menu
        );
    }

    /** 初めて使う人への案内。使い方の文書へつなぐ */
    public static function welcome(): string
    {
        $links = '';
        foreach ([
            'dashboard_guide_basics' => ['book', 'tutorial/quick.html'],
            'dashboard_guide_build' => ['monitor', 'tutorial/howto_make_template.html'],
            'dashboard_guide_docs' => ['question', ''],
        ] as $label => [$icon, $path]) {
            $links .= sprintf(
                '<li>%s<a href="https://modx.jp/docs/%s" target="_blank" rel="noopener">%s%s</a></li>',
                ManagerDashboard::icon(self::icon($icon)),
                $path,
                hsc(lang($label)),
                ManagerDashboard::icon(manager_asset('media/style/common/images/icons/external.svg'))
            );
        }
        return sprintf(
            '<div class="dashboard-welcome"><span class="dashboard-welcome__mark">%s</span><p>%s</p><div class="dashboard-welcome__guide"><h3>%s</h3><ul>%s</ul></div></div>',
            ManagerDashboard::icon(self::icon('layers')),
            hsc(lang('dashboard_welcome_message')),
            hsc(lang('dashboard_guide')),
            $links
        );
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
                '<li>%1$s<a href="index.php?a=%2$d&amp;id=%3$d" title="%4$s">%4$s</a><small>[%3$d]</small><span class="dashboard-list__note">%5$s%6$s</span></li>',
                ResourceIcon::html($row),
                $action,
                $row['id'],
                hsc($row['pagetitle']),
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
