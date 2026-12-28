<?php

require_once __DIR__ . '/element_types.class.inc.php';
require_once __DIR__ . '/form_flow.class.inc.php';
require_once __DIR__ . '/publish_schedule.class.inc.php';

/**
 * エレメントの一覧（a=138〜142）からまとめて行う操作（削除・カテゴリーの変更・有効と無効・公開と非公開）の
 * 確かめと実行。操作の一覧と、種類ごとの違いは EvoElementTypes の定義（operations()・inactive）。
 *
 * - available(): 今の利用者ができる操作
 * - problems(): 操作できない id と理由（問い合わせは件数によらず定数回）。種類に固有の確かめは CHECKS の表で引く
 * - rename(): 1 件の名前を変える（エレメントツリーの「名前を変更」。まとめての操作には入らない）
 * - run(): 1 件ずつ実行して、済んだ件数を返す（途中で失敗したらそこで止める）
 *
 * exit・リダイレクト・出力をしない。呼び出し側（processors/element/element_operation.processor.php）が画面と知らせを決める。
 * 状態の切り替え・カテゴリーの変更・名前の変更は、保存のイベント（OnBefore…FormSave・On…FormSave）を動かさない
 * （編集画面の入力が送られている前提のプラグインが、空の値で動くおそれがあるため）。削除は今と同じイベントが 1 件ごとに動く。
 * 状態を持たない静的クラス。
 */
final class EvoElementOperation
{
    /**
     * 種類 => 操作 => 確かめのメソッド名（problems() が操作できない id を集めるのに、この順で呼ぶ）。
     * メソッドは「まだ理由の付いていない id の配列」を受け取り、id => 理由の文を返す
     */
    private const CHECKS = [
        'template' => ['delete' => ['templateInUse', 'templateIsDefault', 'templateIsParent']],
        'plugin' => ['enable' => ['pluginNameTaken']],
    ];

    /**
     * 今の利用者ができる操作（名前 => 定義。EvoElementTypes::operations() の順）。
     * 削除は種類の削除の権限、ほかは保存と同じ権限（manager()->can("element.<種類>.save")）
     *
     * @return array<string, array>
     */
    public static function available(string $type): array
    {
        $available = [];
        foreach (EvoElementTypes::operations($type) as $name => $operation) {
            $permitted = $name === 'delete'
                ? evo()->hasPermission(EvoElementTypes::get($type)['permissions']['delete'])
                : manager()->can("element.{$type}.save");
            if ($permitted) {
                $available[$name] = $operation;
            }
        }
        return $available;
    }

    /**
     * 行がある id の名前（id => 名前）。ほかの人が先に消した id は含まれない
     *
     * @param int[] $ids
     * @return array<int, string>
     */
    public static function names(string $type, array $ids): array
    {
        $definition = EvoElementTypes::get($type);
        $names = [];
        if (!$ids) {
            return $names;
        }
        $rs = db()->select(
            "id, {$definition['name_field']} AS name",
            "[+prefix+]{$definition['table']}",
            'id IN (' . self::idList($ids) . ')'
        );
        while ($row = db()->getRow($rs)) {
            $names[(int) $row['id']] = (string) $row['name'];
        }
        return $names;
    }

    /**
     * 操作できない id と理由（id => 理由の文。エスケープ前）。空なら全部できる。
     * 見つからない（ほかの人が先に消した）・編集中（今の lock_msg）に加え、種類・操作ごとの確かめ（CHECKS）。
     * 1 つの id の理由は、最初に見つかったものだけ
     *
     * @param int[] $ids
     * @return array<int, string>
     */
    public static function problems(string $type, string $op, array $ids): array
    {
        $definition = EvoElementTypes::get($type);
        $names = self::names($type, $ids);
        $problems = [];
        foreach ($ids as $id) {
            if (!isset($names[$id])) {
                $problems[$id] = lang('element_op_problem_missing');
            }
        }
        $label = lang($definition['title']);
        foreach (manager()->editLocks(EvoFormFlow::screen($type, 'edit'), array_keys($names)) as $id => $username) {
            $problems += [$id => sprintf(lang('lock_msg'), $username, $label)];
        }
        foreach (self::CHECKS[$type][$op] ?? [] as $method) {
            $pending = array_values(array_diff(array_keys($names), array_keys($problems)));
            if ($pending) {
                $problems += self::$method($pending);
            }
        }
        return $problems;
    }

