<?php

require_once __DIR__ . '/element_properties_form.class.inc.php';

/**
 * エレメントの一覧の取得と描画の 1 か所（種類ごとの違いは EvoElementTypes の title・dim・list）。
 *
 * - rows($type): 1 種類の全件をカテゴリーと結合して取る
 * - renderType($type): 1 種類の一覧（カテゴリーごとの入れ子の ul）
 * - renderCategories(): 管理できる全種類をカテゴリー別に並べた一覧（ul の中身）
 * - entrances(): 今の利用者が開ける一覧の画面（メニュー・ダッシュボードのアイコンが使う）
 *
 * 出力する値は、出す直前にこのクラスで hsc() する。
 * 状態を持たない静的クラス。
 */
final class EvoElementList
{
    /** カテゴリー別の一覧で、同じカテゴリー・同じ名前の行を並べる種類の順（そのあとは id の順） */
    private const CATEGORY_TYPES = ['plugin', 'snippet', 'chunk', 'template', 'tmplvar', 'module'];

    /** 一覧の画面を並べる順（メニュー・ダッシュボード）。最後にエレメント一覧（キーは element） */
    private const ENTRANCE_TYPES = ['template', 'tmplvar', 'chunk', 'snippet', 'plugin'];

    /**
     * 今の利用者が開ける一覧の画面。並びは種類ごとの一覧（ENTRANCE_TYPES）・エレメント一覧。
     * 開けるかは、入口と同じ manager()->canOpenRoute(<画面の番号>) で決める
     *
     * @return array[] キー（template・tmplvar・chunk・snippet・plugin・element）=> [
     *     'title' => 画面の名前（エスケープ前）, 'label' => メニューの項目名（「一覧」を付けない短い名前。エスケープ前）,
     *     'action' => 画面の番号, 'url' => URL（エスケープ前）,
     *     'icon' => ダッシュボードの画像のパス（manager/ からの相対。テーマに画像が無ければ共通の画像。エスケープ前）,
     * ]
     */
    public static function entrances(): array
    {
        $screens = [];
        foreach (self::ENTRANCE_TYPES as $type) {
            $list = EvoElementTypes::get($type)['list'];
            $screens[$type] = [
                'kind' => $type,
                'title' => $list['title'],
                'label' => EvoElementTypes::get($type)['title'],
                'icon' => $list['icon'],
            ];
        }
        $screens['element'] = [
            'kind' => 'category',
            'title' => 'element_categories',
            'label' => 'element_categories',
            'icon' => 'elements',
        ];

        $entrances = [];
        foreach ($screens as $key => $screen) {
            $action = EvoFormFlow::screen($screen['kind'], 'close');
            if (!manager()->canOpenRoute($action)) {
                continue;
            }
            $entrances[$key] = [
                'title' => lang($screen['title']),
                'label' => lang($screen['label']),
                'action' => $action,
                'url' => EvoFormFlow::closeUrl($screen['kind']),
                // テーマが $_style で画像を指定していればそれを、無ければテーマか共通の画像（判定は manager_style_image_file()）
                'icon' => style("icons_{$screen['icon']}_large")
                    ?: manager_style_image_file("icons/32x/{$screen['icon']}.png"),
            ];
        }
        return $entrances;
    }

    /**
     * 1 種類の全件。カテゴリー名・（list.order）・名前・id の順
     *
     * 各行の列: id・name（名前の列の別名）・description・version・category（カテゴリー名。
     * 無ければ no_category の文言）・category_id（無ければ NULL）、dim の列、requires を書ける種類は manifest_path
     *
     * @return array[]
     */
    public static function rows(string $type): array
    {
        $definition = EvoElementTypes::get($type);
        if ($definition === null) {
            throw new InvalidArgumentException("Unknown element type: {$type}");
        }
        $noCategory = db()->escape(lang('no_category'));
        $fields = [
            'e.id',
            "e.{$definition['name_field']} AS name",
            'e.description',
            'e.version',
            "IF(c.category IS NULL, '{$noCategory}', c.category) AS category",
            'c.id AS category_id',
        ];
        if (isset($definition['dim'])) {
            $fields[] = "e.{$definition['dim']['field']}";
        }
        if (in_array('requires', $definition['manifest']['keys'], true)) {
            $fields[] = 'e.manifest_path';
        }
        $orderBy = ['category ASC'];
        $order = $definition['list']['order'] ?? null;
        if ($order !== null) {
            $orderBy[] = "e.{$order} ASC";
        }
        $orderBy[] = 'name ASC';
        $orderBy[] = 'e.id ASC';

        $rs = db()->select(
            implode(', ', $fields),
            "[+prefix+]{$definition['table']} e LEFT JOIN [+prefix+]categories c ON e.category = c.id",
            '',
            implode(', ', $orderBy)
        );
        $rows = [];
        while ($row = db()->getRow($rs)) {
            $rows[] = $row;
        }
        return $rows;
    }

