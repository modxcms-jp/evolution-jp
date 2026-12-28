<?php
// エレメントの一覧（a=138〜142）でチェックした行への、まとめての操作（a=144）。
// URL: index.php?a=144&type=<種類>&op=<操作>&<一覧の状態（q・category・page・orderby・orderdir）>
// POST: batch[]（エレメントの id）、to_category（カテゴリーの変更だけ）、new_category（同じ。空でなければ to_category より優先し、その名前のカテゴリーへ移す。無ければ作る。format=json のときだけ）、force（確認の画面から。テンプレート変数の値の確認だけを省く）。
// 操作できないもの（使用中・編集中など）が混ざるときと、値のあるテンプレート変数を消すときは、何も変えずに確認の画面を出す。
// format=json を付けると、画面を移らずに結果を JSON（ok・message・reload）で返す（エレメントツリーの行のメニュー。element-tree.js）。
// このときは確認の画面を出さず、操作できないものが 1 つでもあれば、何も変えずに理由を返す。
// reload: true なら、受け取った側が管理画面ごと読み直して、message を知らせる。
// 値のあるテンプレート変数の削除は、何も変えずに ok: false・confirm: true で確認の文を返す（force を付けて送り直すと消す）。
// 削除できたときの undo は、「元に戻す」が POST する URL（ゴミ箱へ移した行が無ければ空文字）。
// 管理操作ログは 1 件ごとに書くので、index.php の末尾の ID の無い 1 行は書かない（index.php の記録しない番号）
if (!isset($modx) || !evo()->isLoggedin()) {
    exit;
}

require_once MODX_CORE_PATH . 'element_list.class.inc.php';
require_once MODX_CORE_PATH . 'element_operation.class.inc.php';
require_once MODX_CORE_PATH . 'element_trash_list.class.inc.php';
require_once MODX_CORE_PATH . 'controls/list_selection.class.php';
include_once MODX_CORE_PATH . 'log.class.inc.php';

$type = get_choicevar('type', EvoElementTypes::listTypes(), '');
$operations = EvoElementTypes::operations($type);
$op = get_choicevar('op', array_keys($operations), '');
if ($type === '' || $op === '') {
    alert()->setError(2);
    alert()->dumpError();
}
$definition = EvoElementTypes::get($type);
$operation = $operations[$op];
$asJson = get_choicevar('format', ['json'], '') === 'json';
if (!isset(EvoElementOperation::available($type)[$op])) {
    if ($asJson) {
        elementOperationJson(false, lang('access_permission_denied'));
        return;
    }
    alert()->setError(3);
    alert()->dumpError();
}
$ids = EvoListSelection::postedIds('batch[]');
if (!$ids) {
    alert()->setError(2);
    alert()->dumpError();
}

$noun = lang($definition['title']);
$opLabel = lang($operation['label']);
$returnUrl = EvoElementList::returnUrl($type, !empty($operation['refresh']));

$category = 0;
$newCategory = $asJson && $op === 'category' ? manager()->normalizeElementName(post_textvar('new_category', '')) : '';
if ($newCategory !== '') {
    $error = EvoElementCategory::nameError($newCategory, []);
    if ($error !== '') {
        elementOperationJson(false, sprintf(lang($error), $newCategory, EvoElementCategory::NAME_MAX_LENGTH));
        return;
    }
} elseif ($op === 'category') {
    // 移し先は 0（カテゴリーなし）か、実在するカテゴリーだけ
    $target = post_uintvar('to_category');
    $exists = $target === 0 || ($target !== null && db()->getValue(
        db()->select('COUNT(*)', '[+prefix+]categories', where('id', '=', $target))
    ) > 0);
    if (!$exists) {
        if ($asJson) {
            elementOperationJson(false, lang('category_not_found'));
            return;
        }
        manager()->noticeDialog(hsc(lang('category_not_found')), $opLabel);
        header('Location: ' . $returnUrl);
        return;
    }
    $category = (int) $target;
}

$problems = EvoElementOperation::problems($type, $op, $ids);
if ($asJson && $problems) {
    elementOperationJson(false, implode("\n", $problems));
    return;
}
$operable = array_values(array_diff($ids, array_keys($problems)));
$usage = [];
if ($op === 'delete' && $type === 'tmplvar' && $operable && !post_boolvar('force')) {
    $usage = EvoElementOperation::tmplvarUsage($operable);
}
if ($asJson && $usage) {
    // エレメントツリーの削除は 1 件ずつ
    $id = (int) array_key_first($usage);
    elementOperationJson(
        false,
        sprintf(lang('element_op_confirm_values'), EvoElementOperation::names($type, [$id])[$id] ?? '', $usage[$id]),
        ['confirm' => true]
    );
    return;
}

// 理由の一覧（ID・名前・理由）。名前は見つかったものだけ
$names = EvoElementOperation::names($type, array_keys($problems));
$problemLines = [];
foreach ($problems as $id => $reason) {
    $problemLines[] = sprintf(
        'ID %d%s: %s',
        $id,
        isset($names[$id]) ? '  ' . $names[$id] : '',
        $reason
    );
}

if (!$operable) {
    // 操作できるものが 1 件も無い。画面は出さず、理由を知らせて一覧へ戻る
    $html = hsc(sprintf(lang('element_op_page_problems'), $noun));
    foreach ($problemLines as $line) {
        $html .= '<br>' . hsc($line);
    }
    manager()->noticeDialog($html, $opLabel);
    header('Location: ' . $returnUrl);
    return;
}

