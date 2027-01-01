<?php
/**
 * 管理画面のリクエスト値の扱いと、JS への埋め込みの逸脱を検出する（Issue #493 の M3）。
 *
 * 検出するもの:
 *   sql-embed   processor と manager/includes/ の中で、リクエストの値（getv() / anyv() / postv() / cookiev() / *_strvar() / *_textvar() / $_GET など）を
 *               db()->escape() や (int)・*_intvar()・*_uintvar() を通さずに、SQL の文字列へ埋め込む・DB の呼び出しや where() へ渡す書き方。
 *               値を代入した変数・配列も追う（同じファイルの中で、上から順に）
 *   js-escape   <script> の中へ埋め込む値に addslashes() や db()->escape() を使う書き方（js_literal() を使う）
 *   csrf-action 番号の表（manager/includes/manager_actions.class.inc.php）で processor を読み込むアクションのうち、
 *               csrfProtectedActions() の一覧にも、このスクリプトの除外リストにも載っていないもの
 *   csrf-get    非推奨の csrfUrl() / EvoCsrf.url() の使用。状態を変える操作は GET では受け付けない（405）ので、
 *               リンク・ボタンには data-evo-post 属性を付け、JS からは EvoCsrf.post() で送る
 *   raw-input   生の値のヘルパー（getv() / postv() / anyv() / cookiev()）の戻り値を、型を確かめずに、そのまま文字列の関数
 *               （preg_*・trim 系・str* 系・substr・explode・implode・sprintf など）、ファイルの関数（is_file・file_exists など）、
 *               count()・in_array() の第 1 引数、出力の関数（hsc・htmlspecialchars・urlencode・rawurlencode）の引数に渡す書き方。
 *               リクエストは配列や空の値も送れるので、PHP 8 以降で警告や TypeError になる。型つきのヘルパー（get_strvar() など）で
 *               取り出すか、is_string() / is_array() で確かめてから渡す（assets/docs/request-input.md）。
 *               既定値を渡しても配列は届くので、既定値の有無は問わない。直接の入れ子（trim(getv('x'))）だけを見て、
 *               変数を経由する形（$x = getv('x'); trim($x);）は追わない。走査は manager/・assets/（assets/plugins 配下の各プラグインの tinymce で始まるディレクトリを除く）・install/。
 *               既知の取りこぼし: 括弧で包む（trim((getv('x')))）・@ を付ける（trim(@getv('x'))）・連結する（hsc(getv('x') . 'a')）形。
 *               メソッドは evo()->hsc() / ->htmlspecialchars() だけ対象にする。(string) の直後の生の値も検出する
 *
 *   superglobal $_GET・$_POST・$_REQUEST・$_COOKIE の直接の使用（getv() / postv() / anyv() / cookiev() と型つきのヘルパーを使う。assets/docs/request-input.md）。
 *               $_SESSION・$_SERVER は対象にしない。除外する場所は $superglobalExcluded に理由つきで持つ。
 *               走査は manager/・assets/（assets/plugins 配下の各プラグインの tinymce で始まるディレクトリを除く）・install/ と index.php。
 *               コメントと単一引用符の文字列の中は見ない。二重引用符の中の展開（"$_GET[x]"）は検出する。
 *               既知の取りこぼし: $GLOBALS['_GET']・${'_GET'}。ヘルパーを読み込む前の行は、行末の ignore で抑止する
 *
 * 実行: php .github/scripts/security-lint.php [--root=<ルート>]
 * 違反がなければ "0 violations" と出して終了コード 0、あれば 1 で終わる。走査したファイル数を最後の行の前に出す。
 * 走査の対象が 0 件のとき（processors が空など、何も見ていない）は終了コード 2 で終わる。
 *
 * 字句の並びだけで判定するので、取りこぼしも誤検出もありうる。誤検出は、書き方を直すか、
 * 行末に「// security-lint: ignore 理由」を書いて抑止する（理由は必須）。
 */

$root = dirname(__DIR__, 2);
foreach (array_slice($argv, 1) as $arg) {
    if (strpos($arg, '--root=') !== 0 || strlen($arg) === 7) {
        fwrite(STDERR, "知らない引数です: {$arg}（使えるのは --root=<ルート> だけです）\n");
        exit(2);
    }
    $root = rtrim(substr($arg, 7), '/');
}

// 状態を変えるが、CSRF の一覧に入れない processor のアクション（理由を書く）
$csrfExcludedActions = [
    112 => 'モジュールの実行。更新するかどうかがモジュールの実装次第で、モジュール内のリンクがすべて影響を受ける',
];

// リクエスト値のスーパーグローバルを直接使ってよいファイル（パスの前方一致 => 理由）。
// ヘルパーを読み込む前の行（index.php・conditional_get.inc.php）と、参照で書き換える無害化の行は、行末の ignore で抑止する
$superglobalExcluded = [
    'manager/includes/helpers.php' => 'ヘルパーの本体',
];

