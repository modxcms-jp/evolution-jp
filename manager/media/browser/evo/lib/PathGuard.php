<?php

/**
 * パスの安全確認（対象ディレクトリの中か、守る場所か）をまとめたクラス。存在しないパスも、存在する親までを realpath() で解決して判定する。
 */
class PathGuard
{
    private $baseDir;
    private $protectedPaths;
    /** @var string[]|null normalize() して小文字にした守る場所（初めて使うときに作る） */
    private $normalizedProtected;

    public function __construct($baseDir, array $protectedPaths = [])
    {
        $base = self::normalize($baseDir);
        $this->baseDir = $base === false ? false : rtrim($base, '/');
        $this->protectedPaths = $protectedPaths;
    }

    /**
     * 守る場所の一覧。temp/thumbs/(ThumbnailService の保存先)は管理者も含めて常に守る。
     * 縮小版は元の画像の権限の確認を通らずに置かれるので、ここを一覧・ダウンロードで読ませると、元の画像の認可を迂回できてしまう。
     * 縮小版は action=thumb が元の画像の確認を通した上で返す。ThumbnailService 自身の書き込みは、この一覧を通らない。
     * 権限の無い利用者には、これに権限ごとの場所が加わる。管理者はこれだけ
     */
    public static function protectedPathsFor(DocumentParser $modx)
    {
        if (manager()->isAdmin()) {
            return [base_path() . 'temp/thumbs'];
        }

        $protected = [
            base_path() . 'temp/thumbs',
            base_path() . 'manager',
        ];
        // スナップショットの今の保存先・既定の保存先・以前の置き場所
        require_once MODX_CORE_PATH . 'snapshot_store.class.inc.php';
        foreach ((new EvoSnapshotStore())->guardedDirs() as $dir) {
            $protected[] = rtrim($dir, '/');
        }

        // system:upgrade のバックアップ（config.inc.php などを含む）と作業用のディレクトリ
        $protected[] = base_path() . 'temp/upgrade';

        if (!$modx->hasPermission('save_plugin')) {
            $protected[] = base_path() . 'assets/plugins';
        }
        if (!$modx->hasPermission('save_snippet')) {
            $protected[] = base_path() . 'assets/snippets';
        }
        if (!$modx->hasPermission('save_template')) {
            $protected[] = base_path() . 'assets/templates';
        }
        if (!$modx->hasPermission('save_module')) {
            $protected[] = base_path() . 'assets/modules';
        }
        // サイトの要素の本体と manifest.json は、その種類の要素を保存できる人だけが書き換えられる
        require_once MODX_CORE_PATH . 'element_manifest.class.inc.php';
        require_once MODX_CORE_PATH . 'element_types.class.inc.php';
        foreach (array_keys(EvoElementTypes::all()) as $type) {
            if (!manager()->canSaveElement($type, 'edit')) {
                $protected[] = base_path() . EvoElementManifest::SITE_DIRECTORY . "/{$type}";
            }
        }
        if (!$modx->hasPermission('empty_cache')) {
            $protected[] = rtrim(MODX_CACHE_PATH, '/');
        }
        if (!$modx->hasPermission('export_static')) {
            $protected[] = base_path() . 'temp/export';
            $protected[] = base_path() . 'assets/export';
        }
        return $protected;
    }

