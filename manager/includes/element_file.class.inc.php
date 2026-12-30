<?php

require_once __DIR__ . '/element_body.class.inc.php';
require_once __DIR__ . '/element_manifest.class.inc.php';
require_once __DIR__ . '/element_manifest_writer.class.inc.php';
require_once __DIR__ . '/element_properties.class.inc.php';
require_once __DIR__ . '/element_types.class.inc.php';
require_once __DIR__ . '/guarded_file.class.inc.php';

/**
 * サイトの要素の「ファイルにも保存する」。要素は DB の内容で動き、manifest.json と本体のファイル（<種類>.php）は、
 * DB と行き来する写し。仕様は assets/docs/element-manifest.md の「ファイルへの保存」
 *
 * 状態は「manifest_path が assets/elements/ の下か」（isMirrored()）だけを DB に持ち、内容が違うかは開くたびに比べる（differences()）。
 *
 * 本体のファイルは assets/ の下にあり URL で開けるので、1 行目に守りの行を置き、直接開かれたら何も出さずに終わらせる。
 * PHP の本体は PHP_GUARD、HTML の本体は EvoGuardedFile::GUARD。
 *
 * 操作の権限（canSaveElement）は呼び出し側で確かめる。失敗は EvoElementManifestWriteException
 */
final class EvoElementFile
{
    /** PHP の本体（snippet・plugin・module）の守りの行 */
    public const PHP_GUARD = "<?php defined('MODX_BASE_PATH') || exit;\n";

    private const BOM = "\xEF\xBB\xBF";

    /** 本体をファイルの中身にする。改行は LF にする */
    public static function encode(string $type, string $body): string
    {
        return (self::isPhp($type) ? self::PHP_GUARD : EvoGuardedFile::GUARD) . self::lineFeeds($body);
    }

    /**
     * ファイルの中身を本体にする。先頭の BOM と、ちょうど守りの行である 1 行目を外す（行末は CRLF でもよい）。
     * 守りの行の無い PHP の本体は、先頭の <?php を外す。改行は変えない
     */
    public static function decode(string $type, string $source): string
    {
        if (strncmp($source, self::BOM, 3) === 0) {
            $source = (string) substr($source, 3);
        }
        $isPhp = self::isPhp($type);
        $guard = rtrim($isPhp ? self::PHP_GUARD : EvoGuardedFile::GUARD, "\n");
        $body = preg_replace('/\A' . preg_quote($guard, '/') . '(?:\r\n|\r|\n|\z)/', '', $source, 1, $count);
        if ($count || !$isPhp) {
            return $body;
        }
        return preg_replace('/\A<\?php(?:[ \t]*(?:\r\n|\r|\n)|[ \t]+)/', '', $source, 1);
    }

    /** ファイルにも保存している要素の行か */
    public static function isMirrored(array $row): bool
    {
        return EvoElementManifest::isSitePath((string) ($row['manifest_path'] ?? ''));
    }

    /**
     * サイトの要素の manifest.json を読む。本体のファイルは <種類>.php に決まっているので、file の指す先は確かめない
     *
     * @throws EvoElementManifestException
     */
    public static function manifest(string $path, ?string $basePath = null): EvoElementManifest
    {
        return EvoElementManifest::fromFile($path, $basePath, false);
    }

    /**
     * DB の行とファイルで内容が違う所の名前（本体のファイル名と manifest.json のキー。ファイルが無い・読めないときは
     * その文）。空なら同じ
     *
     * @param array $row ファイルにも保存している要素の DB の行（全部の列）
     * @return string[]
     */
    public static function differences(string $type, array $row, ?string $basePath = null): array
    {
        $base = rtrim($basePath ?? MODX_BASE_PATH, '/') . '/';
        $path = (string) $row['manifest_path'];
        if (!is_file($base . $path)) {
            return [sprintf(lang('element_file_missing'), 'manifest.json')];
        }
        try {
            $manifest = self::manifest($path, $basePath);
        } catch (EvoElementManifestException $e) {
            return [sprintf(lang('element_file_unreadable'), 'manifest.json')];
        }
        if ($manifest->type() !== $type) {
            return ['type'];
        }
        try {
            $composed = EvoElementManifestWriter::composeFromDb(
                $type,
                (int) ($row['id'] ?? 0),
                $row,
                self::definitions($row)
            );
        } catch (EvoElementManifestWriteException $e) {
            return [$e->userMessage()];
        }

        $names = [];
        $field = EvoElementTypes::manifest($type)['body_field'];
        if ($field !== null) {
            $file = self::bodyPath($type, $path);
            $contents = self::readBody($type, $path, $base);
            if ($contents === null) {
                $exists = is_file($base . $file) || is_link($base . $file);
                $names[] = sprintf(lang($exists ? 'element_file_unreadable' : 'element_file_missing'), basename($file));
            } elseif (self::lineFeeds($contents) !== self::encode($type, (string) ($row[$field] ?? ''))) {
                $names[] = basename($file);
            }
        }
        $data = $manifest->toArray();
        foreach (EvoElementManifestWriter::EXCHANGE_KEYS as $key) {
            if (self::comparable($key, $composed) !== self::comparable($key, $data)) {
                $names[] = $key;
            }
        }
        return $names;
    }