    /**
     * 操作を実行する。ids は problems() を通ったもの。1 件ずつ実行し、戻り値が false の件（削除の SQL の失敗）で止める。
     * 1 件でも変えていて、定義の cache が真なら、最後に clearCache() を 1 回だけ呼ぶ
     * （途中で SQL の失敗やプラグインの exit により最後まで行かなかったときは、終了時に呼ぶ）。
     *
     * @param int[] $ids
     * @param int $category カテゴリーの変更の移し先（0 はカテゴリーなし）
     * @param callable|null $onDone 1 件済むごとに ($id, $name, $trashId) で呼ぶ（管理操作ログと削除の「元に戻す」用。
     *     $trashId はゴミ箱の行の id で、削除でゴミ箱へ移した行が無ければ 0）
     * @return int 済んだ件数
     */
    public static function run(string $type, string $op, array $ids, int $category = 0, ?callable $onDone = null): int
    {
        $definition = EvoElementTypes::get($type);
        $operation = EvoElementTypes::operations($type)[$op];
        $names = self::names($type, $ids);
        $done = 0;
        $finished = false;
        foreach ($ids as $id) {
            $trashId = 0;
            if ($op === 'delete') {
                $ok = manager()->deleteElement($type, $id, $trashId);
            } elseif ($op === 'category') {
                $ok = db()->update(['category' => $category], "[+prefix+]{$definition['table']}", where('id', '=', $id));
            } else {
                $ok = db()->update(
                    db()->escape(self::statusFields($definition, $operation, $id) + EvoElementTypes::stampFields($type, false)),
                    "[+prefix+]{$definition['table']}",
                    where('id', '=', $id)
                );
            }
            if (!$ok) {
                break;
            }
            if (!$done++ && $operation['cache']) {
                // SQL の失敗やプラグインの exit で最後まで行かなくても、済んだ分のキャッシュは消す
                register_shutdown_function(static function () use (&$finished) {
                    if (!$finished) {
                        evo()->clearCache();
                    }
                });
            }
            if ($onDone !== null) {
                $onDone($id, $names[$id] ?? '', $trashId);
            }
        }
        $finished = true;
        if ($done && $operation['cache']) {
            evo()->clearCache();
        }
        return $done;
    }

    /**
     * 名前を変える。確かめ（空・同じ名前・予約された名前）は編集画面の保存と同じで、列の長さも確かめる。名前で呼び出すタグ（定義の name_tags）も書き換える。
     * 編集中か・行があるか（problems()）と権限は、呼び出し側が先に確かめる
     *
     * @return array{error: string, changed: bool} error は変えられない理由の文（エスケープ前。変えられたら空文字）。changed は書き込んだか
     */
    public static function rename(string $type, int $id, string $name): array
    {
        $definition = EvoElementTypes::get($type);
        $name = manager()->normalizeElementName($name);
        $before = self::names($type, [$id])[$id] ?? null;
        if ($before === null) {
            return ['error' => lang('element_op_problem_missing'), 'changed' => false];
        }
        if ($name === $before) {
            return ['error' => '', 'changed' => false];
        }
        $error = self::nameProblem($type, $id, $name);
        if ($error !== '') {
            return ['error' => $error, 'changed' => false];
        }
        $saved = db()->update(
            db()->escape([$definition['name_field'] => $name] + EvoElementTypes::stampFields($type, false)),
            "[+prefix+]{$definition['table']}",
            where('id', '=', $id)
        );
        if (!$saved) {
            return ['error' => lang('element_tree_failed'), 'changed' => false];
        }
        if (isset($definition['name_tags'])) {
            manager()->renameElementTags($definition['name_tags'], $before, $name);
        }
        evo()->clearCache();
        return ['error' => '', 'changed' => true];
    }

