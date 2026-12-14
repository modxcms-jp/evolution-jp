<?php
if (!isset($modx) || !evo()->isLoggedin()) {
    exit;
}
if (!evo()->hasPermission('logs')) {
    alert()->setError(3);
    alert()->dumpError();
}
include_once(MODX_CORE_PATH . 'controls/data_table.class.php');
require_once MODX_CORE_PATH . 'login_log.class.inc.php';

// 絞り込み。user はリンクからだけ来る（ユーザー名の欄とは別）
$filters = [
    'user' => get_intvar('user'),
    'username' => get_strvar('username'),
    'ip' => get_strvar('ip'),
    'result' => get_choicevar(
        'result',
        ['', EvoLoginLog::RESULT_SUCCESS, EvoLoginLog::RESULT_FAILURE],
        ''
    ),
];

// 並べ替えのキー => ORDER BY の式（リクエストの値を直接 SQL に入れない）
$sortColumns = [
    'logged_at' => 'logged_at',
    'username' => 'username',
    'ip' => 'ip',
];
$linkParams = array_filter(
    array_merge(['a' => 136], $filters),
    function ($v) {
        return $v !== '' && $v !== 0;
    }
);
$links = DataTableLinks::fromRequest('index.php', $linkParams, array_keys($sortColumns));
$orderby = 'logged_at DESC, id DESC';
if ($links->orderby() !== '') {
    $dir = $links->orderdir() === 'desc' ? 'DESC' : 'ASC';
    $orderby = sprintf('%s %s, id %s', $sortColumns[$links->orderby()], $dir, $dir);
}

$total = EvoLoginLog::count($filters);
$pager = new DataTablePager($total, (int) config('number_of_logs'), $links->page());
$rows = EvoLoginLog::rows(
    $filters,
    $orderby,
    $pager->offset(),
    $pager->limit() > 0 ? $pager->limit() : max(1, $total)
);

$userLabel = '';
if ($filters['user'] > 0) {
    $userLabel = (string) db()->getValue(
        db()->select('username', '[+prefix+]manager_users', sprintf('id=%d', $filters['user']))
    );
    if ($userLabel === '' && $rows) {
        $userLabel = (string) $rows[0]['username'];
    }
}
?>
<h1><?= lang('login_history') ?></h1>
<div id="actions">
    <ul class="actionButtons">
        <li
            id="Button5">
            <a
                href="#"
                onclick="EvoShell.go('index.php?a=2', {discard: true});"><?= lang('cancel') ?>
            </a>
        </li>
    </ul>
</div>
<div class="sectionBody">
    <p><?= lang('login_history_proxy_note') ?></p>
    <form action="index.php" name="loginhistory" method="GET">
        <input type="hidden" name="a" value="136">
        <?php if ($filters['user'] > 0) : ?>
            <input type="hidden" name="user" value="<?= (int) $filters['user'] ?>">
        <?php endif; ?>
        <table>
            <?php
            echo EvoFieldRow::render([
                'label' => lang('login_history_username'),
                'body' => sprintf(
                    '<input type="text" name="username" class="inputBox" value="%s" />',
                    hsc($filters['username'])
                ),
            ]);
            echo EvoFieldRow::render([
                'label' => lang('login_history_ip'),
                'body' => sprintf(
                    '<input type="text" name="ip" class="inputBox" value="%s" />',
                    hsc($filters['ip'])
                ),
            ]);
            $options = sprintf('<option value="">%s</option>', lang('mgrlog_anyall'));
            foreach ([EvoLoginLog::RESULT_SUCCESS, EvoLoginLog::RESULT_FAILURE] as $result) {
                $options .= sprintf(
                    '<option value="%s"%s>%s</option>',
                    $result,
                    $filters['result'] === $result ? ' selected="selected"' : '',
                    lang('login_history_result_' . $result)
                );
            }
            echo EvoFieldRow::render([
                'label' => lang('login_history_result'),
                'body' => '<select name="result" class="inputBox">' . $options . '</select>',
            ]);
            ?>
        </table>
        <p><input type="submit" value="<?= hsc(lang('search')) ?>"></p>
    </form>
    <?php if ($filters['user'] > 0) : ?>
        <p>
            <?= evo()->parseText(lang('login_history_filter_user'), ['username' => hsc_for_tpl($userLabel)]) ?>
            <a href="index.php?a=136"><?= lang('login_history_filter_clear') ?></a>
        </p>
    <?php endif; ?>
    <?php
    if ($total < 1) {
        echo '<p>' . lang('login_history_empty') . '</p>';
    } else {
        // 「X 件目から Y 件目（全 Z 件）」
        $lower = $pager->offset() + 1;
        $upper = min($total, $pager->offset() + count($rows));
        echo sprintf(
            '<p>%s %d %s %d (%d %s)</p>',
            lang('paging_showing'),
            $lower,
            lang('paging_to'),
            $upper,
            $total,
            lang('paging_total')
        );

        $table = new DataTable(
            [
                [
                    'key' => 'logged_at',
                    'label' => lang('login_history_time'),
                    'sort' => 'logged_at',
                    'sortFirst' => 'desc',
                    'format' => function ($value) {
                        return evo()->toDateFormat($value);
                    },
                ],
                [
                    'key' => 'username',
                    'label' => lang('login_history_username'),
                    'sort' => 'username',
                    'html' => true,
                    'format' => function ($value, array $row) {
                        if ((int) $row['internalKey'] < 1) {
                            return hsc($value);
                        }
                        return sprintf(
                            '<a href="index.php?a=136&amp;user=%d">%s</a>',
                            (int) $row['internalKey'],
                            hsc($value)
                        );
                    },
                ],
                [
                    'key' => 'result',
                    'label' => lang('login_history_result'),
                    'format' => function ($value) {
                        return lang('login_history_result_' . $value, $value);
                    },
                ],
                [
                    'key' => 'reason',
                    'label' => lang('login_history_reason'),
                    'format' => function ($value) {
                        return EvoLoginLog::reasonLabel((string) $value);
                    },
                ],
                [
                    'key' => 'ip',
                    'label' => lang('login_history_ip'),
                    'sort' => 'ip',
                    'html' => true,
                    'format' => function ($value) {
                        if ($value === '') {
                            return '';
                        }
                        return sprintf(
                            '<a href="%s">%s</a>',
                            hsc('index.php?a=136&ip=' . urlencode((string) $value)),
                            hsc($value)
                        );
                    },
                ],
                [
                    'key' => 'user_agent',
                    'label' => lang('login_history_user_agent'),
                ],
            ],
            ['id' => 'loginhistory']
        );
        $nav = $pager->render($links, [
            'label' => lang('pagination_label'),
            'first' => lang('pagination_table_first'),
            'last' => lang('pagination_table_last'),
        ]);
        echo $nav . $table->render($rows, $links) . $nav;
    }
    ?>
</div>
