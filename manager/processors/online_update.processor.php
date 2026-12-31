<?php
/**
 * アップデート診断（a=312）と、画面からのアップデート（a=313）の JSON の窓口。POST のみ。
 * どちらも、同じ系列の新しいバージョンを GitHub から取得して検証し、このサーバーでアップデートできるかを調べる。
 * a=312 はそこで終わり、サイトのファイルを変えない。a=313 は続けて DB のスナップショットを取り、ファイルを差し替える。
 * DB のアップデートは、画面が続けて開く install/ が行う。
 * temp/upgrade/ の作業用のディレクトリは、控えを残す差し替えのあとを除いて、どの終わり方でも消す。
 * サーバーに強制終了されて残ったものは、次の診断か system:upgrade が消す（差し替えの控えがあるものは残る）。
 *
 * 応答: {"state":"ready|blocked|latest","html":"結果"}。差し替えたときは {"url":"install/ の URL"}。
 * 差し替えたファイルを戻しきれなかったときは 500 だけを返す（画面は、応答が届かなかったときと同じ案内を出す）。
 * GitHub の応答の本文やサーバーのパスは画面に出さず、システムログに残す
 */
if (!isset($modx) || !evo()->isLoggedin()) {
    exit;
}

if (!is_post()) {
    http_response_code(405);
    exit;
}
if (!evo()->hasPermission('settings')) {
    http_response_code(403);
    exit;
}

require_once MODX_CORE_PATH . 'update_check.class.inc.php';
require_once MODX_CORE_PATH . 'system_upgrade.class.inc.php';

/** 一覧に出すファイルの数。超える分は件数だけ出す */
const UPDATE_DIAGNOSIS_LIST_LIMIT = 20;

$applying = (int) manager()->action === 313;
if ($applying) {
    // 差し替えのあとは本体のファイルを読めないので、使うクラスの読み込みと管理操作ログの記録を済ませておく
    require_once MODX_CORE_PATH . 'backup_manager.class.inc.php';
    require_once MODX_CORE_PATH . 'log.class.inc.php';
    (new logHandler())->initAndWriteLog();
}

// 通信と展開の間、同じ利用者のほかの画面の要求を待たせない
session_write_close();

$mode = EvoUpdateCheck::mode();
// サイトの設定が、画面からのアップデートを許しているか
$canApply = $mode === 'apply';
$upgrade = new EvoSystemUpgrade(MODX_BASE_PATH);
$groupFailed = false;
// 取得から展開までのあいだは true。ここで起きた理由の無い失敗は、取得の失敗にする
$downloading = false;

$list = static function (array $items): string {
    $html = '';
    foreach (array_slice($items, 0, UPDATE_DIAGNOSIS_LIST_LIMIT) as $item) {
        $html .= '<li>' . hsc($item) . '</li>';
    }
    if (count($items) > UPDATE_DIAGNOSIS_LIST_LIMIT) {
        $html .= '<li>' . hsc(sprintf(lang('update_diagnosis_more'), count($items) - UPDATE_DIAGNOSIS_LIST_LIMIT)) . '</li>';
    }
    return $html === '' ? '' : "<ul class=\"wrap-anywhere\">{$html}</ul>";
};