function main($root, $csrfExcludedActions, $superglobalExcluded)
{
    $violations = [];
    $scanned = ['sql-embed' => 0, 'js-escape' => 0, 'raw-input' => 0, 'superglobal' => 0];

    foreach (array_merge(phpFiles($root . '/manager/processors'), phpFiles($root . '/manager/includes')) as $file) {
        $scanned['sql-embed']++;
        foreach (lintSqlEmbed($file) as $v) {
            $violations[] = $v;
        }
    }
    foreach (phpFiles($root . '/manager', ['manager/includes/controls/', 'manager/media/']) as $file) {
        $scanned['js-escape']++;
        foreach (lintJsEscape($file) as $v) {
            $violations[] = $v;
        }
    }
    foreach (['manager', 'assets', 'install'] as $dir) {
        foreach (phpFiles($root . '/' . $dir) as $file) {
            if (preg_match('@^assets/plugins/[^/]+/tinymce[^/]*/@', relPath($file))) {
                continue;
            }
            $scanned['raw-input']++;
            foreach (lintRawInput($file) as $v) {
                $violations[] = $v;
            }
        }
    }
    if (!is_file($root . '/index.php')) {
        fwrite(STDERR, "走査するファイルがありません: {$root}/index.php\n");
        exit(2);
    }
    $superglobalFiles = array_merge(
        phpFiles($root . '/manager', array_keys($superglobalExcluded)),
        phpFiles($root . '/assets', array_keys($superglobalExcluded)),
        phpFiles($root . '/install', array_keys($superglobalExcluded)),
        [$root . '/index.php']
    );
    foreach ($superglobalFiles as $file) {
        $rel = relPath($file);
        if (isset($superglobalExcluded[$rel]) || preg_match('@^assets/plugins/[^/]+/tinymce[^/]*/@', $rel)) {
            continue;
        }
        $scanned['superglobal']++;
        foreach (lintSuperglobal($file) as $v) {
            $violations[] = $v;
        }
    }
    foreach (lintCsrfActions($root, $csrfExcludedActions) as $v) {
        $violations[] = $v;
    }
    foreach (lintCsrfGet($root) as $v) {
        $violations[] = $v;
    }

    $violations = array_values(array_filter($violations, function ($v) use ($root) {
        return !isIgnoredLine($root . '/' . $v['file'], $v['line']);
    }));
    usort($violations, function ($a, $b) {
        return [$a['file'], $a['line'], $a['rule']] <=> [$b['file'], $b['line'], $b['rule']];
    });
    $seen = [];
    foreach ($violations as $v) {
        $key = $v['file'] . ':' . $v['line'] . ':' . $v['rule'];
        if (isset($seen[$key])) {
            continue;
        }
        $seen[$key] = true;
        printf("%s:%d [%s] %s\n", $v['file'], $v['line'], $v['rule'], $v['message']);
    }
    $summary = [];
    foreach ($scanned as $rule => $count) {
        $summary[] = "{$rule} {$count}";
    }
    printf("scanned files: %s\n", implode(', ', $summary));
    $empty = array_keys(array_filter($scanned, function ($count) {
        return $count === 0;
    }));
    if ($empty) {
        fwrite(STDERR, '走査したファイルが 0 件の検査があります（何も見ていません）: ' . implode(', ', $empty) . "\n");
        exit(2);
    }
    printf("%d violations\n", count($seen));
    exit($seen ? 1 : 0);
}

// ---------------------------------------------------------------------------
// 共通
// ---------------------------------------------------------------------------

function phpFiles($dir, $excludes = [])
{
    global $root;
    $files = [];
    if (!is_dir($dir)) {
        fwrite(STDERR, "走査するディレクトリがありません: {$dir}\n");
        exit(2);
    }
    $it = new RecursiveIteratorIterator(new RecursiveDirectoryIterator($dir, FilesystemIterator::SKIP_DOTS));
    foreach ($it as $f) {
        if (!$f->isFile() || substr($f->getFilename(), -4) !== '.php') {
            continue;
        }
        $rel = relPath($f->getPathname());
        foreach ($excludes as $ex) {
            if (strpos($rel, $ex) === 0) {
                continue 2;
            }
        }
        $files[] = $f->getPathname();
    }
    sort($files);
    return $files;
}

function relPath($path)
{
    global $root;
    return ltrim(substr($path, strlen($root)), '/');
}

function isIgnoredLine($path, $line)
{
    static $cache = [];
    if (!isset($cache[$path])) {
        $cache[$path] = file($path);
    }
    $text = $cache[$path][$line - 1] ?? '';
    return (bool)preg_match('@//\s*security-lint:\s*ignore\s+\S@', $text);
}

function violation($file, $line, $rule, $message)
{
    return ['file' => relPath($file), 'line' => $line, 'rule' => $rule, 'message' => $message];
}

/**
 * 空白とコメントを除いたトークン列。各要素は [id, text, line]（1 文字のトークンは id が文字そのもの）
 */
function tokens($file)
{
    $out = [];
    $line = 1;
    foreach (token_get_all(file_get_contents($file)) as $t) {
        if (is_array($t)) {
            $line = $t[2];
            if (in_array($t[0], [T_WHITESPACE, T_COMMENT, T_DOC_COMMENT], true)) {
                continue;
            }
            $out[] = [$t[0], $t[1], $t[2]];
            $line += substr_count($t[1], "\n");
            continue;
        }
        $out[] = [$t, $t, $line];
    }
    return $out;
}

function isTok($t, $id, $text = null)
{
    if ($t === null || $t[0] !== $id) {
        return false;
    }
    return $text === null || strcasecmp($t[1], $text) === 0;
}

// $i の開き括弧に対応する閉じ括弧の位置
function matchParen($toks, $i)
{
    $open = $toks[$i][1];
    $close = ['(' => ')', '[' => ']', '{' => '}'][$open];
    $depth = 0;
    for ($n = count($toks); $i < $n; $i++) {
        $id = $toks[$i][0];
        if ($id === $open || ($open === '{' && in_array($id, [T_CURLY_OPEN, T_DOLLAR_OPEN_CURLY_BRACES], true))) {
            $depth++;
        } elseif ($id === $close) {
            $depth--;
            if ($depth === 0) {
                return $i;
            }
        }
    }
    return count($toks) - 1;
}

/**
 * 文（; と { } で区切った範囲）の [開始, 終了] の一覧。文字列の中の { } と、括弧の中の ; は区切りにしない
 */
function statements($toks)
{
    $list = [];
    $start = 0;
    $paren = 0;
    $inString = false;
    $strBrace = 0;
    $n = count($toks);
    for ($i = 0; $i < $n; $i++) {
        $t = $toks[$i];
        if ($t[0] === '"' || $t[0] === T_START_HEREDOC || $t[0] === T_END_HEREDOC) {
            $inString = $t[0] === T_START_HEREDOC ? true : ($t[0] === T_END_HEREDOC ? false : !$inString);
            continue;
        }
        if ($inString) {
            if ($t[0] === T_CURLY_OPEN || $t[0] === T_DOLLAR_OPEN_CURLY_BRACES) {
                $strBrace++;
            } elseif ($t[0] === '}' && $strBrace > 0) {
                $strBrace--;
            }
            continue;
        }
        if ($t[0] === '(') {
            $paren++;
        } elseif ($t[0] === ')') {
            $paren = max(0, $paren - 1);
        }
        $boundary = ($t[0] === ';' && $paren === 0)
            || $t[0] === '{' || $t[0] === '}'
            || in_array($t[0], [T_OPEN_TAG, T_OPEN_TAG_WITH_ECHO, T_CLOSE_TAG, T_INLINE_HTML], true);
        if ($boundary) {
            if ($i > $start) {
                $list[] = [$start, $i - 1];
            }
            $start = $i + 1;
            if ($t[0] === '{' || $t[0] === '}') {
                $paren = 0;
            }
        }
    }
    if ($start < $n) {
        $list[] = [$start, $n - 1];
    }
    return $list;
}

