<?php

require_once __DIR__ . '/migrator.class.inc.php';
require_once __DIR__ . '/version_requirement.class.inc.php';
require_once __DIR__ . '/release_source.class.inc.php';
require_once __DIR__ . '/guarded_file.class.inc.php';
require_once __DIR__ . '/snapshot_store.class.inc.php';
require_once __DIR__ . '/upgrade_files.class.inc.php';

/**
 * アップデートを進められない理由を持つ例外。文は CLI が「Error: 」を付けて出す英語の文。
 * 画面は reason()（次にすることで分けた理由の種類）と values()（差し込む値）から、言語ファイルの文を作る。
 * 理由を持たない失敗は、画面がどの段で起きたかで種類を決める
 */
class EvoUpgradeFailure extends RuntimeException
{
    private $reason;
    private $values;

    public function __construct(string $message, string $reason, array $values = [])
    {
        parent::__construct($message);
        $this->reason = $reason;
        $this->values = $values;
    }

    public function reason(): string
    {
        return $this->reason;
    }

    public function values(): array
    {
        return $this->values;
    }
}

/**
 * 利用者に理由と直し方を示して、アップデートを止める。文はそのまま出し、details() の行を文の前に並べる
 */
final class EvoUpgradeStop extends EvoUpgradeFailure
{
    private $details;

    public function __construct(string $message, string $reason = '', array $values = [], array $details = [])
    {
        parent::__construct($message, $reason, $values);
        $this->details = $details;
    }

    public function details(): array
    {
        return $this->details;
    }
}

/**
 * system:upgrade の手順。1 回のアップデートの状態（作業用のディレクトリ・ジャーナル・新旧のバージョン）を持つ。
 * checkSite() → lock() → chooseRelease() か useZip() → fetch() → extract() → prepare() → openBackup() → swap() の順に呼ぶ。
 * 差し替えずに調べるだけなら、prepare() の代わりに inspect() を呼ぶ（管理画面の「アップデートを確認」）。
 * 画面から差し替えるときは、fetch() のあとに checkWebServer() も呼ぶ。
 * 失敗は例外で返し、出力・入力・終了はしない。差し替えの途中で終わったときに戻すのは、呼ぶ側が state() を見て行う。
 * extract()・prepare()・swap() は chmod()・scandir() の戻り値を見ないので、呼ぶ側が警告を例外に変えてから呼ぶ
 */
final class EvoSystemUpgrade
{
    // package.zip の中に必ずあるもの
    private const REQUIRED_FILES = ['manager/includes/version.inc.php', 'index.php', 'evo.php', 'install/index.php'];

    private $base;
    private $root;
    private $hadInstall;
    private $currentVersion = '';
    private $lockHandle;

    // prepare: サイトのファイルを変える前。swapping: 差し替えの最中。swapped: 差し替えが済んだ。rolledback: 戻した
    private $state = 'prepare';
    private $journal = [];

    private $tag;
    private $zipPath;
    private $releaseTag;
    private $source = '';
    private $sizeNeeded = 0;
    private $digest = '';

    private $name = '';
    private $workDir = '';
    private $newVersion = '';
    private $unpacked = 0;
    private $dirMode = 0755;
    private $dropped = [];
    private $wroteDefinePath = false;

    public function __construct(string $base)
    {
        $this->base = $base;
        $this->root = $base . 'temp/upgrade';
        $this->hadInstall = is_dir($base . 'install');
    }

    public function checkZipExtension(): void
    {
        if (!class_exists('ZipArchive')) {
            throw new EvoUpgradeStop('The zip extension (ZipArchive) is not available.', 'unsupported', ['need' => 'zip_extension']);
        }
    }

