<?php
/**
 * .github/scripts/ の Lint が、違反を見つける力を保っているかを確かめる自己テスト（Issue #2191）。
 *
 * sys_get_temp_dir() に最小の木を組み立て、違反を 1 つずつ仕込んで Lint を --root= 付きで動かす。
 * 陽性は、期待した終了コード（違反なら 1、入力の異常なら 2）で終わり、出力に狙った規則・ファイル・行（異常なら知らせの文言）があること。
 * 陰性は、終了コード 0 で、出力に具体的な走査の件数があること（何も見ずに通る空振りを見逃さない）。
 * どのケースも、出力が正規表現にすべて合うことを必須にする（別の理由で 1 や 2 になったケースを通さないため）。
 * 違反を含む木をリポジトリに置かない（Semgrep が全体を走査するため）。ケースはすべてここのコードで作る。
 *
 * 実行: php .github/scripts/tests/lint-selftest.php
 * 全ケースが期待どおりなら終了コード 0、外れたケースがあれば 1。要 git・zip（release-archive-check.sh の分）。
 *
 * ケースを足すには、$cases に 1 行足す。
 *   [名前, Lint の名前, 木を作る関数, 期待する終了コード, 出力に合うべき正規表現の配列, 引数の配列（省略すると ['--root={root}']。release-archive-check は ['{root}/evo.zip', '--root={root}']。{root} は一時の木）]
 */

$repo = dirname(__DIR__, 3);
$scripts = $repo . '/.github/scripts';

/** 中身が null のファイルは作らない（基本の木から外す指定） */
function writeFiles(string $dir, array $files): void
{
    foreach ($files as $path => $content) {
        if ($content === null) {
            continue;
        }
        $full = $dir . '/' . $path;
        if (!is_dir(dirname($full))) {
            mkdir(dirname($full), 0777, true);
        }
        file_put_contents($full, $content);
    }
}

function removeTree(string $dir): void
{
    if (is_link($dir) || is_file($dir)) {
        unlink($dir);
        return;
    }
    foreach (scandir($dir) as $name) {
        if ($name !== '.' && $name !== '..') {
            removeTree($dir . '/' . $name);
        }
    }
    rmdir($dir);
}

/** コマンドを、シェルを通さず実行する。[終了コード, 標準出力と標準エラー] */
function runCommand(array $command, ?string $cwd = null): array
{
    $proc = proc_open($command, [1 => ['pipe', 'w'], 2 => ['pipe', 'w']], $pipes, $cwd);
    if (!is_resource($proc)) {
        return [-1, 'コマンドを起動できません: ' . $command[0]];
    }
    $out = stream_get_contents($pipes[1]) . stream_get_contents($pipes[2]);
    fclose($pipes[1]);
    fclose($pipes[2]);
    return [proc_close($proc), $out];
}

/** git を実行する。失敗したら例外（そのケースの失敗として数える） */
function git(string $dir, array $args): void
{
    [$code, $out] = runCommand(array_merge(
        ['git', '-C', $dir, '-c', 'core.hooksPath=/dev/null', '-c', 'user.name=selftest', '-c', 'user.email=selftest@example.com', '-c', 'commit.gpgsign=false', '-c', 'tag.gpgsign=false'],
        $args
    ));
    if ($code !== 0) {
        throw new RuntimeException('git ' . implode(' ', $args) . " に失敗しました: {$out}");
    }
}

// ---------------------------------------------------------------------------
// 木の部品
// ---------------------------------------------------------------------------

/** security-lint が読む最小の木。違反は無い */
function securityBase(): array
{
    return [
        'manager/index.php' => "<?php\necho 1;\n",
        'manager/includes/manager_actions.class.inc.php' => "<?php\nconst ACTIONS = [\n    2 => ['file' => 'actions/a.php'],\n    27 => ['file' => 'processors/a.php'],\n];\n",
        'manager/includes/csrf_token.php' => "<?php\nfunction csrfProtectedActions()\n{\n    return [27 => true];\n}\n",
        'manager/processors/a.php' => "<?php\n\$id = get_intvar('id');\ndb()->select('*', 't', where('id', '=', \$id));\n",
        'assets/b.php' => "<?php\necho 1;\n",
        'install/c.php' => "<?php\necho 1;\n",
        'index.php' => "<?php\necho 1;\n",
    ];
}

