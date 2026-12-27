<?php

require_once __DIR__ . '/../element_list.class.inc.php';

/**
 * 左の縦の帯（manager/frames/activity_bar.php）とサイドバーの区画の決まり。
 * 帯に並べるものと、その順・権限は items() の表 1 か所で決める
 */
class ManagerSidebar
{
    /** @var array[]|null 実行してよいモジュール（同じ要求の中で、帯と区画の両方が使う） */
    private static $modules = null;

    /**
     * 帯に並べるもの。今の利用者が使えるものだけ。
     * - view: サイドバーの区画を切り替えるボタン。キーは区画の data-sidebar-view と同じ。pane は区画の id。
     *   action があれば、押したときにその画面も本文に開く。その画面をほかから開いたときも、区画を切り替える（sidebar.js）
     * - link: 本文に画面を開くリンク。action は画面の番号
     *
     * @return array[] キー => ['type' => 'view'|'link', 'label' => エスケープ前の名前, 'pane' => id, 'action' => 番号]
     */
    public static function items(): array
    {
        $items = [
            'resources' => ['type' => 'view', 'label' => lang('resource'), 'pane' => 'treePane'],
        ];
        if (EvoElementList::entrances()) {
            $items['elements'] = ['type' => 'view', 'label' => lang('elements'), 'pane' => 'elementPane'];
        }
        if (self::hasModules()) {
            $items['modules'] = ['type' => 'view', 'label' => lang('modules'), 'pane' => 'modulePane'];
        }
        if (evo()->hasPermission('file_manager')) {
            $items['files'] = ['type' => 'view', 'label' => lang('manage_files'), 'pane' => 'filesPane', 'action' => 31];
        }
        if (manager()->canOpenRoute(71)) {
            $items['search'] = ['type' => 'link', 'label' => lang('search'), 'action' => 71];
        }
        return $items;
    }

    /**
     * リソースの区画の見出しのメニュー（「…」）に並べる画面。今の利用者が開けるものだけ
     *
     * @return array<int, string> 画面の番号 => エスケープ前の名前
     */
    public static function resourceLinks(): array
    {
        $links = [];
        if (manager()->can('document.view')) {
            $links[120] = lang('resources_list');
        }
        if (evo()->hasPermission('view_schedule')) {
            $links[70] = lang('menu_site_schedule');
        }
        return $links;
    }

    /**
     * 帯を出すか。使えるものが 1 つ（リソースの区画）だけの利用者には出さない
     */
    public static function isBarVisible(array $items): bool
    {
        return count($items) > 1;
    }

    /**
     * モジュールの区画を使えるか
     */
    public static function hasModules(): bool
    {
        return manager()->can('module.execute')
            && (manager()->canManageElement('module') || self::modules());
    }

    /**
     * 実行してよいモジュール（ManagerAPI::getExecutableModules()）
     *
     * @return array[]
     */
    public static function modules(): array
    {
        if (self::$modules === null) {
            self::$modules = manager()->getExecutableModules();
        }
        return self::$modules;
    }
}