    /** リンク・書き込みを確かめ、temp/upgrade/ を用意する */
    public function checkSite(): void
    {
        foreach (['manager', 'install'] as $linkName) {
            if (is_link($this->base . $linkName)) {
                throw new EvoUpgradeStop("{$linkName}/ is a symbolic link. The directories are swapped with rename(), which would replace the link and break the backup. Make it a real directory first.", 'link', ['files' => ["{$linkName}/"]]);
            }
        }
        $writeTargets = [$this->base, $this->base . 'manager', $this->base . 'assets'];
        if ($this->hadInstall) {
            $writeTargets[] = $this->base . 'install';
        }
        foreach ($writeTargets as $dir) {
            if (!is_dir($dir) || !is_writable($dir)) {
                // 値はサイトからの相対パス。直下は空文字
                $rel = (string) substr($dir, strlen($this->base));
                throw new EvoUpgradeStop('Not writable: ' . $dir, 'permission', ['files' => [$rel === '' ? '' : "{$rel}/"]]);
            }
        }

        if (!is_dir($this->root)) {
            if (@mkdir($this->root, 0755, true)) {
                $this->share($this->root);
            } elseif (!is_dir($this->root)) {
                throw new EvoUpgradeStop("Cannot create {$this->root}", 'permission', ['files' => ['temp/upgrade/']]);
            }
        }
        $newGuards = array_filter([$this->root . '/index.html', $this->root . '/.htaccess'], static function (string $file): bool {
            return !is_file($file);
        });
        $cause = '';
        try {
            $protected = EvoSnapshotStore::protect($this->root);
        } catch (ErrorException $e) {
            $protected = false;
            $cause = ': ' . $e->getMessage();
        }
        if (!$protected) {
            throw new EvoUpgradeStop("Cannot protect {$this->root} (.htaccess and index.html){$cause}", 'permission', ['files' => ['temp/upgrade/']]);
        }
        foreach ($newGuards as $file) {
            $this->share($file);
        }
        $upgradeDev = @stat($this->root);
        $managerDev = @stat($this->base . 'manager');
        if (!$upgradeDev || !$managerDev || $upgradeDev['dev'] !== $managerDev['dev']) {
            throw new EvoUpgradeStop('temp/upgrade/ is on another file system than manager/. The directories are swapped with rename(), which needs the same file system.', 'unsupported', ['need' => 'same_filesystem']);
        }
    }

    /** ほかの実行を止め、前の実行の残りを片付ける。ロックはこのオブジェクトがある間だけ持つ */
    public function lock(): void
    {
        $lockFile = $this->root . '/.lock';
        $isNew = !is_file($lockFile);
        // 開けない理由は例外の文で示すので、警告は出さない
        $this->lockHandle = @fopen($lockFile, 'c');
        if ($this->lockHandle === false) {
            throw new EvoUpgradeStop("Cannot open {$lockFile}. Check the owner and the permissions of temp/upgrade/.", 'permission', ['files' => ['temp/upgrade/.lock']]);
        }
        if ($isNew) {
            $this->share($lockFile);
        }
        if (!flock($this->lockHandle, LOCK_EX | LOCK_NB)) {
            throw new EvoUpgradeStop('Another php evo.php system:upgrade is running.', 'busy');
        }

        // 前の実行が、確認の問い合わせの途中などで残した作業用のディレクトリを消す（backup/ のあるものには触れない）
        foreach (EvoUpgradeFiles::workdirs($this->root, false) as $stale) {
            EvoUpgradeFiles::removeTree($stale);
        }
        $this->currentVersion = EvoMigrator::codeVersion();
    }

    /**
     * 取るリリースを選ぶ。$tag が null なら、同じ系列の最新。今より新しいものが無ければ false
     */
    public function chooseRelease(?string $tag): bool
    {
        $this->tag = $tag;
        if ($tag !== null) {
            if (version_compare(EvoVersionRequirement::withoutJ($tag), EvoVersionRequirement::withoutJ($this->currentVersion)) <= 0) {
                throw new EvoUpgradeStop("{$tag} is not newer than the installed version {$this->currentVersion}.");
            }
            $release = json_decode(EvoReleaseSource::get(EvoReleaseSource::API_URL . 'releases/tags/' . rawurlencode($tag)), true);
        } else {
            $release = EvoReleaseSource::pick(EvoReleaseSource::releases(), $this->currentVersion);
            if ($release === null) {
                return false;
            }
        }
        if (!is_array($release) || empty($release['tag_name'])) {
            throw new RuntimeException('Unexpected response from GitHub (release).');
        }
        $this->releaseTag = (string) $release['tag_name'];
        $asset = null;
        foreach (isset($release['assets']) && is_array($release['assets']) ? $release['assets'] : [] as $candidate) {
            if (isset($candidate['name']) && $candidate['name'] === "evo-{$this->releaseTag}.zip") {
                $asset = $candidate;
                break;
            }
        }
        if ($asset === null || strpos((string) ($asset['browser_download_url'] ?? ''), 'https://') !== 0) {
            throw new RuntimeException("The release {$this->releaseTag} has no evo-{$this->releaseTag}.zip.");
        }
        $this->source = (string) $asset['browser_download_url'];
        $this->sizeNeeded = (int) ($asset['size'] ?? 0);
        $this->digest = isset($asset['digest']) ? (string) $asset['digest'] : '';
        return true;
    }

