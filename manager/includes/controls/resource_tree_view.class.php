<?php

/**
 * リソースツリーの行を問い合わせて HTML にする（manager/frames/nodes.php が使う）。並びと見え方の決まりは ResourceTree
 */
final class ResourceTreeView
{
    /** 日付を名前にできる列（設定 resource_tree_node_name） */
    private const DATE_FIELDS = ['createdon', 'editedon', 'publishedon', 'pub_date', 'unpub_date'];

    /** コンテントタイプごとのアイコン（$_style の名前）。画像のほかは、限定公開のとき _secure の付くほうを使う */
    private const ICONS = [
        'application/rss+xml' => 'tree_page_rss',
        'application/pdf' => 'tree_page_pdf',
        'application/vnd.ms-word' => 'tree_page_word',
        'application/vnd.ms-excel' => 'tree_page_excel',
        'text/css' => 'tree_page_css',
        'text/html' => 'tree_page_html',
        'text/xml' => 'tree_page_xml',
        'text/javascript' => 'tree_page_js',
    ];
    private const IMAGE_ICONS = [
        'image/gif' => 'tree_page_gif',
        'image/jpg' => 'tree_page_jpg',
        'image/png' => 'tree_page_png',
    ];

    /** 開いているフォルダーの行の、子が入る場所。プラグインに閉じた HTML を渡したあとで、子の行に置き換える */
    private const CHILDREN_MARK = '<!--tree-children-->';

    private const FROM = '[+prefix+]site_content AS sc'
        . " LEFT JOIN [+prefix+]site_revision rev on rev.elmid = sc.id AND (rev.status='draft' OR rev.status='standby') AND rev.element='resource'";

    /** @var int 1: すべて展開、2: $opened のフォルダーを開く、0: 開かない */
    private $expandAll;
    /** @var int[] 開いているフォルダーの ID */
    private $opened;
    /** @var array<int, int> 「残り N 件を表示」で続きまで出していた親の ID と、その件数 */
    private $shownRows;
    /** @var int[] すべて展開で開いたフォルダーの ID */
    private $expanded = [];

    public function __construct(int $expandAll = 0, array $opened = [], array $shownRows = [])
    {
        $this->expandAll = $expandAll;
        $this->opened = $opened;
        $this->shownRows = $shownRows;
    }

    /** $parent の子の行。$indent は $parent の深さ（根は 1） */
    public function children(int $parent, int $indent): string
    {
        $where = $this->childrenWhere($parent);
        $limit = $this->limit($parent);
        if ($limit === 0) {
            return $this->rows($this->select('isfolder=1 AND ' . $where, '', true), $indent);
        }
        $result = $this->select($where);
        $count = db()->count($result);
        if ($limit === null || $count <= $limit) {
            return $count ? $this->rows($result, $indent) : $this->emptyRow();
        }

        $output = $this->rows($this->select('isfolder=1 AND ' . $where), $indent);
        // フォルダーとページの境目の印。ここをまたぐと番号の順と画面の並びが合わないので、tree.js はそれぞれの中だけで並べ替えさせる
        $output .= '<span hidden data-tree-split></span>';
        return $output . (empty($this->shownRows[$parent])
            ? $this->moreRow($indent, $parent, 0, $this->countPages($parent))
            : $this->more($parent, $indent, 0, $this->shownRows[$parent]));
    }

    /** 件数超過で省略したページの続きを $offset 件目から返す。$length はその件数（省略時は limit_by_container） */
    public function more(int $parent, int $indent, int $offset, ?int $length = null): string
    {
        $limit = (int)config('limit_by_container');
        if ($parent === 0 || $limit <= 0) {
            return '';
        }
        $limit = $length ?? $limit;
        $remaining = $this->countPages($parent) - $offset - $limit;
        $result = $this->select($this->pagesWhere($parent), sprintf('%d,%d', $offset, $limit));
        return $this->rows($result, $indent)
            . $this->moreRow($indent, $parent, $offset + db()->count($result), $remaining);
    }

    /** すべて展開で開いたフォルダーの ID。tree.js の expandTree() が開閉状態（openedArray）に入れて保存する */
    public function expandedMark(): string
    {
        return $this->expandAll === 1
            ? sprintf('<span hidden data-tree-opened="%s"></span>', implode(',', $this->expanded))
            : '';
    }

