<?php

/**
 * config.inc.php（設定ファイル）と extra.config.php（追加の設定ファイル）の読み込み（#2130）
 *
 * - 設定ファイルは値の変数 9 つ（KEYS）だけを持つ。読み込みはここ 1 か所に集める
 * - 追加の設定ファイルは、設定ファイルと同じディレクトリに置かれていれば、設定ファイルを読んだ直後に
 *   同じ変数の範囲で include_once する。値を上書きできる。古い形式の設定ファイルが自分で include
 *   していても、include_once は同じファイルを読み直さないので実行は 1 回になる
 * - load() は 1 リクエストで最初に読めた値を覚える。読む時点は DocumentParser のコンストラクター
 *   （ex_dbapi.php）で、DB に接続する前
 * - defaults() は、アップデーターが設定ファイルを書き直すときに使う。.env・extra.config.php を通す前の、
 *   ファイルに書かれた値（env() の既定値か、リテラル）を式のまま返す。PHP は実行しない
 * - 読む関数の中には KEYS の変数のほかにローカル変数を置かない。$this・$modx は渡さない
 */
final class EvoConfigFile
{
    const KEYS = [
        'database_type',
        'database_server',
        'database_user',
        'database_password',
        'database_connection_charset',
        'dbase',
        'table_prefix',
        'https_port',
        'lastInstallTime',
    ];

    /** @var array|null */
    private static $loaded = null;

    public static function path(): string
    {
        return MODX_BASE_PATH . 'manager/includes/config.inc.php';
    }

    public static function exists(): bool
    {
        return is_file(self::path());
    }

    /**
     * 1 リクエストで最初に読めた値を返す。ファイルが無い・include が false のときは null（覚えない）
     */
    public static function load(): ?array
    {
        if (self::$loaded !== null) {
            return self::$loaded;
        }
        if (!self::exists()) {
            return null;
        }
        return self::$loaded = self::read(self::path());
    }

    /**
     * 設定ファイルを読み、同じディレクトリの extra.config.php を続けて読む。覚えない
     *
     * @return array|null KEYS をキーにした配列（無い変数は null）。include が false のとき null
     */
    public static function read(string $configPath): ?array
    {
        $reader = static function () {
            $database_type = null;
            $database_server = null;
            $database_user = null;
            $database_password = null;
            $database_connection_charset = null;
            $dbase = null;
            $table_prefix = null;
            $https_port = null;
            $lastInstallTime = null;

            if ((include func_get_arg(0)) === false) {
                return null;
            }
            if (is_file(dirname(func_get_arg(0)) . '/extra.config.php')) {
                include_once dirname(func_get_arg(0)) . '/extra.config.php';
            }

            return [
                'database_type' => $database_type,
                'database_server' => $database_server,
                'database_user' => $database_user,
                'database_password' => $database_password,
                'database_connection_charset' => $database_connection_charset,
                'dbase' => $dbase,
                'table_prefix' => $table_prefix,
                'https_port' => $https_port,
                'lastInstallTime' => $lastInstallTime,
            ];
        };

        return $reader($configPath);
    }

    /**
     * 設定ファイルに書かれた値の式を、.env・extra.config.php を通さずに返す。実行しない
     *
     * 行が `$key = 'リテラル';` か `$key = env('名前', 'リテラル');` の形で、リテラルが引用符つきの文字列・数・
     * true/false/null のときだけ、そのリテラルの文字列（PHP の式のまま）を返す。それ以外の書き方の変数は含めない
     *
     * @param string[]|null $keys 対象の変数名。null なら KEYS
     * @return array<string,string> 変数名 => 式
     */
    public static function defaults(string $configPath, ?array $keys = null): array
    {
        $source = is_file($configPath) ? file_get_contents($configPath) : false;
        if ($source === false) {
            return [];
        }
        $literal = '(?:\'(?:[^\'\\\\]|\\\\.)*\'|"(?:[^"\\\\$\{]|\\\\[^$\{])*"|-?\d+(?:\.\d+)?|true|false|null)';
        $found = [];
        foreach ($keys ?? self::KEYS as $key) {
            $pattern = '/^[ \t]*\$' . preg_quote($key, '/') . '[ \t]*=[ \t]*(?:env\([ \t]*\'[A-Za-z0-9_]+\'[ \t]*,[ \t]*(' . $literal . ')[ \t]*\)|(' . $literal . '))[ \t]*;/mi';
            if (preg_match($pattern, $source, $m)) {
                $found[$key] = ($m[1] ?? '') !== '' ? $m[1] : $m[2];
            }
        }
        return $found;
    }
}
