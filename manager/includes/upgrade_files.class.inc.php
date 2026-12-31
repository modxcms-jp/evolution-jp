<?php

/**
 * system:upgrade のファイルの操作。zip の項目の検査、ファイルの一覧・権限・リンクの検査、移動・上書き・巻き戻し。
 * 失敗は RuntimeException で返し、出力も終了もしない。
 * 差し替えのあとは古い manager/ のクラスを読み込めないので、組み込み関数とこのクラスの中だけで書く。
 * chmod()・scandir() の戻り値は見ないので、失敗で止めたい呼び出しは、呼ぶ側が警告を例外に変えてから行う
 */
final class EvoUpgradeFiles
{
    /**
     * version.inc.php のようなファイルから、$<name> = '...'; の値を読む（include しない）。読めなければ空文字
     */
    public static function readVersion($file, $name = 'modx_version')
    {
        $source = is_file($file) ? file_get_contents($file) : false;
        if ($source === false) {
            return '';
        }
        $pattern = '/^\s*\$' . preg_quote($name, '/') . '\s*=\s*([\'"])([^\'"]*)\1\s*;/m';
        return preg_match($pattern, $source, $m) ? $m[2] : '';
    }

    /**
     * zip の項目の名前を、展開の前に調べる。危ない名前（絶対パス・\ や NUL を含む・.. の区切り・ドライブ名）があれば、その名前を返す。無ければ null
     */
    public static function checkZipEntries(array $names)
    {
        foreach ($names as $name) {
            $name = (string) $name;
            if (
                $name === ''
                || $name[0] === '/'
                || strpos($name, "\\") !== false
                || strpos($name, "\0") !== false
                || preg_match('/^[A-Za-z]:/', $name)
                || in_array('..', explode('/', $name), true)
            ) {
                return $name;
            }
        }
        return null;
    }

    /**
     * 配布 zip の項目の並びを確かめる。問題があればその文を、無ければ null。
     * $required は必ずある項目（ファイル）。assets/ の下の項目も 1 つは要る。
     * 直下に置いてよいディレクトリは assets content install manager temp だけ（ファイルの項目だけが並ぶので、項目の先頭の名前で数える）
     */
    public static function checkZipLayout(array $names, array $required)
    {
        $allowed = ['assets', 'content', 'install', 'manager', 'temp'];
        $hasAssets = false;
        foreach ($names as $name) {
            $name = (string) $name;
            $slash = strpos($name, '/');
            if ($slash === false) {
                continue;
            }
            $top = substr($name, 0, $slash);
            if (!in_array($top, $allowed, true)) {
                return "Unexpected directory in the package: {$top}/";
            }
            if ($top === 'assets' && substr($name, -1) !== '/') {
                $hasAssets = true;
            }
        }
        foreach ($required as $file) {
            if (!in_array($file, $names, true)) {
                return "The package does not contain {$file}";
            }
        }
        return $hasAssets ? null : 'The package does not contain assets/';
    }

    /**
     * 新しい manager/・install/ へ引き継ぐ、サイト固有のファイル（$baseDir からの相対パス。あるものだけ）。
     * $packageDir（展開した配布物）を渡すと、配布物に同名のフォルダが無いテーマ（manager/media/style/<名前>/）を、フォルダごと加える
     */
    public static function siteFiles($baseDir, $packageDir = null)
    {
        $baseDir = rtrim($baseDir, '/') . '/';
        $files = [
            'manager/includes/config.inc.php',
            'manager/includes/extra.config.php',
            'manager/includes/controls/phpmailer/config.inc.php',
            'manager/.htaccess',
            'manager/.htpasswd',
            'manager/php.ini',
            'manager/.user.ini',
            'install/install-config.php',
        ];
        foreach (glob($baseDir . 'manager/media/style/*/config.php') ?: [] as $path) {
            $files[] = substr($path, strlen($baseDir));
        }
        if ($packageDir !== null) {
            $packageDir = rtrim($packageDir, '/') . '/';
            foreach (glob($baseDir . 'manager/media/style/*', GLOB_ONLYDIR) ?: [] as $theme) {
                $rel = substr($theme, strlen($baseDir));
                if (is_dir($packageDir . $rel)) {
                    continue;
                }
                foreach (self::listFiles($theme) as $file) {
                    $files[] = $rel . '/' . $file;
                }
            }
        }
        return array_values(array_unique(array_filter($files, static function ($rel) use ($baseDir) {
            return is_file($baseDir . $rel);
        })));
    }

    /**
     * 書き込めないものを返す。$rels（$baseDir からの相対パス）のうち、あるファイルは書けないもの、
     * 無いファイルは、いちばん近い既存の親のディレクトリに書けないもの
     */
    public static function unwritable($baseDir, array $rels)
    {
        $baseDir = rtrim($baseDir, '/') . '/';
        $result = [];
        foreach ($rels as $rel) {
            $path = $baseDir . $rel;
            if (is_file($path)) {
                if (!is_writable($path)) {
                    $result[] = $rel;
                }
                continue;
            }
            $parent = dirname($path);
            while (!file_exists($parent) && $parent !== dirname($parent)) {
                $parent = dirname($parent);
            }
            if (!is_dir($parent) || !is_writable($parent)) {
                $result[] = $rel;
            }
        }
        return $result;
    }