    /** サーバーに置いた配布 zip を使う */
    public function useZip(string $path): void
    {
        $zipReal = realpath($path);
        if ($zipReal === false || !is_file($zipReal)) {
            throw new EvoUpgradeStop("Zip not found: {$path}");
        }
        $this->zipPath = $path;
        $this->source = $zipReal;
        $this->sizeNeeded = (int) filesize($zipReal);
    }

    /**
     * 作業用のディレクトリを作り、配布 zip を package.zip として置く。$beforeDownload は、通信を始める直前に呼ぶ。
     * 返す値は、手元の zip なら ['sha256' => ハッシュ]、リリースなら ['verified' => digest と照らせたか]
     */
    public function fetch(callable $beforeDownload): array
    {
        $this->name = date('Ymd-His') . '-' . EvoGuardedFile::token();
        $this->workDir = $this->root . '/' . $this->name;
        // 画面が取得の失敗と分けられるように、警告は出さず、その文を理由つきの例外にする
        if (!@mkdir($this->workDir, 0755)) {
            throw new EvoUpgradeFailure(error_get_last()['message'] ?? "Cannot create {$this->workDir}", 'permission', ['files' => ['temp/upgrade/']]);
        }
        $this->share($this->workDir);
        $free = disk_free_space($this->workDir);
        if ($free !== false && $this->sizeNeeded > 0 && $free < $this->sizeNeeded * 4) {
            throw new EvoUpgradeFailure('Not enough free disk space (the zip, its contents and the backup need about ' . ($this->sizeNeeded * 4) . ' bytes).', 'disk_space', ['bytes' => $this->sizeNeeded * 4]);
        }

        $zipFile = $this->workDir . '/package.zip';
        if ($this->zipPath !== null) {
            if (!copy($this->source, $zipFile)) {
                throw new RuntimeException("Cannot copy {$this->source}");
            }
            return ['sha256' => hash_file('sha256', $zipFile)];
        }
        $beforeDownload();
        EvoReleaseSource::get($this->source, $zipFile);
        return ['verified' => self::verifyDigest($zipFile, $this->digest)];
    }

    /**
     * 画面から差し替えられるサーバーかを確かめる。$script は、動いている PHP の入口（SCRIPT_FILENAME）
     */
    public function checkWebServer(string $script): void
    {
        // OPcache を空にできないと、差し替えたあとも古いコードが動くことがある。
        // opcache.file_cache のキャッシュは opcache_reset() で消えず、ファイルの時刻も見ない設定なら使われ続ける
        $allowed = (string) ini_get('opcache.restrict_api');
        $staleFileCache = (string) ini_get('opcache.file_cache') !== ''
            && !filter_var(ini_get('opcache.validate_timestamps'), FILTER_VALIDATE_BOOLEAN);
        if (
            filter_var(ini_get('opcache.enable'), FILTER_VALIDATE_BOOLEAN)
            && (!function_exists('opcache_reset') || strncmp($script, $allowed, strlen($allowed)) !== 0 || $staleFileCache)
        ) {
            throw new EvoUpgradeStop('OPcache is enabled, but opcache_reset() cannot clear it.', 'unsupported', ['need' => 'opcache_reset']);
        }
        // 作業用のディレクトリの持ち主は、今の PHP のユーザー。manager/ と違うと、差し替えたものを FTP で直せなくなる
        if (fileowner($this->workDir) !== fileowner($this->base . 'manager')) {
            throw new EvoUpgradeStop('PHP does not run as the owner of manager/.', 'unsupported', ['need' => 'owner']);
        }
    }

