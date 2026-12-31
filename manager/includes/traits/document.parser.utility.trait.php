<?php

trait DocumentParserUtilityTrait
{
    public function join($delim = ',', $array = [], $prefix = '')
    {
        foreach ($array as $i => $v) {
            $array[$i] = $prefix . trim($v);
        }
        return implode($delim, $array);
    }

    public function getMicroTime()
    {
        [$usec, $sec] = explode(' ', microtime());
        return ((float)$usec + (float)$sec);
    }

    # Returns true if parser is executed in backend (manager) mode
    function isBackend()
    {
        return defined('IN_MANAGER_MODE') && IN_MANAGER_MODE == 'true';
    }

    # Returns true if parser is executed in frontend mode
    function isFrontend()
    {
        return !(defined('IN_MANAGER_MODE') && IN_MANAGER_MODE == 'true');
    }

    public function toDateFormat($timestamp = 0, $mode = '')
    {
        switch ($this->config('datetime_format', 'YYYY/mm/dd')) {
            case 'YYYY/mm/dd':
                $dateFormat = '%Y/%m/%d';
                break;
            case 'dd-mm-YYYY':
                $dateFormat = '%d-%m-%Y';
                break;
            case 'mm/dd/YYYY':
                $dateFormat = '%m/%d/%Y';
                break;
            default:
                $dateFormat = '%Y/%m/%d';
        }

        // 書式だけを返すときは $timestamp を見ない
        if ($mode == 'formatOnly') {
            return $dateFormat;
        }

        if ($timestamp === null || $timestamp === '') {
            return '';
        }

        if (!is_numeric($timestamp)) {
            $timestamp = trim((string)$timestamp);
        }

        if ($timestamp === '' || ($timestamp == 0 && $mode === '')) {
            return '';
        }

        $timestamp = (int)$timestamp;

        if (empty($mode)) {
            return $this->mb_strftime($dateFormat . " %H:%M:%S", $timestamp);
        }
        if ($mode == 'dateOnly') {
            return $this->mb_strftime($dateFormat, $timestamp);
        }
        return '';
    }

    public function toTimeStamp($str, $default = '')
    {
        if ($str === null || $str === '') {
            return $default;
        }

        if (!is_numeric($str)) {
            $str = trim((string)$str);
        }

        if ($str === '') {
            return $default;
        }
        if (preg_match('@^[0-9]+$@', $str)) {
            return $str;
        }

        // 日付のあとは、空白 1 つと「時[:分[:秒]]」（各 1〜2 桁）だけを受け付け、ほかは解釈できない日付にする
        $time = '(?: (?<H>[0-9]{1,2})(?::(?<M>[0-9]{1,2})(?::(?<S>[0-9]{1,2}))?)?)?';
        switch ($this->config('datetime_format', 'YYYY/mm/dd')) {
            case 'YYYY/mm/dd':
                $date = '(?<Y>[0-9]{4})/(?<m>[0-9]{2})/(?<d>[0-9]{2})';
                break;
            case 'dd-mm-YYYY':
                $date = '(?<d>[0-9]{2})-(?<m>[0-9]{2})-(?<Y>[0-9]{4})';
                break;
            case 'mm/dd/YYYY':
                $date = '(?<m>[0-9]{2})/(?<d>[0-9]{2})/(?<Y>[0-9]{4})';
                break;
            default:
                return $default;
        }
        if (!preg_match("@^{$date}{$time}$@D", $str, $match)) {
            return '';
        }
        // 時刻を省いた入力は 0 時 0 分 0 秒
        [$Y, $m, $d, $H, $M, $S] = [(int)$match['Y'], (int)$match['m'], (int)$match['d'], (int)($match['H'] ?? 0), (int)($match['M'] ?? 0), (int)($match['S'] ?? 0)];
        // 存在しない月日・時刻（13 月、2 月 30 日、25 時など）は、mktime() に繰り上げさせず解釈できない日付にする
        if (!checkdate($m, $d, $Y) || $H > 23 || $M > 59 || $S > 59) {
            return '';
        }
        $timeStamp = mktime($H, $M, $S, $m, $d, $Y);
        // 32bit の PHP は、表せない日時（1901〜2038 年の外）で false を返す。0（空）と区別できるよう解釈できない日付にする
        return $timeStamp === false ? '' : $timeStamp;
    }

