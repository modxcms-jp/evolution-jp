<?php
/**
 * Command: system:upgrade
 * Description: 新しいリリースを取得して検証し、バックアップを取ってファイルを差し替え、新しいコードの migrate まで行う
 */

require_once MODX_CORE_PATH . 'migrator.class.inc.php';
require_once MODX_CORE_PATH . 'setup.class.inc.php';
require_once MODX_CORE_PATH . 'version_requirement.class.inc.php';
require_once MODX_CORE_PATH . 'guarded_file.class.inc.php';
require_once MODX_CORE_PATH . 'snapshot_store.class.inc.php';
require_once MODX_CORE_PATH . 'backup_manager.class.inc.php';

$usage = <<<'TXT'
Usage: php evo.php system:upgrade [--tag=<tag> | --zip=<path>] [--yes] [--driver=mysqldump|php] [--convert-utf8mb4 | --skip-utf8mb4]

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

Replaced: manager/ and install/ (whole directories), the files in the top directory of the package,
and the files of the package under assets/ (files you added to assets/ stay).
Not touched: content/, temp/ and .htaccess. Site files such as manager/includes/config.inc.php,
manager/.htaccess and the theme config.php are carried over to the new manager/.
install/ is removed again after the update if the site had none before.
Never replaced to an older or the same version.

To undo: put back the files from temp/upgrade/<name>/backup/ and restore the pre-upgrade- snapshot
from the backup manager of the manager.
TXT;

// ---- 1. 引数 ----
$tag = null;
$zipPath = null;
$assumeYes = false;
$driver = 'mysqldump';
$convertUtf8mb4 = null;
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
    cli_usage($usage);
}
if ($tag !== null && $zipPath !== null) {
    cli_usage("--tag and --zip cannot be used together.\n\n" . $usage);
}
if ($driver !== 'mysqldump' && $driver !== 'php') {
    cli_usage($usage);
}

// ---- 2. 終了時の処理 ----
// prepare: サイトのファイルを変える前。終わったら作業用のディレクトリを消す
// swapping: 差し替えの最中。終わったらジャーナルで戻す。swapped: 差し替えが済んだ。何もしない。rolledback: 戻した
$upgradeState = 'prepare';
$upgradeWorkDir = '';
$upgradeName = '';
$upgradeJournal = [];
$upgradeContext = [];
$upgradeStrict = false;
register_shutdown_function('upgrade_on_shutdown');

// ---- 3. 事前の確かめ（サイトの状態） ----
$base = MODX_BASE_PATH;
if (!is_file($base . 'manager/includes/config.inc.php')) {
    cli_usage('This site is not installed yet (manager/includes/config.inc.php is missing).');
}
if ((new EvoMigrator())->updatePending()) {
    cli_usage('This site has an unfinished update. Finish it with php evo.php migrate (or the updater, install/) first.');
}
if (!function_exists('passthru') || PHP_BINARY === '') {
    cli_usage('passthru() or PHP_BINARY is not available. php evo.php migrate has to run in another process after the files are replaced.');
}
if ($driver === 'mysqldump' && function_exists('shell_exec') && trim((string) shell_exec('which mysqldump 2>/dev/null')) === '') {
    cli_usage('mysqldump was not found, so the database cannot be backed up with it. Run again with --driver=php (the built-in PHP dumper).');
}
if (!class_exists('ZipArchive')) {
    cli_usage('The zip extension (ZipArchive) is not available.');
}
if ($zipPath === null && (!ini_get('allow_url_fopen') || !in_array('https', stream_get_wrappers(), true))) {
    cli_usage('allow_url_fopen and the https stream (openssl) are needed to fetch a release from GitHub. Use --zip=<path> instead.');
}
if (function_exists('posix_geteuid') && function_exists('posix_getpwuid')) {
    $ownerId = @fileowner($base . 'manager');
    if ($ownerId !== false && posix_geteuid() !== $ownerId) {
        $owner = posix_getpwuid($ownerId);
        $ownerName = $owner ? $owner['name'] : (string) $ownerId;
        cli_usage(
            "manager/ is owned by {$ownerName}, not by the user running this command. "
            . "Run it as that user, e.g. sudo -u {$ownerName} php evo.php system:upgrade"
        );
    }
}
$writeTargets = [$base, $base . 'manager', $base . 'assets'];
if (is_dir($base . 'install')) {
    $writeTargets[] = $base . 'install';
}
foreach ($writeTargets as $dir) {
    if (!is_dir($dir) || !is_writable($dir)) {
        cli_usage('Not writable: ' . $dir);
    }
}