    /**
     * 「ファイルにも保存する」。置き場所にファイルが無ければ DB から作り、この要素のファイルがあれば書かずにつなぐ。
     * すでにファイルにも保存している要素には何もしない
     *
     * @return array{path: string, created: bool} created が偽なら、ファイルを書いていない
     * @throws EvoElementManifestWriteException
     */
    public static function startMirror(string $type, int $id): array
    {
        return self::logged('start', $type, $id, static function () use ($type, $id): array {
            $row = self::row($type, $id);
            if (self::isMirrored($row)) {
                return ['path' => (string) $row['manifest_path'], 'created' => false];
            }
            $definition = EvoElementTypes::get($type);
            $name = (string) $row[$definition['name_field']];
            $base = rtrim(MODX_BASE_PATH, '/') . '/';
            $relative = EvoElementManifestWriter::relativePath($type, $name, $id);

            $info = EvoElementProperties::inspect($row);
            $linked = (string) $info['path'];
            // 同梱・外から入れたチャンクとテンプレートは DB の本体で動いているので、assets/elements/ に新しく作る
            if ($info['state'] === 'manifest' && !in_array($type, ['chunk', 'template'], true)) {
                throw new EvoElementManifestWriteException('already_linked', [$linked]);
            }
            // つながった先のファイルがあるのに読めないとき。つなぎ替えると、直す手掛かりが失われる
            if ($info['state'] === 'manifest_error' && EvoElementManifest::isValidPath($linked) && is_file($base . $linked)) {
                throw new EvoElementManifestWriteException('broken_existing', [$linked, EvoElementManifestWriter::reasons($info['errors'])]);
            }

            $prepared = EvoElementManifestWriter::prepare($info['definitions'], $info['values']);
            $fields = ['manifest_path' => $relative];
            // properties の列を持つのはスニペット・プラグイン・モジュールだけ
            if (array_key_exists('properties', $row)) {
                $fields['properties'] = EvoElementProperties::encode($prepared['keep'], $prepared['definitions']);
            }
            $composed = EvoElementManifestWriter::composeFromDb($type, $id, $fields + $row, $prepared['definitions']);

            if (!EvoElementManifestWriter::isInsideAssets($base, $base . dirname($relative))) {
                throw new EvoElementManifestWriteException('outside_assets', [dirname($relative)], 3);
            }
            if (db()->table($definition['table'])->where('manifest_path', $relative)->where('id', '!=', $id)->exists()) {
                throw new EvoElementManifestWriteException('shared', [$relative]);
            }

            $created = false;
            $body = $definition['manifest']['body_field'] === null ? null : $base . self::bodyPath($type, $relative);
            if (is_file($base . $relative) || is_link($base . $relative)) {
                try {
                    $existing = self::manifest($relative);
                } catch (EvoElementManifestException $e) {
                    throw new EvoElementManifestWriteException('broken_existing', [$relative, EvoElementManifestWriter::reasons($e->errors())]);
                }
                if ($existing->type() !== $type || $existing->elementName() !== $name) {
                    throw new EvoElementManifestWriteException('other_element', [$relative]);
                }
            } elseif ($body === null || (!is_file($body) && !is_link($body))) {
                self::writeFiles($type, $fields + $row, $composed);
                $created = true;
            }

            // 同梱のファイルを失った行をつなぎ直すと、実行するファイルが無いので、本体の列を実行する
            if (EvoElementBody::isFileRow($row)) {
                $fields['body_source'] = EvoElementBody::SOURCE_DB;
            }
            db()->table($definition['table'])->where('id', $id)->update($fields + EvoElementTypes::stampFields($type, false));
            evo()->clearCache();
            self::log('Saving the element to files too', $type, $id, $relative);
            return ['path' => $relative, 'created' => $created];
        });
    }