    /**
     * 日付の入力を、DB の日時の列（signed int）に入れるタイムスタンプにする。保存の前の確かめは、すべてこれで行う。
     * 空（空白だけを含む）は 0、解釈できない日付（toTimeStamp() が空文字を返すもの）と、
     * 列に入らない日時（1901〜2038 年の外）は null を返す。整数と整数の文字列（負を含む。保存済みの時刻）は
     * そのまま、範囲だけを確かめる（dateInputValue() と同じ見分け方）
     *
     * @param mixed $value 入力欄の文字列、または保存済みの時刻
     */
    public function parseDateInput($value): ?int
    {
        if (is_int($value)) {
            $timestamp = $value;
        } else {
            if ($value === null) {
                return 0;
            }
            if (!is_scalar($value)) {
                return null;
            }
            $value = trim((string)$value);
            if ($value === '') {
                return 0;
            }
            if (preg_match('/^-?[0-9]+$/', $value)) {
                // 整数に収まらない桁（32bit の PHP では 11 桁など）は、(int) で上限に丸めず解釈できない値にする
                $timestamp = $value + 0;
                if (!is_int($timestamp)) {
                    return null;
                }
            } else {
                $timestamp = $this->toTimeStamp($value);
                if ($timestamp === '') {
                    return null;
                }
                $timestamp = (int)$timestamp;
            }
        }
        if ($timestamp < -2147483648 || 2147483647 < $timestamp) {
            return null;
        }
        return $timestamp;
    }

    public function mb_strftime($format = '%Y/%m/%d', $timestamp = '')
    {
        global $_lc;

        if (stripos($format, '%a') !== false) {
            $this->loadLexicon('locale');
        }

        if (isset($_lc['days.short'])) {
            $a = explode(',', $_lc['days.short']);
        } else {
            $a = explode(',', 'Sun, Mon, Tue, Wed, Thu, Fri, Sat');
        }
        if (isset($_lc['days.wide'])) {
            $A = explode(',', $_lc['days.wide']);
        } else {
            $A = explode(',', 'Sunday,Monday,Tuesday,Wednesday,Thursday,Friday,Saturday');
        }

        if ($timestamp === '') {
            return '';
        }

        $date = new DateTime();
        $date->setTimestamp($timestamp);

        $w = $date->format('w');
        $ampm = ($date->format('H') < 12) ? 'am' : 'pm';
        $p = ['am' => 'AM', 'pm' => 'PM'];
        $P = ['am' => 'am', 'pm' => 'pm'];

        if (strpos(PHP_OS, 'WIN') === 0) {
            $format = str_replace('%-', '%#', $format);
        }

        $replacements = [
            '%a' => $a[$w],
            '%A' => $A[$w],
            '%p' => $p[$ampm],
            '%P' => $P[$ampm],
            '%Y' => $date->format('Y'),
            '%y' => $date->format('y'),
            '%m' => $date->format('m'),
            '%B' => $date->format('F'),
            '%b' => $date->format('M'),
            '%d' => $date->format('d'),
            '%e' => $date->format('j'),
            '%H' => $date->format('H'),
            '%I' => $date->format('h'),
            '%M' => $date->format('i'),
            '%S' => $date->format('s'),
            '%w' => $date->format('w'),
            '%j' => $date->format('z'),
            '%U' => $date->format('W'),
            '%W' => $date->format('W'),
            '%C' => floor($date->format('Y') / 100),
            '%u' => $date->format('N'),
            '%V' => $date->format('W'),
            '%z' => $date->format('O'),
            '%Z' => $date->format('T'),
            '%G' => $date->format('o'),
            '%g' => $date->format('y'),
            '%c' => $date->format('c'),
            '%x' => $date->format('Y-m-d'),
            '%X' => $date->format('H:i:s'),
            '%%' => '%',
            '%-m' => $date->format('n'),
            '%-d' => $date->format('j'),
            '%曜' => ['日', '月', '火', '水', '木', '金', '土'][$date->format('w')],
            // 必要に応じて他のフォーマットも追加
        ];

        return strtr($format, $replacements);
    }

    # returns the full table name based on db settings
    public function getFullTableName($tbl)
    {
        return db()->getFullTableName($tbl);
    }

    # returns the virtual relative path to the manager folder
    public function getManagerPath()
    {
        return MODX_BASE_URL . 'manager/';
    }

    # Remove unwanted html tags and snippet, settings and tags
    public function stripTags($html, $allowed = '')
    {
        $t = strip_tags($html, $allowed);
        $t = preg_replace('~\[\*(.*?)\*]~', '', $t); //tv
        $t = preg_replace('~\[\[(.*?)]]~', '', $t); //snippet
        $t = preg_replace('~\[!(.*?)!]~', '', $t); //snippet
        $t = preg_replace('~\[\((.*?)\)]~', '', $t); //settings
        $t = preg_replace('~\[\+(.*?)\+]~', '', $t); //placeholders
        $t = preg_replace('~{{(.*?)}}~', '', $t); //chunks
        return $t;
    }

