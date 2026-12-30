<?php

require_once __DIR__ . '/document_revision.class.inc.php';

/**
 * 変更履歴の画面（a=153）に出す値を作る。HTML は画面が書く。
 * 今の利用者が変えられない TV は、名前も値も、変わったことも渡さない。状態を持たない静的クラス。
 */
final class EvoDocumentRevisionView
{
    /** 画面の番号 */
    public const SCREEN = 153;

    private const LABELS = [
        'template' => 'template',
        'pagetitle' => 'resource_title',
        'longtitle' => 'long_title',
        'description' => 'resource_description',
        'introtext' => 'resource_summary',
        'content' => 'resource_content',
        'menutitle' => 'resource_opt_menu_title',
        'link_attributes' => 'link_attributes',
    ];

    public static function url(int $docid, array $params = []): string
    {
        return EvoFormFlow::url(['a' => self::SCREEN, 'id' => $docid] + $params);
    }

    /**
     * 一覧の行（新しい順）。content は大きいので、1 件ずつ読んで、隣の 1 件とだけ比べる
     *
     * @return array[] ['id', 'createdon', 'user' => 変更者の名前, 'source' => きっかけ, 'changes' => 前の記録から変わった項目の名前, 'isCurrent' => 今の内容と同じか]
     */
    public static function rows(int $docid): array
    {
        $current = EvoDocumentContent::read($docid);
        $revisions = EvoRevisionStore::all(EvoDocumentRevision::TYPE, $docid);
        $users = self::userNames(array_column($revisions, 'createdby'));
        $rows = [];
        $newer = null;
        foreach ($revisions as $i => $revision) {
            $content = self::content((int)$revision['id']);
            if ($newer !== null) {
                $rows[$i - 1]['changes'] = self::labels(EvoDocumentRevision::changes($content, $newer), $content, $newer);
            }
            $rows[] = [
                'id' => (int)$revision['id'],
                'createdon' => (int)$revision['createdon'],
                'user' => self::userName((int)$revision['createdby'], $users),
                'source' => lang('revision_source_' . $revision['source']),
                'changes' => [],
                'isCurrent' => $i === 0 && $content === $current,
            ];
            $newer = $content;
        }
        return $rows;
    }

    /**
     * 比べる 2 つの内容の、違う項目
     *
     * @return array[] ['key', 'label', 'before' => ['text' => 値, 'note' => 値の補足], 'after' => 同じ形]
     */
    public static function differences(array $before, array $after): array
    {
        $items = [];
        $tmplvars = self::visibleTmplvars($before, $after);
        foreach (EvoDocumentRevision::changes($before, $after) as $key) {
            if ($key === 'template') {
                $names = self::templateNames([$before['template'], $after['template']]);
                $values = [
                    ['text' => $names[$before['template']], 'note' => ''],
                    ['text' => $names[$after['template']], 'note' => ''],
                ];
            } elseif (isset(self::LABELS[$key])) {
                $values = [
                    ['text' => $before['fields'][$key] ?? '', 'note' => ''],
                    ['text' => $after['fields'][$key] ?? '', 'note' => ''],
                ];
            } else {
                $tmplvar = $tmplvars[(int)substr($key, 2)] ?? null;
                if (!$tmplvar || $tmplvar['deleted']) {
                    continue;
                }
                $values = [self::tmplvarValue($tmplvar, $before), self::tmplvarValue($tmplvar, $after)];
            }
            $items[] = [
                'key' => $key,
                'label' => self::label($key, $tmplvars),
                'before' => $values[0],
                'after' => $values[1],
            ];
        }
        return $items;
    }

    /**
     * 違う項目の中に、もう無い TV があるか（名前が分からないので、あることだけを示す）
     */
    public static function hasDeletedTmplvar(array $before, array $after): bool
    {
        $tmplvars = self::visibleTmplvars($before, $after);
        foreach (EvoDocumentRevision::changes($before, $after) as $key) {
            if (!isset(self::LABELS[$key]) && !empty($tmplvars[(int)substr($key, 2)]['deleted'])) {
                return true;
            }
        }
        return false;
    }