// ---------------------------------------------------------------------------
// sql-embed
// ---------------------------------------------------------------------------

const REQUEST_FUNCS = ['getv', 'anyv', 'postv', 'cookiev', 'get_strvar', 'post_strvar', 'any_strvar', 'get_textvar', 'post_textvar', 'any_textvar'];
const REQUEST_VARS = ['$_GET', '$_POST', '$_REQUEST', '$_COOKIE'];

// 引数の値が、そのまま文字列として結果に出てこない関数（判定・整数化・エスケープ・ハッシュなど）
const SAFE_FUNCS = [
    'isset', 'empty', 'is_numeric', 'is_array', 'is_string', 'is_int', 'is_scalar', 'ctype_digit',
    'in_array', 'array_key_exists', 'array_search', 'count', 'strlen', 'mb_strlen', 'intval', 'floatval', 'boolval', 'abs',
    'to_intvar', 'get_intvar', 'post_intvar', 'any_intvar', 'to_uintvar', 'get_uintvar', 'post_uintvar', 'any_uintvar', 'escape', 'where_in', 'and_where_in',
    'md5', 'sha1', 'hash', 'crc32', 'password_hash', 'password_verify', 'preg_match', 'strpos', 'stripos',
    'strcmp', 'strcasecmp', 'hash_equals', 'max', 'min', 'round', 'floor', 'ceil', 'number_format',
    'filter_var', 'checkdate', 'strtotime', 'date', 'gmdate', 'mktime', 'is_file', 'is_dir', 'file_exists',
    'hasPermission', 'isCsrfProtectedAction', 'validateCsrfToken', 'HashPassword', 'newCategory', 'checkCategory', 'resolveElementCategory',
];

// SQL を受け取る DBAPI のメソッド
const DB_METHODS = [
    'exec', 'query', 'rawQuery', 'delete', 'select', 'update', 'insert', 'insert_ignore', 'replace', 'save',
    'getObject', 'getObjectSql', 'getObjects', 'getValue', 'getColumn', 'importSql',
];

// 値をエスケープしないで SQL にする関数（ex_dbapi.php）
const SQL_FUNCS = ['where', 'and_where'];

function lintSqlEmbed($file)
{
    $toks = tokens($file);
    // 変数名 => 汚染したブロックの深さ。代入し直しで汚染を外すのは、その深さ以下（同じブロックか外側）で代入したときだけ。
    // 条件・ループの中だけで代入し直しても、通らない経路では元の値が残るため
    $tainted = [];
    $depths = braceDepths($toks);
    $out = [];
    // 関数の本体は別のスコープ。入るときに外側の状態を退避して空にし、出るときに戻す
    $scopes = functionBodies($toks);
    $stack = [];
    foreach (statements($toks) as [$s, $e]) {
        while ($stack && end($stack)['end'] < $s) {
            $tainted = array_pop($stack)['tainted'];
        }
        while ($scopes && $scopes[0][0] < $s) {
            [$bodyStart, $bodyEnd] = array_shift($scopes);
            if ($bodyEnd < $s) {
                continue;
            }
            $stack[] = ['end' => $bodyEnd, 'tainted' => $tainted];
            $tainted = [];
        }
        // ブロックを出たら、中で汚染した変数は出た先の深さで汚染したものとして扱う
        $depth = $depths[$s];
        foreach ($tainted as $name => $d) {
            if ($d > $depth) {
                $tainted[$name] = $depth;
            }
        }
        // 代入: $var = 式 / $var[...] = 式 / $var .= 式
        $assignTo = null;
        $exprStart = $s;
        $elementAssign = false;
        if (isTok($toks[$s], T_VARIABLE)) {
            $j = $s + 1;
            while ($j <= $e && $toks[$j][0] === '[') {
                $j = matchParen($toks, $j) + 1;
                $elementAssign = true;
            }
            if ($j <= $e && in_array($toks[$j][0], ['=', T_CONCAT_EQUAL, T_COALESCE_EQUAL], true)) {
                $assignTo = $toks[$s][1];
                $exprStart = $j + 1;
                $elementAssign = $elementAssign || $toks[$j][0] !== '=';
            }
        }

        // foreach (式 as $k => $v)
        if (isTok($toks[$s], T_FOREACH)) {
            $as = null;
            for ($j = $s; $j <= $e; $j++) {
                if (isTok($toks[$j], T_AS)) {
                    $as = $j;
                    break;
                }
            }
            if ($as !== null && rawSources($toks, $s + 2, $as - 1, $tainted)) {
                for ($j = $as + 1; $j <= $e; $j++) {
                    if (isTok($toks[$j], T_VARIABLE)) {
                        $tainted[$toks[$j][1]] = $depth + 1;
                    }
                }
            }
        }

        foreach (sinks($toks, $exprStart, $e, $tainted) as $v) {
            $out[] = violation($file, $v[0], 'sql-embed', $v[1]);
        }

        if ($assignTo !== null) {
            $raw = rawSources($toks, $exprStart, $e, $tainted);
            if ($raw) {
                $tainted[$assignTo] = min($depth, $tainted[$assignTo] ?? $depth);
            } elseif (!$elementAssign && isset($tainted[$assignTo]) && $depth <= $tainted[$assignTo]) {
                unset($tainted[$assignTo]);
            }
        }
    }
    return $out;
}