    /**
     * 存在する部分は realpath() で解決し、存在しない残りは文字列のまま . と .. を畳んでつなぐ。
     * .. を畳んだときは、畳んだ結果をもう一度解決する（現れた存在する部分のリンクをたどるため）。解決できないパスは false
     */
    public static function normalize($path)
    {
        // ヌルバイトを含むもの、絶対パスでないもの（file:// などの形、相対パス）は解決しない
        if (strpos($path, "\0") !== false || !self::isAbsoluteLocal($path)) {
            return false;
        }
        $is_windows = DIRECTORY_SEPARATOR === '\\';
        if ($is_windows) {
            $path = str_replace('\\', '/', $path);
        }
        $rest = [];
        $realpath = realpath($path);
        while ($realpath === false) {
            $parent = dirname($path);
            if ($parent === $path) {
                return false;
            }
            // PHP 7.4 の basename() はロケールによってマルチバイトの名前を落とすため、使わない
            $trimmed = rtrim($path, '/');
            $pos = strrpos($trimmed, '/');
            array_unshift($rest, $pos === false ? $trimmed : substr($trimmed, $pos + 1));
            $path = $parent;
            $realpath = realpath($path);
        }
        if ($is_windows) {
            $realpath = str_replace('\\', '/', $realpath);
        }
        $segments = explode('/', rtrim($realpath, '/'));
        $folded = false;
        foreach ($rest as $segment) {
            if ($segment === '' || $segment === '.') {
                continue;
            }
            if ($segment === '..') {
                $folded = true;
                if (count($segments) > 1) {
                    array_pop($segments);
                }
                continue;
            }
            $segments[] = $segment;
        }
        $result = implode('/', $segments);
        if ($result === '') {
            // 一番上まで上がったときは、realpath('') がカレントを返すため、ルートを返す
            $result = '/';
        }
        return $folded ? self::normalize($result) : $result;
    }

    /**
     * ローカルの絶対パスなら true（Linux は / で始まるもの、Windows は ドライブ文字 + : + 区切り で始まるもの）。
     * file:// や php:// や phar:// などの形と相対パスは受け付けない（PHP のファイル関数は URL の形を別の場所として扱うため）。
     */
    public static function isAbsoluteLocal($path)
    {
        if (DIRECTORY_SEPARATOR === '\\') {
            return (bool) preg_match('@^[A-Za-z]:[\\\\/]@', $path);
        }
        return strpos($path, '/') === 0;
    }

    /**
     * パスが、対象ディレクトリそのもの、またはその配下なら true。
     * 許可する側の照合なので大文字小文字を区別する（区別しないと、名前の大小だけが違う別のディレクトリまで許してしまう）。
     */
    public function isWithinBase($path)
    {
        $realpath = self::normalize($path);
        if ($this->baseDir === false || $realpath === false) {
            return false;
        }
        return $realpath === $this->baseDir || strpos($realpath, $this->baseDir . '/') === 0;
    }

    /**
     * 守る場所そのもの、またはその配下なら true。どちらもまだ存在しなくてよい（アップロード先、作成するフォルダなど）。
     * 大文字小文字を区別しないファイルシステムもあるため、区別せずに照合する。
     */
    public function isProtected($path)
    {
        if (!$this->protectedPaths) {
            return false;
        }
        // ヌルバイトを含むパスは、止める側に倒す
        if (strpos($path, "\0") !== false) {
            return true;
        }
        $realpath = self::normalize($path);
        if ($realpath === false) {
            return false;
        }
        $realpath = strtolower($realpath);
        foreach ($this->normalizedProtected() as $protected) {
            if ($realpath === $protected || strpos($realpath, $protected . '/') === 0) {
                return true;
            }
        }
        return false;
    }

    /**
     * 守る場所のどれかが、パスの配下にあれば true（そのパスを消す・名前を変えると、中の守る場所ごと動いてしまう）。
     */
    public function containsProtected($path)
    {
        if (!$this->protectedPaths) {
            return false;
        }
        // ヌルバイトを含むパスは、止める側に倒す
        if (strpos($path, "\0") !== false) {
            return true;
        }
        $realpath = self::normalize($path);
        if ($realpath === false) {
            return false;
        }
        $prefix = strtolower(rtrim($realpath, '/')) . '/';
        foreach ($this->normalizedProtected() as $protected) {
            if (strpos($protected, $prefix) === 0) {
                return true;
            }
        }
        return false;
    }

    /** 守る場所を normalize() して小文字にしたもの（解決できないものは除く） */
    private function normalizedProtected()
    {
        if ($this->normalizedProtected === null) {
            $this->normalizedProtected = [];
            foreach ($this->protectedPaths as $protected) {
                $protected = self::normalize($protected);
                if ($protected !== false) {
                    $this->normalizedProtected[] = strtolower($protected);
                }
            }
        }

        return $this->normalizedProtected;
    }
}