    /**
     * シンボリックリンクが道をふさぐものを返す（assets/ 自体がリンクなのは許す。その下の親のフォルダや、対象のファイルがリンクのとき）。
     * $rels は $baseDir からの相対パス（assets/... とルートのファイル）
     */
    public static function linkConflicts($baseDir, array $rels)
    {
        $baseDir = rtrim($baseDir, '/');
        $result = [];
        foreach ($rels as $rel) {
            $parts = explode('/', $rel);
            $path = $baseDir;
            foreach ($parts as $i => $part) {
                $path .= '/' . $part;
                if ($i === 0 && $part === 'assets' && count($parts) > 1) {
                    continue;
                }
                if (is_link($path)) {
                    $result[] = $rel;
                    break;
                }
            }
        }
        return $result;
    }

    /**
     * 展開したディレクトリの下のモードを、umask 任せにせず、ディレクトリは $dirMode、ファイルは $fileMode にそろえる。
     * $gid があれば、グループもそろえる。合わせられなかったパスを返す
     */
    public static function normalizeModes($dir, $dirMode, $fileMode, $gid = null)
    {
        $dir = rtrim($dir, '/');
        $groupFailed = [];
        $iterator = new RecursiveIteratorIterator(
            new RecursiveDirectoryIterator($dir, FilesystemIterator::SKIP_DOTS),
            RecursiveIteratorIterator::SELF_FIRST
        );
        $items = [$dir => true];
        foreach ($iterator as $item) {
            if (!$item->isLink()) {
                $items[$item->getPathname()] = $item->isDir();
            }
        }
        foreach ($items as $path => $isDir) {
            chmod($path, $isDir ? $dirMode : $fileMode);
            if ($gid !== null && filegroup($path) !== $gid && !@chgrp($path, $gid)) {
                $groupFailed[] = $path;
            }
        }
        clearstatcache();
        return $groupFailed;
    }

    /**
     * 新しく作ったファイル・ディレクトリのグループを、親のディレクトリに合わせる（合わせられなくても続ける）
     */
    private static function inheritGroup($path)
    {
        $group = filegroup(dirname($path));
        if ($group !== false && filegroup($path) !== $group) {
            @chgrp($path, $group);
        }
    }

    /**
     * temp/upgrade/ の下の、作業用のディレクトリ（名前が 日時-32 桁）。
     * $withBackup が false なら、差し替えに進まずに終わったもの（backup/ が無い）、true なら、差し替えの控え（backup/）があるもの
     */
    public static function workdirs($root, bool $withBackup)
    {
        $root = rtrim($root, '/');
        $result = [];
        foreach (scandir($root) ?: [] as $name) {
            if (preg_match('/^[0-9]{8}-[0-9]{6}-[0-9a-f]{32}$/', $name)
                && is_dir($root . '/' . $name)
                && !is_link($root . '/' . $name)
                && file_exists($root . '/' . $name . '/backup') === $withBackup) {
                $result[] = $root . '/' . $name;
            }
        }
        return $result;
    }

    /**
     * ディレクトリの下のファイルを、ディレクトリからの相対パスで並べる（シンボリックリンクはたどらない）
     */
    public static function listFiles($dir)
    {
        $dir = rtrim($dir, '/');
        $files = [];
        if (!is_dir($dir)) {
            return $files;
        }
        $iterator = new RecursiveIteratorIterator(
            new RecursiveDirectoryIterator($dir, FilesystemIterator::SKIP_DOTS),
            RecursiveIteratorIterator::LEAVES_ONLY
        );
        foreach ($iterator as $file) {
            if (!$file->isDir() || $file->isLink()) {
                $files[] = substr($file->getPathname(), strlen($dir) + 1);
            }
        }
        sort($files);
        return $files;
    }

    /**
     * ディレクトリを中身ごと消す（シンボリックリンクは、先をたどらずリンクだけを消す）
     */
    public static function removeTree($path)
    {
        if (is_link($path) || is_file($path)) {
            return @unlink($path);
        }
        if (!is_dir($path)) {
            return true;
        }
        foreach (@scandir($path) ?: [] as $name) {
            if ($name !== '.' && $name !== '..') {
                self::removeTree($path . '/' . $name);
            }
        }
        return @rmdir($path);
    }

    /**
     * ディレクトリを rename() で移す。移した直後に終わっても戻せるように、ジャーナルへの記録は移す前に行う
     */
    public static function moveDir($from, $to, array &$journal)
    {
        if (!is_dir($from)) {
            throw new RuntimeException("Not a directory: {$from}");
        }
        $journal[] = ['op' => 'dir_moved', 'from' => $from, 'to' => $to];
        if (!rename($from, $to)) {
            throw new RuntimeException("Cannot move {$from} to {$to}");
        }
    }