$upgradeRoot = $base . 'temp/upgrade';
if (!is_dir($upgradeRoot) && !@mkdir($upgradeRoot, 0755, true) && !is_dir($upgradeRoot)) {
    cli_usage("Cannot create {$upgradeRoot}");
}
if (!EvoSnapshotStore::protect($upgradeRoot)) {
    cli_usage("Cannot protect {$upgradeRoot} (.htaccess and index.html)");
}
$upgradeDev = @stat($upgradeRoot);
$managerDev = @stat($base . 'manager');
if (!$upgradeDev || !$managerDev || $upgradeDev['dev'] !== $managerDev['dev']) {
    cli_usage('temp/upgrade/ is on another file system than manager/. The directories are swapped with rename(), which needs the same file system.');
}
$lockHandle = fopen($upgradeRoot . '/.lock', 'c');
if ($lockHandle === false || !flock($lockHandle, LOCK_EX | LOCK_NB)) {
    cli_usage('Another php evo.php system:upgrade is running.');
}

// ---- 4. 今の版 ----
$currentVersion = EvoMigrator::codeVersion();
$currentSeries = upgrade_series($currentVersion);
$apiBase = 'https://api.github.com/repos/modxcms-jp/evolution-jp/';

// 取得と確認の間だけ、警告を例外に変えて、失敗の理由を表示する
set_error_handler(static function ($severity, $message, $file, $line) {
    global $upgradeStrict;
    if (!$upgradeStrict || !(error_reporting() & $severity)) {
        return false;
    }
    throw new ErrorException($message, 0, $severity, $file, $line);
});

