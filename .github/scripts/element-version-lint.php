<?php
/**
 * 同梱の要素（snippet / plugin / module）の manifest.json で、version の上げ忘れを検出する（Issue #1442・#2075）。
 *
 * アップデーター（install/）は、manifest.json の version が DB の版と同じなら、その要素を入れ直さない。
 * 本体のファイルや manifest.json を変えたのに version が同じだと、DB のコードが古いまま残る。
 * version は要素自身の版で、変えたら上げる。決まりは assets/docs/migrations.md の「同梱の要素の manifest.json」。
 *
 * 比べる相手: release-* のタグのうち、版（release- と、あれば末尾の J を除いたもの）が
 *   manager/includes/version.inc.php の $modx_version（あれば末尾の J を除く）以下で、version_compare で一番新しいもの。
 *   main の祖先でなくてもよい。release-* が 1 つも読めなければ（git fetch --tags が要る）終了コード 2、
 *   タグはあるが今の版以下のものが無いときも、基準が無く何も比べられないので終了コード 2（成功で飛ばさない）。
 *   今の版以下の release-* が必ずあることが前提（版を上げる前のブランチにも、公開済みの版のタグは残る）。
 * 対象: assets/{snippets,plugins,modules}/<名前>/manifest.json と、その file の本体。
 *   タグに manifest.json が無い要素は、その manifest.json を足した一番古いコミットの中身と比べる（タグより新しい要素の検査を、
 *   次のリリースまで空けないため）。足したコミットも無い（まだコミットしていない）要素は飛ばす。
 * 判定: タグの中身と今の中身が違うのに、version が同じなら違反。比べるのは本体のファイルと、
 *   manifest.json の version と properties 以外の項目。properties（プロパティの定義）は実行時に
 *   manifest.json から読むので、変えても DB の入れ直しは要らない（設定値は DB に残る）。
 *   eventsSince（イベントが増えたバージョン）も、入れ直しのときに読むだけなので比べない。
 *   プラグインの events に増えたイベントが eventsSince に無い・前の version 以下なら違反（ある行の更新は、eventsSince のイベントだけを足す）。
 *
 * あわせて、比べるタグの本体が、今の本体とも過去の本体の指紋の一覧（manager/includes/setup/bundled_element_bodies.php）とも
 * 違えば違反にする（一覧を作り直していないと、アップデートで手直しとみなされて入れ直されない）。
 *
 * 実行: php .github/scripts/element-version-lint.php [比べるタグ] [--root=<ルート>]
 * 違反がなければ "0 violations" と出して終了コード 0、あれば 1 で終わる（タグや版を読めないときは 2）。
 * 比べた要素の数と、比べられずに飛ばした要素の数（タグ側の manifest.json が読めない・version が無い・まだコミットしていない）も出す。
 * 要 git。CI では actions/checkout に fetch-depth: 0 と fetch-tags: true を付ける。
 */

$root = dirname(__DIR__, 2);
$tagArg = null;
foreach (array_slice($argv, 1) as $arg) {
    if (strpos($arg, '--root=') === 0) {
        if (strlen($arg) === 7) {
            fwrite(STDERR, "--root= にルートが指定されていません\n");
            exit(2);
        }
        $root = rtrim(substr($arg, 7), '/');
    } elseif ($tagArg === null && strpos($arg, '--') !== 0) {
        $tagArg = $arg;
    } else {
        fwrite(STDERR, "知らない引数です: {$arg}（使えるのは [比べるタグ] [--root=<ルート>] です）\n");
        exit(2);
    }
}
// 本体のバージョンの末尾の J を外す処理は、実行時の本体にある関数を正とする（他のクラスに依存しないファイル）
require_once $root . '/manager/includes/version_requirement.class.inc.php';
// 手直しの見分けは実行時のクラスを、タグからの本体の読み方は指紋の一覧を作るスクリプトを正とする
require_once $root . '/manager/includes/element_installer.class.inc.php';
require_once $root . '/manager/includes/element_body.class.inc.php';
require_once __DIR__ . '/bundled-element-bodies.php';

/** 比べるための形にする。release- と末尾の J（1.3 系までの表記。1.4.0 からは付けない）を、あってもなくても外す。外す所は本体の EvoVersionRequirement::withoutJ() が正 */
function coreVersionOf($version)
{
    return EvoVersionRequirement::withoutJ((string)$version);
}

function currentVersion($root)
{
    $src = file_get_contents($root . '/manager/includes/version.inc.php');
    if (!preg_match('/\$modx_version\s*=\s*[\'"]([^\'"]+)[\'"]/', $src, $m)) {
        fwrite(STDERR, "version.inc.php から \$modx_version を読めません\n");
        exit(2);
    }
    return coreVersionOf($m[1]);
}

/** 比べるタグを返す。release-* が 1 つも読めない、または今の版以下のものが無ければ exit 2 */
function baseTag($root, $arg)
{
    if ($arg !== null) {
        return $arg;
    }
    $current = currentVersion($root);
    [$code, $list] = git($root, ['tag', '-l', 'release-*']);
    $tags = array_filter(explode("\n", $list));
    if ($code !== 0 || !$tags) {
        fwrite(STDERR, "release-* タグを読めません。git fetch --tags でタグを取得してください（CI では actions/checkout に fetch-depth: 0 と fetch-tags: true を付ける）\n");
        exit(2);
    }
    $best = null;
    foreach ($tags as $tag) {
        $v = coreVersionOf($tag);
        if (version_compare($v, $current, '>')) {
            continue;
        }
        if ($best === null || version_compare($v, coreVersionOf($best), '>')) {
            $best = $tag;
        }
    }
    if ($best === null) {
        fwrite(STDERR, "今の版（{$current}）以下の release-* タグが無いので、比べる基準がありません（何も検査していません）\n");
        exit(2);
    }
    return $best;
}

