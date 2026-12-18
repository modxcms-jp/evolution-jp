<?php

require_once __DIR__ . '/element_properties_form.class.inc.php';

/**
 * エレメントの一覧の取得と描画の 1 か所（種類ごとの違いは EvoElementTypes の title・dim・list）。
 *
 * - rows($type): 1 種類の全件をカテゴリーと結合して取る
 * - renderType($type): 1 種類の一覧（カテゴリーごとの入れ子の ul）
 * - entrances(): 今の利用者が開ける種類ごとの一覧の画面（メニュー・ダッシュボードのアイコンが使う）
 *
 * 出力する値は、出す直前にこのクラスで hsc() する。
 * 状態を持たない静的クラス。
 */
final class EvoElementList
{
    /** 一覧の画面を並べる順（メニュー・ダッシュボード） */
    private const ENTRANCE_TYPES = ['template', 'tmplvar', 'chunk', 'snippet', 'plugin'];

    /**
     * 今の利用者が開ける種類ごとの一覧の画面（ENTRANCE_TYPES の順）。カテゴリー一覧（a=143）はメニューだけにあり、ここには含めない。
     * 開けるかは、入口と同じ manager()->canOpenRoute(<画面の番号>) で決める
     *
     * @return array[] キー（template・tmplvar・chunk・snippet・plugin）=> [
     *     'title' => 画面の名前（エスケープ前）, 'label' => メニューの項目名（「一覧」を付けない短い名前。エスケープ前）,
     *     'action' => 画面の番号, 'url' => URL（エスケープ前）,
     *     'icon' => ダッシュボードの画像のパス（manager/ からの相対。テーマに画像が無ければ共通の画像。エスケープ前）,
     * ]
     */
    public static function entrances(): array
    {
        $entrances = [];
        foreach (self::ENTRANCE_TYPES as $type) {
            $list = EvoElementTypes::get($type)['list'];
            $action = EvoFormFlow::screen($type, 'close');
            if (!manager()->canOpenRoute($action)) {
                continue;
            }
            $entrances[$type] = [
                'title' => lang($list['title']),
                'label' => lang(EvoElementTypes::get($type)['title']),
                'action' => $action,
                'url' => EvoFormFlow::closeUrl($type),
                // テーマが $_style で画像を指定していればそれを、無ければテーマか共通の画像（判定は manager_style_image_file()）
                'icon' => style("icons_{$list['icon']}_large")
                    ?: manager_style_image_file("icons/32x/{$list['icon']}.png"),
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
