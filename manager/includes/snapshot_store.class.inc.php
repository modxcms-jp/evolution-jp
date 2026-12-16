<?php

/**
 * スナップショット（サーバーの保存先に置くダンプ）の置き場所・保護の .htaccess・名前・ファイルの形・一覧・世代を受け持つ。
 * 保存先の決め方（dir()）は、このクラスが持つ。
 *
 * スナップショットの名前（一覧に出す名前。.sql で終わる）と、保存先のファイルの名前は別。
 * 作るファイルは「<名前から .sql を除いたもの>.<乱数>.php」で、先頭に GUARD の行を置く
 * （URL で開かれても PHP として何も出さずに終わり、名前も推測できない。.htaccess に頼らない）。
 * 以前の形（名前のとおりの .sql。GUARD の行なし）も、一覧・復元・ダウンロード・世代の削除の対象にする。
 * 名前とファイルの対応は files()・path()、GUARD の行の付け外しは seal()・open()・skipGuard() だけが行う
 */
class EvoSnapshotStore
{
    const AUTO_NAME_PATTERN = '/\A\d{4}-\d{2}-\d{2}-\d{6}-[0-9A-Za-z._-]+\.sql\z/';
    const FILE_NAME_PATTERN = '/\A[0-9A-Za-z][0-9A-Za-z._-]*\.sql\z/';
    const PRE_RESTORE_PREFIX = 'pre-restore-';
    const KEEP = 10;
    const PRE_RESTORE_KEEP = 3;
    // 作るファイルの先頭の行。PHP として開かれたら、何も出さずに終わる。
    // __halt_compiler() は、続き（ダンプ）を PHP として読ませない（ダンプの中の <?xml や壊れた <?php で構文エラーにしない）
    const GUARD = "<?php __halt_compiler(); ?>\n";
    // 作るファイルの名前（<名前から .sql を除いたもの>.<乱数 16 バイトの 16 進（小文字）>.php）。
    // ファイルの名前がこの形かは、この式だけで判定する（displayName()・isStoredName()）
    const STORED_NAME_PATTERN = '/\A(.+)\.[0-9a-f]{32}\.php\z/';
    const HTACCESS = "<IfModule mod_authz_core.c>\n    Require all denied\n</IfModule>\n<IfModule !mod_authz_core.c>\n    Order deny,allow\n    Deny from all\n</IfModule>\n";
    const DEFAULT_DIR = 'temp/backup/';
    // 以前の置き場所。保存先にはしないが、残った控えを読ませないよう、守る場所の一覧には入れる
    const LEGACY_DIR = 'assets/backup/';
    // 保存先が使えないわけ（problem() の戻り値）
    const OUTSIDE = 'outside';
    const SHARED = 'shared';
    const UNWRITABLE = 'unwritable';
    // 保存先に置いてよいもの（これ以外があるフォルダは、スナップショット専用でないとみなす）
    const OWN_ENTRY_PATTERN = '/\A(?:\.htaccess|index\.html|.+\.sql|dump.+|.+\.tmp)\z/i';

    private $configured;
    private $rbBaseDir;

    /**
     * @param string|null $configured snapshot_path の値。null ならグローバル設定から読む（保存の前の値を確かめるときに渡す）
     * @param string|null $rbBaseDir rb_base_dir の値。null ならグローバル設定から読む
     *                               （設定を読み込んでいないアップデーターの中でも CLI と同じ判定にするため、マイグレーションが DB の値を渡す）
     */
    public function __construct($configured = null, $rbBaseDir = null)
    {
        $this->configured = $configured;
        $this->rbBaseDir = $rbBaseDir;
    }

    /**
     * snapshot_path の値を保存の形にそろえる（前後の空白を除き、空なら既定値、
     * サイトのフォルダの下の絶対パスと相対パスは [(base_path)] の書き方、末尾に /）。
     * 保存（グローバル設定）と読むとき（dir()）が同じ規則を使う
     */
    public static function normalizeValue($value)
    {
        $value = trim(str_replace('\\', '/', (string)$value));
        if ($value === '') {
            return '[(base_path)]' . self::DEFAULT_DIR;
        }
        $base = str_replace('\\', '/', MODX_BASE_PATH);
        if (strpos($value, $base) === 0) {
            $value = '[(base_path)]' . substr($value, strlen($base));
        } elseif (strpos($value, '[(base_path)]') !== 0 && !self::isAbsolute($value)) {
            $value = '[(base_path)]' . ltrim($value, '/');
        }
        return rtrim($value, '/') . '/';
    }

