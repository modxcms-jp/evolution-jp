<?php

/**
 * system:upgrade --backup-zip の、サイトのファイル一式の zip。入れないものの一覧、下調べ、作成
 */
final class EvoUpgradeBackupZip
{
    /**
     * サイトのファイル一式の zip（--backup-zip）に入れない、秘密の値（DB・SMTP のパスワードなど）を含む設定のファイル
     * （サイトのフォルダーからの相対パス）。system:upgrade は、これらを差し替えない（manager/ の下のものは新しい manager/ へ
     * 引き継ぎ、.env には触らない）ので、戻すときは今のファイルをそのまま使う
     */
    public const SECRET_FILES = [
        '.env',
        'manager/includes/config.inc.php',
        'manager/includes/extra.config.php',
        'manager/includes/controls/phpmailer/config.inc.php',
    ];

    /**
     * サイトのファイル一式の zip（--backup-zip）から除く場所を、$baseDir からの相対パスにそろえる。
     * フォルダーは末尾に / を付け、SECRET_FILES のファイル（末尾に / なし）を必ず加える。
     * サイトの外・サイトのフォルダーそのもの・.. を含むフォルダーは除く。$dirs は絶対パス（無いフォルダーも可）
     */
    public static function excludes($baseDir, array $dirs)
    {
        $baseDir = rtrim(str_replace('\\', '/', $baseDir), '/') . '/';
        $realBase = realpath($baseDir);
        $realBase = $realBase === false ? null : rtrim(str_replace('\\', '/', $realBase), '/') . '/';
        $result = [];
        foreach ($dirs as $dir) {
            $dir = rtrim(str_replace('\\', '/', (string) $dir), '/') . '/';
            $rel = null;
            if (strpos($dir, $baseDir) === 0) {
                $rel = substr($dir, strlen($baseDir));
            } elseif ($realBase !== null && ($real = realpath($dir)) !== false) {
                $real = rtrim(str_replace('\\', '/', $real), '/') . '/';
                if (strpos($real, $realBase) === 0) {
                    $rel = substr($real, strlen($realBase));
                }
            }
            if ($rel === null || $rel === '' || in_array('..', explode('/', $rel), true) || in_array('.', explode('/', rtrim($rel, '/')), true)) {
                continue;
            }
            $result[] = $rel;
        }
        $result = array_merge($result, self::SECRET_FILES);
        sort($result);
        // ほかの除くフォルダーの中にあるもの（content/ の中の content/images/ など）は、並べない
        $outer = [];
        foreach ($result as $rel) {
            $last = end($outer);
            if ($last === false || substr($last, -1) !== '/' || strpos($rel, $last) !== 0) {
                $outer[] = $rel;
            }
        }
        return $outer;
    }

    /**
     * サイトのファイル一式の zip に入れるものを集める。$excludes（self::excludes() の値）のフォルダーには入らず、そのファイルは入れない。
     * シンボリックリンクはたどらず、ふつうのファイルでないものと合わせて skipped に入れる。
     * 属性を取れないもの・入れないフォルダー・読めないファイルは unreadable に入れる（欠けた zip を作らないよう、呼ぶ側が止める）。
     * 返す値: files（ファイルの相対パス）、empty_dirs（入れるものが無いフォルダー。末尾に /）、
     * skipped（入れないリンクなど）、unreadable（読めないファイル・フォルダー）、bytes（files の大きさの合計）
     */
    public static function scan($baseDir, array $excludes)
    {
        $result = ['files' => [], 'empty_dirs' => [], 'skipped' => [], 'unreadable' => [], 'bytes' => 0];
        self::scanDir(rtrim($baseDir, '/') . '/', '', $excludes, $result);
        return $result;
    }