    /**
     * ツリーの根に付ける、並びとゴミ箱の件数の印。
     * tree.js は、menuindex の順のときだけ行の間に落とせるようにし、根を描き直すたびにゴミ箱のボタンと帯を合わせる
     */
    public static function rootMarks(int $trashCount): string
    {
        return sprintf('<span id="treeSortState" hidden data-sort="%s"></span>', hsc(ResourceTree::sortKey()))
            . ($trashCount > 0 ? sprintf('<span id="binFull" hidden data-count="%d"></span>', $trashCount) : '');
    }

    /** ページを省略し始める件数。null: 省略しない、0: フォルダーだけを出す */
    private function limit(int $parent): ?int
    {
        $limit = config('limit_by_container');
        return $parent === 0 || $limit === '' || config('tree_page_click') == 27 ? null : (int)$limit;
    }

    /** $withChildFolders: 子のフォルダーの有無（has_child_folders）も取る。フォルダーだけを出すときの、開閉のアイコンに使う */
    private function select(string $where, string $limit = '', bool $withChildFolders = false)
    {
        $access = manager()->documentAccessCondition('sc');
        evo()->loadExtension('REVISION');
        $fields = [
            'DISTINCT sc.id,pagetitle,menutitle,parent,isfolder,published,deleted',
            'type,menuindex,hidemenu,alias,contentType,privateweb,privatemgr',
            $access === '' ? '1 AS has_access' : sprintf('IF(%s, 1, 0) AS has_access', $access),
            'rev.status AS status',
            // 予約の採用に失敗した下書きかどうか（status は素の列のまま。式にすると ONLY_FULL_GROUP_BY で DISTINCT の ORDER BY が通らない）
            REVISION::failedSelectExpr('sc'),
            // 右クリックメニューの確認に出す、操作に巻き込まれる子の有無を行ごとに 1 回の問い合わせで取る。
            // 条件の正本は DocAPI: 削除（ゴミ箱に無いリソース）では削除していない子（idsWithLiveChildren()）、
            // 完全に削除（ゴミ箱のリソース）ではすべての子（idsWithChildren()）
            $this->childExists("AND (sc.deleted='1' OR ch.deleted='0')") . ' AS has_affected_children',
            // ツリーに出る子の有無。無いフォルダーは、開閉のアイコンの無い行にする
            $this->childExists($this->visibleCondition('ch')) . ' AS has_children',
        ];
        if ($withChildFolders) {
            $fields[] = $this->childExists('AND ch.isfolder=1 ' . $this->visibleCondition('ch')) . ' AS has_child_folders';
        }
        // ノード名を日付にするときは、ツリーの行の問い合わせで日付も取る（文書ごとに getDocumentObject() を呼ばない）
        $nameField = config('resource_tree_node_name');
        if (in_array($nameField, self::DATE_FIELDS, true)) {
            $fields[] = sprintf('sc.%s AS node_date', $nameField);
        }
        return db()->select($fields, self::FROM, $where, ResourceTree::orderBy(), $limit);
    }

    /** 行（sc）の子（ch）の中に、条件に合うものがあるかを返す SQL の式 */
    private function childExists(string $condition): string
    {
        return sprintf(
            'EXISTS(SELECT 1 FROM %s AS ch WHERE ch.parent=sc.id %s)',
            db()->getFullTableName('site_content'),
            $condition
        );
    }

    private function childrenWhere(int $parent): string
    {
        return sprintf("parent='%d' %s GROUP BY sc.id,rev.status", $parent, $this->visibleCondition());
    }

    /** 省略の対象になる、フォルダーでない子。表示を許可されたリソースだけに絞る（rows() の isContainAllowed() と同じ判定になる） */
    private function pagesWhere(int $parent): string
    {
        $allowed = manager()->allowedDocsCondition('sc');
        return 'isfolder=0 AND ' . ($allowed === '' ? '' : $allowed . ' AND ') . $this->childrenWhere($parent);
    }

    private function countPages(int $parent): int
    {
        return db()->count(db()->select('sc.id', self::FROM, $this->pagesWhere($parent)));
    }

