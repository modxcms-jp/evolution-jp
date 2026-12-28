<?php if ($userid === (int) evo()->getLoginUserID()) { ?>
    <p><?= lang('user_edit_self_msg') ?></p>
<?php } ?>
<h2 class="tab"><?= lang('login_settings') ?></h2>
<?php if (!$canManage) { ?>
    <p data-readonly-note><?= hsc(lang('user_readonly_note')) ?></p>
<?php } ?>
<table class="user-edit-table">
    <?php
    echo userFormBlockedNotice($user, (bool) user('id'));

    // 新規と、名前を変えた入力のまま差し戻したときは、初めから名前の入力欄を出す
    $oldUsername = user('oldusername');
    echo userFormNameRows([
        'username' => user('username'),
        'oldusername' => $oldUsername ?: user('username'),
        'hasName' => (bool) user('id'),
        'editing' => $action === 11 || ($oldUsername && $oldUsername != user('username')),
    ]);

    echo userFormPasswordRow($action === 11 ? 'new' : 'set', [
        'restored' => $passwordRestored,
        'self' => $userid === (int) evo()->getLoginUserID(),
    ]);

    echo userFormEmailRow($user);

    // ロール。管理者は、自分自身だけ、ロールを変える権限の有無に合うロールを選べる。
    // 管理者でない人は、自分なら今のロールだけ、ほかの人なら渡せるロールと、その人の今のロール
    $isAdmin = manager()->isAdmin();
    $isSelf = $userid === (int) evo()->getLoginUserID();
    $savedRole = (int) db()->getValue(
        db()->select('role', '[+prefix+]user_attributes', sprintf('internalKey=%d', $userid))
    );
    if ($isAdmin && $isSelf) {
        $where = evo()->hasPermission('save_role') ? 'save_role=1' : 'save_role=0';
    } else {
        $where = '';
    }
    $rs = db()->select(
        '*',
        '[+prefix+]user_roles',
        $where,
        'save_role DESC, new_role DESC, id ASC'
    );
    // 新規は、入力エラーで差し戻されたときの選択、なければ default_role。どちらも無ければ（編集で、ロールが空・存在しないときも）、先頭の管理者を黙って選ばず、空の項目を出す。保存側が新規の空を断る（save_user.processor.php）
    $selectedRole = user('role');
    if ($action === 11 && ($selectedRole === null || $selectedRole === '')) {
        $selectedRole = config('default_role');
    }
    $options = [];
    $hasSelected = false;
    while ($row = db()->getRow($rs)) {
        if (!$isAdmin && (int) $row['id'] !== $savedRole && ($isSelf || !manager()->canGrantRole($row))) {
            continue;
        }
        $selected = $selectedRole !== null && $selectedRole !== '' && $row['id'] == $selectedRole;
        $hasSelected = $hasSelected || $selected;
        $options[] = html_tag(
            'option',
            [
                'value' => (int) $row['id'],
                'selected' => $selected ? null : ''
            ],
            hsc($row['name'])
        );
    }
    $isUnselected = !$hasSelected;
    if ($isUnselected) {
        array_unshift($options, '<option value="" selected disabled>' . hsc(lang('user_role_choose')) . '</option>');
    }
    echo EvoFieldRow::render([
        'label' => lang('user_role'),
        'body' => '<select name="role" class="field-fixed-width">' . implode("\n", $options) . '</select>',
    ]);
    ?>
</table>
<?php
// ログインの状態（設定ではないので、設定の定義には入れない。編集のときだけ出る）
if ($action === 12) {
    ?>
    <table class="user-edit-table">
        <?= userFormLoginStateRows($user) ?>
    </table>
    <?php
}