    /**
     * self::scan() の中身。$rel は $baseDir からの相対パス（'' か、末尾に /）
     */
    private static function scanDir($baseDir, $rel, array $excludes, array &$result)
    {
        $entries = @scandir($baseDir . $rel);
        if ($entries === false) {
            $result['unreadable'][] = $rel;
            return;
        }
        $included = 0;
        foreach ($entries as $name) {
            if ($name === '.' || $name === '..') {
                continue;
            }
            $path = $rel . $name;
            $full = $baseDir . $path;
            if (in_array($path . '/', $excludes, true) || in_array($path, $excludes, true)) {
                continue;
            }
            // 属性を取れないもの（入れないフォルダーの中の項目など）は、種類が分からないので読めないものにする
            $stat = @lstat($full);
            if ($stat === false) {
                $result['unreadable'][] = $path;
                continue;
            }
            $type = $stat['mode'] & 0170000;
            if ($type === 0040000) {
                // 名前は読めても、入れない（実行の権限の無い）フォルダーは、中の項目を読めない
                if (!is_executable($full)) {
                    $result['unreadable'][] = $path . '/';
                    continue;
                }
                self::scanDir($baseDir, $path . '/', $excludes, $result);
                $included++;
                continue;
            }
            if ($type !== 0100000) {
                // シンボリックリンク・FIFO・ソケットなど
                $result['skipped'][] = $path;
                continue;
            }
            if (!is_readable($full)) {
                $result['unreadable'][] = $path;
                continue;
            }
            $result['files'][] = $path;
            $result['bytes'] += (int) $stat['size'];
            $included++;
        }
        if ($included === 0 && $rel !== '') {
            $result['empty_dirs'][] = $rel;
        }
    }

    /**
     * self::scan() で集めたものを $zipFile に書く。zip の中のパスはサイトのフォルダーからの相対パス
     * （配布 zip と同じく、上にフォルダーを置かない）で、ファイルの権限も入れる。
     * 書けたら null、書けなければ理由を返す（作りかけの zip は残さない）
     */
    public static function create($baseDir, array $scan, $zipFile)
    {
        $baseDir = rtrim($baseDir, '/') . '/';
        if (!class_exists('ZipArchive')) {
            return 'The zip extension (ZipArchive) is not available.';
        }
        if (file_exists($zipFile)) {
            return "{$zipFile} already exists.";
        }
        $zip = new ZipArchive();
        $opened = $zip->open($zipFile, ZipArchive::CREATE | ZipArchive::EXCL);
        if ($opened !== true) {
            return "Cannot create {$zipFile} (ZipArchive error {$opened}).";
        }
        $failed = null;
        foreach ($scan['empty_dirs'] as $dir) {
            if (!$zip->addEmptyDir(rtrim($dir, '/'))) {
                $failed = "Cannot add {$dir}";
                break;
            }
        }
        if ($failed === null) {
            foreach ($scan['files'] as $rel) {
                // 集めたあとで消えた・読めなくなったファイル。PHP 8 の addFile() は警告も出すので、先に確かめて理由を返す
                if (!is_file($baseDir . $rel) || !is_readable($baseDir . $rel) || !$zip->addFile($baseDir . $rel, $rel)) {
                    $failed = "Cannot read {$rel}";
                    break;
                }
                $mode = @fileperms($baseDir . $rel);
                if ($mode !== false) {
                    $zip->setExternalAttributesName($rel, ZipArchive::OPSYS_UNIX, ($mode & 0xFFFF) << 16);
                }
            }
        }
        // addFile() はファイルを close() のときに読むので、読めない・書けない（空きが無いなど）は close() の戻り値に出る。
        // 理由は close() の警告から取る（PHP 7.4 では、close() に失敗したあとの getStatusString() が使えない）
        if ($failed === null) {
            error_clear_last();
            if (!@$zip->close()) {
                $error = error_get_last();
                $failed = 'Cannot write the zip' . ($error ? ': ' . preg_replace('/^ZipArchive::close\(\): /', '', $error['message']) : '.');
            }
        } else {
            $zip->unchangeAll();
            @$zip->close();
        }
        if ($failed !== null) {
            @unlink($zipFile);
            return $failed;
        }
        return null;
    }
}
