<?php

require_once __DIR__ . '/resource_search.class.php';

/**
 * 管理画面の検索の入力欄。欄の右端に「本文も探す」「絞り込み」の切り替えを置き、絞り込みは開いたときだけ出す。書き方の説明は、狭い所でも読めるようダイアログで出す。
 * 動きは manager/media/script/resource-search.js、見た目は manager/media/style/common/search.css
 */
final class ResourceSearchForm
{
    /** 書き方の表に並べるもの（言語のキー search_syntax_*・search_syntax_ex_*） */
    private const SYNTAX = ['and', 'phrase', 'not', 'field', 'ids', 'is', 'date', 'link'];

    /** 公開状態の選択肢 => 言語のキー */
    private const STATUS_LABELS = [
        '' => 'search_status_default',
        'published' => 'page_data_published',
        'unpublished' => 'page_data_unpublished',
        'deleted' => 'search_status_deleted',
        'with_deleted' => 'search_status_with_deleted',
    ];

    /**
     * 検索の画面（a=71）を開くフォーム
     *
     * @param string $id 要素の id の頭。1 つのページに 2 つ置くときに分ける
     * @param bool $live 打つたびに、同じ区画の中へ結果を出す（サイドバー）。検索のボタンは見せない
     */
    public static function html(ResourceSearch $search, string $id, bool $live = false): string
    {
        $filtersId = hsc($id . '-filters');
        $alsoContent = hsc(lang('search_also_content'));
        $filters = hsc(lang('search_filters'));
        $placeholder = hsc(lang('search_simple_placeholder'));
        return '<form class="search-form"' . ($live ? ' data-search-live' : '') . ' action="index.php" method="get" role="search">'
            . '<input type="hidden" name="a" value="71" /><input type="hidden" name="submitok" value="1" />'
            . '<div class="search-box">'
            . '<input type="search" class="search-box__input" name="q" value="' . hsc($search->param('q')) . '" placeholder="' . $placeholder . '" aria-label="' . $placeholder . '" autocomplete="off" />'
            . '<label class="search-box__toggle" title="' . $alsoContent . '"><input type="checkbox" name="also_content" value="1" aria-label="' . $alsoContent . '"' . ($search->param('also_content') === '' ? '' : ' checked') . ' />'
            . '<span class="search-box__icon search-box__icon--content" aria-hidden="true"></span></label>'
            . '<button type="button" class="search-box__toggle" data-search-filters aria-expanded="false" aria-controls="' . $filtersId . '" title="' . $filters . '" aria-label="' . $filters . '">'
            . '<span class="search-box__icon search-box__icon--filters" aria-hidden="true"></span></button>'
            . '</div>'
            . '<div class="search-filters" id="' . $filtersId . '" hidden>' . self::filters($search, $id, $live) . '</div>'
            . '</form>';
    }

    private static function filters(ResourceSearch $search, string $id, bool $live): string
    {
        $templates = ['' => lang('search_any')];
        $rs = db()->select('id, templatename', '[+prefix+]site_templates', '', 'templatename');
        while ($row = db()->getRow($rs)) {
            $templates[$row['id']] = $row['templatename'];
        }
        return '<div class="search-filters__fields">'
            . self::row($id . '-status', lang('search_filter_status'), self::select($id . '-status', 'status', array_map('lang', self::STATUS_LABELS), $search->param('status')))
            . self::row($id . '-parent', lang('search_filter_parent'), '<input type="text" inputmode="numeric" id="' . hsc($id) . '-parent" name="parent" value="' . hsc($search->param('parent')) . '" placeholder="' . hsc(lang('search_filter_parent_placeholder')) . '" />')
            . self::row($id . '-template', lang('template'), self::select($id . '-template', 'template', $templates, $search->param('template')))
            . self::row($id . '-edited-from', lang('search_filter_edited_from'), self::date($id . '-edited-from', 'edited_from', $search))
            . self::row($id . '-edited-to', lang('search_filter_edited_to'), self::date($id . '-edited-to', 'edited_to', $search))
            . '<div class="search-filters__foot"' . ($live ? ' hidden' : '') . '><button type="submit" class="button primary">' . hsc(lang('search')) . '</button></div></div>'
            . self::syntax();
    }

    private static function row(string $id, string $label, string $control): string
    {
        return '<label class="search-filters__label" for="' . hsc($id) . '">' . hsc($label) . '</label>' . $control;
    }

    /** @param array<int|string, string> $options 値 => エスケープ前の名前 */
    private static function select(string $id, string $name, array $options, string $current): string
    {
        $html = '';
        foreach ($options as $value => $label) {
            $html .= '<option value="' . hsc((string) $value) . '"' . ((string) $value === $current ? ' selected' : '') . '>' . hsc($label) . '</option>';
        }
        return '<select id="' . hsc($id) . '" name="' . hsc($name) . '">' . $html . '</select>';
    }

    private static function date(string $id, string $name, ResourceSearch $search): string
    {
        $format = evo()->config('datetime_format', 'YYYY/mm/dd');
        // サイトの書式で出す。書式に合わない入力は pattern、存在しない日付は resource-search.js が、探す前にその欄で知らせる
        return '<input type="text" class="DatePicker" data-timepicker="false" id="' . hsc($id) . '" name="' . hsc($name) . '"'
            . ' value="' . hsc(ResourceSearchQuery::formatDate($search->param($name))) . '"'
            . ' placeholder="' . hsc(strtolower($format)) . '" title="' . hsc(strtolower($format)) . '" pattern="' . hsc(strtr($format, ['YYYY' => '[0-9]{4}', 'mm' => '[0-9]{2}', 'dd' => '[0-9]{2}'])) . '" data-invalid="' . hsc(lang('search_date_invalid')) . '" />';
    }

    private static function syntax(): string
    {
        $html = '';
        foreach (self::SYNTAX as $key) {
            $html .= '<dt>' . hsc(lang('search_syntax_ex_' . $key)) . '</dt><dd>' . hsc(lang('search_syntax_' . $key)) . '</dd>';
        }
        return '<button type="button" class="evo-link-button search-filters__syntax" data-search-syntax aria-haspopup="dialog">' . hsc(lang('search_syntax')) . '</button>'
            . '<template><div class="search-syntax"><p>' . hsc(lang('search_simple_help')) . '</p><dl>' . $html . '</dl></div></template>';
    }
}
