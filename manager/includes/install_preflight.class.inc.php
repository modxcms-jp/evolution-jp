<?php

require_once __DIR__ . '/config_file.class.inc.php';
require_once __DIR__ . '/db_tables.class.inc.php';
require_once __DIR__ . '/innodb_converter.class.inc.php';
require_once __DIR__ . '/password_policy.class.inc.php';
require_once __DIR__ . '/setup.class.inc.php';
require_once __DIR__ . '/snapshot_store.class.inc.php';

/**
 * 新規インストールの前の確かめと準備（DB への接続・照合順序・DB 名と接頭辞・DB の作成・ディレクトリ・管理者の値）。
 * Web のインストーラーの接続の画面（install/connection.*test.php）と事前の確かめの画面（install/actions/summary.php）が使う。
 *
 * - どのメソッドも画面に何も出さず、セッションも読まない。結果は値で返し、文にするのは呼ぶ側（言語のキーは呼ぶ側が選ぶ）
 * - DB とファイルを変えるのは createDatabase()（DB を作る）と prepareDirectories()（ディレクトリとキャッシュのファイルを作る）。
 *   ほかは中身を変えない。ただし connect()・databaseState() は接続の先と選ぶ DB を変え、
 *   checks() は config.inc.php が無ければ仮の中身で作って書き込めるかを見て、消す
 * - 手順（DB とファイルを変えるもの）と並びは EvoSetup が持つ
 */
final class EvoInstallPreflight
{
    // 接頭辞に使える文字（空も可）。表の一覧の部品（EvoDbTables）が扱える名前と同じ
    private const PREFIX_PATTERN = '/\A[0-9A-Za-z_]*\z/';

    /**
     * システムの動作に必須の表。1 つでも欠けていれば、アップデートでなく新規インストールとみなす
     *
     * @return string[] [+prefix+] の付いた名前
     */
    public static function requiredTables(): array
    {
        return [
            '[+prefix+]system_settings',
            '[+prefix+]site_content',
            '[+prefix+]site_templates',
            '[+prefix+]site_snippets',
            '[+prefix+]site_plugins',
            '[+prefix+]site_tmplvars',
            '[+prefix+]site_htmlsnippets',
        ];
    }

    /**
     * 今の接続の DB と接頭辞に、必須の表がすべてあるか。つながっていない・DB 名が無いときは false
     */
    public static function requiredTablesExist(): bool
    {
        if (!db()->isConnected() || !db()->dbname) {
            return false;
        }
        foreach (self::requiredTables() as $table) {
            try {
                if (!db()->tableExists($table)) {
                    return false;
                }
            } catch (Exception $e) {
                return false;
            }
        }
        return true;
    }

    /**
     * DB サーバーへつなぎ直す（DB は選ばない。前に決めた DB 名も空にする）。前の接続は閉じる。
     * 空の値は空のまま使い、保存済みの接続先の値に戻さない
     */
    public static function connect(string $host, string $user, string $password, int $timeout = 2): bool
    {
        // connect() は、つながっていると何もせずに真を返すので、先に閉じる
        if (db()->conn) {
            db()->conn->close();
            db()->conn = null;
        }
        db()->dbase = '';
        db()->hostname = $host;
        db()->username = $user;
        db()->password = $password;
        return (bool) db()->connect($host, $user, $password, '', $timeout);
    }

    /**
     * つないだ DB サーバーで選べる照合順序の名前（サーバーが返す順）
     *
     * @return string[]
     */
    public static function installableCollations(): array
    {
        $rs = db()->query("SHOW COLLATION LIKE 'utf8%'");
        $collations = [];
        while ($row = db()->getRow($rs)) {
            if (self::isInstallableCollation((string) $row['Collation'])) {
                $collations[] = $row['Collation'];
            }
        }
        return $collations;
    }

    /**
     * インストールで選べる照合順序の名前か（utf8 系で、general・unicode・bin のもの）。DB には触れない
     */
    public static function isInstallableCollation(string $collation): bool
    {
        if (!preg_match('/\Autf8[0-9A-Za-z_]*\z/', $collation)) {
            return false;
        }
        foreach (['_general_c', '_unicode_c', '_bin'] as $kind) {
            if (strpos($collation, $kind) !== false) {
                return true;
            }
        }
        return false;
    }

    /**
     * 入力の接頭辞をそろえる（前後の空白を除き、末尾の _ を 1 つにする。空は空のまま使う）
     */
    public static function normalizePrefix(string $prefix): string
    {
        $prefix = trim($prefix);
        if ($prefix === '') {
            return '';
        }
        return rtrim($prefix, '_') . '_';
    }

    /**
     * DB 名・照合順序・接頭辞（normalizePrefix() のあとの値）の形の誤り。DB には触れない
     *
     * @return string '' か 'db_name'・'collation'・'prefix'（最初に見つかったもの）
     */
    public static function inputProblem(string $dbName, string $collation, string $prefix): string
    {
        if (!self::validDbName($dbName)) {
            return 'db_name';
        }
        if (!self::validCollation($collation)) {
            return 'collation';
        }
        if (!self::validPrefix($prefix)) {
            return 'prefix';
        }
        return '';
    }

