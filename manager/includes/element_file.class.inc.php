<?php

require_once __DIR__ . '/element_body.class.inc.php';
require_once __DIR__ . '/element_manifest.class.inc.php';
require_once __DIR__ . '/element_manifest_writer.class.inc.php';
require_once __DIR__ . '/element_properties.class.inc.php';
require_once __DIR__ . '/element_types.class.inc.php';
require_once __DIR__ . '/guarded_file.class.inc.php';

/**
 * サイトの要素の本体のファイル（snippet.php・chunk.php など）の形と、読み書き・DB の写しの同期。
 *
 * ファイルは assets/ の下にあり URL で開けるので、1 行目に守りの行を置き、直接開かれたら何も出さずに終わらせる。
 * PHP の本体は続きがそのまま DB の本体になる行（PHP_GUARD）、HTML の本体は EvoGuardedFile::GUARD。
 * 同梱の要素の見分けと、実行する本体の決定は EvoElementBody が受け持つ
 */
final class EvoElementFile
{
    /** PHP の本体（snippet・plugin・module）の守りの行 */
    public const PHP_GUARD = "<?php defined('MODX_BASE_PATH') || exit;\n";

    /** 本体をファイルの中身にする。改行は変えない */
    public static function encode(string $type, string $body): string
    {
        return (self::isPhp($type) ? self::PHP_GUARD : EvoGuardedFile::GUARD) . $body;
    }

    /**
     * ファイルの中身を本体にする。1 行目がちょうど守りの行なら外す（行末は CRLF でもよい）。
     * 守りの行の無い PHP の本体は、先頭の <?php を外す。改行は変えない
     */
    public static function decode(string $type, string $source): string
    {
        $isPhp = self::isPhp($type);
        $guard = rtrim($isPhp ? self::PHP_GUARD : EvoGuardedFile::GUARD, "\n");
        $body = preg_replace('/\A' . preg_quote($guard, '/') . '(?:\r\n|\r|\n|\z)/', '', $source, 1, $count);
        if ($count || !$isPhp) {
            return $body;
        }
        return preg_replace('/\A<\?php(?:[ \t]*(?:\r\n|\r|\n)|[ \t]+)/', '', $source, 1);
    }

    /**
     * 守りの行の後ろに置くと Fatal error になる本体なら、その理由のキー。置けるなら null。
     * このエラーは実行の側で受け止められないので、当てはまる本体はファイルにしない
     *
     * - open_tag: 先頭が <?php などの開始タグ
     * - namespace: 名前空間の宣言（namespace\foo() の呼び出しは当てはまらない）
     * - declare: declare の strict_types・encoding（ticks は当てはまらない）
     */
    public static function refusal(string $type, string $body): ?string
    {
        if (!self::isPhp($type)) {
            return null;
        }
        if (preg_match('/\A\s*<\?/', $body)) {
            return 'open_tag';
        }
        $tokens = [];
        foreach (token_get_all('<?php ' . $body) as $token) {
            if (!is_array($token)) {
                $tokens[] = [$token, $token];
            } elseif (!in_array($token[0], [T_WHITESPACE, T_COMMENT, T_DOC_COMMENT], true)) {
                $tokens[] = [$token[0], $token[1]];
            }
        }
        // PHP 8 は A\B を 1 つの字句にする
        $names = defined('T_NAME_QUALIFIED') ? [T_STRING, T_NAME_QUALIFIED, '{'] : [T_STRING, '{'];
        foreach ($tokens as $i => [$id]) {
            // 後ろが名前か { のものだけが宣言（メソッド名の namespace や namespace\foo() を除く）
            if ($id === T_NAMESPACE && in_array($tokens[$i + 1][0] ?? null, $names, true)) {
                return 'namespace';
            }
            if ($id !== T_DECLARE) {
                continue;
            }
            for ($j = $i + 1; isset($tokens[$j]) && $tokens[$j][0] !== ')'; $j++) {
                if ($tokens[$j][0] === T_STRING
                    && in_array(strtolower($tokens[$j][1]), ['strict_types', 'encoding'], true)) {
                    return 'declare';
                }
            }
        }
        return null;
    }

    /**
     * 本体のファイルを書き、書いた中身の sha1 を返す
     *
     * @param string $relative サイトのルートからの相対パス（assets/ の下の .php）
     * @throws InvalidArgumentException パスか本体が、ファイルにできない形のとき（本体は先に refusal() で確かめる）
     * @throws EvoElementManifestWriteException 書けないとき
     */
    public static function write(string $relative, string $type, string $body, ?string $basePath = null): string
    {
        // 守りの行は PHP として動くファイルでだけ効く
        if (substr($relative, -4) !== '.php'
            || !EvoElementManifest::isValidPath(dirname($relative) . '/manifest.json')) {
            throw new InvalidArgumentException("Invalid element file path: {$relative}");
        }
        $refusal = self::refusal($type, $body);
        if ($refusal !== null) {
            throw new InvalidArgumentException("The body cannot be stored in a file: {$refusal}");
        }
        $contents = self::encode($type, $body);
        EvoElementManifestWriter::replaceFile($relative, $contents, $basePath);
        if (function_exists('opcache_invalidate')) {
            @opcache_invalidate(rtrim($basePath ?? MODX_BASE_PATH, '/') . '/' . $relative, true);
        }
        return sha1($contents);
    }

    /**
     * ファイルを正本にしたサイトの要素で、ファイルが前の同期（body_hash）と違えば、DB の本体の列と body_hash を書く。
     * キャッシュは消さない（呼び出し側が、まとめて 1 回消す）
     *
     * @param array $row 要素の DB の行（id・body_source・body_hash・manifest_path を含む）
     * @return bool 書いたら true。DB を正本にする行と、同梱の要素は何もせず false
     * @throws EvoElementManifestException manifest.json か本体のファイルを読めないとき
     */
    public static function sync(string $type, array $row): bool
    {
        if (!EvoElementBody::isFileRow($row)) {
            return false;
        }
        $manifest = EvoElementProperties::manifest((string) ($row['manifest_path'] ?? ''));
        // 同梱の要素の列には、サイトで手直しした本体を残す
        if (EvoElementBody::isBundled($manifest)) {
            return false;
        }
        $path = MODX_BASE_PATH . $manifest->directoryPath() . '/' . $manifest->file();
        $source = $manifest->type() === $type && $manifest->file() !== '' && is_readable($path)
            ? file_get_contents($path)
            : false;
        if ($source === false) {
            throw new EvoElementManifestException(
                [['path' => '/file', 'message' => '本体のファイルを読めません']],
                $manifest->relativePath()
            );
        }
        $hash = sha1($source);
        if ($hash === (string) ($row['body_hash'] ?? '')) {
            return false;
        }
        db()->table(EvoElementTypes::get($type)['table'])->where('id', (int) $row['id'])->update([
            EvoElementTypes::manifest($type)['body_field'] => self::decode($type, $source),
            'body_hash' => $hash,
        ]);
        return true;
    }

    private static function isPhp(string $type): bool
    {
        return (bool) EvoElementTypes::manifest($type)['body_php'];
    }
}