// 各トークンの前の { } の深さ（文字列の中の {$x} は数えない）
function braceDepths($toks)
{
    $depths = [];
    $depth = 0;
    $inString = false;
    $strBrace = 0;
    foreach ($toks as $i => $t) {
        $depths[$i] = $depth;
        if ($t[0] === '"' || $t[0] === T_START_HEREDOC || $t[0] === T_END_HEREDOC) {
            $inString = $t[0] === T_START_HEREDOC ? true : ($t[0] === T_END_HEREDOC ? false : !$inString);
            continue;
        }
        if ($inString) {
            if ($t[0] === T_CURLY_OPEN || $t[0] === T_DOLLAR_OPEN_CURLY_BRACES) {
                $strBrace++;
            } elseif ($t[0] === '}' && $strBrace > 0) {
                $strBrace--;
            }
            continue;
        }
        if ($t[0] === '{') {
            $depth++;
        } elseif ($t[0] === '}') {
            $depth = max(0, $depth - 1);
        }
    }
    return $depths;
}

// function の本体（{ } の位置）の一覧。開始位置の順
function functionBodies($toks)
{
    $list = [];
    $n = count($toks);
    for ($i = 0; $i < $n; $i++) {
        if ($toks[$i][0] !== T_FUNCTION) {
            continue;
        }
        for ($j = $i + 1; $j < $n && $toks[$j][0] !== '{' && $toks[$j][0] !== ';'; $j++) {
        }
        if ($j < $n && $toks[$j][0] === '{') {
            $list[] = [$j, matchParen($toks, $j)];
        }
    }
    return $list;
}

/**
 * $from..$to の中で、値がそのまま文字列として流れるリクエストの値の位置（トークン番号）の一覧
 */
function rawSources($toks, $from, $to, $tainted)
{
    $raw = [];
    for ($i = $from; $i <= $to; $i++) {
        $end = sourceEnd($toks, $i, $to, $tainted);
        if ($end === null) {
            continue;
        }
        if (!isNeutralized($toks, $i, $end, $from, $to)) {
            $raw[] = $i;
        }
        $i = $end;
    }
    return $raw;
}

// $i がリクエストの値の始まりなら、その終わりの位置を返す
function sourceEnd($toks, $i, $to, $tainted)
{
    $t = $toks[$i];
    if ($t[0] === T_STRING && in_array(strtolower($t[1]), REQUEST_FUNCS, true)
        && isTok($toks[$i + 1] ?? null, '(')
        && !in_array($toks[$i - 1][0] ?? null, [T_OBJECT_OPERATOR, T_DOUBLE_COLON, T_FUNCTION], true)) {
        return min(matchParen($toks, $i + 1), $to);
    }
    if ($t[0] === T_VARIABLE && (in_array($t[1], REQUEST_VARS, true) || isset($tainted[$t[1]]))) {
        $j = $i;
        while ($j + 1 <= $to && $toks[$j + 1][0] === '[') {
            $j = matchParen($toks, $j + 1);
        }
        return $j;
    }
    return null;
}

// 判定・整数化・エスケープなどを通っていて、値がそのまま流れないか
function isNeutralized($toks, $i, $end, $from, $to)
{
    $prev = $toks[$i - 1] ?? null;
    $next = $toks[$end + 1] ?? null;
    if ($prev && in_array($prev[0], [T_INT_CAST, T_DOUBLE_CAST, T_BOOL_CAST, '!', T_IS_EQUAL, T_IS_IDENTICAL, T_IS_NOT_EQUAL,
            T_IS_NOT_IDENTICAL, '<', '>', T_IS_SMALLER_OR_EQUAL, T_IS_GREATER_OR_EQUAL, '+', '-', '*', '/', '%', T_ISSET, T_EMPTY], true)) {
        return true;
    }
    if ($next && in_array($next[0], [T_IS_EQUAL, T_IS_IDENTICAL, T_IS_NOT_EQUAL, T_IS_NOT_IDENTICAL, '<', '>',
            T_IS_SMALLER_OR_EQUAL, T_IS_GREATER_OR_EQUAL, '+', '-', '*', '/', '%', T_INSTANCEOF], true)) {
        return true;
    }
    // 三項演算子の条件（?: は値が流れる）
    if ($next && $next[0] === '?' && !isElvisAt($toks, $end + 1)) {
        return true;
    }
    // 配列の添字として使う（$a[getv('x')]）
    if ($prev && $prev[0] === '[' && $next && $next[0] === ']') {
        return true;
    }
    // 囲んでいる括弧をたどる
    $depth = 0;
    for ($j = $i - 1; $j >= $from; $j--) {
        $s = $toks[$j][0];
        if ($s === ')' || $s === ']') {
            $depth++;
            continue;
        }
        if ($s === '(' || $s === '[') {
            if ($depth > 0) {
                $depth--;
                continue;
            }
            $before = $toks[$j - 1] ?? null;
            if ($s === '(' && $before) {
                if ($before[0] === T_STRING && in_array(strtolower($before[1]), array_map('strtolower', SAFE_FUNCS), true)) {
                    return true;
                }
                if (in_array($before[0], [T_ISSET, T_EMPTY, T_INT_CAST, T_DOUBLE_CAST, T_BOOL_CAST], true)) {
                    return true;
                }
                // DB の呼び出しの引数（戻り値は結果セットなどで、値は流れない。引数そのものは sinks() で見る）
                if ($before[0] === T_STRING && isTok($toks[$j - 2] ?? null, T_OBJECT_OPERATOR)
                    && (in_array($before[1], array_merge(DB_METHODS, ['run']), true) && isDbObject($toks, $j - 3) || isDbTableChain($toks, $j - 3))) {
                    return true;
                }
            }
            // 括弧の外の (int)(...) や、比較の中も同じ扱い
            $close = matchParen($toks, $j);
            if ($s === '(' && $before && in_array($before[0], [T_INT_CAST, T_DOUBLE_CAST, T_BOOL_CAST, '!'], true)) {
                return true;
            }
            $after = $toks[$close + 1] ?? null;
            if ($s === '(' && $after && in_array($after[0], [T_IS_EQUAL, T_IS_IDENTICAL, T_IS_NOT_EQUAL, T_IS_NOT_IDENTICAL], true)
                && !($before && in_array($before[0], [T_STRING, T_VARIABLE], true))) {
                return true;
            }
            // 比較や判定の部分式（例: (postv('a') == '1') ?）は、関数の引数でない括弧で比較が中にあれば値が流れない
            if ($s === '(' && !($before && in_array($before[0], [T_STRING, T_VARIABLE, T_ARRAY, T_LIST, T_IF, T_ELSEIF, T_WHILE, T_SWITCH, T_FOREACH, T_FOR], true))
                && hasTopComparison($toks, $j + 1, $close - 1)) {
                return true;
            }
            if ($s === '(' && $before && in_array($before[0], [T_IF, T_ELSEIF, T_WHILE, T_SWITCH], true)) {
                return true;
            }
        }
    }
    return false;
}