    /**
     * DB と接頭辞の状態。inputProblem() を通った値で呼ぶ（通らない値は InvalidArgumentException）。
     * 状態を見るために DB を選び、接続の DB 名と接頭辞をこの値にする（DB の中身は変えない）
     *
     * @return string 'missing'（DB を選べない）・'free'（接頭辞の site_content が無い）・
     *                'leftover'（接頭辞の表があり、どれも空。前のインストールが途中で止まった残り）・
     *                'in_use'（接頭辞の表に行がある。確かめられなかったときも、こちらにする）
     */
    public static function databaseState(string $dbName, string $prefix): string
    {
        if (!self::validDbName($dbName) || !self::validPrefix($prefix)) {
            throw new InvalidArgumentException('Invalid database name or table prefix');
        }
        if (!@db()->select_db($dbName)) {
            return 'missing';
        }
        db()->dbname = $dbName;
        db()->table_prefix = $prefix;
        if (!db()->tableExists('[+prefix+]site_content')) {
            return 'free';
        }
        $tables = EvoDbTables::listNames();
        if ($tables === null) {
            return 'in_use';
        }
        foreach ($tables as $table) {
            $rs = db()->query(
                sprintf('SELECT 1 FROM `%s` LIMIT 1', str_replace('`', '``', $table)),
                false
            );
            if (!$rs || db()->count($rs)) {
                return 'in_use';
            }
        }
        return 'leftover';
    }

    /**
     * DB を作る（文字セットは照合順序の頭の部分）。inputProblem() を通った値で呼ぶ（通らない値は InvalidArgumentException）
     */
    public static function createDatabase(string $dbName, string $collation): bool
    {
        if (!self::validDbName($dbName) || !self::validCollation($collation)) {
            throw new InvalidArgumentException('Invalid database name or collation');
        }
        return (bool) @db()->conn->query(sprintf(
            "CREATE DATABASE `%s` CHARACTER SET '%s' COLLATE %s",
            db()->escape($dbName),
            db()->escape(EvoSetup::charsetOf($collation)),
            db()->escape($collation)
        ));
    }

    /**
     * インストールで使うディレクトリとキャッシュのファイルを用意する（無いものだけを作る）。
     * 書き込めない場所は飛ばす（checks() がその行を失敗にする）
     *
     * @return array{created: string[], failed: string[]} 作ったディレクトリと、作れなかった・index.html を置けなかったディレクトリ
     */
    public static function prepareDirectories(): array
    {
        $result = ['created' => [], 'failed' => []];
        $cache = rtrim(MODX_CACHE_PATH, '/');
        if (!is_dir($cache)) {
            self::makeDir($cache, $result);
        }
        if (is_writable($cache)) {
            self::makeDir(MODX_CACHE_PATH . 'rss', $result);
            if (!is_file(MODX_CACHE_PATH . 'siteCache.idx.php')) {
                file_put_contents(MODX_CACHE_PATH . 'siteCache.idx.php', '<?php //MODX site cache file ?>');
            }
            file_put_contents(MODX_CACHE_PATH . 'basicConfig.php', '<?php $cacheRefreshTime=0; ?>');
        }

        if (!is_dir(MODX_BASE_PATH . 'assets/images') && is_writable(MODX_BASE_PATH . 'content')) {
            foreach (self::contentDirs() as $dir) {
                self::makeDir($dir, $result);
            }
        }

        if (is_writable(MODX_BASE_PATH . 'temp')) {
            self::makeDir(MODX_BASE_PATH . 'temp/export', $result);
            $backup = EvoSnapshotStore::defaultDir();
            self::makeDir(rtrim($backup, '/'), $result);
            if (is_dir($backup) && is_writable($backup)) {
                EvoSnapshotStore::protect($backup);
            }
        }
        return $result;
    }

