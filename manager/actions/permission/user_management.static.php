<?php
if (!isset($modx) || !evo()->isLoggedin()) {
    exit;
}

if (!evo()->hasPermission('edit_user')) {
    alert()->setError(3);
    alert()->dumpError();
}

// 一覧の検索語・ページ番号・一覧モードは URL（リクエスト）だけで決め、画面状態には覚えない
$query = get_strvar('search');
$listmode = get_choicevar('listmode', ['0', '1'], '0');

// context menu
include_once(MODX_CORE_PATH . 'controls/contextmenu.php');
$cm = new ContextMenu('cntxm', 150);
$cm->addItem(
    lang('edit'),
    'js:menuAction(1)',
    style('icons_edit_document'),
    (!manager()->can('user.edit') ? 1 : 0)
);
// 削除は、相手ごとに押せるかが違うので、押せる項目と押せない項目を並べ、showContentMenu() が行ごとに切り替える
$cm->addItem(lang('delete'), 'js:menuAction(2)', style('icons_delete'), 0);
$cm->addItem(lang('delete'), 'js:menuAction(2)', style('icons_delete'), 1);
echo $cm->render();
?>
<script language="JavaScript" type="text/javascript">
    function searchResource() {
        document.resource.submit();
    }

    function resetSearch() {
        document.resource.search.value = ''
        document.resource.submit();
    }

    function changeListMode() {
        var m = parseInt(document.resource.listmode.value) ? 1 : 0;
        if (m) document.resource.listmode.value = 0;
        else document.resource.listmode.value = 1;
        document.resource.submit();
    }

    var selectedItem;
    var contextm = <?= $cm->getClientScriptObject() ?>;

    function showContentMenu(id, e, canDelete) {
        selectedItem = id;
        // 2・3 番目が削除のメニュー（押せる項目・押せない項目）
        contextm.children[1].style.display = canDelete ? '' : 'none';
        contextm.children[2].style.display = canDelete ? 'none' : '';
        var opener = e.target.closest('button, a');
        EvoContextMenu.open(contextm, {
            x: e.clientX, y: e.clientY,
            anchor: EvoContextMenu.isKeyboardClick(e) ? opener : null,
            rtl: <?= $modx_textdir === 'rtl' ? 'true' : 'false' ?>,
            opener: opener
        });
        // 同じクリックが document に届いて、すぐ閉じないようにする
        e.stopPropagation();
        return false;
    }

    function menuAction(a) {
        var id = selectedItem;
        switch (a) {
            case 1: // edit
                EvoShell.go('index.php?a=12&id=' + id);
                break;
            case 2: // delete
                if (confirm(<?= js_literal(stripcslashes(lang('confirm_delete_user'))) ?>)) {
                    EvoCsrf.post('index.php?a=33&id=' + id);
                }
                break;
        }
    }

    // 表は画面の差し替えで消える。<script> を表の後ろに置かず、Evo.ready で表ができてから登録する
    Evo.ready(function () {
        const table = document.querySelector('[data-table="users"]');
        if (!table) {
            return;
        }
        table.addEventListener('click', function (e) {
            const el = e.target.closest('[data-row-menu]');
            if (el) {
                showContentMenu(Number(el.dataset.rowMenu), e, el.dataset.canDelete === '1');
                e.preventDefault();
            }
        });
    });
