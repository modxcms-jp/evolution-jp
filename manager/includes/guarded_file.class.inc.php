<?php

/**
 * Web から開ける場所に置く、秘密を含みうるファイルの形（assets/docs/file-storage.md の決まり 5）。
 * 先頭に GUARD の行を置いた .php にし、名前に乱数（token()）を入れる。URL で開かれても PHP として何も出さずに終わり、
 * PHP として動かないサーバーでも名前を推測できない。.htaccess に頼らない。
 * DB のスナップショット（EvoSnapshotStore）とログ（EvoLogFile）が使う。名前の決まりは、それぞれのクラスが持つ
 */
class EvoGuardedFile
{
    // ファイルの先頭の行。PHP として開かれたら、何も出さずに終わる。
    // __halt_compiler() は、続きを PHP として読ませない（中身の <?xml や壊れた <?php で構文エラーにしない）
    const GUARD = "<?php __halt_compiler(); ?>\n";
    // 名前に入れる乱数（16 バイトの 16 進。小文字）の正規表現
    const TOKEN = '[0-9a-f]{32}';

    public static function token()
    {
        return bin2hex(random_bytes(16));
    }

    /**
     * 1 行が GUARD の行か。行末は CRLF でもよい（FTP のテキスト転送を通ったファイル）
     */
    public static function isGuardLine($line)
    {
        return rtrim((string) $line, "\r\n") === rtrim(self::GUARD, "\n");
    }

    /**
     * $stream を、本文の先頭（GUARD の行があればその次、無ければファイルの先頭）へ動かす。動かせなければ false
     */
    public static function skipGuard($stream)
    {
        if (!rewind($stream)) {
            return false;
        }
        // GUARD の行と CRLF までを読む（長い行の全部は読まない）
        $line = fgets($stream, strlen(self::GUARD) + 2);
        if ($line !== false && self::isGuardLine($line)) {
            return true;
        }
        return rewind($stream);
    }

    /**
     * ファイルを開き、本文の先頭に合わせて返す（開けなければ false）。GUARD の行のあるファイルも、無いファイルも読める
     */
    public static function open($path)
    {
        $stream = is_readable($path) ? fopen($path, 'rb') : false;
        if ($stream === false) {
            return false;
        }
        if (!self::skipGuard($stream)) {
            fclose($stream);
            return false;
        }
        return $stream;
    }

    /**
     * 追記するファイル $path の終わりに $data を足す。空のファイル（無ければ作る）には、先に GUARD の行を書く。
     * ファイルの鍵を取ってから大きさを見るので、同時に書いても GUARD の行は 1 回だけで、書いたものは混ざらない
     */
    public static function append($path, $data)
    {
        $handle = @fopen($path, 'ab');
        if ($handle === false) {
            return false;
        }
        if (!flock($handle, LOCK_EX)) {
            fclose($handle);
            return false;
        }
        $stat = fstat($handle);
        if ($stat !== false && $stat['size'] === 0) {
            $data = self::GUARD . $data;
        }
        // 書けなかったとき（空きが無いなど）は戻り値で知らせる。PHP の Notice は出さない
        $ok = $stat !== false && @fwrite($handle, $data) === strlen($data);
        flock($handle, LOCK_UN);
        return fclose($handle) && $ok;
    }

    /**
     * $in の今の位置から終わりまで（$bytes バイト）を、GUARD の行のあとに続けて $path に置く。
     * $mtime を渡すと、ファイルの時刻をそれに合わせる。失敗したときは $path に中途半端なものを残さない
     */
    public static function write($in, $bytes, $path, $mtime = null)
    {
        $tmp = $path . '.seal.tmp';
        self::removeAtShutdown($tmp);
        $out = fopen($tmp, 'wb');
        if ($out === false) {
            return false;
        }
        $ok = fwrite($out, self::GUARD) === strlen(self::GUARD)
            && stream_copy_to_stream($in, $out) === $bytes;
        $ok = fclose($out) && $ok;
        if ($ok && $mtime !== null) {
            $ok = touch($tmp, $mtime);
        }
        if (!$ok || !rename($tmp, $path)) {
            @unlink($tmp);
            return false;
        }
        return true;
    }

    /**
     * $stream の今の位置から終わりまでのハッシュ。読めなければ false
     */
    private static function bodyHash($stream)
    {
        $context = hash_init('sha256');
        while (!feof($stream)) {
            $chunk = fread($stream, 1048576);
            if ($chunk === false) {
                return false;
            }
            hash_update($context, $chunk);
        }
        return hash_final($context);
    }

    /**
     * GUARD の行の無いファイル $legacy を、同じフォルダの GUARD の行つきのファイルに置き換え、そのパスを返す
     * （できなければ false。$legacy はそのまま残る）。時刻（mtime）・権限は元のファイルのまま。ストリームで写す（メモリに読まない）。
     * 先頭に GUARD の行のある $legacy は、その行を二重にしない。
     * $name は置くファイルの名前、$isSame は callable($file): bool で、$legacy を置き換えたファイルの名前かを返す。
     * 前の回が、ファイルを置いたあと $legacy を消す前に止まっていたとき（$isSame が true で、大きさ・時刻・本文が合うファイルが在る）は、
     * 写し直さずに $legacy だけを消す
     */
    public static function replace($legacy, $name, callable $isSame)
    {
        if (!is_file($legacy) || is_link($legacy)) {
            return false;
        }
        $in = self::open($legacy);
        if ($in === false) {
            return false;
        }
        clearstatcache(true, $legacy);
        $bytes = filesize($legacy) - ftell($in);
        $mtime = filemtime($legacy);
        $dir = dirname($legacy) . '/';

        $path = '';
        $created = false;
        $legacyHash = null;
        foreach (scandir($dir) ?: [] as $file) {
            if (!$isSame($file) || !is_file($dir . $file)
                || filesize($dir . $file) !== $bytes + strlen(self::GUARD) || filemtime($dir . $file) !== $mtime) {
                continue;
            }
            // 大きさと時刻が同じでも中身が違うことがあるので、本文で確かめてから元を消す
            if ($legacyHash === null) {
                $offset = ftell($in);
                $legacyHash = self::bodyHash($in);
                fseek($in, $offset);
            }
            $stored = self::open($dir . $file);
            if ($stored === false) {
                continue;
            }
            $same = $legacyHash !== false && self::bodyHash($stored) === $legacyHash;
            fclose($stored);
            if ($same) {
                $path = $dir . $file;
                break;
            }
        }
        if ($path === '') {
            $path = $dir . $name;
            if (!self::write($in, $bytes, $path, $mtime)) {
                fclose($in);
                return false;
            }
            @chmod($path, fileperms($legacy) & 0777);
            $created = true;
        }
        fclose($in);
        if (!@unlink($legacy)) {
            // 同じ中身のファイルを 2 つにしない（この回に置いたファイルだけを消して、元の状態に戻す）
            if ($created) {
                @unlink($path);
            }
            return false;
        }
        return $path;
    }

    /**
     * 途中で止まったとき（書き手の exit など）に、一時ファイルを残さない
     */
    public static function removeAtShutdown($tmp)
    {
        register_shutdown_function(function () use ($tmp) {
            if (is_file($tmp)) {
                @unlink($tmp);
            }
        });
    }
}
