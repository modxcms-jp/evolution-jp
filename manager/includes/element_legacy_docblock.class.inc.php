<?php

require_once __DIR__ . '/element_manifest.class.inc.php';
require_once __DIR__ . '/element_properties.class.inc.php';

/**
 * 旧い雛形（*.install_base.tpl の先頭の DocBlock）の読み取り。読むだけで、DB にもファイルにも書かない。
 *
 * 読んだ内容を manifest.json と同じ形の配列にして返す。EvoElementManifest::fromArray() に渡せば、
 * manifest.json から読んだ要素と同じ扱いで検証・登録できる（外部の雛形をそのまま取り込める）。
 * 仕様は assets/docs/element-manifest.md の「旧 DocBlock の読み取り」。
 *
 * 読み方は install/functions.php の parse_docblock() と同じ（/** の次の @ で始まらない行が名前、
 * その次が説明、@internal @タグ 値 は @タグ 値）。値の無いタグは無いものとして読む。
 */
final class EvoLegacyDocblock
{
    /** @category の値 => 種類（EvoElementTypes のキー） */
    private const TYPES = [
        'snippet' => 'snippet',
        'chunk' => 'chunk',
        'plugin' => 'plugin',
        'module' => 'module',
        'template' => 'template',
        'tv' => 'tmplvar',
        'tmplvar' => 'tmplvar',
    ];

    /** TV のタグ => manifest.json のキー */
    private const TV_TAGS = [
        'caption' => 'caption',
        'input_type' => 'inputType',
        'input_options' => 'inputOptions',
        'input_default' => 'default',
        'output_widget' => 'outputWidget',
        'output_widget_params' => 'outputWidgetParams',
    ];

    /**
     * ファイルの DocBlock を読む。ファイルを読めないとき、DocBlock が無いときは null
     *
     * $type は種類（EvoElementTypes のキー）。置き場所で種類が決まる呼び出し側は渡す（@category より優先する）。
     * $type が EvoElementTypes のキーでなければ InvalidArgumentException（黙って @category に戻らない）。
     * $notes には、読み替えたものを移行のログ用に足す（fromLegacy の notes と同じキー name・kind・type・value。
     * kind が legacy_version のものは type が null で、直せなかった版の文字列を value に持つ。
     * kind が legacy_disabled のものは、プラグインの @disabled の値を value に持つ）
     *
     * @param array<int, array{name: string, kind: string, type: ?string, value: ?string}>|null $notes
     * @throws InvalidArgumentException
     */
    public static function parseFile(string $path, ?string $type = null, ?array &$notes = null): ?array
    {
        if (!is_file($path) || !is_readable($path)) {
            return null;
        }
        $source = file_get_contents($path);
        return $source === false ? null : self::parseSource($source, $type, $notes);
    }

    /**
     * ソースの最初の DocBlock を読む。DocBlock が無ければ null。$type・$notes は parseFile と同じ
     *
     * @param array<int, array{name: string, kind: string, type: ?string, value: ?string}>|null $notes
     * @throws InvalidArgumentException
     */
    public static function parseSource(string $source, ?string $type = null, ?array &$notes = null): ?array
    {
        if ($type !== null && !in_array($type, self::TYPES, true)) {
            throw new InvalidArgumentException("知らない種類です: {$type}");
        }
        $lines = self::docblockLines($source);
        if ($lines === null) {
            return null;
        }

        $name = null;
        $description = null;
        $tags = [];
        foreach ($lines as $line) {
            if (preg_match('/^\s+\*\s+@([^\s]+)\s+(.+)/', $line, $m)) {
                $tag = trim($m[1]);
                $value = trim($m[2]);
                if ($name === null || $tag === '' || $value === '') {
                    continue;
                }
                if ($tag === 'internal') {
                    if (!preg_match('/@([^\s]+)\s+(.+)/', $value, $inner)) {
                        continue;
                    }
                    $tag = trim($inner[1]);
                    $value = trim($inner[2]);
                    if ($tag === '' || $value === '') {
                        continue;
                    }
                }
                $tags[$tag][] = $value;
                $description = $description ?? '';
                continue;
            }
            if (preg_match('/^\s+\*\s+([^@].+)/', $line, $m)) {
                $text = trim($m[1]);
                if ($name === null) {
                    $name = $text;
                } elseif ($description === null) {
                    $description = $text;
                }
            }
        }
        if ($name === null) {
            return null;
        }

        $notes = [];
        return self::toManifest($name, $description ?? '', $tags, $type, $notes);
    }