    /**
     * 1 種類の一覧（カテゴリーごとの入れ子の ul）。行が無いときは no_results の文言
     */
    public static function renderType(string $type): string
    {
        $definition = EvoElementTypes::get($type);
        $rows = self::rows($type);
        if (!$rows) {
            return '<ul>' . lang('no_results') . '</ul>';
        }
        $showId = !empty($definition['list']['show_id']);
        $rlm = globalv('modx_textdir') === 'rtl' ? '&rlm;' : '';

        $output = '<ul>';
        $preCat = null;
        foreach ($rows as $row) {
            $category = hsc($row['category']);
            if ($preCat !== $category) {
                $output .= $preCat === null ? '' : '</ul>';
                $output .= '<li><strong>' . $category . '</strong><ul>';
                $preCat = $category;
            }
            $name = ($showId ? '[' . $row['id'] . '] ' : '') . hsc($row['name']);
            $class = self::dimClass($definition, $row);
            $output .= sprintf(
                '<li><span %s><a href="%s">%s</a>%s</span> %s</li>',
                $class === '' ? '' : 'class="' . $class . '"',
                hsc(self::editUrl($type, $row['id'])),
                $name,
                $rlm,
                element_version_html($row['version']) . element_description_html($row['description'])
                . EvoElementPropertiesForm::unsupportedBadge($row)
            );
        }
        return $output . '</ul></ul>';
    }

    /**
     * 管理できる全種類をカテゴリー別に並べた一覧（ul の中身。呼び出し側が ul で囲む）。
     * カテゴリー名の横の削除のリンクは、保存の権限（canSaveAnyElement()）があるときだけ
     */
    public static function renderCategories(): string
    {
        $items = [];
        foreach (self::CATEGORY_TYPES as $type) {
            if (!manager()->canManageElement($type)) {
                continue;
            }
            foreach (self::rows($type) as $row) {
                $row['type'] = $type;
                $items[] = $row;
            }
        }
        if (!$items) {
            return '';
        }

        $category = [];
        $name = [];
        $typeOrder = [];
        $ids = [];
        foreach ($items as $n => $item) {
            $category[$n] = $item['category'];
            $name[$n] = $item['name'];
            $typeOrder[$n] = array_search($item['type'], self::CATEGORY_TYPES, true);
            $ids[$n] = (int) $item['id'];
        }
        array_multisort(
            $category, SORT_ASC,
            $name, SORT_ASC,
            $typeOrder, SORT_ASC,
            $ids, SORT_ASC, SORT_NUMERIC,
            $items
        );

        $deletable = manager()->canSaveAnyElement();
        $output = '';
        $preCat = null;
        foreach ($items as $item) {
            if ($preCat !== $item['category']) {
                $output .= $preCat === null ? '' : '</ul>';
                $output .= '<li><strong>' . hsc($item['category']) . '</strong>';
                if ($deletable && $item['category_id'] !== null) {
                    $output .= sprintf(
                        ' (<a href="index.php?a=501&amp;catId=%d" data-evo-post data-evo-confirm="%s"'
                        . ' data-evo-confirm-title="%s">%s</a>)',
                        (int) $item['category_id'],
                        hsc(lang('confirm_delete_category')),
                        hsc(lang('delete_category')),
                        lang('delete_category')
                    );
                }
                $output .= '<ul>';
                $preCat = $item['category'];
            }
            $definition = EvoElementTypes::get($item['type']);
            $class = self::dimClass($definition, $item);
            $summary = element_version_html($item['version']) . element_description_html($item['description']);
            $output .= sprintf(
                '<li><span %s><a href="%s">%s</a></span> (%s)%s</li>',
                $class === '' ? '' : ' class="' . $class . '"',
                hsc(self::editUrl($item['type'], $item['id'])),
                hsc($item['name']),
                lang($definition['title']),
                trim($summary) !== '' ? ' - ' . $summary : ''
            );
        }
        return $output . '</ul>';
    }

    /** dim の条件に合う行の class。合わなければ（dim の無い種類も）空文字 */
    private static function dimClass(array $definition, array $row): string
    {
        $dim = $definition['dim'] ?? null;
        if ($dim === null || (string) ($row[$dim['field']] ?? '') !== $dim['value']) {
            return '';
        }
        return $dim['class'];
    }

    /** 編集画面の URL。エスケープ前の文字列 */
    private static function editUrl(string $type, $id): string
    {
        return EvoFormFlow::url(['id' => (int) $id, 'a' => EvoFormFlow::screen($type, 'edit')]);
    }
}
