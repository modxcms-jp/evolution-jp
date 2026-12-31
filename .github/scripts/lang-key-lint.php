<?php
/**
 * 日本語と英語の言語ファイルで、片方にしか無いキーを検出する（Issue #1753）。
 *
 * 対象: install/langs/・manager/includes/lang/ の ja.php と en.php、manager/includes/lang/ja/ と en/ の同じ名前のファイル。
 * 全体のファイルにまとめて読むファイル（DocumentParser の lexiconFiles()）は、日英の両方に無ければ止まる。
 * インストーラーは選んだ言語のファイルだけを読み、管理画面は英語の値で補って読む。
 * どちらも、英語に無いキーは補われずにキー名や空のまま画面に出る。
 *
 * 実行: php .github/scripts/lang-key-lint.php [--root=<ルート>]
 * 違反がなければ "0 violations" と出して終了コード 0、あれば 1 で終わる（言語ファイルを読めない・キーを数えきれないときは 2）。
 * 読んだ言語ファイルの数とキーの数も出す。
 *
 * あわせて、各言語ファイルについて次を検出する。
 * - style-attr: 値に style= がある（見た目は CSS のクラスで決める。assets/docs/ui-wording.md）
 * - key-duplicate: 同じキーを 2 回以上定義している（PHP では後の定義だけが効き、前の定義は気づかれず残る）
 *   include した結果では重複が消えるので、ソースのトークンから `$_lang['key'] =` の代入と
 *   `return [` の配列のキーを数える。キーは文字列リテラルで書く（連結・定数・変数のキーは数えられないので、
 *   数えた種類の数が読み込んだキーの数と合わないときは終了コード 2 で止める）。
 *
 * まとめて読むファイルどうしと、全体のファイルとの間で同じキーを定義しているときも key-duplicate にする
 * （後に読んだ値で黙って上書きされる）。
 */

$root = dirname(__DIR__, 2);
foreach (array_slice($argv, 1) as $arg) {
    if (strpos($arg, '--root=') !== 0 || strlen($arg) === 7) {
        fwrite(STDERR, "知らない引数です: {$arg}（使えるのは --root=<ルート> だけです）\n");
        exit(2);
    }
    $root = rtrim(substr($arg, 7), '/');
}
$pairs = [
    ['install/langs/ja.php', 'install/langs/en.php'],
    ['manager/includes/lang/ja.php', 'manager/includes/lang/en.php'],
];
/** 全体の言語ファイルにまとめて読むファイルの名前。一覧は DocumentParser の trait にある */
function mergedFiles($root)
{
    $trait = "{$root}/manager/includes/traits/document.parser.utility.trait.php";
    if (!is_file($trait)) {
        fwrite(STDERR, "まとめて読むファイルの一覧がありません: {$trait}\n");
        exit(2);
    }
    require_once $trait;
    $reader = new class {
        use DocumentParserUtilityTrait;
    };
    return $reader->lexiconFiles();
}

$mergedFiles = mergedFiles($root);

// 用途ごとに分けた言語ファイル。片方の言語にしか無いファイルは、下で読めずに止まる
$groups = [];
foreach ($mergedFiles as $name) {
    $groups["{$name}.php"] = true;
}
foreach (glob("{$root}/manager/includes/lang/{ja,en}/*.php", GLOB_BRACE) as $path) {
    $groups[basename($path)] = true;
}
foreach (array_keys($groups) as $name) {
    $pairs[] = ["manager/includes/lang/ja/{$name}", "manager/includes/lang/en/{$name}"];
}

/** 言語ファイルの値（キー => 値）を返す。$_lang に書き込む形（install）と、配列を返す形（manager）の両方を読める */
function langValues($path)
{
    if (!is_file($path)) {
        fwrite(STDERR, "言語ファイルがありません: {$path}\n");
        exit(2);
    }
    $_lang = [];
    $result = include $path;
    $values = is_array($result) ? $result : $_lang;
    if (!$values) {
        fwrite(STDERR, "言語ファイルからキーを読めません: {$path}\n");
        exit(2);
    }
    return $values;
}

