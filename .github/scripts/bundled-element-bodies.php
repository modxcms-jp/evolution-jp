<?php
/**
 * 同梱の要素（スニペット・プラグイン・モジュール）の、過去のバージョンの本体の指紋を release-* タグから集めて、
 * manager/includes/setup/bundled_element_bodies.php に書く（Issue #2553）。今の本体と同じ指紋は書かない。
 *
 * アップデーターは、DB の本体がこの一覧か今の本体と同じなら手直しなしとみなす（EvoElementBody）。
 * 同梱の要素の本体を変えたときと、本体の違うリリースのタグを足したときは、流し直してコミットする
 * （忘れは element-version-lint.php が検出する）。
 *
 * タグから読む本体:
 * - manifest.json の file（assets/{snippets,plugins,modules}/<名前>/）
 * - 旧い雛形: install/<種類>.<名前>.tpl、install/assets/<種類>/*.tpl、assets/<種類>/ の *.install_base.tpl。
 *   同じ種類・elementName の今の要素の、過去の本体とみなす
 *
 * 実行: php .github/scripts/bundled-element-bodies.php [--root=<ルート>]
 * 要 git と release-* タグ。
 */

/** git を、シェルを通さず引数の配列で実行する（PHP 7.4 以上の proc_open）。[終了コード, 標準出力] を返す */
function git($root, array $args)
{
    $proc = proc_open(
        array_merge(['git', '-C', $root], $args),
        [1 => ['pipe', 'w'], 2 => ['pipe', 'w']],
        $pipes
    );
    if (!is_resource($proc)) {
        fwrite(STDERR, "git を実行できません\n");
        exit(2);
    }
    $out = stream_get_contents($pipes[1]);
    stream_get_contents($pipes[2]);
    fclose($pipes[1]);
    fclose($pipes[2]);
    return [proc_close($proc), $out];
}

/**
 * 今の同梱の要素。$root の manager/includes を読み込んでから呼ぶ
 *
 * @return array<string, EvoElementManifest> 識別子 => 定義
 */
function bundledManifests($root)
{
    $manifests = [];
    foreach (['snippets', 'plugins', 'modules'] as $dir) {
        foreach ((array)glob($root . '/assets/' . $dir . '/*/manifest.json') as $file) {
            $manifest = EvoElementManifest::fromFile(substr($file, strlen($root) + 1), $root);
            if (EvoElementBody::isBundled($manifest)) {
                $manifests[$manifest->identifier()] = $manifest;
            }
        }
    }
    ksort($manifests);
    return $manifests;
}

/**
 * タグに入っている、今の同梱の要素にあたる本体
 *
 * @param array<string, EvoElementManifest> $manifests bundledManifests() の戻り値
 * @return array<int, array{identifier: string, path: string, body: string}>
 */