$upgradeStrict = true;
try {
    // ---- 5. 配布 zip を手に入れる ----
    $releaseTag = null;
    $release = null;
    $source = '';
    $sizeNeeded = 0;
    if ($zipPath !== null) {
        $zipReal = realpath($zipPath);
        if ($zipReal === false || !is_file($zipReal)) {
            cli_usage("Zip not found: {$zipPath}");
        }
        $source = $zipReal;
        $sizeNeeded = (int) filesize($zipReal);
    } else {
        if ($tag !== null) {
            if (version_compare(EvoVersionRequirement::withoutJ($tag), EvoVersionRequirement::withoutJ($currentVersion)) <= 0) {
                cli_usage("{$tag} is not newer than the installed version {$currentVersion}.");
            }
            $release = json_decode(upgrade_http_get($apiBase . 'releases/tags/' . rawurlencode($tag)), true);
        } else {
            $releases = json_decode(upgrade_http_get($apiBase . 'releases?per_page=100'), true);
            if (!is_array($releases)) {
                throw new RuntimeException('Unexpected response from GitHub (releases).');
            }
            $release = upgrade_pick_release($releases, $currentVersion);
            if ($release === null) {
                cli_out("Already up to date: {$currentVersion} is the latest release in the {$currentSeries} series.");
                return;
            }
        }
        if (!is_array($release) || empty($release['tag_name'])) {
            throw new RuntimeException('Unexpected response from GitHub (release).');
        }
        $releaseTag = (string) $release['tag_name'];
        $asset = null;
        foreach (isset($release['assets']) && is_array($release['assets']) ? $release['assets'] : [] as $candidate) {
            if (isset($candidate['name']) && $candidate['name'] === "evo-{$releaseTag}.zip") {
                $asset = $candidate;
                break;
            }
        }
        if ($asset === null || strpos((string) ($asset['browser_download_url'] ?? ''), 'https://') !== 0) {
            throw new RuntimeException("The release {$releaseTag} has no evo-{$releaseTag}.zip.");
        }
        $source = (string) $asset['browser_download_url'];
        $sizeNeeded = (int) ($asset['size'] ?? 0);
    }

    $upgradeName = date('Ymd-His') . '-' . EvoGuardedFile::token();
    $upgradeWorkDir = $upgradeRoot . '/' . $upgradeName;
    if (!mkdir($upgradeWorkDir, 0755)) {
        throw new RuntimeException("Cannot create {$upgradeWorkDir}");
    }
    $free = disk_free_space($upgradeWorkDir);
    if ($free !== false && $sizeNeeded > 0 && $free < $sizeNeeded * 4) {
        throw new RuntimeException('Not enough free disk space (the zip, its contents and the backup need about ' . ($sizeNeeded * 4) . ' bytes).');
    }

    $zipFile = $upgradeWorkDir . '/package.zip';
    if ($zipPath !== null) {
        if (!copy($source, $zipFile)) {
            throw new RuntimeException("Cannot copy {$source}");
        }
        cli_out('Using ' . $source);
        cli_out('SHA-256: ' . hash_file('sha256', $zipFile));
    } else {
        cli_out("Downloading {$source}");
        upgrade_http_get($source, $zipFile);
        $digest = isset($asset['digest']) ? (string) $asset['digest'] : '';
        if (strpos($digest, 'sha256:') === 0) {
            if (!hash_equals(strtolower(substr($digest, strlen('sha256:'))), hash_file('sha256', $zipFile))) {
                cli_usage('SHA-256 of the downloaded zip does not match the digest of the release.');
            }
            cli_out('SHA-256 verified.');
        } else {
            cli_err('Warning: the release has no sha256 digest. The download was not verified.');
        }
    }

    // ---- 6. 展開して確かめる ----
    $zip = new ZipArchive();
    $opened = $zip->open($zipFile, ZipArchive::CHECKCONS);
    if ($opened !== true) {
        throw new RuntimeException("Cannot open the zip (ZipArchive error {$opened}).");
    }
    $entryNames = [];
    for ($i = 0; $i < $zip->numFiles; $i++) {
        $entryNames[] = (string) $zip->getNameIndex($i);
    }
    $unsafe = upgrade_check_zip_entries($entryNames);
    if ($unsafe !== null) {
        $zip->close();
        cli_usage("Unsafe entry in zip: {$unsafe}");
    }
    $required = array_merge(
        ['manager/includes/version.inc.php', 'index.php', 'evo.php', 'install/index.php'],
        EvoSetup::INSTALLER_FILES
    );
    $layoutProblem = upgrade_check_zip_layout($entryNames, $required);
    if ($layoutProblem !== null) {
        $zip->close();
        cli_usage($layoutProblem);
    }
    $packageDir = $upgradeWorkDir . '/package';
    if (!mkdir($packageDir, 0755) || !$zip->extractTo($packageDir)) {
        $zip->close();
        throw new RuntimeException('Cannot extract the zip.');
    }
    $zip->close();
    foreach ($required as $file) {
        if (!is_file($packageDir . '/' . $file)) {
            throw new RuntimeException("The package does not contain {$file}");
        }
    }

    $newVersion = upgrade_read_version($packageDir . '/manager/includes/version.inc.php');
    if ($newVersion === '') {
        throw new RuntimeException('Cannot read the version of the package (manager/includes/version.inc.php).');
    }
    if (version_compare(EvoVersionRequirement::withoutJ($newVersion), EvoVersionRequirement::withoutJ($currentVersion)) <= 0) {
        cli_usage("The package is {$newVersion}, which is not newer than the installed version {$currentVersion}.");
    }
    if ($tag === null && $zipPath === null && upgrade_series($newVersion) !== $currentSeries) {
        cli_usage("The package is {$newVersion}, which is not in the {$currentSeries} series.");
    }
    if ($releaseTag !== null && EvoVersionRequirement::withoutJ($releaseTag) !== EvoVersionRequirement::withoutJ($newVersion)) {
        cli_usage("The version in the package ({$newVersion}) does not match the release {$releaseTag}.");
    }
    $phpMin = upgrade_read_version($packageDir . '/manager/includes/version.inc.php', 'modx_php_min');
    if ($phpMin === '') {
        throw new RuntimeException('The package does not declare the minimum PHP version (modx_php_min).');
    }
    if (version_compare(PHP_VERSION, $phpMin) < 0) {
        cli_usage("{$newVersion} needs PHP {$phpMin} or higher, but this server runs PHP " . PHP_VERSION . '.');
    }

    // migrate が止まる条件（InnoDB でない表・utf8mb4 の選択など）を、差し替えの前に確かめる。
    // utf8mb4 の確かめは install/convert2utf8mb4.php を読む。install/ の無いサイトでは、展開した配布物のものを先に読み込む
    // （EvoSetup は、クラスが読み込み済みなら install/ を読みに行かない）
    if (!is_file($base . 'install/convert2utf8mb4.php')) {
        include_once $packageDir . '/install/convert2utf8mb4.php';
    }
    $problem = cli_upgrade_preflight($convertUtf8mb4);
    if ($problem !== null) {
        cli_usage($problem);
    }

    // ---- 7. 準備する ----
    $carried = upgrade_site_files($base);
    foreach ($carried as $rel) {
        $to = $packageDir . '/' . $rel;
        if (!is_dir(dirname($to)) && !mkdir(dirname($to), 0755, true)) {
            throw new RuntimeException("Cannot create the directory of {$rel}");
        }
        if (!copy($base . $rel, $to)) {
            throw new RuntimeException("Cannot copy {$rel}");
        }
        chmod($to, fileperms($base . $rel) & 0777);
    }
    $siteFiles = array_merge(
        array_map(static function ($f) {
            return 'manager/' . $f;
        }, upgrade_list_files($base . 'manager')),
        array_map(static function ($f) {
            return 'install/' . $f;
        }, upgrade_list_files($base . 'install'))
    );
    $packageFiles = array_merge(
        array_map(static function ($f) {
            return 'manager/' . $f;
        }, upgrade_list_files($packageDir . '/manager')),
        array_map(static function ($f) {
            return 'install/' . $f;
        }, upgrade_list_files($packageDir . '/install'))
    );
    $dropped = array_values(array_diff($siteFiles, $packageFiles));

    $changedRoot = [];
    foreach (scandir($packageDir) ?: [] as $name) {
        if ($name === '.htaccess' || !is_file($packageDir . '/' . $name)) {
            continue;
        }
        if (!is_file($base . $name) || hash_file('sha256', $base . $name) !== hash_file('sha256', $packageDir . '/' . $name)) {
            $changedRoot[] = $name;
        }
    }
    $changedAssets = 0;
    foreach (upgrade_list_files($packageDir . '/assets') as $rel) {
        if (!is_file($base . 'assets/' . $rel) || hash_file('sha256', $base . 'assets/' . $rel) !== hash_file('sha256', $packageDir . '/assets/' . $rel)) {
            $changedAssets++;
        }
    }
} catch (Throwable $e) {
    cli_usage('Error: ' . $e->getMessage());
}
$upgradeStrict = false;