    /** 「ファイルへの保存をやめる」。ファイルは残す */
    public static function stopMirror(string $type, int $id): void
    {
        self::logged('stop', $type, $id, static function () use ($type, $id): void {
            $row = self::row($type, $id);
            if (!self::isMirrored($row)) {
                return;
            }
            db()->table(EvoElementTypes::get($type)['table'])->where('id', $id)
                ->update(['manifest_path' => ''] + EvoElementTypes::stampFields($type, false));
            self::log('Stopped saving the element to files', $type, $id, (string) $row['manifest_path']);
        });
    }

    /** DB の内容をファイルに書く。DB は変えない */
    public static function export(string $type, int $id): void
    {
        self::logged('export', $type, $id, static function () use ($type, $id): void {
            $row = self::mirroredRow($type, $id);
            $data = EvoElementManifestWriter::composeFromDb($type, $id, $row, self::definitions($row));
            try {
                $existing = self::manifest((string) $row['manifest_path']);
                // 元のファイルの、DB と行き来しないキー（license・requires など）を残す。種類が違うファイルのキーは引き継がない
                if ($existing->type() === $type) {
                    $data = EvoElementManifestWriter::merge(json_decode($existing->source(), true), $data);
                }
            } catch (EvoElementManifestException $e) {
                // 無い・読めないファイルは、DB の内容で作り直す
            }
            self::writeFiles($type, $row, $data);
        });
    }

    /**
     * ファイルの内容を DB に読み込む。確かめを全部通ってから書く。名前・設定値・モジュールの guid は変えない
     *
     * @return array{file_name: ?string, write_error: ?string} file_name は、ファイルの elementName が DB の名前と違うときの
     *         その名前。write_error は、読み込んだあと本体のファイルを守りの行つきに直せなかったときの理由
     * @throws EvoElementManifestWriteException
     */
    public static function import(string $type, int $id): array
    {
        return self::logged('import', $type, $id, static function () use ($type, $id): array {
            $row = self::mirroredRow($type, $id);
            $definition = EvoElementTypes::get($type);
            $base = rtrim(MODX_BASE_PATH, '/') . '/';
            $path = (string) $row['manifest_path'];
            try {
                $manifest = self::manifest($path);
            } catch (EvoElementManifestException $e) {
                throw new EvoElementManifestWriteException('unreadable', [$path, EvoElementManifestWriter::reasons($e->errors())]);
            }
            if ($manifest->type() !== $type) {
                throw new EvoElementManifestWriteException('wrong_type', [$path, $manifest->type()]);
            }
            $unmet = EvoElementProperties::unmetRequirements($manifest);
            if ($unmet) {
                $described = EvoElementProperties::describeUnmet($unmet);
                throw new EvoElementManifestWriteException('requires_unmet', [$described['required'], $described['current']]);
            }
            $eventIds = self::idsByName('system_eventnames', 'name', $manifest->events(), 'unknown_events');
            $tv = $manifest->tv();
            $templateIds = self::idsByName('site_templates', 'templatename', $tv['templateAssignments'], 'unknown_templates');

            $field = $definition['manifest']['body_field'];
            $contents = null;
            if ($field !== null) {
                $contents = self::readBody($type, $path, $base);
                if ($contents === null) {
                    throw new EvoElementManifestWriteException('body_missing', [self::bodyPath($type, $path)]);
                }
            }

            $data = $manifest->toArray();
            $fields = [
                'version' => $manifest->version(),
                'description' => $manifest->description(),
                'category' => manager()->resolveElementCategory(0, $manifest->category()),
            ];
            if ($field !== null) {
                $fields[$field] = self::decode($type, $contents);
            }
            if (in_array('properties', $definition['manifest']['keys'], true)) {
                $fields['properties'] = EvoElementProperties::encode(
                    EvoElementProperties::decode((string) $row['properties'])['values'],
                    $manifest->properties()
                );
            }
            if ($type === 'module') {
                $fields['enable_sharedparams'] = (int) $manifest->sharedParams();
            }
            if ($type === 'tmplvar') {
                foreach (EvoElementManifestWriter::TV_COLUMNS as $key => $column) {
                    $fields[$column] = (string) ($data[$key] ?? '');
                }
            }
            $fields += EvoElementTypes::stampFields($type, false);

            db()->query('START TRANSACTION');
            try {
                db()->table($definition['table'])->where('id', $id)->update($fields);
                if ($type === 'plugin') {
                    self::bindEvents($id, $eventIds);
                }
                if ($type === 'tmplvar') {
                    self::assignTemplates($id, $templateIds);
                }
                db()->query('COMMIT');
            } catch (Throwable $e) {
                db()->query('ROLLBACK', false);
                throw $e;
            }
            evo()->clearCache();
            self::log('Imported the files into the element', $type, $id, $path);

            $writeError = null;
            if ($field !== null && self::lineFeeds($contents) !== self::encode($type, $fields[$field])) {
                try {
                    EvoElementManifestWriter::replaceFile(self::bodyPath($type, $path), self::encode($type, $fields[$field]));
                } catch (EvoElementManifestWriteException $e) {
                    $writeError = $e->userMessage();
                }
            }
            return [
                'file_name' => $manifest->elementName() === $row[$definition['name_field']] ? null : $manifest->elementName(),
                'write_error' => $writeError,
            ];
        });
    }

