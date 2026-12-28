<?php
require_once MODX_CORE_PATH . 'settings_form.class.inc.php';
// 変えられない相手の画面は、保存・削除のボタンを出さない
$canManage = $action !== 12 || manager()->canManageUser($userid);
// 管理画面・エディター・ファイルのタブは、グローバル設定と同じ設定の定義から描く（ユーザーごとに変えられる行だけ）
$settingsForm = new EvoSettingsForm(
    EvoSettingsForm::definition(),
    $user,
    EvoSettingsForm::storedValues(),
    'user'
);
?>
<form action="index.php?a=32" method="post" name="userform" enctype="multipart/form-data">
    <input type="hidden" name="mode" value="<?= hsc(EvoFormFlow::mode('user')) ?>">
    <input type="hidden" name="userid" value="<?= $userid ?>">
    <input type="hidden" name="blockedmode" value="<?= blockedmode($user) ?>"/>
    <h1><?= lang('user_title') ?></h1>
    <div id="actions">
        <ul class="actionButtons">
            <?php
            if ($canManage) {
                echo aButtonSave();
                echo aButtonDelete($action, $userid);
            }
            echo aButtonCancel();
            ?>
        </ul>
    </div>
    <!-- Tab Start -->
    <div class="sectionBody">
        <div class="tab-pane" id="userPane">
            <div class="tab-page" id="tabGeneral">
                <?php include __DIR__ . '/form/tab_general.php'; ?>
            </div>
            <div class="tab-page" id="tabProfile">
                <?php include __DIR__ . '/form/tab_profile.php'; ?>
            </div>
            <!-- ユーザー・管理画面・エディター・ファイルの設定 -->
            <?= $settingsForm->render() ?>
            <?php
            if (config('use_udperms') == 1) {
                echo '<div class="tab-page" id="tabAccess">';
                include __DIR__ . '/form/tab_access.php';
                echo '</div>';
            }
            // ログイン履歴（よく使う場所）。編集のときだけ、logs の権限のある人にだけ見せる
            if ($action === 12 && evo()->hasPermission('logs')) {
                echo '<div class="tab-page" id="tabLoginHistory">';
                include __DIR__ . '/form/tab_login_history.php';
                echo '</div>';
            }
            // invoke OnUserFormRender event
            $tmp = [
                'id' => $userid,
                'usersettings' => $user
            ];
            $evtOut = evo()->invokeEvent('OnUserFormRender', $tmp);
            $pluginSettingNames = $settingsForm->pluginFieldNames();
            if (is_array($evtOut)) {
                echo implode('', $evtOut);
                $pluginSettingNames = array_merge($pluginSettingNames, EvoSettingsForm::fieldNames(implode('', $evtOut)));
            }
            // 保存（save_user.functions.php）が、プラグインが出した欄だけを設定として受けるために覚えておく
            sessionv('*pluginSettingNames.user', array_values(array_unique($pluginSettingNames)));
            ?>
        </div>
    </div>
    <?php if ($canManage) { ?>
        <input type="submit" name="save" class="hidden">
    <?php } ?>
</form>
