<?php
/**
 * ドキュメントから存在しないファイルへの参照を検出する（Issue #2194）。
 *
 * 対象: assets/docs/・.claude/skills/・.codex/skills/・.agent/ 以下の *.md と AGENTS.md。
 * .agent/plans/ は過去の記録なので見ない。
 * バッククォートで囲んだパス:
 *   パスとして読む条件は、スラッシュを含み、ファイル名が既知の拡張子で終わる（または . で始まる）こと。
 *   読まないもの: URL、<...>・{...}・*・$ を含むもの、~ や .. を含むもの、ブランチ名のように拡張子が既知でないもの。
 *   解決先: リポジトリのルート・書かれたファイルのフォルダー・スキルのフォルダー・manager/media/style/（テーマの common/ など）からの相対。
 * Markdown のリンク（](...)）:
 *   URL と # だけのものを除く全部を見る。書かれたファイルのフォルダーから .. を解いて探し、リポジトリの外に出たら違反。
 * 存在しなくてよい参照は $allow に「書かれたファイル => [参照 => 理由]」で持つ。
 * 使われなくなった項目と、すでに実在するパスの項目は違反として出す。
 *
 * 実行: php .github/scripts/doc-ref-lint.php
 * 違反がなければ "0 violations" と出して終了コード 0、あれば 1 で終わる（走査対象が 0 件のときは 2）。
 * 走査したファイル数と参照の数も出す。
 */

$root = $argv[1] ?? dirname(__DIR__, 2);

/**
 * インストール・実行・検証で作業ツリーに作られるパス（前方一致）。git の管理の外にあるので、
 * 作業ツリーにあっても、除外の項目が古くなった（allow-exists）とはみなさない。
 */
$generated = [
    'manager/includes/config.inc.php',
    'install/install-config.php',
    'temp/',
];

/**
 * 存在しなくてよい参照。書かれたファイル => [参照 => 理由]。
 * 予定のパス、実行や設定で作られるパス、書き方の例、過去のバージョンにだけあるパス、消したファイルを、理由つきで持つ。
 * 本体にあるはずのファイルの参照切れは、ここに足さずに docs を直す。
 */