    /**
     * 保存先の絶対パス（末尾に /）。値の解き方は normalizeValue() のとおり（相対パスはサイトのフォルダから。
     * CLI と管理画面で同じ場所になる）。使えるかは problem() で確かめる。使えない値でも、別の場所に切り替えない
     */
    public function dir()
    {
        $value = self::normalizeValue($this->configured ?? (string)evo()->config('snapshot_path', ''));
        return str_replace('[(base_path)]', str_replace('\\', '/', MODX_BASE_PATH), $value);
    }

    /**
     * 保存先が使えないわけ。使えれば ''。
     * OUTSIDE: サイトのフォルダの外か、サイトのフォルダそのもの。
     * SHARED: スナップショット以外のファイルがあり、保護の .htaccess も無いフォルダ（manager/・assets/ などに .htaccess を置かせない）。
     * UNWRITABLE: 無くて作れない、または書き込めない
     */
    public function problem()
    {
        $base = realpath(MODX_BASE_PATH);
        if ($base === false) {
            return self::OUTSIDE;
        }
        $base = rtrim(str_replace('\\', '/', $base), '/') . '/';

        // 在る親までを実パスにし、無い残りをつなぐ（. や .. を含む残りは外とみなす）
        $segments = explode('/', rtrim($this->dir(), '/'));
        $rest = [];
        while ($segments && !file_exists(self::joinPath($segments))) {
            $segment = array_pop($segments);
            if ($segment === '..' || $segment === '.' || $segment === '' || !$segments) {
                return self::OUTSIDE;
            }
            array_unshift($rest, $segment);
        }
        $existing = realpath(self::joinPath($segments));
        if ($existing === false) {
            return self::OUTSIDE;
        }
        $real = rtrim(str_replace('\\', '/', $existing), '/') . '/' . ($rest ? implode('/', $rest) . '/' : '');
        if ($real === $base || strpos($real, $base) !== 0) {
            return self::OUTSIDE;
        }
        if (!$rest && is_dir($existing) && !self::isDedicated($existing)) {
            return self::SHARED;
        }
        // 管理画面・テンプレート・ファイルピッカーの置き場所と、その中や親には置かない（保護の .htaccess で表から見えなくなるため）
        foreach ($this->siteDirs($base) as $siteDir) {
            if (strpos($real, $siteDir) === 0 || strpos($siteDir, $real) === 0) {
                return self::SHARED;
            }
        }
        if (!is_dir($existing) || !is_writable($existing)) {
            return self::UNWRITABLE;
        }
        return '';
    }

    // 区切りを / でつなぐ。ルート（'' と Windows のドライブ名だけ）は / を付ける（C: はそのドライブの作業フォルダを指すため）
    private static function joinPath(array $segments)
    {
        $path = implode('/', $segments);
        return ($path === '' || preg_match('@\A[A-Za-z]:\z@', $path)) ? $path . '/' : $path;
    }

    // 表から読まれるサイトの置き場所の実パス（末尾に /）。サイトのフォルダそのものは含めない
    private function siteDirs($base)
    {
        $dirs = [
            MODX_MANAGER_PATH,
            MODX_BASE_PATH . 'assets/templates/',
            str_replace('[(base_path)]', MODX_BASE_PATH, (string)($this->rbBaseDir ?? evo()->config('rb_base_dir', ''))),
        ];
        $result = [];
        foreach ($dirs as $dir) {
            $real = $dir !== '' ? realpath($dir) : false;
            if ($real === false) {
                continue;
            }
            $real = rtrim(str_replace('\\', '/', $real), '/') . '/';
            if ($real !== $base) {
                $result[] = $real;
            }
        }
        return $result;
    }

