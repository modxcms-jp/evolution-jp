<?php

require_once __DIR__ . '/dashboard_chart.class.php';
require_once __DIR__ . '/../publish_schedule.class.inc.php';
require_once __DIR__ . '/../manager_log_reader.class.inc.php';
require_once __DIR__ . '/../element_list.class.inc.php';

/**
 * ダッシュボードの、サイトの状況を見せるカードの中身。並び・権限は ManagerDashboardCards::register() が決める。
 * どれも、出すものが無ければ空を返す
 */
final class ManagerDashboardSiteCards
{
    /** 公開の予定・よく見られたリソース・見つからなかったページ・よく使うフォルダー・最近の管理操作に出す件数 */
    private const LIST_LIMIT = 5;

    /** 更新・アクセスの推移と、よく見られたリソース・見つからなかったページの日数 */
    private const TREND_DAYS = 30;

    /** よく使うフォルダーを数える日数 */
    private const FOLDER_DAYS = 90;

    /** 公開・非公開・ゴミ箱の件数 */
    public static function status(): string
    {
        $row = db()->getRow(db()->select(
            'SUM(sc.deleted=0 AND sc.published=1) AS published, SUM(sc.deleted=0 AND sc.published=0) AS unpublished, SUM(sc.deleted=1) AS deleted',
            '[+prefix+]site_content sc',
            manager()->visibleDocumentsCondition('sc')
        ));
        $parts = [];
        foreach (['published' => 'page_data_published', 'unpublished' => 'page_data_unpublished', 'deleted' => 'dashboard_trash'] as $status => $label) {
            $parts[] = [
                'label' => lang($label),
                'value' => (int)$row[$status],
                'color' => $status,
                'url' => "index.php?a=71&submitok=1&status={$status}",
            ];
        }
        return ManagerDashboardChart::donut($parts, lang('dashboard_total'));
    }

    /** これから公開・非公開になるリソースと、下書きの採用の予約（近い順） */
    public static function schedule(): string
    {
        $now = request_time();
        $visible = manager()->visibleDocumentsCondition('sc');
        $content = '[+prefix+]site_content sc';
        $drafts = '(SELECT elmid,pub_date FROM [+prefix+]site_revision WHERE ' . EvoPublishSchedule::draftWhere() . ') rv';
        // [文言, 日時の列, 表, 予約として反映される条件, 開く画面]
        $sources = [
            ['page_data_published', 'sc.pub_date', $content, EvoPublishSchedule::publishWhere($now), 3],
            ['page_data_unpublished', 'sc.unpub_date', $content, EvoPublishSchedule::unpublishWhere(), 3],
            ['dashboard_schedule_draft', 'rv.pub_date', "{$drafts} INNER JOIN {$content} ON rv.elmid=sc.id", '1=1', 131],
        ];
        $rows = [];
        foreach ($sources as [$label, $column, $from, $where, $action]) {
            $rs = db()->select("sc.id,sc.pagetitle,{$column} AS at", $from, "sc.deleted=0 AND {$column}>{$now} AND ({$where}) AND {$visible}", "{$column} ASC", self::LIST_LIMIT);
            while ($row = db()->getRow($rs)) {
                $rows[] = $row + ['label' => lang($label), 'action' => $action];
            }
        }
        usort($rows, static function (array $a, array $b): int {
            return (int)$a['at'] <=> (int)$b['at'];
        });
        $html = '';
        foreach (array_slice($rows, 0, self::LIST_LIMIT) as $row) {
            $html .= self::item(
                $row['pagetitle'],
                "index.php?a={$row['action']}&id={$row['id']}",
                $row['label'] . ' ' . evo()->toDateFormat($row['at'], 'dateOnly') . date(' H:i', (int)$row['at'])
            );
        }
        return self::listOf($html);
    }

    /**
     * リソースを保存した回数の推移。管理操作ログを見られない利用者には、自分の回数だけを出す
     *
     * @param bool $lead 画面の主役として、大きく出すか
     */
    public static function trend(bool $lead = false): string
    {
        $everyone = (bool)evo()->hasPermission('logs');
        $saves = EvoManagerLogReader::savesPerDay(self::TREND_DAYS, $everyone ? 0 : (int)evo()->getLoginUserID(), request_time());
        // 1 日分だけでは推移にならない
        if (count($saves) < 2 || !array_sum($saves)) {
            return '';
        }
        $label = sprintf(lang($everyone ? 'dashboard_trend_everyone' : 'dashboard_trend_mine'), count($saves));
        return self::figure(array_sum($saves), $label)
            . ManagerDashboardChart::bars(self::dateLabels($saves), lang('dashboard_trend_saves'), $lead);
    }