    /**
     * 本体、manifest.json の順にファイルを書く。どれも書けることを確かめてから書き始める
     *
     * @param array $row 要素の DB の行（manifest_path を含む）
     * @param array<string, mixed> $data manifest.json の中身
     * @throws EvoElementManifestWriteException
     */
    private static function writeFiles(string $type, array $row, array $data): void
    {
        $path = (string) $row['manifest_path'];
        try {
            EvoElementManifest::fromArray($data, $path);
        } catch (EvoElementManifestException $e) {
            throw new EvoElementManifestWriteException('invalid', [EvoElementManifestWriter::reasons($e->errors())]);
        }
        $json = json_encode($data, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE);
        if ($json === false) {
            throw new EvoElementManifestWriteException('invalid', [json_last_error_msg()]);
        }

        $files = [];
        $field = EvoElementTypes::manifest($type)['body_field'];
        if ($field !== null) {
            $files[self::bodyPath($type, $path)] = self::encode($type, (string) ($row[$field] ?? ''));
        }
        $files[$path] = $json . "\n";
        foreach (array_keys($files) as $file) {
            EvoElementManifestWriter::assertReplaceable($file);
        }
        foreach ($files as $file => $contents) {
            EvoElementManifestWriter::replaceFile($file, $contents);
        }
        EvoElementProperties::forgetManifests();
    }

    /** 本体のファイルの、サイトのルートからの相対パス */
    private static function bodyPath(string $type, string $manifestPath): string
    {
        return dirname($manifestPath) . "/{$type}.php";
    }

    /** 本体のファイルの中身。無い・読めない・manifest.json のフォルダーの外を指すときは null */
    private static function readBody(string $type, string $manifestPath, string $base): ?string
    {
        $file = realpath($base . self::bodyPath($type, $manifestPath));
        $directory = realpath($base . dirname($manifestPath));
        if ($file === false || $directory === false || strpos($file, $directory . DIRECTORY_SEPARATOR) !== 0
            || !is_file($file) || !is_readable($file)) {
            return null;
        }
        $contents = file_get_contents($file);
        return $contents === false ? null : $contents;
    }

    /** DB の行の定義（列の無い種類と、定義の無い行は空） */
    private static function definitions(array $row): array
    {
        return EvoElementProperties::decode((string) ($row['properties'] ?? ''))['definitions'] ?? [];
    }

    /**
     * manifest.json の 1 つのキーを、比べる形にする。無いキーは空の値、改行は LF、順を問わない一覧は並べ替える
     *
     * @param array<string, mixed> $data
     * @return mixed
     */
    private static function comparable(string $key, array $data)
    {
        if ($key === 'sharedParams') {
            return !empty($data[$key]);
        }
        if (in_array($key, ['events', 'templateAssignments'], true)) {
            $list = $data[$key] ?? [];
            sort($list, SORT_STRING);
            return $list;
        }
        if ($key === 'properties') {
            $properties = array_map([EvoElementManifest::class, 'normalizeProperty'], $data[$key] ?? []);
            array_walk_recursive($properties, static function (&$value) {
                if (is_string($value)) {
                    $value = self::lineFeeds($value);
                }
            });
            return $properties;
        }
        return self::lineFeeds((string) ($data[$key] ?? ''));
    }

