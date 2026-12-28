<?php

require_once __DIR__ . '/../element_list.class.inc.php';
require_once __DIR__ . '/manager_sidebar.class.php';
require_once __DIR__ . '/manager_system_menu.class.php';
require_once __DIR__ . '/resource_icon.class.php';

/**
 * コマンドパレット（Ctrl+K。manager/media/script/command-palette.js）の候補。
 * リソース・エレメント・画面のうち、今の利用者が開けるものだけを返す（manager/frames/palette.php が使う）。
 *
 * - search(): 名前と ID で探す（本文は探さない）
 * - recent(): 最近開いた画面の控えから、今も開けるものを返す
 * - html(): 候補を HTML にする
 *
 * 候補の形: ['name' => 名前, 'note' => 右に添える文, 'aliases' => 名前と同じに扱う別名（リソースだけ）, 'key' => 名前の言語ファイルのキー（search() の画面だけ。モジュールの実行は名前のまま）, 'url' => URL, 'icon' => 画像の HTML, 'dimmed' => 薄く出すか, 'attributes' => リンクに足す属性]。
 * icon のほかはエスケープ前
 */
final class CommandPalette
{
    /** 一度に出す候補の数 */
    public const LIMIT = 30;

    /** 「最近開いたもの」に出す数 */
    public const RECENT_LIMIT = 10;

    /** 「最近開いたもの」で、リソースとして扱う画面（編集・概要・子リソースの一覧・下書き） */
    private const DOCUMENT_SCREENS = [27, 3, 120, 131];

    /** @return array[] 名前の一致の近い順 */
    public static function search(string $q): array
    {
        $terms = self::terms($q);
        if (!$terms) {
            return [];
        }
        $items = array_merge(self::findScreens($terms), self::findElements($q, $terms), self::findDocuments($q, $terms));
        foreach ($items as $i => $item) {
            $rank = self::rank($q, $item['name'], $item['id'] ?? null);
            foreach ($item['aliases'] ?? [] as $alias) {
                // メニュータイトル・エイリアスが同じものは、名前が同じものと並べる
                $rank = self::rank($q, $alias, null) === 1 ? min($rank, 1) : $rank;
            }
            if (isset($item['key'])) {
                $rank = min($rank, self::rank($q, $item['key'], null));
            }
            $items[$i]['order'] = [$rank, $i];
        }
        usort($items, static function (array $a, array $b): int {
            return $a['order'] <=> $b['order'];
        });
        return array_slice($items, 0, self::LIMIT);
    }

    /**
     * @param string $keys 開いた画面を新しい順にカンマでつないだもの。「画面の番号」か「画面の番号:ID」
     * @return array[]
     */
    public static function recent(string $keys): array
    {
        $opened = self::parseKeys($keys);
        $ids = [];
        foreach ($opened as [$action, $id]) {
            if ($id) {
                $ids[self::kindOf($action)][] = $id;
            }
        }
        $found = ['document' => empty($ids['document']) ? [] : self::documents('sc.id IN (' . implode(',', $ids['document']) . ')')];
        foreach (array_keys(EvoElementList::entrances()) as $type) {
            $found[$type] = empty($ids[$type]) ? [] : self::elements($type, 'id IN (' . implode(',', $ids[$type]) . ')');
        }
        $screens = array_filter(self::screens(), static function (array $screen): bool {
            // 押すと処理が動くもの（ロックの解除など）は、開いた画面として並べない
            return !isset($screen['attributes']['data-evo-post']);
        });

        $items = [];
        foreach ($opened as [$action, $id]) {
            $kind = $id ? self::kindOf($action) : '';
            $item = $found[$kind][$id] ?? null;
            if ($item === null && $kind === '') {
                $item = $screens[$id ? "{$action}:{$id}" : (string) $action] ?? null;
            }
            if ($item !== null) {
                $items[$item['url']] = $items[$item['url']] ?? $item;
            }
        }
        return array_slice(array_values($items), 0, self::RECENT_LIMIT);
    }

