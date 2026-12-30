<?php
/**
 * Command: system:upgrade
 * Description: 新しいリリースを取得して検証し、バックアップを取ってファイルを差し替え、新しいコードの migrate まで行う
 */

require_once MODX_CORE_PATH . 'migrator.class.inc.php';
require_once MODX_CORE_PATH . 'setup.class.inc.php';
require_once MODX_CORE_PATH . 'version_requirement.class.inc.php';
require_once MODX_CORE_PATH . 'release_source.class.inc.php';
require_once MODX_CORE_PATH . 'upgrade_backup_zip.class.inc.php';
// 差し替えの前に、手順とファイルの操作のクラスを読み込んでおく（差し替えのあとは古い manager/ から読み込めない）
require_once MODX_CORE_PATH . 'system_upgrade.class.inc.php';
require_once MODX_CORE_PATH . 'snapshot_store.class.inc.php';
require_once MODX_CORE_PATH . 'backup_manager.class.inc.php';
require_once MODX_MANAGER_PATH . 'media/browser/evo/lib/BrowserConfig.php';

$usage = <<<'TXT'
Usage: php evo.php system:upgrade [--tag=<tag> | --zip=<path>] [--yes] [--driver=mysqldump|php] [--convert-utf8mb4 | --skip-utf8mb4] [--convert-innodb]
       [--base-url=<path>] [--backup-zip]

Fetches a newer release of the same series (X.Y) from GitHub, verifies it, backs up the database and the files
that are replaced, replaces the files and runs php evo.php migrate with the new code.

Options:
  --tag=<tag>          Use this release (e.g. release-1.4.1). A tag of another series is allowed
  --zip=<path>         Use a distribution zip on this machine (no network, no checksum). Another series is allowed
  --yes                Do not ask for confirmation
  --driver=<driver>    How to back up the database: mysqldump (default) or php (same as db:snapshot).
                       Use --driver=php when mysqldump is not installed
  --convert-utf8mb4    Passed to php evo.php migrate
  --skip-utf8mb4       Passed to php evo.php migrate
  --convert-innodb     Passed to php evo.php migrate
  --base-url=<path>    Passed to php evo.php migrate (places .htaccess with this RewriteBase)
  --backup-zip         Before replacing, also make a zip of the site files in temp/upgrade/<name>/.
                       Not in the zip: temp/, content/, assets/cache/, the images, media and files folders,
                       the snapshot folders, and the files with passwords (manager/includes/config.inc.php,
                       extra.config.php, the phpmailer config.inc.php and .env), which are carried over or not
                       touched. Stops without replacing when the zip cannot be made

Replaced: manager/ and install/ (whole directories), the files in the top directory of the package,
and the files of the package under assets/ (files you added to assets/ stay).
Not touched: content/, temp/ and .htaccess. Site files such as manager/includes/config.inc.php,
manager/.htaccess and the theme config.php are carried over to the new manager/.
install/ is replaced only when the site has it.
Never replaced to an older or the same version.

To undo: put back the files from temp/upgrade/<name>/backup/ and restore the pre-upgrade- snapshot
from the backup manager of the manager.
TXT;

// --backup-zip の zip について、確認の画面と終わりの案内で出す一文
const UPGRADE_BACKUP_ZIP_SECRET_NOTE = 'Remove the zip from the server once you have downloaded it.';

