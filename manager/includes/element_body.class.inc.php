<?php

require_once __DIR__ . '/element_manifest.class.inc.php';

/**
 * 同梱の要素（スニペット・プラグイン・モジュール）の本体が、同梱のままか、サイトで手直しされたものかを見分ける。
 *
 * 比べるのは指紋（コメント・空白・改行の種類の違いは同じとみなす）。今の同梱の本体と、過去のバージョンの本体の指紋の一覧
 * （setup/bundled_element_bodies.php。release-* タグから .github/scripts/bundled-element-bodies.php で作る）のどちらとも
 * 違えば、手直しとみなす
 */
final class EvoElementBody
{
    /** state(): 今の同梱の本体と同じ */
    public const CURRENT = 'current';
    /** state(): 過去のバージョンの同梱の本体と同じ */
    public const PAST = 'past';
    /** state(): どの同梱の本体とも違う */
    public const MODIFIED = 'modified';

    private const BUNDLED_PREFIX = 'modxcms-jp/';
    private const TYPES = ['snippet', 'plugin', 'module'];

    /** @var array<string, array<int, string>>|null 識別子 => 過去の本体の指紋 */
    private static $pastBodies;

    /** 本体の指紋。先頭の <?php、開始タグ・空白・コメント・DocBlock を除いた字句の並びで作る（字句の番号は PHP の版で変わるので入れない） */
    public static function fingerprint(string $body): string
    {
        $body = str_replace(["\r\n", "\r"], "\n", $body);
        $body = preg_replace('/\A\s*<\?php(?=\s|\z)/', '', $body);
        $parts = [];
        foreach (token_get_all('<?php ' . $body) as $token) {
            if (!is_array($token)) {
                $parts[] = $token;
                continue;
            }
            if (in_array($token[0], [T_OPEN_TAG, T_WHITESPACE, T_COMMENT, T_DOC_COMMENT], true)) {
                continue;
            }
            $parts[] = $token[1];
        }
        return sha1(implode("\x1f", $parts));
    }

    /** 本体を見分ける対象の、同梱の要素の定義か */
    public static function isBundled(EvoElementManifest $manifest): bool
    {
        return in_array($manifest->type(), self::TYPES, true)
            && strpos($manifest->identifier(), self::BUNDLED_PREFIX) === 0
            && $manifest->file() !== '';
    }

    /**
     * $body（DB の本体）が、同梱のどの本体と同じか。$manifest はファイルから読んだ、isBundled() の定義を渡す
     *
     * @return string CURRENT・PAST・MODIFIED
     * @throws EvoElementManifestException 今の同梱の本体を読めないとき
     */
    public static function state(EvoElementManifest $manifest, string $body): string
    {
        $current = $manifest->body();
        $fingerprint = self::fingerprint($body);
        if ($current !== null && self::fingerprint($current) === $fingerprint) {
            return self::CURRENT;
        }
        self::$pastBodies = self::$pastBodies ?? require __DIR__ . '/setup/bundled_element_bodies.php';
        return in_array($fingerprint, self::$pastBodies[$manifest->identifier()] ?? [], true) ? self::PAST : self::MODIFIED;
    }

    /**
     * 今の本体か、過去のバージョンの本体と同じか（手直しされていないか）
     *
     * @throws EvoElementManifestException 今の同梱の本体を読めないとき
     */
    public static function isBundledBody(EvoElementManifest $manifest, string $body): bool
    {
        return self::state($manifest, $body) !== self::MODIFIED;
    }
}