function targetManifests($root)
{
    $files = [];
    foreach (['snippets', 'plugins', 'modules'] as $dir) {
        foreach ((array)glob($root . '/assets/' . $dir . '/*/manifest.json') as $f) {
            $files[] = substr($f, strlen($root) + 1);
        }
    }
    sort($files);
    return $files;
}

/** 比べるための形: version・properties・eventsSince を除き、キーの順を問わない（JSON を読めなければ null） */
function comparableManifest($json)
{
    $data = json_decode((string)$json, true);
    if (!is_array($data)) {
        return null;
    }
    unset($data['version'], $data['properties'], $data['eventsSince']);
    $sort = static function (&$value) use (&$sort) {
        if (is_array($value)) {
            array_walk($value, $sort);
            if ($value && array_keys($value) !== range(0, count($value) - 1)) {
                ksort($value);
            }
        }
    };
    $sort($data);
    return json_encode($data, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
}

/** 前の manifest.json の events に無いのに、今の eventsSince に前の version より後の値が無いイベント */
function eventsWithoutSince($oldJson, $newJson)
{
    $old = json_decode((string)$oldJson, true);
    $new = json_decode((string)$newJson, true);
    return array_values(array_filter(
        array_diff($new['events'] ?? [], $old['events'] ?? []),
        static function (string $event) use ($old, $new): bool {
            return version_compare($new['eventsSince'][$event] ?? '', $old['version'], '<=');
        }
    ));
}

function manifestString($json, $key)
{
    $data = json_decode((string)$json, true);
    return is_array($data) && isset($data[$key]) && is_string($data[$key]) ? $data[$key] : null;
}

$tag = baseTag($root, $tagArg);
[$code] = git($root, ['rev-parse', '--verify', '--quiet', $tag . '^{commit}']);
if ($code !== 0) {
    fwrite(STDERR, "タグ {$tag} が見つかりません\n");
    exit(2);
}
echo "比べるタグ: {$tag}\n";

$violations = [];
$compared = 0;
$skipped = [];
foreach (targetManifests($root) as $rel) {
    $ref = $tag;
    [$code, $oldManifest] = git($root, ['show', $ref . ':' . $rel]);
    if ($code !== 0) {
        // タグに無い要素は、manifest.json が main に入った時点（マージコミット）の中身と比べる
        [$code, $added] = git($root, ['log', '--first-parent', '-m', '--diff-filter=A', '--format=%H', '--', $rel]);
        $commits = array_filter(explode("\n", $added));
        if ($code !== 0 || !$commits) {
            $skipped[] = $rel . '  (まだコミットしていない)';
            continue;
        }
        $ref = end($commits);
        [$code, $oldManifest] = git($root, ['show', $ref . ':' . $rel]);
        if ($code !== 0) {
            $skipped[] = $rel . '  (比べる側の manifest.json を git から取り出せない)';
            continue;
        }
    }
    $oldVer = manifestString($oldManifest, 'version');
    if ($oldVer === null) {
        $skipped[] = $rel . '  (比べる側の manifest.json の JSON が壊れている、または version が無い)';
        continue;
    }
    $compared++;
    $newManifest = file_get_contents($root . '/' . $rel);
    foreach (eventsWithoutSince($oldManifest, $newManifest) as $event) {
        $violations[] = sprintf('%s  増えたイベント %s の eventsSince に、%s より後の version がありません', $rel, $event, $oldVer);
    }

    $changed = comparableManifest($oldManifest) !== comparableManifest($newManifest);
    $dir = dirname($rel);
    $newFile = manifestString($newManifest, 'file');
    if (!$changed && $newFile !== null) {
        [$code, $oldBody] = git($root, ['show', $ref . ':' . $dir . '/' . $newFile]);
        $changed = $code !== 0 || $oldBody !== @file_get_contents($root . '/' . $dir . '/' . $newFile);
    }
    if (!$changed) {
        continue;
    }
    if ($oldVer === manifestString($newManifest, 'version')) {
        $base = $ref === $tag ? $tag : substr($ref, 0, 9);
        $violations[] = sprintf(
            '%s  version %s が %s から変わっていません。本体か manifest.json を変えたので、version（要素の版）を上げてください',
            $rel,
            $oldVer,
            $base
        );
    }
}

// 比べるタグの本体を手直しと見誤らないこと（指紋の一覧の作り直し忘れ）
try {
    $manifests = bundledManifests($root);
    foreach (bundledTagBodies($root, $tag, $manifests) as $entry) {
        if (!EvoElementBody::isBundledBody($manifests[$entry['identifier']], $entry['body'])) {
            $violations[] = sprintf(
                '%s  %s の本体が、今の本体にも指紋の一覧にもありません。php .github/scripts/bundled-element-bodies.php で一覧を作り直してください',
                $entry['path'],
                $tag
            );
        }
    }
} catch (EvoElementManifestException $e) {
    $violations[] = '指紋の一覧を確かめられません: ' . $e->getMessage();
}

foreach ($violations as $v) {
    echo $v, "\n";
}
echo "compared {$compared} elements, skipped " . count($skipped) . "\n";
foreach ($skipped as $s) {
    echo "skipped  {$s}\n";
}
echo count($violations), " violations\n";
exit($violations ? 1 : 0);