    /**
     * $dir の親を、無いものだけ作る。作る前に 1 つずつジャーナルへ記録する
     */
    private static function makeParents($dir, array &$journal)
    {
        if (is_dir($dir)) {
            return;
        }
        $parent = dirname($dir);
        self::makeParents($parent, $journal);
        $journal[] = ['op' => 'dir_created', 'path' => $dir];
        // 親と同じモードにする（umask 任せにしない）
        $mode = fileperms($parent) & 0777;
        if (!mkdir($dir, $mode) && !is_dir($dir)) {
            throw new RuntimeException("Cannot create the directory {$dir}");
        }
        chmod($dir, $mode);
        self::inheritGroup($dir);
    }

    /**
     * $src を $dst へ書く。中身が同じなら何もしない（false を返す）。
     * 上書きなら、$backupDir/$rel へ控えてから、ジャーナルに記録し、書く。新規なら、記録してから書く
     * （途中まで書かれたファイルも、記録だけで戻せるように、記録は書き込みの前に行う）
     */
    public static function putFile($src, $dst, $backupDir, $rel, array &$journal)
    {
        // 中身が同じなら、リンクでも何もしない（リンクは保たれる）
        if (is_file($dst) && hash_file('sha256', $src) === hash_file('sha256', $dst)) {
            return false;
        }
        if (is_link($dst) || (file_exists($dst) && !is_file($dst))) {
            throw new RuntimeException("Not a regular file: {$dst}");
        }
        if (is_file($dst)) {
            $backup = rtrim($backupDir, '/') . '/' . $rel;
            if (!is_dir(dirname($backup)) && !mkdir(dirname($backup), 0755, true)) {
                throw new RuntimeException("Cannot create the backup directory of {$rel}");
            }
            if (!copy($dst, $backup)) {
                throw new RuntimeException("Cannot back up {$dst}");
            }
            $journal[] = ['op' => 'file_overwritten', 'path' => $dst, 'backup' => $backup];
            if (!copy($src, $dst)) {
                throw new RuntimeException("Cannot write {$dst}");
            }
            return true;
        }
        self::makeParents(dirname($dst), $journal);
        $journal[] = ['op' => 'file_created', 'path' => $dst];
        if (!copy($src, $dst)) {
            throw new RuntimeException("Cannot write {$dst}");
        }
        chmod($dst, fileperms($src) & 0777);
        self::inheritGroup($dst);
        return true;
    }

    /**
     * $srcDir のファイルを 1 つずつ $dstDir へ書く（無いディレクトリは作る。$dstDir にだけあるファイルは残す）。書いた数を返す。
     * $rel はバックアップの下の置き場所の先頭（root・assets）
     */
    public static function overlayDir($srcDir, $dstDir, $backupDir, $rel, array &$journal)
    {
        $count = 0;
        foreach (self::listFiles($srcDir) as $file) {
            if (self::putFile(
                rtrim($srcDir, '/') . '/' . $file,
                rtrim($dstDir, '/') . '/' . $file,
                $backupDir,
                $rel . '/' . $file,
                $journal
            )) {
                $count++;
            }
        }
        return $count;
    }

    /**
     * ジャーナルを逆順にたどって戻す（どの操作も、やり直しても同じ結果になる）。戻せなかった項目の説明の配列を返す
     */
    public static function rollback(array $journal)
    {
        $failed = [];
        foreach (array_reverse($journal) as $entry) {
            switch ($entry['op']) {
                case 'dir_moved':
                    if (!is_dir($entry['to']) && !is_link($entry['to'])) {
                        // 移した先が無い。元の場所にあれば戻し済み、どちらも無ければ戻せなかった
                        if (!is_dir($entry['from']) && !is_link($entry['from'])) {
                            $failed[] = "{$entry['to']} is missing (was moved from {$entry['from']})";
                        }
                        break;
                    }
                    if (!@rename($entry['to'], $entry['from'])) {
                        $failed[] = "{$entry['to']} -> {$entry['from']}";
                    }
                    break;
                case 'file_overwritten':
                    // 控えと中身が同じなら、戻し済み
                    if (is_file($entry['path']) && is_file($entry['backup'])
                        && hash_file('sha256', $entry['path']) === hash_file('sha256', $entry['backup'])) {
                        break;
                    }
                    if (!is_file($entry['backup']) || !@copy($entry['backup'], $entry['path'])) {
                        $failed[] = "{$entry['backup']} -> {$entry['path']}";
                    }
                    break;
                case 'file_created':
                    if (is_file($entry['path']) && !@unlink($entry['path'])) {
                        $failed[] = "remove {$entry['path']}";
                    }
                    break;
                case 'dir_created':
                    if (is_dir($entry['path']) && !@rmdir($entry['path']) && !self::dirNotEmpty($entry['path'])) {
                        $failed[] = "remove {$entry['path']}";
                    }
                    break;
            }
        }
        return $failed;
    }

    /**
     * ディレクトリが空でないか（空でなければ、戻すときに消さなくてよい）
     */
    private static function dirNotEmpty($dir)
    {
        return count(scandir($dir) ?: []) > 2;
    }
}
