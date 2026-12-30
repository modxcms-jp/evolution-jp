<?php
function getActionButtons($id, ?array $draftRow)
{
    switch (manager()->action) {
        case '4':
        case '72':
            if (manager()->can('document.create')) {
                $ph['saveButton'] = ab_save($draftRow);
            }
            break;
        case '27':
            if (manager()->can('document.save')) {
                $ph['saveButton'] = ab_save($draftRow);
            }
            break;
        case '132':
        case '131':
            $ph['saveButton'] = ab_save($draftRow);
            break;
        default:
            $ph['saveButton'] = '';
    }

    $ph['moveButton'] = '';
    $ph['duplicateButton'] = '';
    $ph['deleteButton'] = '';
    if (evo()->doc->mode === 'draft') {
        if ($draftRow) {
            $ph['deleteButton'] = ab_delete_draft();
        }
    } elseif ($id != config('site_start')) {
        if (manager()->action == 27) {
            if (manager()->can('document.move')) {
                $ph['moveButton'] = ab_move();
            }
            if (manager()->can('document.duplicate')) {
                $ph['duplicateButton'] = ab_duplicate();
            }
            if (manager()->can('document.delete')) {
                if (doc('deleted') == 0) {
                    $ph['deleteButton'] = ab_delete();
                } else {
                    $ph['deleteButton'] = ab_undelete();
                }
            }
        }
    }

    if (manager()->action == 27) {
        if ($draftRow) {
            $ph['draftButton'] = ab_open_draft($id);
        } else {
            $ph['draftButton'] = ab_create_draft($id);
        }

    } else {
        $ph['draftButton'] = '';
    }

    $ph['revisionsButton'] = manager()->action == 27 ? ab_revisions($id) : '';
    $ph['previewButton'] = ab_preview($id);
    $ph['cancelButton'] = ab_cancel($id);

    return preg_replace('@\[\+[^]]+\+]@', '', parseText(file_get_tpl('action_buttons.tpl'), $ph));
}

function ab_preview($id = 0)
{
    $tpl = '<li id="preview"><a href="#">[+label+]</a></li>';
    $ph['label'] = lang('preview');
    return parseText($tpl, $ph);
}

function ab_revisions($id)
{
    return sprintf('<li id="revisions"><a href="index.php?a=153&amp;id=%d">%s</a></li>', $id, lang('revisions'));
}

function ab_save(?array $draftRow)
{
    $tpl = '<li id="save" class="primary"><a href="#">[+label+]</a>[+select+]</li>';
    $ph['label'] = lang('update');

    // 下書きの画面だけの選択肢（採用する・採用日時を指定する）
    $extra = [];
    if (evo()->doc->mode === 'draft' && hasPermission('publish_document')) {
        if ($draftRow && $draftRow['status'] === EvoDraftStore::SCHEDULED) {
            $extra['save_scheduled'] = '下書採用日時を再指定';
        } else {
            $extra['save_draft'] = '下書きを採用';
        }
    }
    $withNew = evo()->doc->mode !== 'draft' && manager()->can('document.create');
    $selected = EvoFormFlow::requestedAfterSave(['save_draft', 'save_scheduled'])
        ?: EvoFormFlow::documentAfterSaveDefault();

    $ph['select'] = sprintf(
        '<span class="and"> + </span><select id="after_save" name="after_save">%s</select>',
        EvoFormFlow::afterSaveOptions($selected, $withNew, $extra)
    );

    return parseText($tpl, $ph);
}

function ab_open_draft($id)
{
    $tpl = '<li id="opendraft" class="opendraft"><a href="#">[+label+]</a></li>';
    $ph['label'] = lang('open_draft');
    return parseText($tpl, $ph);
}

function ab_create_draft($id)
{
    if (!config('enable_draft')) {
        return false;
    }

    if (!hasPermission('edit_document')) {
        return false;
    }

    $tpl = '<li id="createdraft"><a href="#">[+label+]</a></li>';
    $ph['label'] = lang('create_draft');

    return parseText($tpl, $ph);
}

function ab_cancel($id)
{
    $tpl = '<li id="cancel"><a href="#">[+label+]</a></li>';
    $ph['label'] = lang('cancel');
    return parseText($tpl, $ph);
}

function ab_move()
{
    $tpl = '<li id="move"><a href="#">[+label+]</a></li>';
    $ph['label'] = lang('move');
    return parseText($tpl, $ph);
}

function ab_duplicate()
{
    $tpl = '<li id="duplicate"><a href="#">[+label+]</a></li>';
    $ph['label'] = lang('duplicate');
    return parseText($tpl, $ph);
}

function ab_delete()
{
    $tpl = '<li id="delete"><a href="#">[+label+]</a></li>';
    $ph['label'] = lang('delete');
    return parseText($tpl, $ph);
}

function ab_undelete()
{
    $tpl = '<li id="undelete"><a href="#">[+label+]</a></li>';
    $ph['label'] = lang('undelete_resource');
    return parseText($tpl, $ph);
}

function ab_delete_draft()
{
    $tpl = '<li id="deletedraft"><a href="#">[+label+]</a></li>';
    $ph['label'] = lang('delete_draft');
    return parseText($tpl, $ph);
}