</script>
<form action="index.php" name="resource" method="get">
    <input type="hidden" name="a" value="75" />
    <input type="hidden" name="id" value="<?= hsc($id ?? '') ?>" />
    <input type="hidden" name="listmode" value="<?= hsc($listmode ?? '') ?>" />

    <h1><?= lang('user_management_title') ?></h1>

    <div id="actions">
        <ul class="actionButtons">
            <li><a href="#"
                    onclick="EvoShell.go('index.php?a=2', {discard: true});"><?= lang('cancel') ?></a></li>
        </ul>
    </div>

    <div class="section"><div class="sectionBody">
        <p><?= lang('user_management_msg') ?></p>
        <div class="actionButtons">
            <table border="0" style="width:100%">
                <tr>
                    <?php if (manager()->can('user.create')): ?>
                        <td><a href="index.php?a=11" class="default"><?= lang('new_user') ?></a>
                        </td>
                    <?php endif; ?>
                    <td nowrap="nowrap">
                        <table border="0" style="float:right">
                            <tr>
                                <td><?= lang("search") ?></td>
                                <td><input class="list-search" name="search" type="text" size="15"
                                        value="<?= hsc($query) ?>" /></td>
                                <td><a href="#" class="default" title="<?= lang("search") ?>"
                                        onclick="searchResource();return false;"><?= lang('go') ?></a></td>
                                <td><a href="#" title="<?= lang("reset") ?>"
                                        onclick="resetSearch();return false;"><img
                                            src="<?= style('icons_refresh') ?>" /></a>
                                </td>
                                <td><a href="#" title="<?= lang("list_mode") ?>"
                                        onclick="changeListMode();return false;"><img
                                            src="<?= style('icons_table') ?>" /></a></td>
                            </tr>
                        </table>
                    </td>
                </tr>
            </table>
        </div>
        <?php
        include_once(MODX_CORE_PATH . 'controls/data_table.class.php');
        include_once(__DIR__ . '/user_list_columns.php');
        $tbl_manager_users = evo()->getFullTableName('manager_users');
        $tbl_user_attributes = evo()->getFullTableName('user_attributes');
        $tbl_user_roles = evo()->getFullTableName('user_roles');
        $blocked = userBlockedSqlCondition('mua');
        $field = "mu.id,mu.username,roles.name AS rolename,mua.role,mua.fullname,mua.email,mua.thislogin,mua.logincount,{$blocked} AS blocked";
        $from = "{$tbl_manager_users} AS mu";
        $from .= " INNER JOIN {$tbl_user_attributes} AS mua ON mua.internalKey=mu.id";
        $from .= " LEFT JOIN {$tbl_user_roles} AS roles ON mua.role=roles.id";
        // Build WHERE clause: combine search conditions and role restriction
        $whereParts = [];

        if ($query !== '') {
            $keyword = db()->escape($query);
            $whereParts[] = "(mu.username LIKE '{$keyword}%' OR mua.fullname LIKE '%{$keyword}%' OR mua.email LIKE '{$keyword}%')";
        }

        // 守るロールの利用者は、管理者にだけ出す
        if (!manager()->isAdmin()) {
            $whereParts[] = sprintf('mua.role != %d', ManagerAPI::PROTECTED_ROLE_ID);
        }

        $where = count($whereParts) ? implode(' AND ', $whereParts) : '';

        // listmode=1 は全件を 1 ページに出す
        $total = (int) db()->getValue(db()->select('COUNT(mu.id)', $from, $where));
        $page = get_intvar('page') ?: 1;
        $perPage = $listmode == '1' ? 0 : ((int) evo()->config('number_of_results') ?: 20);
        $pager = new DataTablePager($total, $perPage, $page);
        $params = ['a' => EvoFormFlow::screen('user', 'close')];
        if ($query !== '') {
            $params['search'] = $query;
        }
        $links = new DataTableLinks('index.php', $params, $pager->page());

        $ds = db()->select(
            $field,
            $from,
            $where,
            userListOrderBy('mua'),
            $pager->limit() ? sprintf('%d,%d', $pager->offset(), $pager->limit()) : ''
        );
        $rows = db()->getRows($ds) ?: [];
        foreach ($rows as &$row) {
            $row['can_delete'] = (int) (manager()->can('user.delete')
                && (int) $row['id'] !== (int) evo()->getLoginUserID()
                && manager()->canManageUser((int) $row['id'], (int) $row['role']));
        }
        unset($row);

        $columns = userListColumns(12, [
            ['key' => 'rolename', 'label' => lang('role')],
        ]);
        $table = new DataTable($columns, [
            'id' => 'users',
            'tableClass' => 'grid',
            'emptyMessage' => lang('no_records_found'),
        ]);
        $nav = $pager->render($links, [
            'label' => lang('pagination_label'),
            'first' => lang('pagination_table_first'),
            'last' => lang('pagination_table_last'),
        ]);
        echo $nav . $table->render($rows, $links) . $nav;
        ?>
    </div></div>
</form>