    /** 候補の HTML（role="listbox" の中身） */
    public static function html(array $items): string
    {
        $html = '';
        foreach ($items as $i => $item) {
            $attributes = '';
            foreach ($item['attributes'] ?? [] as $name => $value) {
                $attributes .= ' ' . $name . '="' . hsc($value) . '"';
            }
            $html .= '<a class="command-palette__item" role="option" aria-selected="false" tabindex="-1" id="commandPaletteItem' . $i . '" href="' . hsc($item['url']) . '"' . $attributes . '>'
                . '<span class="command-palette__icon" aria-hidden="true">' . $item['icon'] . '</span>'
                . '<span class="command-palette__name' . (empty($item['dimmed']) ? '' : ' unpublishedNode') . '">' . hsc($item['name']) . '</span>'
                . '<span class="command-palette__note">' . hsc($item['note']) . '</span></a>';
        }
        return $html;
    }

    /**
     * 名前の一致の近さ（小さいほど近い）。0: ID が同じ、1: 名前が同じ、2: 名前の先頭が同じ、3: 名前に含む、4: そのほか（語が分かれている・別の項目に含む）
     */
    public static function rank(string $q, string $name, ?int $id): int
    {
        $q = self::normalize($q);
        $name = self::normalize($name);
        if ($id !== null && $q === (string) $id) {
            return 0;
        }
        if ($name === $q) {
            return 1;
        }
        $position = mb_strpos($name, $q);
        return $position === false ? 4 : ($position === 0 ? 2 : 3);
    }

    /** @return string[] 空白で分けた語。すべてを含むものを探す */
    public static function terms(string $q): array
    {
        return preg_split('/[\s\x{3000}]+/u', mb_scrub($q), -1, PREG_SPLIT_NO_EMPTY);
    }

    /** @return array[] [画面の番号, ID（無ければ 0）] の並び */
    public static function parseKeys(string $keys): array
    {
        $opened = [];
        foreach (array_slice(explode(',', $keys), 0, 50) as $key) {
            if (preg_match('/\A(\d{1,5})(?::(\d{1,10}))?\z/', $key, $m)) {
                $opened[] = [(int) $m[1], (int) ($m[2] ?? 0)];
            }
        }
        return $opened;
    }

    /** 全角の英数字と空白を半角に、英字を小文字にし、続く空白を 1 つにする */
    private static function normalize(string $text): string
    {
        return trim((string) preg_replace('/\s+/u', ' ', mb_strtolower(mb_convert_kana(mb_scrub($text), 'as'))));
    }

    /** ID を持つ画面の番号の、対象の種類（document かエレメントの種類）。画面そのもの（モジュールの実行など）は空文字 */
    private static function kindOf(int $action): string
    {
        if (in_array($action, self::DOCUMENT_SCREENS, true)) {
            return 'document';
        }
        foreach (EvoElementTypes::listTypes() as $type) {
            if (EvoFormFlow::screen($type, 'edit') === $action) {
                return $type;
            }
        }
        return '';
    }

    private static function findScreens(array $terms): array
    {
        $screens = self::screens();
        foreach (self::screenKeys() as $screen => $key) {
            $screens[$screen]['key'] = $key;
        }
        return array_values(array_filter($screens, static function (array $screen) use ($terms): bool {
            // 「新規 チャンク」のように、右に添える文の「新規作成」でも探せるようにする
            $name = self::normalize($screen['name'] . ' ' . $screen['note'] . ' ' . $screen['key']);
            foreach ($terms as $term) {
                if (mb_strpos($name, self::normalize($term)) === false) {
                    return false;
                }
            }
            return true;
        }));
    }

    /**
     * screens() の名前を、言語ファイルのキーにしたもの。日本語の表示でも「file」などの英語で探すために使う。
     * 画面の表は名前を lang() で引いてから返すので、引く間だけ、文言をキーに替える
     *
     * @return array<string, string> screens() のキー => 言語ファイルのキー
     */
    private static function screenKeys(): array
    {
        global $_lang;
        $current = $_lang;
        $keys = array_keys($current);
        $_lang = array_combine($keys, $keys);
        try {
            return array_map(static function (array $screen): string {
                return $screen['name'];
            }, self::screens());
        } finally {
            $_lang = $current;
        }
    }