// ---- 1. 引数 ----
$tag = null;
$zipPath = null;
$assumeYes = false;
$driver = 'mysqldump';
$convertUtf8mb4 = null;
$convertInnodb = false;
$baseUrl = null;
$backupZip = false;
foreach ($args as $arg) {
    if ($arg === '--help' || $arg === '-h') {
        cli_out($usage);
        return;
    }
    if (strpos($arg, '--tag=') === 0 && $tag === null) {
        $tag = substr($arg, strlen('--tag='));
        if (!preg_match('/^release-[0-9A-Za-z.]+$/', $tag)) {
            cli_usage("Invalid tag: {$tag}\n\n" . $usage);
        }
        continue;
    }
    if (strpos($arg, '--zip=') === 0 && $zipPath === null) {
        $zipPath = substr($arg, strlen('--zip='));
        if ($zipPath === '') {
            cli_usage($usage);
        }
        continue;
    }
    if ($arg === '--yes') {
        $assumeYes = true;
        continue;
    }
    if (strpos($arg, '--driver=') === 0) {
        $driver = substr($arg, strlen('--driver='));
        continue;
    }
    if ($arg === '--convert-utf8mb4' && $convertUtf8mb4 === null) {
        $convertUtf8mb4 = true;
        continue;
    }
    if ($arg === '--skip-utf8mb4' && $convertUtf8mb4 === null) {
        $convertUtf8mb4 = false;
        continue;
    }
    if ($arg === '--convert-innodb' && !$convertInnodb) {
        $convertInnodb = true;
        continue;
    }
    if (strpos($arg, '--base-url=') === 0 && $baseUrl === null) {
        $baseUrl = cli_base_url_value(substr($arg, strlen('--base-url=')));
        if ($baseUrl === null) {
            cli_usage($usage);
        }
        continue;
    }
    if ($arg === '--backup-zip' && !$backupZip) {
        $backupZip = true;
        continue;
    }
    cli_usage($usage);
}
if ($tag !== null && $zipPath !== null) {
    cli_usage("--tag and --zip cannot be used together.\n\n" . $usage);
}
if ($driver !== 'mysqldump' && $driver !== 'php') {
    cli_usage($usage);
}

// ---- 2. 終了時の処理 ----
$base = MODX_BASE_PATH;
$upgrade = new EvoSystemUpgrade($base);
$upgradeContext = [];
$upgradeStrict = false;
register_shutdown_function('upgrade_on_shutdown');

// ---- 3. 事前の確かめ（サイトの状態） ----
$hadInstall = $upgrade->hadInstall();
if (!is_file($base . 'manager/includes/config.inc.php')) {
    cli_usage('This site is not installed yet (manager/includes/config.inc.php is missing).');
}
if ((new EvoMigrator())->updatePending()) {
    cli_usage(
        'This site has an unfinished update. Finish it with ' . cli_migrate_rerun($convertUtf8mb4, $convertInnodb, null, $baseUrl)
        . ($hadInstall ? ' (or the updater, install/)' : '') . ' first.'
    );
}
if (!function_exists('passthru') || PHP_BINARY === '') {
    cli_usage('passthru() or PHP_BINARY is not available. php evo.php migrate has to run in another process after the files are replaced.');
}
try {
    $upgrade->checkZipExtension();
} catch (EvoUpgradeStop $e) {
    cli_usage($e->getMessage());
}
if ($zipPath === null && (!ini_get('allow_url_fopen') || !in_array('https', stream_get_wrappers(), true))) {
    cli_usage('allow_url_fopen and the https stream (openssl) are needed to fetch a release from GitHub. Use --zip=<path> instead.');
}
$ownerProblem = cli_owner_problem($base, 'system:upgrade');
if ($ownerProblem !== null) {
    cli_usage($ownerProblem);
}
try {
    $upgrade->checkSite();
    $upgrade->lock();
} catch (EvoUpgradeStop $e) {
    cli_usage($e->getMessage());
}

// 取得と確認の間だけ、警告を例外に変えて、失敗の理由を表示する
set_error_handler(static function ($severity, $message, $file, $line) {
    global $upgradeStrict;
    if (!$upgradeStrict || !(error_reporting() & $severity) || in_array($severity, [E_DEPRECATED, E_USER_DEPRECATED], true)) {
        return false;
    }
    throw new ErrorException($message, 0, $severity, $file, $line);
});