    /**
     * 取得した zip を、リリースの digest と照らす。一致すれば true、SHA-256 の digest が無ければ false。
     * 一致しなければ EvoUpgradeStop
     */
    public static function verifyDigest(string $file, string $digest): bool
    {
        if (strpos($digest, 'sha256:') !== 0) {
            return false;
        }
        if (!hash_equals(strtolower(substr($digest, strlen('sha256:'))), hash_file('sha256', $file))) {
            throw new EvoUpgradeStop('SHA-256 of the downloaded zip does not match the digest of the release.');
        }
        return true;
    }

    /**
     * 展開して、項目・空き容量・バージョン・PHP の下限を確かめる。
     * $onGroupFailed は、新しいファイルのグループを合わせられなかったときに、その数を渡して呼ぶ
     */
    public function extract(callable $onGroupFailed): void
    {
        $zipFile = $this->workDir . '/package.zip';
        $zip = new ZipArchive();
        $opened = $zip->open($zipFile, ZipArchive::CHECKCONS);
        if ($opened !== true) {
            throw new RuntimeException("Cannot open the zip (ZipArchive error {$opened}).");
        }
        $entryNames = [];
        for ($i = 0; $i < $zip->numFiles; $i++) {
            $entryNames[] = (string) $zip->getNameIndex($i);
        }
        $unsafe = EvoUpgradeFiles::checkZipEntries($entryNames);
        if ($unsafe !== null) {
            $zip->close();
            throw new EvoUpgradeStop("Unsafe entry in zip: {$unsafe}");
        }
        $layoutProblem = EvoUpgradeFiles::checkZipLayout($entryNames, self::REQUIRED_FILES);
        if ($layoutProblem !== null) {
            $zip->close();
            throw new EvoUpgradeStop($layoutProblem);
        }
        $sizes = [];
        $unpacked = 0;
        for ($i = 0; $i < $zip->numFiles; $i++) {
            $stat = $zip->statIndex($i);
            $sizes[$entryNames[$i]] = (int) $stat['size'];
            $unpacked += (int) $stat['size'];
        }
        // zip・展開したもの・バックアップ（差し替えるものの分）で、展開したものの 2 倍と zip の大きさが要る
        $free = disk_free_space($this->workDir);
        if ($free !== false && $free < $unpacked * 2 + filesize($zipFile)) {
            $zip->close();
            throw new EvoUpgradeFailure("Not enough free disk space (about {$unpacked} bytes in the zip; the contents and the backup need twice that).", 'disk_space', ['bytes' => $unpacked * 2]);
        }
        $this->unpacked = $unpacked;
        $packageDir = $this->packageDir();
        if (!mkdir($packageDir, 0755) || !$zip->extractTo($packageDir)) {
            $zip->close();
            throw new RuntimeException('Cannot extract the zip.');
        }
        $zip->close();
        foreach ($sizes as $name => $size) {
            clearstatcache(true, $packageDir . '/' . $name);
            if (substr($name, -1) !== '/' && (!is_file($packageDir . '/' . $name) || filesize($packageDir . '/' . $name) !== $size)) {
                throw new RuntimeException("The extracted file does not match the zip: {$name}");
            }
        }
        // 展開したものの権限を、umask 任せにせず、ファイルは 0644・ディレクトリは 0755 を土台にする。
        // 今の manager/ がグループ書き込み可なら、グループの書き込みだけ足す。グループは今の manager/ に合わせる
        $groupWrite = $this->groupWrite();
        $this->dirMode = 0755 | $groupWrite;
        $fileMode = 0644 | $groupWrite;
        $managerGroup = filegroup($this->base . 'manager');
        $groupFailed = EvoUpgradeFiles::normalizeModes($packageDir, $this->dirMode, $fileMode, $managerGroup === false ? null : $managerGroup);
        if ($groupFailed) {
            $onGroupFailed(count($groupFailed));
        }
        foreach (self::REQUIRED_FILES as $file) {
            if (!is_file($packageDir . '/' . $file)) {
                throw new RuntimeException("The package does not contain {$file}");
            }
        }
        $this->checkPackageVersion($packageDir . '/manager/includes/version.inc.php');
    }

    /** manager/ がグループ書き込み可なら 0020、そうでなければ 0 */
    private function groupWrite(): int
    {
        return (fileperms($this->base . 'manager') & 0020) ? 0020 : 0;
    }

