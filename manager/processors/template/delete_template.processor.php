<?php
if (!isset($modx) || !evo()->isLoggedin()) {
    exit;
}
require_once MODX_CORE_PATH . 'element_operation.class.inc.php';
if (!evo()->hasPermission(EvoElementTypes::get('template')['permissions']['delete'])) {
    alert()->setError(3);
    alert()->dumpError();
}
$id = get_intvar('id');
if (!$id) {
    alert()->setError(2);
    alert()->dumpError();
}

// ほかの人の編集中と、すでに無いテンプレートの扱いは、ほかの種類と同じ（delete_element.processor.php）
$name = EvoElementOperation::names('template', [$id])[$id] ?? null;
$locked = manager()->editLockedBy(EvoFormFlow::screen('template', 'edit'), $id) !== '';
$reason = $name === null || $locked ? '' : (EvoElementOperation::problems('template', 'delete', [$id])[$id] ?? '');
if ($reason !== '') {
    $lines = [sprintf(lang('element_delete_refused'), $name), $reason];
    $count = EvoElementOperation::templatesInUse([$id])[$id] ?? 0;
    if ($count > 0) {
        // 名前を出すのは、開ける文書だけ
        $scope = manager()->documentScopeCondition('') ?: '1=1';
        $documents = db()->run(
            "SELECT id, pagetitle FROM [+prefix+]site_content WHERE template=? AND deleted=0 AND {$scope} ORDER BY id LIMIT 5",
            [$id]
        );
        foreach ($documents as $row) {
            $lines[] = sprintf('・%s (%d)', $row['pagetitle'], $row['id']);
        }
        if ($documents && $count > count($documents)) {
            $lines[] = sprintf(lang('element_op_page_tmplvar_more'), $count - count($documents));
        }
    }
    manager()->noticeDialog(implode('<br>', array_map('hsc', $lines)), lang('delete'));
    header('Location: ' . EvoFormFlow::url(['a' => EvoFormFlow::screen('template', 'edit'), 'id' => $id]));
    exit;
}

include __DIR__ . '/../element/delete_element.processor.php';
