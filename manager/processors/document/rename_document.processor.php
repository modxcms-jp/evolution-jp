<?php
// リソースツリーの行で、その場で名前を変える（a=147）。manager/media/script/resource-tree.js の startRename() から来る。
// GET: id。入力欄に入れる今の値（value）と、変える項目（field。ツリーに出ている名前の元の列）を返す。
// POST: op=save・id・field（GET で受け取ったもの）・value。保存は DocAPI の rename()。
// 結果は JSON で返す。断ったときも HTTP 200 で、ok: false と理由（message）を返す。reload: true なら、ツリーが古いので取り直させる
if (!isset($modx) || !evo()->isLoggedin()) {
    exit;
}

include_once MODX_CORE_PATH . 'controls/resource_tree.class.php';

// 文書のイベントのプラグインは、保存する文書の ID をグローバルの $id から読むことがある（編集画面の保存と同じ）
$id = is_post() ? post_intvar('id') : get_intvar('id');

header('Content-Type: application/json; charset=UTF-8');
echo js_value(is_post() ? renameDocument($id) : renameTarget($id));

/**
 * 名前を変えられるリソースかを確かめ、変える項目と今の値を返す
 */
function renameTarget(int $id): array
{
    if (!manager()->can('document.rename')) {
        return renameDenied(lang('access_permission_denied'));
    }
    $row = db()->getRow(db()->select('id, parent, pagetitle, menutitle, alias, deleted, published, editedby', '[+prefix+]site_content', 'id=' . $id));
    if (!$row) {
        return renameDenied(lang('tree_place_outdated'), true);
    }
    evo()->loadExtension('REVISION');
    // 下書きのあるリソースは、公開の権限が無ければ編集画面を開けない（DocumentMenu の「編集」を隠す条件と同じ）
    if (!manager()->isDocumentInScope($id)
        || !manager()->canOpenUnpublished($row['published'], $row['editedby'])
        || (!evo()->hasPermission('publish_document') && evo()->revision->getRevisionStatus($id) !== 'nodraft')
    ) {
        return renameDenied(lang('access_permission_denied'));
    }
    if ($row['deleted']) {
        return renameDenied(lang('tree_rename_deleted'), true);
    }
    $field = ResourceTree::renameField($row);
    if ($field === null) {
        return renameDenied(lang('tree_rename_field_changed'), true);
    }
    manager()->remove_locks(27);
    $locks = manager()->editLocks(27, [$id]);
    if ($locks) {
        return renameDenied(sprintf(lang('tree_rename_locked'), $locks[$id]));
    }
    evo()->loadExtension('DocAPI');
    return [
        'ok' => true,
        'id' => $id,
        'parent' => (int)$row['parent'],
        'field' => $field,
        'label' => lang(DocAPI::FIELD_LENGTH_LIMITS[$field][0]),
        'value' => (string)$row[$field],
    ];
}

function renameDocument(int $id): array
{
    $target = renameTarget($id);
    if (!$target['ok']) {
        return $target;
    }
    // 入力のあいだに、ツリーに出す名前の設定か、メニュータイトルの有無が変わった
    if (post_strvar('field') !== $target['field']) {
        return renameDenied(lang('tree_rename_field_changed'), true);
    }

    $before = evo()->doc->urlPaths([$id]);
    $columns = 'pagetitle, menutitle, alias, contentType, isfolder';
    $rowBefore = db()->getRow(db()->select($columns, '[+prefix+]site_content', 'id=' . $id));
    $renamed = evo()->doc->rename($id, $target['field'], post_textvar('value', ''));
    if ($renamed['error'] !== '') {
        return renameDenied($renamed['error']);
    }
    $result = ['ok' => true, 'id' => $id, 'parent' => $target['parent'], 'message' => ''];
    if (!$renamed['changed']) {
        return $result;
    }

    $row = db()->getRow(db()->select($columns . ', parent', '[+prefix+]site_content', 'id=' . $id));
    include_once MODX_CORE_PATH . 'log.class.inc.php';
    (new logHandler)->initAndWriteLog('', '', '', 147, (string)$id, $row['pagetitle']);

    $result['parent'] = (int)$row['parent'];
    // 開いている投稿画面の欄を合わせるための、変わった項目（document-form.js）
    $result['fields'] = array_diff_assoc(array_diff_key($row, ['parent' => 0]), $rowBefore);
    // プラグインが親を変えたときは、移動と同じく親の欄も合わせる
    if ($result['parent'] !== $target['parent']) {
        require_once MODX_CORE_PATH . 'document_undo.class.inc.php';
        $result['placement'] = EvoDocumentUndo::placement($id, $target['parent'], $result['parent']);
    }
    $result['message'] = lang('notice_renamed')
        . (evo()->doc->urlPaths([$id]) !== $before ? lang('notice_url_changed') : '');
    // 変えたあとの URL が実在のファイル・フォルダーとぶつかるなら警告する（変更は通す）
    require_once MODX_CORE_PATH . 'url_path_conflict.class.inc.php';
    $warning = EvoUrlPathConflict::messagesForDocuments([$id]);
    if ($warning !== '') {
        $result['warning'] = ['title' => lang('notice_url_conflict_title'), 'message' => $warning];
    }
    return $result;
}

function renameDenied(string $message, bool $reload = false): array
{
    return ['ok' => false, 'message' => $message, 'reload' => $reload];
}