    /**
     * ツリーに表示するリソースだけに絞る条件
     * 文書グループで絞らない利用者と tree_show_protected が有効なときは権限では絞らない
     * （判定は ManagerAPI::documentAccessCondition()。tree_show_protected は表示だけの設定で、
     * 開けない文書は has_access=0 の印つきで出す）。削除済みは ResourceTree::showsDeleted() のときだけ含める
     */
    private function visibleCondition(string $alias = 'sc'): string
    {
        $access = config('tree_show_protected') ? '' : manager()->documentAccessCondition($alias);
        return ($access === '' ? '' : 'AND ' . $access) . (ResourceTree::showsDeleted() ? '' : " AND {$alias}.deleted=0");
    }

    private function rows($result, int $indent): string
    {
        $output = '';
        while ($row = db()->getRow($result)) {
            $id = $row['id'];
            if (!manager()->isContainAllowed($id)) {
                continue;
            }
            $ph = $this->placeholders($row);
            if (!$row['isfolder']) {
                $output .= $this->node($this->pageTemplate(), $ph);
                continue;
            }

            $hasChildren = (bool)$row['has_children'];
            $ph['fid'] = "'f{$id}'";
            $ph['indent'] = $indent + 1;
            $ph['private_status'] = ($row['privateweb'] == 1 || $row['privatemgr'] == 1) ? '1' : '0';
            if ($hasChildren && !in_array(config('tree_page_click'), [27, 3])) {
                $ph['ca'] = 'doclist';
            }
            // 子の無いフォルダは開かない（開いた状態として保存されてしまう）
            $open = $hasChildren
                && ($this->expandAll === 1 || ($this->expandAll === 2 && in_array($id, $this->opened)));
            $sign = $open ? 'minusnode' : 'plusnode';
            $ph["_style_tree_{$sign}"] = style(($row['has_child_folders'] ?? true) ? "tree_{$sign}" : 'tree_blanknode');
            $node = $this->node($hasChildren ? $this->folderTemplate($open) : $this->pageTemplate(), $ph);
            // プラグインが行を丸ごと替えて、子の入る場所が無くなった行には、子を出さない
            if ($open && strpos($node, self::CHILDREN_MARK) !== false) {
                if ($this->expandAll === 1) {
                    $this->expanded[] = (int)$id;
                }
                $node = str_replace(self::CHILDREN_MARK, $this->children((int)$id, $indent + 1), $node);
            }
            $output .= $node;
        }
        return $output;
    }

    /** 行のひな形に差し込む値。OnManagerNodePrerender・OnManagerNodeRender にも渡る */
    private function placeholders(array $row): array
    {
        $id = $row['id'];
        $draft = $row['adopt_failed'] ? 'failed' : $row['status'];
        $title = sprintf(
            '<span class="%s tree-node-title">%s</span>',
            $this->nodeClass($row),
            mb_convert_kana($this->nodeTitle($row), 'Kas')
        );
        $number = sprintf('<span>[%s%s]</span>', globalv('modx_textdir') === 'rtl' ? '&rlm;' : '', $id);

        return [
            'id' => $id,
            'hasdraft' => $draft ? 1 : 0,
            'haschildren' => (int)$row['has_affected_children'],
            // tree.js のドラッグが見る行の印。is-folder: フォルダー（子が無くて、ページと同じ形で出す行も）。
            // is-out-of-scope: 動かせない・移動先にできない行（文書グループで届かない、許可するリソースの範囲の外）
            'rowclass' => ($row['isfolder'] ? ' is-folder' : '')
                . ($row['has_access'] && manager()->isInAllowedDocs($id) ? '' : ' is-out-of-scope'),
            'alt' => $this->alt($row),
            'parent' => $row['parent'],
            'pagetitle' => hsc(js_literal($row['pagetitle'])),
            'url' => hsc(js_literal(evo()->makeUrl($id, '', '', 'full'))),
            'published' => $row['published'],
            'deleted' => $row['deleted'],
            'nodetitleDisplay' => sessionv('tree_sortby') === 'id' ? "{$number} {$title}" : "{$title} {$number}",
            'pageIdDisplay' => '',
            'draftDisplay' => config('enable_draft') ? $this->draftIcon($draft) : '',
            '_lang_click_to_context' => lang('click_to_context'),
            'pid' => "'p{$id}'",
            'icon' => $this->icon($row),
            'ca' => config('tree_page_click') == 3 ? 'docinfo' : 'open',
        ];
    }

