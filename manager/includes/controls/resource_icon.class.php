<?php

/**
 * リソースのアイコン。種類の画像・重ねる印・薄くするかを、リソースツリー・子リソースの一覧・検索結果で同じに決める。
 * 画像は style.defaults.php の tree_*、重ね方は tree.css の .resource-icon
 */
final class ResourceIcon
{
    /** コンテントタイプごとの画像（$_style の名前）。ここに無いものは tree_page */
    private const TYPES = [
        'application/rss+xml' => 'tree_page_rss',
        'application/pdf' => 'tree_page_pdf',
        'application/vnd.ms-word' => 'tree_page_word',
        'application/vnd.ms-excel' => 'tree_page_excel',
        'text/css' => 'tree_page_css',
        'text/xml' => 'tree_page_xml',
        'text/javascript' => 'tree_page_js',
        'image/gif' => 'tree_page_image',
        'image/jpg' => 'tree_page_image',
        'image/png' => 'tree_page_image',
    ];

    /** 特別なページの画像と、ページの ID を持つ設定。同じページを 2 つの設定に使っているときは、上を優先する */
    private const SPECIAL_PAGES = [
        'tree_page_home' => 'site_start',
        'tree_page_404' => 'error_page',
        'tree_page_unavailable' => 'site_unavailable_page',
        'tree_page_unauthorized' => 'unauthorized_page',
    ];

    /** 画像と印の HTML。$row は kind()・badges() の使う列を持つ行 */
    public static function html(array $row): string
    {
        return sprintf(
            '<span class="resource-icon%s"><img src="%s" alt="">%s</span>',
            self::isDimmed($row) ? ' is-dimmed' : '',
            hsc(self::src($row)),
            self::badgesHtml($row)
        );
    }

    /** 種類の画像の URL */
    public static function src(array $row): string
    {
        return (string)style(self::kind($row, array_map('config', self::SPECIAL_PAGES)));
    }

    /** 画像に重ねる印の HTML（無ければ空） */
    public static function badgesHtml(array $row): string
    {
        $html = '';
        foreach (self::badges($row, (bool)config('enable_draft'), request_time()) as $badge) {
            $html .= sprintf('<img class="resource-icon__badge" src="%s" alt="">', hsc(style($badge)));
        }
        return $html;
    }

    /** 公開していない・削除済みのリソースは、画像を薄くする */
    public static function isDimmed(array $row): bool
    {
        return $row['deleted'] == 1 || $row['published'] == 0;
    }

    /**
     * 種類の画像（$_style の名前）
     *
     * @param array $row id・type・isfolder・contentType
     * @param array $specialPages 画像の名前 => ページの ID
     */
    public static function kind(array $row, array $specialPages): string
    {
        if ($row['type'] === 'reference') {
            return 'tree_weblink';
        }
        $special = array_search((int)$row['id'], array_map('intval', $specialPages), true);
        if ($special !== false) {
            return $special;
        }
        return $row['isfolder'] ? 'tree_folder' : (self::TYPES[$row['contentType']] ?? 'tree_page');
    }

    /**
     * 重ねる印（$_style の名前）。最大 2 つで、2 つめは 1 つめの上に出る。採用に失敗した下書きは、説明の付く別のアイコンで出す
     *
     * @param array $row privateweb・privatemgr・published・deleted・pub_date。下書きの行（site_revision）をつないだときは status・adopt_failed も
     */
    public static function badges(array $row, bool $draftEnabled, int $now): array
    {
        $badges = [];
        if ($row['privateweb'] || $row['privatemgr']) {
            $badges[] = 'tree_badge_private';
        }
        $draft = $draftEnabled && empty($row['adopt_failed']) ? ($row['status'] ?? '') : '';
        $waiting = !$row['published'] && !$row['deleted'] && $row['pub_date'] > $now;
        if ($draft === 'standby' || $waiting) {
            $badges[] = 'tree_badge_scheduled';
        } elseif ($draft === 'draft') {
            $badges[] = 'tree_badge_draft';
        }
        return $badges;
    }
}