function hasTopComparison($toks, $from, $to)
{
    $depth = 0;
    for ($j = $from; $j <= $to; $j++) {
        $s = $toks[$j][0];
        if ($s === '(' || $s === '[') {
            $depth++;
        } elseif ($s === ')' || $s === ']') {
            $depth--;
        } elseif ($depth === 0 && in_array($s, [T_IS_EQUAL, T_IS_IDENTICAL, T_IS_NOT_EQUAL, T_IS_NOT_IDENTICAL, '<', '>',
                T_IS_SMALLER_OR_EQUAL, T_IS_GREATER_OR_EQUAL, T_BOOLEAN_AND, T_BOOLEAN_OR, T_LOGICAL_AND, T_LOGICAL_OR], true)) {
            return true;
        }
    }
    return false;
}

/**
 * 文の中で、リクエストの値が SQL に入る箇所 [[行, メッセージ], ...]
 */
function sinks($toks, $from, $to, $tainted)
{
    $out = [];
    for ($i = $from; $i <= $to; $i++) {
        $t = $toks[$i];
        // DB の呼び出し・where() の引数
        $callee = null;
        $argEnd = null;
        if ($t[0] === T_STRING && isTok($toks[$i + 1] ?? null, '(')) {
            $name = $t[1];
            if ($name === 'run' && isTok($toks[$i - 1] ?? null, T_OBJECT_OPERATOR) && isDbObject($toks, $i - 2)) {
                // 2 つ目の引数の値は SQL と分けて渡すので、SQL（1 つ目）だけを見る
                $callee = 'db()->run() の SQL';
                $argEnd = firstArgEnd($toks, $i + 1);
            } elseif (isTok($toks[$i - 1] ?? null, T_OBJECT_OPERATOR) && in_array($name, DB_METHODS, true) && isDbObject($toks, $i - 2)) {
                $callee = "db()->{$name}()";
            } elseif (!in_array($toks[$i - 1][0] ?? null, [T_OBJECT_OPERATOR, T_DOUBLE_COLON, T_FUNCTION], true)
                && in_array(strtolower($name), SQL_FUNCS, true)) {
                $callee = "{$name}()";
            }
        }
        if ($callee !== null) {
            $close = matchParen($toks, $i + 1);
            foreach (rawSources($toks, $i + 2, $argEnd ?? $close - 1, $tainted) as $p) {
                $out[] = [$toks[$p][2], sprintf('%s へ、エスケープ・整数化していないリクエストの値 %s を渡している', $callee, sourceLabel($toks, $p))];
            }
            continue;
        }
        // sprintf の書式が SQL
        if ($t[0] === T_STRING && in_array(strtolower($t[1]), ['sprintf', 'vsprintf'], true) && isTok($toks[$i + 1] ?? null, '(')
            && isTok($toks[$i + 2] ?? null, T_CONSTANT_ENCAPSED_STRING) && looksSql(trim($toks[$i + 2][1], '\'"'), true)) {
            $close = matchParen($toks, $i + 1);
            foreach (rawSources($toks, $i + 3, $close - 1, $tainted) as $p) {
                $out[] = [$toks[$p][2], sprintf('SQL の文字列へ、エスケープ・整数化していないリクエストの値 %s を埋め込んでいる', sourceLabel($toks, $p))];
            }
        }
    }
    // 文字列の連結・展開で、直前の文字列が SQL
    foreach (rawSources($toks, $from, $to, $tainted) as $p) {
        $before = literalBefore($toks, $p, $from);
        if ($before !== null && looksSql($before, false)) {
            $out[] = [$toks[$p][2], sprintf('SQL の文字列へ、エスケープ・整数化していないリクエストの値 %s を埋め込んでいる', sourceLabel($toks, $p))];
        }
    }
    return $out;
}

// 呼び出しの 1 つ目の引数の最後のトークン（$open は開きかっこ）
function firstArgEnd($toks, $open)
{
    $close = matchParen($toks, $open);
    for ($i = $open + 1; $i < $close; $i++) {
        if ($toks[$i][0] === '(' || $toks[$i][0] === '[') {
            $i = matchParen($toks, $i);
        } elseif ($toks[$i][0] === ',') {
            return $i - 1;
        }
    }
    return $close - 1;
}

// db() / ->db / $modx->db / $this->db のどれかか（$i は -> の左のトークン）
function isDbObject($toks, $i)
{
    $t = $toks[$i] ?? null;
    if ($t === null) {
        return false;
    }
    if ($t[0] === ')' && isTok($toks[$i - 1] ?? null, '(') && isTok($toks[$i - 2] ?? null, T_STRING, 'db')) {
        return true;
    }
    if ($t[0] === T_STRING && $t[1] === 'db' && isTok($toks[$i - 1] ?? null, T_OBJECT_OPERATOR)) {
        return true;
    }
    return false;
}

// db()->table(...) か、それに続くメソッドの呼び出しの終わりか（$i は次の -> の左のトークン）
function isDbTableChain($toks, $i)
{
    while (isTok($toks[$i] ?? null, ')')) {
        $depth = 0;
        do {
            $depth += [')' => 1, '(' => -1][$toks[$i][0]] ?? 0;
            $i--;
        } while ($depth > 0 && $i > 1);
        if (!isTok($toks[$i] ?? null, T_STRING) || !isTok($toks[$i - 1] ?? null, T_OBJECT_OPERATOR)) {
            return false;
        }
        if ($toks[$i][1] === 'table' && isDbObject($toks, $i - 2)) {
            return true;
        }
        $i -= 2;
    }
    return false;
}