    /**
     * リビジョンの中身
     */
    public static function content(int $id): array
    {
        return EvoRevisionStore::decode(EvoRevisionStore::find($id)['content']);
    }

    /**
     * 変更者の名前。0 は不明、消えた利用者は ID で示す
     *
     * @param string[] $names 利用者の ID => 名前（userNames()）
     */
    public static function userName(int $id, array $names): string
    {
        if ($id === 0) {
            return lang('revision_user_unknown');
        }
        return $names[$id] ?? sprintf(lang('revision_user_deleted'), $id);
    }

    /**
     * @return string[] 利用者の ID => 名前
     */
    public static function userNames(array $ids): array
    {
        $ids = array_values(array_unique(array_map('intval', $ids)));
        $rows = $ids ? db()->table('manager_users')->whereIn('id', $ids)->get(['id', 'username']) : [];
        return array_column($rows, 'username', 'id');
    }

    private static function labels(array $keys, array $before, array $after): array
    {
        $tmplvars = self::visibleTmplvars($before, $after);
        return array_values(array_unique(array_filter(array_map(static function ($key) use ($tmplvars) {
            return self::label($key, $tmplvars);
        }, $keys))));
    }

    // 項目の名前。変えられない TV は空
    private static function label(string $key, array $tmplvars): string
    {
        if (isset(self::LABELS[$key])) {
            return lang(self::LABELS[$key]);
        }
        $tmplvar = $tmplvars[(int)substr($key, 2)] ?? null;
        if (!$tmplvar) {
            return '';
        }
        return $tmplvar['deleted'] ? lang('revision_tmplvar_deleted') : ($tmplvar['caption'] ?: $tmplvar['name']);
    }

    private static function tmplvarValue(array $tmplvar, array $content): array
    {
        if (!array_key_exists((int)$tmplvar['id'], $content['tmplvars'])) {
            return ['text' => '', 'note' => lang('revision_tmplvar_unassigned')];
        }
        $value = $content['tmplvars'][(int)$tmplvar['id']];
        return $value === null
            ? ['text' => (string)$tmplvar['default_text'], 'note' => lang('revision_tmplvar_default')]
            : ['text' => $value, 'note' => ''];
    }

    /**
     * 2 つの内容に出てくる TV のうち、今の利用者が変えられるもの（TV の ID => 行）と、もう無いもの（deleted が真）
     */
    private static function visibleTmplvars(array $before, array $after): array
    {
        $ids = array_keys($before['tmplvars'] + $after['tmplvars']);
        if (!$ids) {
            return [];
        }
        $marks = implode(',', array_fill(0, count($ids), '?'));
        $access = manager()->tmplvarAccessCondition('tv');
        $rows = db()->run(
            'SELECT tv.id, tv.name, tv.caption, tv.default_text, ' . ($access === '' ? '1' : $access) . ' AS visible'
            . " FROM [+prefix+]site_tmplvars tv WHERE tv.id IN ({$marks})",
            $ids
        );
        $tmplvars = array_fill_keys($ids, ['deleted' => true]);
        foreach ($rows as $row) {
            if ($row['visible']) {
                $tmplvars[(int)$row['id']] = $row + ['deleted' => false];
            } else {
                unset($tmplvars[(int)$row['id']]);
            }
        }
        return $tmplvars;
    }

    private static function templateNames(array $ids): array
    {
        $names = array_column(db()->table('site_templates')->whereIn('id', $ids)->get(['id', 'templatename']), 'templatename', 'id');
        $result = [];
        foreach ($ids as $id) {
            $result[$id] = $id === 0 ? '(blank)' : ($names[$id] ?? '') . " (ID: {$id})";
        }
        return $result;
    }
}
