<?php
/**
 * 配布をやめた同梱の要素のファイルが、削除の一覧に書き忘れられていないかを検査する（Issue #2532）。
 *
 * 上書きで更新したサイトには、配布をやめたファイルが残る。消すには manager/includes/retired_files.class.inc.php の
 * EvoRetiredFiles の一覧とマイグレーションが要る（assets/docs/migrations.md の「配布から外したファイル」）。
 *
 * 対象: 版が manager/includes/version.inc.php の $modx_version 以下の release-* タグ（比べ方は element-version-lint.php と同じ）の assets/{snippets,plugins,modules}/<名前>/ の下にあって、今の作業ツリーに無いファイル。
 *   <名前> のディレクトリが今もある（今も同梱している）要素だけを見る。
 * 判定: 対象のファイルは、EvoRetiredFiles の一覧か、retired-files-keep.php の「残す」の一覧（理由つき）に無ければ違反。
 *   「残す」の一覧の項目が対象でない（今もある・どのタグにも無い・要素のフォルダーごと無い）か、EvoRetiredFiles の一覧にもあるときも違反。
 *
 * 実行: php .github/scripts/retired-files-lint.php [--root=<ルート>]
 * 違反がなければ "0 violations" と出して終了コード 0、あれば 1 で終わる（タグや一覧を読めないときは 2）。
 * 要 git。CI では actions/checkout に fetch-depth: 0 と fetch-tags: true を付ける。
 */

// git() は指紋の一覧を作るスクリプトのものを使う
require_once __DIR__ . '/bundled-element-bodies.php';
require_once dirname(__DIR__, 2) . '/manager/includes/version_requirement.class.inc.php';

function abortLint($message)
{
    fwrite(STDERR, $message . "\n");
    exit(2);
}

$root = dirname(__DIR__, 2);
foreach (array_slice($argv, 1) as $arg) {
    if (strpos($arg, '--root=') !== 0 || strlen($arg) === 7) {
        abortLint("知らない引数です: {$arg}（使えるのは [--root=<ルート>] です）");
    }
    $root = rtrim(substr($arg, 7), '/');
}

$listFile = $root . '/manager/includes/retired_files.class.inc.php';
$keepFile = $root . '/.github/scripts/retired-files-keep.php';
foreach ([$listFile, $keepFile] as $file) {
    if (!is_file($file)) {
        abortLint("一覧がありません: {$file}");
    }
}
define('MODX_BASE_PATH', $root . '/');
require_once $listFile;

$listed = [];
foreach (EvoRetiredFiles::groups() as $group) {
    foreach ($group['files'] as $file) {
        $listed[$group['dir'] . $file] = true;
    }
}
$keep = [];
foreach (require $keepFile as $files) {
    $keep += array_fill_keys($files, true);
}

[$code, $out] = git($root, ['tag', '-l', 'release-*']);
$tags = array_filter(explode("\n", $out));
if ($code !== 0 || !$tags) {
    abortLint('release-* タグを読めません。git fetch --tags でタグを取得してください（CI では actions/checkout に fetch-depth: 0 と fetch-tags: true を付ける）');
}

// 今の版より新しいタグは数えない（古い系列のブランチで、新しい系列が足したファイルを配布をやめたと見ないため）
$versionFile = $root . '/manager/includes/version.inc.php';
if (!is_file($versionFile) || !preg_match('/\$modx_version\s*=\s*[\'"]([^\'"]+)[\'"]/', file_get_contents($versionFile), $m)) {
    abortLint("version.inc.php から \$modx_version を読めません: {$versionFile}");
}
$current = EvoVersionRequirement::withoutJ($m[1]);
$tags = array_filter($tags, static function ($tag) use ($current) {
    return version_compare(EvoVersionRequirement::withoutJ($tag), $current, '<=');
});
if (!$tags) {
    abortLint("今の版（{$current}）以下の release-* タグが無いので、比べる基準がありません（何も検査していません）");
}

$retired = [];
foreach ($tags as $tag) {
    [$code, $out] = git($root, ['ls-tree', '-r', '-z', '--name-only', $tag, '--', 'assets/snippets', 'assets/plugins', 'assets/modules']);
    if ($code !== 0) {
        abortLint("タグ {$tag} のファイルの一覧を読めません");
    }
    foreach (array_filter(explode("\0", $out), 'strlen') as $path) {
        $parts = explode('/', $path);
        if (count($parts) > 3 && is_dir("{$root}/{$parts[0]}/{$parts[1]}/{$parts[2]}") && !file_exists("{$root}/{$path}")) {
            $retired[$path] = $tag;
        }
    }
}
ksort($retired);

$violations = [];
foreach ($retired as $path => $tag) {
    if (!isset($listed[$path]) && !isset($keep[$path])) {
        $violations[] = "{$path}  not-listed  {$tag} が配布していて今は無いファイルです。サイトから消すなら EvoRetiredFiles の一覧とマイグレーションに、残すなら retired-files-keep.php に理由とともに足してください";
    }
}
foreach (array_keys($keep) as $path) {
    if (!isset($retired[$path])) {
        $violations[] = "{$path}  stale-keep  「残す」の一覧にありますが、配布をやめたファイルではありません（今もあるか、今の版以下のどのタグにも無いか、要素のフォルダーごと無くなっています）";
    } elseif (isset($listed[$path])) {
        $violations[] = "{$path}  keep-and-listed  「残す」の一覧と EvoRetiredFiles の一覧の両方にあります";
    }
}

foreach ($violations as $v) {
    echo $v, "\n";
}
echo 'scanned ', count($tags), ' tags, ', count($retired), " retired files\n";
echo count($violations), " violations\n";
exit($violations ? 1 : 0);
