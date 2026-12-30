<?php

require_once __DIR__ . '/element_properties_form.class.inc.php';
require_once __DIR__ . '/element_category.class.inc.php';
require_once __DIR__ . '/element_operation.class.inc.php';
require_once __DIR__ . '/controls/data_table.class.php';

/**
 * エレメントの一覧の状態・取得・表の列の 1 か所（種類ごとの違いは EvoElementTypes の title・inactive・list）。
 *
 * - filters(): 絞り込み（q・category）の読み方。links(): page・orderby・orderdir と、状態を引き継ぐ URL
 * - sortColumns() / orderBy(): 並べ替えの許可リストと ORDER BY（DB に触れない）
 * - ids() / rows(): 絞り込みに合う全件の id（件数は count($ids)）と、その種類の 1 ページ分の行（SQL で絞る）
 * - columns(): DataTable の列。categoryChoices(): カテゴリーの選択肢
 * - entrances(): 今の利用者が開ける種類ごとの一覧の画面（メニュー・ダッシュボードのアイコン・サイドバーのエレメントツリーが使う）
 *
 * 出力する値は、出す直前にこのクラスで hsc() する。
 * 状態を持たない静的クラス。
 */
final class EvoElementList
{
    /** 一覧の画面を並べる順（メニュー・ダッシュボード・エレメントツリー） */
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
                'icon' => self::icon($type),
            ];
        }
        return $entrances;
    }

    /** 新規作成の画面の URL（エスケープ前）。今の利用者に新規作成の権限が無ければ null */
    public static function newUrl(string $type): ?string
    {
        return evo()->hasPermission(self::definition($type)['permissions']['new'])
            ? EvoFormFlow::url(['a' => EvoFormFlow::screen($type, 'new')])
            : null;
    }

    /**
     * その種類だけの画面（プラグインの実行順など。EvoElementTypes の extra_actions）のうち、今の利用者が開けるもの
     *
     * @return array<int, array{label: string, url: string, modal: bool}> label と url はエスケープ前
     */
    public static function extraLinks(string $type): array
    {
        $links = [];
        foreach (self::definition($type)['list']['extra_actions'] ?? [] as $extra) {
            if (evo()->hasPermission($extra['permission'])) {
                $links[] = [
                    'label' => lang($extra['label']),
                    'url' => EvoFormFlow::url(['a' => $extra['action']]),
                    'modal' => $extra['modal'],
                ];
            }
        }
        return $links;
    }

    /**
     * 種類の画像のパス（ダッシュボードの大きいアイコン。一覧の行の小さいアイコンは style('icons_<名前>')）。
     * テーマが $_style で画像を指定していればそれを、無ければテーマか共通の画像（判定は manager_style_image_file()）
     */
    public static function icon(string $type): string
    {
        $icon = self::definition($type)['list']['icon'];
        return style("icons_{$icon}_large") ?: manager_style_image_file("icons/large/{$icon}.svg");
    }

    /**
     * 行のメニューの項目（編集・名前を変更・複製｜状態の切り替え・カテゴリーの変更｜削除）。今の利用者の権限で出せるものだけ。
     * 返す形は DocumentMenu::items() と同じ（key・text・icon・separator）。key は edit・rename・duplicate・操作の名前
     *
     * @param array[] $menuOperations 入れる操作。一覧の行は menuOperations()、エレメントツリーの行は EvoElementTypes::operations()
     * @param bool $renamable 「名前を変更」を入れるか（その場で名前を変えられるエレメントツリーの行だけ）
     * @return array[]
     */
    public static function menuItems(string $type, array $menuOperations, bool $renamable = false): array
    {
        $definition = self::definition($type);
        $entries = [['edit', 'edit', lang('edit'), style('icons_edit_document')]];
        if ($renamable && manager()->can("element.{$type}.save")) {
            $entries[] = ['edit', 'rename', lang('rename'), style('icons_rename')];
        }
        if (evo()->hasPermission($definition['permissions']['duplicate'])) {
            $entries[] = ['edit', 'duplicate', lang('duplicate'), style('icons_resource_duplicate')];
        }
        $operations = EvoElementOperation::available($type);
        foreach ($menuOperations as $name => $operation) {
            if (isset($operations[$name])) {
                $entries[] = [$name === 'delete' ? 'delete' : 'state', $name, lang($operation['label']), style($operation['icon'])];
            }
        }
        $items = [];
        $group = null;
        foreach ($entries as [$entryGroup, $key, $text, $icon]) {
            $items[] = ['key' => $key, 'text' => $text, 'icon' => $icon, 'separator' => $group !== null && $group !== $entryGroup];
            $group = $entryGroup;
        }
        return $items;
    }

    /** 一覧の行のメニューに入れる操作（カテゴリーの変更は帯だけ） */
    public static function menuOperations(string $type): array
    {
        return array_diff_key(EvoElementTypes::operations($type), ['category' => true]);
    }

    /**
     * 項目を隠す条件（項目のキー => 条件の並び。EvoContextMenu.applyState() の hide と同じ形）。
     * 行を使われていない状態（inactive）にする操作は、すでに使われていない行では隠し、戻す操作は使われている行で隠す
     *
     * @return array<string, array>
     */
    public static function menuHide(string $type): array
    {
        $inactive = self::definition($type)['inactive'] ?? null;
        $hide = [];
        foreach (self::menuOperations($type) as $name => $operation) {
            if ($inactive !== null && isset($operation['value'])) {
                $hide[$name] = [['inactive' => (string) $operation['value'] === $inactive['value']]];
            }
        }
        return $hide;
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
     * 向き（ASC・DESC）を書いていない最初の式が orderdir に従い、残りは向きを書いて順を決め切る。DB には触れない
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
        if (EvoElementTypes::hasTimestamps($type)) {
            $columns['editedon'] = ['e.editedon=0 ASC', 'e.editedon', 'name ASC', 'e.id ASC'];
        }
        return $columns;
    }

    /**
     * ORDER BY の中身。向き（ASC・DESC）を書いていない最初の式が orderdir に従う（editedon の「記録が無いものを最後に」は向きを書いた式で、昇順でも降順でも最後に回る）。orderby が許可リストに無い（空を含む）ときは既定の並び（カテゴリー名・list.order・名前・id）。
     * q が半角数字だけなら、id が一致した行を先頭にする。続けて、並べ替えの指定が無いときだけ、$nameMatch
     * （名前に検索語を含む条件の式。nameMatch() が作る。空なら付けない）に合う行を先にする。DB には触れない
     */
    public static function orderBy(string $type, string $orderby, string $orderdir, string $q = '', string $nameMatch = ''): string
    {
        $columns = self::sortColumns($type);
        $allowed = isset($columns[$orderby]);
        $expressions = $columns[$allowed ? $orderby : 'category'];
        foreach ($expressions as $i => $expression) {
            if (!preg_match('/ (ASC|DESC)$/', $expression)) {
                $expressions[$i] .= $allowed && $orderdir === 'desc' ? ' DESC' : ' ASC';
                break;
            }
        }
        if (!$allowed && $nameMatch !== '') {
            array_unshift($expressions, "({$nameMatch}) DESC");
        }
        if (ctype_digit($q)) {
            array_unshift($expressions, 'e.id=' . (int) $q . ' DESC');
        }
        return implode(', ', $expressions);
    }

    /** 今のリクエストの page・orderby・orderdir を読み、絞り込みを引き継ぐリンクを作る */
    public static function links(string $type, array $filters): DataTableLinks
    {
        $params = ['a' => EvoFormFlow::screen($type, 'close')] + self::filterParams($filters);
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

    /**
     * まとめて移す先のカテゴリーの選択肢。値（to_category）=> 文言。先頭は選んでいない状態（空文字）、
     * 続けて「カテゴリーなし」（0）と全カテゴリー（名前の順）。文言はエスケープ前
     *
     * @return array<int|string, string>
     */
    public static function categoryTargets(): array
    {
        $choices = ['' => lang('element_op_category_choose'), 0 => lang('no_category')];
        foreach (EvoElementCategory::rows([]) as $category) {
            $choices[$category['id']] = $category['name'];
        }
        return $choices;
    }

    /**
     * 絞り込みに合う全件の id（並びは付けない）。件数は count($ids)。
     * 「この一覧のすべてを選択」の値と、ページ送りの件数に使う
     *
     * @return int[]
     */
    public static function ids(string $type, array $filters): array
    {
        $rs = db()->select('e.id', self::from($type), self::where($type, $filters));
        $ids = [];
        while ($row = db()->getRow($rs)) {
            $ids[] = (int) $row['id'];
        }
        return $ids;
    }

    /**
     * 絞り込みに合う行のうち、並びの順で offset 件目から limit 件。limit が 0 なら全部（LIMIT を付けない）
     *
     * 各行の列: id・name（名前の列の別名）・description・version・category（カテゴリー名。
     * 無ければ no_category の文言）・category_id（無ければ NULL）、list.order の列（TV の rank）、
     * inactive の列（inactive の別名。値は定義の field の値）、timestamps のある種類は editedon、requires を書ける種類は manifest_path・body_source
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
        if (EvoElementTypes::hasTimestamps($type)) {
            $fields[] = 'e.editedon';
        }
        if (in_array('requires', $definition['manifest']['keys'], true)) {
            $fields[] = 'e.manifest_path';
            $fields[] = 'e.body_source';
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
     * 一覧へ戻る URL に足す今の状態（q・category・page・orderby・orderdir のうち値のあるもの）。
     * どれも型つきヘルパーと許可リストを通した値で、リクエストの値をそのまま返さない。page は頼まれた番号のままで、
     * 範囲を直すのは行き先の一覧の DataTablePager
     */
    public static function returnParams(string $type): array
    {
        // 一覧の定義が無い種類（モジュール）は、状態を持たない
        if (!isset(EvoElementTypes::get($type)['list'])) {
            return [];
        }
        $filters = self::filters();
        $links = self::links($type, $filters);
        $params = self::filterParams($filters);
        if ($links->page() >= 1) {
            $params['page'] = $links->page();
        }
        if ($links->orderby() !== '') {
            $params['orderby'] = $links->orderby();
            $params['orderdir'] = $links->orderdir();
        }
        return $params;
    }

    /** URL に載せる絞り込み（q・category のうち値のあるもの） */
    private static function filterParams(array $filters): array
    {
        $params = [];
        if ($filters['q'] !== '') {
            $params['q'] = $filters['q'];
        }
        if ($filters['category'] !== null) {
            $params['category'] = $filters['category'];
        }
        return $params;
    }

    /**
     * 削除などのあとの移動先（その種類の一覧。今の状態を引き継ぐ）。エスケープ前の文字列。
     * $refresh が真なら、プラグインの refresh（管理画面ごと読み直す）も付ける。<head> の出力が変わらない操作は付けない
     */
    public static function returnUrl(string $type, bool $refresh = true): string
    {
        return EvoFormFlow::closeUrl(
            $type,
            ($refresh ? EvoElementTypes::refreshQuery($type) : []) + self::returnParams($type)
        );
    }

    /**
     * 表の列の定義（DataTable）。ID・名前・カテゴリー・説明、TV は並べ替え順、プラグインとチャンクは状態、timestamps のある種類は右端に更新日時（editedon。0 は「-」）。
     * 名前の列は、行のメニューを開くアイコンのボタンと、名前のリンク（どちらも data-row-menu）。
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
                    $id = (int) $row['id'];
                    $label = hsc(lang('row_menu'));
                    $button = '<button type="button" data-row-menu="' . $id . '" aria-haspopup="menu" title="' . $label
                        . '" aria-label="' . $label . '"><img src="' . hsc(style("icons_{$definition['list']['icon']}")) . '" width="16" height="16" alt=""></button>';
                    $link = '<a href="' . hsc(self::editUrl($type, $id)) . '" data-row-menu="' . $id . '">' . hsc((string) $value) . '</a>';
                    return $button . (self::isInactive($definition, $row)
                        ? '<span class="' . hsc($definition['inactive']['class']) . '">' . $link . '</span>'
                        : $link);
                },
            ],
            ['key' => 'category', 'label' => lang('categories'), 'sort' => 'category'],
            [
                'key' => 'description',
                'label' => lang('description'),
                'html' => true,
                'format' => function ($value, array $row) {
                    return element_version_html($row['version']) . element_description_html($row['description'])
                        . EvoElementPropertiesForm::unsupportedBadge($row) . EvoElementPropertiesForm::bodySourceBadge($row);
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
                'sortFirst' => $inactive['value'] === '1' ? 'desc' : 'asc', // 無効・非公開が最初のクリックで先頭に来る向き
                'format' => function ($value, array $row) use ($definition, $inactive) {
                    return self::isInactive($definition, $row) ? lang($inactive['label']) : '';
                },
            ];
        }
        if (EvoElementTypes::hasTimestamps($type)) {
            $columns[] = [
                'key' => 'editedon',
                'label' => lang('editedon'),
                'sort' => 'editedon',
                'class' => 'is-shrink',
                'sortFirst' => 'desc',
                'html' => true,
                'format' => function ($value) {
                    return (int) $value ? '<span class="nowrap">' . hsc(evo()->toDateFormat((int) $value)) . '</span>' : '-';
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

    /** 名前に検索語を含む条件の式（orderBy() の $nameMatch に渡す）。検索語が無ければ空文字 */
    public static function nameMatch(string $type, string $q): string
    {
        if ($q === '') {
            return '';
        }
        return 'e.' . self::definition($type)['name_field'] . " LIKE '" . self::likePattern($q) . "'";
    }

    /** LIKE のパターン（前後に % を付けた、DB へ渡せる形）。%・_・\ は無害化してから db()->escape() を通す */
    public static function likePattern(string $q): string
    {
        return '%' . db()->escape(addcslashes($q, '\\%_')) . '%';
    }

    /**
     * WHERE の中身（絞り込みが無ければ空文字）。検索語の LIKE の %・_・\ は無害化してから、DB へ渡す直前に db()->escape() を通す。
     * 半角数字だけの検索語は id の一致も探す。カテゴリーなしは、カテゴリーの行が無いもの（存在しない id を含む）
     */
    private static function where(string $type, array $filters): string
    {
        $conditions = [];
        if ($filters['q'] !== '') {
            $like = self::likePattern($filters['q']);
            $search = [self::nameMatch($type, $filters['q']), "e.description LIKE '{$like}'"];
            foreach (EvoElementTypes::contentFields($type) as $field) {
                $search[] = "e.{$field} LIKE '{$like}'";
            }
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

    /** 表の行（tr）に付ける属性。行のメニューが読む data-title（確認の文の名前）と data-inactive（使われていないとき 1） */
    public static function rowAttributes(string $type, array $row): array
    {
        return [
            'data-title' => (string) $row['name'],
            'data-inactive' => self::isInactive(self::definition($type), $row) ? 1 : 0,
        ];
    }

    /** 行が inactive の条件に合う（使われていない）か。inactive の無い種類は常に false */
    public static function isInactive(array $definition, array $row): bool
    {
        $inactive = $definition['inactive'] ?? null;
        return $inactive !== null && (string) ($row['inactive'] ?? '') === $inactive['value'];
    }

    /** 編集画面の URL。エスケープ前の文字列 */
    public static function editUrl(string $type, $id): string
    {
        return EvoFormFlow::url(['id' => (int) $id, 'a' => EvoFormFlow::screen($type, 'edit')]);
    }
}
