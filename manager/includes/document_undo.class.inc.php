<?php

/**
 * リソースの移動・削除の「元に戻す」。知らせ（トースト）のボタンから、a=145（undo_document.processor.php）へ POST して戻す。
 * 決まりは assets/docs/manager-notice.md の「元に戻す（リソースの移動・削除）」。
 *
 * 操作した側（移動 a=52、削除 a=6、一括の削除 a=121）は、済んだあとに noticeMoved()・noticeTrashed() を呼ぶ。
 * 戻すための情報（どの文書を、どこへ戻すか）はセッションに控え、ブラウザへは控えを引く番号（1 回だけ使える乱数）だけを渡す。
 * リクエストの値から文書や戻し先を受け取らないので、番号を書き換えても、控えにない文書は動かせない。
 * 戻すときの確かめ（権限・移動先・イベント）は、通常の移動・ゴミ箱から戻す操作と同じものを通す
 */
final class EvoDocumentUndo
{
    /** 戻す処理の action の番号 */
    public const ACTION = 145;

    private const SESSION_KEY = 'DocumentUndo';

    /** セッションに残す控えの数（古いものから捨てる） */
    private const KEEP = 10;

    /**
     * 移動したことを、「元に戻す」のボタンつきで知らせる
     *
     * @param array $origins 文書の ID => ['parent' => 移す前の親, 'menuindex' => 移す前の並び順, 'editedby' => 移す前の editedby]（DocAPI の move() の origins）
     * @param int $movedTo 移動先
     */
    public static function noticeMoved(array $origins, int $movedTo): void
    {
        self::notice(lang('notice_moved'), self::rememberMove($origins, $movedTo));
    }

    /**
     * ゴミ箱へ移したことを、「元に戻す」のボタンつきで知らせる
     *
     * @param int[] $ids ゴミ箱へ移した文書（選んだ文書。一緒に移った子孫は含めない）
     */
    public static function noticeTrashed(array $ids): void
    {
        $docs = [];
        $rs = db()->select(
            'id, parent, deletedon',
            '[+prefix+]site_content',
            sprintf('id IN (%s) AND deleted=1', implode(',', array_map('intval', $ids)))
        );
        while ($row = db()->getRow($rs)) {
            $docs[(int)$row['id']] = ['parent' => (int)$row['parent'], 'deletedon' => (int)$row['deletedon']];
        }
        if (!$docs) {
            manager()->notice(lang('notice_deleted'));
            return;
        }
        self::notice(lang('notice_deleted'), self::remember(['kind' => 'trash', 'docs' => $docs]));
    }

    /**
     * 移動を控えて、番号を返す
     *
     * @param array $origins 文書の ID => ['parent' => 移す前の親, 'menuindex' => 移す前の並び順, 'editedby' => 移す前の editedby]
     * @param int $movedTo 移動先
     */
    public static function rememberMove(array $origins, int $movedTo): string
    {
        $docs = [];
        foreach ($origins as $id => $origin) {
            $docs[(int)$id] = [
                'parent' => (int)$origin['parent'],
                'menuindex' => (int)$origin['menuindex'],
                'editedby' => (int)$origin['editedby'],
            ];
        }
        return self::remember(['kind' => 'move', 'docs' => $docs, 'to' => $movedTo]);
    }

    /**
     * 移動したあとの値。画面を移らずに JSON で返す入口（a=146、a=145 の format=json）が応答に入れ、
     * ツリーと、本文で開いている投稿画面の欄を合わせるのに使う（tree.js の syncPaneFields()）
     *
     * @param int $id 移動した文書
     * @param int $from 元の親
     * @param int $to 新しい親
     * @return array ['id', 'from', 'to', 'parentTitle' => 新しい親の題名（ルートはサイト名）, 'menuindex' => 並び順,
     *     'isfolder' => [元の親・新しい親の ID => 0|1]（ルートは入れない）]
     */
    public static function placement(int $id, int $from, int $to): array
    {
        $rows = [];
        $rs = db()->select(
            'id, pagetitle, menuindex, isfolder',
            '[+prefix+]site_content',
            sprintf('id IN (%d,%d,%d)', $id, $from, $to)
        );
        while ($row = db()->getRow($rs)) {
            $rows[(int)$row['id']] = $row;
        }
        return [
            'id' => $id,
            'from' => $from,
            'to' => $to,
            'parentTitle' => $to ? ($rows[$to]['pagetitle'] ?? '') : config('site_name'),
            'menuindex' => (int)($rows[$id]['menuindex'] ?? 0),
            'isfolder' => array_map('intval', array_column(array_diff_key($rows, [$id => '']), 'isfolder', 'id')),
        ];
    }

