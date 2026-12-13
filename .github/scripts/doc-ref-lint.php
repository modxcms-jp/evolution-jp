<?php
/**
 * ドキュメントから存在しないファイルへの参照を検出する（Issue #2194）。
 *
 * 対象: assets/docs/・.claude/skills/ 以下の *.md、AGENTS.md、.agent/ 直下の *.md。
 * .agent/plans/・.agent/runs/ は過去の記録なので見ない。
 * 見る参照: バッククォートで囲んだパスと、Markdown の相対リンク。
 * パスとして読む条件: スラッシュを含み、ファイル名の部分に拡張子がある。
 * 読まないもの: URL、<...>・{...}・*・$ を含むもの、~ や .. を含むもの、拡張子が既知でないもの（ブランチ名など）、
 * 除外の一覧（$allow・$skipDirs。理由つき）にあるもの。
 * 解決先: リポジトリのルート・書かれたファイルのフォルダー・スキルのフォルダー・manager/media/style/（テーマの common/ など）からの相対。
 *
 * 実行: php .github/scripts/doc-ref-lint.php
 * 違反がなければ "0 violations" と出して終了コード 0、あれば 1 で終わる（走査対象が 0 件のときは 2）。
 * 走査したファイル数と参照の数も出す。
 */

$root = $argv[1] ?? dirname(__DIR__, 2);

/**
 * 存在しなくてよい参照。key は参照の文字列、値はその理由。
 * 予定のパス、実行や設定で作られるパス、書き方の例、過去のバージョンにだけあるパスを、理由つきでここに持つ。
 * 本体にあるはずのファイルの参照切れは、ここに足さずに docs を直す。
 */
$allow = [
    // 予定のファイル
    'manager/media/style/common/tooltip.css' => '予定。EvoTooltip の CSS を移す先',
    // 実行・設定・インストールで作られるファイル
    'temp/cache/plugin.siteCache.idx.php' => 'キャッシュの書き出し先（実行時に作る）',
    'temp/cache/basicConfig.php' => 'キャッシュの書き出し先（実行時に作る）',
    'manager/includes/config.inc.php' => 'インストールが作る設定ファイル（リポジトリには無い）',
    'install/install-config.php' => '検証のとき一時的に置くファイル',
    // Claude Code が探す場所の説明
    '.claude/CLAUDE.md' => 'Claude Code が読む場所の名前（このリポジトリには置かない）',
    // 過去のバージョンにだけあるファイル・消したファイル
    'install/setup.sql' => '1.0.0J〜1.0.6J にだけあったファイル',
    'install/sql/both_createtables.sql' => '1.0.7J〜1.0.16J にだけあったファイル',
    'configs/default.config.php' => 'Ditto・Wayfinder の消した設定ファイル（サイトの側にあった）',
    'configs/breadcrumb.class.inc.php' => 'Wayfinder の消したファイル',
    'configs/bootstrap-navbar.config.php' => 'Wayfinder の消した設定ファイル',
    // 書き方の例
    '.agent/plans/YYYY-MM-DD-task-name.md' => '名前の付け方の例',
    'doc-maintainer/SKILL.md' => 'パス表記ゆれの例',
    'assets/js/jquery.min.js' => '利用者が自分で置くファイルの例',
    'assets/images/photo.jpg' => '@DIRECTORY の値の例',
    'assets/imagesphoto.jpg' => '@DIRECTORY の値の、直す前の例',
    'configs/名前.config.php' => 'Wayfinder の設定ファイルの書き方の例',
    '&config=assets/my/wf.php' => 'Wayfinder の &config の書き方の例',
    'news/新サービス.html' => 'URL の例',
    'news/%E6%96%B0%E3%82%B5….html' => 'URL の例',
];

/** 中を見ないディレクトリ。key は先頭が一致するパス、値はその理由 */
$skipDirs = [
    '.claude/skills/skill-creator/' => 'スキルの作り方の説明で、実在しないファイル名を例に使う',
];

$files = [];
foreach (['assets/docs', '.claude/skills'] as $dir) {
    if (!is_dir("{$root}/{$dir}")) {
        fwrite(STDERR, "走査するディレクトリがありません: {$dir}\n");
        exit(2);
    }
    $it = new RecursiveIteratorIterator(new RecursiveDirectoryIterator("{$root}/{$dir}", FilesystemIterator::SKIP_DOTS));
    foreach ($it as $f) {
        if ($f->isFile() && substr($f->getFilename(), -3) === '.md') {
            $files[] = substr($f->getPathname(), strlen($root) + 1);
        }
    }
}
if (is_file("{$root}/AGENTS.md")) {
    $files[] = 'AGENTS.md';
}
foreach (glob("{$root}/.agent/*.md") ?: [] as $f) {
    $files[] = '.agent/' . basename($f);
}
$files = array_values(array_filter($files, function ($f) use ($skipDirs) {
    foreach (array_keys($skipDirs) as $prefix) {
        if (strpos($f, $prefix) === 0) {
            return false;
        }
    }
    return true;
}));
sort($files);

if (!$files) {
    fwrite(STDERR, "走査するファイルがありません\n");
    exit(2);
}

/** 参照の文字列が、存在を確かめるパスかどうか */
function isPathLike($ref)
{
    if ($ref === '' || preg_match('~^[a-z][a-z0-9+.-]*:~i', $ref) || $ref[0] === '#' || $ref[0] === '~') {
        return false;
    }
    if (preg_match('/[<>{}*$|\s]/', $ref) || strpos($ref, '..') !== false) {
        return false;
    }
    if (strpos(rtrim($ref, '/'), '/') === false) {
        return false;
    }
    return (bool) preg_match('~(^|/)[^/]+\.(php|md|js|css|json|ya?ml|sql|sh|svg|png|gif|jpe?g|txt|html?|tpl|xml|py|txt|ini|htaccess|zip)$~i', $ref);
}

$violations = [];
$refCount = 0;
foreach ($files as $file) {
    $lines = file("{$root}/{$file}", FILE_IGNORE_NEW_LINES);
    $dir = dirname($file);
    $bases = ['.', $dir, 'manager/media/style'];
    if (preg_match('~^(\.claude/skills/[^/]+)/~', $file, $m)) {
        $bases[] = $m[1];
    }
    foreach ($lines as $no => $line) {
        $refs = [];
        if (preg_match_all('/`([^`]+)`/', $line, $m)) {
            foreach ($m[1] as $r) {
                $refs[] = $r;
            }
        }
        if (preg_match_all('/\]\(([^)\s]+)\)/', $line, $m)) {
            foreach ($m[1] as $r) {
                $refs[] = $r;
            }
        }
        foreach ($refs as $ref) {
            $ref = preg_replace('/[#:?].*$/', '', $ref);
            $ref = ltrim($ref, '/');
            if (!isPathLike($ref)) {
                continue;
            }
            $refCount++;
            if (isset($allow[$ref])) {
                continue;
            }
            foreach ($bases as $base) {
                if (file_exists("{$root}/{$base}/{$ref}")) {
                    continue 2;
                }
            }
            $violations[] = $file . ':' . ($no + 1) . "  ref-missing  {$ref}";
        }
    }
}

foreach ($violations as $v) {
    echo $v, "\n";
}
echo 'scanned: ', count($files), " files, {$refCount} refs\n";
echo count($violations), " violations\n";
exit($violations ? 1 : 0);