    // 読ませない .htaccess（今の書き方か古い書き方）があるか、スナップショットのものしか無いフォルダか
    private static function isDedicated($dir)
    {
        $htaccess = $dir . '/.htaccess';
        if (is_file($htaccess)) {
            // 一部のファイルにしか効かないブロック（<Files> など）の中の拒否は数えない
            $current = (string)preg_replace('@<(Files|FilesMatch|If|ElseIf|Else|Location|LocationMatch|Directory|DirectoryMatch)\b.*?</\1>@is', '', (string)file_get_contents($htaccess));
            if (stripos($current, 'require all denied') !== false || stripos($current, 'deny from all') !== false) {
                return true;
            }
        }
        $entries = scandir($dir);
        if ($entries === false) {
            return false;
        }
        foreach ($entries as $entry) {
            if ($entry === '.' || $entry === '..') {
                continue;
            }
            // 読ませない .htaccess は上で受け付けた。ここに残る .htaccess は拒否の無いもの（守れないので断る）
            if ($entry === '.htaccess' || is_dir($dir . '/' . $entry)
                || (!preg_match(self::OWN_ENTRY_PATTERN, $entry) && !self::isStoredName($entry))) {
                return false;
            }
        }
        return true;
    }

    // 絶対パスか（Windows ではドライブ名から始まるものも）
    private static function isAbsolute($path)
    {
        if (strpos($path, '/') === 0) {
            return true;
        }
        return DIRECTORY_SEPARATOR === '\\' && preg_match('@\A[A-Za-z]:/@', $path) === 1;
    }

    /**
     * 保存先を作り、保護の .htaccess を置く。使えなければ false を返し、システムログに残す（別の場所には切り替えない）
     */
    public function ensureDir()
    {
        $problem = $this->problem();
        $dir = $this->dir();
        if ($problem === '' && !is_dir($dir) && !mkdir($dir, 0755, true) && !is_dir($dir)) {
            $problem = self::UNWRITABLE;
        }
        if ($problem === '' && !is_writable($dir)) {
            $problem = self::UNWRITABLE;
        }
        if ($problem === '' && !self::protect($dir)) {
            $problem = self::UNWRITABLE;
        }
        if ($problem !== '') {
            evo()->logEvent(0, 3, "The snapshot directory {$dir} cannot be used ({$problem}).", 'Snapshot', [
                'snapshot_path' => $dir,
                'problem' => $problem,
            ]);
            return false;
        }
        return true;
    }

    /**
     * 保護の .htaccess（無いか、古い書き方のときだけ書く）と、空の index.html（無いときだけ。
     * .htaccess が効かないサーバーで、ファイルの一覧を見せない）を置く。
     * DB の設定を読めないインストーラーからも呼ぶので、置き場所は引数で受ける
     */
    public static function protect($dir)
    {
        $dir = rtrim($dir, '/') . '/';
        $index = $dir . 'index.html';
        if (!is_file($index) && file_put_contents($index, '') === false) {
            return false;
        }
        $htaccess = $dir . '.htaccess';
        if (is_file($htaccess)) {
            $current = file_get_contents($htaccess);
            if ($current === false) {
                return false;
            }
            if (!self::isLegacyHtaccess($current)) {
                return true;
            }
        }
        if (file_put_contents($htaccess, self::HTACCESS) === false) {
            // 書き込めなくても、保護の .htaccess が既に在れば保存先は使える
            return is_file($htaccess);
        }
        return true;
    }

    /**
     * 既定の保存先（snapshot_path が無いとき）。インストーラーとグローバル設定の保存が作る
     */
    public static function defaultDir()
    {
        return MODX_BASE_PATH . self::DEFAULT_DIR;
    }

    public function autoFilename($prefix = '')
    {
        return sprintf(
            '%s%s-%s.sql',
            $prefix,
            date('Y-m-d-His', request_time()),
            preg_replace('/[^0-9A-Za-z._-]/', '-', (string)(evo()->getVersionData('version') ?: 'unknown'))
        );
    }

