<?php

require_once MODX_CORE_PATH . 'element_list.class.inc.php';

/**
 * エレメントツリー（manager/frames/elements.php）の行を HTML にする（manager/frames/element_nodes.php が使う）。
 * 並びは 種類 → カテゴリー → 名前。カテゴリーの無いものは、種類の直下のカテゴリーの後ろに置く。
 * 行の形は evo-tree.js の先頭の説明のとおり。鍵（data-id）は、種類が「chunk」、カテゴリーが「chunk:c5」、エレメントが「chunk:12」。
 * data-url は、名前を押したときに本文に開く画面（カテゴリーには無い）。data-type はエレメントの行だけにあり、使われていなければ data-inactive も付く
 */
final class ElementTreeView
{
    /** @var array<string, int> 開いて描く行の鍵（キー） */
    private $opened;
    /** @var string 上の行を開いて見せるエレメントの鍵（無ければ空文字） */
    private $reveal;

    /**
     * @param string[] $opened 開いて描く行の鍵。知らない鍵は使わない
     */
    public function __construct(array $opened = [], string $reveal = '')
    {
        $this->opened = array_flip($opened);
        $this->reveal = $reveal;
    }

    /** 種類の行。今の利用者が一覧を開ける種類だけ。開いた種類の中も描く */
    public function types(): string
    {
        $output = '';
        foreach (EvoElementList::entrances() as $type => $entrance) {
            $open = isset($this->opened[$type]) || strpos($this->reveal, "{$type}:") === 0;
            $output .= $this->node([
                'key' => $type,
                'url' => $entrance['url'],
                'icon' => style('icons_' . EvoElementTypes::get($type)['list']['icon']),
                'name' => $entrance['label'],
                'title' => $entrance['title'],
                'count' => $this->count($type),
                'action' => $this->newLink($type),
                'open' => $open,
                'children' => $open ? $this->elements($type) : '',
            ]);
        }
        return $output;
    }

    /** 種類の中の行。開けない種類なら空文字 */
    public function elements(string $type): string
    {
        if (!isset(EvoElementList::entrances()[$type])) {
            return '';
        }
        $categories = [];
        $loose = '';
        $rows = EvoElementList::rows($type, ['q' => '', 'category' => null], EvoElementList::orderBy($type, '', ''), 0, 0);
        foreach ($rows as $row) {
            $node = $this->element($type, $row);
            if ($row['category_id'] === null) {
                $loose .= $node;
                continue;
            }
            $key = "{$type}:c{$row['category_id']}";
            $category = $categories[$key] ?? ['name' => $row['category'], 'count' => 0, 'children' => '', 'open' => isset($this->opened[$key])];
            $category['count']++;
            $category['children'] .= $node;
            $category['open'] = $category['open'] || $this->reveal === "{$type}:{$row['id']}";
            $categories[$key] = $category;
        }
        $output = '';
        foreach ($categories as $key => $category) {
            $output .= $this->node($category + ['key' => $key, 'icon' => style('tree_folder')]);
        }
        if ($output . $loose === '') {
            return '<div class="tree-row is-leaf"><span class="emptyNode">' . hsc(lang('element_tree_empty')) . '</span></div>';
        }
        return $output . $loose;
    }

    private function element(string $type, array $row): string
    {
        $definition = EvoElementTypes::get($type);
        $inactive = EvoElementList::isInactive($definition, $row);
        $title = "[{$row['id']}] {$row['name']}";
        if ($inactive) {
            $title .= ' (' . lang($definition['inactive']['label']) . ')';
        }
        $description = trim(strip_tags((string) $row['description']));
        return $this->node([
            'key' => "{$type}:{$row['id']}",
            'type' => $type,
            'url' => EvoElementList::editUrl($type, (int) $row['id']),
            'icon' => style("icons_{$definition['list']['icon']}"),
            'name' => $row['name'],
            'title' => $description === '' ? $title : "{$title}\n{$description}",
            'inactive' => $inactive,
        ]);
    }

    /**
     * 1 行。children のキーがあれば開閉できる行にする
     *
     * @param array $node key・icon・name のほか、url・title・count・type・inactive・action（HTML）・open・children（HTML）。HTML のほかはエスケープ前
     */
    private function node(array $node): string
    {
        $folder = isset($node['children']);
        $boxId = 'elementNodes-' . str_replace(':', '-', $node['key']);
        return '<div class="tree-node" data-id="' . hsc($node['key']) . '"' . (isset($node['url']) ? ' data-url="' . hsc($node['url']) . '"' : '')
            . (isset($node['type']) ? ' data-type="' . hsc($node['type']) . '"' : '') . (empty($node['inactive']) ? '' : ' data-inactive') . '>'
            . '<div class="tree-row' . ($folder ? '' : ' is-leaf') . '" role="treeitem" tabindex="-1"'
            . ($folder ? ' aria-expanded="' . ($node['open'] ? 'true' : 'false') . '" aria-owns="' . hsc($boxId) . '"' : '') . '>'
            . ($folder ? '<span class="tree-toggle" aria-hidden="true"></span>' : '')
            . '<span class="tree-node-icon" aria-hidden="true"><img src="' . hsc($node['icon']) . '" width="16" height="16" alt=""></span>'
            . '<span class="treeNode" title="' . hsc($node['title'] ?? $node['name']) . '">'
            . '<span class="tree-node-title' . (empty($node['inactive']) ? '' : ' unpublishedNode') . '">' . hsc($node['name']) . '</span>'
            . (isset($node['count']) ? '<span class="tree-node-count">' . (int) $node['count'] . '</span>' : '')
            . '</span>' . ($node['action'] ?? '') . '</div>'
            . ($folder ? '<div id="' . hsc($boxId) . '" class="tree-children" role="group">' . $node['children'] . '</div>' : '')
            . '</div>';
    }

    /** 種類の行の右端の「＋」。マウス用で、キーボードでは見出しの「…」のメニューから作る */
    private function newLink(string $type): string
    {
        $url = EvoElementList::newUrl($type);
        if ($url === null) {
            return '';
        }
        return '<a class="tree-row-action" href="' . hsc($url) . '" tabindex="-1" aria-hidden="true" title="'
            . hsc(lang(EvoElementTypes::get($type)['list']['new_label'])) . '">+</a>';
    }

    private function count(string $type): int
    {
        return (int) db()->getValue(db()->select('COUNT(*)', '[+prefix+]' . EvoElementTypes::get($type)['table']));
    }
}