    public function nicesize($size)
    {
        $size = (float) $size;
        $a = ['B', 'KB', 'MB', 'GB', 'TB', 'PB'];
        $pos = 0;
        while ($size >= 1024) {
            $size /= 1024;
            $pos++;
        }
        return round($size, 2) . ' ' . $a[$pos];
    }

    /*
     * ディレクトリを作る(既にあれば何もしない)
     *
     * 同時に別のリクエストが同じディレクトリを作っても警告を出さない。
     *
     * @param $dir 作るディレクトリ
     * @return bool 使える状態なら true
     */
    protected function ensureDir($dir)
    {
        return is_dir($dir) || @mkdir($dir, 0777, true) || is_dir($dir);
    }

    /*
     * ファイル作成
     *
     * 一時ファイルを作成後、リネームしてファイルを作成する。
     * file_put_contentでファイル作成中に max_execution_time が経過するとファイルを破壊することがあるため。
     * 入力はチェックしないため注意。APIとしての利用は非推奨。
     *
     * @param $filename 保存先のパスとファイル名
     * @param $data     保存内容
     * @return bool
     *
     */
    public function saveToFile($filename, $data)
    {
        if (!$filename) {
            return false;
        }

        $tmp = tempnam(rtrim(MODX_CACHE_PATH, '/'), 'tmp');
        if (is_file($tmp)) {
            chmod($tmp, 0666);
        }

        if (@file_put_contents($tmp, $data, LOCK_EX) && @rename($tmp, $filename)) {
            // OPcache の確認間隔（revalidate_freq）の間は古い版が使われ、basicConfig.php の recent_update が古いままになる
            if (function_exists('opcache_invalidate')) {
                @opcache_invalidate($filename, true);
            }
            return true;
        }
        if (is_file($tmp)) {
            @unlink($tmp);
        }
        return false;
    }

    /*
     * 基準時間の設定
     *
     * 引数がない場合は現在の時間を設定。
     * 次の条件を満たす場合 GET・POST の baseTime が利用される。
     *
     * ・引数がない
     * ・ログイン状態
     * ・GET・POST に baseTime が存在する
     *
     * @param $t 時間(Unixtime or 日付フォーマット)
     * @return bool
     *
     */
    private function setBaseTime($t = '')
    {
        if (!$t) {
            $baseTime = anyv('baseTime', '');
            if (!empty($baseTime) && $this->isLoggedin()) {
                $t = $baseTime;
            } else {
                $this->baseTime = request_time();
                return true;
            }
        }
        if (self::isInt($t, 1)) {
            $this->baseTime = $t;
        } else {
            $tmp = $this->toTimeStamp($t);
            if (empty($tmp)) {
                return false;
            }
            $this->baseTime = $tmp;
        }
        return true;
    }

    //内部サポート用Class
    //※APIとしては提供しない
    //※量が増えたり使い勝手が悪かったら別Class等にするかも
    /*
     * 数値確認
     *
     * @param $param 入力値
     * @param $min   最小値(default:null)
     * @param $max   最大値(default:null)
     * @return bool
     *
     */
    private static function isInt($param, $min = null, $max = null)
    {
        if (!preg_match('/\A[0-9]+\z/', $param)) {
            return false;
        }
        if ($min !== null && preg_match('/\A[0-9]+\z/', $min) && $param < $min) {
            return false;
        }
        if ($max !== null && preg_match('/\A[0-9]+\z/', $max) && $param > $max) {
            return false;
        }
        return true;
    }

    public function htmlspecialchars($str, $flags = ENT_QUOTES | ENT_SUBSTITUTE | ENT_HTML401, $encode = null, $double_encode = true)
    {
        return $this->hsc($str, $flags, $encode, $double_encode);
    }

    public function hsc($str, $flags = ENT_QUOTES | ENT_SUBSTITUTE | ENT_HTML401, $encode = null, $double_encode = true)
    {
        if ($str === null) {
            return '';
        }

        if (is_object($str)) {
            return $str;
        }

        if (is_array($str)) {
            foreach ($str as $k => $v) {
                $str[$k] = $this->hsc($v, $flags, $encode, $double_encode);
            }

            return $str;
        }

        if ($encode === null) {
            $encode = $this->config('modx_charset', 'utf-8');
        }

        if (!is_string($str)) {
            if (is_bool($str)) {
                $str = $str ? '1' : '';
            } else {
                $str = (string) $str;
            }
        }

        $ent_str = htmlspecialchars($str, $flags, $encode, $double_encode);

        if ($str !== '' && $ent_str === '') {
            $ent_str = $this->hsc(
                mb_convert_encoding(
                    $str,
                    $encode,
                    ['ASCII', 'ISO-2022-JP', 'UTF-8', 'EUC-JP', 'SJIS']
                ),
                $flags,
                $encode,
                $double_encode
            );
        }

        return $ent_str;
    }

