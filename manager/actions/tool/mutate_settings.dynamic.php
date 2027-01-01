<?php
if (!isset($modx) || !evo()->isLoggedin()) {
    exit;
}
if (!evo()->hasPermission('settings')) {
    alert()->setError(3);
    alert()->dumpError();
}
require_once MODX_CORE_PATH . 'settings_form.class.inc.php';
// check to see the edit settings page isn't locked
$username = manager()->editLockedBy(17);
if ($username !== '') {
    alert()->setError(5, sprintf(lang('lock_settings_msg'), $username));
    alert()->dumpError();
}

// reload system settings from the database.
// this will prevent user-defined settings from being saved as system setting
$stored = EvoSettingsForm::storedValues();
evo()->config = $stored;
$values = EvoSettingsForm::systemValues($stored);
?>
<script type="text/javascript">
    var lang_chg = <?= js_literal(stripcslashes(lang('confirm_setting_language_change'))) ?>;
</script>
<script type="text/javascript" src="<?= manager_asset('actions/tool/mutate_settings/functions.js') ?>"></script>
<form name="settings" action="index.php" method="post" enctype="multipart/form-data">
    <input type="hidden" name="a" value="30"/>
    <h1><?= lang('system_settings') ?></h1>
    <div id="actions">
        <ul class="actionButtons">
            <li class="primary">
                <a href="#" onclick="documentDirty=false; document.settings.submit();">
                    <?= lang('update') ?>
                </a>
            </li>
            <li>
                <a href="#" onclick="EvoShell.go('index.php?a=2');">
                    <?= lang('cancel') ?>
                </a>
            </li>
        </ul>
    </div>
    <div class="sectionBody">
        <input type="hidden" name="site_id" value="<?= hsc($values['site_id'] ?? '') ?>"/>
        <?php
        if (in_array((string)($values['settings_version'] ?? ''), ['', '0'], true)) {
            ?>
            <p><?= lang('settings_after_install') ?></p>
            <?php
        }
        ?>
        <div class="tab-pane" id="settingsPane">
            <?php
            $settingsForm = new EvoSettingsForm(EvoSettingsForm::definition(), $values, $stored);
            $settingsHtml = $settingsForm->render();
            $evtOut = evo()->invokeEvent('OnSystemSettingsRender');
            $pluginHtml = is_array($evtOut) ? implode('', $evtOut) : '';
            echo $settingsHtml, $pluginHtml;
            // 保存の処理（save_settings.processor.php）が、プラグインの欄だけを設定として受け、画面に無いキーをログに残すために使う
            sessionv('*pluginSettingNames.system', array_values(array_unique(array_merge(
                $settingsForm->pluginFieldNames(),
                EvoSettingsForm::fieldNames($pluginHtml)
            ))));
            sessionv('*settingsScreenFields', array_values(array_unique(EvoSettingsForm::fieldNames($settingsHtml))));
            ?>
        </div>
    </div>
</form>
<script>
    tpSettings = new WebFXTabPane(
        document.getElementById("settingsPane"),
        <?= config('remember_last_tab') == 0 ? 'false' : 'true' ?>
    );
</script>
