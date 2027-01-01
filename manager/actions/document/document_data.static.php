<?php
/**
 * @var array $_lang
 */
if (!isset($modx) || !evo()->isLoggedin()) {
    exit;
}

$id = get_intvar('id');
evo()->loadExtension('DocAPI');

// 開ける条件は編集画面（a=27）と同じ。判定は ManagerAPI::documentEditorDenial()
$denial = manager()->documentEditorDenial($id);
if ($denial === 'invalid_id') {
    alert()->setError(1);
    alert()->dumpError();
}
if ($denial === 'document_group') {
    alert()->setError(3, lang('access_permission_denied'));
    alert()->dumpError();
}
if ($denial !== '') {
    alert()->setError(3);
    alert()->dumpError();
}

// 時刻の来た予約は、開けるかを確かめたあとに反映する（開けない人の要求では動かさない）
evo()->updatePublishStatus();

// Get the document content
$content = db()->getRow(db()->select('*', '[+prefix+]site_content', sprintf('id=%d', $id)));
if (!$content) {
    // 未公開の文書を開けない利用者には、無い ID も、開けない文書と同じ答えにする（API と同じ）
    alert()->setError(evo()->hasPermission('view_unpublished') ? 7 : 3);
    alert()->dumpError();
}

/**
 * "General" tab setup
 */
// 以前の版で作った複製（editedby=0）や削除済みユーザーでは該当行が無いため、既定値を入れておく
$createdbyname = '';
$editedbyname = '';

$rs = db()->select(
    'username',
    '[+prefix+]manager_users',
    sprintf("id='%s'", $content['createdby'])
);
if ($row = db()->getRow($rs)) {
    $createdbyname = $row['username'];
}

// Get Editor's username
$rs = db()->select(
    'username',
    '[+prefix+]manager_users',
    sprintf("id='%s'", $content['editedby'])
);
if ($row = db()->getRow($rs)) {
    $editedbyname = $row['username'];
}

// Get Template name
$rs = db()->select(
    'templatename',
    '[+prefix+]site_templates',
    sprintf("id='%s'", entity('template'))
);
if ($row = db()->getRow($rs)) {
    $templatename = $row['templatename'];
} else {
    $templatename = 'blank';
}

// Set the item name for logging
$_SESSION['itemname'] = $content['pagetitle'];

foreach ($content as $k => $v) {
    $content[$k] = hsc($v);
}

function entity($key, $default = null)
{
    global $content;
    return $content[$key] ?? $default;
}

include_once MODX_CORE_PATH . 'controls/child_document_list_state.class.php';
if (isset($content['parent']) && $content['parent'] != 0) {
    $cancelUrl = ChildDocumentListState::listUrl((int) $content['parent']);
} elseif (get_intvar('pid')) {
    $cancelUrl = ChildDocumentListState::listUrl(get_intvar('pid'));
} else {
    $cancelUrl = 'index.php?a=2';
}
?>
<h1><?= lang('doc_data_title') ?></h1>

<div id="actions">
    <ul class="actionButtons">
        <?php if (manager()->can('document.edit')) : ?>
            <li class="primary">
                <a href="#" data-doc-action="edit" data-doc-id="<?= (int) $id ?>">
                    <?= lang('edit') ?>
                </a>
            </li>
        <?php endif; ?>
        <?php if (manager()->can('document.move')) : ?>
            <li>
                <a href="#" data-doc-action="move" data-doc-id="<?= (int) $id ?>">
                    <?= lang('move') ?>
                </a>
            </li>
        <?php endif; ?>
        <?php if (manager()->can('document.duplicate')) : ?>
            <li>
                <a href="#" data-doc-action="duplicate" data-doc-id="<?= (int) $id ?>">
                    <?= lang('duplicate') ?>
                </a>
            </li>
        <?php endif; ?>
        <?php if (manager()->can('document.delete')) : ?>
            <li>
                <a href="#" data-doc-action="delete" data-doc-id="<?= (int) $id ?>" data-has-children="<?= evo()->doc->hasLiveChildren($id) ? '1' : '0' ?>">
                    <?= lang('delete') ?>
                </a>
            </li>
        <?php endif; ?>
        <li>
            <a
                href="#"
                onclick="<?=
                (evo()->config('friendly_urls') == 1)
                    ? sprintf("window.open(%s,'previeWin')", hsc(js_literal(evo()->makeUrl($id))))
                    : sprintf("window.open(%s,'previeWin')", hsc(js_literal('../index.php?id=' . $id)));
                ?>"
            >
                <?= lang('view_resource') ?>
            </a>
        </li>
        <li><a
                href="#"
                onclick="EvoShell.go(<?= hsc(js_literal($cancelUrl)) ?>, {discard: true});"
            ><?= lang('cancel') ?></a>
        </li>
    </ul>