/** $problem は $stop の値、$plan は EvoSystemUpgrade::inspect() の値 */
$respond = static function (string $state, ?array $problem, ?array $plan) use ($upgrade, $canApply, $list, &$groupFailed): void {
    if ($state === 'ready') {
        $heading = sprintf(lang('update_diagnosis_ready'), $upgrade->newVersion());
    } elseif ($state === 'latest') {
        $version = $upgrade->currentVersion();
        $heading = sprintf(lang('update_diagnosis_latest'), $version, EvoReleaseSource::series($version));
    } else {
        $heading = vsprintf(lang("update_diagnosis_reason_{$problem['reason']}"), $problem['values']);
    }
    // 結果の箱と、変わるファイルの箱に分ける
    $result = sprintf('<div class="%s">%s</div>', $state === 'blocked' ? 'errmsg' : 'okmsg', hsc($heading));
    if ($problem !== null) {
        $result .= sprintf(
            '<div><p>%s</p>%s</div>',
            hsc(lang("update_diagnosis_reason_{$problem['reason']}_next")),
            $list($problem['items'])
        );
    }
    if ($groupFailed) {
        $result .= '<p class="warning">' . hsc(lang('update_diagnosis_group_note')) . '</p>';
    }
    if ($state === 'ready' && $canApply) {
        $version = $upgrade->newVersion();
        $result .= sprintf(
            '<p>%s</p>'
            . '<p><button type="button" class="button primary" data-update-apply="%s">%s</button></p>'
            . '<p role="status" data-update-running hidden>%s</p>'
            . '<div class="errmsg" role="alert" data-update-lost hidden>%s</div>',
            hsc(lang('update_diagnosis_apply_note')),
            hsc($version),
            hsc(sprintf(lang('update_diagnosis_apply'), $version)),
            hsc(lang('update_diagnosis_apply_running')),
            hsc(lang('update_diagnosis_apply_lost'))
        );
    } elseif ($state === 'ready') {
        $result .= '<p>' . hsc(lang('update_diagnosis_manual')) . '</p>';
    }
    if ($state !== 'latest') {
        $result .= sprintf(
            '<p><a href="https://modx.jp/docs/update.html" target="_blank" rel="noopener">%s</a></p>',
            hsc(lang('dashboard_update_howto'))
        );
    }
    $html = "<div class=\"section\"><div class=\"sectionBody\">{$result}</div></div>";

    if ($plan !== null) {
        $files = '<p>' . hsc(lang('update_diagnosis_files_note')) . '</p>';
        foreach ([
            'update_diagnosis_changed_root' => $plan['changed_root'],
            'update_diagnosis_changed_assets' => $plan['changed_assets'],
            'update_diagnosis_carried' => $plan['carried'],
            'update_diagnosis_dropped' => $plan['dropped'],
        ] as $label => $names) {
            // assets/ は配布物のファイルが並ぶだけなので、数だけを出す
            $body = $label === 'update_diagnosis_changed_assets' ? '' : $list($names);
            $files .= sprintf('<div><h3>%s</h3>%s</div>', hsc(sprintf(lang($label), count($names))), $body);
        }
        $html .= sprintf(
            '<div class="section"><div class="sectionHeader">%s</div><div class="sectionBody">%s</div></div>',
            hsc(lang('update_diagnosis_files')),
            $files
        );
    }

    header('Content-Type: application/json; charset=UTF-8');
    echo json_encode(['state' => $state, 'html' => $html]);
};

if (!EvoUpdateCheck::enabled() || ($applying && !$canApply)) {
    $value = getenv(EvoUpdateCheck::SETTING);
    $respond('blocked', ['reason' => 'setting', 'values' => [$value === false ? $mode : $value], 'items' => []], null);
    return;
}

// 画面が閉じられても、片付けか差し替えの終わりまで進める
ignore_user_abort(true);
@set_time_limit(300);

/**
 * 途中で止まったときの後始末。差し替えの最中なら元に戻し、作業用のディレクトリを消し、原因をシステムログに残す。
 * 返す値は、画面に出す理由（['reason' => 理由の種類, 'values' => 文に差し込む値, 'items' => 並べるもの, 'plan' => 変わるファイル]）
 */
$stop = static function (Throwable $e) use ($upgrade, $applying, &$downloading): array {
    $reason = $e instanceof EvoUpgradeFailure ? $e->reason() : '';
    $values = $e instanceof EvoUpgradeFailure ? $e->values() : [];
    if ($reason === '') {
        $reason = $downloading ? 'download' : 'unexpected';
    }
    $notRestored = [];
    if ($upgrade->state() === 'swapping') {
        $reason = 'rolled_back';
        $notRestored = $upgrade->rollback();
        if (function_exists('opcache_reset')) {
            @opcache_reset();
        }
    }
    if (!$notRestored) {
        $upgrade->cleanup();
    }

    $source = $applying ? 'Online update' : 'Update diagnosis';
    evo()->logEvent(0, in_array($reason, ['unexpected', 'rolled_back'], true) ? 3 : 2, "{$source} stopped", $source, [
        'reason' => $reason,
        'error' => $e->getMessage(),
        'file' => $e->getFile(),
        'line' => $e->getLine(),
        'not_restored' => $notRestored,
    ]);
    if ($notRestored) {
        http_response_code(500);
        exit;
    }

    $problem = ['reason' => $reason, 'values' => [], 'plan' => $values['plan'] ?? null];
    // 場所の空文字はサイトのルート
    $problem['items'] = array_map(static function (string $path): string {
        return $path === '' ? lang('update_diagnosis_site_root') : $path;
    }, $values['files'] ?? []);
    if ($reason === 'disk_space') {
        $problem['values'] = [evo()->nicesize($values['bytes'])];
    } elseif ($reason === 'php_version') {
        $problem['values'] = [$values['version'], $values['required'], PHP_VERSION];
    } elseif ($reason === 'unsupported') {
        $problem['items'] = [lang("update_diagnosis_need_{$values['need']}")];
    }
    return $problem;
};