$upgradeStrict = true;
try {
    // ---- 4. 配布 zip を手に入れる ----
    if ($zipPath !== null) {
        $upgrade->useZip($zipPath);
    } elseif (!$upgrade->chooseRelease($tag)) {
        $currentVersion = $upgrade->currentVersion();
        $currentSeries = EvoReleaseSource::series($currentVersion);
        cli_out("Already up to date: {$currentVersion} is the latest release in the {$currentSeries} series.");
        if ($baseUrl !== null) {
            cli_out('To place .htaccess, run ' . cli_migrate_rerun(null, false, null, $baseUrl) . '.');
        }
        return;
    }

    // バックアップに mysqldump を使うときは、確認の問い合わせより前に、あるかを確かめる
    if ($driver === 'mysqldump' && function_exists('shell_exec') && trim((string) shell_exec('which mysqldump 2>/dev/null')) === '') {
        cli_usage('mysqldump was not found, so the database cannot be backed up with it. Run again with --driver=php (the built-in PHP dumper).');
    }

    $fetched = $upgrade->fetch(static function () use ($upgrade) {
        cli_out("Downloading {$upgrade->source()}");
    });
    if ($upgrade->releaseTag() === null) {
        cli_out('Using ' . $upgrade->source());
        cli_out('SHA-256: ' . $fetched['sha256']);
    } elseif ($fetched['verified']) {
        cli_out('SHA-256 verified.');
    } else {
        cli_err('Warning: the release has no sha256 digest. The download was not verified.');
    }

    // ---- 5. 展開して確かめる ----
    $upgrade->extract(static function (int $count) {
        cli_err("Warning: could not set the group of the new files to the group of manager/ ({$count} file(s)). They are readable by everyone, but check the group if the web server cannot read them.");
    });

    // migrate が止まる条件（InnoDB でない表・utf8mb4 の選択など）を、差し替えの前に確かめる
    $problem = cli_upgrade_preflight($convertUtf8mb4, $convertInnodb, 'system:upgrade');
    if ($problem !== null) {
        cli_usage($problem);
    }

    // ---- 6. 準備する ----
    $plan = $upgrade->prepare();
    $changedRoot = $plan['changed_root'];
    $changedAssets = $plan['changed_assets'];
    $carried = $plan['carried'];
    $carryWarnings = $plan['carry_warnings'];
    $dropped = $plan['dropped'];

    // サイトのファイル一式の zip（--backup-zip）に入れるものを、確認の問い合わせの前に集めて確かめる
    $backupZipFile = '';
    $backupScan = null;
    $backupExcludes = [];
    if ($backupZip) {
        $rbBaseDir = rtrim(str_replace('[(base_path)]', $base, (string) evo()->config('rb_base_dir', '')), '/');
        $mediaDirs = [];
        foreach (BrowserConfig::TYPES as $type) {
            if ($rbBaseDir !== '') {
                $mediaDirs[] = $rbBaseDir . '/' . $type;
            }
            $mediaDirs[] = $base . 'assets/' . $type;
        }
        $backupExcludes = EvoUpgradeBackupZip::excludes($base, array_merge(
            [$base . 'temp', $base . 'content', $base . 'assets/cache'],
            $mediaDirs,
            (new EvoSnapshotStore())->guardedDirs()
        ));
        $backupScan = EvoUpgradeBackupZip::scan($base, $backupExcludes);
        if ($backupScan['unreadable']) {
            cli_err('These files or folders cannot be read, so the zip of the site files cannot be made:');
            foreach (array_slice($backupScan['unreadable'], 0, 20) as $rel) {
                cli_err('  ' . $rel);
            }
            cli_usage(count($backupScan['unreadable']) . ' in total. Fix the permissions, or run without --backup-zip.');
        }
        $free = disk_free_space($upgrade->workDir());
        if ($free !== false && $free < $backupScan['bytes'] + $upgrade->unpackedBytes()) {
            throw new RuntimeException('Not enough free disk space for the zip of the site files (the site files are ' . $backupScan['bytes'] . ' bytes before compression).');
        }
        $backupZipFile = $upgrade->workDir() . '/site-files-' . preg_replace('/[^0-9A-Za-z._-]/', '', $upgrade->currentVersion()) . '.zip';
    }
} catch (EvoUpgradeStop $e) {
    foreach ($e->details() as $line) {
        cli_err($line);
    }
    cli_usage($e->getMessage());
} catch (Throwable $e) {
    cli_usage('Error: ' . $e->getMessage());
}
$upgradeStrict = false;

