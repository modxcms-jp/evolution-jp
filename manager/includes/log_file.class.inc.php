<?php

require_once __DIR__ . '/guarded_file.class.inc.php';

/**
 * ログ（temp/logs/<種類>/YYYY/MM/）のファイルの名前と、書く先のファイルの用意を受け持つ。
 * システムログ（EvoLogger・SystemLogViewer）とインストールのログ（install/functions.php）が使う。
 *
 * ファイルは「<種類>-YYYY-MM-DD.<乱数>.php」で、先頭に EvoGuardedFile::GUARD の行を置く
 * （URL で開かれても PHP として何も出さずに終わり、名前も推測できない。.htaccess に頼らない）。
 * 大きさの上限を超えて回したファイルは「<種類>-YYYY-MM-DD.<世代>.<乱数>.php」（世代は 1 がいちばん新しい）。
 * 以前の形（<種類>-YYYY-MM-DD.log と .log.<世代>。GUARD の行なし）も、読む・消す対象にする。
 * ファイルの名前がどちらの形かは parse() だけで判定する
 */
class EvoLogFile
{
    const NAME_PATTERN = '/\A([A-Za-z0-9_-]+)-(\d{4}-\d{2}-\d{2})(?:\.(\d+))?\.(' . EvoGuardedFile::TOKEN . ')\.php\z/';
    const LEGACY_NAME_PATTERN = '/\A([A-Za-z0-9_-]+)-(\d{4}-\d{2}-\d{2})\.log(?:\.(\d+))?\z/';
    // 回したファイルを残す数（これより古い世代は消す）
    const GENERATIONS = 10;

    /**
     * ログのファイルの名前を分ける。ログのファイルの名前でなければ空の配列。
     * generation は 0 が書き込み中のファイル、1 以上が回したファイル。legacy は以前の形（.log）か
     *
     * @return array{type:string, date:string, generation:int, token:string, legacy:bool}|array{}
     */
    public static function parse($file)
    {
        if (preg_match(self::NAME_PATTERN, (string) $file, $m)) {
            return ['type' => $m[1], 'date' => $m[2], 'generation' => (int) $m[3], 'token' => $m[4], 'legacy' => false];
        }
        if (preg_match(self::LEGACY_NAME_PATTERN, (string) $file, $m)) {
            return ['type' => $m[1], 'date' => $m[2], 'generation' => (int) ($m[3] ?? 0), 'token' => '', 'legacy' => true];
        }
        return [];
    }

    /**
     * 画面とダウンロードで見せる名前（<種類>-YYYY-MM-DD.log と .log.<世代>。乱数を含まない）。ログのファイルでなければそのまま
     */
    public static function displayName($file)
    {
        $parsed = self::parse($file);
        if (!$parsed) {
            return (string) $file;
        }
        return "{$parsed['type']}-{$parsed['date']}.log" . ($parsed['generation'] ? ".{$parsed['generation']}" : '');
    }

    private static function name($type, $date, $generation, $token)
    {
        return "{$type}-{$date}" . ($generation ? ".{$generation}" : '') . ".{$token}.php";
    }

    /**
     * $dir（終わりは /）にある、$type・$date の今の形のファイル（世代ごとの名前の配列）
     *
     * @return array<int, string[]>
     */
    private static function generations($dir, $type, $date)
    {
        $files = [];
        foreach (@scandir($dir) ?: [] as $file) {
            $parsed = self::parse($file);
            if ($parsed && !$parsed['legacy'] && $parsed['type'] === $type && $parsed['date'] === $date) {
                $files[$parsed['generation']][] = $file;
            }
        }
        return $files;
    }

    /**
     * $date の書き込み中のファイルのパス（無ければ ''）。2 つ在るとき（鍵の効かない置き場所で同時に作られた）は、
     * どの要求も同じファイルに書くよう、名前の順で先のものにする
     */
    public static function current($dir, $type, $date)
    {
        $files = self::generations($dir, $type, $date)[0] ?? [];
        sort($files);
        return $files ? $dir . $files[0] : '';
    }