    /** 名前に使えない理由の文（エスケープ前）。使えるなら空文字 */
    private static function nameProblem(string $type, int $id, string $name): string
    {
        $definition = EvoElementTypes::get($type);
        $label = lang($definition['title']);
        if ($name === '') {
            return sprintf(lang('element_name_required'), $label);
        }
        if (mb_strlen($name) > EvoElementTypes::NAME_MAX_LENGTH) {
            return sprintf(lang('field_too_long'), lang('name'), EvoElementTypes::NAME_MAX_LENGTH);
        }
        $among = [];
        if ($type === 'plugin') {
            // 名前の重複を禁じるのは、有効なプラグインどうしだけ（save_plugin.processor.php と同じ）
            $disabled = db()->getValue(db()->select('disabled', "[+prefix+]{$definition['table']}", where('id', '=', $id)));
            $among = ['disabled' => '0'];
        }
        if (empty($disabled) && manager()->elementNameExists($type, $name, $id, $among)) {
            return sprintf(lang('duplicate_name_found_general'), $label, $name);
        }
        if ($type === 'tmplvar' && manager()->isReservedTmplvarName($name)) {
            return sprintf(lang('reserved_name_warning'), $name);
        }
        return '';
    }

    /**
     * テンプレートの id => 使っているリソース（ゴミ箱にあるものを除く）の数。使われていないものは含まれない
     *
     * @param int[] $ids
     * @return array<int, int>
     */
    public static function templatesInUse(array $ids): array
    {
        return self::counts(
            'template',
            '[+prefix+]site_content',
            'template IN (' . self::idList($ids) . ') AND deleted=0 GROUP BY template'
        );
    }

    public static function isDefaultTemplate(int $id): bool
    {
        return $id > 0 && $id === (int) config('default_template');
    }

    /**
     * 子のテンプレートが残るので削除できないテンプレートの id => 子の数。
     * $ids は一緒に削除するもので、子も削除できるなら、その親は断らない
     *
     * @param int[] $ids
     * @return array<int, int>
     */
    public static function templateParents(array $ids): array
    {
        if (!$ids) {
            return [];
        }
        $rs = db()->select(
            'id, parent',
            '[+prefix+]site_templates',
            'parent IN (' . self::idList($ids) . ') AND id<>parent'
        );
        $children = [];
        while ($row = db()->getRow($rs)) {
            $children[(int) $row['parent']][] = (int) $row['id'];
        }
        return self::blockedParents($ids, $children);
    }

    /**
     * @param int[] $ids 一緒に削除するもの
     * @param array<int, int[]> $children 親の id => 子の id
     * @return array<int, int> 削除できない親の id => 子の数
     */
    private static function blockedParents(array $ids, array $children): array
    {
        $blocked = [];
        $deletable = array_flip($ids);
        do {
            $changed = false;
            foreach ($children as $parent => $childIds) {
                if (!isset($deletable[$parent])) {
                    continue;
                }
                foreach ($childIds as $child) {
                    if (!isset($deletable[$child])) {
                        unset($deletable[$parent]);
                        $blocked[$parent] = count($childIds);
                        $changed = true;
                        break;
                    }
                }
            }
        } while ($changed);
        return $blocked;
    }

    /**
     * テンプレート変数の id => 値のあるリソースの数。値の無いものは含まれない（権限で絞らない）
     *
     * @param int[] $ids
     * @return array<int, int>
     */
    public static function tmplvarUsage(array $ids): array
    {
        return self::counts(
            'stcv.tmplvarid',
            '[+prefix+]site_tmplvar_contentvalues stcv INNER JOIN [+prefix+]site_content sc ON stcv.contentid=sc.id',
            'stcv.tmplvarid IN (' . self::idList($ids) . ') GROUP BY stcv.tmplvarid'
        );
    }

    /**
     * テンプレート変数に値のあるリソースのうち、今の利用者が開ける先頭の limit 件（id・pagetitle）
     *
     * @return array[]
     */
    public static function tmplvarDocuments(int $id, int $limit): array
    {
        $where = sprintf('stcv.tmplvarid=%d', $id);
        $scope = manager()->documentScopeCondition('sc');
        if ($scope !== '') {
            $where .= " AND {$scope}";
        }
        $rs = db()->select(
            'sc.id, sc.pagetitle',
            '[+prefix+]site_tmplvar_contentvalues stcv INNER JOIN [+prefix+]site_content sc ON stcv.contentid=sc.id',
            $where,
            'sc.id ASC',
            (string) $limit
        );
        $documents = [];
        while ($row = db()->getRow($rs)) {
            $documents[] = $row;
        }
        return $documents;
    }