// ---- 7. 確認を取る ----
cli_out("Upgrade: {$upgrade->currentVersion()} -> {$upgrade->newVersion()}");
cli_out('Source: ' . ($upgrade->releaseTag() !== null ? "GitHub release {$upgrade->releaseTag()}" : $upgrade->source()));
cli_out('Will replace: ' . ($hadInstall ? 'manager/ and install/ (whole directories)' : 'manager/ (whole directory)') . ', the files in the top directory, and the package files under assets/');
cli_out('Will not touch: content/, temp/, .htaccess and the files you added to assets/');
if ($changedRoot) {
    cli_out('Top directory files to overwrite: ' . implode(', ', $changedRoot));
    if (in_array('define-path.php', $changedRoot, true)) {
        cli_out('  If define-path.php had MODX_SITE_URL or other settings of yours, put them back from backup/root/define-path.php afterwards.');
    }
}
cli_out('Files under assets/ to write: ' . count($changedAssets));
cli_out('Carried over to the new ' . ($hadInstall ? 'manager/ and install/' : 'manager/') . ': ' . ($carried ? count($carried) . ' file(s)' : '(none)'));
foreach (array_slice($carried, 0, 20) as $rel) {
    cli_out('  ' . $rel);
}
if (count($carried) > 20) {
    cli_out('  ... and ' . (count($carried) - 20) . ' more');
}
foreach ($carryWarnings as $rel) {
    cli_err("Warning: could not set the group of {$rel} to the original one.");
}
if ($dropped) {
    cli_out('Not carried over (in the current ' . ($hadInstall ? 'manager/ or install/' : 'manager/') . ', not in the new version): ' . count($dropped) . ' file(s)');
    foreach (array_slice($dropped, 0, 20) as $rel) {
        cli_out('  ' . $rel);
    }
    if (count($dropped) > 20) {
        cli_out('  ... and ' . (count($dropped) - 20) . ' more');
    }
}
if ($dropped) {
    cli_out('All of them will be listed in temp/upgrade/' . $upgrade->name() . '/backup/not-carried-over.txt');
}
cli_out("Backups will be kept in temp/upgrade/{$upgrade->name()}/backup/ (files) and in a pre-upgrade- snapshot (database).");
if ($backupZipFile !== '') {
    $existingExcludes = array_values(array_filter($backupExcludes, static function ($rel) use ($base) {
        return file_exists($base . $rel);
    }));
    cli_out('Zip of the site files will be made: temp/upgrade/' . $upgrade->name() . '/' . basename($backupZipFile)
        . ' (' . count($backupScan['files']) . ' files, ' . $backupScan['bytes'] . ' bytes before compression)');
    cli_out('  Not in the zip: ' . ($existingExcludes ? implode(', ', $existingExcludes) : '(none)'));
    cli_out('  ' . UPGRADE_BACKUP_ZIP_SECRET_NOTE);
    if ($backupScan['skipped']) {
        cli_err('Warning: not in the zip (symbolic links and special files): ' . count($backupScan['skipped']));
        foreach (array_slice($backupScan['skipped'], 0, 20) as $rel) {
            cli_err('  ' . $rel);
        }
    }
}
cli_out('Then php evo.php migrate runs with the new code.');