    /**
     * 利用者が付けた名前の末尾を .sql にそろえる（大文字小文字を問わず .sql で終われば .sql に直し、無ければ足す）。
     * 空ならそのまま（自動の名前になる）
     */
    public function normalizeName($name)
    {
        $name = (string) $name;
        if ($name === '') {
            return '';
        }
        if (preg_match('/\.sql\z/i', $name)) {
            return substr($name, 0, -4) . '.sql';
        }
        return $name . '.sql';
    }

    public function isValidFilename($name)
    {
        return is_string($name) && preg_match(self::FILE_NAME_PATTERN, $name) === 1;
    }

    /**
     * スナップショットの名前から、保存先に作るファイルの名前を作る（呼ぶたびに乱数が変わる）
     */
    public static function storedName($name)
    {
        return preg_replace('/\.sql\z/i', '', (string) $name) . '.' . bin2hex(random_bytes(16)) . '.php';
    }

    /**
     * 今の形（乱数つきの .php）で保存したファイルの名前か
     */
    public static function isStoredName($file)
    {
        return preg_match(self::STORED_NAME_PATTERN, (string) $file) === 1;
    }

    /**
     * 保存先のファイルの名前から、スナップショットの名前を得る。以前の形（.sql）はファイルの名前のまま
     */
    public static function displayName($file)
    {
        if (preg_match(self::STORED_NAME_PATTERN, (string) $file, $m)) {
            return $m[1] . '.sql';
        }
        return (string) $file;
    }

    /**
     * ダンプのファイル $dump の先頭に GUARD の行を足して $path に置き、$dump を消す。
     * 失敗したときは $path に中途半端なものを残さない（$dump は残る）
     */
    public static function seal($dump, $path)
    {
        $in = is_file($dump) ? fopen($dump, 'rb') : false;
        if ($in === false) {
            return false;
        }
        clearstatcache(true, $dump);
        $ok = self::writeGuarded($in, filesize($dump), $path);
        fclose($in);
        if (!$ok) {
            return false;
        }
        unlink($dump);
        return true;
    }