    private static function remember(array $entry): string
    {
        $token = bin2hex(random_bytes(16));
        $entries = sessionv(self::SESSION_KEY, []);
        $entries[$token] = $entry;
        sessionv('*' . self::SESSION_KEY, array_slice($entries, -self::KEEP, null, true));
        return $token;
    }

    /**
     * 番号の控えを取り出す。取り出した控えは削除する（1 回だけ使える）
     *
     * @return array|null 控え。なければ null
     */
    public static function take(string $token): ?array
    {
        $entries = sessionv(self::SESSION_KEY, []);
        if ($token === '' || !isset($entries[$token])) {
            return null;
        }
        $entry = $entries[$token];
        unset($entries[$token]);
        sessionv('*' . self::SESSION_KEY, $entries);
        return $entry;
    }

    private static function notice(string $message, string $token): void
    {
        include_once MODX_CORE_PATH . 'controls/child_document_list_state.class.php';
        manager()->notice($message, [
            'label' => lang('notice_undo'),
            'post' => 'index.php?a=' . self::ACTION . '&token=' . $token . ChildDocumentListState::returnQuery(),
        ]);
    }

    /**
     * 控えの操作に必要なロールの権限があるか（通常の移動 a=52・ゴミ箱から戻す a=63 と同じ）
     */
    public static function permitted(array $entry): bool
    {
        if ($entry['kind'] === 'move') {
            return evo()->hasPermission('move_document') && evo()->hasPermission('edit_document');
        }
        return (bool)evo()->hasPermission('delete_document');
    }

    /**
     * 控えの操作を元に戻す。キャッシュの消去まで行う。
     * 先に全件を確かめ、1 件でも戻せなければ何も変えない。確かめを通ったあとに途中で止まったとき
     * （プラグインが止めた・更新に失敗した）は、そこまでに戻した文書は戻ったままになる
     *
     * @param array $entry take() の控え
     * @return array ['error' => 戻せなかった理由（空なら戻した）, 'parent' => 操作の前の親（戻り先の一覧）,
     *     'docs' => 実際に戻した文書の ID]
     */
    public static function undo(array $entry): array
    {
        evo()->loadExtension('DocAPI');
        $parent = (int)(reset($entry['docs'])['parent'] ?? 0);
        $ids = array_keys($entry['docs']);
        $rows = [];
        if ($ids) {
            $rs = db()->select(
                'id, parent, deleted, deletedon',
                '[+prefix+]site_content',
                sprintf('id IN (%s)', implode(',', array_map('intval', $ids)))
            );
            while ($row = db()->getRow($rs)) {
                $rows[(int)$row['id']] = $row;
            }
        }
        // あいだに変えられた文書（もう移動されている・ゴミ箱から戻されている・完全に削除されている）があれば、戻さない
        $changed = [];
        foreach ($entry['docs'] as $id => $before) {
            if (!isset($rows[$id]) || !self::isAsLeft($entry, $rows[$id], $before)) {
                $changed[] = $id;
            }
        }
        if (!$ids || $changed) {
            return self::result(sprintf(lang('notice_undo_changed'), implode(', ', $changed)), $parent);
        }
        $result = $entry['kind'] === 'move' ? self::undoMove($entry) : self::undoTrash($entry);
        if ($result['docs']) {
            evo()->clearCache();
        }
        return self::result($result['error'], $parent, $result['docs']);
    }

