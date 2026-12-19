<?php

/**
 * 一覧の行を選んで、まとめて操作するときの設定と、選んだ ID の受け取り。
 * 子リソースの一覧（a=120・121）とエレメントの一覧が、同じ文言・同じ上限・同じ受け取り方を使う。
 * 一覧の画面は options()・column() を DataTable に渡し、受ける側の processor は postedIds() で読む。
 * 決まりは assets/docs/data-table.md を正本にする。
 *
 * $name は行のチェックボックスの name（'batch[]'）。DB には触れない静的クラス。
 */
final class EvoListSelection
{
    /**
     * 全件の値を hidden で送ると、max_input_vars を超えたぶんを PHP が黙って切り捨てる。
     * 上限は ini の値から、フォームのほかの値（parent・csrf_token・送信ボタンなど）の余裕を引いた数
     */
    private const FORM_RESERVE = 50;

    /**
     * DataTable の options['selection'] に渡す配列
     *
     * @param int[] $ids この一覧の全ページ分の ID
     */
    public static function options(string $name, array $ids): array
    {
        return [
            'name' => $name,
            'ids' => $ids,
            'max' => max(0, (int) ini_get('max_input_vars') - self::FORM_RESERVE),
            'labels' => [
                'selected' => lang('data_table_selected'),
                'page' => lang('data_table_selected_page'),
                'all' => lang('data_table_select_all_in_list'),
                'allSelected' => lang('data_table_selected_all_in_list'),
                'clear' => lang('data_table_clear_selection'),
            ],
        ];
    }

    /**
     * 行の先頭に置くチェックボックスの列（key は checkbox。見出しは「すべて選択」のチェックボックス）。
     * 行のセルは、同じ name の input[type=checkbox] を value に ID を入れて出す
     */
    public static function column(string $name): array
    {
        return [
            'key' => 'checkbox',
            'label' => sprintf(
                '<input type="checkbox" data-select-all="%s" aria-label="%s">',
                hsc($name),
                hsc(lang('select_all'))
            ),
            'labelHtml' => true,
            'html' => true,
            'class' => 'is-shrink',
        ];
    }

    /**
     * POST で届いた ID（重複は除く）。一部だけを操作しないよう、空・配列でない・正の整数として読めない値が
     * 1 つでもあれば、全体を無かったことにして空の配列を返す（呼び出し側がエラーにする）
     *
     * @return int[]
     */
    public static function postedIds(string $name): array
    {
        $raw = postv(self::key($name));
        if (!is_array($raw) || !$raw) {
            return [];
        }
        $ids = [];
        foreach ($raw as $value) {
            $id = to_intvar($value);
            if (!$id) {
                return [];
            }
            if (!in_array($id, $ids, true)) {
                $ids[] = $id;
            }
        }
        return $ids;
    }

    // 'batch[]' => 'batch'（POST のキー）
    private static function key(string $name): string
    {
        return substr($name, -2) === '[]' ? substr($name, 0, -2) : $name;
    }
}
