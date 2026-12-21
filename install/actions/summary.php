<?php

$chkagree = post_boolvar('chkagree', (bool) sessionv('chkagree'));
$isUpgrade = sessionv('is_upgradeable');
if ($isUpgrade) {
    $chkagree = 1;
    sessionv('*chkagree', 1);
}

if (sessionv('prevAction') === 'options') {
    saveInstallSelection();
    if (sessionv('is_upgradeable')) {
        sessionv('*convert_to_utf8mb4', post_strvar('convert_to_utf8mb4', '1') === '0' ? 0 : 1);
        require_once MODX_CORE_PATH . 'offset_timezone.class.inc.php';
        $offsetPending = EvoOffsetTimezone::pendingChoice();
        if ($offsetPending !== null) {
            $offsetChoices = EvoOffsetTimezone::choices($offsetPending);
            sessionv('*offset_timezone_choice', post_choicevar('offset_timezone_choice', $offsetChoices, $offsetChoices[0]));
        }
        require_once MODX_CORE_PATH . 'revostyle_switch.class.inc.php';
        if (EvoRevoStyleSwitch::pending()) {
            sessionv('*switch_revostyle', post_strvar('switch_revostyle', '1') === '0' ? 0 : 1);
        }
    }
}

$preinstallLangKey = $isUpgrade ? 'preupdate_validation' : 'preinstall_validation';
$summaryCheckLangKey = $isUpgrade ? 'summary_update_check' : 'summary_setup_check';
echo '<h2>' . lang($preinstallLangKey) . '</h2>';
echo '<h3>' . lang($summaryCheckLangKey) . '</h3>';
$errors = 0;

// check sessions
if (sessionv('test') != 1) {
    echo p(echo_failed() . lang('checking_sessions'));
    $errors += 1;
}

// 使うディレクトリを用意してから確かめる（EvoInstallPreflight）
foreach (EvoInstallPreflight::prepareDirectories()['failed'] as $path) {
    echo echo_failed(hsc($path));
}
foreach (EvoInstallPreflight::checks() as $check) {
    if (!$check['ok']) {
        $errors += 1;
    }
    echo summaryCheckRow($check, $isUpgrade);
}

// 時差の移し替えで直し方を選んだとき（オプションの画面）は、選んだものを示す
if ($isUpgrade) {
    require_once MODX_CORE_PATH . 'offset_timezone.class.inc.php';
    $offsetPending = EvoOffsetTimezone::pendingChoice();
    if ($offsetPending !== null) {
        $offsetChoice = EvoOffsetTimezone::chosen($offsetPending, (string)sessionv('offset_timezone_choice', ''));
        echo p(echo_ok() . hsc(lang('offset_timezone_title')) . ': ' . hsc(sprintf(
            lang('offset_timezone_' . $offsetChoice),
            $offsetPending['timezone']
        )));
    }
}

// Version and strict mode check end

// andrazk 20070416 - add install flag and disable manager login

if (is_writable(MODX_CACHE_PATH)) {
    // make an attempt to create the file
    file_put_contents(MODX_CACHE_PATH . 'installProc.inc.php', '<?php $installStartTime = ' . time() . '; ?>');
}

if ($errors > 0) {
?>
    <p>
        <?php
        echo '<strong>' . lang('setup_cannot_continue') . '</strong>';
        if ($errors > 1) {
            echo $errors . ' ';
            echo lang('errors');
            echo lang('please_correct_errors');
            echo lang('and_try_again_plural');
        } else {
            echo lang('error');
            echo lang('please_correct_error');
            echo lang('and_try_again');
        }
        echo lang('visit_forum');
        ?>
    </p>
<?php
}

echo p('&nbsp;');

// アップデートで InnoDB でない本体の表が残っていれば、実行の前に変換の段を通す
require_once MODX_CORE_PATH . 'migrator.class.inc.php';
$needsConvert = $isUpgrade && !$errors && EvoMigrator::hasMyisamCoreTables((string) db()->table_prefix);
$nextAction = $errors ? 'summary' : ($needsConvert ? 'convert' : 'install');
$nextButton = $errors ? lang('retry') : ($isUpgrade ? lang('upgrade') : lang('install'));
$nextVisibility = $errors > 0 || $chkagree ? 'visible' : 'hidden';
$agreeToggle = $errors > 0 ? '' : " onclick=\"if(document.getElementById('chkagree').checked){document.getElementById('nextbutton').style.visibility='visible';}else{document.getElementById('nextbutton').style.visibility='hidden';}\"";
$nextButtonProgress = $nextAction !== 'summary'
    ? ($isUpgrade ? lang('upgrade_in_progress') : lang('install_in_progress'))
    : '';