    /** 最初の /** から次の * / の手前までの行。無ければ null */
    private static function docblockLines(string $source): ?array
    {
        $found = false;
        $lines = [];
        foreach (preg_split('/\r\n|\r|\n/', $source) as $line) {
            if (!$found) {
                $found = strpos($line, '/**') !== false;
                continue;
            }
            if (preg_match('/^\s*\*\/\s*$/', $line)) {
                break;
            }
            $lines[] = $line;
        }
        return $found ? $lines : null;
    }

    /**
     * @param array<string, string[]> $tags タグ => 値（出てきた順。同じタグを重ねて書いたとき用）
     * @param array<int, array{name: string, kind: string, type: ?string, value: ?string}> $notes
     */
    private static function toManifest(string $name, string $description, array $tags, ?string $type, array &$notes): array
    {
        $last = static function (string $tag) use ($tags): string {
            return isset($tags[$tag]) ? end($tags[$tag]) : '';
        };

        $elementName = $last('name') !== '' ? $last('name') : $name;
        if ($type === null) {
            $type = self::TYPES[strtolower($last('category'))] ?? null;
        }

        $data = [
            'schemaVersion' => EvoElementManifest::SCHEMA_VERSION,
            'name' => 'local/' . $elementName,
        ];
        if ($type !== null) {
            $data['type'] = $type;
        }
        $data['elementName'] = $elementName;

        if ($description !== '') {
            $data['description'] = $description;
        }
        if ($last('modx_category') !== '') {
            $data['category'] = $last('modx_category');
        }
        $version = EvoElementManifest::normalizeVersion($last('version'));
        if ($version !== '') {
            $data['version'] = $version;
        } elseif ($last('version') !== '') {
            $notes[] = ['name' => $elementName, 'kind' => 'legacy_version', 'type' => null, 'value' => $last('version')];
        }
        if ($last('license') !== '') {
            $data['license'] = $last('license');
        }
        $authors = self::authors($tags['author'] ?? []);
        if ($authors) {
            $data['authors'] = $authors;
        }
        if (preg_match('~^https?://\S+$~', $last('link'))) {
            $data['homepage'] = $last('link');
        }
        $installSet = array_values(array_intersect(['base', 'sample'], self::split($last('installset'))));
        if ($installSet) {
            $data['installSet'] = $installSet;
        }
        if ($type === 'chunk') {
            // チャンクは @overwrite false でなければ、アップデートで上書きする雛形として読む
            $data['upgrade'] = $last('overwrite') !== 'false';
        }

        $keys = $type === null ? [] : EvoElementTypes::manifest($type)['keys'];
        if (in_array('properties', $keys, true) && $last('properties') !== '') {
            $parsed = EvoElementProperties::fromLegacy($last('properties'), null);
            $notes = array_merge($notes, $parsed['notes']);
            if ($parsed['definitions']) {
                $data['properties'] = $parsed['definitions'];
            }
        }
        if (in_array('events', $keys, true) && self::split($last('events'))) {
            $data['events'] = self::split($last('events'));
        }
        if ($type === 'plugin' && $last('disabled') !== '') {
            // manifest.json に無い項目。旧い雛形の経路だけ、インストーラーが無効で入れるために読む
            $notes[] = ['name' => $elementName, 'kind' => 'legacy_disabled', 'type' => null, 'value' => $last('disabled')];
        }
        if (in_array('legacyNames', $keys, true) && self::split($last('legacy_names'))) {
            $data['legacyNames'] = self::split($last('legacy_names'));
        }
        if (in_array('guid', $keys, true) && $last('guid') !== '') {
            $data['guid'] = $last('guid');
        }
        if (in_array('sharedParams', $keys, true) && $last('shareparams') !== '') {
            $data['sharedParams'] = $last('shareparams') === '1';
        }
        if ($type === 'tmplvar') {
            foreach (self::TV_TAGS as $tag => $key) {
                if ($last($tag) !== '') {
                    $data[$key] = $last($tag);
                }
            }
            if (self::split($last('template_assignments'))) {
                $data['templateAssignments'] = self::split($last('template_assignments'));
            }
        }
        return $data;
    }

    /**
     * @param string[] $lines @author の値（名前のあとに URL を書けば homepage にする）
     * @return array<int, array{name: string, homepage?: string}>
     */
    private static function authors(array $lines): array
    {
        $authors = [];
        foreach ($lines as $line) {
            $author = ['name' => $line];
            if (preg_match('~^(.*\S)\s+(https?://\S+)$~', $line, $m)) {
                $author = ['name' => $m[1], 'homepage' => $m[2]];
            }
            $authors[] = $author;
        }
        return $authors;
    }

    /**
     * カンマ区切りを、空と重複を除いた配列にする
     *
     * @return string[]
     */
    private static function split(string $value): array
    {
        $items = [];
        foreach (explode(',', $value) as $item) {
            $item = trim($item);
            if ($item !== '') {
                $items[$item] = $item;
            }
        }
        return array_values($items);
    }
}
