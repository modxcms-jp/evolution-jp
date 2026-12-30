<?php
// 自分の API トークンの一覧と発行（a=151）。発行は api-tokens.js、取り消しは a=152（api_token.processor.php）
if (!isset($modx) || !evo()->isLoggedin()) {
    exit;
}
if (!manager()->can('user.api_tokens')) {
    alert()->setError(3);
    alert()->dumpError();
}

require_once MODX_CORE_PATH . 'api_token.class.inc.php';
include_once MODX_CORE_PATH . 'controls/data_table.class.php';

$rows = EvoApiToken::rows((int) evo()->getLoginUserID());
$now = request_time();

$messages = [
    'issuedTitle' => lang('api_token_issued_title'),
    'issuedMessage' => lang('api_token_issued_message'),
    'copy' => lang('api_token_copy'),
    'copied' => lang('api_token_copied'),
    'failed' => lang('api_token_issue_failed'),
];

$options = '';
foreach (EvoApiToken::DAYS as $days) {
    $options .= sprintf(
        '<option value="%d"%s>%s</option>',
        $days,
        $days === EvoApiToken::DEFAULT_DAYS ? ' selected="selected"' : '',
        hsc(lang("api_token_days_{$days}"))
    );
}

$table = new DataTable(
    [
        ['key' => 'name', 'label' => lang('api_token_name')],
        [
            'key' => 'created_at',
            'label' => lang('api_token_created_at'),
            'format' => static function ($value) {
                return evo()->toDateFormat($value);
            },
        ],
        [
            'key' => 'last_used_at',
            'label' => lang('api_token_last_used_at'),
            'format' => static function ($value) {
                return (int) $value === 0 ? lang('api_token_unused') : evo()->toDateFormat($value);
            },
        ],
        [
            'key' => 'expires_at',
            'label' => lang('api_token_expires'),
            'html' => true,
            'format' => static function ($value) use ($now) {
                $expiresAt = (int) $value;
                if ($expiresAt === 0) {
                    return hsc(lang('api_token_days_0'));
                }
                $date = hsc(evo()->toDateFormat($expiresAt));
                if ($expiresAt > $now) {
                    return $date;
                }
                return sprintf('%s <span class="warning">%s</span>', $date, hsc(lang('api_token_expired')));
            },
        ],
        [
            'key' => 'id',
            'label' => '',
            'class' => 'is-shrink',
            'cardLabel' => '',
            'html' => true,
            'format' => static function ($value, array $row) {
                return sprintf(
                    '<a href="%s" data-evo-post data-evo-confirm="%s">%s</a>',
                    hsc('index.php?a=152&op=revoke&id=' . (int) $value),
                    hsc(sprintf(lang('api_token_revoke_confirm'), hsc($row['name']))),
                    hsc(lang('api_token_revoke'))
                );
            },
        ],
    ],
    ['id' => 'api-tokens', 'emptyMessage' => lang('api_token_none')]
);
?>
<h1><?= lang('api_tokens') ?></h1>
<div id="actions">
    <ul class="actionButtons">
        <li><a href="index.php?a=74"><?= lang('profile') ?></a></li>
    </ul>
</div>
<div class="section">
    <div class="sectionBody">
        <?php if (!evo()->config('api_enabled')) : ?>
            <div class="errmsg"><?= lang('api_tokens_disabled') ?></div>
        <?php endif; ?>
        <p><?= lang('api_tokens_intro') ?></p>
        <form action="index.php?a=152&amp;op=issue" method="post" data-api-token-issue
              data-messages="<?= hsc(js_value($messages)) ?>">
            <table class="user-edit-table">
                <?php
                echo EvoFieldRow::render([
                    'label' => lang('api_token_name'),
                    'body' => sprintf(
                        '<input type="text" name="name" class="inputBox field-fixed-width" maxlength="%d" autocomplete="off">',
                        EvoApiToken::NAME_MAX
                    ),
                    'help' => hsc_for_tpl(lang('api_token_name_note')),
                ]);
                echo EvoFieldRow::render([
                    'label' => lang('api_token_expires'),
                    'body' => '<select name="days" class="inputBox">' . $options . '</select>',
                ]);
                ?>
            </table>
            <p><input type="submit" value="<?= hsc(lang('api_token_issue')) ?>"></p>
        </form>
        <?= $table->render($rows) ?>
    </div>
</div>
<script src="<?= manager_asset('media/script/api-tokens.js') ?>" type="text/javascript"></script>
