<?php
if (!isset($modx) || !evo()->isLoggedin()) {
    exit;
}

require_once MODX_CORE_PATH . 'role_permissions.class.inc.php';

$action = (int) manager()->action;

switch ($action) {
    case 35:
        if (!evo()->hasPermission('edit_role')) {
            alert()->setError(3);
            alert()->dumpError();
        }
        break;
    case 38:
        if (!evo()->hasPermission('new_role')) {
            alert()->setError(3);
            alert()->dumpError();
        }
        break;
    default:
        alert()->setError(3);
        alert()->dumpError();
}

$role = get_intvar('id');
if ($action === 38) {
    $role = 0; // 新規は id を使わない
}

// check to see the role editor isn't locked
$username = $role ? manager()->editLockedBy(EvoFormFlow::screen('role', 'edit'), $role) : '';
if ($username !== '') {
    alert()->setError(5, sprintf(lang('lock_msg'), $username, lang('role')));
    alert()->dumpError();
}
// end check for lock


if ($action === 35) {
    $rs = db()->select('*', '[+prefix+]user_roles', "id='{$role}'");
    if (db()->count($rs) < 1) {
        alert()->setError(7);
        alert()->dumpError();
    }
    $roledata = db()->getRow($rs);
    $_SESSION['itemname'] = role('name');
} else {
    $roledata = [];
    $_SESSION['itemname'] = "New role";
}

function role($key, $default = null)
{
    global $roledata;
    return $roledata[$key] ?? $default;
}

// 管理者でない人は、自分のロールと、渡せないロールを保存・削除できない
$editable = $action !== 35 || manager()->canEditRole($roledata);

// 保存の処理がエラーで戻したときは、送られた入力を重ねる。別のロール向けの入力は混ぜない
$posted = manager()->loadFormValues();
if ($posted && to_intvar($posted['id'] ?? 0) === $role) {
    $names = array_merge(['name', 'description'], EvoRolePermissions::names());
    $roledata = array_merge($roledata, array_filter(array_intersect_key($posted, array_flip($names)), 'is_string'));
    manager()->markFormRestored();
}
?>
<script type="text/javascript">
    Evo.ready(function() {
        const form = document.querySelector('.role-form');
        if (!form) {
            return;
        }
        const requiresTitle = <?= js_literal(lang('role_permission_requires_title')) ?>;
        const lockedTitle = <?= js_literal(lang('role_permission_locked_title')) ?>;
        // 操作できる権限のチェック（隠し欄が set のもの。固定の権限は fix で、触らない）
        const boxes = Array.from(form.querySelectorAll('input.click')).filter(function(box) {
            return box.closest('label').querySelector('input.set');
        });
        const byPermission = {};
        form.querySelectorAll('input.click[data-permission]').forEach(function(box) {
            byPermission[box.dataset.permission] = box;
        });

        function labelOf(box) {
            return box.closest('label').textContent.replace(/\s+/g, ' ').trim();
        }

        // 要る権限（data-requires。PHP が ManagerAPI の表から出す）のチェックが外れている権限は、外して押せなくする。
        // 付けると押せるようになるが、自動では付けない。変わらなくなるまで繰り返し、隠し欄の値をチェックに合わせる
        function sync() {
            let changed;
            do {
                changed = false;
                boxes.forEach(function(box) {
                    // 自分が持たない権限（data-locked）は、今の値のまま押せない
                    if (box.hasAttribute('data-locked')) {
                        box.disabled = true;
                        box.title = lockedTitle;
                        box.closest('label').title = lockedTitle;
                        return;
                    }
                    const unmet = (box.dataset.requires || '').split(' ').filter(function(name) {
                        return name !== '' && byPermission[name] && !byPermission[name].checked;
                    });
                    if (unmet.length) {
                        if (box.checked || !box.disabled) {
                            box.checked = false;
                            box.disabled = true;
                            changed = true;
                        }
                        // チェックボックスだけでなく、ラベルの文字の上でも出す
                        const reason = requiresTitle.replace('%s', unmet.map(function(name) {
                            return labelOf(byPermission[name]);
                        }).join('、'));
                        box.title = reason;
                        box.closest('label').title = reason;
                    } else {
                        if (box.disabled) {
                            box.disabled = false;
                            changed = true;
                        }
                        box.removeAttribute('title');
                        box.closest('label').removeAttribute('title');
                    }
                });
            } while (changed);
            boxes.forEach(function(box) {
                box.closest('label').querySelector('input.set').value = box.checked ? '1' : '0';
            });
        }

        boxes.forEach(function(box) {
            box.addEventListener('change', function() {
                documentDirty = true;
                sync();
            });
        });
        // 「すべて」のチェックは、固定の権限と持たない権限のほかをすべて付ける・外す（依存で押せない権限も含める）
        const allcheck = document.getElementById('allcheck');
        if (allcheck) {
            allcheck.addEventListener('click', function() {
                const checked = this.checked;
                boxes.forEach(function(box) {
                    if (!box.hasAttribute('data-locked')) {
                        box.checked = checked;
                    }
                });
                sync();
            });
        }
        sync();
    });

    function deletedocument() {
        jConfirm(<?= js_literal(lang('confirm_delete_role')) ?>, <?= js_literal(lang('confirm')) ?>,
            function(r) {
                if (r)
                    EvoCsrf.post("index.php?id=" + document.userform.id.value + "&a=37");
                else return false;
            }
        );
    }
