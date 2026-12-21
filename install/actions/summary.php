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

// check directories
// cache exists?
if (!is_dir(rtrim(MODX_CACHE_PATH, '/')) && !mkd(MODX_CACHE_PATH)) {
    echo p(echo_failed() . lang('checking_if_cache_exist'));
    $errors += 1;
}

// cache writable?
if (!is_writable(rtrim(MODX_CACHE_PATH, '/'))) {
    $_ = echo_failed();
    $errors += 1;
} else {
    $_ = echo_ok();
    mkd(MODX_CACHE_PATH . 'rss');
}
echo p($_ . lang('checking_if_cache_writable'));

if (is_writable(rtrim(MODX_CACHE_PATH, '/'))) {
    // cache files writable?
    if (!is_file(MODX_CACHE_PATH . 'siteCache.idx.php')) {
        // make an attempt to create the file
        file_put_contents(MODX_CACHE_PATH . 'siteCache.idx.php', '<?php //MODX site cache file ?>');
    }
    if (!is_writable(MODX_CACHE_PATH . 'siteCache.idx.php')) {
        $_ =  echo_failed();
        $errors += 1;
    } else $_ =  echo_ok();
    echo p($_ . lang('checking_if_cache_file_writable'));

    file_put_contents(MODX_CACHE_PATH . 'basicConfig.php', '<?php $cacheRefreshTime=0; ?>');

    if (!is_writable(MODX_CACHE_PATH . 'basicConfig.php')) {
        $_ = echo_failed();
        $errors += 1;
    } else $_ = echo_ok();
    echo p($_ . lang('checking_if_cache_file2_writable'));
}

if (!is_dir(MODX_BASE_PATH . 'assets/images')) {
    if (!is_dir(MODX_BASE_PATH . 'content')) {
        echo p(echo_failed() . lang('checking_if_content_exists'));
        $errors += 1;
    }

    // cache writable?
    $dir_images = MODX_BASE_PATH . 'content/images';
    $dir_files  = MODX_BASE_PATH . 'content/files';
    $dir_media  = MODX_BASE_PATH . 'content/media';

    if (!is_writable(MODX_BASE_PATH . 'content')) {
        $_ = echo_failed();
        $errors += 1;
    } else {
        $_ = echo_ok();
        mkd($dir_images);
        mkd($dir_files);
        mkd($dir_media);
    }
    echo p($_ . lang('checking_if_content_writable'));

    if (is_writable(MODX_BASE_PATH . 'content')) {
        if (!is_dir($dir_images) || !is_dir($dir_files) || !is_dir($dir_media)) {
            echo p(echo_failed() . lang('checking_if_images_exist'));
            $errors += 1;
        } else {
            // File Browser directories writable?
            if (!is_writable($dir_images) || !is_writable($dir_files) || !is_writable($dir_media)) {
                $_ = echo_failed();
                $errors += 1;
            } else {
                $_ = echo_ok();
            }
            echo p($_ . lang('checking_if_images_writable'));
        }
    }
}

if (!is_dir(MODX_BASE_PATH . 'temp')) {
    echo p(echo_failed() . lang('checking_if_temp_exists'));
    $errors += 1;
}

// cache writable?

require_once MODX_BASE_PATH . 'manager/includes/snapshot_store.class.inc.php';
if (!is_writable(MODX_BASE_PATH . 'temp')) {
    $_ = echo_failed();
    $errors += 1;
} else {
    $_ = echo_ok();
    mkd(MODX_BASE_PATH . 'temp/export');
    mkd(rtrim(EvoSnapshotStore::defaultDir(), '/'));
    if (is_dir(EvoSnapshotStore::defaultDir()) && is_writable(EvoSnapshotStore::defaultDir())) {
        EvoSnapshotStore::protect(EvoSnapshotStore::defaultDir());
    }
}
echo p($_ . lang('checking_if_temp_writable'));

if (is_writable(MODX_BASE_PATH . 'temp')) {
    if (!is_dir(MODX_BASE_PATH . 'temp/export')) {
        echo p(echo_failed() . lang('checking_if_export_exists'));
        $errors += 1;
    }

    // export writable?
    if (!is_writable(MODX_BASE_PATH . 'temp/export')) {
        $_ = echo_failed();
        $errors += 1;
    } else $_ = echo_ok();
    echo p($_ . lang('checking_if_export_writable'));

    // backup exists?
    if (!is_dir(EvoSnapshotStore::defaultDir())) {
        $errors += 1;
        echo p(echo_failed() . lang('checking_if_backup_exists'));
    }

    // backup writable?
    if (!is_writable(EvoSnapshotStore::defaultDir())) {
        $_ = echo_failed();
        $errors += 1;
    } else $_ = echo_ok();
    echo p($_ . lang('checking_if_backup_writable'));
}

// config.inc.php writable?
$config_path = MODX_BASE_PATH . 'manager/includes/config.inc.php';

// 無ければ仮の中身で作って書き込めるか確かめ、確かめたら消す。
// 本当の設定は instprocessor.php が書く。残すと、インストールが途中で失敗したときに中身のない設定ファイルになる
$isPlaceholder = false;
if (!is_file($config_path)) {
    $isPlaceholder = @file_put_contents($config_path, '<?php //MODX configuration file ?>') !== false;
}

$isWriteable = EvoSetup::configWritable();
if ($isPlaceholder) {
    @unlink($config_path);
}
if (!$isWriteable) {
    if ($_SESSION['is_upgradeable'] == 0) {
        $_ = echo_failed() . '</p><p><strong>' . lang('config_permissions_note') . '</strong>';
    } else {
        $_ = echo_failed() . '</p><p><strong>' . lang('config_permissions_upg_note') . '</strong>';
    }
    $errors += 1;
} else  $_ = echo_ok();
echo p($_ . lang('checking_if_config_exist_and_writable'));

echo sprintf(
    '<p>%s %s <strong>%s%s </strong></p>',
    echo_ok(),
    lang('checking_sql_version'),
    lang('sql_version_is'),
    $modx->db->getVersion()
);

// 本体の表は InnoDB で作る・InnoDB に変換するので、InnoDB が使えない DB は、ここで止める（新規インストールもアップデートも）
require_once MODX_SETUP_PATH . 'convert2innodb.php';
if (!(new convert2innodb())->isAvailable()) {
    echo p(echo_failed() . ' ' . lang('checking_innodb') . '</p><p><strong>' . lang('innodb_unavailable_note') . '</strong>');
    $errors += 1;
} else {
    echo p(echo_ok() . ' ' . lang('checking_innodb'));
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

function mkd($path)
{
    $rs = false;
    if (!is_dir($path)) {
        $rs = mkdir($path, 0777, true);
        if ($rs) {
            chmod($path, 0777);
            clearstatcache(); // ディレクトリ作成後のキャッシュをクリア
        }
    }

    if (!is_file($path . '/index.html')) {
        $rs = file_put_contents($path . '/index.html', '');
        if ($rs) {
            chmod($path . '/index.html', 0666);
            clearstatcache(); // ファイル作成後のキャッシュをクリア
        }
        if (!is_writable($path . '/index.html')) {
            echo echo_failed($path); // エラーメッセージを改善するために、エラー抑制を削除
        }
    }

    return $rs;
}

function p($str)
{
    return '<p>' . $str . '</p>';
}