if (!$assumeYes) {
    if (!cli_stdin_is_interactive()) {
        cli_usage('Refusing to continue without confirmation. Use --yes when STDIN is not interactive.');
    }
    $answer = cli_prompt('Continue? [y/N] ');
    if ($answer === null || !in_array(strtolower(trim($answer)), ['y', 'yes'], true)) {
        cli_usage('Aborted.');
    }
}

// ---- 8. サイトのファイル一式の zip と DB のバックアップを取る ----
// zip は DB のスナップショットより前に作る（作れなければ、スナップショットを残さずに止まる。作業用のディレクトリごと消える）
if ($backupZipFile !== '') {
    cli_out('Making the zip of the site files (' . count($backupScan['files']) . ' files) ...');
    $zipError = EvoUpgradeBackupZip::create($base, $backupScan, $backupZipFile);
    if ($zipError !== null) {
        cli_usage('Error: failed to make the zip of the site files. ' . $zipError);
    }
    // 中は PHP のソースと、利用者が置いたファイル（.htpasswd など）。持ち主（コマンドを動かした利用者）だけが読めるようにする
    if (!@chmod($backupZipFile, 0600)) {
        cli_err('Warning: could not change the permissions of the zip to 0600. Check them: ' . $backupZipFile);
    }
    cli_out('Zip of the site files: ' . $backupZipFile . ' (' . filesize($backupZipFile) . ' bytes)');
}
$backup = new EvoBackupManager();
if ($backup->createSnapshot($backup->store()->autoFilename('pre-upgrade-'), ['writer' => cli_snapshot_writer($driver)]) === false) {
    cli_usage('Error: failed to write the database snapshot in ' . $backup->store()->dir());
}
$dbBackup = $backup->createdPath();
try {
    $backupDir = $upgrade->openBackup();
} catch (EvoUpgradeStop $e) {
    cli_usage($e->getMessage());
}
$upgradeContext = [
    'from' => $upgrade->currentVersion(),
    'to' => $upgrade->newVersion(),
    'source' => $upgrade->releaseTag() !== null ? $upgrade->releaseTag() : $upgrade->source(),
    'db_backup' => $dbBackup,
    'backup_dir' => $backupDir,
];
if ($backupZipFile !== '') {
    $upgradeContext['backup_zip'] = $backupZipFile;
}
cli_out('Database snapshot: ' . $dbBackup);
// ロガーの読み込みなどを差し替えの前に済ませる（差し替えのあとは古い manager/ のクラスを読み込まない）
evo()->logEvent(0, 1, 'system:upgrade started', 'system:upgrade', $upgradeContext);

// ---- 9. 差し替える（ここから cli_usage() と exit は呼ばない。失敗は例外で戻す） ----
$upgradeStrict = true;
if (function_exists('pcntl_signal')) {
    // 途中で止められると、終了時の処理が呼ばれず、途中の状態で残る
    foreach ([SIGINT, SIGTERM, SIGHUP] as $signal) {
        pcntl_signal($signal, SIG_IGN);
    }
}
cli_out('Replacing the files. Do not stop the command until it finishes.');
try {
    $upgrade->swap('cli_out');
} catch (Throwable $e) {
    upgrade_abort($e->getMessage());
}
$upgradeStrict = false;
restore_error_handler();
upgrade_restore_signals();

// ---- 10. 新しいコードで DB を上げる ----
$upgrade->removePackage();
cli_out("Files replaced. Running php evo.php migrate with {$upgrade->newVersion()} ...");
$code = upgrade_run_migrate($convertUtf8mb4, $convertInnodb, $baseUrl);