    private static function findElements(string $q, array $terms): array
    {
        $items = [];
        foreach (array_keys(EvoElementList::entrances()) as $type) {
            $name = EvoElementTypes::get($type)['name_field'];
            $items = array_merge($items, array_values(self::elements($type, self::matchCondition('id', [$name], $terms), self::orderBy('id', $name, [$name], $q) . ", {$name} ASC")));
        }
        return $items;
    }

    private static function findDocuments(string $q, array $terms): array
    {
        return array_values(self::documents(
            self::matchCondition('sc.id', ['sc.pagetitle', 'sc.longtitle', 'sc.menutitle', 'sc.alias'], $terms),
            self::orderBy('sc.id', 'sc.pagetitle', ['sc.pagetitle', 'sc.menutitle', 'sc.alias'], $q) . ', sc.editedon DESC, sc.id DESC'
        ));
    }

    /** どの語も、いずれかの項目に含むか、ID と同じ。全角の英数字は、そのままと半角にしたものの両方で探す */
    private static function matchCondition(string $idField, array $fields, array $terms): string
    {
        $conditions = [];
        foreach ($terms as $term) {
            $any = [];
            $half = self::normalize($term);
            foreach (array_unique([$term, $half]) as $variant) {
                foreach ($fields as $field) {
                    $any[] = "{$field} LIKE '" . EvoElementList::likePattern($variant) . "'";
                }
            }
            if (ctype_digit($half)) {
                $any[] = $idField . '=' . (int) $half;
            }
            $conditions[] = '(' . implode(' OR ', $any) . ')';
        }
        return implode(' AND ', $conditions);
    }

    /** 件数で切る前に、一致の近いものを先にする（search() と同じ順）。$sameFields は、入力と同じ値なら名前が同じものと並べる列 */
    private static function orderBy(string $idField, string $nameField, array $sameFields, string $q): string
    {
        $half = self::normalize($q);
        $same = $prefix = $contains = [];
        foreach (array_unique([trim($q), $half]) as $variant) {
            foreach ($sameFields as $field) {
                $same[] = "{$field}='" . db()->escape($variant) . "'";
            }
            $pattern = EvoElementList::likePattern($variant);
            $prefix[] = "{$nameField} LIKE '" . substr($pattern, 1) . "'";
            $contains[] = "{$nameField} LIKE '{$pattern}'";
        }
        return $idField . '=' . (ctype_digit($half) ? (int) $half : 0) . ' DESC'
            . ', (' . implode(' OR ', $same) . ') DESC'
            . ', (' . implode(' OR ', $prefix) . ') DESC'
            . ', (' . implode(' OR ', $contains) . ') DESC';
    }

    /** @return array<int, array> ID => 候補 */
    private static function elements(string $type, string $where, string $orderBy = 'id'): array
    {
        $definition = EvoElementTypes::get($type);
        $fields = ['id', "{$definition['name_field']} AS name"];
        if (isset($definition['inactive'])) {
            $fields[] = "{$definition['inactive']['field']} AS inactive";
        }
        $rs = db()->select(implode(', ', $fields), "[+prefix+]{$definition['table']}", $where, $orderBy, (string) self::LIMIT);
        $items = [];
        while ($row = db()->getRow($rs)) {
            $id = (int) $row['id'];
            $items[$id] = [
                'id' => $id,
                'name' => (string) $row['name'],
                'note' => lang($definition['title']) . " [{$id}]",
                'url' => EvoElementList::editUrl($type, $id),
                'icon' => self::icon((string) style("icons_{$definition['list']['icon']}")),
                'dimmed' => EvoElementList::isInactive($definition, $row),
            ];
        }
        return $items;
    }