    /**
     * 新しいファイルのパーミッション（設定 new_file_permissions）。
     * 新しいファイルのパーミッションの正本。ほかの場所で計算しない
     *
     * @return int
     */
    public function newFilePermissions()
    {
        return $this->newPermissions('file');
    }

    /**
     * 新しいディレクトリのパーミッション（設定 new_folder_permissions）。
     * 新しいディレクトリのパーミッションの正本。ほかの場所で計算しない
     *
     * @return int
     */
    public function newFolderPermissions()
    {
        return $this->newPermissions('folder');
    }

    /**
     * 新しく作るファイル・ディレクトリのパーミッションを chmod() などに渡せる値で返す。
     * 設定が 3〜4 桁の 8 進数で 0 でないときはその値、
     * それ以外（空・0・読めない値）は default.config.php の既定値を使う。
     * 保存時（save_settings.processor.php）は 3 桁のとき先頭に 0 を足すだけで値を確かめないので、読むときに確かめる
     *
     * @param string $type 'file' か 'folder'
     * @return int
     */
    private function newPermissions($type)
    {
        $key = "new_{$type}_permissions";
        $value = trim((string) $this->config($key));
        if (preg_match('/^[0-7]{3,4}$/', $value) && octdec($value) > 0) {
            return octdec($value);
        }
        return octdec($this->defaultSettings()[$key]);
    }

    /**
     * アップロードされたファイルを保存する。
     *
     * @param string $tmp_path 一時ファイル
     * @param string $target_path 保存先のフルパス(最後の要素は sanitizeFilename() で無害化される)
     * @param bool $resize false のとき、画像を image_limit_width で縮小しない(利用者が大きさを決めた画像用)
     * @return bool
     */
    public function move_uploaded_file($tmp_path, $target_path, $resize = true)
    {
        $target_path = str_replace('\\', '/', $target_path);

        // ファイル名のサニタイズ処理を追加
        $target_path = $this->sanitizeUploadedFilename($target_path);

        $new_file_permissions = $this->newFilePermissions();

        $img = $resize ? getimagesize($tmp_path) : false;

        if ($img) {
            return $this->resizeImage($tmp_path, $img, $target_path);
        }

        if (move_uploaded_file($tmp_path, $target_path)) {
            // パーミッションを変えられない環境(IIS や一部の NFS/ACL)でも、保存できていれば成功として扱う
            @chmod($target_path, $new_file_permissions);
            return true;
        }

        return false;
    }

    /**
     * フルパスのうち、最後の要素（ファイル名）だけを sanitizeFilename() で無害化する
     *
     * @param string $filepath フルパス
     * @return string 無害化したフルパス
     */
    public function sanitizeUploadedFilename($filepath)
    {
        // basename() / dirname() はロケールによってマルチバイトの名前を崩すことがあるため使わない
        $filepath = str_replace('\\', '/', (string) $filepath);
        $pos = strrpos($filepath, '/');
        if ($pos === false) {
            return $this->sanitizeFilename($filepath);
        }

        return substr($filepath, 0, $pos) . '/' . $this->sanitizeFilename(substr($filepath, $pos + 1));
    }