    /**
     * 管理操作ログに、戻した文書 1 件ごとに ID と名前を書く
     *
     * @param array $entry take() の控え
     * @param int[] $ids undo() の docs
     */
    public static function writeLog(array $entry, array $ids): void
    {
        if (!$ids) {
            return;
        }
        include_once MODX_CORE_PATH . 'log.class.inc.php';
        $log = new logHandler;
        $rs = db()->select(
            'id, pagetitle',
            '[+prefix+]site_content',
            sprintf('id IN (%s)', implode(',', array_map('intval', $ids)))
        );
        while ($row = db()->getRow($rs)) {
            $log->initAndWriteLog(
                $entry['kind'] === 'move' ? 'Undoing resource move' : 'Undoing resource deletion',
                '',
                '',
                self::ACTION,
                (string)$row['id'],
                $row['pagetitle']
            );
        }
    }

    /** 文書が、操作した直後のままか（移動: 親が移動先のまま。削除: 同じときにゴミ箱へ移したまま） */
    private static function isAsLeft(array $entry, array $row, array $before): bool
    {
        if ($entry['kind'] === 'move') {
            return (int)$row['parent'] === (int)$entry['to'];
        }
        return (int)$row['deleted'] === 1 && (int)$row['deletedon'] === $before['deletedon'];
    }

    private static function result(string $error, int $parent = 0, array $docs = []): array
    {
        return ['error' => $error, 'parent' => $parent, 'docs' => $docs];
    }

    /** 元の親ごとにまとめて、元の親・並び順・editedby へ移し直す。確かめは通常の移動（a=52）と同じ */
    private static function undoMove(array $entry): array
    {
        $to = (int)$entry['to'];
        $groups = [];
        foreach ($entry['docs'] as $id => $origin) {
            $groups[$origin['parent']][$id] = $origin;
        }
        foreach ($groups as $parent => $origins) {
            $ids = array_keys($origins);
            $denial = manager()->moveDenial($ids, $parent, $to);
            if ($denial['message'] !== '') {
                return self::result($denial['message']);
            }
            // 親が変わらなかった文書（並び順だけが変わった）は、エイリアスの重なりを見直さない
            $conflicts = $parent === $to ? [] : evo()->doc->moveAliasConflicts($ids, $parent);
            if ($conflicts) {
                return self::result(sprintf(lang('duplicate_alias_found'), $conflicts[0]['target_id'], $conflicts[0]['alias']));
            }
        }
        $done = [];
        foreach ($groups as $parent => $origins) {
            $moved = evo()->doc->move(array_keys($origins), $parent, $origins);
            $done = array_merge($done, $moved['moved']);
            if ($moved['error'] !== '') {
                return self::result($moved['error'], 0, $done);
            }
        }
        return self::result('', 0, $done);
    }

    /** ゴミ箱から戻す。確かめと戻す処理は、ゴミ箱から戻す操作（a=63）と同じ（子孫も一緒に戻る） */
    private static function undoTrash(array $entry): array
    {
        $plans = [];
        foreach ($entry['docs'] as $id => $before) {
            if (!manager()->isDocumentInScope($id)) {
                return self::result(sprintf('%s (ID:%d)', lang('access_permission_denied'), $id));
            }
            $check = evo()->doc->restoreCheck($id);
            $reason = $check['warning'] !== '' ? $check['warning'] : manager()->movedDocumentsDenial($check);
            if ($reason !== '') {
                return self::result($reason);
            }
            $plans[$id] = $check;
        }
        $done = [];
        // 先に戻した文書と一緒に戻った文書（親と子を両方選んで削除したときの子など）。もう一度は戻さない（イベントを 2 回発火させない）
        $restored = [];
        foreach ($plans as $id => $check) {
            if (!isset($restored[$id])) {
                $warning = evo()->doc->restore($id, $check['children'], $check['ancestors']);
                if ($warning !== '') {
                    return self::result(sprintf('ID:%d %s', $id, $warning), 0, $done);
                }
                $restored += array_fill_keys(array_merge([$id], $check['children']), true);
            }
            $done[] = $id;
        }
        return self::result('', 0, $done);
    }
}