function sourceLabel($toks, $p)
{
    $t = $toks[$p];
    if ($t[0] === T_STRING) {
        $arg = $toks[$p + 2][1] ?? '';
        return "{$t[1]}({$arg})";
    }
    return $t[1];
}

// 連結（.）か文字列の展開で、値の直前にある文字列の部分
function literalBefore($toks, $p, $from)
{
    $prev = $toks[$p - 1] ?? null;
    if ($prev === null) {
        return null;
    }
    // "...{$x}" / "...$x"
    if ($prev[0] === T_CURLY_OPEN || $prev[0] === T_DOLLAR_OPEN_CURLY_BRACES) {
        $prev = $toks[$p - 2] ?? null;
        return $prev && $prev[0] === T_ENCAPSED_AND_WHITESPACE ? $prev[1] : ($prev && $prev[0] === '"' ? '' : null);
    }
    if ($prev[0] === T_ENCAPSED_AND_WHITESPACE) {
        return $prev[1];
    }
    // '...' . $x
    if ($prev[0] === '.' && $p - 2 >= $from) {
        $lit = $toks[$p - 2];
        if ($lit[0] === T_CONSTANT_ENCAPSED_STRING) {
            return substr($lit[1], 1, -1);
        }
        if ($lit[0] === '"' && ($toks[$p - 3][0] ?? null) === T_ENCAPSED_AND_WHITESPACE) {
            return $toks[$p - 3][1];
        }
    }
    return null;
}

/**
 * 値を埋め込む直前の文字列が SQL らしいか。
 * 「列 = '」「列 IN (」「列 LIKE '」のような形か、大文字の SQL のキーワードを含むもの。
 * URL のクエリ（?a= / &id=）は対象外にする
 */
function looksSql($text, $isFormat)
{
    if ($isFormat) {
        return (bool)preg_match('/(^|[\s(,`.])`?[A-Za-z_][\w`.]*`?\s*(=|<>|!=|<=|>=|<|>|\sLIKE|\sIN\s*\()\s*[\'"(]?\s*%s/i', $text)
            || (bool)preg_match('/\b(SELECT|UPDATE|INSERT INTO|DELETE FROM|WHERE)\b[^%]*%s/', $text);
    }
    return (bool)preg_match('/(^|[\s(,`.])`?[A-Za-z_][\w`.]*`?\s*(=|<>|!=|<=|>=|<|>|\sLIKE|\sIN\s*\()\s*[\'"(]\s*$/i', $text)
        || (bool)preg_match('/(^|[\s(,`])`?[A-Za-z_][\w`.]*`?\s*(=|<>|!=|<=|>=|\sIN\s*\()\s*$/i', $text) && !preg_match('/[?&]\w*=\s*$|https?:|index\.php|Location:/i', $text)
        || (bool)preg_match('/\b(SELECT|UPDATE|INSERT INTO|DELETE FROM|WHERE|ORDER BY|LIMIT)\b/', $text);
}

// ---------------------------------------------------------------------------
// raw-input
// ---------------------------------------------------------------------------

// 生の値のヘルパー（型を確かめない）
const RAW_FUNCS = ['getv', 'postv', 'anyv', 'cookiev'];

// 文字列や配列でない値が来ると、PHP 8 以降で警告・TypeError になる関数のうち、全引数を見るもの
const RAW_SINK_FUNCS = [
    'trim', 'ltrim', 'rtrim', 'chop', 'substr', 'mb_substr', 'explode', 'implode', 'join', 'sprintf', 'vsprintf', 'printf',
    'is_file', 'file_exists', 'is_dir', 'is_readable', 'is_writable', 'is_link', 'realpath', 'basename', 'dirname', 'pathinfo',
    'count', 'sizeof', 'hsc', 'htmlspecialchars', 'htmlspecialchars_decode', 'html_entity_decode', 'htmlentities', 'urlencode', 'rawurlencode',
    'urldecode', 'rawurldecode', 'nl2br', 'ucfirst', 'lcfirst', 'ucwords', 'addslashes', 'stripslashes', 'json_decode', 'parse_str',
    'preg_match', 'preg_match_all', 'preg_replace', 'preg_replace_callback', 'preg_split', 'preg_quote', 'preg_grep',
];
// 第 1 引数だけを見る関数（第 2 引数以降は配列などが正しい）
const RAW_SINK_FIRST_ARG = ['in_array'];

function isRawSinkFunc($name)
{
    $name = strtolower($name);
    return in_array($name, RAW_SINK_FUNCS, true) || (bool)preg_match('/^(str|mb_str)(?!eam_)/', $name);
}

// $i の '?' が、?: （短縮の三項演算子）の一部か
function isElvisAt($toks, $i)
{
    return ($toks[$i][0] ?? null) === '?' && isTok($toks[$i + 1] ?? null, ':');
}

/**
 * $i が関数呼び出しの名前なら [名前, 名前の始まりの位置, メソッドか]。そうでなければ null。
 * 先頭の \ は落とす。Foo\trim や namespace\trim のような修飾つきの名前、new・function・:: の直後は対象外
 */
function callAt($toks, $i)
{
    $t = $toks[$i] ?? null;
    if ($t === null || !isTok($toks[$i + 1] ?? null, '(')) {
        return null;
    }
    $first = $i;
    if ($t[0] === T_STRING) {
        $name = $t[1];
        if (isTok($toks[$i - 1] ?? null, T_NS_SEPARATOR)) {
            $first = $i - 1;
            $before = $toks[$i - 2] ?? null;
            if ($before && in_array($before[0], [T_STRING, T_NAMESPACE], true)) {
                return null;
            }
        }
    } elseif (defined('T_NAME_FULLY_QUALIFIED') && $t[0] === constant('T_NAME_FULLY_QUALIFIED')) {
        $name = substr($t[1], 1);
        if (strpos($name, '\\') !== false) {
            return null;
        }
    } else {
        return null;
    }
    $prev = $toks[$first - 1][0] ?? null;
    if (in_array($prev, [T_DOUBLE_COLON, T_FUNCTION, T_NEW], true)) {
        return null;
    }
    $isMethod = $prev === T_OBJECT_OPERATOR || (defined('T_NULLSAFE_OBJECT_OPERATOR') && $prev === constant('T_NULLSAFE_OBJECT_OPERATOR'));
    return [$name, $first, $isMethod];
}

