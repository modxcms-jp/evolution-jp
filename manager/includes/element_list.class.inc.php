<?php

require_once __DIR__ . '/element_properties_form.class.inc.php';
require_once __DIR__ . '/element_category.class.inc.php';

/**
 * エレメントの一覧の状態・取得・表の列の 1 か所（種類ごとの違いは EvoElementTypes の title・inactive・list）。
 *
 * - filters(): 絞り込み（q・category）の読み方。links(): page・orderby・orderdir と、状態を引き継ぐ URL
 * - sortColumns() / orderBy(): 並べ替えの許可リストと ORDER BY（DB に触れない）
 * - count() / rows(): 絞り込みに合う件数と、その種類の 1 ページ分の行（SQL で絞る）
 * - columns(): DataTable の列。categoryChoices(): カテゴリーの選択肢
 * - entrances(): 今の利用者が開ける種類ごとの一覧の画面（メニュー・ダッシュボードのアイコンが使う）
 *
 * 出力する値は、出す直前にこのクラスで hsc() する。
 * 状態を持たない静的クラス。
 */
final class EvoElementList
{
    /** 一覧の画面を並べる順（メニュー・ダッシュボード） */
    private const ENTRANCE_TYPES = ['template', 'tmplvar', 'chunk', 'snippet', 'plugin'];

    /** 検索語の長さの上限（子リソースの一覧の ChildDocumentListState::KEYWORD_MAX_LENGTH と同じ） */
    public const KEYWORD_MAX_LENGTH = 100;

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
     * 一覧の状態のうち、絞り込み（q・category）を今のリクエストから読む。page・orderby・orderdir は links() が読む
     *
     * @return array ['q' => 検索語（KEYWORD_MAX_LENGTH 文字まで。無ければ空文字）, 'category' => カテゴリーの絞り込み
     *     （null: すべて、0: カテゴリーなし、1 以上: その id）]
     */
    public static function filters(): array
    {
        return [
            'q' => mb_substr(get_strvar('q'), 0, self::KEYWORD_MAX_LENGTH),
            'category' => get_uintvar('category'),
        ];
    }

    /**
     * 並べ替えのキー（URL の orderby の許可リスト）=> ORDER BY の式の並び。
     * 先頭の式だけが orderdir に従い、残りは昇順で順を決め切る。DB には触れない
     *
     * @return array<string, string[]>
     */
    public static function sortColumns(string $type): array
    {
        $definition = self::definition($type);
        $order = $definition['list']['order'] ?? null;
        $tail = ['name ASC', 'e.id ASC'];
        $columns = [
            'id' => ['e.id'],
            'name' => ['name', 'e.id ASC'],
            'category' => array_merge(['category'], $order !== null ? ["e.{$order['field']} ASC"] : [], $tail),
        ];
        if ($order !== null) {
            $columns[$order['field']] = array_merge(["e.{$order['field']}"], $tail);
        }
        if (isset($definition['inactive'])) {
            $columns['status'] = array_merge(["e.{$definition['inactive']['field']}"], $tail);
        }
        return $columns;
    }

    /**
     * ORDER BY の中身。orderby が許可リストに無い（空を含む）ときは既定の並び（カテゴリー名・list.order・名前・id）。
     * q が半角数字だけなら、id が一致した行を先頭にする。DB には触れない
     */
    public static function orderBy(string $type, string $orderby, string $orderdir, string $q = ''): string
    {
        $columns = self::sortColumns($type);
        if (isset($columns[$orderby])) {
            $expressions = $columns[$orderby];
            $expressions[0] .= $orderdir === 'desc' ? ' DESC' : ' ASC';
        } else {
            $expressions = ['category ASC'];
            $order = self::definition($type)['list']['order'] ?? null;
            if ($order !== null) {
                $expressions[] = "e.{$order['field']} ASC";
            }
            $expressions[] = 'name ASC';
            $expressions[] = 'e.id ASC';
        }
        if (ctype_digit($q)) {
            array_unshift($expressions, 'e.id=' . (int) $q . ' DESC');
        }
        return implode(', ', $expressions);
    }

    /** 今のリクエストの page・orderby・orderdir を読み、絞り込みを引き継ぐリンクを作る */
    public static function links(string $type, array $filters): DataTableLinks
    {
        $params = ['a' => EvoFormFlow::screen($type, 'close')];
        if ($filters['q'] !== '') {
            $params['q'] = $filters['q'];
        }
        if ($filters['category'] !== null) {
            $params['category'] = $filters['category'];
        }
        return DataTableLinks::fromRequest('index.php', $params, array_keys(self::sortColumns($type)));
    }

    /**
     * カテゴリーの選択肢。値（URL の category）=> 文言。先頭に「すべて」（空文字）と「カテゴリーなし」（0）、
     * 続けて全カテゴリー（名前の順）にその種類の件数を添える。文言はエスケープ前
     *
     * @return array<int|string, string>
     */
    public static function categoryChoices(string $type): array
    {
        $choices = ['' => lang('element_list_category_all'), 0 => lang('no_category')];
        foreach (EvoElementCategory::rows([$type]) as $category) {
            $choices[$category['id']] = sprintf('%s (%d)', $category['name'], $category['counts'][$type]);
        }
        return $choices;
    }

    /** 絞り込みに合う件数 */
    public static function count(string $type, array $filters): int
    {
        return (int) db()->getValue(db()->select('COUNT(*)', self::from($type), self::where($type, $filters)));
    }

