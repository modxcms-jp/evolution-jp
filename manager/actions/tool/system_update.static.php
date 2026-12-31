<?php
/**
 * システムアップデートの画面（a=311）。ボタンを押したときに、JS がアップデートできるかの確認を a=312 へ、アップデートを a=313 へ依頼する（media/script/system-update.js）
 */
if (!isset($modx) || !evo()->isLoggedin()) {
    exit;
}
if (!evo()->hasPermission('settings')) {
    alert()->setError(3);
    alert()->dumpError();
}
?>
<h1><?= lang('system_update') ?></h1>
<div id="actions">
    <ul class="actionButtons">
        <li><a href="index.php?a=2"><?= lang('cancel') ?></a></li>
    </ul>
</div>
<div data-system-update>
    <div class="section">
        <div class="sectionBody">
            <p><?= lang('system_update_intro') ?></p>
            <p><button type="button" class="button primary" data-check-run><?= lang('system_update_check') ?></button></p>
            <p role="status" data-check-running hidden><?= lang('system_update_checking') ?></p>
            <div class="errmsg" role="alert" data-check-lost hidden>
                <?= lang('system_update_check_lost') ?>
                <a href="https://modx.jp/docs/update.html" target="_blank" rel="noopener"><?= lang('dashboard_update_howto') ?></a>
            </div>
        </div>
    </div>
    <div aria-live="polite" data-check-result></div>
</div>
<script src="<?= manager_asset('media/script/system-update.js') ?>" type="text/javascript"></script>
