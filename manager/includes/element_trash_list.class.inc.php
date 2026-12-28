<?php

require_once __DIR__ . '/element_trash.class.inc.php';
require_once __DIR__ . '/element_list.class.inc.php';
require_once __DIR__ . '/form_flow.class.inc.php';
require_once __DIR__ . '/undo_store.class.inc.php';
require_once __DIR__ . '/controls/data_table.class.php';

/**
 * エレメントのゴミ箱の画面（a=149）の状態・取得・表の列と、ゴミ箱への入口の 1 か所。
 *
 * - noticeDeleted()・undoUrl()・takeUndo(): 削除の知らせの「元に戻す」と、その控え（移したゴミ箱の行の id）
 * - types(): 今の利用者がゴミ箱を扱える種類（削除の権限がある種類）。counts()・total(): その種類の件数
 * - entryLink(): 種類ごとの一覧とモジュール管理の操作ボタンに足す「ゴミ箱 (件数)」
 * - filters()・links()・returnParams(): 画面の状態（type・q・page・orderby・orderdir）。URL だけで決める
 * - rows(): ゴミ箱の行にカテゴリー名と削除した人の名前を足す。arrange(): 絞り込みと並べ替え（DB に触れない）。
 *   件数が少ない画面で、カテゴリーはゴミ箱の行の JSON の中にあるので、SQL でなく PHP でする
 *
 * 出力する値は、出す直前にこのクラスで hsc() する。
 * 状態を持たない静的クラス。
 */
final class EvoElementTrashList
{
    /** 画面の番号 */
    public const SCREEN = 149;

    /** 処理の番号（restore・purge・empty） */
    public const PROCESSOR = 150;

    /** 画面で種類を並べる順 */
    public const TYPES = ['template', 'tmplvar', 'chunk', 'snippet', 'plugin', 'module'];

    private const SORT_KEYS = ['name', 'category', 'deletedon', 'deletedby'];

    /** 「元に戻す」の控えのセッションの入れ物（EvoUndoStore） */
    private const UNDO_KEY = 'ElementUndo';

    /**
     * 削除したことを知らせる。ゴミ箱へ移した行があれば「元に戻す」を付ける。
     * 戻したあとは、削除した一覧の今の状態（EvoElementList::returnParams()）の画面へ戻る
     *
     * @param int $count 削除した件数
     * @param int[] $trashIds 移したゴミ箱の行の id
     */
    public static function noticeDeleted(string $type, int $count, array $trashIds): void
    {
        $message = sprintf(lang('notice_element_deleted'), $count, lang(EvoElementTypes::get($type)['title']));
        if (!$trashIds) {
            manager()->notice($message);
            return;
        }
        EvoUndoStore::notice($message, self::undoUrl($type, $trashIds, EvoElementList::returnParams($type)));
    }

    /**
     * 移したゴミ箱の行を控えて、「元に戻す」が POST する URL（a=150 の op=undo。エスケープ前）を返す
     *
     * @param int[] $trashIds
     * @param array $params URL に足す引数
     */
    public static function undoUrl(string $type, array $trashIds, array $params): string
    {
        return EvoFormFlow::url([
            'a' => self::PROCESSOR,
            'type' => $type,
            'op' => 'undo',
            'token' => EvoUndoStore::remember(self::UNDO_KEY, $trashIds),
        ] + $params);
    }

    /**
     * 削除の知らせの控えを取り出す（1 回だけ使える）
     *
     * @return int[]|null ゴミ箱の行の id。控えが無ければ null
     */
    public static function takeUndo(string $token): ?array
    {
        return EvoUndoStore::take(self::UNDO_KEY, $token);
    }

    /** @return string[] 今の利用者が削除の権限を持つ種類（TYPES の順） */
    public static function types(): array
    {
        return array_values(array_filter(self::TYPES, static function ($type) {
            return evo()->hasPermission(EvoElementTypes::get($type)['permissions']['delete']);
        }));
    }

    /** @return array<string, int> types() の種類 => 件数（0 件も含む） */
    public static function counts(): array
    {
        $types = self::types();
        if (!$types) {
            return [];
        }
        $counts = EvoElementTrash::counts();
        $result = [];
        foreach ($types as $type) {
            $result[$type] = $counts[$type] ?? 0;
        }
        return $result;
    }

    /** 今の利用者が扱える、ゴミ箱の全部の件数 */
    public static function total(): int
    {
        return array_sum(self::counts());
    }

    /** ゴミ箱の画面の URL（エスケープ前）。$type を省くと、画面が中身のある種類を選ぶ */
    public static function url(string $type = ''): string
    {
        return EvoFormFlow::url(['a' => self::SCREEN] + ($type === '' ? [] : ['type' => $type]));
    }

    /** 操作ボタンの帯に足す、その種類のゴミ箱への <li>。権限が無いか 0 件なら空文字 */
    public static function entryLink(string $type): string
    {
        $count = self::counts()[$type] ?? 0;
        if (!$count) {
            return '';
        }
        return '<li><a href="' . hsc(self::url($type)) . '">' . style('empty_recycle_bin') . ' '
            . hsc(sprintf(lang('element_trash_link'), $count)) . '</a></li>';
    }

    /** 種類の行の画像（$_style のキー） */
    public static function iconKey(string $type): string
    {
        return 'icons_' . (EvoElementTypes::get($type)['list']['icon'] ?? 'modules');
    }

