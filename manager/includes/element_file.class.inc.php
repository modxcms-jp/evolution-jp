<?php

require_once __DIR__ . '/element_manifest.class.inc.php';
require_once __DIR__ . '/element_manifest_writer.class.inc.php';
require_once __DIR__ . '/element_types.class.inc.php';
require_once __DIR__ . '/guarded_file.class.inc.php';

/**
 * サイトの要素の本体のファイル（snippet.php・chunk.php など）の形と、読み書き。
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
     * 本体のファイルを書く
     *
     * @param string $relative サイトのルートからの相対パス（assets/ の下の .php）
     * @throws InvalidArgumentException パスがファイルにできない形のとき
     * @throws EvoElementManifestWriteException 書けないとき
     */
    public static function write(string $relative, string $type, string $body, ?string $basePath = null): void
    {
        // 守りの行は PHP として動くファイルでだけ効く
        if (substr($relative, -4) !== '.php'
            || !EvoElementManifest::isValidPath(dirname($relative) . '/manifest.json')) {
            throw new InvalidArgumentException("Invalid element file path: {$relative}");
        }
        EvoElementManifestWriter::replaceFile($relative, self::encode($type, $body), $basePath);
    }

    private static function isPhp(string $type): bool
    {
        return (bool) EvoElementTypes::manifest($type)['body_php'];
    }
}