// ---- 11. 結果を出して終える ----
$relBackup = 'temp/upgrade/' . $upgrade->name() . '/backup/';
if ($code !== 0) {
    cli_err('The files were replaced, but the database update did not finish.');
    cli_err(
        'Fix the cause and run ' . cli_migrate_rerun($convertUtf8mb4, $convertInnodb, null, $baseUrl) . ' again'
        . ($hadInstall ? ', or open install/?action=mode after the URL of the site and finish with the updater.' : '.')
    );
    cli_err("To go back to {$upgrade->currentVersion()}, put back the files from {$relBackup} and restore the snapshot {$dbBackup} from the backup manager of the manager.");
    if ($backupZipFile !== '') {
        cli_err('The zip of the site files before the upgrade: ' . $backupZipFile);
        cli_err(UPGRADE_BACKUP_ZIP_SECRET_NOTE);
    }
    exit(1);
}
cli_out("Upgrade finished: {$upgrade->currentVersion()} -> {$upgrade->newVersion()}.");
if ($upgrade->wroteDefinePath()) {
    cli_out("define-path.php was overwritten. If it had MODX_SITE_URL or other settings of yours, put them back from {$relBackup}root/define-path.php.");
}
if ($dropped) {
    cli_out(count($dropped) . ' file(s) of the old ' . ($hadInstall ? 'manager/ and install/' : 'manager/') . " were not carried over (the list is in {$relBackup}not-carried-over.txt).");
}
cli_out("Backups: files in {$relBackup}, database snapshot {$dbBackup} (restore it from the backup manager of the manager).");
if ($backupZipFile !== '') {
    cli_out("Zip of the site files before the upgrade: {$backupZipFile}");
    cli_out(UPGRADE_BACKUP_ZIP_SECRET_NOTE);
}
cli_out("When the site works well, temp/upgrade/{$upgrade->name()}/ and the snapshot can be removed.");

/**
 * 差し替えの失敗を戻して終わる。通常の失敗（例外）と、Fatal のときの終了時の処理が呼ぶ
 */
function upgrade_abort($reason)
{
    global $upgrade, $upgradeContext, $upgradeStrict;
    $upgradeStrict = false;
    $failed = $upgrade->rollback();
    upgrade_restore_signals();
    cli_err("Error: {$reason}");
    $relBackup = 'temp/upgrade/' . $upgrade->name() . '/backup/';
    if ($failed) {
        cli_err('Rollback incomplete. These could not be put back:');
        foreach ($failed as $item) {
            cli_err('  ' . $item);
        }
        cli_err("Put them back by hand using {$relBackup}.");
    } else {
        evo()->logEvent(0, 3, 'system:upgrade failed', 'system:upgrade', $upgradeContext + ['error' => (string) $reason]);
        cli_err("Rolled back. The site files are back to {$upgrade->currentVersion()}.");
        $upgrade->cleanup();
    }
    cli_err('The database was not changed. Snapshot: ' . ($upgradeContext['db_backup'] ?? ''));
    exit(1);
}

/**
 * 差し替えの間だけ無視していたシグナルを、既定に戻す（子のプロセスへ無視の設定を引き継がせない）
 */
function upgrade_restore_signals()
{
    if (!function_exists('pcntl_signal')) {
        return;
    }
    foreach ([SIGINT, SIGTERM, SIGHUP] as $signal) {
        pcntl_signal($signal, SIG_DFL);
    }
}

/**
 * 新しいコードの php evo.php migrate を別のプロセスで動かす。出力はそのまま見せ、終了コードを返す
 */
function upgrade_run_migrate($convertUtf8mb4, bool $convertInnodb, ?string $baseUrl)
{
    $code = 1;
    passthru(upgrade_migrate_command(PHP_BINARY, MODX_BASE_PATH . 'evo.php', $convertUtf8mb4, $convertInnodb, $baseUrl), $code);
    return (int) $code;
}

/**
 * 終了時の処理。サイトのファイルを変える前に終わったときは、作業用のディレクトリを消す
 */
function upgrade_on_shutdown()
{
    global $upgrade;
    if ($upgrade->state() === 'prepare') {
        $upgrade->cleanup();
    } elseif ($upgrade->state() === 'swapping') {
        // Fatal などで差し替えの最中に終わった
        upgrade_abort('The process ended during the replacement.');
    }
}