function lintRawInput($file)
{
    $toks = tokens($file);
    $out = [];
    $n = count($toks);
    for ($i = 0; $i < $n; $i++) {
        $call = callAt($toks, $i);
        if ($call === null) {
            continue;
        }
        [$name, , $isMethod] = $call;
        // メソッドは、出力の関数（evo()->hsc() など）だけ対象にする
        if ($isMethod && !in_array(strtolower($name), ['hsc', 'htmlspecialchars'], true)) {
            continue;
        }
        $first = in_array(strtolower($name), RAW_SINK_FIRST_ARG, true);
        if (!$first && !isRawSinkFunc($name)) {
            continue;
        }
        $close = matchParen($toks, $i + 1);
        $argStart = $i + 2;
        $depth = 0;
        for ($j = $i + 2; $j <= $close; $j++) {
            $id = $toks[$j][0];
            if ($id === '(' || $id === '[' || $id === '{' || $id === T_CURLY_OPEN || $id === T_DOLLAR_OPEN_CURLY_BRACES) {
                $depth++;
            } elseif ($id === ')' || $id === ']' || $id === '}') {
                $depth--;
            }
            if (!($j === $close || ($depth === 0 && $id === ','))) {
                continue;
            }
            // 引数 $argStart..$j-1 が、生の値のヘルパーの呼び出しで始まるか。
            // あとに ?: / ?? が続く形も、値がそのまま流れる（? : の三項演算子は条件なので対象外）。(string) の直後なら、配列で警告になる
            $s = $argStart;
            $cast = isTok($toks[$s] ?? null, T_STRING_CAST);
            if ($cast) {
                $s++;
            }
            // PHP 7 は \getv を T_NS_SEPARATOR と T_STRING に分けるので、名前の位置は 1 つ後ろ
            $nameAt = isTok($toks[$s] ?? null, T_NS_SEPARATOR) ? $s + 1 : $s;
            $src = callAt($toks, $nameAt);
            if ($src !== null && !$src[2] && $src[1] === $s && in_array(strtolower($src[0]), RAW_FUNCS, true)) {
                $end = matchParen($toks, $nameAt + 1);
                $next = $toks[$end + 1] ?? null;
                if ($cast || ($next && ($end + 1 === $j || isElvisAt($toks, $end + 1) || $next[0] === T_COALESCE))) {
                    $arg = $toks[$nameAt + 2][1] ?? '';
                    $out[] = violation($file, $toks[$s][2], 'raw-input',
                        sprintf('%s() へ、型を確かめていない %s(%s) をそのまま渡している（型つきのヘルパーで取り出すか、is_string() / is_array() で確かめる）', $name, $src[0], $arg));
                }
            }
            if ($first) {
                break;
            }
            $argStart = $j + 1;
        }
    }
    return $out;
}

// ---------------------------------------------------------------------------
// js-escape
// ---------------------------------------------------------------------------

function lintJsEscape($file)
{
    $toks = tokens($file);
    $out = [];
    $inScript = false;
    $echoBlock = false;
    $jsUnsafe = []; // addslashes() / escape() の結果を入れた変数
    $jsUnsafeAny = []; // ファイルのどこかで addslashes() / escape() の結果を入れた変数（HTML の部分で使う）
    // PHP の文字列で <script> を組み立てる文
    foreach (statements($toks) as [$s, $e]) {
        $hasScript = false;
        for ($i = $s; $i <= $e; $i++) {
            if (in_array($toks[$i][0], [T_CONSTANT_ENCAPSED_STRING, T_ENCAPSED_AND_WHITESPACE], true) && stripos($toks[$i][1], '<script') !== false) {
                $hasScript = true;
                break;
            }
        }
        $assignTo = (isTok($toks[$s], T_VARIABLE) && in_array($toks[$s + 1][0] ?? null, ['=', T_CONCAT_EQUAL], true)) ? $toks[$s][1] : null;
        $unsafeHere = false;
        for ($i = $s; $i <= $e; $i++) {
            if (isJsUnsafeCall($toks, $i)) {
                $unsafeHere = true;
                if ($hasScript) {
                    $out[] = violation($file, $toks[$i][2], 'js-escape', '<script> へ ' . $toks[$i][1] . '() で値を埋め込んでいる（js_literal() を使う）');
                }
            }
            if ($hasScript && $toks[$i][0] === T_VARIABLE && isset($jsUnsafe[$toks[$i][1]]) && $i !== $s) {
                $out[] = violation($file, $toks[$i][2], 'js-escape', '<script> へ、addslashes() / escape() した ' . $toks[$i][1] . ' を埋め込んでいる（js_literal() を使う）');
            }
        }
        if ($assignTo !== null) {
            if ($unsafeHere) {
                $jsUnsafe[$assignTo] = true;
                $jsUnsafeAny[$assignTo] = true;
            } elseif ($toks[$s + 1][0] === '=') {
                unset($jsUnsafe[$assignTo]);
            }
        }
    }
    // HTML の部分の <script> の中
    $n = count($toks);
    for ($i = 0; $i < $n; $i++) {
        $t = $toks[$i];
        if ($t[0] === T_INLINE_HTML) {
            $inScript = scriptStateAfter($t[1], $inScript);
            continue;
        }
        if ($t[0] === T_OPEN_TAG_WITH_ECHO || $t[0] === T_OPEN_TAG) {
            $echoBlock = $inScript;
            continue;
        }
        if ($t[0] === T_CLOSE_TAG) {
            $echoBlock = false;
            continue;
        }
        if ($echoBlock && isJsUnsafeCall($toks, $i)) {
            $out[] = violation($file, $t[2], 'js-escape', '<script> の中へ ' . $t[1] . '() で値を埋め込んでいる（js_literal() を使う）');
        }
        if ($echoBlock && $t[0] === T_VARIABLE && isset($jsUnsafeAny[$t[1]])) {
            $out[] = violation($file, $t[2], 'js-escape', '<script> の中へ、addslashes() / escape() した ' . $t[1] . ' を埋め込んでいる（js_literal() を使う）');
        }
    }
    return $out;
}