    /**
     * ファイル名・フォルダー名（パスの 1 要素）を無害化する。
     * アップロード・フォルダー作成・名前の変更など、利用者が名前を決める処理はすべてここを通す。
     *
     * - 既定（clean_uploaded_filename=0）: 日本語などのマルチバイト文字は残し、次を除く
     *   制御文字・パスの区切り・Windows で使えない記号（: * ? " < > |）と、URL を切る # % は _ に置き換え、
     *   文字の向きの制御文字・ゼロ幅文字は取り除く。Normalizer があれば NFC にそろえる
     * - clean_uploaded_filename=1、または UTF-8 として正しくない名前: 英数字と . _ - だけにする
     * - 先頭のドット・空白と、末尾の空白・ドットは取り除く
     *
     * 拡張子の確かめ（許可リスト）は呼び出し側で、この関数を通した後の名前に対して行う。
     *
     * @param string $name ファイル名・フォルダー名（ディレクトリを含まない）
     * @param bool $fallback 空になったとき、日時と乱数の名前にする（false なら空文字を返す）
     * @return string 無害化した名前
     */
    public function sanitizeFilename($name, $fallback = true)
    {
        // 前後の空白・ドットは、置き換えで _ になる前に除く（置き換えた後にも除く）
        $name = rtrim(ltrim((string) $name, ' .'), ' .');
        $asciiOnly = $this->config('clean_uploaded_filename') == 1 || !mb_check_encoding($name, 'UTF-8');

        if (!$asciiOnly) {
            if (class_exists('Normalizer')) {
                $normalized = Normalizer::normalize($name, Normalizer::FORM_C);
                if (is_string($normalized)) {
                    $name = $normalized;
                }
            }
            // 文字の向きの制御文字（拡張子の偽装に使われる）とゼロ幅文字は、見えないので取り除く
            $name = preg_replace('/[\x{200B}-\x{200F}\x{202A}-\x{202E}\x{2066}-\x{2069}\x{FEFF}]/u', '', $name);
            // 制御文字（C0・DEL・C1）、パスの区切り、Windows で使えない記号と、
            // URL に生のまま入れると切れる # ? %（フラグメント・クエリ・エンコードの始まり）
            $name = preg_replace('/[\x{0000}-\x{001F}\x{007F}-\x{009F}\/\\\\:*?"<>|#%]/u', '_', $name);
        } else {
            $lastDot = strrpos($name, '.');
            if ($this->config('clean_uploaded_filename') == 1) {
                // 拡張子を除いた部分だけを OnStripAlias（無ければ strip_tags）に通す
                $name = $lastDot === false
                    ? $this->stripAlias($name, ['file_manager'])
                    : $this->stripAlias(substr($name, 0, $lastDot), ['file_manager']) . substr($name, $lastDot);
            }
            $name = preg_replace('/[^a-zA-Z0-9._-]/', '_', $name);
        }

        // 先頭のドット（.htaccess などの隠しファイル）と空白、末尾の空白とドットを除く
        $name = rtrim(ltrim($name, ' .'), ' .');

        if ($name === '' && $fallback) {
            $name = sprintf('%s-%s', date('Ymd'), substr(md5(uniqid(mt_rand(), true)), 0, 8));
        }

        return $name;
    }

    private function resizeImage($tmp_path, $img, $target_path)
    {
        $limitWidth = $this->config('image_limit_width');
        // 縮められるのは GD で読み書きする JPEG・PNG・GIF だけ。ほかの形式（TIFF・PSD・ICO・BMP など）は縮めずにそのまま保存する
        $resizable = [IMAGETYPE_JPEG, IMAGETYPE_PNG, IMAGETYPE_GIF];
        // 上限は表示上の幅で判定する(Orientation 5〜8 の JPEG は、ファイル上の幅と高さが入れ替わる)
        $orientation = (($img[2] ?? null) === IMAGETYPE_JPEG) ? jpeg_exif_orientation($tmp_path) : 1;
        [$displayWidth, $displayHeight] = image_display_size_by_orientation($img[0], $img[1], $orientation);
        $cannotResize = !$limitWidth || $displayWidth <= $limitWidth || empty($img[2]) || !in_array($img[2], $resizable, true);
        $limitHeight = $cannotResize ? 0 : max(1, (int)(($displayHeight / $displayWidth) * $limitWidth));
        // 読み込む元の画像の向きのままで縮める大きさ
        [$newWidth, $newHeight] = image_display_size_by_orientation($limitWidth, $limitHeight, $orientation);
        // 読み込むメモリが足りない巨大な画像は、致命的エラーで止まらないよう縮めずにそのまま保存する
        if (!$cannotResize && !gd_can_load_image($img[0], $img[1], $img[2], $newWidth, $newHeight)) {
            $cannotResize = true;
            $this->logEvent(
                0, 2, 'Image not resized: not enough memory', 'move_uploaded_file',
                ['file' => basename($target_path), 'width' => $img[0], 'height' => $img[1], 'limit_width' => $limitWidth, 'memory_limit' => ini_get('memory_limit')]
            );
        }
        if ($cannotResize) {
            $moved = move_uploaded_file($tmp_path, $target_path);
            if (!$moved) {
                return false;
            }
            // パーミッションを変えられなくても、保存できていれば成功として扱う
            @chmod(
                $target_path, $this->newFilePermissions()
            );
            return true;
        }

        switch ($img[2]) {
            case IMAGETYPE_JPEG:
                $source = imagecreatefromjpeg($tmp_path);
                break;
            case IMAGETYPE_PNG:
                $source = imagecreatefrompng($tmp_path);
                break;
            case IMAGETYPE_GIF:
                $source = imagecreatefromgif($tmp_path);
                break;
            default:
                return false;
        }

        $new_image = imagecreatetruecolor($newWidth, $newHeight);

        imagecopyresampled(
            $new_image, $source, 0, 0, 0, 0, $newWidth, $newHeight, $img[0], $img[1]
        );
        // 向きを反映する前に元の画像を手放す(回転で縮小した大きさの画像がもう 1 枚できるため。imagedestroy() は PHP 8.5 で非推奨)
        unset($source);
        // 縮めてから向きを画素に反映する(書き出すと EXIF は残らないため)
        $new_image = gd_apply_orientation($new_image, $orientation);
        switch ($img[2]) {
            case IMAGETYPE_JPEG:
                $rs = imagejpeg($new_image, $target_path);
                break;
            case IMAGETYPE_PNG:
                $rs = imagepng($new_image, $target_path);
                break;
            case IMAGETYPE_GIF:
                $rs = imagegif($new_image, $target_path);
                break;
        }

        if (!$rs) {
            return false;
        }

        // パーミッションを変えられなくても、保存できていれば成功として扱う
        @chmod($target_path, $this->newFilePermissions());
        return true;
    }