function securityWith(array $extra): callable
{
    return function (string $dir) use ($extra): void {
        writeFiles($dir, array_merge(securityBase(), $extra));
    };
}

function assetTree(string $html): callable
{
    return function (string $dir) use ($html): void {
        writeFiles($dir, ['manager/a.tpl' => $html, 'assets/b.html' => "<p>x</p>\n"]);
    };
}

/** $extra は足す（上書きする）ファイル。まとめて読むファイルの一覧は、filebrowser だけの代わりの trait にする */
function langTree(string $jaInstall, string $enInstall, string $jaManager, string $enManager, array $extra = []): callable
{
    return function (string $dir) use ($jaInstall, $enInstall, $jaManager, $enManager, $extra): void {
        writeFiles($dir, array_merge([
            'install/langs/ja.php' => $jaInstall,
            'install/langs/en.php' => $enInstall,
            'manager/includes/lang/ja.php' => $jaManager,
            'manager/includes/lang/en.php' => $enManager,
            'manager/includes/lang/ja/validation.php' => "<?php\nreturn ['int_min' => 'v'];\n",
            'manager/includes/lang/en/validation.php' => "<?php\nreturn ['int_min' => 'v'];\n",
            'manager/includes/lang/ja/filebrowser.php' => managerLang(['fb_a']),
            'manager/includes/lang/en/filebrowser.php' => managerLang(['fb_a']),
            'manager/includes/traits/document.parser.utility.trait.php' => "<?php\ntrait DocumentParserUtilityTrait\n{\n    public function lexiconFiles()\n    {\n        return ['filebrowser'];\n    }\n}\n",
        ], $extra));
    };
}

function installLang(array $keys): string
{
    $lines = ["<?php"];
    foreach ($keys as $key) {
        $lines[] = "\$_lang['{$key}'] = 'v';";
    }
    return implode("\n", $lines) . "\n";
}

function managerLang(array $keys): string
{
    $items = [];
    foreach ($keys as $key) {
        $items[] = "    '{$key}' => 'v',";
    }
    return "<?php\nreturn [\n" . implode("\n", $items) . "\n];\n";
}

/**
 * manifest の検証は本体のクラスを使うので、manager は本物を指す。Lint の自己確認が同梱の qm プラグインの
 * manifest.json を読むので、それだけを写す（assets/ の外を指すリンクは読めない）。要素の置き場所は一時の木に作り、manifest.json ごとに本体の snippet.php を添える
 */
function manifestTree(array $files): callable
{
    return function (string $dir) use ($files): void {
        $repo = dirname(__DIR__, 3);
        symlink($repo . '/manager', $dir . '/manager');
        writeFiles($dir, [
            'assets/plugins/qm/manifest.json' => file_get_contents($repo . '/assets/plugins/qm/manifest.json'),
            'assets/plugins/qm/plugin.php' => "<?php\n",
        ]);
        writeFiles($dir, $files);
        foreach (array_keys($files) as $path) {
            writeFiles($dir, [dirname($path) . '/snippet.php' => "<?php\n"]);
        }
    };
}

function manifestJson(array $override = []): string
{
    return json_encode(array_merge([
        'schemaVersion' => 1,
        'name' => 'acme/foo',
        'type' => 'snippet',
        'elementName' => 'Foo',
        'version' => '1.0.0',
        'file' => 'snippet.php',
    ], $override), JSON_UNESCAPED_SLASHES) . "\n";
}

/**
 * element-version-lint 用の git の木。release-1.3.0J のタグの時点の要素 foo（本体と manifest.json）を作る。
 * $tags は付けるタグ（空なら無し）、$after はタグのあとに足す変更（パス => 中身）。
 * $name は foo の manifest.json の name、$pastBodies は過去の本体の指紋の一覧（識別子 => 指紋の配列）。
 * 本体の manager/includes は、Lint が読むものを写す（--root の先のクラスを読むため）
 */
