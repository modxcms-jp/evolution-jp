<?php

require_once MODX_CORE_PATH . 'element_list.class.inc.php';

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
     * - view: サイドバーの区画を切り替えるボタン。キーは区画の data-sidebar-view と同じ。pane は区画の id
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
            $items['files'] = ['type' => 'link', 'label' => lang('manage_files'), 'action' => 31];
        }
        if (manager()->canOpenRoute(71)) {
            $items['search'] = ['type' => 'link', 'label' => lang('search'), 'action' => 71];
        }
        return $items;
    }

    /**
     * 帯を出すか。切り替える区画が 1 つだけの利用者には出さない
     */
    public static function isBarVisible(array $items): bool
    {
        return count(array_filter($items, static function ($item) {
            return $item['type'] === 'view';
        })) > 1;
    }

    /**
     * モジュールの区画を使えるか（上のメニューの「モジュール」のタブと同じ条件）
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