function bundledTagBodies($root, $tag, array $manifests)
{
    static $blobs = [];

    [$code, $list] = git($root, ['ls-tree', '-r', '-z', $tag, '--', 'assets', 'install']);
    if ($code !== 0) {
        fwrite(STDERR, "タグ {$tag} を読めません\n");
        exit(2);
    }
    $files = [];
    foreach (array_filter(explode("\0", $list)) as $line) {
        [$meta, $path] = explode("\t", $line, 2);
        $files[$path] = explode(' ', $meta)[2];
    }
    $read = static function ($path) use ($root, $files, &$blobs) {
        $hash = $files[$path];
        if (!isset($blobs[$hash])) {
            [$code, $blobs[$hash]] = git($root, ['cat-file', 'blob', $hash]);
            if ($code !== 0) {
                fwrite(STDERR, "{$path} を git から取り出せません\n");
                exit(2);
            }
        }
        return $blobs[$hash];
    };

    $byName = [];
    foreach ($manifests as $identifier => $manifest) {
        $byName[$manifest->type()][$manifest->elementName()] = $identifier;
    }

    $bodies = [];
    foreach (array_keys($files) as $path) {
        if (preg_match('~^assets/(?:snippets|plugins|modules)/[^/]+/manifest\.json$~', $path)) {
            $data = json_decode($read($path), true);
            $identifier = $data['name'] ?? '';
            $file = dirname($path) . '/' . ($data['file'] ?? '');
            if (isset($manifests[$identifier], $files[$file])) {
                $bodies[] = ['identifier' => $identifier, 'path' => $file, 'body' => $read($file)];
            }
            continue;
        }
        if (preg_match('~^install/(snippet|plugin|module)\.[^/]+\.tpl$~', $path, $m)
            || preg_match('~^install/assets/(snippet|plugin|module)s/[^/]+\.tpl$~', $path, $m)
            || preg_match('~^assets/(snippet|plugin|module)s/(?:[^/]+/)?[^/]+\.install_base\.tpl$~', $path, $m)
        ) {
            $source = $read($path);
            $data = EvoLegacyDocblock::parseSource($source, $m[1]);
            $identifier = $byName[$m[1]][$data['elementName'] ?? ''] ?? null;
            if ($identifier !== null) {
                $bodies[] = [
                    'identifier' => $identifier,
                    'path' => $path,
                    'body' => EvoElementInstaller::legacyBody($m[1], $source),
                ];
            }
        }
    }
    return $bodies;
}

/** 一覧のファイルを書く */
function writeBundledElementBodies($root)
{
    [$code, $list] = git($root, ['tag', '-l', 'release-*']);
    $tags = array_filter(explode("\n", $list));
    if ($code !== 0 || !$tags) {
        fwrite(STDERR, "release-* タグを読めません。git fetch --tags でタグを取得してください\n");
        exit(2);
    }

    $manifests = bundledManifests($root);
    $current = [];
    foreach ($manifests as $identifier => $manifest) {
        $current[$identifier] = EvoElementBody::fingerprint($manifest->body());
    }

    $past = [];
    foreach ($tags as $tag) {
        foreach (bundledTagBodies($root, $tag, $manifests) as $entry) {
            $fingerprint = EvoElementBody::fingerprint($entry['body']);
            if ($fingerprint !== $current[$entry['identifier']]) {
                $past[$entry['identifier']][$fingerprint] = true;
            }
        }
    }
    ksort($past);

    $count = 0;
    $out = "<?php\n\n"
        . "// 同梱の要素の、過去のバージョンの本体の指紋（識別子 => 指紋。EvoElementBody が読む）。\n"
        . "// .github/scripts/bundled-element-bodies.php の生成物。手で書き換えない\n"
        . "return [\n";
    foreach ($past as $identifier => $fingerprints) {
        $fingerprints = array_map('strval', array_keys($fingerprints));
        sort($fingerprints, SORT_STRING);
        $count += count($fingerprints);
        $out .= '    ' . var_export($identifier, true) . " => [\n";
        foreach ($fingerprints as $fingerprint) {
            $out .= "        '{$fingerprint}',\n";
        }
        $out .= "    ],\n";
    }
    $out .= "];\n";

    $path = $root . '/manager/includes/setup/bundled_element_bodies.php';
    if (file_put_contents($path, $out) === false) {
        fwrite(STDERR, "{$path} に書けません\n");
        exit(2);
    }
    echo count($tags), " tags, {$count} past bodies\n";
}

// element-version-lint.php が関数を使うときは、ここから下を動かさない
if (realpath($_SERVER['SCRIPT_FILENAME']) !== __FILE__) {
    return;
}

$root = dirname(__DIR__, 2);
foreach (array_slice($argv, 1) as $arg) {
    if (strpos($arg, '--root=') !== 0 || strlen($arg) === 7) {
        fwrite(STDERR, "知らない引数です: {$arg}（使えるのは [--root=<ルート>] です）\n");
        exit(2);
    }
    $root = rtrim(substr($arg, 7), '/');
}
require_once $root . '/manager/includes/element_installer.class.inc.php';
require_once $root . '/manager/includes/element_body.class.inc.php';
writeBundledElementBodies($root);
