<?php

require_once __DIR__ . '/migrator.class.inc.php';
require_once __DIR__ . '/version_requirement.class.inc.php';
require_once __DIR__ . '/release_source.class.inc.php';
require_once __DIR__ . '/guarded_file.class.inc.php';
require_once __DIR__ . '/snapshot_store.class.inc.php';
require_once __DIR__ . '/upgrade_files.class.inc.php';

/**
 * 利用者に理由と直し方を示して、アップデートを止める。文はそのまま出し、details() の行を文の前に並べる
 */
final class EvoUpgradeStop extends RuntimeException
{
    private $details;

    public function __construct(string $message, array $details = [])
    {
        parent::__construct($message);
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
            throw new EvoUpgradeStop('The zip extension (ZipArchive) is not available.');
        }
    }

    /** リンク・書き込みを確かめ、temp/upgrade/ を用意する */
    public function checkSite(): void
    {
        foreach (['manager', 'install'] as $linkName) {
            if (is_link($this->base . $linkName)) {
                throw new EvoUpgradeStop("{$linkName}/ is a symbolic link. The directories are swapped with rename(), which would replace the link and break the backup. Make it a real directory first.");
            }
        }
        $writeTargets = [$this->base, $this->base . 'manager', $this->base . 'assets'];
        if ($this->hadInstall) {
            $writeTargets[] = $this->base . 'install';
        }
        foreach ($writeTargets as $dir) {
            if (!is_dir($dir) || !is_writable($dir)) {
                throw new EvoUpgradeStop('Not writable: ' . $dir);
            }
        }

        if (!is_dir($this->root) && !@mkdir($this->root, 0755, true) && !is_dir($this->root)) {
            throw new EvoUpgradeStop("Cannot create {$this->root}");
        }
        if (!EvoSnapshotStore::protect($this->root)) {
            throw new EvoUpgradeStop("Cannot protect {$this->root} (.htaccess and index.html)");
        }
        $upgradeDev = @stat($this->root);
        $managerDev = @stat($this->base . 'manager');
        if (!$upgradeDev || !$managerDev || $upgradeDev['dev'] !== $managerDev['dev']) {
            throw new EvoUpgradeStop('temp/upgrade/ is on another file system than manager/. The directories are swapped with rename(), which needs the same file system.');
        }
    }

    /** ほかの実行を止め、前の実行の残りを片付ける。ロックはこのオブジェクトがある間だけ持つ */
    public function lock(): void
    {
        $this->lockHandle = fopen($this->root . '/.lock', 'c');
        if ($this->lockHandle === false || !flock($this->lockHandle, LOCK_EX | LOCK_NB)) {
            throw new EvoUpgradeStop('Another php evo.php system:upgrade is running.');
        }

        // 前の実行が、確認の問い合わせの途中などで残した作業用のディレクトリを消す（backup/ のあるものには触れない）
        foreach (EvoUpgradeFiles::staleWorkdirs($this->root) as $stale) {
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
        if (!mkdir($this->workDir, 0755)) {
            throw new RuntimeException("Cannot create {$this->workDir}");
        }
        $free = disk_free_space($this->workDir);
        if ($free !== false && $this->sizeNeeded > 0 && $free < $this->sizeNeeded * 4) {
            throw new RuntimeException('Not enough free disk space (the zip, its contents and the backup need about ' . ($this->sizeNeeded * 4) . ' bytes).');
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
        if (strpos($this->digest, 'sha256:') !== 0) {
            return ['verified' => false];
        }
        if (!hash_equals(strtolower(substr($this->digest, strlen('sha256:'))), hash_file('sha256', $zipFile))) {
            throw new EvoUpgradeStop('SHA-256 of the downloaded zip does not match the digest of the release.');
        }
        return ['verified' => true];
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
            throw new RuntimeException("Not enough free disk space (about {$unpacked} bytes in the zip; the contents and the backup need twice that).");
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
        $groupWrite = (fileperms($this->base . 'manager') & 0020) ? 0020 : 0;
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
            throw new EvoUpgradeStop("{$newVersion} needs PHP {$phpMin} or higher, but this server runs PHP " . PHP_VERSION . '.');
        }
        $this->newVersion = $newVersion;
    }

    /**
     * 引き継ぐファイルを新しい側へ写し、差分を調べ、書き換えるものがリンクや書き込みで止まらないかを確かめる。返す値:
     * changed_root（書き換える直下のファイル）、changed_assets（書き換える assets/ のファイル）、carried（引き継いだもの）、
     * carry_warnings（グループを合わせられなかったもの）、dropped（新しいバージョンに無く、引き継がないもの）
     */
    public function prepare(): array
    {
        $base = $this->base;
        $packageDir = $this->packageDir();
        $carried = EvoUpgradeFiles::siteFiles($base, $packageDir);
        $carryWarnings = [];
        foreach ($carried as $rel) {
            if (!$this->carry($rel)) {
                $carryWarnings[] = $rel;
            }
        }
        $siteFiles = array_merge(
            $this->filesUnder($base, 'manager'),
            $this->filesUnder($base, 'install')
        );
        $packageFiles = array_merge(
            $this->filesUnder($packageDir . '/', 'manager'),
            $this->hadInstall ? $this->filesUnder($packageDir . '/', 'install') : []
        );
        $this->dropped = array_values(array_diff($siteFiles, $packageFiles));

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
        $this->checkTargets(array_merge($changedRoot, $changedAssets));

        return [
            'changed_root' => $changedRoot,
            'changed_assets' => $changedAssets,
            'carried' => $carried,
            'carry_warnings' => $carryWarnings,
            'dropped' => $this->dropped,
        ];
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

    private function checkTargets(array $targets): void
    {
        $blocked = EvoUpgradeFiles::linkConflicts($this->base, $targets);
        if ($blocked) {
            throw new EvoUpgradeStop(
                count($blocked) . ' file(s) in total.',
                $this->listing('These files are, or are under, symbolic links. Replace the links with real files or directories first:', $blocked)
            );
        }
        $unwritable = EvoUpgradeFiles::unwritable($this->base, $targets);
        if ($unwritable) {
            throw new EvoUpgradeStop(
                count($unwritable) . ' file(s) in total. Fix the permissions or run as the owner of the files.',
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
     */
    public function swap(callable $progress): void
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
