<?php

/**
 * リソースツリーの見え方の知識: 並べ方、文書の行の見た目・位置を決める値、ゴミ箱。行の HTML は ResourceTreeView。
 * ツリーの描画（tree.php・nodes.php・ResourceTreeView）と、保存のあとにツリーを読み直すかの判定（save_resource.processor.php）が使う。
 */
final class ResourceTree
{
    /** ツリーの並べ替えに使える列と、「並べ替え」の小窓に出す名前（言語のキー） */
    private const SORT_COLUMNS = [
        'isfolder' => 'folder',
        'pagetitle' => 'pagetitle',
        'id' => 'id',
        'menuindex' => 'resource_opt_menu_index',
        'createdon' => 'createdon',
        'editedon' => 'editedon',
    ];

    /**
     * ツリーに出ない site_content の列（ResourceTreeView・tree.php・resource-tree.js が読まない）。
     * ここに無い列は、ツリーに出るものとして扱う（知らない列が変わったら読み直す側に倒す）。
     * 場面によって出る列は nodeState() が戻す: content はウェブリンクのリンク先、editedon はツリーの名前にしているとき。
     * editedon が並びに効く分は、列の値ではなく兄弟の順（nodeState() の siblings）で見る
     */
    private const UNSHOWN_COLUMNS = [
        'longtitle', 'description', 'link_attributes', 'introtext', 'content',
        'richtext', 'template', 'searchable', 'cacheable', 'donthit', 'content_dispo',
        'createdby', 'editedby', 'deletedby', 'publishedby',
        'editedon',
    ];

    /** 日付を名前にできる列（設定 resource_tree_node_name） */
    private const DATE_FIELDS = ['createdon', 'editedon', 'publishedon', 'pub_date', 'unpub_date'];

    /** ツリーの名前に日付を出す設定か（日付は、ツリーの「名前を変更」では変えられない） */
    public static function namesByDate(): bool
    {
        return in_array(config('resource_tree_node_name'), self::DATE_FIELDS, true);
    }

    /**
     * ツリーの「名前を変更」で変える列（pagetitle・menutitle・alias）。ツリーに出ている名前（ResourceTreeView の nodeTitle()）の元の列で、
     * メニュータイトルが空の行は、出ている題名のほうを変える。日付を出す設定では null
     *
     * @param array $row site_content の行（menutitle を使う）
     */
    public static function renameField(array $row): ?string
    {
        if (self::namesByDate()) {
            return null;
        }
        $source = config('resource_tree_node_name');
        if ($source === 'alias' || ($source === 'menutitle' && $row['menutitle'])) {
            return $source;
        }
        return 'pagetitle';
    }

    /**
     * ツリーの並び（「列 向き」。例: menuindex ASC）。セッションの選択、無ければ既定の設定。選択肢に無い列は menuindex。
     * ツリーの根の印（ResourceTreeView::rootMark() の data-sort）に出し、行の間に落とす処理（a=146）が、画面とサーバーで同じかを確かめる
     */
    public static function sortKey(): string
    {
        $sortby = sessionv('tree_sortby', config('resource_tree_sortby_default', 'menuindex'));
        if (!isset(self::SORT_COLUMNS[$sortby])) {
            $sortby = 'menuindex';
        }
        $sortdir = sessionv('tree_sortdir', 'asc');
        return $sortby . (is_string($sortdir) && strtoupper($sortdir) === 'DESC' ? ' DESC' : ' ASC');
    }

    /** 「並べ替え」の小窓の選択肢（列 => 画面に出す名前） */
    public static function sortOptions(): array
    {
        return array_map('lang', self::SORT_COLUMNS);
    }

    /** ツリーの ORDER BY（site_content の別名は sc） */
    public static function orderBy(): string
    {
        $sort = self::sortKey();
        $orderby = 'sc.' . $sort;

        // Folder sorting gets special setup ;) Add menuindex and pagetitle
        if (strpos($sort, 'isfolder ') === 0) {
            $orderby .= ', sc.menuindex ASC';
        }
        // 続きの読み込み（LIMIT）で順序が揺れないよう、一意なキーで並びを確定させる
        return $orderby . ', sc.editedon DESC, sc.id ASC';
    }

    /** ゴミ箱の件数（削除済みのリソースの数） */
    public static function trashCount(): int
    {
        return (int)db()->getValue(db()->select('COUNT(id)', '[+prefix+]site_content', 'deleted=1'));
    }

    /**
     * 削除済みのリソースをツリーに出すか。設定 resource_tree_show_deleted_default が有効ならいつも、
     * そうでなければゴミ箱のボタンで開いている間（セッション tree_trash_open。ログアウトまで覚える）だけ
     */
    public static function showsDeleted(): bool
    {
        return config('resource_tree_show_deleted_default') || sessionv('tree_trash_open');
    }

    /**
     * 文書 $id の、ツリーでの見た目と位置を決める値。保存の前後でこれが同じなら、ツリーを読み直さなくてよい。
     * - row: ツリーに出ない列を除いた site_content の行
     * - groups: 文書グループ
     * - siblings: 同じ親の文書の ID を、ツリーの並べ方（orderBy()）で並べたもの。
     *   並べ替えの値が同じ兄弟は editedon の新しい順になるので、保存で位置が動いたかはこの順で分かる
     */
    public static function nodeState(int $id): array
    {
        $row = db()->getRow(db()->select('*', '[+prefix+]site_content', 'id=' . $id));
        if (!$row) {
            return [];
        }
        $shown = [config('resource_tree_node_name')];
        if ($row['type'] === 'reference') {
            $shown[] = 'content';
        }

        return [
            'row' => array_diff_key($row, array_flip(array_diff(self::UNSHOWN_COLUMNS, $shown))),
            'groups' => manager()->currentDocumentGroupIds($id),
            'siblings' => db()->getColumn('id', db()->select(
                'sc.id',
                '[+prefix+]site_content AS sc',
                'sc.parent=' . (int)$row['parent'],
                self::orderBy()
            )),
        ];
    }
}