    // $in の今の位置から終わりまで（$bytes バイト）を、GUARD の行のあとに続けて $path に置く。
    // $mtime を渡すと、ファイルの時刻をそれに合わせる。失敗したときは $path に中途半端なものを残さない
    private static function writeGuarded($in, $bytes, $path, $mtime = null)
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
     * 以前の形のスナップショット（名前のとおりの .sql）のファイル $legacy を、同じフォルダの今の形のファイルに
     * 置き換え、そのパスを返す（できなければ false。$legacy はそのまま残る）。
     * 一覧に出る名前・時刻（mtime）・権限は元のファイルのまま。ダンプはストリームで写す（メモリに読まない）。
     * 先頭に GUARD の行のある .sql は、その行を二重にしない。
     * 前の回が、今の形のファイルを置いたあと $legacy を消す前に止まっていたとき（同じ名前・大きさ・時刻で、本文も同じ）は、写し直さずに $legacy だけを消す
     */
    public static function convertLegacyFile($legacy)
    {
        $name = basename($legacy);
        if (!is_file($legacy) || is_link($legacy) || !preg_match('/\.sql\z/', $name)) {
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
            if (!self::isStoredName($file) || self::displayName($file) !== $name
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
            $path = $dir . self::storedName($name);
            if (!self::writeGuarded($in, $bytes, $path, $mtime)) {
                fclose($in);
                return false;
            }
            @chmod($path, fileperms($legacy) & 0777);
            $created = true;
        }
        fclose($in);
        if (!@unlink($legacy)) {
            // 同じ名前のスナップショットを 2 つにしない（この回に置いたファイルだけを消して、元の状態に戻す）
            if ($created) {
                @unlink($path);
            }
            return false;
        }
        return $path;
    }

    /**
     * 保存先に残る、以前の形のスナップショットのファイルの名前（新しい順）。
     * 保存先が使えないとき（サイトの外・スナップショット専用でないフォルダ）は空
     */
    public function legacyFiles()
    {
        $files = [];
        foreach ($this->files() as $file) {
            if (!self::isStoredName($file['file'])) {
                $files[] = $file['file'];
            }
        }
        return $files;
    }

    /**
     * $stream を、ダンプの本文の先頭（GUARD の行があればその次、無ければファイルの先頭）へ動かす。
     * 行末は CRLF でもよい（FTP のテキスト転送を通ったファイル）。動かせなければ false
     */
    public static function skipGuard($stream)
    {
        if (!rewind($stream)) {
            return false;
        }
        // GUARD の行と CRLF までを読む（長い行の全部は読まない）
        $line = fgets($stream, strlen(self::GUARD) + 2);
        if ($line !== false && rtrim($line, "\r\n") === rtrim(self::GUARD, "\n")) {
            return true;
        }
        return rewind($stream);
    }

    /**
     * ダンプのファイルを開き、本文の先頭に合わせて返す（開けなければ false）。
     * スナップショットのどちらの形も、それ以外のダンプ（アップロード・CLI に渡したファイル）も、これで読む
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
     * $name のスナップショットを保存先に書き、そのファイルの絶対パスを返す（書けなければ false）。
     * $writer は callable($path): bool で、ダンプを $path に書く。$writer が true を返して何も書かなかったとき
     * （書くものが無い）は、ファイルを作らずに '' を返す。
     * 書く前から在った同じ名前のスナップショット（以前の形のものも）は、書けたあとに消す（同じ名前で作ると上書きになる）
     */
    public function save($name, callable $writer)
    {
        $dir = $this->dir();
        $file = self::storedName($name);
        $dump = $dir . $file . '.dump.tmp';
        self::removeAtShutdown($dump);
        $previous = $this->filesNamed($name);
        $written = (bool) call_user_func($writer, $dump);
        if ($written && !is_file($dump)) {
            return '';
        }
        if (!$written || !self::seal($dump, $dir . $file)) {
            if (is_file($dump)) {
                @unlink($dump);
            }
            return false;
        }
        foreach ($previous as $existing) {
            @unlink($dir . $existing['file']);
        }
        return $dir . $file;
    }

    // 途中で止まったとき（書き手の exit など）に、一時ファイルを残さない
    private static function removeAtShutdown($tmp)
    {
        register_shutdown_function(function () use ($tmp) {
            if (is_file($tmp)) {
                @unlink($tmp);
            }
        });
    }

    // $name のスナップショットのファイル（files() の形。新しい順）。以前の形と今の形の両方が在れば 2 つ
    private function filesNamed($name)
    {
        return array_values(array_filter($this->files(), function ($file) use ($name) {
            return $file['name'] === $name;
        }));
    }

    /**
     * $name のスナップショットのファイルの絶対パス（無ければ false）
     */
    public function path($name)
    {
        // 既存のファイルを読むので、作るときの規則より緩くする（日本語や空白を含む名前も通す）
        if (!is_string($name) || $name === '' || $name !== basename(str_replace('\\', '/', $name))
            || strpos($name, '..') !== false || strpos($name, "\0") !== false
            || !preg_match('/\.sql\z/i', $name)) {
            return false;
        }
        $found = $this->filesNamed($name);
        if (!$found) {
            return false;
        }
        $file = $found[0]['file'];
        $dir = realpath($this->dir());
        $path = realpath($this->dir() . $file);
        if ($dir === false || $path === false || !is_file($path)) {
            return false;
        }
        $dir = rtrim(str_replace('\\', '/', $dir), '/') . '/';
        if (strpos(str_replace('\\', '/', $path), $dir) !== 0) {
            return false;
        }
        return $path;
    }

    /**
     * スナップショットの一覧（新しい順）。name は一覧に出す名前、file は保存先のファイルの名前。
     * 同じ名前が 2 つあるとき（以前の形と今の形）は、新しいほうが先
     */
    public function files()
    {
        if (!in_array($this->problem(), ['', self::UNWRITABLE], true)) {
            return [];
        }
        $legacy = glob($this->dir() . '*.sql');
        $stored = glob($this->dir() . '*.php');
        if ($legacy === false || $stored === false) {
            return [];
        }
        $files = [];
        foreach (array_merge($legacy, $stored) as $path) {
            $file = basename($path);
            if (!is_file($path) || (substr($file, -4) === '.php' && !self::isStoredName($file))) {
                continue;
            }
            $files[] = [
                'name'  => self::displayName($file),
                'file'  => $file,
                'size'  => (int)filesize($path),
                'mtime' => (int)filemtime($path),
            ];
        }
        usort($files, function ($a, $b) {
            if ($a['mtime'] !== $b['mtime']) {
                return $b['mtime'] - $a['mtime'];
            }
            return strcmp($b['name'], $a['name']);
        });
        return $files;
    }

    public function prune($max = self::KEEP)
    {
        $max = max(1, (int)$max);
        $auto = [];
        $preRestore = [];
        foreach ($this->files() as $file) {
            if (strpos($file['name'], self::PRE_RESTORE_PREFIX) === 0) {
                $name = substr($file['name'], strlen(self::PRE_RESTORE_PREFIX));
                if (preg_match(self::AUTO_NAME_PATTERN, $name)) {
                    $preRestore[] = $file;
                }
                continue;
            }
            if (preg_match(self::AUTO_NAME_PATTERN, $file['name'])) {
                $auto[] = $file;
            }
        }

        // files() は新しい順。上限から溢れた古いものを消す
        $targets = array_merge(
            array_slice($auto, $max),
            array_slice($preRestore, self::PRE_RESTORE_KEEP)
        );
        $removed = [];
        foreach ($targets as $file) {
            if (@unlink($this->dir() . $file['file'])) {
                $removed[] = $file['file'];
            }
        }
        return $removed;
    }

    /**
     * 自動の名前のスナップショットの数と、それ以外（名前付き・復元の前の控え）の数
     */
    public function counts()
    {
        $auto = 0;
        $other = 0;
        foreach ($this->files() as $file) {
            if (preg_match(self::AUTO_NAME_PATTERN, $file['name'])) {
                $auto++;
            } else {
                $other++;
            }
        }
        return ['auto' => $auto, 'other' => $other];
    }

    /**
     * 読ませない置き場所（今の保存先・既定の保存先・以前の置き場所）。存在しない場所も含む。
     * ファイルブラウザーの守る場所の一覧が使う
     */
    public function guardedDirs()
    {
        $dirs = [self::defaultDir(), MODX_BASE_PATH . self::LEGACY_DIR];
        // 使えない値（サイトの親・content/ など）は守る場所に入れない（サイトの置き場所ごと守ってしまうため）
        if (in_array($this->problem(), ['', self::UNWRITABLE], true)) {
            array_unshift($dirs, $this->dir());
        }
        return array_values(array_unique($dirs));
    }

    /**
     * バインドで読ませない置き場所（guardedDirs()）の実パスの一覧。
     * 小文字にそろえ、末尾に / を付けて返す。存在しない場所は含めない。
     */
    public function denyDirs()
    {
        $dirs = $this->guardedDirs();

        // 設定を広く誤っても、サイトのルート・assets/・assets/templates/ やその親は一覧に入れない
        $keep = [];
        foreach ([MODX_BASE_PATH, MODX_BASE_PATH . 'assets', MODX_BASE_PATH . 'assets/templates'] as $dir) {
            $real_dir = realpath($dir);
            if ($real_dir !== false) {
                $keep[] = strtolower(rtrim(str_replace('\\', '/', $real_dir), '/')) . '/';
            }
        }

        $result = [];
        foreach ($dirs as $dir) {
            $real_dir = realpath(str_replace('\\', '/', $dir));
            if ($real_dir === false || !is_dir($real_dir)) {
                continue;
            }
            $deny = strtolower(rtrim(str_replace('\\', '/', $real_dir), '/')) . '/';
            foreach ($keep as $protected) {
                if (strpos($protected, $deny) === 0) {
                    continue 2;
                }
            }
            $result[] = $deny;
        }

        return array_values(array_unique($result));
    }

    private static function isLegacyHtaccess($content)
    {
        $lines = array_filter(array_map('trim', explode("\n", strtolower($content))));
        return array_values($lines) === ['order deny,allow', 'deny from all'];
    }
}