    /**
     * 絞り込みに合う行のうち、並びの順で offset 件目から limit 件。limit が 0 なら全部（LIMIT を付けない）
     *
     * 各行の列: id・name（名前の列の別名）・description・version・category（カテゴリー名。
     * 無ければ no_category の文言）・category_id（無ければ NULL）、list.order の列（TV の rank）、
     * inactive の列（inactive の別名。値は定義の field の値）、requires を書ける種類は manifest_path
     *
     * @return array[]
     */
    public static function rows(string $type, array $filters, string $orderBy, int $offset, int $limit): array
    {
        $definition = self::definition($type);
        $noCategory = db()->escape(lang('no_category'));
        $fields = [
            'e.id',
            "e.{$definition['name_field']} AS name",
            'e.description',
            'e.version',
            "IF(c.category IS NULL, '{$noCategory}', c.category) AS category",
            'c.id AS category_id',
        ];
        if (isset($definition['list']['order'])) {
            $fields[] = "e.{$definition['list']['order']['field']}";
        }
        if (isset($definition['inactive'])) {
            $fields[] = "e.{$definition['inactive']['field']} AS inactive";
        }
        if (in_array('requires', $definition['manifest']['keys'], true)) {
            $fields[] = 'e.manifest_path';
        }
        $rs = db()->select(
            implode(', ', $fields),
            self::from($type),
            self::where($type, $filters),
            $orderBy,
            $limit > 0 ? sprintf('%d,%d', max(0, $offset), $limit) : ''
        );
        $rows = [];
        while ($row = db()->getRow($rs)) {
            $rows[] = $row;
        }
        return $rows;
    }

    /**
     * 表の列の定義（DataTable）。ID・名前・カテゴリー・説明、TV は並べ替え順、プラグインとチャンクは状態の列が続く。
     * 見出しの sort は sortColumns() のキーと同じ
     */
    public static function columns(string $type): array
    {
        $definition = self::definition($type);
        $columns = [
            ['key' => 'id', 'label' => lang('id'), 'sort' => 'id', 'class' => 'is-shrink'],
            [
                'key' => 'name',
                'label' => lang('name'),
                'sort' => 'name',
                'html' => true,
                'format' => function ($value, array $row) use ($type, $definition) {
                    $link = '<a href="' . hsc(self::editUrl($type, $row['id'])) . '">' . hsc((string) $value) . '</a>';
                    $class = self::inactiveClass($definition, $row);
                    return $class === '' ? $link : '<span class="' . hsc($class) . '">' . $link . '</span>';
                },
            ],
            ['key' => 'category', 'label' => lang('categories'), 'sort' => 'category'],
            [
                'key' => 'description',
                'label' => lang('description'),
                'html' => true,
                'format' => function ($value, array $row) {
                    return element_version_html($row['version']) . element_description_html($row['description'])
                        . EvoElementPropertiesForm::unsupportedBadge($row);
                },
            ],
        ];
        $order = $definition['list']['order'] ?? null;
        if ($order !== null) {
            $columns[] = [
                'key' => $order['field'],
                'label' => lang($order['label']),
                'sort' => $order['field'],
                'class' => 'is-shrink is-center',
            ];
        }
        $inactive = $definition['inactive'] ?? null;
        if ($inactive !== null) {
            $columns[] = [
                'key' => 'inactive',
                'label' => lang('element_list_status'),
                'sort' => 'status',
                'class' => 'is-shrink',
                'format' => function ($value) use ($inactive) {
                    return (string) $value === $inactive['value'] ? lang($inactive['label']) : '';
                },
            ];
        }
        return $columns;
    }

    private static function definition(string $type): array
    {
        $definition = EvoElementTypes::get($type);
        if ($definition === null || !isset($definition['list'])) {
            throw new InvalidArgumentException("Unknown element type: {$type}");
        }
        return $definition;
    }

    private static function from(string $type): string
    {
        return '[+prefix+]' . self::definition($type)['table'] . ' e LEFT JOIN [+prefix+]categories c ON e.category = c.id';
    }

    /**
     * WHERE の中身（絞り込みが無ければ空文字）。検索語の LIKE の %・_・\ は無害化してから、DB へ渡す直前に db()->escape() を通す。
     * 半角数字だけの検索語は id の一致も探す。カテゴリーなしは、カテゴリーの行が無いもの（存在しない id を含む）
     */
    private static function where(string $type, array $filters): string
    {
        $definition = self::definition($type);
        $conditions = [];
        if ($filters['q'] !== '') {
            $like = db()->escape(addcslashes($filters['q'], '\\%_'));
            $search = [
                "e.{$definition['name_field']} LIKE '%{$like}%'",
                "e.description LIKE '%{$like}%'",
            ];
            if (ctype_digit($filters['q'])) {
                $search[] = 'e.id=' . (int) $filters['q'];
            }
            $conditions[] = '(' . implode(' OR ', $search) . ')';
        }
        if ($filters['category'] === 0) {
            $conditions[] = 'c.id IS NULL';
        } elseif ($filters['category'] !== null) {
            $conditions[] = 'e.category=' . (int) $filters['category'];
        }
        return implode(' AND ', $conditions);
    }

    /** inactive の条件に合う行の class。合わなければ（inactive の無い種類も）空文字 */
    private static function inactiveClass(array $definition, array $row): string
    {
        $inactive = $definition['inactive'] ?? null;
        if ($inactive === null || (string) ($row['inactive'] ?? '') !== $inactive['value']) {
            return '';
        }
        return $inactive['class'];
    }

    /** 編集画面の URL。エスケープ前の文字列 */
    private static function editUrl(string $type, $id): string
    {
        return EvoFormFlow::url(['id' => (int) $id, 'a' => EvoFormFlow::screen($type, 'edit')]);
    }
}