    /**
     * temp/upgrade/ に作ったもののグループと権限を manager/ に合わせる。
     * ウェブサーバーと CLI の利用者が違うサイトで、どちらが先に作っても、もう一方が使えるようにする
     */
    private function share(string $path): void
    {
        $group = filegroup($this->base . 'manager');
        if ($group !== false) {
            @chgrp($path, $group);
        }
        // ディレクトリの setgid は残す
        $mode = is_dir($path) ? 0755 | (fileperms($path) & 02000) : 0644;
        @chmod($path, $mode | $this->groupWrite());
    }

    private function checkPackageVersion(string $versionFile): void
    {
        $newVersion = EvoUpgradeFiles::readVersion($versionFile);
        if ($newVersion === '') {
            throw new RuntimeException('Cannot read the version of the package (manager/includes/version.inc.php).');
        }
        if (version_compare(EvoVersionRequirement::withoutJ($newVersion), EvoVersionRequirement::withoutJ($this->currentVersion)) <= 0) {
            throw new EvoUpgradeStop("The package is {$newVersion}, which is not newer than the installed version {$this->currentVersion}.");
        }
        $currentSeries = EvoReleaseSource::series($this->currentVersion);
        if ($this->tag === null && $this->zipPath === null && EvoReleaseSource::series($newVersion) !== $currentSeries) {
            throw new EvoUpgradeStop("The package is {$newVersion}, which is not in the {$currentSeries} series.");
        }
        if ($this->releaseTag !== null && EvoVersionRequirement::withoutJ($this->releaseTag) !== EvoVersionRequirement::withoutJ($newVersion)) {
            throw new EvoUpgradeStop("The version in the package ({$newVersion}) does not match the release {$this->releaseTag}.");
        }
        $phpMin = EvoUpgradeFiles::readVersion($versionFile, 'modx_php_min');
        if ($phpMin === '') {
            throw new RuntimeException('The package does not declare the minimum PHP version (modx_php_min).');
        }
        if (version_compare(PHP_VERSION, $phpMin) < 0) {
            throw new EvoUpgradeStop(
                "{$newVersion} needs PHP {$phpMin} or higher, but this server runs PHP " . PHP_VERSION . '.',
                'php_version',
                ['version' => $newVersion, 'required' => $phpMin]
            );
        }
        $this->newVersion = $newVersion;
    }

    /**
     * 引き継ぐファイルを新しい側へ写し、inspect() と同じことを調べる。
     * 返す値は inspect() の値に、carry_warnings（グループを合わせられなかったもの）を足したもの
     */
    public function prepare(): array
    {
        $carried = EvoUpgradeFiles::siteFiles($this->base, $this->packageDir());
        $carryWarnings = [];
        foreach ($carried as $rel) {
            if (!$this->carry($rel)) {
                $carryWarnings[] = $rel;
            }
        }
        return $this->compare($carried) + ['carry_warnings' => $carryWarnings];
    }

    /**
     * 何も書かずに、差し替えで変わるものを調べる。書き換えるものがリンクや書き込みで止まるときは EvoUpgradeStop
     * （values() の plan に、下の値を持つ）。返す値:
     * changed_root（書き換える直下のファイル）、changed_assets（書き換える assets/ のファイル）、carried（引き継ぐもの）、
     * dropped（新しいバージョンに無く、引き継がないもの）
     */
    public function inspect(): array
    {
        return $this->compare(EvoUpgradeFiles::siteFiles($this->base, $this->packageDir()));
    }