function elementVersionTree(array $tags, array $after = [], string $currentVersion = '1.3.1J', string $name = 'acme/foo', array $pastBodies = []): callable
{
    return function (string $dir) use ($tags, $after, $currentVersion, $name, $pastBodies): void {
        $includes = dirname(__DIR__, 3) . '/manager/includes/';
        $copies = array_merge(
            glob($includes . 'element_*.class.inc.php'),
            [
                $includes . 'db_tables.class.inc.php',
                $includes . 'json_schema_lite.class.inc.php',
                $includes . 'version_requirement.class.inc.php',
                $includes . 'schemas/element-manifest.schema.json',
            ]
        );
        foreach ($copies as $file) {
            writeFiles($dir, ['manager/includes/' . substr($file, strlen($includes)) => file_get_contents($file)]);
        }
        writeFiles($dir, [
            'manager/includes/version.inc.php' => "<?php\n\$modx_version = '{$currentVersion}';\n",
            'manager/includes/setup/bundled_element_bodies.php' => "<?php\nreturn " . var_export($pastBodies, true) . ";\n",
            'assets/snippets/foo/manifest.json' => manifestJson(['name' => $name]),
            'assets/snippets/foo/snippet.php' => "<?php\nreturn 1;\n",
        ]);
        git($dir, ['init', '-q']);
        git($dir, ['add', '-A']);
        git($dir, ['commit', '-q', '-m', 'base']);
        foreach ($tags as $tag) {
            git($dir, ['tag', $tag]);
        }
        if ($after) {
            writeFiles($dir, $after);
            git($dir, ['add', '-A']);
            git($dir, ['commit', '-q', '-m', 'change']);
        }
    };
}

/**
 * retired-files-lint 用の git の木。release-1.3.0J のタグの時点の要素 foo から、タグのあとで old.php と keep.php を消す。
 * $listed は削除の一覧、$keep は「残す」の一覧（どちらも assets/snippets/foo/ の下のファイル名）。今の版は 1.3.1J で、
 * 新しい版のタグ release-9.0.0 だけにある new.php も作る
 */
function retiredTree(array $tags, array $listed, array $keep, bool $newer = true): callable
{
    return function (string $dir) use ($tags, $listed, $keep, $newer): void {
        $path = 'assets/snippets/foo/';
        writeFiles($dir, [
            $path . 'snippet.php' => "<?php\n",
            $path . 'old.php' => "<?php\n",
            $path . 'keep.php' => "<?php\n",
            'assets/snippets/gone/snippet.php' => "<?php\n",
        ]);
        git($dir, ['init', '-q']);
        git($dir, ['add', '-A']);
        git($dir, ['commit', '-q', '-m', 'base']);
        foreach ($tags as $tag) {
            git($dir, ['tag', $tag]);
        }
        writeFiles($dir, [$path . 'new.php' => "<?php\n", 'manager/includes/version.inc.php' => "<?php\n\$modx_version = '1.3.1J';\n"]);
        git($dir, ['add', '-A']);
        git($dir, ['commit', '-q', '-m', 'newer']);
        if ($newer) {
            git($dir, ['tag', 'release-9.0.0']);
        }
        unlink($dir . '/' . $path . 'new.php');
        removeTree($dir . '/assets/snippets/gone');
        unlink($dir . '/' . $path . 'old.php');
        unlink($dir . '/' . $path . 'keep.php');
        $paths = array_map(function (string $file) use ($path): string {
            return $path . $file;
        }, $keep);
        writeFiles($dir, [
            'manager/includes/retired_files.class.inc.php' => "<?php\nclass EvoRetiredFiles\n{\n    public static function groups()\n    {\n        return "
                . var_export(['foo' => ['dir' => $path, 'files' => $listed]], true) . ";\n    }\n}\n",
            '.github/scripts/retired-files-keep.php' => "<?php\nreturn " . var_export(['理由' => $paths], true) . ";\n",
        ]);
    };
}

/** $list が null なら、必須ファイルの一覧を作らない */
function releaseTree(?array $list, array $zipEntries): callable
{
    return function (string $dir) use ($list, $zipEntries): void {
        writeFiles($dir, ['.github/scripts/release-required-files.txt' => $list === null ? null : implode("\n", $list) . ($list ? "\n" : '')]);
        $src = $dir . '/src';
        mkdir($src);
        writeFiles($src, array_fill_keys($zipEntries, "x\n"));
        [$code, $out] = runCommand(array_merge(['zip', '-q', '-r', $dir . '/evo.zip'], $zipEntries ?: ['.']), $src);
        if ($code !== 0) {
            throw new RuntimeException("zip を作れません（zip コマンドが要ります）: {$out}");
        }
    };
}

// ---------------------------------------------------------------------------
// ケース
// ---------------------------------------------------------------------------

