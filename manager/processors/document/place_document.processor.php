<?php
// リソースを別の親の下へ置く（a=146）。リソースツリーのドラッグ（manager/media/script/tree.js の placeTreeNode()）から POST で来る。
// POST: id（動かすリソース）、parent（置く先。0 はルート）、from（ツリーに見えていた今の親）。
// 画面は移らず、結果を JSON で返す。断ったときも HTTP 200 で、ok: false と理由（message）を返す。reload: true なら、ツリーが古いので取り直させる。
// 確かめと移す処理は、移動の画面（a=52）と同じ moveDenial()・moveAliasConflicts()・move() を通す
if (!isset($modx) || !evo()->isLoggedin()) {
    exit;
}

header('Content-Type: application/json; charset=UTF-8');
echo js_value(placeDocument(post_intvar('id'), post_uintvar('parent'), post_uintvar('from')));

function placeDocument(int $id, ?int $parent, ?int $from): array
{
    if (!is_post() || !manager()->can('document.move')) {
        return placeDocumentDenied(lang('access_permission_denied'));
    }
    if (!$id || $parent === null || $from === null) {
        return placeDocumentDenied(lang('tree_place_failed'), true);
    }

    $rows = [];
    $rs = db()->select(
        'id, parent, deleted, pagetitle',
        '[+prefix+]site_content',
        sprintf('id IN (%d,%d,%d)', $id, $parent, $from)
    );
    while ($row = db()->getRow($rs)) {
        $rows[(int)$row['id']] = $row;
    }
    // ほかの人が先に動かした・削除したときは、ツリーの見た目が古い
    if (!isset($rows[$id]) || (int)$rows[$id]['parent'] !== $from || ($parent && !isset($rows[$parent]))) {
        return placeDocumentDenied(lang('tree_place_outdated'), true);
    }
    if ($rows[$id]['deleted'] || !empty($rows[$parent]['deleted'])) {
        return placeDocumentDenied(lang('tree_place_deleted'), true);
    }
    if ($parent === $from) {
        return ['ok' => true, 'message' => ''];
    }

    manager()->remove_locks(27);
    $locks = manager()->editLocks(27, [$id]);
    if ($locks) {
        return placeDocumentDenied(sprintf(lang('tree_place_locked'), $locks[$id]));
    }
    $denial = manager()->moveDenial([$id], $parent, $from);
    if ($denial['message'] !== '') {
        return placeDocumentDenied($denial['message']);
    }
    evo()->loadExtension('DocAPI');
    $conflicts = evo()->doc->moveAliasConflicts([$id], $parent);
    if ($conflicts) {
        return placeDocumentDenied(
            sprintf(lang('duplicate_alias_found'), $conflicts[0]['target_id'], $conflicts[0]['alias'])
        );
    }

    // 子ができた・なくなった親は、URL の末尾（フォルダーの /）が変わることがある
    $watched = [$id, $from, $parent];
    $before = evo()->doc->urlPaths($watched);
    $moved = evo()->doc->move([$id], $parent);
    if ($moved['moved']) {
        evo()->clearCache();
    }
    if ($moved['error'] !== '') {
        return placeDocumentDenied($moved['error'], true);
    }
    $changed = array_diff_assoc(evo()->doc->urlPaths($watched), $before);

    require_once MODX_CORE_PATH . 'document_undo.class.inc.php';
    $token = EvoDocumentUndo::rememberMove($moved['origins'], $parent);

    include_once MODX_CORE_PATH . 'log.class.inc.php';
    (new logHandler)->initAndWriteLog('', '', '', 146, (string)$id, $rows[$id]['pagetitle']);

    $result = [
        'ok' => true,
        'message' => placeDocumentMessage($id, $changed, array_column($rows, 'pagetitle', 'id')),
        'undo' => 'index.php?a=' . EvoDocumentUndo::ACTION . '&format=json&token=' . $token,
        'undoLabel' => lang('notice_undo'),
    ] + EvoDocumentUndo::placement($id, $from, $parent);

    // 移動後の URL が実在のファイル・フォルダーとぶつかるなら警告する（移動は通す）
    require_once MODX_CORE_PATH . 'url_path_conflict.class.inc.php';
    $warning = EvoUrlPathConflict::messagesForDocuments([$id]);
    if ($warning !== '') {
        $result['warning'] = ['title' => lang('notice_url_conflict_title'), 'message' => $warning];
    }
    return $result;
}

function placeDocumentDenied(string $message, bool $reload = false): array
{
    return ['ok' => false, 'message' => $message, 'reload' => $reload];
}

/**
 * 知らせの文。URL が変わったら添える。置いた先・元の親の URL が変わったときは、その名前も出す
 *
 * @param int $id 動かしたリソース
 * @param array<int, string> $changed URL が変わったリソースの ID => 新しい URL
 * @param array<int, string> $titles リソースの ID => 題名
 */
function placeDocumentMessage(int $id, array $changed, array $titles): string
{
    $message = lang('notice_moved');
    if (isset($changed[$id])) {
        $message .= lang('notice_url_changed');
    }
    foreach (array_keys(array_diff_key($changed, [$id => ''])) as $parentId) {
        $message .= sprintf(
            lang(isset($changed[$id]) ? 'notice_url_changed_also' : 'notice_url_changed_parent'),
            $titles[$parentId] ?? ''
        );
    }
    return $message;
}
