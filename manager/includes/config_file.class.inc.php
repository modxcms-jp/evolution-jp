<?php

/**
 * config.inc.php（設定ファイル）と extra.config.php（追加の設定ファイル）の読み込み（#2130）
 *
 * - 設定ファイルは値の変数 8 つ（KEYS）だけを持つ。読み込みはここ 1 か所に集める
 * - 追加の設定ファイルは、設定ファイルと同じディレクトリに置かれていれば、設定ファイルを読んだ直後に
 *   同じ変数の範囲で include_once する。値を上書きできる。古い形式の設定ファイルが自分で include
 *   していても、include_once は同じファイルを読み直さないので実行は 1 回になる
 * - load() は 1 リクエストで最初に読めた値を覚える。読む時点は DocumentParser のコンストラクター
 *   （ex_dbapi.php）で、DB に接続する前
 * - defaults() は、アップデーターが設定ファイルを書き直すときに使う。.env・extra.config.php を通す前の、
 *   ファイルに書かれた値（env() の既定値か、シングルクォートのリテラル）を返す。PHP は実行しない
 * - 書くときは、テンプレート（templatePath()）を build() で値に置き換える。
 *   テンプレートが env() で包んでいる変数は templateEnvNames() で読む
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
     * 設定ファイルのテンプレート。インストーラーとアップデートが build() で値に置き換えて書く
     */
    public static function templatePath(): string
    {
        return __DIR__ . '/setup/config.inc.tpl';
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
                'lastInstallTime' => $lastInstallTime,
            ];
        };

        return $reader($configPath);
    }

    /**
     * 設定ファイルに書かれた値を、.env・extra.config.php を通さずに返す。実行しない（token_get_all() で読む）
     *
     * 次のすべてに当てはまる変数だけ、シングルクォートの文字列の値（PHP の決まりで \\ と \' を戻したもの）を返す。
     * 1 つでも外れる変数は含めない（呼ぶ側は、上書き後の値を使う）
     * - `$key = '...';` か `$key = env('<$envNames[$key]>', '...');` の形
     * - 行頭（字下げなし）から始まり、波かっこの外・`?>` より前にある
     * - ファイル全体で、その変数が出てくるのがこの 1 回だけ（コメント・heredoc の中は出てこないものとして数える）
     * - ファイルが `if (...): ... endif;` のような代替構文を持たない
     *
     * @param array<string,string> $envNames 変数名 => env() の名前
     * @return array<string,string> 変数名 => 値
     */
    public static function defaults(string $configPath, array $envNames): array
    {
        $source = is_file($configPath) ? file_get_contents($configPath) : false;
        if ($source === false) {
            return [];
        }

        // 意味のあるトークンだけにする。各トークンに、深さ・行頭か・閉じタグのあとか を付ける
        $tokens = [];
        $depth = 0;
        $afterClose = false;
        $lineStart = true;
        foreach (token_get_all($source) as $token) {
            $id = is_array($token) ? $token[0] : null;
            $text = is_array($token) ? $token[1] : $token;
            if (in_array($id, [T_ENDIF, T_ENDFOR, T_ENDFOREACH, T_ENDWHILE, T_ENDSWITCH, T_ENDDECLARE], true)) {
                return [];
            }
            if ($id === T_WHITESPACE || $id === T_COMMENT || $id === T_DOC_COMMENT) {
                $lineStart = substr($text, -1) === "\n";
                continue;
            }
            if ($text === '}') {
                $depth--;
            }
            $tokens[] = [
                'id' => $id,
                'text' => $text,
                'depth' => $depth,
                'lineStart' => $lineStart,
                'afterClose' => $afterClose,
            ];
            if ($text === '{' || $id === T_CURLY_OPEN || $id === T_DOLLAR_OPEN_CURLY_BRACES) {
                $depth++;
            }
            if ($id === T_CLOSE_TAG) {
                $afterClose = true;
            }
            $lineStart = $id === T_OPEN_TAG && substr($text, -1) === "\n";
        }

        $found = [];
        $count = count($tokens);
        foreach ($envNames as $key => $envName) {
            $positions = [];
            foreach ($tokens as $i => $t) {
                if ($t['id'] === T_VARIABLE && $t['text'] === '$' . $key) {
                    $positions[] = $i;
                }
            }
            if (count($positions) !== 1) {
                continue;
            }
            $i = $positions[0];
            $t = $tokens[$i];
            if ($t['depth'] !== 0 || !$t['lineStart'] || $t['afterClose']) {
                continue;
            }
            if ($i > 0 && !in_array($tokens[$i - 1]['text'], [';', '}'], true) && $tokens[$i - 1]['id'] !== T_OPEN_TAG) {
                continue;
            }
            $texts = array_column(array_slice($tokens, $i + 1, 8), 'text');
            $ids = array_column(array_slice($tokens, $i + 1, 8), 'id');
            if (($texts[0] ?? null) !== '=') {
                continue;
            }
            if (($ids[1] ?? null) === T_CONSTANT_ENCAPSED_STRING && ($texts[2] ?? null) === ';') {
                $literal = $texts[1];
            } elseif (
                ($ids[1] ?? null) === T_STRING && $texts[1] === 'env' && ($texts[2] ?? null) === '('
                && ($ids[3] ?? null) === T_CONSTANT_ENCAPSED_STRING && $texts[3] === "'" . $envName . "'"
                && ($texts[4] ?? null) === ',' && ($ids[5] ?? null) === T_CONSTANT_ENCAPSED_STRING
                && ($texts[6] ?? null) === ')' && ($texts[7] ?? null) === ';'
            ) {
                $literal = $texts[5];
            } else {
                continue;
            }
            if (strlen($literal) < 2 || $literal[0] !== "'") {
                continue;
            }
            $found[$key] = strtr(substr($literal, 1, -1), ['\\\\' => '\\', "\\'" => "'"]);
        }
        return $found;
    }

    /**
     * テンプレート（config.inc.tpl）が env() で包んでいる変数と、その env() の名前（SSOT）
     *
     * @return array<string,string> 変数名 => env() の名前
     */
    public static function templateEnvNames(string $templatePath): array
    {
        $names = [];
        $template = file_get_contents($templatePath);
        preg_match_all('/^\$(\w+)\s*=\s*env\(\'(\w+)\'/m', $template, $m, PREG_SET_ORDER);
        foreach ($m as $row) {
            $names[$row[1]] = $row[2];
        }
        return $names;
    }

    /**
     * テンプレートの [+キー+] を、PHP のリテラルに置き換える。
     * 値は var_export() で出すので、引用符や \ や $ を含んでいても読み戻した値が変わらない。
     * strtr() で一度に置き換えるので、値の中のタグ風の文字列は置き換わらない。
     */
    public static function build(string $template, array $values): string
    {
        $replacePairs = [];
        foreach ($values as $key => $value) {
            $replacePairs["[+{$key}+]"] = var_export($value, true);
        }
        return strtr($template, $replacePairs);
    }
}
