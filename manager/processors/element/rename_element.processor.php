<?php
// エレメントツリーの行で、その場で名前を変える（a=148）。manager/media/script/element-tree.js の startRename() から来る。
// GET: type・id。入力欄に入れる今の名前（value）を返す。
// POST: op=save・type・id・value。保存は EvoElementOperation::rename()。
// 結果は JSON で返す。断ったときも HTTP 200 で、ok: false と理由（message）を返す
if (!isset($modx) || !evo()->isLoggedin()) {
    exit;
}

require_once MODX_CORE_PATH . 'element_operation.class.inc.php';

$types = EvoElementTypes::listTypes();
header('Content-Type: application/json; charset=UTF-8');
echo js_value(is_post()
    ? renameElement(post_choicevar('type', $types, ''), post_intvar('id'), post_textvar('value', ''))
    : elementRenameTarget(get_choicevar('type', $types, ''), get_intvar('id')));

/** 名前を変えられるエレメントかを確かめ、今の名前を返す */
function elementRenameTarget(string $type, int $id): array
{
    if ($type === '' || !manager()->can("element.{$type}.save")) {
        return ['ok' => false, 'message' => lang('error_no_privileges')];
    }
    manager()->remove_locks(EvoFormFlow::screen($type, 'edit'));
    $problems = EvoElementOperation::problems($type, 'rename', [$id]);
    if ($problems) {
        return ['ok' => false, 'message' => $problems[$id]];
    }
    return ['ok' => true, 'value' => EvoElementOperation::names($type, [$id])[$id]];
}

function renameElement(string $type, int $id, string $value): array
{
    $target = elementRenameTarget($type, $id);
    if (!$target['ok']) {
        return $target;
    }
    $renamed = EvoElementOperation::rename($type, $id, $value);
    if ($renamed['error'] !== '') {
        return ['ok' => false, 'message' => $renamed['error']];
    }
    if (!$renamed['changed']) {
        return ['ok' => true, 'message' => ''];
    }
    include_once MODX_CORE_PATH . 'log.class.inc.php';
    (new logHandler)->initAndWriteLog(
        "Renaming element in the tree ({$type})",
        '',
        '',
        148,
        (string) $id,
        EvoElementOperation::names($type, [$id])[$id]
    );
    // スニペットの呼び出しは書き換えない（編集画面で名前を変えたときと同じ）ので、利用者に知らせる
    $message = lang('notice_renamed');
    if ($type === 'snippet') {
        $message .= sprintf(lang('notice_snippet_calls_kept'), $target['value']);
    }
    return ['ok' => true, 'message' => $message];
}