function isJsUnsafeCall($toks, $i)
{
    $t = $toks[$i];
    if ($t[0] !== T_STRING || !isTok($toks[$i + 1] ?? null, '(')) {
        return false;
    }
    if (strcasecmp($t[1], 'addslashes') === 0 && !in_array($toks[$i - 1][0] ?? null, [T_OBJECT_OPERATOR, T_DOUBLE_COLON, T_FUNCTION], true)) {
        return true;
    }
    return $t[1] === 'escape' && isTok($toks[$i - 1] ?? null, T_OBJECT_OPERATOR) && isDbObject($toks, $i - 2);
}

// HTML の断片を読んだあと、<script> の中にいるか
function scriptStateAfter($html, $inScript)
{
    $open = strripos($html, '<script');
    $close = strripos($html, '</script');
    if ($open === false && $close === false) {
        return $inScript;
    }
    if ($close === false) {
        return true;
    }
    if ($open === false) {
        return false;
    }
    return $open > $close;
}

// ---------------------------------------------------------------------------
// csrf-action
// ---------------------------------------------------------------------------

function lintCsrfGet($root)
{
    $out = [];
    $dirs = [$root . '/manager', $root . '/assets'];
    $definitions = [
        'manager/includes/csrf_token.php' => true, // csrfUrl() の定義
        'manager/media/script/csrf.js' => true,    // EvoCsrf.url() の定義
    ];
    foreach ($dirs as $dir) {
        $it = new RecursiveIteratorIterator(new RecursiveDirectoryIterator($dir, FilesystemIterator::SKIP_DOTS));
        foreach ($it as $f) {
            if (!$f->isFile() || !preg_match('@\.(php|js|tpl|html|inc)$@', $f->getFilename())) {
                continue;
            }
            $rel = relPath($f->getPathname());
            if (isset($definitions[$rel]) || strpos($rel, 'manager/includes/controls/') === 0
                || preg_match('@/(vendor|node_modules|tinymce)/@', $rel)) {
                continue;
            }
            foreach (file($f->getPathname()) as $n => $line) {
                if (preg_match('@\bcsrfUrl\s*\(|\bEvoCsrf\.url\s*\(@', $line)) {
                    $out[] = violation($f->getPathname(), $n + 1, 'csrf-get',
                        '非推奨の csrfUrl() / EvoCsrf.url() を使っている（data-evo-post 属性か EvoCsrf.post() を使う）');
                }
            }
        }
    }
    return $out;
}

function lintSuperglobal($file)
{
    $out = [];
    foreach (tokens($file) as $t) {
        if ($t[0] === T_VARIABLE && in_array($t[1], REQUEST_VARS, true)) {
            $out[] = violation($file, $t[2], 'superglobal', sprintf(
                '%s を直接使っている（getv() / postv() / anyv() / cookiev() か型つきのヘルパーを使う）',
                $t[1]
            ));
        }
    }
    return $out;
}

function lintCsrfActions($root, $excluded)
{
    $file = $root . '/manager/includes/manager_actions.class.inc.php';
    $actions = processorActionList($file);
    if (!$actions) {
        fwrite(STDERR, "{$file} から、processor を読む番号を読み取れません\n");
        exit(2);
    }
    $protected = csrfProtectedActionList($root . '/manager/includes/csrf_token.php');
    $out = [];
    foreach ($actions as $action => $line) {
        if (!isset($protected[$action]) && !isset($excluded[$action])) {
            $out[] = violation($file, $line, 'csrf-action', sprintf(
                'a=%d は processor を読み込むが、csrfProtectedActions() の一覧にも、security-lint.php の除外リストにもない',
                $action
            ));
        }
    }
    return $out;
}

// 画面・処理の番号の表で、file が processors/ の下の番号 => 行（読み込みはせず、字句から読む）
function processorActionList($file)
{
    $actions = [];
    $number = null;
    foreach (tokens($file) as $t) {
        if ($t[0] === T_LNUMBER) {
            $number = $t;
        } elseif ($number && $t[0] === T_CONSTANT_ENCAPSED_STRING && strpos(trim($t[1], '\'"'), 'processors/') === 0) {
            $actions[(int)$number[1]] = $number[2];
        }
    }
    return $actions;
}

// csrfProtectedActions() が返す配列のキー（読み込みはせず、字句から読む）
function csrfProtectedActionList($file)
{
    $toks = tokens($file);
    $n = count($toks);
    $keys = [];
    for ($i = 0; $i < $n; $i++) {
        if (!isTok($toks[$i], T_FUNCTION) || !isTok($toks[$i + 1] ?? null, T_STRING, 'csrfProtectedActions')) {
            continue;
        }
        for ($j = $i; $j < $n && !isTok($toks[$j], T_RETURN); $j++) {
        }
        $open = $j + 1;
        $close = matchParen($toks, $open);
        $depth = 0;
        for ($k = $open + 1; $k < $close; $k++) {
            $s = $toks[$k][0];
            if ($s === '[' || $s === '(') {
                $depth++;
            } elseif ($s === ']' || $s === ')') {
                $depth--;
            } elseif ($depth === 0 && $s === T_LNUMBER && isTok($toks[$k + 1] ?? null, T_DOUBLE_ARROW)) {
                $keys[(int)$toks[$k][1]] = true;
            }
        }
        break;
    }
    if (!$keys) {
        fwrite(STDERR, "csrfProtectedActions() の一覧を読み取れなかった\n");
        exit(2);
    }
    return $keys;
}

main($root, $csrfExcludedActions, $superglobalExcluded);
