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
    private const RECENT_LIMIT = 6;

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
        $countsViews = EvoPageViews::enabled() && $canView;

        $cards = [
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
            'recent' => [
                'title' => lang('activity_title'), 'place' => 'left',
                'allowed' => $canView,
                'body' => [self::class, 'recent'],
            ],
            'views' => [
                'title' => lang('dashboard_views'), 'place' => 'left',
                'allowed' => $countsViews,
                'body' => [ManagerDashboardSiteCards::class, 'views'],
            ],
            // 公開していないリソースの URL も出うるので、開けるリソースを絞られている利用者には出さない
            'missing' => [
                'title' => lang('dashboard_missing'), 'place' => 'left',
                'allowed' => $countsViews && manager()->visibleDocumentsCondition() === '1=1',
                'body' => [ManagerDashboardSiteCards::class, 'missing'],
            ],
            'status' => [
                'title' => lang('dashboard_status'), 'place' => 'right',
                'allowed' => $canView,
                'body' => [ManagerDashboardSiteCards::class, 'status'],
            ],
            'schedule' => [
                'title' => lang('dashboard_schedule'), 'place' => 'right',
                'allowed' => evo()->hasPermission('view_schedule'), 'link' => $more(70),
                'body' => [ManagerDashboardSiteCards::class, 'schedule'],
            ],
            'popular' => [
                'title' => lang('dashboard_popular'), 'place' => 'right',
                'allowed' => $countsViews,
                'body' => [ManagerDashboardSiteCards::class, 'popular'],
            ],
            // アクセスを数えていないサイトでは、その場所に更新の推移を出す
            'trend' => [
                'title' => lang('dashboard_trend'), 'place' => $countsViews ? 'auto' : 'left',
                'allowed' => $canView,
                'body' => [ManagerDashboardSiteCards::class, 'trend'],
            ],
            'operations' => [
                'title' => lang('dashboard_operations'),
                'allowed' => evo()->hasPermission('logs'), 'link' => $more(13),
                'body' => [ManagerDashboardSiteCards::class, 'operations'],
            ],
            'folders' => [
                'title' => lang('dashboard_folders'),
                'allowed' => $canView,
                'body' => [ManagerDashboardSiteCards::class, 'folders'],
            ],
            // 始められる人にだけ案内する
            'views-hint' => [
                'title' => lang('dashboard_views'), 'place' => 'info',
                'allowed' => !EvoPageViews::enabled() && evo()->hasPermission('settings'),
                'link' => ['url' => 'index.php?a=17', 'label' => lang('edit_settings')],
                'body' => static function (): string {
                    return '<p>' . hsc(lang('dashboard_views_hint')) . '</p>';
                },
            ],
            'online' => [
                'title' => lang('onlineusers_title'), 'place' => 'info',
                'body' => [self::class, 'online'],
            ],
            'account' => [
                'title' => lang('yourinfo_title'), 'place' => 'info',
                'link' => $canChange ? ['url' => 'index.php?a=74', 'label' => lang('profile')] : null,
                'body' => [self::class, 'account'],
            ],
            'system' => [
                'title' => lang('view_sysinfo'), 'place' => 'info',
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

    private static function icon(string $name): string
    {
        return manager_style_image_file("icons/large/{$name}.svg");
    }

    /** 初めて使う人への案内。基本の操作を順に並べ、使い方の文書へつなぐ */
    public static function welcome(): string
    {
        $home = (int)config('site_start');
        $template = EvoElementList::entrances()['template'] ?? null;
        // [出すか, 名前, 説明, URL, 画像, 別のタブで開くか]
        $steps = [
            [true, 'dashboard_step_site', 'dashboard_step_site_note', config('site_url'), 'site', true],
            [
                evo()->hasPermission('edit_document') && manager()->canOpenDocumentEditor($home),
                'dashboard_step_home', 'dashboard_step_home_note', "index.php?a=27&id={$home}", 'edit', false,
            ],
            [manager()->canCreateDocumentUnder(0), 'dashboard_step_new', 'dashboard_step_new_note', 'index.php?a=4', 'newdoc', false],
            [(bool)$template, 'dashboard_step_template', 'dashboard_step_template_note', $template['url'] ?? '', 'template', false],
        ];
        $items = '';
        foreach ($steps as [$allowed, $label, $note, $url, $icon, $newTab]) {
            if (!$allowed) {
                continue;
            }
            $items .= sprintf(
                '<li><img src="%s" alt=""><div><a href="%s"%s>%s</a><p>%s</p></div></li>',
                hsc(self::icon($icon)),
                hsc($url),
                $newTab ? ' target="_blank" rel="noopener"' : '',
                hsc(lang($label)),
                hsc(lang($note))
            );
        }
        $help = '<li><a href="https://modx.jp/docs/" target="_blank" rel="noopener">' . hsc(lang('dashboard_docs')) . '</a></li>';
        if (evo()->hasPermission('help')) {
            $help .= '<li><a href="index.php?a=9">' . hsc(lang('dashboard_help_screen')) . '</a></li>';
        }
        return sprintf(
            '<div class="dashboard-welcome"><p>%s</p><ol>%s</ol><div><h3>%s</h3><ul>%s</ul></div></div>',
            hsc(lang('dashboard_welcome_message')),
            $items,
            hsc(lang('dashboard_learn')),
            $help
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