$allow = [
    '.agent/PLANS.md' => [
        '.agent/plans/YYYY-MM-DD-task-name.md' => '名前の付け方の例',
    ],
    '.agent/agents/planner.md' => [
        '.agent/plans/YYYY-MM-DD-task-name.md' => '名前の付け方の例',
    ],
    '.claude/skills/adaptive-validation-runner/references/environment.md' => [
        'install/install-config.php' => '検証のとき一時的に置くファイル',
        'manager/includes/config.inc.php' => 'インストールが作る設定ファイル（リポジトリには無い）',
    ],
    '.claude/skills/adaptive-validation-runner/references/upgrade-fixtures.md' => [
        'install/setup.sql' => '1.0.0J〜1.0.6J にだけあったファイル',
        'install/sql/both_createtables.sql' => '1.0.7J〜1.0.16J にだけあったファイル',
        'install/sql/create_tables.sql' => '1.0.17J〜1.3.x にあったファイル（タグから読む）',
    ],
    '.claude/skills/doc-maintainer/SKILL.md' => [
        'doc-maintainer/SKILL.md' => 'パス表記ゆれの例',
    ],
    '.claude/skills/exec-plan/SKILL.md' => [
        '.agent/plans/YYYY-MM-DD-task-name.md' => '名前の付け方の例',
    ],
    '.claude/skills/skill-creator/SKILL.md' => [
        'references/affected-files.md' => 'スキルの作り方の例で、実在しないファイル名を使う',
        'references/patterns.md' => 'スキルの作り方の例で、実在しないファイル名を使う',
        'references/jquery-inventory.md' => 'スキルの作り方の例で、実在しないファイル名を使う',
        'references/conversion-rules.md' => 'スキルの作り方の例で、実在しないファイル名を使う',
        'references/parse-flow.md' => 'スキルの作り方の例で、実在しないファイル名を使う',
    ],
    '.claude/skills/skill-creator/references/skill-design-guide.md' => [
        'scripts/migrate.py' => 'スキルの作り方の例で、実在しないファイル名を使う',
        'scripts/inventory.py' => 'スキルの作り方の例で、実在しないファイル名を使う',
        'references/affected-files.md' => 'スキルの作り方の例で、実在しないファイル名を使う',
        'references/patterns.md' => 'スキルの作り方の例で、実在しないファイル名を使う',
        'references/parse-flow.md' => 'スキルの作り方の例で、実在しないファイル名を使う',
        'assets/plugin-template.php' => 'スキルの作り方の例で、実在しないファイル名を使う',
        'assets/config-template.php' => 'スキルの作り方の例で、実在しないファイル名を使う',
        'references/cache-internals.md' => 'スキルの作り方の例で、実在しないファイル名を使う',
        'references/cache-events.md' => 'スキルの作り方の例で、実在しないファイル名を使う',
    ],
    'assets/docs/ai-runtime-governance.md' => [
        '.claude/CLAUDE.md' => 'Claude Code が読む場所の名前（このリポジトリには置かない）',
    ],
    'assets/docs/architecture.md' => [
        'manager/includes/config.inc.php' => 'インストールが作る設定ファイル（リポジトリには無い）',
    ],
    'assets/docs/cache-mechanism.md' => [
        'temp/cache/plugin.siteCache.idx.php' => 'キャッシュの書き出し先（実行時に作る）',
        'temp/cache/basicConfig.php' => 'キャッシュの書き出し先（実行時に作る）',
    ],
    'assets/docs/deprecations.md' => [
        'assets/imagesphoto.jpg' => '@DIRECTORY の値の、直す前の例',
        'assets/images/photo.jpg' => '@DIRECTORY の値の例',
        'news/%E6%96%B0%E3%82%B5….html' => 'URL の例',
        'news/新サービス.html' => 'URL の例',
        'manager/includes/cli/commands/db-backup.php' => 'マイグレーション 20261203_120000_remove_cli_db_backup が消すファイル',
        'temp/cache/plugin.siteCache.idx.php' => 'キャッシュの書き出し先（実行時に作る）',
        'configs/default.config.php' => 'Ditto・Wayfinder の消した設定ファイル（サイトの側にあった）',
        'configs/名前.config.php' => 'Wayfinder の設定ファイルの書き方の例',
        '&config=assets/my/wf.php' => 'Wayfinder の &config の書き方の例',
        'configs/breadcrumb.class.inc.php' => 'Wayfinder の消したファイル',
        'configs/bootstrap-navbar.config.php' => 'Wayfinder の消した設定ファイル',
        'install/sql/create_tables.sql' => 'manager/includes/setup/ へ移した前の場所（マイグレーション 20261221_100000_remove_install_setup_files が消す）',
        'install/sql/system_eventnames.sql' => 'manager/includes/setup/ へ移した前の場所（マイグレーション 20261221_100000_remove_install_setup_files が消す）',
        'install/tpl/config.inc.tpl' => 'manager/includes/setup/ へ移した前の場所（マイグレーション 20261221_100000_remove_install_setup_files が消す）',
        'install/sqlParser.class.php' => 'manager/includes/ へ移した前の場所（マイグレーション 20261221_100000_remove_install_setup_files が消す）',
        'install/convert2utf8mb4.php' => 'manager/includes/ へ移した前の場所（マイグレーション 20261221_100000_remove_install_setup_files が消す）',
        'install/convert2innodb.php' => 'manager/includes/ へ移した前の場所（リリースには入っていない）',
        'install/sql/default_settings.sql' => 'manager/includes/setup/ へ移した前の場所（マイグレーション 20261222_100000_remove_install_sql_files が消す）',
        'install/sql/default_settings_custom.sql' => 'manager/includes/setup/ へ移した前の場所（マイグレーション 20261222_100000_remove_install_sql_files が消す）',
        'install/sql/sample_data.sql' => 'manager/includes/setup/ へ移した前の場所（マイグレーション 20261222_100000_remove_install_sql_files が消す）',
    ],
    'assets/docs/element-manifest.md' => [
        'configs/default.config.php' => 'Ditto・Wayfinder の消した設定ファイル（サイトの側にあった）',
        'temp/cache/plugin.siteCache.idx.php' => 'キャッシュの書き出し先（実行時に作る）',
    ],
    'assets/docs/jquery-migration.md' => [
        'assets/js/jquery.min.js' => '利用者が自分で置くファイルの例',
    ],
    'assets/docs/file-storage.md' => [
        'assets/app/managermanager/mm_rules.inc.php' => 'サイトが作るルールのファイル',
        'assets/plugins/managermanager/mm_rules.inc.php' => 'サイトが作るルールのファイル（今までの場所）',
    ],
    'assets/docs/manager-components.md' => [
        'manager/media/style/common/tooltip.css' => '予定。EvoTooltip の CSS を移す先',
    ],
    'assets/docs/migrations.md' => [
        'manager/includes/version_mismatch_guard.php' => '1.2 系の index.php が読むファイル（今の main には無い）',
    ],
    'assets/docs/online-update.md' => [
        'temp/update_check.json' => '新しいバージョンの確認の記録（実行時に作る）',
    ],
    'assets/docs/permissions.md' => [
        'install/sql/default_settings.sql' => '1.0.20J〜1.2.6J の配布物の場所（今は manager/includes/setup/）',
    ],
    'assets/docs/site-url.md' => [
        'temp/cache/basicConfig.php' => 'キャッシュの書き出し先（実行時に作る）',
        'manager/includes/config.inc.php' => 'インストールが作る設定ファイル（リポジトリには無い）',
    ],
    'assets/docs/template-system.md' => [
        'assets/images/photo.jpg' => '@DIRECTORY の値の例',
        'assets/templates/foo/style.css' => 'テンプレートの素材の URL の書き方の例',
    ],
];