    /**
     * 事前の確かめ。prepareDirectories() のあとに呼ぶ。
     * 「〜があるか」の行は、無いときだけ入る（あれば次の「書き込めるか」の行で足りる）。
     * config.inc.php が無いときは、仮の中身で作って書き込めるかを見て、消す（ディレクトリとファイルはほかに変えない）
     *
     * @return array<int, array{key: string, ok: bool}> key は install/langs/ の言語のキー。並びは画面に出す順
     */
    public static function checks(): array
    {
        $checks = [];
        $add = static function (string $key, bool $ok) use (&$checks) {
            $checks[] = ['key' => $key, 'ok' => $ok];
        };

        $cache = rtrim(MODX_CACHE_PATH, '/');
        if (!is_dir($cache)) {
            $add('checking_if_cache_exist', false);
        }
        $add('checking_if_cache_writable', is_writable($cache));
        if (is_writable($cache)) {
            $add('checking_if_cache_file_writable', is_writable(MODX_CACHE_PATH . 'siteCache.idx.php'));
            $add('checking_if_cache_file2_writable', is_writable(MODX_CACHE_PATH . 'basicConfig.php'));
        }

        if (!is_dir(MODX_BASE_PATH . 'assets/images')) {
            $content = MODX_BASE_PATH . 'content';
            if (!is_dir($content)) {
                $add('checking_if_content_exists', false);
            }
            $add('checking_if_content_writable', is_writable($content));
            if (is_writable($content)) {
                $dirs = self::contentDirs();
                if (count(array_filter($dirs, 'is_dir')) !== count($dirs)) {
                    $add('checking_if_images_exist', false);
                } else {
                    $add('checking_if_images_writable', count(array_filter($dirs, 'is_writable')) === count($dirs));
                }
            }
        }

        $temp = MODX_BASE_PATH . 'temp';
        if (!is_dir($temp)) {
            $add('checking_if_temp_exists', false);
        }
        $add('checking_if_temp_writable', is_writable($temp));
        if (is_writable($temp)) {
            $export = MODX_BASE_PATH . 'temp/export';
            if (!is_dir($export)) {
                $add('checking_if_export_exists', false);
            }
            $add('checking_if_export_writable', is_writable($export));
            $backup = EvoSnapshotStore::defaultDir();
            if (!is_dir($backup)) {
                $add('checking_if_backup_exists', false);
            }
            $add('checking_if_backup_writable', is_writable($backup));
        }

        $add('checking_if_config_exist_and_writable', self::configWritable());
        // 本体の表は InnoDB で作る・InnoDB に変換するので、使えない DB では進めない（新規インストールもアップデートも）
        $add('checking_innodb', (new EvoInnodbConverter())->isAvailable());
        return $checks;
    }

    /**
     * 管理者の値の誤り。メールアドレスは空でないことだけを見る（Web のインストーラーと同じ）
     *
     * @return string '' か 'username'・'email'・'password_<EvoPasswordPolicy::check() の理由>'（最初に見つかったもの）
     */
    public static function adminProblem(string $username, string $email, string $password): string
    {
        if (trim($username) === '') {
            return 'username';
        }
        if (trim($email) === '') {
            return 'email';
        }
        $reason = self::passwordProblem($password, [$username, $email]);
        return $reason === '' ? '' : 'password_' . $reason;
    }

    /**
     * 管理者のパスワードの誤り（決まりは管理画面と同じ EvoPasswordPolicy）。$words は含めてはいけない値（ログイン名・メールアドレス）
     *
     * @return string '' か EvoPasswordPolicy::check() の理由
     */
    public static function passwordProblem(string $password, array $words): string
    {
        return EvoPasswordPolicy::check($password, array_map('strval', $words));
    }

    // DB 名に使える文字（`$`・`-` も可）
    private static function validDbName(string $dbName): bool
    {
        return (bool) preg_match('/\A[A-Za-z0-9_$-]{1,64}\z/', $dbName);
    }

    // 照合順序の名前の形（頭に文字セットの名前があること）
    private static function validCollation(string $collation): bool
    {
        return (bool) preg_match('/\A[A-Za-z0-9_]{1,64}\z/', $collation)
            && EvoSetup::charsetOf($collation) !== '';
    }

    private static function validPrefix(string $prefix): bool
    {
        return (bool) preg_match(self::PREFIX_PATTERN, $prefix);
    }

    /**
     * ファイルピッカーの置き場所の既定（content/ の下。assets/images が無いサイトだけが使う）
     *
     * @return string[]
     */
    private static function contentDirs(): array
    {
        return [
            MODX_BASE_PATH . 'content/images',
            MODX_BASE_PATH . 'content/files',
            MODX_BASE_PATH . 'content/media',
        ];
    }

    // 無ければ 0777 で作り、空の index.html を置く（一覧を見せないため）
    private static function makeDir(string $path, array &$result): void
    {
        if (!is_dir($path)) {
            if (!@mkdir($path, 0777, true)) {
                $result['failed'][] = $path;
                return;
            }
            chmod($path, 0777);
            clearstatcache();
            $result['created'][] = $path;
        }
        if (!is_file($path . '/index.html')) {
            file_put_contents($path . '/index.html', '');
            if (!is_writable($path . '/index.html')) {
                $result['failed'][] = $path;
            }
        }
    }

    // config.inc.php を書き込めるか。無ければ仮の中身で作って確かめ、消す
    // （本当の中身は EvoSetup::install() が書く。残すと、途中で失敗したときに中身の無い設定ファイルになる）
    private static function configWritable(): bool
    {
        $path = EvoConfigFile::path();
        $isPlaceholder = false;
        if (!is_file($path)) {
            $isPlaceholder = @file_put_contents($path, '<?php //MODX configuration file ?>') !== false;
        }
        $writable = EvoSetup::configWritable();
        if ($isPlaceholder) {
            @unlink($path);
        }
        return $writable;
    }
}