    public function server($key = null, $default = null)
    {
        if (!isset($_SERVER)) {
            return $default;
        }
        return array_get($_SERVER, strtoupper($key), $default);
    }

    public function server_var($key = null, $default = null)
    {
        return $this->server($key, $default);
    }

    public function session($key = null, $default = null)
    {
        if (strpos($key, '*') === 0) {
            $_SESSION[ltrim($key, '*')] = $default;
            return $default;
        }
        if (!isset($_SESSION)) {
            return $default;
        }
        return array_get($_SESSION, $key, $default);
    }

    public function session_var($key = null, $default = null)
    {
        return $this->session($key, $default);
    }

    public function global_var($key = null, $default = null)
    {
        if (strpos($key, '*') === 0 || strpos($key, '.*') !== false) {
            $value = $default;
            array_set($GLOBALS, $key, $value);
            return $value;
        }
        if (!isset($GLOBALS)) {
            return $default;
        }
        return array_get($GLOBALS, $key, $default);
    }

    // End of class.
    /**
     * HTML タグを組み立てる。属性値も中身もエスケープしない。
     * DB や設定の値は、呼び出し側で hsc() してから渡す。中身には HTML を渡せる。
     */
    public function html_tag($tag_name, $attrib = [], $content = null)
    {
        $tag_name = trim($tag_name, '<>');
        if (!$attrib && !$content) {
            return sprintf('<%s>', $tag_name);
        }
        if (is_array($attrib)) {
            foreach ($attrib as $k => $v) {
                if ($v === null) {
                    $attrib[$k] = sprintf('%s', $k);
                } elseif (is_bool($v)) {
                    $attrib[$k] = sprintf('%s="%s"', $k, (int)$v);
                } elseif ($v === '') {
                    unset($attrib[$k]);
                } else {
                    $attrib[$k] = sprintf('%s="%s"', $k, $v);
                }
            }
        }
        if ($content === null) {
            return sprintf('<%s %s>', $tag_name, implode(' ', $attrib));
        }
        if (is_array($content)) {
            $content = implode("\n", $content);
        }
        return sprintf(
            '<%s%s>%s</%s>',
            $tag_name,
            $attrib ? ' ' . implode(' ', $attrib) : '',
            $content,
            $tag_name
        );
    }

    public function real_ip()
    {
        return real_ip();
    }

    function getMimeType($filepath = '')
    {
        $fp = fopen($filepath, 'rb');
        $head = fread($fp, 2);
        fclose($fp);
        $head = mb_convert_encoding($head, '8BIT');

        if ($head === 'BM') {
            return 'image/bmp';
        }

        if ($head === 'GI') {
            return 'image/gif';
        }

        if ($head === chr(0xFF) . chr(0xd8)) {
            return 'image/jpeg';
        }

        if ($head === chr(0x89) . 'P') {
            return 'image/png';
        }

        return false;
    }

    function loadLexicon($target = 'manager')
    {
        $langname = evo()->config('manager_language', 'en');

        if ($target === 'manager') {
            global $_lang, $modx_manager_charset, $modx_lang_attribute, $modx_textdir;
            $_lang = $this->getLexicon($langname);
            $modx_manager_charset = 'UTF-8';
            $modx_lang_attribute = $_lang['lang_attribute'] ?? 'en';
            $modx_textdir = $_lang['textdir'] ?? 'ltr';
            return;
        }

        if ($target === 'locale') {
            global $_lc;
            $path = MODX_CORE_PATH . 'lang/locale/';
        } else {
            $path = $target;
        }

        $file_path = $this->languageFile($path, $langname);
        if ($file_path !== '') {
            include_once($file_path);
        }
    }

    /**
     * 言語のコード（言語ファイルの名前と manager_language の値の形）か
     *
     * ja・en・pt-BR・zh-Hant の形だけを通す。旧い名前（japanese-utf8 など）は合わない。
     * 言語のコードを使ってファイルのパスを組み立てる前の確認は、これか languageFile() で行う。
     * 言語ファイルの読み方の一覧は assets/docs/method-index.md の「言語ファイルを読む」
     *
     * @param mixed $code
     * @return bool
     */
    function isLanguageCode($code)
    {
        return is_string($code) && preg_match('/\A[a-z]{2,3}(?:-[A-Za-z0-9]{2,8})*\z/', $code) === 1;
    }