if ($applying) {
    // 時間切れ・メモリ不足などの Fatal でも元に戻し、JSON で答える
    ini_set('display_errors', '0');
    register_shutdown_function(static function () use ($upgrade, $stop, $respond) {
        $error = manager_last_fatal_error();
        // 差し替えが済んだあとと、$stop が戻しに入ったあとは、控えを消さないように何もしない
        if ($error === null || !in_array($upgrade->state(), ['prepare', 'swapping'], true)) {
            return;
        }
        restore_error_handler();
        manager_extend_memory_limit_for_shutdown();
        @set_time_limit(60);
        $problem = $stop(new ErrorException($error['message'], 0, $error['type'], $error['file'], $error['line']));
        http_response_code(200);
        $respond('blocked', $problem, null);
    });
} else {
    register_shutdown_function([$upgrade, 'cleanup']);
}
// EvoSystemUpgrade は、呼ぶ側が警告を例外に変えている前提で書かれている
set_error_handler(static function ($severity, $message, $file, $line) {
    if (!(error_reporting() & $severity) || in_array($severity, [E_DEPRECATED, E_USER_DEPRECATED], true)) {
        return false;
    }
    throw new ErrorException($message, 0, $severity, $file, $line);
});

$state = 'blocked';
$problem = null;
$plan = null;
$error = null;
$noProgress = static function () {
};
try {
    $upgrade->checkZipExtension();
    $upgrade->checkSite();
    $upgrade->lock();
    $downloading = true;
    if (!$upgrade->chooseRelease(null)) {
        $state = 'latest';
    } else {
        if (!$upgrade->fetch($noProgress)['verified']) {
            throw new RuntimeException('The release has no sha256 digest, so the download cannot be verified.');
        }
        if ($canApply) {
            $upgrade->checkWebServer(serverv('SCRIPT_FILENAME', ''));
        }
        $upgrade->extract(static function () use (&$groupFailed) {
            $groupFailed = true;
        });
        if ($applying && post_strvar('version') !== $upgrade->newVersion()) {
            throw new RuntimeException("The latest release is now {$upgrade->newVersion()}, which is not the one shown by the diagnosis.");
        }
        $downloading = false;
        $plan = $upgrade->inspect();
        $state = 'ready';

        if ($applying) {
            $backup = new EvoBackupManager();
            if ($backup->createSnapshot($backup->store()->autoFilename(EvoSnapshotStore::PRE_UPGRADE_PREFIX)) === false) {
                throw new RuntimeException('Cannot write the database snapshot in ' . $backup->store()->dir());
            }
            $upgrade->prepare();
            $backupDir = $upgrade->openBackup();
            // manager/ が無くなっても FTP で読めるように、手で戻す手順を控えの隣に置く
            copy(MODX_CORE_PATH . 'setup/update_recovery.txt', $upgrade->workDir() . '/RECOVERY.txt');
            evo()->logEvent(0, 1, 'Online update started', 'Online update', [
                'from' => $upgrade->currentVersion(),
                'to' => $upgrade->newVersion(),
                'release' => $upgrade->releaseTag(),
                'db_backup' => $backup->createdPath(),
                'backup_dir' => $backupDir,
            ]);
            $upgrade->swap($noProgress, true);
        }
    }
} catch (Throwable $e) {
    $error = $e;
}
// 後始末は、ログのメールなどの警告で止めない
restore_error_handler();
if ($error !== null) {
    $state = 'blocked';
    // 戻しきれなかったときは、500 を返してここで終わる
    $problem = $stop($error);
    $plan = $problem['plan'];
}

if ($upgrade->state() === 'swapped') {
    // manager/ は新しいバージョンに替わっている。ファイルを何も読まずに答えて終わる（manager/index.php にも戻らない）
    if (function_exists('opcache_reset')) {
        @opcache_reset();
    }
    $upgrade->removePackage();
    $upgrade->removeOldBackups();
    header('Content-Type: application/json; charset=UTF-8');
    echo json_encode(['url' => MODX_SITE_URL . 'install/']);
    exit;
}

$upgrade->cleanup();
$respond($state, $problem, $plan);