    private function nodeTitle(array $row): string
    {
        $source = config('resource_tree_node_name');
        $title = $row['pagetitle'];
        if ($source === 'menutitle') {
            $title = $row['menutitle'] ?: $title;
        } elseif ($source === 'alias') {
            $title = $row['alias'] ?: $row['id'];
            if (
                (strpos((string)$row['alias'], '.') === false || config('suffix_mode') !== '1')
                && ($row['isfolder'] != 1 || config('make_folders') !== '1')
            ) {
                $title .= config('friendly_url_suffix');
            }
            $title = config('friendly_url_prefix') . $title;
        } elseif (in_array($source, self::DATE_FIELDS, true)) {
            $title = $row['node_date'] ? evo()->toDateFormat($row['node_date']) : '- - -';
        }
        return evo()->hsc(str_replace(["\r\n", "\n", "\r"], ' ', $title));
    }

    private function nodeClass(array $row): string
    {
        if ($row['deleted'] == 1) {
            return 'deletedNode';
        }
        if ($row['published'] == 0) {
            return 'unpublishedNode';
        }
        return ($row['hidemenu'] == 1 ? 'notInMenuNode' : 'publishedNode') . ($row['has_access'] ? '' : ' protectedNode');
    }

    private function draftIcon($draft): string
    {
        if (!$draft) {
            return '';
        }
        $icons = ['draft' => 'tree_draft', 'standby' => 'icons_date', 'failed' => 'tree_draft_failed'];
        if (!isset($icons[$draft])) {
            return '';
        }
        $title = $draft === 'failed' ? sprintf(' title="%s"', hsc(lang('tree_draft_adopt_failed'))) : '';
        return sprintf('&nbsp;<img src="%s"%s>&nbsp;', style($icons[$draft]), $title);
    }

    private function icon(array $row)
    {
        if ($row['type'] === 'reference') {
            return style('tree_linkgo');
        }
        $special = [
            'site_start' => 'tree_page_home',
            'error_page' => 'tree_page_404',
            'site_unavailable_page' => 'tree_page_hourglass',
            'unauthorized_page' => 'tree_page_info',
        ];
        foreach ($special as $setting => $icon) {
            if ($row['id'] == config($setting)) {
                return style($icon);
            }
        }
        $private = $row['privateweb'] || $row['privatemgr'];
        if ($row['isfolder']) {
            return style($private ? 'tree_folderopen_secure' : 'tree_folder');
        }
        $type = $row['contentType'];
        $secure = $private ? '_secure' : '';
        return style(self::IMAGE_ICONS[$type] ?? (self::ICONS[$type] ?? 'tree_page') . $secure)
            ?? style('tree_page' . $secure);
    }

    /** 行にマウスを乗せたときの説明 */
    private function alt(array $row): string
    {
        return hsc(implode("\n", [
            "[{$row['id']}] ",
            lang('alias') . ': ' . ($row['alias'] ?: '-'),
            lang('resource_opt_menu_index') . ': ' . $row['menuindex'],
            lang('resource_opt_show_menu') . ': ' . lang($row['hidemenu'] == 1 ? 'no' : 'yes'),
            lang('page_data_web_access') . ': ' . lang($row['privateweb'] ? 'private' : 'public'),
            lang('page_data_mgr_access') . ': ' . lang($row['privatemgr'] ? 'private' : 'public'),
        ]));
    }

    /** ひな形に値を差し込む。プラグインは、ひな形と値（Prerender）・できた行（Render）を差し替えられる */
    private function node(string $tpl, array $param): string
    {
        $event = evo()->event;
        $param['tpl'] = &$tpl;
        $event->vars = &$param;
        $before = $this->eventOutput('OnManagerNodePrerender', $param);
        $node = $before . evo()->parseText($tpl, $param);
        $param['node'] = $node;
        $replaced = $this->eventOutput('OnManagerNodeRender', $param);
        $event->vars = [];
        return $replaced !== '' ? $replaced : $node;
    }

    private function eventOutput(string $event, array &$param): string
    {
        $output = evo()->invokeEvent($event, $param);
        return is_array($output) ? implode("\n", $output) : '';
    }

