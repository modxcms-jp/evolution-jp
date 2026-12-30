<?php

require_once __DIR__ . '/document_revision.class.inc.php';

/**
 * 変更履歴のタブ・一覧・比較（a=153）に出す中身を作る。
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

    /**
     * 編集画面とリソース情報に足す「変更履歴」のタブ。一覧は、タブを初めて開いたときに revision-history.js が読む。
     * 編集画面では parseText() を通るので、値は hsc_for_tpl() で出す。記録しない設定で履歴も無ければ空文字
     *
     * @param bool $isEditScreen 編集画面か。復元と削除のボタンは編集画面だけに出す
     */
    public static function tabHtml(int $docid, bool $isEditScreen = false): string
    {
        $count = count(EvoRevisionStore::all(EvoDocumentRevision::TYPE, $docid));
        if (!$count && !EvoRevisionStore::keep()) {
            return '';
        }
        $title = db()->table('site_content')->where('id', $docid)->value('pagetitle');
        $text = [
            'title' => sprintf(lang('revision_compare_title'), $title),
            'loading' => lang('loading'),
            'failed' => lang('error_occurred'),
            'close' => lang('close'),
            'current' => lang('revision_current'),
            'user' => lang('revision_user'),
            'older' => lang('revision_older'),
            'newer' => lang('revision_newer'),
            'withCurrent' => lang('revision_with_current'),
            'withPrevious' => lang('revision_with_previous'),
            'noDifference' => lang('revision_no_difference'),
            'deletedTmplvar' => lang('revision_deleted_tmplvar_note'),
            'unsaved' => lang('revision_unsaved_note'),
            'markup' => lang('revision_show_markup'),
            'markupOnly' => lang('revision_markup_only'),
            'tooDifferent' => lang('revision_too_different'),
            'expand' => lang('revision_expand'),
            'empty' => lang('revision_empty_value'),
            'restoreTitle' => sprintf(lang('revision_restore_title'), $title),
            'restore' => lang('revision_restore_this'),
            'restoreSelected' => lang('revision_restore_selected'),
            'restoreNote' => lang('revision_restore_note'),
            'restoreUnsaved' => lang('revision_restore_unsaved'),
            'notRestorable' => lang('revision_not_restorable'),
            'delete' => lang('revision_delete'),
            'deleteConfirm' => lang('revision_delete_confirm'),
            'deleteAllConfirm' => lang('revision_delete_all_confirm'),
            'deleteNote' => lang('revision_delete_note'),
        ];
        return sprintf(
            '<div class="tab-page" id="tabRevisions"><h2 class="tab">%s <span class="revision-count">%d</span></h2>'
            . '<div data-revision-history="%s" data-document="%d" data-messages="%s" data-diff-library="%s"></div></div>'
            . '<script src="%s"></script><script src="%s"></script>',
            hsc_for_tpl(lang('revisions')),
            $count,
            hsc_for_tpl(EvoFormFlow::url(['a' => self::SCREEN, 'id' => $docid] + ($isEditScreen ? ['edit' => 1] : []))),
            $docid,
            hsc_for_tpl(js_value($text)),
            hsc_for_tpl(manager_asset('media/script/jsdiff/diff.min.js')),
            hsc_for_tpl(manager_asset('media/script/revision-diff.js')),
            hsc_for_tpl(manager_asset('media/script/revision-history.js'))
        );
    }

    public static function canRestore(int $docid): bool
    {
        return EvoRevisionStore::keep() > 0 && manager()->canChangeDocumentContent($docid);
    }

    public static function canDelete(int $docid): bool
    {
        return manager()->can('document.delete') && manager()->canOpenDocumentEditor($docid) && manager()->canChangeDocumentContent($docid);
    }

    /**
     * @param bool $canRestore 「復元」を出すか
     * @param bool $canDelete 「過去の履歴をすべて削除」を出すか
     */
    public static function listHtml(int $docid, bool $canRestore = false, bool $canDelete = false): string
    {
        include_once MODX_CORE_PATH . 'controls/data_table.class.php';
        $rows = self::rows($docid);
        $keep = EvoRevisionStore::keep();
        $table = new DataTable(
            [
                [
                    'key' => 'createdon',
                    'label' => lang('revision_date'),
                    'html' => true,
                    'cardTitle' => true,
                    'format' => static function ($value, array $row) {
                        return hsc($value ? evo()->toDateFormat($value) : lang('revision_unrecorded'))
                            . ($row['isCurrent'] ? ' <span class="revision-current">' . hsc(lang('revision_current')) . '</span>' : '');
                    },
                ],
                [
                    'key' => 'changes',
                    'label' => lang('revision_changes'),
                    'format' => static function ($value, array $row) {
                        return $row['isOldest'] ? lang('revision_oldest') : (implode('、', $value) ?: '-');
                    },
                ],
                ['key' => 'source', 'label' => lang('revision_source')],
                ['key' => 'user', 'label' => lang('revision_user')],
                [
                    'key' => 'id',
                    'label' => '',
                    'class' => 'is-shrink',
                    'cardLabel' => '',
                    'html' => true,
                    'format' => static function ($value, array $row) use ($canRestore) {
                        // 今の内容どうしは比べられないので、今の内容の行は 1 つ前との違いを開く。1 つ前が無ければ比べる相手が無い
                        if ($row['isCurrent'] && $row['isOldest']) {
                            return '';
                        }
                        $buttons = sprintf(
                            '<button type="button" class="button" data-revision-compare="%d" data-with="%s">%s</button>',
                            $value,
                            $row['with'],
                            hsc(lang('revision_compare'))
                        );
                        if ($canRestore && !$row['isCurrent']) {
                            $buttons .= sprintf(
                                ' <button type="button" class="button" data-revision-restore="%d">%s</button>',
                                $value,
                                hsc(lang('revision_restore'))
                            );
                        }
                        return $buttons;
                    },
                ],
            ],
            [
                'id' => 'document-revisions',
                'emptyMessage' => lang($keep ? 'revision_none' : 'revision_none_kept'),
                'rowAttributes' => static function (array $row) {
                    return $row['isCurrent'] ? ['class' => 'is-current-revision'] : [];
                },
            ]
        );
        return '<p>' . hsc($keep ? sprintf(lang('revision_intro'), $keep) : lang('revision_disabled')) . '</p>' . $table->render($rows)
            . ($canDelete && count($rows) > 1
                ? '<p class="revision-delete-all"><button type="button" class="evo-link-button" data-revision-delete-all>' . hsc(lang('revision_delete_all')) . '</button></p>'
                : '');
    }

    /**
     * 一覧の行（新しい順）。content は大きいので、1 件ずつ読んで、隣の 1 件とだけ比べる。
     * 今の内容が最新の記録と違うときは、記録していない今の内容の行（createdon が 0）を先頭に足す
     *
     * @return array[] ['id', 'createdon', 'user' => 変更者の名前, 'source' => きっかけ, 'changes' => 前の記録から変わった項目の名前,
     *                  'isCurrent' => 今の内容か, 'isOldest' => いちばん古い記録か, 'with' => 比較の相手（comparison() の $with）]
     */
    private static function rows(int $docid): array
    {
        $current = EvoDocumentContent::read($docid);
        $revisions = EvoRevisionStore::all(EvoDocumentRevision::TYPE, $docid);
        $users = self::userNames(array_column($revisions, 'createdby'));
        $dates = array_column($revisions, 'createdon', 'id');
        $rows = [];
        $newer = null;
        foreach ($revisions as $revision) {
            $id = (int)$revision['id'];
            $content = self::content($id);
            if ($newer === null && $content !== $current) {
                $rows[] = [
                    'id' => $id,
                    'createdon' => 0,
                    'user' => lang('revision_user_unknown'),
                    'source' => lang('revision_source_external'),
                    'isCurrent' => true,
                    'isOldest' => false,
                    'with' => 'current',
                ];
                $newer = $current;
            }
            if ($newer !== null) {
                $rows[count($rows) - 1]['changes'] = self::labels(EvoDocumentRevision::changes($content, $newer), $content, $newer);
            }
            $isCurrent = !$rows;
            $rows[] = [
                'id' => $id,
                'createdon' => (int)$revision['createdon'],
                'user' => self::userName((int)$revision['createdby'], $users),
                'source' => self::source($revision, $dates),
                'changes' => [],
                'isCurrent' => $isCurrent,
                'isOldest' => false,
                'with' => $isCurrent ? 'previous' : 'current',
            ];
            $newer = $content;
        }
        if ($rows) {
            $rows[count($rows) - 1]['isOldest'] = true;
        }
        return $rows;
    }

    /**
     * 1 件の記録と、今の内容（$with が current）か 1 つ前の記録（previous）との比較。その文書の記録でなければ null。
     * restore は current と同じ相手で、復元で変わる向き（前が今の内容、後が記録の内容）
     *
     * @return array|null ['id', 'with', 'date', 'source', 'user', 'isCurrent' => 今の内容と同じか, 'older'・'newer' => 前後の記録の ID（無ければ 0）,
     *                     'sides' => [前の内容の呼び方, 後の内容の呼び方], 'details' => それぞれの ['date', 'user'], 'items' => differences() に 'restorable'（今の内容へ戻せる項目か）を足したもの,
     *                     'hasDeletedTmplvar', 'hash' => 今の内容の EvoDocumentRevision::hash()]
     */
    public static function comparison(int $docid, int $id, string $with): ?array
    {
        $revisions = EvoRevisionStore::all(EvoDocumentRevision::TYPE, $docid);
        $ids = array_map('intval', array_column($revisions, 'id'));
        $position = array_search($id, $ids, true);
        if ($position === false) {
            return null;
        }
        $revision = EvoRevisionStore::find($id);
        $content = EvoRevisionStore::decode($revision['content']);
        $current = EvoDocumentContent::read($docid);
        $isCurrent = $content === $current;
        $older = $ids[$position + 1] ?? 0;
        $users = self::userNames(array_column($revisions, 'createdby'));
        $describe = static function (array $row) use ($users) {
            return ['date' => evo()->toDateFormat($row['createdon']), 'user' => self::userName((int)$row['createdby'], $users)];
        };
        if ($with === 'previous' && $older) {
            [$before, $after] = [self::content($older), $content];
            $sides = [lang('revision_side_previous'), lang('revision_side_this')];
            $details = [$describe($revisions[$position + 1]), $describe($revision)];
        } else {
            $with = $with === 'restore' ? $with : 'current';
            [$before, $after] = [$content, $current];
            $sides = [lang('revision_side_this'), lang('revision_side_current')];
            // 今の内容が最新の記録と同じなら、その記録の日時と変更者を添える
            $isRecorded = self::content($ids[0]) === $current;
            $details = [$describe($revision), $isRecorded ? $describe($revisions[0]) : ['date' => lang('revision_unrecorded'), 'user' => lang('revision_user_unknown')]];
            if ($with === 'restore') {
                [$before, $after] = [$after, $before];
                $sides = [lang('revision_side_current'), lang('revision_side_restored')];
                $details = array_reverse($details);
            }
        }
        $restorable = EvoDocumentRevision::restorableKeys($docid, $content, $current);
        return [
            'id' => $id,
            'with' => $with,
            'date' => evo()->toDateFormat($revision['createdon']),
            'source' => self::source($revision, array_column($revisions, 'createdon', 'id')),
            'user' => self::userName((int)$revision['createdby'], $users),
            'isCurrent' => $isCurrent,
            'older' => $older,
            'newer' => $ids[$position - 1] ?? 0,
            'sides' => $sides,
            'details' => $details,
            'items' => array_map(static function (array $item) use ($restorable) {
                return $item + ['restorable' => in_array($item['key'], $restorable, true)];
            }, self::differences($before, $after)),
            'hasDeletedTmplvar' => self::hasDeletedTmplvar($before, $after),
            'hash' => EvoDocumentRevision::hash($current),
        ];
    }

    /**
     * 比べる 2 つの内容の、違う項目
     *
     * @return array[] ['key', 'label', 'before' => ['text' => 値, 'note' => 値の補足], 'after' => 同じ形]
     */
    private static function differences(array $before, array $after): array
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
    private static function hasDeletedTmplvar(array $before, array $after): bool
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
     * きっかけ。復元は、元の記録が残っていれば、その日時を添える
     *
     * @param array $dates その文書の記録の ID => 日時
     */
    private static function source(array $revision, array $dates): string
    {
        $label = lang('revision_source_' . $revision['source']);
        $date = $dates[$revision['restored_from']] ?? 0;
        return $date ? sprintf(lang('revision_restored_from'), $label, evo()->toDateFormat($date)) : $label;
    }

    /**
     * リビジョンの中身
     */
    private static function content(int $id): array
    {
        return EvoRevisionStore::decode(EvoRevisionStore::find($id)['content']);
    }

    /**
     * 変更者の名前。0 は不明、消えた利用者は ID で示す
     *
     * @param string[] $names 利用者の ID => 名前（userNames()）
     */
    private static function userName(int $id, array $names): string
    {
        if ($id === 0) {
            return lang('revision_user_unknown');
        }
        return $names[$id] ?? sprintf(lang('revision_user_deleted'), $id);
    }

    /**
     * @return string[] 利用者の ID => 名前。氏名の登録があれば、ログイン名に添える
     */
    private static function userNames(array $ids): array
    {
        $ids = array_values(array_unique(array_map('intval', $ids)));
        if (!$ids) {
            return [];
        }
        $fullnames = array_column(db()->table('user_attributes')->whereIn('internalKey', $ids)->get(['internalKey', 'fullname']), 'fullname', 'internalKey');
        $names = [];
        foreach (db()->table('manager_users')->whereIn('id', $ids)->get(['id', 'username']) as $row) {
            $fullname = trim($fullnames[$row['id']] ?? '');
            $names[$row['id']] = $fullname === '' || $fullname === $row['username']
                ? $row['username']
                : sprintf(lang('revision_user_name'), $fullname, $row['username']);
        }
        return $names;
    }

    private static function labels(array $keys, array $before, array $after): array
    {
        $tmplvars = self::visibleTmplvars($before, $after);
        return array_values(array_unique(array_filter(array_map(static function ($key) use ($tmplvars, $before, $after) {
            $label = self::label($key, $tmplvars);
            if ($key !== 'content') {
                return $label;
            }
            // 本文が消えた・大きく減ったことに一覧で気付けるよう、文字数の増減を添える
            $delta = self::textLength($after['fields']['content']) - self::textLength($before['fields']['content']);
            return $delta === 0 ? $label : sprintf(lang('revision_length_change'), $label, ($delta > 0 ? '+' : '') . number_format($delta));
        }, $keys))));
    }

    // タグと空白を除いた文字数
    private static function textLength(string $html): int
    {
        return mb_strlen((string)preg_replace('/\s+/u', '', html_entity_decode(strip_tags($html), ENT_QUOTES | ENT_HTML5, 'UTF-8')), 'UTF-8');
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