    /** ページの表示回数と、その推移。前の同じ日数の分もそろっていれば、増え減りも出す */
    public static function views(): string
    {
        $all = EvoPageViews::daily(self::TREND_DAYS * 2, request_time());
        $views = array_slice($all, -self::TREND_DAYS, null, true);
        $total = array_sum($views);
        $label = sprintf(lang('dashboard_views_total'), max(1, count($views)));
        // 数え始めた日は、数字だけを出す
        if (count($views) < 2) {
            return self::figure($total, $label);
        }
        $facts = [];
        $before = count($all) === self::TREND_DAYS * 2 ? array_sum($all) - $total : 0;
        if ($before > 0) {
            $facts[sprintf(lang('dashboard_views_change'), self::TREND_DAYS)] = sprintf('%+d%%', round(($total / $before - 1) * 100));
        }
        $facts[lang('dashboard_views_average')] = self::times((int)round($total / count($views)));
        $days = self::dateLabels($views);
        $facts[lang('dashboard_views_peak')] = self::times(max($days)) . ' (' . array_search(max($days), $days, true) . ')';
        return self::figure($total, $label, $facts) . ManagerDashboardChart::line($days, lang('dashboard_views_count'), true);
    }

    /** よく見られたリソース。いちばん多いものを 100% とした帯を付ける */
    public static function popular(): string
    {
        $rows = EvoPageViews::ranking(self::TREND_DAYS, self::LIST_LIMIT, request_time());
        $html = '';
        foreach ($rows as $row) {
            $html .= self::item(
                $row['pagetitle'],
                "index.php?a=3&id={$row['id']}",
                self::times((int)$row['total']),
                (int)round($row['total'] / $rows[0]['total'] * 100)
            );
        }
        return self::listOf($html);
    }

    /** 見つからなかったページ（404）。サイト内のページからリンクされていれば、そのページも出す */
    public static function missing(): string
    {
        $html = '';
        foreach (EvoMissingPages::ranking(EvoPageViews::firstDay(self::TREND_DAYS, request_time()), self::LIST_LIMIT) as $row) {
            $source = $row['source'] === '' ? '' : sprintf(
                '<div class="dashboard-list__sub">%s <a href="%s" target="_blank">%s</a></div>',
                hsc(lang('dashboard_missing_source')),
                hsc($row['source']),
                hsc(EvoMissingPages::label($row['source']))
            );
            $html .= sprintf(
                '<li><div><a href="%s" target="_blank">%s</a>%s</div><span class="dashboard-list__note">%s</span></li>',
                hsc($row['path']),
                hsc(EvoMissingPages::label($row['path'])),
                $source,
                hsc(self::times((int)$row['total']))
            );
        }
        return self::listOf($html);
    }

    /** 自分がよく保存するリソースのある、フォルダー */
    public static function folders(): string
    {
        $userId = (int)evo()->getLoginUserID();
        $since = request_time() - self::FOLDER_DAYS * 86400;
        $saves = EvoManagerLogReader::savedDocuments($userId, $since);
        // 新規の保存はログに ID が残らないので、作ったリソースを 1 回と数える
        $rs = db()->select('id', '[+prefix+]site_content', "createdby={$userId} AND createdon>={$since}", 'createdon DESC', 200);
        while ($row = db()->getRow($rs)) {
            $saves[(int)$row['id']] = ($saves[(int)$row['id']] ?? 0) + 1;
        }
        if (!$saves) {
            return '';
        }
        $rs = db()->select(
            'child.id AS child, sc.id, sc.pagetitle',
            '[+prefix+]site_content child INNER JOIN [+prefix+]site_content sc ON sc.id=child.parent',
            'child.id IN (' . implode(',', array_keys($saves)) . ') AND child.deleted=0 AND sc.deleted=0 AND ' . manager()->visibleDocumentsCondition('sc')
        );
        $folders = $totals = [];
        while ($row = db()->getRow($rs)) {
            $folders[$row['id']] = $row['pagetitle'];
            $totals[$row['id']] = ($totals[$row['id']] ?? 0) + $saves[(int)$row['child']];
        }
        arsort($totals);
        $html = '';
        foreach (array_slice($totals, 0, self::LIST_LIMIT, true) as $id => $count) {
            $html .= self::item($folders[$id], "index.php?a=120&id={$id}", self::times($count));
        }
        return self::listOf($html);
    }

