<?php
// リソースを別の親の下や、行の間へ置く（a=146）。リソースツリーのドラッグ（manager/media/script/resource-tree.js の placeTreeNode()）から POST で来る。
// POST: id（動かすリソース）、parent（置く先。0 はルート）、from（ツリーに見えていた今の親）。
// 行の間へ入れるときは、ref（隣の行のリソース）・side（before・after。ref の前か後ろか）・sort（画面のツリーの並び）も来る。
// 画面は移らず、結果を JSON で返す。断ったときも HTTP 200 で、ok: false と理由（message）を返す。reload: true なら、ツリーが古いので取り直させる。
// 確かめと移す処理は、移動の画面（a=52）と同じ moveDenial()・moveAliasConflicts()・move() を通す。並べ替えは placeBeside()
if (!isset($modx) || !evo()->isLoggedin()) {
    exit;
}

include_once MODX_CORE_PATH . 'controls/resource_tree.class.php';

header('Content-Type: application/json; charset=UTF-8');
echo js_value(placeDocument(
    post_intvar('id'),
    post_uintvar('parent'),
    post_uintvar('from'),
    post_uintvar('ref'),
    post_choicevar('side', ['before', 'after'], '')
));

function placeDocument(int $id, ?int $parent, ?int $from, ?int $ref, string $side): array
{
    if (!is_post() || !manager()->can('document.move')) {
        return placeDocumentDenied(lang('access_permission_denied'));
    }
    if (!$id || $parent === null || $from === null || ($ref === null) !== ($side === '') || $ref === $id) {
        return placeDocumentDenied(lang('tree_place_failed'), true);
    }

    $rows = [];
    $rs = db()->select(
        'id, parent, menuindex, editedby, deleted, pagetitle',
        '[+prefix+]site_content',
        sprintf('id IN (%d,%d,%d,%d)', $id, $parent, $from, (int)$ref)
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
    if ($ref !== null) {
        if (!isset($rows[$ref]) || (int)$rows[$ref]['parent'] !== $parent) {
            return placeDocumentDenied(lang('tree_place_outdated'), true);
        }
        // 別のタブなどで並びを変えたあとは、画面の行の間とサーバーの並びが合わない
        $sort = ResourceTree::sortKey();
        if (post_strvar('sort') !== $sort || strpos($sort, 'menuindex ') !== 0) {
            return placeDocumentDenied(lang('tree_place_sort_changed'), true);
        }
    } elseif ($parent === $from) {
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
    if ($parent === $from) {
        // 並べ替えは兄弟の番号も書き換えるので、親が変わらなくても、その親の下に置ける権限を求める
        $denied = manager()->parentChangeDeniedMessage([$id], $parent);
        return $denied !== '' ? placeDocumentDenied($denied) : reorderDocument($rows[$id], $ref, $side);
    }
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
    $placed = null;
    if ($moved['error'] === '' && $ref !== null) {
        $placed = evo()->doc->placeBeside($id, $ref, $side === 'after');
    }
    if ($moved['moved']) {
        evo()->clearCache();
    }
    if ($moved['error'] !== '') {
        return placeDocumentDenied($moved['error'], true);
    }
    // 移したあとに位置だけを決められなかったときは、移動の成功として扱い（「元に戻す」も出す）、末尾に入ったことを添える
    $atEnd = $placed !== null && $placed['error'] !== '';
    if ($atEnd) {
        $placed = null;
    }
    $changed = array_diff_assoc(evo()->doc->urlPaths($watched), $before);

    $result = placedDocument(
        $rows[$id],
        $parent,
        placeDocumentMessage($id, $changed, array_column($rows, 'pagetitle', 'id'))
            . ($atEnd ? lang('notice_placed_at_end') : ''),
        $moved['origins'],
        $placed
    );

    // 移動後の URL が実在のファイル・フォルダーとぶつかるなら警告する（移動は通す）
    require_once MODX_CORE_PATH . 'url_path_conflict.class.inc.php';
    $warning = EvoUrlPathConflict::messagesForDocuments([$id]);
    if ($warning !== '') {
        $result['warning'] = ['title' => lang('notice_url_conflict_title'), 'message' => $warning];
    }
    return $result;
}

/**
 * 同じ親の中で並べ替える
 *
 * @param array $row 動かすリソースの、動かす前の行
 */
function reorderDocument(array $row, int $ref, string $side): array
{
    $id = (int)$row['id'];
    $placed = evo()->doc->placeBeside($id, $ref, $side === 'after');
    if ($placed['error'] !== '') {
        evo()->clearCache();
        return placeDocumentDenied($placed['error'], true);
    }
    if (!$placed['changed']) {
        // 画面では別の場所に見えていたのに、もうその位置にある。ほかの操作で並びが変わっているので、ツリーを取り直させる
        return ['ok' => true, 'message' => '', 'reload' => true];
    }
    evo()->clearCache();
    $origin = ['parent' => $row['parent'], 'menuindex' => $row['menuindex'], 'editedby' => $row['editedby']];
    return placedDocument($row, (int)$row['parent'], lang('notice_reordered'), [$id => $origin], $placed);
}

/**
 * 動かしたあとの共通の処理。「元に戻す」の控えと管理操作ログを書き、応答を作る
 *
 * @param array $row 動かしたリソースの、動かす前の行
 * @param array $origins 動かす前の値（DocAPI の move() の origins の形）
 * @param array|null $placed 行の間に入れたときの、placeBeside() の結果（入れられなかったときは null）
 */
function placedDocument(array $row, int $parent, string $message, array $origins, ?array $placed): array
{
    $id = (int)$row['id'];
    require_once MODX_CORE_PATH . 'document_undo.class.inc.php';
    $token = EvoDocumentUndo::rememberMove($origins, $parent, $placed);

    include_once MODX_CORE_PATH . 'log.class.inc.php';
    (new logHandler)->initAndWriteLog('', '', '', 146, (string)$id, $row['pagetitle']);

    return [
        'ok' => true,
        'message' => $message,
        'undo' => 'index.php?a=' . EvoDocumentUndo::ACTION . '&format=json&token=' . $token,
        'undoLabel' => lang('notice_undo'),
    ] + EvoDocumentUndo::placement($id, (int)$row['parent'], $parent, $placed['shift'] ?? []);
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