?>
<?php // ほかの画面と同じ送り先にする。index.php を付けると、/install/ へ転送するサーバーで POST の中身が失われる ?>
<form id="install" action="<?= hsc(MODX_SITE_URL) ?>install/" method="POST">
    <div>
        <input type="hidden" value="<?= $nextAction ?>" name="action" />
        <input type="hidden" value="1" name="options_selected" />
        <input type="hidden" name="prev_action" value="summary" />
    </div>

    <?php if (!$isUpgrade): ?>
        <h2><?= lang('agree_to_terms') ?></h2>
        <p>
            <input type="checkbox" value="1" id="chkagree" name="chkagree"
                   style="line-height:18px" <?= $chkagree ? 'checked="checked" ' : "" ?><?= $agreeToggle ?>/><label
                for="chkagree"
                style="display:inline;float:none;line-height:18px;"> <?= lang('iagree_box') ?> </label>
        </p>
    <?php endif; ?>
        <p class="buttonlinks">
            <a href="javascript:void(0);" class="prev"
               title="<?= lang('btnback_value') ?>"><span><?= lang('btnback_value') ?></span></a>
            <a href="javascript:void(0);" class="next" id="nextbutton" title="<?= $nextButton ?>"
               style="visibility:<?= $nextVisibility ?>"><span><?= $nextButton ?></span></a>
        </p>
    </form>
    <script type="text/javascript">
        (function () {
            var form = document.getElementById('install');
            var prevButton = document.querySelector('a.prev');
            var nextButton = document.querySelector('a.next');
            var nextButtonProgress = <?= json_encode($nextButtonProgress) ?>;
            var submitting = false;

            prevButton.addEventListener('click', function (evt) {
                evt.preventDefault();
                form.querySelector('input[name=action]').value = 'options';
                form.submit();
            });

            nextButton.addEventListener('click', function (evt) {
                evt.preventDefault();
                if (submitting) {
                    return;
                }

                submitting = true;
                nextButton.classList.add('disabled');
                prevButton.classList.add('disabled');
                if (nextButtonProgress) {
                    nextButton.querySelector('span').textContent = nextButtonProgress;
                }

                form.submit();
            });
        }());
    </script>

<?php
function echo_ok()
{
    return '<span class="ok">' . lang('ok') . '</span>';
}

function echo_failed($msg = NULL)
{
    if ($msg === null) {
        $msg = lang('failed');
    }
    return '<span class="notok">' . $msg . '</span>';
}

/**
 * 事前の確かめの 1 行（EvoInstallPreflight::checks() の 1 つ）。
 * 設定ファイルと InnoDB は失敗のときに案内を添え、InnoDB の行の前には DB のバージョンを示す
 */
function summaryCheckRow(array $check, $isUpgrade)
{
    $mark = $check['ok'] ? echo_ok() : echo_failed();
    if ($check['key'] === 'checking_if_config_exist_and_writable') {
        if (!$check['ok']) {
            $mark .= '</p><p><strong>' . lang($isUpgrade ? 'config_permissions_upg_note' : 'config_permissions_note') . '</strong>';
        }
        return p($mark . lang($check['key']));
    }
    if ($check['key'] === 'checking_innodb') {
        $version = sprintf(
            '<p>%s %s <strong>%s%s </strong></p>',
            echo_ok(),
            lang('checking_sql_version'),
            lang('sql_version_is'),
            db()->getVersion()
        );
        $note = $check['ok'] ? '' : '</p><p><strong>' . lang('innodb_unavailable_note') . '</strong>';
        return $version . p($mark . ' ' . lang($check['key']) . $note);
    }
    return p($mark . lang($check['key']));
}

function p($str)
{
    return '<p>' . $str . '</p>';
}