    /** @return array<int, int> $idField の値 => 行数 */
    private static function counts(string $idField, string $from, string $where): array
    {
        $rs = db()->select("{$idField} AS id, COUNT(*) AS n", $from, $where);
        $counts = [];
        while ($row = db()->getRow($rs)) {
            $counts[(int) $row['id']] = (int) $row['n'];
        }
        return $counts;
    }

    /** @param int[] $ids */
    private static function idList(array $ids): string
    {
        return implode(',', array_map('intval', $ids)) ?: '0';
    }

    /**
     * 状態の切り替えで書く列。定義の scheduled が真なら、矛盾する予約の日付も 0 にする
     * （残すと、次の予約の反映で元に戻る。DocAPI::publish()・unpublish() と同じ決まり）
     */
    private static function statusFields(array $definition, array $operation, int $id): array
    {
        $inactive = $definition['inactive'];
        $fields = [$inactive['field'] => (int) $operation['value']];
        if (!empty($inactive['scheduled'])) {
            $row = db()->getRow(db()->select('pub_date, unpub_date', "[+prefix+]{$definition['table']}", where('id', '=', $id)));
            $fields += EvoPublishSchedule::manualDates(
                (int) $operation['value'] === 1,
                (int) ($row['pub_date'] ?? 0),
                (int) ($row['unpub_date'] ?? 0),
                request_time()
            );
        }
        return $fields;
    }

    /** @param int[] $ids */
    private static function templateInUse(array $ids): array
    {
        $problems = [];
        foreach (self::templatesInUse($ids) as $id => $count) {
            $problems[$id] = sprintf(lang('element_op_problem_in_use'), $count);
        }
        return $problems;
    }

    /** @param int[] $ids */
    private static function templateIsDefault(array $ids): array
    {
        $problems = [];
        foreach ($ids as $id) {
            if (self::isDefaultTemplate($id)) {
                $problems[$id] = lang('element_op_problem_default');
            }
        }
        return $problems;
    }

    /** @param int[] $ids */
    private static function templateIsParent(array $ids): array
    {
        $problems = [];
        foreach (self::templateParents($ids) as $id => $count) {
            $problems[$id] = sprintf(lang('element_op_problem_parent'), $count);
        }
        return $problems;
    }

    /**
     * 有効にするとき、有効なものどうしで同じ名前を禁じる（save_plugin.processor.php と同じ。名前の比較は DB の照合に任せる）。
     * 無効のものは、同じ名前の有効なものがあれば断る。選んだ無効どうしが同じ名前なら、選んだ順で先の 1 件だけ通す。
     * すでに有効なプラグインは見ない
     *
     * @param int[] $ids
     */
    private static function pluginNameTaken(array $ids): array
    {
        $list = self::idList($ids);
        $rs = db()->select(
            'p.id AS id, o.id AS other, o.disabled AS other_disabled',
            '[+prefix+]site_plugins p INNER JOIN [+prefix+]site_plugins o ON o.name = p.name AND o.id <> p.id',
            "p.disabled=1 AND p.id IN ({$list}) AND (o.disabled=0 OR o.id IN ({$list}))"
        );
        $enabled = [];
        $selected = [];
        while ($row = db()->getRow($rs)) {
            if ((int) $row['other_disabled'] === 0) {
                $enabled[(int) $row['id']] = true;
            } else {
                $selected[(int) $row['id']][] = (int) $row['other'];
            }
        }
        $problems = [];
        $accepted = [];
        foreach ($ids as $id) {
            if (isset($enabled[$id])) {
                $problems[$id] = lang('element_op_problem_plugin_name');
            } elseif (array_intersect($selected[$id] ?? [], $accepted)) {
                $problems[$id] = lang('element_op_problem_plugin_name_selected');
            } else {
                $accepted[] = $id;
            }
        }
        return $problems;
    }
}