$bump = ['assets/snippets/foo/manifest.json' => manifestJson(['version' => '1.0.1'])];
$body = ['assets/snippets/foo/snippet.php' => "<?php\nreturn 2;\n"];
$tag = 'release-1.3.0J';
// 同梱の要素（name が modxcms-jp/）の本体を変えて version を上げた木。タグの本体 `return 1;` の指紋が一覧に要る
$bundledChange = $body + ['assets/snippets/foo/manifest.json' => manifestJson(['name' => 'modxcms-jp/foo', 'version' => '1.0.1'])];
$oldFingerprint = sha1("return\x1f1\x1f;");

$newEvent = static function (array $since): array {
    return ['assets/snippets/foo/manifest.json' => manifestJson(['type' => 'plugin', 'version' => '1.0.1', 'events' => ['OnA']] + $since)];
};

$cases = [
    // security-lint: 6 種の規則。陽性は仕込んだ違反 1 つ、陰性は直した書き方
    ['security  違反なし', 'security-lint', securityWith([]), 0, ['/^scanned files: sql-embed 3, js-escape 4, raw-input 6, superglobal 7$/m', '/^0 violations$/m']],
    ['security  sql-embed', 'security-lint', securityWith([
        'manager/processors/a.php' => "<?php\ndb()->query('SELECT * FROM t WHERE id=' . getv('id'));\n",
    ]), 1, ['/^manager\/processors\/a\.php:2 \[sql-embed\]/m', '/^1 violations$/m']],
    ['security  sql-embed を escape で直す', 'security-lint', securityWith([
        'manager/processors/a.php' => "<?php\ndb()->query('SELECT * FROM t WHERE id=' . db()->escape(getv('id')));\n",
    ]), 0, ['/^scanned files: sql-embed 3, js-escape 4, raw-input 6, superglobal 7$/m', '/^0 violations$/m']],
    ['security  sql-embed: run() の SQL への埋め込み', 'security-lint', securityWith([
        'manager/processors/a.php' => "<?php\n\$x = getv('id');\ndb()->run(\$x, [1]);\n",
    ]), 1, ['/^manager\/processors\/a\.php:3 \[sql-embed\]/m', '/^1 violations$/m']],
    ['security  sql-embed: 値を分けて渡す', 'security-lint', securityWith([
        'manager/processors/a.php' => "<?php\ndb()->run('SELECT * FROM t WHERE id=?', [getv('id')]);\ndb()->table('t')->where('id', getv('id'))->update(['a' => postv('a')]);\n"
            . "\$id = db()->table('t')->where('b', (string)getv('b'))->value('id');\ndb()->query('SELECT * FROM t WHERE id=' . \$id);\n",
    ]), 0, ['/^0 violations$/m']],
    ['security  js-escape', 'security-lint', securityWith([
        'manager/d.php' => "<?php\necho '<script>var a = \"' . addslashes(\$x) . '\";</script>';\n",
    ]), 1, ['/^manager\/d\.php:2 \[js-escape\]/m', '/^1 violations$/m']],
    ['security  js-escape を js_literal で直す', 'security-lint', securityWith([
        'manager/d.php' => "<?php\necho '<script>var a = ' . js_literal(\$x) . ';</script>';\n",
    ]), 0, ['/^scanned files: sql-embed 3, js-escape 5, raw-input 7, superglobal 8$/m', '/^0 violations$/m']],
    ['security  csrf-action', 'security-lint', securityWith([
        'manager/includes/manager_actions.class.inc.php' => "<?php\nconst ACTIONS = [\n    2 => ['file' => 'actions/a.php'],\n    27 => ['file' => 'processors/a.php'],\n    28 => ['file' => 'processors/b.php'],\n];\n",
    ]), 1, ['/^manager\/includes\/manager_actions\.class\.inc\.php:5 \[csrf-action\]/m', '/^1 violations$/m']],
    ['security  csrf-action: 番号の表を読み取れない', 'security-lint', securityWith([
        'manager/includes/manager_actions.class.inc.php' => "<?php\nconst ACTIONS = [];\n",
    ]), 2, ['/processor を読む番号を読み取れません/']],
    ['security  csrf-get', 'security-lint', securityWith([
        'manager/e.php' => "<?php\n\$url = csrfUrl('index.php?a=1');\n",
    ]), 1, ['/^manager\/e\.php:2 \[csrf-get\]/m', '/^1 violations$/m']],
    ['security  raw-input', 'security-lint', securityWith([
        'assets/b.php' => "<?php\n\$x = trim(getv('x'));\n",
    ]), 1, ['/^assets\/b\.php:2 \[raw-input\]/m', '/^1 violations$/m']],
    ['security  raw-input を型つきで直す', 'security-lint', securityWith([
        'assets/b.php' => "<?php\n\$x = trim(get_strvar('x'));\n",
    ]), 0, ['/^scanned files: sql-embed 3, js-escape 4, raw-input 6, superglobal 7$/m', '/^0 violations$/m']],
    ['security  superglobal', 'security-lint', securityWith([
        'assets/b.php' => "<?php\n\$x = \$_GET['x'];\n",
    ]), 1, ['/^assets\/b\.php:2 \[superglobal\]/m', '/^1 violations$/m']],
    ['security  superglobal を行末の ignore で抑止', 'security-lint', securityWith([
        'index.php' => "<?php\n\$x = \$_GET['x']; // security-lint: ignore ヘルパーを読み込む前\n",
    ]), 0, ['/^0 violations$/m']],
    ['security  superglobal の除外（helpers.php）', 'security-lint', securityWith([
        'manager/includes/helpers.php' => "<?php\nfunction getv(\$k) { return \$_GET[\$k]; }\n",
    ]), 0, ['/^scanned files: sql-embed 4, js-escape 5, raw-input 7, superglobal 7$/m', '/^0 violations$/m']],
    ['security  index.php が無い', 'security-lint', securityWith(['index.php' => null]), 2, ['/走査するファイルがありません: .*index\.php/']],
    ['security  processors のディレクトリが無い', 'security-lint', securityWith(['manager/processors/a.php' => null]), 2, ['/走査するディレクトリがありません: .*manager\/processors/']],

    // asset-version-lint
    ['asset  版のある読み込み', 'asset-version-lint', assetTree('<script src="a.js?[+ver+]"></script>'), 0, ['/^scanned files: 2$/m', '/^0 violations$/m']],
    ['asset  版の無い script', 'asset-version-lint', assetTree('<script src="a.js"></script>'), 1, ['/^manager\/a\.tpl:1  version-missing/m', '/^1 violations$/m']],
    ['asset  版の無い link', 'asset-version-lint', assetTree('<link rel="stylesheet" href="a.css">'), 1, ['/^manager\/a\.tpl:1  version-missing/m', '/^1 violations$/m']],
    ['asset  相対の素材（media/・../../script/・url()）', 'asset-version-lint', assetTree('<img src="media/a.png">' . "\n" . '<script src="../../script/a.js?[+ver+]"></script>' . "\n" . '<i style="background: url(\'./media/a.gif\')"></i>'), 1, ['/^manager\/a\.tpl:1  relative-asset/m', '/^manager\/a\.tpl:2  relative-asset/m', '/^manager\/a\.tpl:3  relative-asset/m', '/^3 violations$/m']],
    ['asset  素材の URL と入口の相対パス', 'asset-version-lint', assetTree('<img src="[+manager_asset_url+]media/a.png"><a href="media/browser/evo/browser.php">x</a><img data-src="media/a.png">'), 0, ['/^0 violations$/m']],
    ['asset  対象のファイルが 0 件', 'asset-version-lint', function (string $dir): void {
        mkdir($dir . '/manager');
        mkdir($dir . '/assets');
    }, 2, ['/走査するファイルが 0 件です/']],
    ['asset  知らない引数（--root と値を分ける）', 'asset-version-lint', assetTree('<p>x</p>'), 2, ['/知らない引数です: --root/'], ['--root', '{root}']],

    // element-version-lint: 比べる基準は今の版以下の release-* タグ
    ['element-version  変更なし', 'element-version-lint', elementVersionTree([$tag]), 0, ['/^compared 1 elements, skipped 0$/m', '/^0 violations$/m']],
    ['element-version  本体を変えて version は同じ', 'element-version-lint', elementVersionTree([$tag], $body), 1, ['/^assets\/snippets\/foo\/manifest\.json  version 1\.0\.0 が release-1\.3\.0J から変わっていません/m', '/^1 violations$/m']],
    ['element-version  本体を変えて version を上げる', 'element-version-lint', elementVersionTree([$tag], $body + $bump), 0, ['/^compared 1 elements, skipped 0$/m', '/^0 violations$/m']],
    ['element-version  同梱の要素の旧い本体が指紋の一覧に無い', 'element-version-lint', elementVersionTree([$tag], $bundledChange, '1.3.1J', 'modxcms-jp/foo'), 1, ['/^assets\/snippets\/foo\/snippet\.php  release-1\.3\.0J の本体が、今の本体にも指紋の一覧にもありません/m', '/^1 violations$/m']],
    ['element-version  同梱の要素の旧い本体が指紋の一覧にある', 'element-version-lint', elementVersionTree([$tag], $bundledChange, '1.3.1J', 'modxcms-jp/foo', ['modxcms-jp/foo' => [$oldFingerprint]]), 0, ['/^compared 1 elements, skipped 0$/m', '/^0 violations$/m']],
    ['element-version  増えたイベントが eventsSince に無い', 'element-version-lint', elementVersionTree([$tag], $newEvent([])), 1, ['/^assets\/snippets\/foo\/manifest\.json  増えたイベント OnA の eventsSince に、1\.0\.0 より後の version がありません/m', '/^1 violations$/m']],
    ['element-version  増えたイベントの eventsSince が前の version のまま', 'element-version-lint', elementVersionTree([$tag], $newEvent(['eventsSince' => ['OnA' => '1.0.0']])), 1, ['/増えたイベント OnA の eventsSince に、1\.0\.0 より後の version がありません/', '/^1 violations$/m']],
    ['element-version  増えたイベントが eventsSince にある', 'element-version-lint', elementVersionTree([$tag], $newEvent(['eventsSince' => ['OnA' => '1.0.1']])), 0, ['/^0 violations$/m']],
    ['element-version  タグが無い', 'element-version-lint', elementVersionTree([]), 2, ['/release-\* タグを読めません/']],
    ['element-version  今の版より新しいタグだけ', 'element-version-lint', elementVersionTree(['release-9.0.0']), 2, ['/今の版（1\.3\.1）以下の release-\* タグが無い/']],
    ['element-version  新しい版のタグがあっても今の版以下を基準にする', 'element-version-lint', elementVersionTree([$tag, 'release-9.0.0'], $body + $bump), 0, ['/^比べるタグ: release-1\.3\.0J$/m', '/^compared 1 elements, skipped 0$/m', '/^0 violations$/m']],
    ['element-version  タグを 2 つ渡す', 'element-version-lint', elementVersionTree([$tag]), 2, ['/知らない引数です: release-1\.3\.0J/'], ['release-1.3.0J', 'release-1.3.0J', '--root={root}']],

    // element-manifest-lint
    ['manifest  正しい manifest.json', 'element-manifest-lint', manifestTree(['assets/snippets/foo/manifest.json' => manifestJson()]), 0, ['/^2 manifests scanned, self-check ok$/m']],
    ['manifest  スキーマに合わない', 'element-manifest-lint', manifestTree(['assets/snippets/foo/manifest.json' => manifestJson(['type' => 'nothing'])]), 1, ['/^assets\/snippets\/foo\/manifest\.json  invalid/m', '/^1 violations$/m']],
    ['manifest  置き場所と type が合わない', 'element-manifest-lint', manifestTree(['assets/plugins/foo/manifest.json' => manifestJson()]), 1, ['/^assets\/plugins\/foo\/manifest\.json  type-mismatch/m', '/^1 violations$/m']],
    ['manifest  識別子が重なる', 'element-manifest-lint', manifestTree([
        'assets/snippets/foo/manifest.json' => manifestJson(),
        'assets/snippets/bar/manifest.json' => manifestJson(['elementName' => 'Bar']),
    ]), 1, ['/^assets\/snippets\/foo\/manifest\.json  duplicate-name  acme\/foo/m', '/^1 violations$/m']],

    ['manifest  install/ の初期データ', 'element-manifest-lint', manifestTree([
        'assets/snippets/foo/manifest.json' => manifestJson(),
        'assets/snippets/foo/install/rules/manifest.json' => manifestJson(['name' => 'acme/rules', 'type' => 'chunk', 'elementName' => 'rules']),
    ]), 0, ['/^3 manifests scanned, self-check ok$/m']],
    ['manifest  install/ に置けない種類', 'element-manifest-lint', manifestTree([
        'assets/snippets/foo/manifest.json' => manifestJson(),
        'assets/snippets/foo/install/bar/manifest.json' => manifestJson(['name' => 'acme/bar', 'elementName' => 'Bar']),
    ]), 1, ['/^assets\/snippets\/foo\/install\/bar\/manifest\.json  initial  /m', '/^1 violations$/m']],

    // retired-files-lint: タグにあって今は無いファイル（要素ごと無くした gone は対象外）
    ['retired  一覧と「残す」にそろっている', 'retired-files-lint', retiredTree([$tag], ['old.php'], ['keep.php']), 0, ['/^scanned 1 tags, 2 retired files$/m', '/^0 violations$/m']],
    ['retired  一覧に書き忘れ', 'retired-files-lint', retiredTree([$tag], [], ['keep.php']), 1, ['/^assets\/snippets\/foo\/old\.php  not-listed/m', '/^1 violations$/m']],
    ['retired  「残す」に今もあるファイル', 'retired-files-lint', retiredTree([$tag], ['old.php'], ['keep.php', 'snippet.php']), 1, ['/^assets\/snippets\/foo\/snippet\.php  stale-keep/m', '/^1 violations$/m']],
    ['retired  一覧と「残す」の両方にある', 'retired-files-lint', retiredTree([$tag], ['old.php', 'keep.php'], ['keep.php']), 1, ['/^assets\/snippets\/foo\/keep\.php  keep-and-listed/m', '/^1 violations$/m']],
    ['retired  今の版より新しいタグだけにあるファイルは違反にしない', 'retired-files-lint', retiredTree([$tag], ['old.php'], ['keep.php']), 0, ['/^scanned 1 tags, 2 retired files$/m', '/^0 violations$/m']],
    ['retired  タグが無い', 'retired-files-lint', retiredTree([], ['old.php'], ['keep.php'], false), 2, ['/release-\* タグを読めません/']],
    ['retired  今の版以下のタグが無い', 'retired-files-lint', retiredTree([], ['old.php'], ['keep.php']), 2, ['/今の版（1\.3\.1）以下の release-\* タグが無い/']],

    // lang-key-lint
    ['lang  キーがそろっている', 'lang-key-lint', langTree(installLang(['a', 'b']), installLang(['a', 'b']), managerLang(['a']), managerLang(['a'])), 0, ['/^scanned: 8 files, 10 keys$/m', '/^0 violations$/m']],
    ['lang  英語に無いキー', 'lang-key-lint', langTree(installLang(['a', 'b']), installLang(['a']), managerLang(['a']), managerLang(['a'])), 1, ['/^install\/langs\/en\.php  key-missing  b$/m', '/^1 violations$/m']],
    ['lang  日本語に無いキー（manager 側）', 'lang-key-lint', langTree(installLang(['a']), installLang(['a']), managerLang(['a']), managerLang(['a', 'b'])), 1, ['/^manager\/includes\/lang\/ja\.php  key-missing  b$/m', '/^1 violations$/m']],
    ['lang  値に style=', 'lang-key-lint', langTree(installLang(['a']), installLang(['a']), "<?php\nreturn [\n    'a' => '<span style=\"color:red\">v</span>',\n];\n", managerLang(['a'])), 1, ['/^manager\/includes\/lang\/ja\.php  style-attr  a$/m', '/^1 violations$/m']],
    ['lang  同じキーを 2 回（install）', 'lang-key-lint', langTree(installLang(['a', 'a']), installLang(['a']), managerLang(['a']), managerLang(['a'])), 1, ['/^install\/langs\/ja\.php  key-duplicate  a \(2 回\)$/m', '/^1 violations$/m']],
    ['lang  同じキーを 2 回（manager）', 'lang-key-lint', langTree(installLang(['a']), installLang(['a']), managerLang(['a']), managerLang(['a', 'a'])), 1, ['/^manager\/includes\/lang\/en\.php  key-duplicate  a \(2 回\)$/m', '/^1 violations$/m']],
    ['lang  全体のファイルと分けたファイルに同じキー', 'lang-key-lint', langTree(installLang(['a']), installLang(['a']), managerLang(['a', 'fb_a']), managerLang(['a', 'fb_a'])), 1, ['/^manager\/includes\/lang\/ja\/filebrowser\.php  key-duplicate  fb_a \(manager\/includes\/lang\/ja\.php にもある\)$/m', '/^2 violations$/m']],
    ['lang  まとめないファイルは全体のファイルと同じキーでよい', 'lang-key-lint', langTree(installLang(['a']), installLang(['a']), managerLang(['int_min']), managerLang(['int_min'])), 0, ['/^0 violations$/m']],
    ['lang  まとめるファイルが片方の言語に無い', 'lang-key-lint', function (string $dir): void {
        langTree(installLang(['a']), installLang(['a']), managerLang(['a']), managerLang(['a']))($dir);
        unlink("{$dir}/manager/includes/lang/en/filebrowser.php");
    }, 2, ['/言語ファイルがありません: .*lang\/en\/filebrowser\.php/']],
    ['lang  文字列でないキー', 'lang-key-lint', langTree(installLang(['a']), installLang(['a']), "<?php\n\$k = 'a';\nreturn [\n    \$k => 'v',\n];\n", managerLang(['a'])), 2, ['/キーを数えきれません.*ja\.php/']],
    ['lang  言語ファイルが空', 'lang-key-lint', langTree(installLang([]), installLang(['a']), managerLang(['a']), managerLang(['a'])), 2, ['/言語ファイルからキーを読めません: .*install\/langs\/ja\.php/']],

    // release-archive-check.sh（zip は一覧の項目を入れた形で作る）
    ['release  必須ファイルがそろっている', 'release-archive-check', releaseTree(['a.php', 'b/c.php'], ['a.php', 'b/c.php', 'd.php']), 0, ['/^checked 2 paths$/m', '/^0 violations$/m']],
    ['release  必須ファイルが欠けている', 'release-archive-check', releaseTree(['a.php', 'b/c.php'], ['a.php']), 1, ['/^missing  b\/c\.php$/m', '/^1 violations$/m']],
    ['release  一覧が空', 'release-archive-check', releaseTree([], ['a.php']), 2, ['/必須ファイルの一覧に項目がありません/']],
    ['release  一覧が無い', 'release-archive-check', releaseTree(null, ['a.php']), 2, ['/必須ファイルの一覧がありません/']],
    ['release  知らない引数', 'release-archive-check', releaseTree(['a.php'], ['a.php']), 2, ['/知らない引数です: --bogus/'], ['{root}/evo.zip', '--bogus']],
];

