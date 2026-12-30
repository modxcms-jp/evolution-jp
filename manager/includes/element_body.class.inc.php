<?php

require_once __DIR__ . '/element_manifest.class.inc.php';
require_once __DIR__ . '/element_properties.class.inc.php';

/**
 * 同梱の要素（スニペット・プラグイン・モジュール）の本体が、同梱のままか、サイトで手直しされたものかを見分ける。
 *
 * 比べるのは指紋（コメント・空白・改行の種類の違いは同じとみなす）。今の同梱の本体と、過去のバージョンの本体の指紋の一覧
 * （setup/bundled_element_bodies.php。release-* タグから .github/scripts/bundled-element-bodies.php で作る）のどちらとも
 * 違えば、手直しとみなす
 *
 * DB の行の body_source は、実行する本体の置き場所。'file' は同梱のファイル、'db'（列が無い行も）は本体の列
 */
final class EvoElementBody
{
    /** state(): 今の同梱の本体と同じ */
    public const CURRENT = 'current';
    /** state(): 過去のバージョンの同梱の本体と同じ */
    public const PAST = 'past';
    /** state(): どの同梱の本体とも違う */
    public const MODIFIED = 'modified';

    /** body_source: 同梱のファイルを実行する */
    public const SOURCE_FILE = 'file';
    /** body_source: 本体の列を実行する */
    public const SOURCE_DB = 'db';

    private const BUNDLED_PREFIX = 'modxcms-jp/';
    private const TYPES = ['snippet', 'plugin', 'module'];

    /** @var array<string, array<int, string>>|null 識別子 => 過去の本体の指紋 */
    private static $pastBodies;

    /** 同梱のファイルを実行する行か */
    public static function isFileRow(array $row): bool
    {
        return ($row['body_source'] ?? self::SOURCE_DB) === self::SOURCE_FILE;
    }

    /**
     * 実行に渡す本体。'db' の行は本体の列の値そのまま。'file' の行は、manifest.json の file を（読めれば）include して返す 1 行。
     * manifest.json を読めないときは何も実行しない 1 行（理由は、Props が null の要素として呼び出し側が記録する）
     *
     * @param string $type snippet・plugin・module
     * @param array $row 要素の DB の行
     * @return string|null 本体の列が NULL の 'db' の行は null
     */
    public static function code(string $type, array $row): ?string
    {
        if (!self::isFileRow($row)) {
            return $row[EvoElementTypes::manifest($type)['body_field']] ?? null;
        }
        try {
            $manifest = EvoElementProperties::manifest((string) ($row['manifest_path'] ?? ''));
        } catch (EvoElementManifestException $e) {
            return "return '';";
        }
        if ($manifest->file() === '') {
            $message = 'manifest.json に file が無いため、要素を実行しませんでした: ' . $manifest->relativePath();
            return 'evo()->logEvent(0, 3, ' . var_export($message, true) . ", 'Element body'); return '';";
        }
        $file = var_export($manifest->directoryPath() . '/' . $manifest->file(), true);
        return "return evo()->canRunElementFile({$file}) ? evo()->elementFileResult(include MODX_BASE_PATH . {$file}) : '';";
    }

    /** 'file' の行が実行するファイルの中身（編集画面が読むだけで出す）。読めなければ null */
    public static function fileBody(array $row): ?string
    {
        try {
            return EvoElementProperties::manifest((string) ($row['manifest_path'] ?? ''))->body();
        } catch (EvoElementManifestException $e) {
            return null;
        }
    }

    /**
     * 切り替えられる行（同梱の要素）の、同梱の manifest.json。同梱の要素でなければ null
     *
     * @throws EvoElementManifestException manifest.json か本体のファイルを読めないとき
     */
    public static function bundledManifest(string $type, array $row): ?EvoElementManifest
    {
        if ((string) ($row['manifest_path'] ?? '') === '') {
            return null;
        }
        $manifest = EvoElementProperties::manifest((string) $row['manifest_path']);
        return $manifest->type() === $type && self::isBundled($manifest) ? $manifest : null;
    }

    /**
     * 実行する本体を、同梱のファイル（SOURCE_FILE）か DB の列（SOURCE_DB）に切り替え、記録してキャッシュを消す。
     * 編集画面のボタン（a=153）と CLI（element:body）が使う。権限は呼び出し側で確かめる
     *
     * @param array $row 切り替える要素の DB の行（全部の列）
     * @param EvoElementManifest $manifest bundledManifest() の戻り値
     * @return bool すでに切り替え先のときは何も変えず false
     */
    public static function switchSource(string $type, array $row, EvoElementManifest $manifest, string $source): bool
    {
        if (!in_array($source, [self::SOURCE_FILE, self::SOURCE_DB], true)) {
            throw new InvalidArgumentException("Unknown body_source: {$source}");
        }
        if (($source === self::SOURCE_FILE) === self::isFileRow($row)) {
            return false;
        }
        $fields = ['body_source' => $source] + EvoElementTypes::stampFields($type, false);
        if ($type === 'module') {
            $fields['editedon'] = (int) request_time();
        }
        $field = EvoElementTypes::manifest($type)['body_field'];
        if ($source === self::SOURCE_DB && self::startsFromBundledBody($manifest, (string) ($row[$field] ?? ''))) {
            $fields[$field] = $manifest->body();
        }
        db()->table(EvoElementTypes::get($type)['table'])->where('id', (int) $row['id'])->update($fields);
        evo()->logEvent(0, 1, "Switched the code of {$type} '{$row['name']}' to {$source}", 'Element body', [
            'type' => $type,
            'id' => (int) $row['id'],
            'source' => $source,
        ]);
        evo()->clearCache();
        return true;
    }

    /**
     * 'db' に切り替えるとき、列の本体を今の同梱の本体に置き換えるか。列が空か、過去のバージョンの同梱の本体なら置き換える。
     * 違えば列の本体を続けて使う（今の同梱の本体と同じ動きの列は、サイトで足したコメントを消さないように残す）
     *
     * @throws EvoElementManifestException 今の同梱の本体を読めないとき
     */
    private static function startsFromBundledBody(EvoElementManifest $manifest, string $column): bool
    {
        return trim($column) === '' || self::state($manifest, $column) === self::PAST;
    }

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
