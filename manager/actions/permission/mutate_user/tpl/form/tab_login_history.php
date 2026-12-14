<?php
// ユーザーのよく使う場所（ログインに成功した IP アドレスごとの初回・最終・回数）。表示だけで、入力の欄は置かない
include_once(MODX_CORE_PATH . 'controls/data_table.class.php');
require_once MODX_CORE_PATH . 'login_log.class.inc.php';

$places = EvoLoginLog::places((int) $userid);
$placeCount = EvoLoginLog::placeCount((int) $userid);
?>
<h2 class="tab"><?= lang('login_history') ?></h2>
<h3 class="settings-section"><?= lang('login_history_places') ?></h3>
<p><?= lang('login_history_places_message') ?></p>
<?php
if (!$places) {
    echo '<p>' . lang('login_history_empty') . '</p>';
} else {
    $table = new DataTable(
        [
            [
                'key' => 'ip',
                'label' => lang('login_history_ip'),
                'html' => true,
                'format' => function ($value) use ($userid) {
                    if ($value === '') {
                        return '-';
                    }
                    return sprintf(
                        '<a href="%s">%s</a>',
                        hsc(sprintf('index.php?a=136&user=%d&ip=%s', (int) $userid, urlencode((string) $value))),
                        hsc($value)
                    );
                },
            ],
            [
                'key' => 'first_at',
                'label' => lang('login_history_first'),
                'format' => function ($value) {
                    return evo()->toDateFormat($value);
                },
            ],
            [
                'key' => 'last_at',
                'label' => lang('login_history_last'),
                'format' => function ($value) {
                    return evo()->toDateFormat($value);
                },
            ],
            [
                'key' => 'total',
                'label' => lang('login_history_count'),
            ],
        ],
        ['id' => 'loginplaces']
    );
    echo $table->render($places);
    if ($placeCount > count($places)) {
        echo '<p>' . evo()->parseText(
            lang('login_history_places_more'),
            ['count' => $placeCount - count($places)]
        ) . '</p>';
    }
}
?>
<p><a href="<?= hsc('index.php?a=136&user=' . (int) $userid) ?>"><?= lang('login_history_view_user') ?></a></p>