</div>

<div class="sectionBody">
    <div class="tab-pane" id="docInfo">

        <!-- General -->
        <div class="tab-page" id="tabDocInfo">
            <h2 class="tab"><?= lang('information') ?></h2>
            <div class="sectionBody">
                <table class="wrap-anywhere">
                    <tr>
                        <td width="200">ID:</td>
                        <td><?= entity('id') ?></td>
                        <td>[*id*]</td>
                    </tr>
                    <tr>
                        <td width="200"><?= lang('page_data_template') ?>:</td>
                        <td><?php
                            echo sprintf(
                                '%s(id:%s)',
                                hsc($templatename),
                                entity('template')
                            );
                            ?>
                        </td>
                        <td>[*template*]</td>
                    </tr>
                    <tr>
                        <td><?= lang('resource_title') ?>:</td>
                        <td><?= entity('pagetitle') ?></td>
                        <td>[*pagetitle*]</td>
                    </tr>
                    <tr>
                        <td><?= lang('long_title') ?>:</td>
                        <td><?php
                            if (entity('longtitle') != '') {
                                echo entity('longtitle');
                            } else {
                                echo "(<i>" . lang('not_set') . "</i>)";
                            } ?>
                        </td>
                        <td>[*longtitle*]</td>
                    </tr>
                    <tr>
                        <td><?= lang('resource_description') ?>:</td>
                        <td><?=
                            entity('description') != ''
                                ? entity('description')
                                : "(<i>" . lang('not_set') . "</i>)"
                            ?></td>
                        <td>[*description*]</td>
                    </tr>
                    <tr>
                        <td><?= lang('resource_summary') ?>:</td>
                        <td><?=
                            entity('introtext') != ''
                                ? entity('introtext')
                                : "(<i>" . lang('not_set') . "</i>)"
                            ?></td>
                        <td>[*introtext*]</td>
                    </tr>
                    <tr>
                        <td><?= lang('type') ?>:</td>
                        <td><?=
                            entity('type') === 'reference'
                                ? lang('weblink')
                                : lang('resource')
                            ?></td>
                        <td>[*type*]</td>
                    </tr>
                    <tr>
                        <td><?= lang('resource_alias') ?>:</td>
                        <td><?=
                            entity('alias') != ''
                                ? entity('alias')
                                : "(<i>" . lang('not_set') . "</i>)"
                            ?></td>
                        <td>[*alias*]</td>
                    </tr>
                    <tr>
                        <td width="200"><?= lang('page_data_created') ?>:</td>
                        <td><?=
                            evo()->toDateFormat(
                                entity('createdon')
                            )
                            ?>
                            (<b><?= hsc($createdbyname) ?></b>)
                        </td>
                        <td>[*createdon:date*]</td>
                    </tr>
                    <?php if ($editedbyname != '') { ?>
                        <tr>
                            <td><?= lang('page_data_edited') ?>:</td>
                            <td><?= evo()->toDateFormat(entity('editedon')) ?>
                                (<b><?= hsc($editedbyname) ?></b>)
                            </td>
                            <td>[*editedon:date*]</td>
                        </tr>
                    <?php } ?>
                    <tr>
                        <td width="200"><?= lang('page_data_status') ?>:</td>
                        <td><?=
                            entity('published') == 0
                                ? '<span class="unpublishedDoc">' . lang('page_data_unpublished') . '</span>'
                                : '<span class="publisheddoc">' . lang('page_data_published') . '</span>'
                            ?></td>
                        <td>[*published*]</td>
                    </tr>
                    <tr>
                        <td><?= lang('page_data_publishdate') ?>:</td>
                        <td><?=
                            entity('pub_date') == 0
                                ? "(<i>" . lang('not_set') . "</i>)"
                                : evo()->toDateFormat(entity('pub_date'))
                            ?></td>
                        <td>[*pub_date:date*]</td>
                    </tr>
                    <tr>
                        <td><?= lang('page_data_unpublishdate') ?>:</td>
                        <td><?=
                            entity('unpub_date') == 0
                                ? "(<i>" . lang('not_set') . "</i>)"
                                : evo()->toDateFormat(entity('unpub_date'))
                            ?></td>
                        <td>[*unpub_date:date*]</td>
                    </tr>
                    <tr>
                        <td><?= lang('page_data_cacheable') ?>:</td>
                        <td><?= entity('cacheable') == 0 ? lang('no') : lang('yes') ?></td>
                        <td>[*cacheable*]</td>
                    </tr>
                    <tr>
                        <td><?= lang('page_data_searchable') ?>:</td>
                        <td><?= entity('searchable') == 0 ? lang('no') : lang('yes') ?></td>
                        <td>[*searchable*]</td>
                    </tr>
                    <tr>
                        <td><?= lang('resource_opt_menu_index') ?>:</td>
                        <td><?= entity('menuindex') ?></td>
                        <td>[*menuindex*]</td>
                    </tr>
                    <tr>
                        <td><?= lang('resource_opt_show_menu') ?>:</td>
                        <td><?= entity('hidemenu') == 1 ? lang('no') : lang('yes') ?></td>
                        <td>[*hidemenu*]</td>
                    </tr>
                    <tr>
                        <td><?= lang('page_data_web_access') ?>:</td>
                        <td><?php
                            if (entity('privateweb') == 0) {
                                echo lang('public');
                            } else {
                                echo sprintf(
                                    '<b class="access-private">%s</b> <img src="%s" alt="" />',
                                    lang('private'),
                                    style('icons_lock')
                                );
                            } ?>
                        </td>
                        <td>[*privateweb*]</td>
                    </tr>
                    <tr>
                        <td><?= lang('page_data_mgr_access') ?>:</td>
                        <td><?php
                            if (entity('privatemgr') == 0) {
                                echo lang('public');
                            } else {
                                echo sprintf(
                                    '<b class="access-private">%s</b> <img src="%s" alt="" />',
                                    lang('private'),
                                    style('icons_lock')
                                );
                            } ?></td>
                        <td>[*privatemgr*]</td>
                    </tr>
                    <tr>
                        <td><?= lang('page_data_editor') ?>:</td>
                        <td><?= entity('richtext') == 0 ? lang('no') : lang('yes') ?></td>
                        <td>[*richtext*]</td>
                    </tr>
                    <tr>
                        <td><?= lang('page_data_folder') ?>:</td>
                        <td><?= entity('isfolder') == 0 ? lang('no') : lang('yes') ?></td>
                        <td>[*isfolder*]</td>
                    </tr>
                </table>
            </div><!-- end sectionBody -->
        </div><!-- end tab-page -->
        <?php
        require_once MODX_CORE_PATH . 'document_revision_view.class.inc.php';
        echo EvoDocumentRevisionView::tabHtml((int) $id);
        ?>
    </div><!-- end documentPane -->
    <script>
        tpDocInfo = new WebFXTabPane(document.getElementById("docInfo"), false);
    </script>
</div><!-- end sectionBody -->