</script>
<form action="index.php?a=36" method="post" name="userform" class="check-list role-form" enctype="multipart/form-data">
    <input type="hidden" name="mode" value="<?= hsc(EvoFormFlow::mode('role')) ?>">
    <input type="hidden" name="id" value="<?= $role ?>">

    <h1><?= lang('role_title') ?></h1>

    <div id="actions">
        <ul class="actionButtons">
            <?php if ($editable && evo()->hasPermission('save_role')): ?>
                <li class="primary"><a href="#" onclick="documentDirty=false; document.userform.save.click();"><?= lang('update') ?></a></li>
            <?php endif; ?>
            <?php
            if ($action === 35) {
                $params = [
                    'onclick' => 'deletedocument();',
                    'label' => lang('delete')
                ];
                if ($editable && evo()->hasPermission('delete_role')) {
                    echo manager()->ab($params);
                }
            }
            $params = [
                'onclick' => "EvoShell.go('index.php?a=86');",
                'label' => lang('cancel')
            ];
            echo manager()->ab($params);
            ?>
        </ul>
    </div>

    <div class="section">
        <div class="sectionBody">
            <?php if (!$editable): ?>
                <p data-readonly-note><?= hsc(lang((int) role('id') === (int) sessionv('mgrRole') ? 'role_own_readonly_note' : 'role_readonly_note')) ?></p>
            <?php endif; ?>
            <fieldset>
                <table class="stack-when-narrow">
                    <tr>
                        <td><?= lang('role_name') ?>:</td>
                        <td><input name="name" type="text" maxlength="<?= EvoRolePermissions::TEXT_LENGTHS['name'] ?>" value="<?= hsc(role('name')) ?>">
                        </td>
                    </tr>
                    <tr>
                        <td><?= lang('resource_description') ?>:</td>
                        <td><textarea name="description" maxlength="<?= EvoRolePermissions::TEXT_LENGTHS['description'] ?>"><?= hsc(role('description')) ?></textarea></td>
                    </tr>
                </table>
            </fieldset>
            <label><input type="checkbox" id="allcheck" /> Select all</label>
            <p class="comment"><?= hsc(lang('role_permission_requires_note')) ?></p>
            <style type="text/css">
                .role-form label {
                    display: block;
                }

                .role-form td {
                    vertical-align: top;
                }
            </style>
            <?php foreach (EvoRolePermissions::LAYOUT as $groups): ?>
                <?php if (count($groups) === 1): ?>
                    <?= render_group($groups[0]) ?>
                <?php else: ?>
                    <table class="stack-when-narrow">
                        <tr>
                            <?php foreach ($groups as $group): ?>
                                <td><?= render_group($group) ?></td>
                            <?php endforeach; ?>
                        </tr>
                    </table>
                <?php endif; ?>
            <?php endforeach; ?>

            <?php if ($editable): ?>
                <input type="submit" name="save" class="hidden">
            <?php endif; ?>
</form>
</div>
</div>


<?php
function render_group(string $key): string
{
    $group = EvoRolePermissions::GROUPS[$key];
    $html = '<fieldset><h3>' . lang($group['title']) . '</h3>';
    foreach ($group['permissions'] as $name => $permission) {
        $html .= render_form(
            $name,
            lang($permission['label']),
            !empty($permission['fixed']) ? 'disabled' : '',
            !empty($permission['default_on']),
            isset($permission['desc']) ? lang($permission['desc']) : ''
        );
    }
    return $html . '</fieldset>';
}

function render_form($name, $label, $status = '', $defaultOn = false, $description = '')
{
    $tpl = <<< EOT
<label>
	<input name="[+name+]check" class="click" type="checkbox" data-permission="[+name+]"[+requires+][+locked+] [+checked+] [+status+][+describedby+]>
	<input type="hidden" class="[+set+]" name="[+name+]" value="[+value+]">
	[+label+]
</label>
[+description+]

EOT;
    // 新規のロール（値が無いとき）は、$defaultOn の権限だけ最初からオンにする
    // 管理者でない人は、持たない権限を付け外しできない（画面で固定の権限は除く）
    $locked = $status != 'disabled' && !manager()->isAdmin() && !hasPermission($name);
    $on = role($name) === null && $defaultOn ? !$locked : role($name) == 1;
    $checked = $on ? 'checked' : '';
    $value = $on ? 1 : 0;
    if ($status == 'disabled') {
        $checked = 'checked';
        $value = 1;
        $set = 'fix';
    } else {
        $set = 'set';
    }

    $output = $tpl;
    $output = str_replace('[+name+]', $name, $output);
    $output = str_replace('[+checked+]', $checked, $output);
    $output = str_replace('[+locked+]', $locked ? ' data-locked disabled' : '', $output);
    $output = str_replace('[+status+]', $status, $output);
    $output = str_replace('[+value+]', $value, $output);
    $output = str_replace('[+label+]', $label, $output);
    $output = str_replace('[+set+]', $set, $output);
    // 要る権限（ManagerAPI の PERMISSION_DEPENDENCIES）。画面の JS が data-requires を読んで連動させる
    $requires = manager()->permissionDependencies()[$name] ?? [];
    $output = str_replace('[+requires+]', $requires ? sprintf(' data-requires="%s"', hsc(implode(' ', $requires))) : '', $output);
    // 説明は <label> の外に置き、チェックボックスから aria-describedby でつなぐ。空のときは何も出さない
    $describedby = $description === '' ? '' : sprintf(' aria-describedby="%s_desc"', $name);
    $descriptionHtml = $description === '' ? '' : sprintf('<span class="comment" id="%s_desc">%s</span>', $name, hsc($description));
    $output = str_replace(['[+describedby+]', '[+description+]'], [$describedby, $descriptionHtml], $output);
    return $output;
}