// ---------------------------------------------------------------------------
// 実行
// ---------------------------------------------------------------------------

/** 引数の配列を組み立てる。{root} は一時の木 */
function lintCommand(string $scripts, string $lint, string $dir, array $args): array
{
    $args = array_map(function (string $arg) use ($dir): string {
        return str_replace('{root}', $dir, $arg);
    }, $args);
    if ($lint === 'release-archive-check') {
        return array_merge(['bash', $scripts . '/release-archive-check.sh'], $args);
    }
    return array_merge([PHP_BINARY, $scripts . '/' . $lint . '.php'], $args);
}

$failed = 0;
foreach ($cases as $case) {
    [$name, $lint, $build, $expectCode, $patterns] = $case;
    $args = $case[5] ?? ['--root={root}'];
    if ($lint === 'release-archive-check' && !isset($case[5])) {
        $args = ['{root}/evo.zip', '--root={root}'];
    }

    $dir = sys_get_temp_dir() . '/lint-selftest-' . bin2hex(random_bytes(6));
    $problem = null;
    $out = '';
    try {
        mkdir($dir);
        $build($dir);
        [$code, $out] = runCommand(lintCommand($scripts, $lint, $dir, $args));
        if ($code !== $expectCode) {
            $problem = "終了コードが {$code}（期待は {$expectCode}）";
        }
        foreach ($patterns as $pattern) {
            if (!preg_match($pattern, $out)) {
                $problem = ($problem === null ? '' : $problem . '。') . "出力が合わない: {$pattern}";
                break;
            }
        }
    } catch (Throwable $e) {
        $problem = '例外: ' . $e->getMessage();
    } finally {
        if (is_dir($dir)) {
            removeTree($dir);
        }
    }

    if ($problem === null) {
        echo "ok    {$name}\n";
        continue;
    }
    $failed++;
    echo "FAIL  {$name}: {$problem}\n";
    foreach (explode("\n", trim($out)) as $line) {
        echo "        {$line}\n";
    }
}

echo count($cases), ' cases, ', $failed, " failed\n";
exit($failed ? 1 : 0);