    private function moreRow(int $indent, int $parent, int $offset, int $remaining): string
    {
        if ($remaining <= 0) {
            return '';
        }
        return sprintf(
            '<div class="moreNode tree-row is-leaf" style="white-space:nowrap;"><img src="%s">&nbsp;<span class="emptyNode" style="cursor:pointer;" onclick="loadMoreNodes(this,%d,%d,%d);">%s</span></div>',
            style('tree_deletedpage'),
            $indent,
            $parent,
            $offset,
            str_replace('[+count+]', $remaining, lang('tree_show_more'))
        );
    }

    private function emptyRow(): string
    {
        return sprintf(
            '<div class="tree-row is-leaf" style="white-space:nowrap;"><img src="%s">&nbsp;<span class="emptyNode">%s</span></div>',
            style('tree_deletedpage'),
            lang('empty_folder')
        );
    }

    private function pageTemplate(): string
    {
        return <<<'EOT'
<div
	id="node[+id+]"
	p="[+parent+]"
	style="white-space: nowrap;"
><div class="tree-row is-leaf[+rowclass+]"><img
	id="p[+id+]"
	title="[+_lang_click_to_context+]"
	class="tree-node-icon"
	src="[+icon+]"
	onclick="showPopup([+id+],[+pagetitle+],[+published+],[+deleted+],[+hasdraft+],[+haschildren+],event);return false;"
	oncontextmenu="this.onclick(event);return false;"
	onmousedown="itemToChange=[+id+]; selectedObjectName=[+pagetitle+]; selectedObjectDeleted=[+deleted+]; selectedObjectUrl=[+url+]"
/><span
	p="[+parent+]"
	onclick="if(parent.tree.ca=='open'||parent.tree.ca=='docinfo'||parent.tree.ca=='doclist') parent.tree.ca='[+ca+]';treeAction([+id+], [+pagetitle+]); setSelected(this);"
	class="treeNode"
	onmousedown="itemToChange=[+id+]; selectedObjectName=[+pagetitle+]; selectedObjectDeleted=[+deleted+]; selectedObjectUrl=[+url+];"
	oncontextmenu="document.getElementById([+pid+]).onclick(event);return false;"
	title="[+alt+]">[+draftDisplay+][+nodetitleDisplay+]</span>[+pageIdDisplay+]</div></div>

EOT;
    }

    private function folderTemplate(bool $open): string
    {
        $cursor = $open ? 'cursor:pointer;' : 'cursor: pointer';
        $sign = $open ? 'minusnode' : 'plusnode';
        $display = $open ? 'display:block;">' . self::CHILDREN_MARK : 'display:none;">';
        return <<<EOT
<div id="node[+id+]" p="[+parent+]" style="white-space: nowrap;"><div class="tree-row[+rowclass+]"><img
	id="s[+id+]"
	style="{$cursor}"
	src="[+_style_tree_{$sign}+]"
	onclick="toggleNode(this,[+indent+],[+id+],0,[+private_status+]); return false;"
	oncontextmenu="this.onclick(event); return false;"
/>&nbsp;<img
	id="f[+id+]"
	title="[+_lang_click_to_context+]"
	class="tree-node-icon"
	src="[+icon+]"
	onclick="showPopup([+id+],[+pagetitle+],[+published+],[+deleted+],[+hasdraft+],[+haschildren+],event);return false;"
	oncontextmenu="this.onclick(event);return false;"
	onmousedown="itemToChange=[+id+]; selectedObjectName=[+pagetitle+]; selectedObjectDeleted=[+deleted+]; selectedObjectUrl=[+url+];"
/><span
	onclick="if(parent.tree.ca=='open'||parent.tree.ca=='docinfo'||parent.tree.ca=='doclist') parent.tree.ca='[+ca+]';treeAction([+id+], [+pagetitle+]); setSelected(this);"
	class="treeNode"
	onmousedown="itemToChange=[+id+]; selectedObjectName=[+pagetitle+]; selectedObjectDeleted=[+deleted+]; selectedObjectUrl=[+url+];"
	oncontextmenu="document.getElementById([+fid+]).onclick(event);return false;"
	title="[+alt+]"
>[+draftDisplay+][+nodetitleDisplay+]</span>[+pageIdDisplay+]</div><div id="c[+id+]" class="tree-children" style="{$display}</div></div>

EOT;
    }
}
