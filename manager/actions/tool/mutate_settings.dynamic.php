<?php
if (!isset($modx) || !evo()->isLoggedin()) {
    exit;
}
if (!evo()->hasPermission('settings')) {
    alert()->setError(3);
    alert()->dumpError();
}
// この画面はシェルのモーダルで出す。URL を直接開いたときは、ダッシュボードを出してその上に開く
if (!isEvoPaneRequest()) {
    header('Location: ' . MODX_MANAGER_URL . 'index.php?a=2&open=settings');
    return;
}
require_once MODX_CORE_PATH . 'settings_form.class.inc.php';

// reload system settings from the database.
// this will prevent user-defined settings from being saved as system setting
$stored = EvoSettingsForm::storedValues();
evo()->config = $stored;
// 差し戻された入力を重ねる画面か（systemValues() が取り出す前に見る）
$restored = manager()->hasFormValues();
$values = EvoSettingsForm::systemValues($stored);
if ($restored) {
    // プラグインの欄は evo()->config を読んで描くので、差し戻した入力はここにも重ねる
    foreach ((array)sessionv('pluginSettingNames.system', []) as $name) {
        if (isset($values[$name])) {
            evo()->config[$name] = $values[$name];
        }
    }
}
?>
<script type="text/javascript">
    var lang_chg = <?= js_literal(stripcslashes(lang('confirm_setting_language_change'))) ?>;
</script>
<script type="text/javascript" src="<?= manager_asset('actions/tool/mutate_settings/functions.js') ?>"></script>
<script type="text/javascript" src="<?= manager_asset('actions/tool/mutate_settings/navigation.js') ?>"></script>
<script type="text/javascript" src="<?= manager_asset('actions/tool/mutate_settings/reset.js') ?>"></script>
<form name="settings" class="settings-form" action="index.php" method="post" enctype="multipart/form-data"
      data-modal-size="large" data-unsaved-guard<?= $restored ? ' data-unsaved' : '' ?>>
    <input type="hidden" name="a" value="30"/>
    <h1><?= lang('system_settings') ?></h1>
    <div id="actions">
        <ul class="actionButtons">
            <li class="primary">
                <a href="#" onclick="document.settings.submit();">
                    <?= lang('update') ?>
                </a>
            </li>
            <li>
                <a href="#" onclick="EvoShell.dismissModal();">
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
        <?php
        $settingsForm = new EvoSettingsForm(EvoSettingsForm::definition(), $values, $stored);
        $settingsHtml = $settingsForm->render();
        $evtOut = evo()->invokeEvent('OnSystemSettingsRender');
        $pluginHtml = is_array($evtOut) ? implode('', $evtOut) : '';
        $pluginCategory = $settingsForm->renderPluginCategory($pluginHtml);
        // 保存の処理（save_settings.processor.php）が、プラグインの欄だけを設定として受け、画面に無いキーをログに残すために使う
        sessionv('*pluginSettingNames.system', array_values(array_unique(array_merge(
            $settingsForm->pluginFieldNames(),
            EvoSettingsForm::fieldNames($pluginHtml)
        ))));
        sessionv('*settingsScreenFields', array_values(array_unique(EvoSettingsForm::fieldNames($settingsHtml))));
        ?>
        <?php
        // 差し戻した画面は、断ったときの保存値の控えを引き継ぐ（出し直すまでの間の保存を、次の保存で知らせる）
        $snapshotId = $restored ? (string)($values['settings_snapshot'] ?? '') : '';
        if (EvoSettingsForm::recallSnapshot($snapshotId) === null) {
            $snapshotId = EvoSettingsForm::rememberSnapshot(
                EvoSettingsForm::snapshot($stored, (array)sessionv('pluginSettingNames.system', []))
            );
        }
        ?>
        <input type="hidden" name="settings_snapshot" value="<?= hsc($snapshotId) ?>"/>
        <div class="settings-screen" id="settingsScreen"
             data-remember="<?= config('remember_last_tab') == 0 ? '0' : '1' ?>"
             data-count-text="<?= hsc(lang('settings_search_count')) ?>"
             data-empty-text="<?= hsc(lang('settings_search_empty')) ?>"
             data-hint-text="<?= hsc(lang('settings_search_hint')) ?>"
             data-hint-noname-text="<?= hsc(lang('settings_search_hint_noname')) ?>"
             data-hint-separator="<?= hsc(lang('settings_search_hint_separator')) ?>">
            <div class="settings-toolbar" data-unsaved-ignore>
                <input type="search" class="settings-search" autocomplete="off" data-modal-autofocus
                       placeholder="<?= hsc(lang('settings_search_placeholder')) ?>"
                       aria-label="<?= hsc(lang('settings_search_placeholder')) ?>"/>
                <p class="settings-search-status" role="status" aria-live="polite"></p>
                <?= $settingsForm->renderCategorySelect() ?>
            </div>
            <div class="settings-body">
                <?= $settingsForm->renderNavigation() ?>
                <div class="settings-content">
                    <?= $settingsHtml, $pluginCategory ?>
                </div>
            </div>
        </div>
    </div>
</form>