// ---- 8. 確認を取る ----
cli_out("Upgrade: {$currentVersion} -> {$newVersion}");
cli_out('Source: ' . ($releaseTag !== null ? "GitHub release {$releaseTag}" : $source));
cli_out('Will replace: manager/ and install/ (whole directories), the files in the top directory, and the package files under assets/');
cli_out('Will not touch: content/, temp/, .htaccess and the files you added to assets/');
if ($changedRoot) {
    cli_out('Top directory files to overwrite: ' . implode(', ', $changedRoot));
    if (in_array('define-path.php', $changedRoot, true)) {
        cli_out('  If define-path.php had MODX_SITE_URL or other settings of yours, put them back from backup/root/define-path.php afterwards.');
    }
}
cli_out('Files under assets/ to write: ' . $changedAssets);
cli_out('Carried over to the new manager/ and install/: ' . ($carried ? implode(', ', $carried) : '(none)'));
if ($dropped) {
    cli_out('Not carried over (in the current manager/ or install/, not in the new version): ' . count($dropped) . ' file(s)');
    foreach (array_slice($dropped, 0, 20) as $rel) {
        cli_out('  ' . $rel);
    }
    if (count($dropped) > 20) {
        cli_out('  ... and ' . (count($dropped) - 20) . ' more');
    }
}
cli_out("Backups will be kept in temp/upgrade/{$upgradeName}/backup/ (files) and in a pre-upgrade- snapshot (database).");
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

// ---- 9. DB のバックアップを取る ----
$backup = new EvoBackupManager();
if ($backup->createSnapshot($backup->store()->autoFilename('pre-upgrade-'), ['writer' => cli_snapshot_writer($driver)]) === false) {
    cli_usage('Error: failed to write the database snapshot in ' . $backup->store()->dir());
}
$dbBackup = $backup->createdPath();
$backupDir = $upgradeWorkDir . '/backup';
$sourceLabel = $releaseTag !== null ? $releaseTag : $source;
$upgradeContext = [
    'from' => $currentVersion,
    'to' => $newVersion,
    'source' => $sourceLabel,
    'db_backup' => $dbBackup,
    'backup_dir' => $backupDir,
];
cli_out('Database snapshot: ' . $dbBackup);
// ロガーの読み込みなどを差し替えの前に済ませる（差し替えのあとは古い manager/ のクラスを読み込まない）
evo()->logEvent(0, 1, 'system:upgrade started', 'system:upgrade', $upgradeContext);

