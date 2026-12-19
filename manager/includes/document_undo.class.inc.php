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
     * @param array $origins 文書の ID => ['parent' => 移す前の親, 'menuindex' => 移す前の並び順]（DocAPI の move() の origins）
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
            'id, deletedon',
            '[+prefix+]site_content',
            sprintf('id IN (%s) AND deleted=1', implode(',', array_map('intval', $ids)))
        );
        while ($row = db()->getRow($rs)) {
            $docs[(int)$row['id']] = (int)$row['deletedon'];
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
     * @param array $origins 文書の ID => ['parent' => 移す前の親, 'menuindex' => 移す前の並び順]
     * @param int $movedTo 移動先
     */
    public static function rememberMove(array $origins, int $movedTo): string
    {
        $docs = [];
        foreach ($origins as $id => $origin) {
            $docs[(int)$id] = ['parent' => (int)$origin['parent'], 'menuindex' => (int)$origin['menuindex']];
        }
        return self::remember(['kind' => 'move', 'docs' => $docs, 'to' => $movedTo]);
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
     * 控えの操作を元に戻す。先に全件を確かめ、1 件でも戻せなければ何も変えない。キャッシュの消去まで行う
     *
     * @param array $entry take() の控え
     * @return array ['error' => 戻せなかった理由（空なら戻した）, 'parent' => 戻した文書の親（戻り先の一覧）,
     *     'docs' => 戻した文書の ID]
     */
    public static function undo(array $entry): array
    {
        evo()->loadExtension('DocAPI');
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
            return self::result(sprintf(lang('undo_changed'), implode(', ', $changed)));
        }
        $result = $entry['kind'] === 'move' ? self::undoMove($entry) : self::undoTrash($entry, $rows);
        if ($result['docs']) {
            evo()->clearCache();
        }
        return $result;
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
    private static function isAsLeft(array $entry, array $row, $before): bool
    {
        if ($entry['kind'] === 'move') {
            return (int)$row['parent'] === (int)$entry['to'];
        }
        return (int)$row['deleted'] === 1 && (int)$row['deletedon'] === (int)$before;
    }

    private static function result(string $error, int $parent = 0, array $docs = []): array
    {
        return ['error' => $error, 'parent' => $parent, 'docs' => $docs];
    }

    /** 元の親ごとにまとめて、元の親と並び順へ移し直す。確かめは通常の移動（a=52）と同じ */
    private static function undoMove(array $entry): array
    {
        $to = (int)$entry['to'];
        $groups = [];
        foreach ($entry['docs'] as $id => $origin) {
            $groups[$origin['parent']][$id] = $origin['menuindex'];
        }
        foreach ($groups as $parent => $menuindexes) {
            $ids = array_keys($menuindexes);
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
        foreach ($groups as $parent => $menuindexes) {
            $moved = evo()->doc->move(array_keys($menuindexes), $parent, $menuindexes);
            if ($moved['error'] !== '') {
                return self::result($moved['error'], 0, $done ?: array_keys($menuindexes));
            }
            $done = array_merge($done, array_keys($menuindexes));
        }
        return self::result('', (int)array_key_first($groups), $done);
    }

    /** ゴミ箱から戻す。確かめと戻す処理は、ゴミ箱から戻す操作（a=63）と同じ（子孫も一緒に戻る） */
    private static function undoTrash(array $entry, array $rows): array
    {
        $plans = [];
        foreach ($entry['docs'] as $id => $deletedon) {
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
        foreach ($plans as $id => $check) {
            $warning = evo()->doc->restore($id, $check['children'], $check['ancestors']);
            if ($warning !== '') {
                return self::result(sprintf('ID:%d %s', $id, $warning), 0, $done);
            }
            $done[] = $id;
        }
        return self::result('', (int)$rows[$done[0]]['parent'], $done);
    }
}