    /**
     * 編集画面を開けるリソース（ゴミ箱の中を除く）。条件は ManagerAPI::documentEditorDenial() と同じ
     *
     * @return array<int, array> ID => 候補
     */
    private static function documents(string $where, string $orderBy = 'sc.id'): array
    {
        if (!manager()->can('document.view')) {
            return [];
        }
        // 同じ題名のリソースを見分けられるように、親の題名を添える。見られない親の題名は出さない
        $rs = db()->select(
            'sc.id, sc.pagetitle, sc.menutitle, sc.alias, sc.type, sc.isfolder, sc.contentType, sc.privateweb, sc.privatemgr, sc.published, sc.deleted, sc.pub_date, p.pagetitle AS parent_title',
            '[+prefix+]site_content sc LEFT JOIN [+prefix+]site_content p ON ' . implode(' AND ', array_merge(['p.id=sc.parent'], [manager()->visibleDocumentsCondition('p')])),
            implode(' AND ', array_merge([$where, 'sc.deleted=0'], [manager()->visibleDocumentsCondition('sc')])),
            $orderBy,
            (string) self::LIMIT
        );
        $screen = config('tree_page_click') == 3 || !manager()->can('document.edit') ? 3 : 27;
        $items = [];
        while ($row = db()->getRow($rs)) {
            $id = (int) $row['id'];
            $items[$id] = [
                'id' => $id,
                'name' => (string) $row['pagetitle'],
                'aliases' => [(string) $row['menutitle'], (string) $row['alias']],
                'note' => ((string) $row['parent_title'] === '' ? lang('resource') : $row['parent_title']) . " [{$id}]",
                'url' => EvoFormFlow::url(['a' => $screen, 'id' => $id]),
                'icon' => ResourceIcon::html($row),
                'dimmed' => ResourceIcon::isDimmed($row),
            ];
        }
        return $items;
    }

    /**
     * 開ける画面と新規作成。サイドバー・ヘッダーのメニューと同じ表から作る
     *
     * @return array[] 「画面の番号」（モジュールの実行は「112:ID」） => 候補
     */
    private static function screens(): array
    {
        $screens = [];
        $add = static function (string $key, string $name, string $icon, string $note, string $url = '', array $attributes = []) use (&$screens) {
            $screens[$key] = [
                'name' => $name,
                'note' => $note,
                'url' => $url === '' ? "index.php?a={$key}" : $url,
                'icon' => self::icon($icon),
                'attributes' => $attributes,
            ];
        };
        $file = static function (string $name): string {
            return manager_style_image_file("icons/{$name}.svg");
        };
        $screen = lang('command_palette_screen');
        $new = lang('command_palette_new');

        if (manager()->canCreateDocumentUnder(0)) {
            $add('4', lang('add_resource'), $file('document_add'), $new);
            $add('72', lang('add_weblink'), $file('weblink_add'), $new);
        }
        foreach (ManagerSidebar::resourceLinks() as $action => $label) {
            $add((string) $action, $label, $file('list'), $screen);
        }
        foreach (EvoElementList::entrances() as $type => $entrance) {
            $list = EvoElementTypes::get($type)['list'];
            $icon = (string) style("icons_{$list['icon']}");
            $add((string) $entrance['action'], $entrance['title'], $icon, $screen);
            if (EvoElementList::newUrl($type) !== null) {
                $add((string) EvoFormFlow::screen($type, 'new'), lang($list['new_label']), $icon, $new);
            }
        }
        if (manager()->canOpenRoute(143)) {
            $add('143', lang('categories'), $file('folder'), $screen);
        }
        foreach (ManagerSidebar::items() as $item) {
            if (isset($item['action'])) {
                $add((string) $item['action'], $item['label'], $file('folder'), $screen);
            }
        }
        if (manager()->canOpenRoute(71)) {
            $add('71', lang('search'), $file('search'), $screen);
        }
        if (manager()->canManageElement('module')) {
            $add('106', lang('module_management'), $file('module'), $screen);
            if (manager()->can('element.module.create')) {
                $add('107', lang('new_module'), $file('module'), $new);
            }
        }
        foreach (ManagerSidebar::modules() as $module) {
            $id = (int) $module['id'];
            $add("112:{$id}", (string) $module['name'], $file('module'), lang('module'), "index.php?a=112&id={$id}");
        }
        foreach (ManagerSystemMenu::groups() as $group) {
            foreach ($group['items'] as $item) {
                $add((string) $item['action'], $item['label'], $file('settings'), isset($item['attributes']['data-evo-post']) ? lang('command_palette_action') : $screen, $item['href'], $item['attributes']);
            }
        }
        foreach (ManagerSystemMenu::userItems() as $item) {
            $add((string) $item['action'], $item['label'], $file('user'), $screen, $item['href']);
        }
        return $screens;
    }

    private static function icon(string $src): string
    {
        return '<img src="' . hsc($src) . '" width="16" height="16" alt="">';
    }
}