    /**
     * 言語のコードに対応する言語ファイル（{$dir}{$code}.php）のパスを返す
     *
     * コードの形に合わない、またはファイルが無いときは空文字
     *
     * @param string $dir 言語ファイルのフォルダ
     * @param mixed $code 言語のコード（ja・en など）
     * @return string
     */
    function languageFile($dir, $code)
    {
        if (!$this->isLanguageCode($code)) {
            return '';
        }
        $file_path = rtrim($dir, '/') . '/' . $code . '.php';
        return is_file($file_path) ? $file_path : '';
    }

    /**
     * 全体の言語ファイル（lang/<コード>.php）にまとめて読む、lang/<コード>/ の機能ごとのファイルの名前
     *
     * ここに無いファイル（validation など）はまとめず、getLexicon() のグループ指定で読む。
     * .github/scripts/lang-key-lint.php もこの一覧を読む
     *
     * @return string[]
     */
    function lexiconFiles()
    {
        return [
            'config_check',
            'dashboard',
            'element',
            'export',
            'filebrowser',
            'login',
            'revision',
            'role',
            'search',
            'settings',
            'system_update',
        ];
    }

    /**
     * 1 つの言語の言語ファイルを、英語で補わずに読む
     *
     * @param string $code 言語のコード。ファイルのパスになるので、isLanguageCode() で確かめた値を渡す
     * @param string $group 用途ごとに分けた言語ファイルの名前。空なら全体の lang/<コード>.php と lexiconFiles() のファイル
     * @return array
     */
    function readLanguageLexicon($code, $group = '')
    {
        $path = MODX_CORE_PATH . 'lang/';
        if ($group !== '') {
            return $this->readLexiconFile("{$path}{$code}/{$group}.php");
        }
        $lexicon = $this->readLexiconFile("{$path}{$code}.php");
        foreach ($this->lexiconFiles() as $name) {
            $lexicon = array_merge($lexicon, $this->readLexiconFile("{$path}{$code}/{$name}.php"));
        }
        return $lexicon;
    }

    /**
     * 管理画面の言語の配列を返す。英語を読んでから、指定した言語で上書きする
     *
     * 1 つの言語を英語で補わずに読むときは readLanguageLexicon()、ファイル 1 つだけを読むときは readLexiconFile()。
     * 使い分けは assets/docs/method-index.md の「言語ファイルを読む」
     *
     * @param string|null $langname 言語のコード（ja・en など。省略時は manager_language の設定）
     * @param string $group 用途ごとに分けた言語ファイルの名前（validation なら lang/ja/validation.php）。空なら全体の lang/ja.php と lexiconFiles() のファイル
     * @return array
     */
    function getLexicon($langname = null, $group = '')
    {
        $langname = $langname ?: evo()->config('manager_language', 'en');
        $lexicon = $this->readLanguageLexicon('en', $group);
        if ($langname === 'en') {
            return $lexicon;
        }
        if (!$this->isLanguageCode($langname)) {
            return $lexicon;
        }
        return array_merge($lexicon, $this->readLanguageLexicon($langname, $group));
    }

    /**
     * 言語ファイルを 1 つ読み、配列で返す（英語で補わない）
     *
     * `return [...]` で配列を返す形と、`$_lang` に書き込む古い形の両方を読める。
     * 古い形の $modx_lang_attribute・$modx_textdir は、lang_attribute・textdir のキーにする。
     * 英語で補った配列は getLexicon()。使い分けは assets/docs/method-index.md の「言語ファイルを読む」
     *
     * @param string $file_path
     * @return array
     */
    function readLexiconFile($file_path)
    {
        if (!is_file($file_path)) {
            return [];
        }
        return (static function () {
            $_lang = [];
            $result = include func_get_arg(0);
            if (is_array($result)) {
                return $result;
            }
            if (isset($modx_lang_attribute)) {
                $_lang['lang_attribute'] = $modx_lang_attribute;
            }
            if (isset($modx_textdir)) {
                $_lang['textdir'] = $modx_textdir;
            }
            return $_lang;
        })($file_path);
    }