// ---- 10. 差し替える（ここから cli_usage() と exit は呼ばない。失敗は例外で戻す） ----
$upgradeState = 'swapping';
$upgradeStrict = true;
if (function_exists('pcntl_signal')) {
    // 途中で止められると、終了時の処理が呼ばれず、途中の状態で残る
    foreach ([SIGINT, SIGTERM, SIGHUP] as $signal) {
        pcntl_signal($signal, SIG_IGN);
    }
}
cli_out('Replacing the files. Do not stop the command until it finishes.');
try {
    if (!mkdir($backupDir, 0755)) {
        throw new RuntimeException("Cannot create {$backupDir}");
    }
    $hadInstall = is_dir($base . 'install');

    upgrade_move_dir($base . 'manager', $backupDir . '/manager', $upgradeJournal);
    upgrade_move_dir($packageDir . '/manager', $base . 'manager', $upgradeJournal);
    cli_out('Replaced manager/');
    if ($hadInstall) {
        upgrade_move_dir($base . 'install', $backupDir . '/install', $upgradeJournal);
    }
    upgrade_move_dir($packageDir . '/install', $base . 'install', $upgradeJournal);
    cli_out('Replaced install/');

    $rootWritten = 0;
    foreach (scandir($packageDir) ?: [] as $name) {
        if ($name === '.htaccess' || !is_file($packageDir . '/' . $name)) {
            continue;
        }
        if (upgrade_put_file($packageDir . '/' . $name, $base . $name, $backupDir, 'root/' . $name, $upgradeJournal)) {
            $rootWritten++;
        }
    }
    cli_out("Wrote {$rootWritten} file(s) in the top directory");
    $assetsWritten = upgrade_overlay_dir($packageDir . '/assets', $base . 'assets', $backupDir, 'assets', $upgradeJournal);
    cli_out("Wrote {$assetsWritten} file(s) under assets/");
} catch (Throwable $e) {
    upgrade_abort($e->getMessage());
}
$upgradeState = 'swapped';
$upgradeStrict = false;
restore_error_handler();
upgrade_restore_signals();

// ---- 12. 新しいコードで DB を上げる ----
@unlink($upgradeWorkDir . '/package.zip');
upgrade_rmdir($upgradeWorkDir . '/package');
cli_out("Files replaced. Running php evo.php migrate with {$newVersion} ...");
$code = upgrade_run_migrate($convertUtf8mb4);

// ---- 13. 結果を出して終える ----
$relBackup = 'temp/upgrade/' . $upgradeName . '/backup/';
if ($code !== 0) {
    cli_err('The files were replaced, but the database update did not finish.');
    cli_err('Fix the cause and run php evo.php migrate again, or open install/?action=mode after the URL of the site and finish with the updater.');
    cli_err("To go back to {$currentVersion}, put back the files from {$relBackup} and restore the snapshot {$dbBackup} from the backup manager of the manager.");
    exit(1);
}
if (!$hadInstall && !upgrade_rmdir($base . 'install')) {
    cli_err('Warning: could not remove install/. Remove it by hand.');
}
cli_out("Upgrade finished: {$currentVersion} -> {$newVersion}.");
cli_out("Backups: files in {$relBackup}, database snapshot {$dbBackup} (restore it from the backup manager of the manager).");
cli_out("When the site works well, temp/upgrade/{$upgradeName}/ and the snapshot can be removed.");

/**
 * 差し替えの失敗を戻して終わる。通常の失敗（例外）と、Fatal のときの終了時の処理が呼ぶ
 */
function upgrade_abort($reason)
{
    global $upgradeState, $upgradeJournal, $upgradeContext, $upgradeStrict, $upgradeName, $currentVersion;
    $upgradeState = 'rolledback';
    $upgradeStrict = false;
    $failed = upgrade_rollback($upgradeJournal);
    upgrade_restore_signals();
    cli_err("Error: {$reason}");
    $relBackup = 'temp/upgrade/' . $upgradeName . '/backup/';
    if ($failed) {
        cli_err('Rollback incomplete. These could not be put back:');
        foreach ($failed as $item) {
            cli_err('  ' . $item);
        }
        cli_err("Put them back by hand using {$relBackup}.");
    } else {
        evo()->logEvent(0, 3, 'system:upgrade failed', 'system:upgrade', $upgradeContext + ['error' => (string) $reason]);
        cli_err("Rolled back. The site files are back to {$currentVersion}.");
        global $upgradeWorkDir;
        upgrade_rmdir($upgradeWorkDir);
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
function upgrade_run_migrate($convertUtf8mb4)
{
    $code = 1;
    passthru(upgrade_migrate_command(PHP_BINARY, MODX_BASE_PATH . 'evo.php', $convertUtf8mb4), $code);
    return (int) $code;
}

/**
 * 終了時の処理。サイトのファイルを変える前に終わったときは、作業用のディレクトリを消す
 */
function upgrade_on_shutdown()
{
    global $upgradeState, $upgradeWorkDir;
    if ($upgradeState === 'prepare' && $upgradeWorkDir !== '') {
        upgrade_rmdir($upgradeWorkDir);
    } elseif ($upgradeState === 'swapping') {
        // Fatal などで差し替えの最中に終わった
        upgrade_abort('The process ended during the replacement.');
    }
}
