<?php
/**
 * アップデート診断（a=311）。ボタンを押したときに、JS が診断を a=312 へ、アップデートを a=313 へ依頼する（media/script/update-diagnosis.js）
 */
if (!isset($modx) || !evo()->isLoggedin()) {
    exit;
}
if (!evo()->hasPermission('settings')) {
    alert()->setError(3);
    alert()->dumpError();
}
?>
<h1><?= lang('update_diagnosis') ?></h1>
<div id="actions">
    <ul class="actionButtons">
        <li><a href="index.php?a=2"><?= lang('cancel') ?></a></li>
    </ul>
</div>
<div data-update-diagnosis>
    <div class="section">
        <div class="sectionBody">
            <p><?= lang('update_diagnosis_intro') ?></p>
            <p><button type="button" class="button primary" data-diagnosis-run><?= lang('update_diagnosis_run') ?></button></p>
            <p role="status" data-diagnosis-running hidden><?= lang('update_diagnosis_running') ?></p>
            <div class="errmsg" role="alert" data-diagnosis-lost hidden>
                <?= lang('update_diagnosis_lost') ?>
                <a href="https://modx.jp/docs/update.html" target="_blank" rel="noopener"><?= lang('dashboard_update_howto') ?></a>
            </div>
        </div>
    </div>
    <div aria-live="polite" data-diagnosis-result></div>
</div>
<script src="<?= manager_asset('media/script/update-diagnosis.js') ?>" type="text/javascript"></script>