    /** @return array ['q' => 検索語（名前の部分一致）] */
    public static function filters(): array
    {
        return ['q' => mb_substr(get_strvar('q'), 0, 100)];
    }

    /** 今のリクエストの page・orderby・orderdir を読み、種類と検索語を引き継ぐリンクを作る */
    public static function links(string $type, array $filters): DataTableLinks
    {
        $params = ['a' => self::SCREEN, 'type' => $type];
        if ($filters['q'] !== '') {
            $params['q'] = $filters['q'];
        }
        return DataTableLinks::fromRequest('index.php', $params, self::SORT_KEYS);
    }

    /** 処理のあとに画面へ戻すための今の状態（q・page・orderby・orderdir のうち値のあるもの） */
    public static function returnParams(string $type): array
    {
        $filters = self::filters();
        $links = self::links($type, $filters);
        $params = $filters['q'] === '' ? [] : ['q' => $filters['q']];
        if ($links->page() >= 1) {
            $params['page'] = $links->page();
        }
        if ($links->orderby() !== '') {
            $params['orderby'] = $links->orderby();
            $params['orderdir'] = $links->orderdir();
        }
        return $params;
    }

    /** 処理のあとの戻り先（エスケープ前）。$refresh が真なら、その種類の refresh（読み直し）も付ける */
    public static function returnUrl(string $type, bool $refresh = false): string
    {
        return EvoFormFlow::url(
            ['a' => self::SCREEN, 'type' => $type]
            + ($refresh ? EvoElementTypes::refreshQuery($type) : [])
            + self::returnParams($type)
        );
    }

    /**
     * その種類のゴミ箱の行（新しく削除した順）。category_name（カテゴリーが無ければ no_category の文言）と
     * deletedby_name（利用者が無くなっていれば「-」）を足す
     *
     * @return array[]
     */
    public static function rows(string $type): array
    {
        $rows = EvoElementTrash::rows($type);
        if (!$rows) {
            return [];
        }
        $categories = self::names('categories', 'category', array_column($rows, 'category'));
        $users = self::names('manager_users', 'username', array_column($rows, 'deletedby'));
        foreach ($rows as &$row) {
            $row['category_name'] = $categories[(int) $row['category']] ?? lang('no_category');
            $row['deletedby_name'] = $users[(int) $row['deletedby']] ?? '-';
        }
        unset($row);
        return $rows;
    }

    /**
     * 名前に検索語を含む行を、並べ替えて返す。orderby が並べ替えのキーでなければ、渡された順のまま
     *
     * @param array[] $rows rows() の行
     * @return array[]
     */
    public static function arrange(array $rows, string $q, string $orderby, string $orderdir): array
    {
        if ($q !== '') {
            $rows = array_values(array_filter($rows, static function ($row) use ($q) {
                return mb_stripos((string) $row['name'], $q) !== false;
            }));
        }
        if (!in_array($orderby, self::SORT_KEYS, true)) {
            return $rows;
        }
        $key = ['category' => 'category_name', 'deletedby' => 'deletedby_name'][$orderby] ?? $orderby;
        $direction = $orderdir === 'desc' ? -1 : 1;
        usort($rows, static function ($a, $b) use ($key, $direction) {
            $compared = $key === 'deletedon'
                ? (int) $a[$key] <=> (int) $b[$key]
                : strnatcasecmp((string) $a[$key], (string) $b[$key]);
            return $compared * $direction ?: (int) $b['id'] <=> (int) $a['id'];
        });
        return $rows;
    }

    /** 表の列の定義（DataTable）。名前の列は、行のメニューを開くアイコンのボタンと名前 */
    public static function columns(string $type): array
    {
        $icon = style(self::iconKey($type));
        return [
            [
                'key' => 'name',
                'label' => lang('name'),
                'sort' => 'name',
                'html' => true,
                'format' => static function ($value, array $row) use ($icon) {
                    $id = (int) $row['id'];
                    $label = hsc(lang('row_menu'));
                    return '<button type="button" data-row-menu="' . $id . '" aria-haspopup="menu" title="' . $label
                        . '" aria-label="' . $label . '"><img src="' . hsc($icon) . '" width="16" height="16" alt=""></button>'
                        . '<span data-row-menu="' . $id . '">' . hsc((string) $value) . '</span>';
                },
            ],
            ['key' => 'category_name', 'label' => lang('categories'), 'sort' => 'category'],
            [
                'key' => 'deletedon',
                'label' => lang('element_trash_deletedon'),
                'sort' => 'deletedon',
                'sortFirst' => 'desc',
                'format' => static function ($value) {
                    // 狭い画面では日付と時刻の間で折り返し、名前の列を残す
                    return evo()->toDateFormat((int) $value);
                },
            ],
            ['key' => 'deletedby_name', 'label' => lang('element_trash_deletedby'), 'sort' => 'deletedby', 'class' => 'is-shrink'],
        ];
    }

    /**
     * @param string $table 表の名前（接頭辞なし）
     * @return array<int, string> id => $column の値
     */
    private static function names(string $table, string $column, array $ids): array
    {
        $rs = db()->select(
            "id, {$column} AS name",
            "[+prefix+]{$table}",
            'id IN (' . implode(',', array_unique(array_map('intval', $ids))) . ')'
        );
        $names = [];
        while ($row = db()->getRow($rs)) {
            $names[(int) $row['id']] = (string) $row['name'];
        }
        return $names;
    }
}