$files = [];
foreach (['assets/docs', '.claude/skills', '.codex/skills', '.agent'] as $dir) {
    if (!is_dir("{$root}/{$dir}")) {
        fwrite(STDERR, "走査するディレクトリがありません: {$dir}\n");
        exit(2);
    }
    $it = new RecursiveIteratorIterator(new RecursiveDirectoryIterator("{$root}/{$dir}", FilesystemIterator::SKIP_DOTS));
    foreach ($it as $f) {
        $rel = substr($f->getPathname(), strlen($root) + 1);
        if (!$f->isFile() || substr($rel, -3) !== '.md') {
            continue;
        }
        if (strpos($rel, '.agent/plans/') === 0) {
            continue;
        }
        $files[] = $rel;
    }
}
if (is_file("{$root}/AGENTS.md")) {
    $files[] = 'AGENTS.md';
}
sort($files);

if (!$files) {
    fwrite(STDERR, "走査するファイルがありません\n");
    exit(2);
}

/** バッククォートの中身が、存在を確かめるパスかどうか */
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
    return (bool) preg_match('~(^|/)([^/]+\.(php|md|js|css|json|ya?ml|sql|sh|svg|png|gif|jpe?g|txt|html?|tpl|xml|py|ini|zip)|\.[A-Za-z0-9_-]+)$~i', $ref);
}

/** $dir（ルートからの相対）を起点に ref の . と .. を解く。ルートの外に出たら null */
function resolveFrom($dir, $ref)
{
    $parts = $ref[0] === '/' ? [] : ($dir === '.' ? [] : explode('/', $dir));
    foreach (explode('/', $ref) as $seg) {
        if ($seg === '' || $seg === '.') {
            continue;
        }
        if ($seg === '..') {
            if (!$parts) {
                return null;
            }
            array_pop($parts);
            continue;
        }
        $parts[] = $seg;
    }
    return implode('/', $parts);
}

/**
 * 書かれたファイルから見た参照が実在するかを返す。ルートの外に出るリンクは null。
 * リンクは書かれたファイルのフォルダーから解く。バッククォートのパスは、ルート・書かれたファイルのフォルダー・
 * スキルのフォルダー・manager/media/style/（テーマの common/ など）のどれかにあればよい。
 */
function refExists($root, $file, $ref, $isLink)
{
    $dir = dirname($file);
    if ($isLink) {
        $target = resolveFrom($dir, $ref);
        return $target === null ? null : file_exists("{$root}/{$target}");
    }
    $bases = ['.', $dir, 'manager/media/style'];
    if (preg_match('~^(\.(?:claude|codex)/skills/[^/]+)/~', $file, $m)) {
        $bases[] = $m[1];
    }
    foreach ($bases as $base) {
        if (file_exists("{$root}/{$base}/{$ref}")) {
            return true;
        }
    }
    return false;
}

/** 作業ツリーに作られるパスか */
function isGenerated($ref, $generated)
{
    foreach ($generated as $prefix) {
        if (strpos($ref, $prefix) === 0) {
            return true;
        }
    }
    return false;
}

$violations = [];
$refCount = 0;
$used = [];
foreach ($files as $file) {
    $lines = file("{$root}/{$file}", FILE_IGNORE_NEW_LINES);
    $fileAllow = $allow[$file] ?? [];
    foreach ($lines as $no => $line) {
        $at = $file . ':' . ($no + 1);
        $refs = [];
        if (preg_match_all('/`([^`]+)`/', $line, $m)) {
            foreach ($m[1] as $r) {
                $r = ltrim(preg_replace('/[#:?].*$/', '', $r), '/');
                if (isPathLike($r)) {
                    $refs[] = [$r, false];
                }
            }
        }
        if (preg_match_all('/\]\(([^)\s]+)(?:\s+"[^"]*")?\)/', $line, $m)) {
            foreach ($m[1] as $r) {
                if (preg_match('~^[a-z][a-z0-9+.-]*:~i', $r) || $r[0] === '#') {
                    continue;
                }
                $r = preg_replace('/[#?].*$/', '', $r);
                if ($r !== '') {
                    $refs[] = [$r, true];
                }
            }
        }
        foreach ($refs as [$ref, $isLink]) {
            $refCount++;
            if (isset($fileAllow[$ref])) {
                $used[$file][$ref] = true;
                continue;
            }
            $exists = refExists($root, $file, $ref, $isLink);
            if ($exists === null) {
                $violations[] = "{$at}  ref-outside-repo  {$ref}";
            } elseif (!$exists) {
                $violations[] = "{$at}  ref-missing  {$ref}";
            }
        }
    }
}

foreach ($allow as $file => $entries) {
    foreach ($entries as $ref => $reason) {
        if (!isset($used[$file][$ref])) {
            $violations[] = "{$file}  allow-unused  {$ref}";
        } elseif (!isGenerated($ref, $generated) && (refExists($root, $file, $ref, false) || refExists($root, $file, $ref, true))) {
            $violations[] = "{$file}  allow-exists  {$ref}";
        }
    }
}

foreach ($violations as $v) {
    echo $v, "\n";
}
echo 'scanned: ', count($files), " files, {$refCount} refs\n";
echo count($violations), " violations\n";
exit($violations ? 1 : 0);