    /** @param array $carried 引き継ぐファイル。写す前のサイトと配布物から選んだもの */
    private function compare(array $carried): array
    {
        $base = $this->base;
        $packageDir = $this->packageDir();
        $siteFiles = array_merge(
            $this->filesUnder($base, 'manager'),
            $this->filesUnder($base, 'install')
        );
        $packageFiles = array_merge(
            $this->filesUnder($packageDir . '/', 'manager'),
            $this->hadInstall ? $this->filesUnder($packageDir . '/', 'install') : []
        );
        $this->dropped = array_values(array_diff($siteFiles, $packageFiles, $carried));

        // 書き換えるファイル（中身が違うか、サイトに無いもの）
        $changedRoot = [];
        foreach ($this->rootFiles() as $name) {
            if (!is_file($base . $name) || hash_file('sha256', $base . $name) !== hash_file('sha256', $packageDir . '/' . $name)) {
                $changedRoot[] = $name;
            }
        }
        $changedAssets = [];
        foreach (EvoUpgradeFiles::listFiles($packageDir . '/assets') as $rel) {
            if (!is_file($base . 'assets/' . $rel) || hash_file('sha256', $base . 'assets/' . $rel) !== hash_file('sha256', $packageDir . '/assets/' . $rel)) {
                $changedAssets[] = 'assets/' . $rel;
            }
        }
        $plan = [
            'changed_root' => $changedRoot,
            'changed_assets' => $changedAssets,
            'carried' => $carried,
            'dropped' => $this->dropped,
        ];
        $this->checkTargets($plan);

        return $plan;
    }

    /** 引き継ぐファイルを 1 つ写す。持ち主のグループも元に合わせ、合わせられなければ false */
    private function carry(string $rel): bool
    {
        $from = $this->base . $rel;
        $to = $this->packageDir() . '/' . $rel;
        if (!is_dir(dirname($to)) && !mkdir(dirname($to), $this->dirMode, true)) {
            throw new RuntimeException("Cannot create the directory of {$rel}");
        }
        if (!copy($from, $to)) {
            throw new RuntimeException("Cannot copy {$rel}");
        }
        chmod($to, fileperms($from) & 0777);
        $group = filegroup($from);
        if ($group !== false && filegroup($to) !== $group) {
            @chgrp($to, $group);
            clearstatcache(true, $to);
            return filegroup($to) === $group;
        }
        return true;
    }

    private function filesUnder(string $base, string $dir): array
    {
        return array_map(static function ($file) use ($dir) {
            return $dir . '/' . $file;
        }, EvoUpgradeFiles::listFiles($base . $dir));
    }

    /** 展開した配布物の直下のファイル（.htaccess は差し替えない） */
    private function rootFiles(): array
    {
        $packageDir = $this->packageDir();
        $files = [];
        foreach (scandir($packageDir) ?: [] as $name) {
            if ($name !== '.htaccess' && is_file($packageDir . '/' . $name)) {
                $files[] = $name;
            }
        }
        return $files;
    }

    private function checkTargets(array $plan): void
    {
        $targets = array_merge($plan['changed_root'], $plan['changed_assets']);
        $blocked = EvoUpgradeFiles::linkConflicts($this->base, $targets);
        if ($blocked) {
            throw new EvoUpgradeStop(
                count($blocked) . ' file(s) in total.',
                'link',
                ['files' => $blocked, 'plan' => $plan],
                $this->listing('These files are, or are under, symbolic links. Replace the links with real files or directories first:', $blocked)
            );
        }
        $unwritable = EvoUpgradeFiles::unwritable($this->base, $targets);
        if ($unwritable) {
            throw new EvoUpgradeStop(
                count($unwritable) . ' file(s) in total. Fix the permissions or run as the owner of the files.',
                'permission',
                ['files' => $unwritable, 'plan' => $plan],
                $this->listing('These files, or the directories they would be created in, are not writable by this user:', $unwritable)
            );
        }
    }

    private function listing(string $heading, array $files): array
    {
        $lines = [$heading];
        foreach (array_slice($files, 0, 20) as $rel) {
            $lines[] = '  ' . $rel;
        }
        return $lines;
    }

    /**
     * 差し替えるものの控えの置き場所（backup/）を作って返す。DB のスナップショットのあとに呼ぶ
     * （backup/ が無い作業用のディレクトリは、次の実行が消す）
     */
    public function openBackup(): string
    {
        $backupDir = $this->backupDir();
        if (!mkdir($backupDir, 0755)) {
            throw new EvoUpgradeStop("Cannot create {$backupDir}");
        }
        // 引き継がなかったファイルは、全件を控える
        if ($this->dropped && file_put_contents($backupDir . '/not-carried-over.txt', implode("\n", $this->dropped) . "\n") === false) {
            throw new EvoUpgradeStop('Cannot write ' . $backupDir . '/not-carried-over.txt');
        }
        return $backupDir;
    }