    /*
     * TV の値などで受け取った、サイトの中のファイル（$isDir なら フォルダー）を指すパスか URL を実パスにする。
     * - サイトの URL（MODX_SITE_URL）や MODX_BASE_URL で始まる値は、その部分を除いてサイトのルートからのパスとみなす
     * - サイトのルートの絶対パス（MODX_BASE_PATH で始まる値）はそのまま使う。それ以外はサイトのルートからの相対パス
     * - ほかのホストの URL は扱わない
     * ファイルブラウザが返す値は名前を URL エンコードしているため、まずそのままの値で探し、
     * 無ければ rawurldecode() した値で探す（% を含む昔の名前を壊さないよう、そのままの値を先にする）。
     * 場所の確かめは resolveBindFilePath() / resolveBindDirPath() と同じ（サイトのルートの下で、管理画面の下・読まない場所ではない）。
     * $extraRoot（フォルダーのパス）を渡すと、サイトのルートの外にある実パスでも、その実体の下なら返す（メディアの置き場をシンボリックリンクで
     * サイトの外へ出した構成のため。隠しファイル・隠しフォルダーは除く）。どのフォルダーを許すかは呼び出し側が決める
     */
    function resolveSitePath($value, $isDir = false, $extraRoot = '')
    {
        $value = str_replace('\\', '/', trim((string) $value));
        if ($value === '' || strpos($value, "\0") !== false) {
            return false;
        }

        $base = str_replace('\\', '/', MODX_BASE_PATH);
        if (strpos($value, MODX_SITE_URL) === 0) {
            $value = $base . ltrim(substr($value, strlen(MODX_SITE_URL)), '/');
        } elseif (strpos($value, $base) !== 0) {
            if (strpos($value, '//') === 0 || preg_match('@^[a-z][a-z0-9+.\-]*:@i', $value)) {
                return false;
            }
            if (MODX_BASE_URL !== '' && strpos($value, MODX_BASE_URL) === 0) {
                $value = substr($value, strlen(MODX_BASE_URL));
            }
            $value = $base . ltrim($value, '/');
        }

        $candidates = [$value];
        $decoded = rawurldecode($value);
        if ($decoded !== $value) {
            $candidates[] = $decoded;
        }
        foreach ($candidates as $candidate) {
            $real = $isDir ? $this->resolveBindDirPath($candidate) : $this->resolveBindFilePath($candidate);
            if ($real === false && $extraRoot !== '') {
                $real = $this->resolvePathUnderRoot($candidate, $extraRoot, $isDir);
            }
            if ($real !== false) {
                return $real;
            }
        }

        return false;
    }

    /*
     * $path の実パスが、フォルダー $root の実体の下にあるファイル（$isDir ならフォルダー）なら、その実パスを返す
     * （フォルダーは末尾に / を付ける）。$root から下の名前に、隠しファイル・隠しフォルダー（. で始まる名前）があれば返さない。
     * サイトのルートの下の実パスは返さない（サイトの中は resolveBindFilePath() / resolveBindDirPath() の決まりだけで決め、
     * 管理画面の下・読まない場所をここで通さない）
     */
    private function resolvePathUnderRoot($path, $root, $isDir)
    {
        $real = realpath($path);
        $realRoot = realpath($root);
        $base = realpath(MODX_BASE_PATH);
        if ($real === false || $realRoot === false || $base === false || !is_dir($realRoot)) {
            return false;
        }
        if ($isDir ? !is_dir($real) : !is_file($real)) {
            return false;
        }

        $real = str_replace('\\', '/', $real);
        $realRoot = rtrim(str_replace('\\', '/', $realRoot), '/') . '/';
        $base = rtrim(str_replace('\\', '/', $base), '/') . '/';
        $check = $isDir ? rtrim($real, '/') . '/' : $real;
        if (strpos(strtolower($check), strtolower($base)) === 0) {
            return false;
        }
        if (strpos($check, $realRoot) !== 0) {
            return false;
        }
        foreach (explode('/', substr($check, strlen($realRoot))) as $segment) {
            if (strpos($segment, '.') === 0) {
                return false;
            }
        }

        return $isDir ? $check : $real;
    }

    /*
     * $path の実パスが、ディレクトリ $dir の実パスの下にあるファイルなら、その実パスを返す。
     * 名前をつないで組み立てたパスが、そのディレクトリから外れていないかを確かめるのに使う。
     */
    function resolveFileUnderDir($path, $dir)
    {
        $path = (string) $path;
        $dir = (string) $dir;
        if ($path === '' || $dir === '' || strpos($path, "\0") !== false || strpos($dir, "\0") !== false) {
            return false;
        }

        $real = realpath($path);
        $real_dir = realpath($dir);
        if ($real === false || $real_dir === false || !is_file($real) || !is_dir($real_dir)) {
            return false;
        }

        $real = str_replace('\\', '/', $real);
        $real_dir = rtrim(str_replace('\\', '/', $real_dir), '/') . '/';
        if (strpos($real, $real_dir) !== 0) {
            return false;
        }

        return $real;
    }
}