    /**
     * $date の記録を書く先のファイルを用意し、[パス, その日の最初のファイルを作ったか] を返す（用意できなければパスは ''）。
     * 書き込み中のファイルが無ければ作り、$maxBytes 以上なら回してから作る。
     * 作る・回すあいだは $lockFile の鍵を取り、同時の要求で 2 つ作らない・二重に回さない
     *
     * @return array{0:string, 1:bool}
     */
    public static function prepare($dir, $type, $date, $maxBytes, $lockFile)
    {
        $path = self::current($dir, $type, $date);
        if ($path !== '' && !self::isFull($path, $maxBytes)) {
            return [$path, false];
        }

        $lock = @fopen($lockFile, 'c');
        if ($lock !== false) {
            flock($lock, LOCK_EX);
        }
        $path = self::current($dir, $type, $date);
        $first = $path === '';
        if ($path !== '' && self::isFull($path, $maxBytes) && self::rotate($dir, $type, $date, $path)) {
            $path = self::current($dir, $type, $date);
        }
        if ($path === '') {
            $path = $dir . self::name($type, $date, 0, EvoGuardedFile::token());
            if (!EvoGuardedFile::append($path, '')) {
                $path = '';
            }
        }
        if ($lock !== false) {
            flock($lock, LOCK_UN);
            fclose($lock);
        }
        return [$path, $first];
    }

    private static function isFull($path, $maxBytes)
    {
        clearstatcache(true, $path);
        return (int) @filesize($path) >= $maxBytes;
    }

    // 回したファイルの世代を 1 つずつ送り、$current を世代 1 にする。$current を動かせなければ false（そのまま書き続ける）
    private static function rotate($dir, $type, $date, $current)
    {
        $files = self::generations($dir, $type, $date);
        unset($files[0]);
        krsort($files);
        foreach ($files as $generation => $names) {
            foreach ($names as $file) {
                if ($generation >= self::GENERATIONS) {
                    @unlink($dir . $file);
                    continue;
                }
                @rename($dir . $file, $dir . self::name($type, $date, $generation + 1, self::parse($file)['token']));
            }
        }
        return @rename($current, $dir . self::name($type, $date, 1, self::parse(basename($current))['token']));
    }

    /**
     * $root（temp/logs/<種類>/。終わりは /）の下の YYYY/MM/ にある、$type の以前の形のファイルのパス。
     * シンボリックリンクには入らず、ほかの種類の名前のファイルは含めない
     *
     * @return string[]
     */
    public static function legacyFiles($root, $type)
    {
        $children = static function ($dir) {
            return array_filter(@scandir($dir) ?: [], static function ($entry) use ($dir) {
                return $entry !== '.' && $entry !== '..' && !is_link($dir . $entry);
            });
        };
        $found = [];
        foreach ($children($root) as $year) {
            foreach (is_dir($root . $year) ? $children("{$root}{$year}/") : [] as $month) {
                $dir = "{$root}{$year}/{$month}/";
                foreach (is_dir($dir) ? $children($dir) : [] as $file) {
                    $parsed = self::parse($file);
                    if ($parsed && $parsed['legacy'] && $parsed['type'] === $type && is_file($dir . $file)) {
                        $found[] = $dir . $file;
                    }
                }
            }
        }
        return $found;
    }

    /**
     * 以前の形のログのファイル $legacy を、同じフォルダの今の形のファイルに置き換え、そのパスを返す
     * （できなければ false。$legacy はそのまま残る）。日付・世代・時刻（mtime）・権限は元のまま
     */
    public static function convertLegacy($legacy)
    {
        $parsed = self::parse(basename($legacy));
        if (!$parsed || !$parsed['legacy']) {
            return false;
        }
        $name = self::name($parsed['type'], $parsed['date'], $parsed['generation'], EvoGuardedFile::token());
        return EvoGuardedFile::replace($legacy, $name, function ($file) use ($parsed) {
            $same = self::parse($file);
            return $same && !$same['legacy'] && $same['type'] === $parsed['type']
                && $same['date'] === $parsed['date'] && $same['generation'] === $parsed['generation'];
        });
    }
}