if ($problemLines || $usage) {
    // 確認の画面。続けるボタンは、操作できる id と force=1 を同じ URL へ POST する（消せないものの判定は毎回やり直す）
    $query = ['a' => 144, 'type' => $type, 'op' => $op] + EvoElementList::returnParams($type);
    $form = '<form id="element-operation-form" method="post" action="' . hsc(EvoFormFlow::url($query)) . '">'
        . '<input type="hidden" name="force" value="1">';
    foreach ($operable as $id) {
        $form .= '<input type="hidden" name="batch[]" value="' . (int) $id . '">';
    }
    if ($op === 'category') {
        $form .= '<input type="hidden" name="to_category" value="' . (int) $category . '">';
    }
    $form .= '</form>';
    $continue = sprintf(
        lang(($problemLines ? null : $operation['continue_all'] ?? null) ?? $operation['continue']),
        count($operable)
    );
    $cancelUrl = EvoFormFlow::closeUrl($type, EvoElementList::returnParams($type));

    $usageNames = EvoElementOperation::names($type, array_keys($usage));
    include_once(MODX_MANAGER_PATH . 'actions/header.inc.php');
    ?>
    <h1><?= hsc(sprintf(lang($operation['title']), $noun)) ?></h1>

    <div id="actions">
        <ul class="actionButtons">
            <li><button type="submit" form="element-operation-form"><?= hsc($continue) ?></button></li>
            <li><a href="<?= hsc($cancelUrl) ?>"><?= hsc(lang('cancel')) ?></a></li>
        </ul>
    </div>

    <div class="section">
        <div class="sectionBody">
            <?= $form ?>
            <?php if ($problemLines) { ?>
                <p><?= hsc(sprintf(lang('element_op_page_problems'), $noun)) ?></p>
                <ul>
                    <?php foreach ($problemLines as $line) { ?>
                        <li><?= hsc($line) ?></li>
                    <?php } ?>
                </ul>
            <?php } ?>
            <?php if ($usage) { ?>
                <p><?= hsc(lang('element_op_page_tmplvar_values')) ?></p>
                <ul>
                    <?php foreach ($usage as $id => $count) { ?>
                        <?php $documents = EvoElementOperation::tmplvarDocuments($id, 10); ?>
                        <li>
                            <?= hsc(sprintf('ID %d  %s', $id, $usageNames[$id] ?? '')) ?>
                            <?= hsc(sprintf(lang('element_op_page_tmplvar_count'), $count)) ?>
                            <ul>
                                <?php foreach ($documents as $document) { ?>
                                    <li><a href="<?= hsc(EvoFormFlow::url(['a' => EvoFormFlow::screen('document', 'edit'), 'id' => (int) $document['id']])) ?>"><?= hsc($document['pagetitle']) ?></a></li>
                                <?php } ?>
                            </ul>
                            <?php if ($count > count($documents)) { ?>
                                <p><?= hsc(sprintf(lang('element_op_page_tmplvar_more'), $count - count($documents))) ?></p>
                            <?php } ?>
                        </li>
                    <?php } ?>
                </ul>
            <?php } ?>
        </div>
    </div>
    <?php
    include_once(MODX_MANAGER_PATH . 'actions/footer.inc.php');
    exit;
}

if ($newCategory !== '') {
    // 操作できないときに空のカテゴリーを残さないように、ここで作る
    $category = manager()->resolveElementCategory(0, $newCategory);
    if (!$category) {
        elementOperationJson(false, lang('element_tree_failed'));
        return;
    }
}

// 実行。管理操作ログは 1 件ごとに書く（削除は今の削除の番号、ほかは 144）
$log = new logHandler;
$trashIds = [];
$done = EvoElementOperation::run($type, $op, $operable, $category, function ($id, $name, $trashId) use ($log, $op, $type, $definition, &$trashIds) {
    if ($trashId) {
        $trashIds[] = $trashId;
    }
    $log->initAndWriteLog(
        $op === 'delete' ? '' : sprintf('Changing elements from the list (%s: %s)', $type, $op),
        '',
        '',
        $op === 'delete' ? $definition['actions']['delete'] : 144,
        (string) $id,
        $name
    );
});
if ($asJson) {
    if ($done < count($operable)) {
        elementOperationJson(false, sprintf(lang('element_op_stopped'), count($operable), $done));
        return;
    }
    $extra = ['reload' => EvoElementTypes::reloadsManager($type, $op)];
    if ($op === 'delete') {
        $extra['undo'] = $trashIds ? EvoElementTrashList::undoUrl($type, $trashIds, ['format' => 'json']) : '';
    }
    elementOperationJson(true, sprintf(lang($operation['notice']), $done, $noun), $extra);
    return;
}
if ($done < count($operable)) {
    manager()->noticeDialog(hsc(sprintf(lang('element_op_stopped'), count($operable), $done)), $opLabel);
}
if ($done) {
    if ($op === 'delete') {
        EvoElementTrashList::noticeDeleted($type, $done, $trashIds);
    } else {
        manager()->notice(sprintf(lang($operation['notice']), $done, $noun));
    }
}
header('Location: ' . $returnUrl);

function elementOperationJson(bool $ok, string $message, array $extra = []): void
{
    header('Content-Type: application/json; charset=UTF-8');
    echo js_value($extra + ['ok' => $ok, 'message' => $message, 'reload' => false]);
}