    /**
     * ファイルを差し替える。$progress は、区切りごとに結果の文を渡して呼ぶ。
     * 失敗は例外で返すので、呼ぶ側が rollback() で戻す。差し替えのあとは古い manager/ のクラスを読み込まない
     *
     * @param bool $placeInstall install/ の無いサイトに、配布物の install/ を置く（DB のアップデートを install/ で行う、画面からのアップデート）
     */
    public function swap(callable $progress, bool $placeInstall = false): void
    {
        $this->state = 'swapping';
        $progress('Replacing the files. Do not stop the command until it finishes.');
        $base = $this->base;
        $packageDir = $this->packageDir();
        $backupDir = $this->backupDir();

        EvoUpgradeFiles::moveDir($base . 'manager', $backupDir . '/manager', $this->journal);
        EvoUpgradeFiles::moveDir($packageDir . '/manager', $base . 'manager', $this->journal);
        $progress('Replaced manager/');
        if ($this->hadInstall) {
            EvoUpgradeFiles::moveDir($base . 'install', $backupDir . '/install', $this->journal);
            EvoUpgradeFiles::moveDir($packageDir . '/install', $base . 'install', $this->journal);
            $progress('Replaced install/');
        } elseif ($placeInstall) {
            EvoUpgradeFiles::moveDir($packageDir . '/install', $base . 'install', $this->journal);
        }

        $rootWritten = 0;
        foreach ($this->rootFiles() as $name) {
            if (EvoUpgradeFiles::putFile($packageDir . '/' . $name, $base . $name, $backupDir, 'root/' . $name, $this->journal)) {
                $rootWritten++;
                $this->wroteDefinePath = $this->wroteDefinePath || ($name === 'define-path.php' && is_file($backupDir . '/root/define-path.php'));
            }
        }
        $progress("Wrote {$rootWritten} file(s) in the top directory");
        $assetsWritten = EvoUpgradeFiles::overlayDir($packageDir . '/assets', $base . 'assets', $backupDir, 'assets', $this->journal);
        $progress("Wrote {$assetsWritten} file(s) under assets/");
        $this->state = 'swapped';
    }

    /** 差し替えを戻す。戻せなかった項目の説明を返す */
    public function rollback(): array
    {
        $this->state = 'rolledback';
        return EvoUpgradeFiles::rollback($this->journal);
    }

    /** 作業用のディレクトリを、控えごと消す。サイトのファイルを変える前か、戻し終えたあとに呼ぶ */
    public function cleanup(): void
    {
        if ($this->workDir !== '') {
            EvoUpgradeFiles::removeTree($this->workDir);
        }
    }

    /** 差し替えが済んだあとに、配布物を消す */
    public function removePackage(): void
    {
        @unlink($this->workDir . '/package.zip');
        EvoUpgradeFiles::removeTree($this->packageDir());
    }

    /** 前のアップデートが残した控えを消し、今回のものだけを残す。新しい控えがそろう、差し替えのあとに呼ぶ */
    public function removeOldBackups(): void
    {
        foreach (EvoUpgradeFiles::workdirs($this->root, true) as $dir) {
            if ($dir !== $this->workDir) {
                EvoUpgradeFiles::removeTree($dir);
            }
        }
    }

    public function state(): string
    {
        return $this->state;
    }

    public function hadInstall(): bool
    {
        return $this->hadInstall;
    }

    public function currentVersion(): string
    {
        return $this->currentVersion;
    }

    public function newVersion(): string
    {
        return $this->newVersion;
    }

    /** リリースから取るときのタグ。手元の zip なら null */
    public function releaseTag(): ?string
    {
        return $this->releaseTag;
    }

    /** zip の URL か、手元の zip の絶対パス */
    public function source(): string
    {
        return $this->source;
    }

    /** 作業用のディレクトリの名前（temp/upgrade/ の下） */
    public function name(): string
    {
        return $this->name;
    }

    public function workDir(): string
    {
        return $this->workDir;
    }

    private function backupDir(): string
    {
        return $this->workDir . '/backup';
    }

    /** 展開したものの大きさ（バイト） */
    public function unpackedBytes(): int
    {
        return $this->unpacked;
    }

    public function wroteDefinePath(): bool
    {
        return $this->wroteDefinePath;
    }

    private function packageDir(): string
    {
        return $this->workDir . '/package';
    }
}
