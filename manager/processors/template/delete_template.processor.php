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
        $from = '[+prefix+]site_content sc WHERE sc.template=? AND sc.deleted=0 AND ' . manager()->visibleDocumentsCondition('sc');
        $visible = (int) db()->run("SELECT COUNT(*) AS n FROM {$from}", [$id])[0]['n'];
        $documents = db()->run("SELECT sc.id, sc.pagetitle FROM {$from} ORDER BY sc.id LIMIT 5", [$id]);
        foreach ($documents as $row) {
            $lines[] = sprintf('・%s (%d)', $row['pagetitle'], $row['id']);
        }
        if ($visible > count($documents)) {
            $lines[] = sprintf(lang('element_op_page_tmplvar_more'), $visible - count($documents));
        }
        if ($count > $visible) {
            $lines[] = sprintf(lang('resources_hidden_by_permission'), $count - $visible);
        }
    }
    manager()->noticeDialog(implode('<br>', array_map('hsc', $lines)), lang('delete'));
    header('Location: ' . EvoFormFlow::url(['a' => EvoFormFlow::screen('template', 'edit'), 'id' => $id]));
    exit;
}

include __DIR__ . '/../element/delete_element.processor.php';
