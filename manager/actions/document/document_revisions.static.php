<?php
// 変更履歴（a=153）。rev が無ければ一覧、あればその内容の比較。決まりは assets/docs/revisions.md
if (!isset($modx) || !evo()->isLoggedin()) {
    exit;
}
require_once MODX_CORE_PATH . 'document_revision_view.class.inc.php';
include_once MODX_CORE_PATH . 'controls/data_table.class.php';

$id = get_intvar('id');
if (!$id) {
    alert()->setError(1);
    alert()->dumpError();
}
if (!manager()->canOpenDocumentEditor($id)) {
    alert()->setError(3);
    alert()->dumpError();
}

$current = EvoDocumentContent::read($id);
if ($current === null) {
    alert()->setError(1);
    alert()->dumpError();
}
$title = $current['fields']['pagetitle'];
$_SESSION['itemname'] = $title;

$revision = null;
if (get_intvar('rev')) {
    $revision = EvoRevisionStore::find(get_intvar('rev'));
    if (!$revision || $revision['type'] !== EvoDocumentRevision::TYPE || (int)$revision['target_id'] !== $id) {
        alert()->setError(5, lang('revision_not_found'));
        alert()->dumpError();
    }
}
$heading = sprintf(lang('revision_title'), hsc($title));
?>
<h1><?= $heading ?></h1>
<div id="actions">
    <ul class="actionButtons">
        <?php if ($revision) : ?>
            <li><a href="<?= hsc(EvoDocumentRevisionView::url($id)) ?>"><?= lang('revision_back_to_list') ?></a></li>
        <?php endif; ?>
        <?php if (manager()->can('document.edit')) : ?>
            <li><a href="index.php?a=27&amp;id=<?= $id ?>"><?= lang('revision_open_editor') ?></a></li>
        <?php endif; ?>
    </ul>
</div>
<?php
if (!$revision) :
    $rows = EvoDocumentRevisionView::rows($id);
    $lastId = $rows ? end($rows)['id'] : 0;
    $table = new DataTable(
        [
            [
                'key' => 'createdon',
                'label' => lang('revision_date'),
                'html' => true,
                'format' => static function ($value, array $row) use ($id) {
                    return sprintf(
                        '<a href="%s">%s</a>%s',
                        hsc(EvoDocumentRevisionView::url($id, ['rev' => $row['id']])),
                        hsc(evo()->toDateFormat($value)),
                        $row['isCurrent'] ? ' <span class="revision-current">' . hsc(lang('revision_current')) . '</span>' : ''
                    );
                },
            ],
            [
                'key' => 'changes',
                'label' => lang('revision_changes'),
                'format' => static function ($value, array $row) use ($lastId) {
                    return $row['id'] === $lastId ? lang('revision_oldest') : (implode('、', $value) ?: '-');
                },
            ],
            ['key' => 'source', 'label' => lang('revision_source')],
            ['key' => 'user', 'label' => lang('revision_user')],
        ],
        ['id' => 'document-revisions', 'emptyMessage' => lang('revision_none')]
    );
    ?>
    <div class="section">
        <div class="sectionBody">
            <p><?= lang('revision_intro') ?></p>
            <?php if (EvoRevisionStore::keep() === 0) : ?>
                <div class="errmsg"><?= lang('revision_disabled') ?></div>
            <?php elseif ($rows && !$rows[0]['isCurrent']) : ?>
                <div class="errmsg"><?= lang('revision_unrecorded') ?></div>
            <?php endif; ?>
            <?= $table->render($rows) ?>
        </div>
    </div>
<?php else :
    $ids = array_map('intval', array_column(EvoRevisionStore::all(EvoDocumentRevision::TYPE, $id), 'id'));
    $position = array_search((int)$revision['id'], $ids, true);
    $newerId = $ids[$position - 1] ?? 0;
    $olderId = $ids[$position + 1] ?? 0;
    $content = EvoRevisionStore::decode($revision['content']);
    $isCurrent = $content === $current;

    // 比べる相手。今の内容と同じ記録は、比べても違いが無いので、1 つ前の記録との違いを先に出す
    $with = get_choicevar('with', ['current', 'previous'], $isCurrent && $olderId ? 'previous' : 'current');
    if ($with === 'previous' && $olderId) {
        [$before, $after] = [EvoDocumentRevisionView::content($olderId), $content];
        $sides = [lang('revision_side_previous'), lang('revision_side_this')];
    } else {
        $with = 'current';
        [$before, $after] = [$content, $current];
        $sides = [lang('revision_side_this'), lang('revision_side_current')];
    }
    $items = EvoDocumentRevisionView::differences($before, $after);
    $messages = [
        'before' => $sides[0],
        'after' => $sides[1],
        'markup' => lang('revision_show_markup'),
        'markupOnly' => lang('revision_markup_only'),
        'tooDifferent' => lang('revision_too_different'),
        'expand' => lang('revision_expand'),
        'empty' => lang('revision_empty_value'),
    ];
    $userId = (int)$revision['createdby'];
    $link = static function (int $revisionId, string $label) use ($id, $with) {
        return $revisionId
            ? sprintf('<a href="%s">%s</a>', hsc(EvoDocumentRevisionView::url($id, ['rev' => $revisionId, 'with' => $with])), hsc($label))
            : sprintf('<span class="revision-nav-none">%s</span>', hsc($label));
    };
    ?>
    <div class="section">
        <div class="sectionBody revision-compare">
            <div class="revision-head">
                <h2>
                    <?= hsc(evo()->toDateFormat($revision['createdon'])) ?>
                    <?php if ($isCurrent) : ?><span class="revision-current"><?= lang('revision_current') ?></span><?php endif; ?>
                </h2>
                <p>
                    <?= hsc(lang('revision_source_' . $revision['source'])) ?>
                    / <?= hsc(lang('revision_user') . ': ' . EvoDocumentRevisionView::userName($userId, EvoDocumentRevisionView::userNames([$userId]))) ?>
                </p>
                <p class="revision-nav"><?= $link($olderId, lang('revision_older')) ?> <?= $link($newerId, lang('revision_newer')) ?></p>
            </div>
            <p class="revision-modes">
                <?php foreach (['current' => 'revision_with_current', 'previous' => 'revision_with_previous'] as $mode => $label) : ?>
                    <?php if ($mode === 'previous' && !$olderId) {
                        continue;
                    } ?>
                    <a class="button"<?= $mode === $with ? ' aria-current="true"' : '' ?>
                       href="<?= hsc(EvoDocumentRevisionView::url($id, ['rev' => $revision['id'], 'with' => $mode])) ?>"><?= lang($label) ?></a>
                <?php endforeach; ?>
            </p>
            <?php if ($items) : ?>
                <p class="revision-legend"><del><?= hsc($sides[0]) ?></del> <ins><?= hsc($sides[1]) ?></ins></p>
            <?php else : ?>
                <p><?= lang('revision_no_difference') ?></p>
            <?php endif; ?>
            <?php if (EvoDocumentRevisionView::hasDeletedTmplvar($before, $after)) : ?>
                <p><?= lang('revision_deleted_tmplvar_note') ?></p>
            <?php endif; ?>
            <div id="revisionDiff"></div>
            <p class="revision-note"><?= lang('revision_files_note') ?></p>
        </div>
    </div>
    <script type="application/json" id="revisionDiffData"><?= js_value(['items' => $items, 'messages' => $messages]) ?></script>
    <script src="<?= manager_asset('media/script/jsdiff/diff.min.js') ?>" data-shell-once="Diff"></script>
    <script src="<?= manager_asset('media/script/revision-diff.js') ?>"></script>
<?php endif;
