<h2 class="tab"><?= lang('access_permissions') ?></h2>
<div class="sectionHeader"><?= lang('access_permissions') ?></div>
<div class="sectionBody">
    <?php
    $groupsarray = [];
    if ($action === 12) { // only do this bit if the user is being edited
        $rs = db()->select(
            '*',
            '[+prefix+]member_groups',
            sprintf("member='%d'", (int)$userid)
        );
        while ($row = db()->getRow($rs)) {
            $groupsarray[] = $row['user_group'];
        }
    }

    // 保存に失敗した差し戻しなら、送った所属グループを使う
    if (is_array($user['user_groups'] ?? null)) {
        $groupsarray = $user['user_groups'];
    }
    echo "<p>" . lang('access_permissions_user_message') . "</p>";
    // 管理者でない人は、自分の所属を変えられない（保存の処理の keepsOwnAccess() と同じ条件）
    $ownAccessLocked = !manager()->isAdmin() && (int) $userid === (int) evo()->getLoginUserID();
    if ($ownAccessLocked) {
        echo '<p data-own-access-note>' . hsc(lang('user_own_access_readonly_note')) . '</p>';
    }
    $rs = db()->select('name, id', '[+prefix+]membergroup_names', '', 'name');
    if (!db()->count($rs)) {
        echo '<div class="actionButtons"><a href="index.php?a=40" class="primary">Create user group</a></div>';
    } else {
        $tpl = '<label><input type="checkbox" name="user_groups[]" value="[+id+]" [+checked+] [+disabled+] />[+name+]</label><br />';
        while ($row = db()->getRow($rs)) {
            $src = $tpl;
            $ph = [];
            $ph['id'] = (int) $row['id'];
            $ph['checked'] = in_array($row['id'], $groupsarray) ? 'checked="checked"' : '';
            $ph['disabled'] = $ownAccessLocked ? 'disabled' : '';
            $ph['name'] = hsc($row['name']);
            echo evo()->parseText($src, $ph);
        }
    }
    ?>
</div>