    /**
     * 名前の一覧を id の一覧にする。表に無い名前があれば、その名前を挙げて例外
     *
     * @param string[] $names
     * @return int[]
     */
    private static function idsByName(string $table, string $column, array $names, string $errorKey): array
    {
        $rows = db()->table($table)->whereIn($column, $names)->get(['id', $column]);
        $unknown = array_diff($names, array_column($rows, $column));
        if ($unknown) {
            throw new EvoElementManifestWriteException($errorKey, [implode(', ', $unknown)]);
        }
        return array_map('intval', array_column($rows, 'id'));
    }

    /** プラグインのイベントを $eventIds にそろえる。残るイベントの実行順は変えず、増えたイベントは末尾にする */
    private static function bindEvents(int $pluginId, array $eventIds): void
    {
        $current = array_map('intval', db()->table('site_plugin_events')->where('pluginid', $pluginId)->column('evtid'));
        $removed = array_diff($current, $eventIds);
        if ($removed) {
            db()->table('site_plugin_events')->where('pluginid', $pluginId)->whereIn('evtid', $removed)->delete();
        }
        foreach (array_diff($eventIds, $current) as $eventId) {
            $last = db()->table('site_plugin_events')->where('evtid', $eventId)->orderBy('priority', 'desc')->value('priority');
            db()->table('site_plugin_events')->insert([
                'pluginid' => $pluginId,
                'evtid' => $eventId,
                'priority' => (int) $last + 1,
            ]);
        }
    }

    /** テンプレート変数の割り当てを $templateIds にそろえる。残る割り当ての並び順は変えない */
    private static function assignTemplates(int $tmplvarId, array $templateIds): void
    {
        $current = array_map('intval', db()->table('site_tmplvar_templates')->where('tmplvarid', $tmplvarId)->column('templateid'));
        $removed = array_diff($current, $templateIds);
        if ($removed) {
            db()->table('site_tmplvar_templates')->where('tmplvarid', $tmplvarId)->whereIn('templateid', $removed)->delete();
        }
        foreach (array_diff($templateIds, $current) as $templateId) {
            db()->table('site_tmplvar_templates')->insert(['tmplvarid' => $tmplvarId, 'templateid' => $templateId]);
        }
    }

    private static function row(string $type, int $id): array
    {
        $definition = EvoElementTypes::get($type);
        $row = $definition && $id > 0 ? db()->table($definition['table'])->where('id', $id)->first() : null;
        if (!$row) {
            throw new EvoElementManifestWriteException('not_found');
        }
        return $row;
    }

    /** ファイルにも保存している要素の行。ほかの要素のファイル（同梱のものなど）を読み書きしないために確かめる */
    private static function mirroredRow(string $type, int $id): array
    {
        $row = self::row($type, $id);
        if (!self::isMirrored($row)) {
            throw new EvoElementManifestWriteException('not_linked');
        }
        return $row;
    }

    /** $work の失敗をログに残して、そのまま投げる */
    private static function logged(string $operation, string $type, int $id, callable $work)
    {
        try {
            return $work();
        } catch (EvoElementManifestWriteException $e) {
            evo()->logEvent(0, $e->level(), "Element file operation failed: {$e->key()}", 'Element file', [
                'operation' => $operation,
                'type' => $type,
                'id' => $id,
                'reason' => $e->key(),
                'args' => $e->args(),
            ]);
            throw $e;
        }
    }

    private static function log(string $message, string $type, int $id, string $path): void
    {
        evo()->logEvent(0, 1, $message, 'Element file', ['type' => $type, 'id' => $id, 'path' => $path]);
    }

    private static function lineFeeds(string $text): string
    {
        return str_replace(["\r\n", "\r"], "\n", $text);
    }

    private static function isPhp(string $type): bool
    {
        return (bool) EvoElementTypes::manifest($type)['body_php'];
    }
}