/** ソースのトークンから、キーの定義を出てきた順に返す（クォートの種類は区別しない） */
function definedKeys($path)
{
    $source = file_get_contents($path);
    if ($source === false) {
        fwrite(STDERR, "言語ファイルを読めません: {$path}\n");
        exit(2);
    }
    $tokens = array_values(array_filter(token_get_all($source), function ($t) {
        return !is_array($t) || !in_array($t[0], [T_WHITESPACE, T_COMMENT, T_DOC_COMMENT], true);
    }));
    $text = function ($i) use ($tokens) {
        $t = $tokens[$i] ?? null;
        return is_array($t) ? $t[1] : (string) $t;
    };
    $unquote = function ($literal) {
        $body = substr($literal, 1, -1);
        return $literal[0] === "'" ? str_replace(["\\'", '\\\\'], ["'", '\\'], $body) : stripcslashes($body);
    };
    $keys = [];
    $depth = 0;
    $inReturn = false;
    $n = count($tokens);
    for ($i = 0; $i < $n; $i++) {
        $t = $tokens[$i];
        if (is_array($t) && $t[0] === T_VARIABLE && $t[1] === '$_lang'
            && $text($i + 1) === '['
            && isset($tokens[$i + 2]) && is_array($tokens[$i + 2]) && $tokens[$i + 2][0] === T_CONSTANT_ENCAPSED_STRING
            && $text($i + 3) === ']' && $text($i + 4) === '=') {
            $keys[] = $unquote($tokens[$i + 2][1]);
            continue;
        }
        if (is_array($t) && $t[0] === T_RETURN) {
            $inReturn = true;
            continue;
        }
        if (!$inReturn) {
            continue;
        }
        if (!is_array($t)) {
            if ($t === '[' || $t === '(') {
                $depth++;
            } elseif ($t === ']' || $t === ')') {
                $depth--;
            }
        } elseif ($depth === 1 && $t[0] === T_CONSTANT_ENCAPSED_STRING
            && $text($i - 1) !== '.' && $text($i + 1) !== '.'
            && isset($tokens[$i + 1]) && is_array($tokens[$i + 1]) && $tokens[$i + 1][0] === T_DOUBLE_ARROW) {
            $keys[] = $unquote($t[1]);
        }
    }
    return $keys;
}

/** 言語ファイルの検査（style= と二重定義）。違反の行を返す */
function lintLangFile($path, $label, $values)
{
    $out = [];
    foreach ($values as $key => $value) {
        if (is_string($value) && preg_match('/\bstyle\s*=/i', $value)) {
            $out[] = "{$label}  style-attr  {$key}";
        }
    }
    $defined = definedKeys($path);
    if (count(array_unique($defined)) !== count($values)) {
        fwrite(STDERR, "キーを数えきれません（ソースから数えた種類 " . count(array_unique($defined)) . " と読み込んだ " . count($values) . " が合いません）: {$path}\n");
        exit(2);
    }
    foreach (array_count_values($defined) as $key => $count) {
        if ($count > 1) {
            $out[] = "{$label}  key-duplicate  {$key} ({$count} 回)";
        }
    }
    return $out;
}

$violations = [];
$fileCount = 0;
$keyCount = 0;
foreach ($pairs as $pair) {
    $keys = [];
    foreach ($pair as $file) {
        $values = langValues("{$root}/{$file}");
        $keys[] = array_keys($values);
        $fileCount++;
        $keyCount += count($values);
        foreach (lintLangFile("{$root}/{$file}", $file, $values) as $v) {
            $violations[] = $v;
        }
    }
    foreach (array_diff($keys[0], $keys[1]) as $key) {
        $violations[] = "{$pair[1]}  key-missing  {$key}";
    }
    foreach (array_diff($keys[1], $keys[0]) as $key) {
        $violations[] = "{$pair[0]}  key-missing  {$key}";
    }
}

foreach (['ja', 'en'] as $code) {
    $files = ["manager/includes/lang/{$code}.php"];
    foreach ($mergedFiles as $name) {
        $files[] = "manager/includes/lang/{$code}/{$name}.php";
    }
    $definedIn = [];
    foreach ($files as $file) {
        foreach (array_keys(langValues("{$root}/{$file}")) as $key) {
            if (isset($definedIn[$key])) {
                $violations[] = "{$file}  key-duplicate  {$key} ({$definedIn[$key]} にもある)";
                continue;
            }
            $definedIn[$key] = $file;
        }
    }
}

foreach ($violations as $v) {
    echo $v, "\n";
}
echo "scanned: {$fileCount} files, {$keyCount} keys\n";
echo count($violations), " violations\n";
exit($violations ? 1 : 0);