    /** 内容を変えた最近の操作（全員） */
    public static function operations(): string
    {
        $changes = EvoManagerLogReader::recentChanges(self::LIST_LIMIT);
        $titles = self::titles(array_column(array_filter($changes, static function (array $change): bool {
            return $change['type'] === 'document' && $change['id'] > 0;
        }), 'id'));
        $labels = [
            'document' => 'resource', 'tmplvar' => 'tmplvars', 'element' => 'elements',
            'web_user' => 'dashboard_web_user', 'settings' => 'settings_title', 'user' => 'dashboard_user',
        ];
        $html = '';
        foreach ($changes as $change) {
            $name = $change['name'];
            if ($name === '' && $change['type'] === 'document') {
                $name = $titles[$change['id']] ?? '';
            }
            if ($name === '' && $change['id']) {
                $name = "[{$change['id']}]";
            }
            $operation = sprintf(lang("dashboard_op_{$change['verb']}"), lang($labels[$change['type']] ?? $change['type']));
            $html .= sprintf(
                '<li><span>%s</span><span class="dashboard-list__note">%s</span></li>',
                hsc($name === '' ? $operation : "{$operation}: {$name}"),
                hsc("{$change['username']} " . ManagerDashboardCards::shortTime($change['timestamp']))
            );
        }
        return self::listOf($html);
    }

    public static function system(): string
    {
        return ManagerDashboardCards::facts([
            lang('modx_version') => evo()->getVersionData('version'),
            'PHP' => PHP_VERSION,
            lang('dashboard_database') => db()->getVersion(),
        ]);
    }

    /**
     * @param array<string, int> $days Y-m-d => 値
     * @return array<string, int> サイトの日付の書き方 => 値
     */
    private static function dateLabels(array $days): array
    {
        $labels = [];
        foreach ($days as $date => $value) {
            $labels[evo()->toDateFormat(strtotime($date), 'dateOnly')] = $value;
        }
        return $labels;
    }

    /**
     * @param int[] $ids
     * @return array<int, string> 今の利用者が開けるリソースの ID => 題名
     */
    private static function titles(array $ids): array
    {
        if (!$ids) {
            return [];
        }
        $rs = db()->select(
            'sc.id,sc.pagetitle',
            '[+prefix+]site_content sc',
            'sc.id IN (' . implode(',', array_map('intval', $ids)) . ') AND ' . manager()->visibleDocumentsCondition('sc')
        );
        $titles = [];
        while ($row = db()->getRow($rs)) {
            $titles[(int)$row['id']] = (string)$row['pagetitle'];
        }
        return $titles;
    }

    private static function times(int $count): string
    {
        return sprintf(lang('dashboard_times'), number_format($count));
    }

    /**
     * 大きく見せる回数と、その説明。横に、補足の数値を並べる
     *
     * @param array<string, string> $facts 名前 => 値（エスケープ前）
     */
    private static function figure(int $count, string $label, array $facts = []): string
    {
        $items = '';
        foreach ($facts as $name => $value) {
            $items .= '<div><dt>' . hsc($name) . '</dt><dd>' . hsc($value) . '</dd></div>';
        }
        return sprintf(
            '<div class="dashboard-figure"><div><p class="dashboard-figure__value">%s</p><p class="dashboard-figure__label">%s</p></div>%s</div>',
            sprintf(hsc(lang('dashboard_times')), '<strong>' . number_format($count) . '</strong>'),
            hsc($label),
            $items === '' ? '' : "<dl>{$items}</dl>"
        );
    }

    /** @param int|null $share 帯の長さ（%）。null なら帯を付けない */
    private static function item(string $title, string $url, string $note, ?int $share = null): string
    {
        return sprintf(
            '<li%s><a href="%s">%s</a><span class="dashboard-list__note">%s</span></li>',
            $share === null ? '' : " class=\"dashboard-list__share\" style=\"--share: {$share}%\"",
            hsc($url),
            hsc($title),
            hsc($note)
        );
    }

    private static function listOf(string $items): string
    {
        return $items === '' ? '' : "<ul class=\"dashboard-list\">{$items}</ul>";
    }
}
