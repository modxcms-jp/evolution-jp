<?php
/**
 * @return DocumentParser
 */
function evo()
{
    global $modx;
    if (!$modx) {
        return null;
    }
    return $modx;
}

/**
 * @return DBAPI
 */
function db()
{
    return evo()->db;
}

/**
 * 公開側でも、管理画面にログインした利用者の判定（文書グループ・QuickManager）に使うため、
 * 未読み込みなら ManagerAPI を読み込んでから返す。
 *
 * @return ManagerAPI|null evo() が無いとき null
 */
function manager()
{
    $modx = evo();
    if (!$modx) {
        return null;
    }
    if (!isset($modx->manager)) {
        $modx->loadExtension('ManagerAPI');
    }
    return $modx->manager;
}

function hasPermission($key = null)
{
    return evo()->hasPermission($key);
}

function config($key = null, $default = null)
{
    return evo()->config($key, $default);
}

function docid()
{
    if(event()->name === 'OnDocFormSave') {
        return globalv('id');
    }
    return evo()->documentIdentifier;
}

function base_path()
{
    if (defined('MODX_BASE_PATH')) {
        return constant('MODX_BASE_PATH');
    }
    exit('base_path not defined.');
}

function lang($key, $default = null)
{
    global $_lang;
    if (!$_lang) {
        $_lang = evo()->getLexicon();
    }
    return array_get($_lang, $key, $default ? $default : $key);
}

function style($key)
{
    global $_style;
    return array_get($_style, $key);
}

if (!function_exists('str_contains')) {
    function str_contains($haystack, $needle)
    {
        return strpos($haystack, $needle) !== false;
    }
}

if (!function_exists('str_starts_with')) {
    function str_starts_with($haystack, $needle)
    {
        return strncmp($haystack, $needle, strlen($needle)) === 0;
    }
}

if (!function_exists('str_ends_with')) {
    function str_ends_with($haystack, $needle)
    {
        return substr_compare($haystack, $needle, -strlen($needle)) === 0;
    }
}

/**
 * <script> の中へ値を埋め込むための、JS の値（配列・オブジェクト・数値・真偽値・null・文字列）を返す。
 * < > ' " & を \uXXXX にするので、</script> や引用符で構文を壊さない。
 * 不正な UTF-8 は置き換え、それでも失敗したら null を返す。
 * 文字列だけを渡すなら js_literal() を使う。
 *
 * @param mixed $value
 * @return string
 */
function js_value($value): string
{
    $json = json_encode(
        $value,
        JSON_HEX_TAG | JSON_HEX_APOS | JSON_HEX_QUOT | JSON_HEX_AMP
        | JSON_UNESCAPED_UNICODE | JSON_INVALID_UTF8_SUBSTITUTE
    );
    return $json === false ? 'null' : $json;
}

/**
 * <script> の中へ値を埋め込むための、JS の文字列リテラル（引用符付き）を返す。
 * < > ' " & を \uXXXX にするので、</script> や引用符で構文を壊さない。
 * 不正な UTF-8 は置き換え、それでも失敗したら空文字列のリテラルを返す。
 * 値を JS へ埋め込むときは、addslashes() や db()->escape() ではなく必ずこれ（配列などは js_value()）を使う。
 *
 * @param mixed $value
 * @return string
 */
function js_literal($value): string
{
    $json = js_value((string)$value);
    return $json === 'null' ? '""' : $json;
}

/**
 * URL のクエリにある CSRF トークンの値を伏せる（ログに URL を残すとき用）。
 * PHP は csrf%5Ftoken や csrf.token のような名前も csrf_token として受け取るため、
 * 名前は parse_str() に通して PHP と同じ解釈で判定する。
 *
 * @param mixed $uri
 * @return string
 */
function mask_csrf_token_in_uri($uri): string
{
    $uri = (string)$uri;
    $qpos = strpos($uri, '?');
    if ($qpos === false) {
        return $uri;
    }
    $query = substr($uri, $qpos + 1);
    $fragment = '';
    $hpos = strpos($query, '#');
    if ($hpos !== false) {
        $fragment = substr($query, $hpos);
        $query = substr($query, 0, $hpos);
    }
    $pairs = explode('&', $query);
    foreach ($pairs as $i => $pair) {
        $eq = strpos($pair, '=');
        if ($eq === false) {
            continue;
        }
        parse_str(substr($pair, 0, $eq) . '=1', $parsed);
        if (array_key_exists('csrf_token', $parsed)) {
            $pairs[$i] = substr($pair, 0, $eq) . '=***';
        }
    }
    return substr($uri, 0, $qpos + 1) . implode('&', $pairs) . $fragment;
}

// 管理画面・ログイン画面の <title> の書式の正本。「画面名 | サイト名」。空の要素は区切りごと省く。
// エスケープしていない文字列を返す（出力の直前で hsc() する）
function manager_title($screen = '')
{
    return implode(' | ', array_filter([
        trim((string) $screen),
        trim((string) evo()->config('site_name')),
    ], 'strlen'));
}

function hsc($string = '', $flags = ENT_QUOTES | ENT_SUBSTITUTE | ENT_HTML401, $encode = null, $double_encode = true)
{
    if ($string === null) {
        return '';
    }

    if (is_object($string)) {
        return $string;
    }

    if (is_array($string)) {
        foreach ($string as $i => $v) {
            $string[$i] = hsc($v, $flags, $encode, $double_encode);
        }

        return $string;
    }

    if ($encode === null) {
        $encode = 'utf-8';
    }

    if (!is_string($string)) {
        if (is_bool($string)) {
            $string = $string ? '1' : '';
        } else {
            $string = (string) $string;
        }
    }

    return htmlspecialchars($string, $flags, $encode, $double_encode);
}

// HTML の値として出す文字列を hsc() し、さらに [ ] { } を文字参照にする。
// 出力したあとにテンプレートのタグ解析（parseText() など）が走る場面で、値の中の [+xxx+] [[xxx]] などがタグとして評価されないようにする。
// ブラウザは文字参照を元の文字に戻すので、画面の表示と送信される値は変わらない
function hsc_for_tpl($string = '')
{
    $escaped = hsc($string);
    if (!is_string($escaped)) {
        return $escaped;
    }
    return strtr($escaped, ['[' => '&#91;', ']' => '&#93;', '{' => '&#123;', '}' => '&#125;']);
}

/**
 * 要素（テンプレート変数など）の説明を HTML として出すための変換。
 * 要素の一覧など、説明を並べて出すとき用。hsc() のあと、属性なしで対になった b・strong タグだけを元に戻す。
 * 対の取れない開きタグ・閉じタグや、ほかのタグは文字として出る。
 * テンプレート変数の入力欄に添える説明は tv_input_description_html() を使う。
 *
 * @param string|null $text 説明（DB の NULL は空文字として扱う）
 * @return string
 */
function element_description_html(?string $text): string
{
    $html = hsc((string) $text);
    for ($i = 0; $i < 10; $i++) {
        $replaced = preg_replace(
            '@&lt;(b|strong)&gt;(.*?)&lt;/\1&gt;@is',
            '<$1>$2</$1>',
            $html
        );
        if ($replaced === $html) {
            break;
        }
        $html = $replaced;
    }
    return $html;
}

/**
 * 要素の版（version の列）を、一覧の説明の前に置く HTML にする。版が無ければ空文字。
 * 要素の一覧（種類ごとの一覧・エレメント一覧・モジュールの管理）で element_description_html() の前に付ける。
 *
 * @param string|null $version 版（DB の NULL は空文字として扱う）
 * @return string
 */
function element_version_html(?string $version): string
{
    $version = trim((string) $version);
    return $version === '' ? '' : '<strong>' . hsc($version) . '</strong> ';
}

/**
 * テンプレート変数の入力欄に添える説明を出す（リソースの編集画面・QuickManager・DocManager）。
 * 説明は入力の手引きとして、テンプレート変数の編集者が書いた HTML をそのまま出す。
 * テンプレート変数を編集できる人は @EVAL で PHP をもともと実行できるので、エスケープしない。
 * 説明を並べて出す画面（要素の一覧など）は element_description_html() を使う。
 *
 * @param string|null $text 説明（DB の NULL は空文字として扱う）
 * @return string
 */
function tv_input_description_html(?string $text): string
{
    return (string) $text;
}

function manager_safe_mode_can_toggle()
{
    return defined('IN_MANAGER_MODE')
        && IN_MANAGER_MODE === 'true'
        && evo()
        && evo()->isLoggedin()
        && (
            evo()->hasPermission('save_plugin')
            || evo()->hasPermission('edit_plugin')
            || evo()->hasPermission('delete_plugin')
        );
}

// セーフモードを切り替える要求（manager_safe_mode_toggle_form() の POST）か。CSRF はここでは確かめない
function manager_is_safe_mode_request()
{
    return is_post()
        && postv('manager_safe_mode') !== null
        && postv('a') === '1'
        && postv('f') === 'menu';
}

function manager_apply_safe_mode_request()
{
    if (!manager_is_safe_mode_request() || !manager_safe_mode_can_toggle()) {
        return false;
    }

    checkCsrfToken();
    sessionv('*safeMode', postv('manager_safe_mode') === '1' ? 1 : 0);
    return true;
}

// ログアウトを、プラグインを動かさずに行う要求（manager_error_guide_html() のボタンの POST）か。
// ログイン中の要求に限る（未ログインの人に、プラグインを止めた要求を作らせない）。
// CSRF はここでは確かめない（a=8 は csrfProtectedActions の対象で、accesscontrol.inc.php が確かめる）
function manager_is_logout_without_plugins_request()
{
    return sessionv('mgrValidated')
        && is_post()
        && postv('a') === '8'
        && postv('manager_logout_without_plugins') === '1';
}

// セッションのセーフモードを、この要求に効かせる（invokeEvent() が止める）。
// セーフモードに入る要求と、プラグインを動かさずにログアウトする要求は、その要求のプラグインだけを止める
// （OnGetConfig が壊れていても入れる・抜けられるように）。ログアウトの要求は権限によらず止める。
// セッションに書くのは manager_apply_safe_mode_request()（CSRF を確かめてから）。
// プラグインの権限が無い人のセーフモードは消す。権限は accesscontrol.inc.php が読み直すので、その前と後の両方で呼ぶ
function manager_sync_safe_mode()
{
    if (sessionv('safeMode') == 1 && !manager_safe_mode_can_toggle()) {
        sessionv('*safeMode', 0);
    }
    if (manager_is_logout_without_plugins_request()) {
        evo()->safeMode = 1;
        return;
    }
    $entering = manager_is_safe_mode_request() && postv('manager_safe_mode') === '1';
    evo()->safeMode = (sessionv('safeMode') == 1 || $entering) && manager_safe_mode_can_toggle() ? 1 : 0;
}

// ログイン中の、プラグインの権限が無い人には、PHP の標準のエラー表示（パス入り）を出さない。
// DocumentParser のコンストラクタはログイン中に display_errors を有効にする。権限は accesscontrol.inc.php が読み直すので、その前と後の両方で呼ぶ
function manager_sync_error_display()
{
    if (!manager_error_guide_applies()) {
        return;
    }
    ini_set('display_errors', '0');
}

// エラーの表示に出すボタン。押したときに body 直下へフォームを作って送る（<form> は出さない）。
// エラーの表示は編集画面のフォームの途中に出ることがあり、入れ子のフォームは HTML の決まりで無くなって、
// ボタンが外側のフォームのものになり保存が動いてしまう。ペインや iframe の中にも出るので target=_top、
// シェル（shell.js）に横取りさせないため data-no-ajax を付ける。csrf.js が無い画面にも出るので、トークンは $fields に入れる。
// 送る値は data 属性に JSON で持たせ、onclick の JS は固定の文にする
function manager_error_post_button_html($label, array $fields, $style = '')
{
    $styleAttr = $style !== '' ? ' style="' . hsc($style) . '"' : '';
    $payload = [
        'action' => MODX_MANAGER_URL . 'index.php',
        'fields' => $fields,
    ];
    $script = "var d=JSON.parse(this.getAttribute('data-post')),f=document.createElement('form');"
        . "f.method='post';f.action=d.action;f.target='_top';f.setAttribute('data-no-ajax','');f.style.display='none';"
        . "Object.keys(d.fields).forEach(function(k){var i=document.createElement('input');"
        . "i.type='hidden';i.name=k;i.value=d.fields[k];f.appendChild(i);});"
        . "document.body.appendChild(f);f.submit();";

    return sprintf(
        '<button type="button"%s data-post="%s" onclick="%s">%s</button>',
        $styleAttr,
        hsc(json_encode($payload, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_INVALID_UTF8_SUBSTITUTE)),
        hsc($script),
        hsc($label)
    );
}

function manager_safe_mode_toggle_value()
{
    $isSafeMode = sessionv('safeMode') == 1;
    return $isSafeMode ? '0' : '1';
}

// セーフモードを切り替える要求の送る値。受け手の判定は manager_is_safe_mode_request()
function manager_safe_mode_request_fields()
{
    return [
        'a' => '1',
        'f' => 'menu',
        'manager_safe_mode' => manager_safe_mode_toggle_value(),
        'manager_safe_mode_redirect' => '1',
        'csrf_token' => getCurrentCsrfToken(),
    ];
}

// 切り替えたあとは管理画面のトップへ移すので、シェル（shell.js）に横取りさせず画面全体で送る（data-no-ajax）。
// エラーの表示は #mainPane の断片や、ファイルブラウザなどの iframe の中に出ることがあるため、送り先は最上位の画面にする（target="_top"）
function manager_safe_mode_toggle_form($label, $className = '')
{
    $classAttr = $className !== '' ? ' class="' . hsc($className) . '"' : '';

    $hiddenHtml = '';
    foreach (manager_safe_mode_request_fields() as $name => $value) {
        $hiddenHtml .= sprintf('<input type="hidden" name="%s" value="%s">', hsc($name), hsc($value));
    }

    return sprintf(
        '<form method="post" action="%s" target="_top" data-no-ajax>'
        . '%s'
        . '<button type="submit"%s>%s</button>'
        . '</form>',
        hsc(MODX_MANAGER_URL . 'index.php'),
        $hiddenHtml,
        $classAttr,
        hsc($label)
    );
}

// ヘッダーにはセーフモード中だけ「解除」を出す。セーフモードに入る入口は、エラーの表示のボタン（manager_safe_mode_button_html()）
function manager_safe_mode_nav_item_html()
{
    if (sessionv('safeMode') != 1 || !manager_safe_mode_can_toggle()) {
        return '';
    }

    return sprintf(
        '<div class="top-menu__safe-mode">%s</div>',
        manager_safe_mode_toggle_form(
            lang('manager_safe_mode_nav_disable'),
            'top-menu__item'
        )
    );
}

// 管理画面のどの画面のエラーの表示にも出す（ペインとして読み込まれた画面を含む）
function manager_safe_mode_button_html()
{
    if (!manager_safe_mode_can_toggle()) {
        return '';
    }

    $isSafeMode = sessionv('safeMode') == 1;
    $label = $isSafeMode ? lang('manager_safe_mode_button_disable') : lang('manager_safe_mode_button_enable');
    $background = $isSafeMode ? '#333' : '#c62828';

    // 上部のメニュー（ログアウトなど）に重ならないよう、右下に出す
    return sprintf(
        '<div style="position:fixed;bottom:12px;right:12px;z-index:2147483647;">'
        . '%s</div>',
        manager_error_post_button_html(
            $label,
            manager_safe_mode_request_fields(),
            'display:inline-block;padding:9px 14px;border-radius:4px;'
            . 'background:' . $background . ';color:#fff;font:14px/1.2 Arial,sans-serif;text-decoration:none;'
            . 'box-shadow:0 2px 8px rgba(0,0,0,.25);cursor:pointer;border:0;'
        )
    );
}

// 管理画面でログイン中の、プラグインの権限が無い人か（エラーの詳細でなく案内を出す相手）
function manager_error_guide_applies()
{
    return defined('IN_MANAGER_MODE')
        && IN_MANAGER_MODE === 'true'
        && evo()
        && evo()->isLoggedin()
        && !manager_safe_mode_can_toggle();
}

// 権限の無い人に出すエラーの案内。詳細は出さず、システムログと突き合わせる手がかり（エラーの番号 = trace_id、日時、画面）を添える。
// 途中まで出した画面（編集画面のフォームの中など）にも出るので、ボタンは manager_error_post_button_html()（フォームを出さない）で出す。
// 言語ファイルが読めないこともあるので、lang() には既定の文を渡す。見た目は sections.css の .evo-error-guide
function manager_error_guide_html()
{
    $action = get_intvar('a') ?: post_intvar('a');
    $screen = '';
    if ($action) {
        include_once(MODX_CORE_PATH . 'actionlist.inc.php');
        $actionName = $GLOBALS['action_list'][$action] ?? '';
        $screen = trim($action . ' - ' . $actionName, ' -');
    }

    $rows = [
        [lang('manager_error_guide_datetime', '日時'), date(DATE_ATOM)],
        [lang('manager_error_guide_trace_id', 'エラーの番号'), EvoLogger::traceId()],
    ];
    if ($screen !== '') {
        $rows[] = [lang('manager_error_guide_action', '開いた画面'), 'a=' . $screen];
    }
    $rowsHtml = '';
    foreach ($rows as [$label, $value]) {
        $rowsHtml .= sprintf('<dt>%s</dt><dd>%s</dd>', hsc($label), hsc($value));
    }

    // ペインや iframe の中にも出るので最上位の画面で開き（target="_top"）、シェルに横取りさせない（data-no-ajax）
    return sprintf(
        '<div class="evo-error-guide" role="alert"><p>%s</p><dl>%s</dl>'
        . '<p><a href="%s" target="_top" data-no-ajax>%s</a></p><p>%s</p></div>',
        hsc(lang('manager_error_guide_message', '管理画面でエラーが起きました。サイトの管理者に連絡してください。')),
        $rowsHtml,
        hsc(MODX_MANAGER_URL),
        hsc(lang('manager_error_guide_home', '管理画面のトップを開く')),
        manager_error_post_button_html(
            lang('manager_error_guide_logout', 'ログアウト'),
            [
                'a' => '8',
                'manager_logout_without_plugins' => '1',
                'csrf_token' => getCurrentCsrfToken(),
            ]
        )
    );
}

// ログイン画面の守りの目印。ログイン画面を出す前に置き、出せたら消す（accesscontrol-not-mgr.inc.php）
function manager_login_guard_path()
{
    return MODX_CACHE_PATH . 'touch.siteCache.idx.php';
}

// 守りが効いているか。目印を置いてから 300 秒のうちは、ログイン画面をプラグインを外して出す
function manager_login_guard_active()
{
    $path = manager_login_guard_path();
    clearstatcache(true, $path);
    $mtime = is_file($path) ? @filemtime($path) : false;
    return $mtime && request_time() < $mtime + 300;
}

// ログイン画面のプラグインが失敗したとき（messageQuit() の未ログインの表示）、Error だけを出す代わりに、
// 同じログイン画面へ送り直す。送り直した要求は、守りが効いているのでプラグインを外して出る。
// 守りが効いていない（目印を置けなかった・古い目印を新しくできなかった）ときは、送り直しても同じ失敗を繰り返すので送らない
function manager_retry_login_form_without_plugins()
{
    if (!defined('IN_MANAGER_MODE') || IN_MANAGER_MODE !== 'true' || evo()->isLoggedin()) {
        return false;
    }
    if (!in_array(evo()->event->name, ['OnManagerLoginFormPrerender', 'OnManagerLoginFormRender'], true)) {
        return false;
    }
    if (!is_get() || headers_sent() || !manager_login_guard_active()) {
        return false;
    }

    while (ob_get_level() > 0) {
        ob_end_clean();
    }
    $query = serverv('QUERY_STRING', '');
    header('Location: ' . MODX_MANAGER_URL . 'index.php' . ($query === '' ? '' : '?' . $query), true, 302);
    return true;
}

// エラーで処理を止める。CLI では文を標準エラーへ出し、終了コード 1 で終える
// （exit('文') は標準出力に出て終了コード 0 になり、スクリプトや CI が失敗と分からないため）。
// Web では $webOutput（無ければ $message）を出して止める。CLI のコマンドの中は cli_usage()（assets/docs/method-index.md の「エラーで止める」）
function exit_with_error(string $message, ?string $webOutput = null)
{
    if (PHP_SAPI === 'cli') {
        fwrite(STDERR, rtrim($message, "\n") . "\n");
        exit(1);
    }
    exit($webOutput ?? $message);
}

// messageQuit() が CLI で標準エラーへ出す文。HTML でなく文字だけで、値はシステムログの error と同じもの。
// $traceId はシステムログの記録と突き合わせる番号
function message_quit_cli_text(string $title, array $error, string $traceId = ''): string
{
    $lines = ['Error: ' . trim((string) ($error['message'] ?? ''))];
    $add = static function ($label, $value) use (&$lines) {
        $value = trim((string) $value);
        if ($value !== '') {
            $lines[] = "{$label}: {$value}";
        }
    };

    $add('Context', $title);
    $query = (string) ($error['query'] ?? '');
    $add('Query', $query);
    $lastQuery = (string) ($error['last_query'] ?? '');
    if ($lastQuery !== $query) {
        $add('Last query', $lastQuery);
    }
    if (!empty($error['number'])) {
        $add('PHP error', sprintf('%s[%s]', $error['type'] ?? '', $error['number']));
    }
    $file = (string) ($error['file'] ?? '');
    $line = (int) ($error['line'] ?? 0);
    if ($file !== '') {
        $add('File', $line ? "{$file}:{$line}" : $file);
    } elseif ($line) {
        $add('Line', $line);
    }
    $add('Source', $error['source'] ?? '');
    if ($traceId !== '') {
        $add('Trace ID', "{$traceId} (see the system log)");
    }

    return implode("\n", $lines) . "\n";
}

function parseText($tpl, $ph, $left = '[+', $right = '+]', $execModifier = false)
{
    if (evo()) {
        return evo()->parseText($tpl, $ph, $left, $right, $execModifier);
    }
    foreach ($ph as $k => $v) {
        $k = sprintf('[+%s+]', $k);
        $tpl = str_replace($k, $v, $tpl);
    }
    return $tpl;
}

/**
 * HTML タグを組み立てる。属性値も中身もエスケープしない。
 * DB や設定の値は、呼び出し側で hsc() してから渡す。中身には HTML を渡せる。
 */
function html_tag($tag_name, $attrib = [], $content = null)
{
    return evo()->html_tag($tag_name, $attrib, $content);
}

function input_text_tag($props = [])
{
    $props['type'] = 'text';
    $props['maxlength'] = array_get($props, 'maxlength', 255);
    $props['class'] = array_get($props, 'class', 'field-fixed-width');
    foreach ($props as $k => $v) {
        if ($v === false) {
            unset($props[$k]);
        }
    }
    return evo()->html_tag('input', $props);
}

function textarea_tag($props = [], $content='')
{
    $props['class'] = array_get($props, 'class', 'field-fixed-width');
    return evo()->html_tag('textarea', $props, $content);
}

function select_tag($props = [], $options='')
{
    $props['class'] = array_get($props, 'class', 'field-fixed-width');
    if (is_array($options)) {
        $options = implode("\n", $options);
    }
    return evo()->html_tag('select', $props, $options);
}

function img_tag($src, $props = [])
{
    $props['src'] = $src;
    return evo()->html_tag('img', $props);
}

function alert()
{
    static $e = null;
    if ($e) {
        return $e;
    }
    include_once(__DIR__ . '/error.class.inc.php');
    $e = new errorHandler;
    return $e;
}

/**
 * ユーザーがブロック中かを判定する（管理ユーザー・Web ユーザーで共通）
 *
 * 編集画面の「ブロック中」の表示と、ログインの可否は、どちらもこれで決める。
 * blocked が 1、blockeduntil が未来、blockedafter が過去のどれかでブロック中とみなす。
 * 失敗回数による一時ロックは blockeduntil だけで表すので、期限が過ぎれば外れる。
 *
 * 日時はタイムスタンプで受ける（差し戻しの値は、呼び出し側で ManagerAPI::restoredDateValue() で戻す）。
 * 空文字や、解釈できずに文字列のまま差し戻した日付などの数値でない値は 0 として扱う。
 *
 * @param array $row blocked / blockeduntil / blockedafter を持つ配列
 */
function isUserBlocked($row)
{
    if (!is_array($row)) {
        return false;
    }
    $int = static function ($key) use ($row) {
        return isset($row[$key]) && is_numeric($row[$key]) ? (int)$row[$key] : 0;
    };
    $now = time();
    $until = $int('blockeduntil');
    $after = $int('blockedafter');

    return $int('blocked') === 1
        || ($until !== 0 && $until > $now)
        || ($after !== 0 && $after < $now);
}

/**
 * 失敗回数による一時ロックかを判定する（期限が過ぎたものも含む）
 *
 * 一時ロックは、失敗回数が failed_login_attempts 以上のときの blockeduntil で表す（blocked は使わない）。
 * 管理者が付けた blockeduntil と同じ列なので、失敗回数で見分ける。
 *
 * @param array $row blockeduntil / failedlogincount を持つ配列
 */
function isTemporaryLoginLock($row)
{
    if (!is_array($row)) {
        return false;
    }
    $until = isset($row['blockeduntil']) && is_scalar($row['blockeduntil']) ? (int)$row['blockeduntil'] : 0;
    $failed = isset($row['failedlogincount']) && is_scalar($row['failedlogincount']) ? (int)$row['failedlogincount'] : 0;

    return $until !== 0 && (int)config('failed_login_attempts', 0) <= $failed;
}

/**
 * 以前の版の一時ロックの形（blocked も 1 にしていた）の SQL の条件
 *
 * 以前の版は、失敗回数が failed_login_attempts に達すると blockeduntil に加えて blocked も 1 にしていた。
 * この形の行を外すマイグレーション（20261107_180000_unblock_legacy_temporary_login_locks）と、
 * マイグレーションの前のログイン（manager/processors/login.processor.functions.php）で同じ条件を使う。
 * 以前の版は失敗の直後に書くので、失敗回数は 1 以上。上限が 0 や空でも、期限のある blocked=1 をすべて対象にしない
 *
 * @param mixed $failedLoginAttempts システム設定 failed_login_attempts の値
 */
function legacyTemporaryLoginLockSqlCondition($failedLoginAttempts)
{
    $limit = max(1, (int)$failedLoginAttempts);
    return "blocked=1 AND blockeduntil<>0 AND failedlogincount>={$limit}";
}

/**
 * 失敗回数による一時ロックを除いて、ブロック中かを判定する（管理者が付けたブロック）
 *
 * パスワードの再設定は、これが真のユーザーには受け付けない。再設定で外してよいのは一時ロックだけ。
 *
 * @param array $row blocked / blockeduntil / blockedafter / failedlogincount を持つ配列
 */
function isUserBlockedByAdmin($row)
{
    if (!is_array($row)) {
        return false;
    }
    if (isTemporaryLoginLock($row)) {
        $row['blockeduntil'] = 0;
    }
    return isUserBlocked($row);
}

/**
 * isUserBlocked() と同じ規則の SQL の条件（ユーザーの一覧で、ブロック中の表示と並び順に使う）
 *
 * @param string $alias 属性の表の別名（例: 'mua'）。空なら列名だけ
 */
function userBlockedSqlCondition($alias = '')
{
    $col = $alias !== '' ? "{$alias}." : '';
    $now = time();
    return "({$col}blocked=1"
        . " OR {$col}blockeduntil>{$now}"
        . " OR ({$col}blockedafter<>0 AND {$col}blockedafter<{$now}))";
}

function array_get($array, $key = null, $default = null, $validate = null)
{
    if ($key === null || trim($key) == '') {
        return $array;
    }

    if (isset($array[$key])) {
        if ($validate && is_callable($validate) && !$validate($array[$key])) {
            return $default;
        }
        return $array[$key];
    }
    $segments = explode('.', $key);
    foreach ($segments as $segment) {
        if (!is_array($array) || !isset($array[$segment])) {
            return $default;
        }
        $array = $array[$segment];
    }
    if ($validate && is_callable($validate) && !$validate($array)) {
        return $default;
    }
    return $array;
}

function array_set(&$array, $key, $value)
{
    if (is_null($key)) {
        return $array = $value;
    }

    $keys = explode('.', $key);
    foreach ($keys as $i => $key) {
        if (count($keys) === 1) {
            break;
        }
        unset($keys[$i]);
        if (!isset($array[$key]) || !is_array($array[$key])) {
            $array[$key] = [];
        }

        $array = &$array[$key];
    }

    $array[array_shift($keys)] = $value;

    return $array;
}

// リクエスト値の取り出し方（生の値と型つき、受け取り元の選び方）は assets/docs/request-input.md を参照。
// id は (int) で読まない。(int) は "5abc" を 5 にしてしまうので、*_intvar() で読む（正の整数なら int、それ以外は 0）

// GET の値だけを id として読む
function get_intvar($key)
{
    return to_intvar(getv($key, 0));
}

// POST の値だけを id として読む
function post_intvar($key)
{
    return to_intvar(postv($key, 0));
}

// GET と POST の両方（anyv()）から id として読む。本当に両方から届く値だけに使う（理由は assets/docs/request-input.md の K1〜K5）
function any_intvar($key)
{
    return to_intvar(anyv($key, 0));
}

// 0 以上の整数として読む（GET / POST / 両方）。読めないときは $default（既定は null。0 と区別できる）。
// 先頭のゼロは受ける（'02' は 2）。*_intvar()（正の整数だけ、読めなければ 0）と違い、0 も値になる
function get_uintvar($key, $default = null)
{
    return to_uintvar(getv($key), $default);
}

function post_uintvar($key, $default = null)
{
    return to_uintvar(postv($key), $default);
}

function any_uintvar($key, $default = null)
{
    return to_uintvar(anyv($key), $default);
}

// id が整数として読めないときは、エラーで止める（新規作成など別の処理として続けない）。
// $value は確かめる値。取り出すのは呼び出し側で、受け取り元は呼び出し側が選ぶ（abort_if_invalid_id(getv('id'), true)）。
// 確かめる値と、そのあとで使う値は同じ受け取り元にそろえる。
// $required が false（新規作成の画面など）なら、値が無いとき（null・空文字）と 0 のときは通す。
// 編集の画面のように id が必ず要るときは $required を true にする
function abort_if_invalid_id($value, $required = false)
{
    if (!$required && ($value === null || $value === '' || $value === '0')) {
        return;
    }
    if (!to_intvar($value)) {
        alert()->setError(2);
        alert()->dumpError();
    }
}

function to_intvar($value)
{
    if (is_int($value)) {
        return $value > 0 ? $value : 0;
    }
    if (!is_string($value) || !preg_match('@\A[1-9][0-9]{0,18}\z@', $value)) {
        return 0;
    }
    $int = (int) $value;
    return (string) $int === $value ? $int : 0;
}

// 0 以上の int はそのまま。数字だけの文字列（先頭のゼロを除いて PHP_INT_MAX 以下）は int。それ以外は $default
function to_uintvar($value, $default = null)
{
    if (is_int($value)) {
        return $value >= 0 ? $value : $default;
    }
    if (!is_string($value) || !preg_match('@\A[0-9]+\z@', $value)) {
        return $default;
    }
    $digits = ltrim($value, '0');
    if ($digits === '') {
        return 0;
    }
    $int = (int) $digits;
    return (string) $int === $digits ? $int : $default;
}

// 空でない文字列ならそのまま、それ以外（null・空文字・配列・数値など）は $default
function to_strvar($value, $default = '')
{
    return is_string($value) && $value !== '' ? $value : $default;
}

// 文字列ならそのまま（空・空白だけでも加工しない）、それ以外（null・配列・数値など）は $default
function to_textvar($value, $default = null)
{
    return is_string($value) ? $value : $default;
}

// bool はそのまま。1・0 の int と、'1'・'on'・'true'・'yes' / '0'・'off'・'false'・'no'（前後の空白と大文字小文字は無視）を真偽値にする。それ以外は $default
function to_boolvar($value, $default = false)
{
    if (is_bool($value)) {
        return $value;
    }
    if ($value === 1) {
        return true;
    }
    if ($value === 0) {
        return false;
    }
    if (!is_string($value)) {
        return $default;
    }
    $value = strtolower(trim($value));
    if (in_array($value, ['1', 'on', 'true', 'yes'], true)) {
        return true;
    }
    if (in_array($value, ['0', 'off', 'false', 'no'], true)) {
        return false;
    }
    return $default;
}

// $value（文字列か int）が $choices のいずれかと文字列として一致したら、その $choices の要素（元の型）を返す。それ以外は $default
function to_choicevar($value, array $choices, $default)
{
    if (!is_string($value) && !is_int($value)) {
        return $default;
    }
    $value = (string) $value;
    foreach ($choices as $choice) {
        if ((is_string($choice) || is_int($choice)) && (string) $choice === $value) {
            return $choice;
        }
    }
    return $default;
}

// 配列、またはカンマ区切りの文字列（区切りの前後の空白は除く）の各要素を id として読み、0 と重複を除いた int の配列にする。それ以外は []
function to_idsvar($value)
{
    if (is_string($value)) {
        $value = array_map('trim', explode(',', $value));
    }
    if (!is_array($value)) {
        return [];
    }
    $ids = [];
    foreach ($value as $v) {
        $id = to_intvar($v);
        if ($id) {
            $ids[$id] = $id;
        }
    }
    return array_values($ids);
}

// 文字列として読む（GET / POST / 両方）
function get_strvar($key, $default = '')
{
    return to_strvar(getv($key), $default);
}

function post_strvar($key, $default = '')
{
    return to_strvar(postv($key), $default);
}

function any_strvar($key, $default = '')
{
    return to_strvar(anyv($key), $default);
}

// 文字列として読む。空や空白もそのまま（GET / POST / 両方）
function get_textvar($key, $default = null)
{
    return to_textvar(getv($key), $default);
}

function post_textvar($key, $default = null)
{
    return to_textvar(postv($key), $default);
}

function any_textvar($key, $default = null)
{
    return to_textvar(anyv($key), $default);
}

// 真偽値として読む（GET / POST / 両方）
function get_boolvar($key, $default = false)
{
    return to_boolvar(getv($key), $default);
}

function post_boolvar($key, $default = false)
{
    return to_boolvar(postv($key), $default);
}

function any_boolvar($key, $default = false)
{
    return to_boolvar(anyv($key), $default);
}

// 選択肢の中の値として読む（GET / POST / 両方）
function get_choicevar($key, array $choices, $default)
{
    return to_choicevar(getv($key), $choices, $default);
}

function post_choicevar($key, array $choices, $default)
{
    return to_choicevar(postv($key), $choices, $default);
}

function any_choicevar($key, array $choices, $default)
{
    return to_choicevar(anyv($key), $choices, $default);
}

// id の配列として読む（GET / POST / 両方）
function get_idsvar($key)
{
    return to_idsvar(getv($key));
}

function post_idsvar($key)
{
    return to_idsvar(postv($key));
}

function any_idsvar($key)
{
    return to_idsvar(anyv($key));
}

/**
 * @return SystemEvent
 */
function event()
{
    return evo()->event;
}

function parent($docid)
{
    if (evo()) {
        return evo()->getParentID($docid ? $docid : docid());
    }
}

function uparent($docid = null, $top = 0)
{
    if (evo()) {
        return evo()->getUltimateParentId($docid ? $docid : docid(), $top);
    }
}

/**
 * URL のエイリアスの部分を文書の ID として読むときの ID。数字だけ（先頭が 0 でない）なら int、違えば 0。
 * URL はこの ID の文書に当たる。friendly_alias_urls が「いいえ」ならエイリアスより先に、「はい」ならエイリアスで見つからないとき（DocumentParser::getIdFromUriPath()）。
 * そのため、エイリアスが空の文書の URL と重なるのもこの値のときだけ（DocAPI::findDuplicateAlias()）
 */
function alias_as_docid($alias): int
{
    return to_intvar((string) $alias);
}

function exprintf()
{
    $args = func_get_args();
    $args[0] = str_replace('@{%([0-9]+)}@', '%$1s', $args[0]);
    return call_user_func_array(
        'sprintf',
        $args
    );
}

function getv($key = null, $default = null)
{
    return array_get($_GET, $key, $default);
}

function postv($key = null, $default = null)
{
    return array_get($_POST, $key, $default);
}

function tv_url_prefixes()
{
    return ['--', 'http://', 'https://', 'ftp://', 'mailto:', 'DocID'];
}

function normalize_url_tv_value($value, $prefix = '--')
{
    $value = (string)($value ?? '');
    $prefix = in_array($prefix, tv_url_prefixes(), true) ? $prefix : '--';

    // 文字の欄が空なら、接頭辞だけの値にせず空にする（保存側でほかの型と同じく空として扱う）
    if (trim($value) === '') {
        return '';
    }

    if ($prefix === 'DocID') {
        return preg_match('/\A[0-9]+\z/', $value) ? '[~' . $value . '~]' : $value;
    }

    if ($prefix === '--') {
        return $value;
    }

    foreach (tv_url_prefixes() as $knownPrefix) {
        if ($knownPrefix === '--' || $knownPrefix === 'DocID') {
            continue;
        }
        if (strpos($value, $knownPrefix) === 0) {
            $value = substr($value, strlen($knownPrefix));
            break;
        }
    }

    // 入力が接頭辞だけ（https:// など）のときも空にする
    return trim($value) === '' ? '' : $prefix . $value;
}

// GET と POST の両方から読む。$_REQUEST は php.ini の設定次第で cookie を含むので読まない。
// まとめ方は php.ini-production の request_order = "GP" の $_REQUEST と同じ（同じ名前は POST を優先し、配列は入れ子までまとめる）。
// 起動時に $_REQUEST を無害化したリクエスト（フロント）では、返す値も同じ処理で無害化する
function anyv($key = null, $default = null)
{
    $request = array_replace_recursive($_GET, $_POST);
    if (evo() && evo()->requestSanitized) {
        evo()->sanitize_gpc($request);
    }
    return array_get($request, $key, $default);
}

function serverv($key = null, $default = null)
{
    return array_get($_SERVER, strtoupper($key), $default);
}

/**
 * tpl を読む。設定 custom_tpl_dir のフォルダに同じ名前のファイルがあればそれ、無ければ $defaultDir（末尾が / のフォルダ）のもの。
 * 呼び出し側が読んだ内容を使い回すかを決める
 */
function tpl_read($file, $defaultDir)
{
    $dir = (string)config('custom_tpl_dir');
    if ($dir !== '' && is_file(MODX_BASE_PATH . $dir . $file)) {
        return file_get_contents(MODX_BASE_PATH . $dir . $file);
    }
    return file_get_contents($defaultDir . $file);
}

/**
 * 「,」で区切った設定の値（ログインを許可する IP・曜日など）に $item が含まれるか。
 * 区切りの空白は無視し、項目全体の一致で見る（管理ユーザーと Web ユーザーのログインが同じ判定を使う）
 */
function list_has_item($list, $item)
{
    $items = explode(',', preg_replace('/\s+/', '', (string)$list));
    return in_array((string)$item, $items, true);
}

/**
 * 管理画面へのログインの、ブロック以外の制限（IP アドレス・曜日）を確かめる。
 * フォームのログイン（login.processor.functions.php の checkLoginRestrictions()）と、
 * URL のトークンによるログイン（managerLoginDenialReason()）が同じ確かめを使う。
 *
 * 通れば null。通らなければ、止めた理由を返す（ログイン履歴の理由と同じ名前）。
 * 'ip_hostname_mismatch' は IP の制限の中の、逆引きしたホスト名が元の IP に戻らない場合（理由の記録は ip_denied）。
 * 確かめる順は IP、曜日。
 *
 * @param string $allowedIp   ユーザー設定 allowed_ip（空なら制限なし）
 * @param string $allowedDays ユーザー設定 allowed_days（空なら制限なし。日曜が 1）
 * @param string $remoteAddr  接続元の IP アドレス
 * @param int    $weekday     曜日（getdate() の wday + 1。日曜が 1）
 * @return string|null
 */
function managerLoginRestriction($allowedIp, $allowedDays, $remoteAddr, $weekday)
{
    if ($allowedIp) {
        $hostname = gethostbyaddr($remoteAddr);
        if ($hostname !== false && $hostname != $remoteAddr && gethostbyname($hostname) != $remoteAddr) {
            return 'ip_hostname_mismatch';
        }
        if (!list_has_item($allowedIp, $remoteAddr)) {
            return 'ip_denied';
        }
    }
    if ($allowedDays && !list_has_item($allowedDays, $weekday)) {
        return 'day_denied';
    }
    return null;
}

/**
 * URL のトークンによるログインを止める理由を返す（通れば null）。
 * フォームのログインと同じ判定（isUserBlocked()・managerLoginRestriction()）を、DB の値で当てる。
 * 曜日はサイトのタイムゾーン（applySiteTimezone() の後）で見るので、設定を読んだあとで呼ぶ。
 * 返す理由はログイン履歴の理由: 'blocked'（管理者のブロック）・'locked'（ログインの失敗回数による一時ロック）・'ip_denied'・'day_denied'
 *
 * @param int $userId ユーザーの ID
 * @return string|null
 */
function managerLoginDenialReason($userId)
{
    $userId = (int)$userId;
    $attributes = db()->getRow(
        db()->select(
            'blocked, blockeduntil, blockedafter, failedlogincount',
            '[+prefix+]user_attributes',
            'internalKey=' . $userId
        )
    );
    if (isUserBlocked($attributes)) {
        // フォームのログイン（rejectBlockedUser()）と同じ分け方
        return isUserBlockedByAdmin($attributes) ? 'blocked' : 'locked';
    }

    return managerLoginRestrictionReason($userId);
}

/**
 * ユーザーごとのログインの制限（allowed_ip・allowed_days）で止める理由を返す（通れば null）。
 * 曜日はサイトのタイムゾーンで見るので、設定を読んだあとで呼ぶ。
 * 返す理由はログイン履歴の理由: 'ip_denied'・'day_denied'
 */
function managerLoginRestrictionReason(int $userId): ?string
{
    $settings = [];
    $rs = db()->select(
        'setting_name, setting_value',
        '[+prefix+]user_settings',
        sprintf("user='%d' AND setting_value!='' AND setting_name IN ('allowed_ip','allowed_days')", $userId)
    );
    while ($row = db()->getRow($rs)) {
        $settings[$row['setting_name']] = $row['setting_value'];
    }
    $reason = managerLoginRestriction(
        $settings['allowed_ip'] ?? '',
        $settings['allowed_days'] ?? '',
        serverv('REMOTE_ADDR', ''),
        getdate()['wday'] + 1
    );
    return managerLoginRestrictionHistoryReason($reason);
}

/**
 * managerLoginRestriction() の戻り値を、ログイン履歴の理由にする（ホスト名の不一致は ip_denied）
 *
 * @param string|null $restriction
 * @return string|null
 */
function managerLoginRestrictionHistoryReason($restriction)
{
    return $restriction === 'ip_hostname_mismatch' ? 'ip_denied' : $restriction;
}

/**
 * ログイン中の利用者の、自分の設定（user_settings）を 1 つ保存する。次の画面の読み込みから効く
 *
 * @param string|null $value null なら個人の設定を消し、サイトの設定に従う
 * @return bool 保存できたか
 */
function save_own_setting(string $name, ?string $value): bool
{
    $userId = (int)evo()->getLoginUserID();
    $where = sprintf("user=%d AND setting_name='%s'", $userId, db()->escape($name));
    if ($value === null) {
        return db()->delete('[+prefix+]user_settings', $where) !== false;
    }
    // 追加のときは、自動の番号が無い表なので 0 が返る
    return db()->save(
        db()->escape(['user' => $userId, 'setting_name' => $name, 'setting_value' => $value]),
        '[+prefix+]user_settings',
        $where
    ) !== false;
}

/**
 * Check if the current request is a POST request
 *
 * @return bool
 */
function is_post()
{
    return serverv('REQUEST_METHOD') === 'POST';
}

/**
 * Check if the current request is a GET request
 *
 * @return bool
 */
function is_get()
{
    return serverv('REQUEST_METHOD') === 'GET';
}

function sessionv($key = null, $default = null)
{
    if (strpos($key, '*') === 0) {
        return array_set($_SESSION, ltrim($key, '*'), $default);
    }
    if (!isset($_SESSION)) {
        return $default;
    }
    return array_get($_SESSION, $key, $default);
}

function globalv($key = null, $default = null)
{
    if (strpos($key, '*') === 0) {
        return array_set($GLOBALS, ltrim($key, '*'), $default);
    }
    return array_get($GLOBALS, $key, $default);
}

function cookiev($key = null, $default = null)
{
    return array_get($_COOKIE, $key, $default);
}

function filev($key = null, $default = null)
{
    return array_get($_FILES, $key, $default);
}

function pr($content)
{
    if (is_array($content)) {
        echo '<pre>' . print_r(array_map('hsc', $content), true) . '</pre>';
        return;
    }
    echo '<pre>' . hsc($content) . '</pre>';
}

function doc($key, $default = '')
{
    global $modx, $docObject;
    $doc = [];
    if (isset($docObject)) {
        $doc = &$docObject;
    } elseif (!empty($modx->documentObject)) {
        $doc = &$modx->documentObject;
    } elseif (!empty(evo()->documentIdentifier)) {
        $docObject = evo()->getDocumentObject('id', evo()->documentIdentifier);
        $doc = &$docObject;
    }
    if (empty(evo()->documentIdentifier)) {
        if (!empty($doc['id'])) {
            $modx->documentIdentifier = $doc['id'];
        } else {
            global $id;
            if (!empty($id)) {
                $modx->documentIdentifier = $id;
            }
        }
    }
    if (strpos($key, '*') === 0) {
        $value = $default;
        $doc[substr($key, 1)] = $value;
        return $value;
    }
    if (str_contains($key, '@parent')) {
        $a = evo()->getDocumentObject('id', doc('parent'));
        $key = str_replace('@parent', '', $key);
    } elseif (str_contains($key, '@up')) {
        $a = evo()->getDocumentObject('id', uparent());
        $key = str_replace('@up', '', $key);
    } elseif (str_contains($key, '@inherit')) {
        $key = str_replace('@inherit', '', $key);
        $a = evo()->getDocumentObject(
            'id',
            evo()->inheritDocId($key, docid())
        );
    } elseif (evo()->isFrontEnd()) {
        $a = evo()->documentObject;
    } else {
        $a = $doc;
    }
    if (strpos($key, ':') !== false) {
        // modifierを設定
        $modifiers = explode(':', $key);
        $key = array_shift($modifiers);
        $value = isset($a[$key]) && is_array($a[$key])
            ? array_get($a, $key . '.value', $default)
            : array_get($a, $key, $default);
        return evo()->applyFilter($value, implode(':', $modifiers), $key);
    }
    // $keyが「|」で区切られている場合は値が有効なキーを探す
    if (strpos($key, '|') !== false) {
        $keys = explode('|', $key);
        foreach ($keys as $key) {
            if (array_get($a, $key)) {
                return array_get($a, $key, $default);
            }
            if (array_get($a, $key . '.value')) {
                return array_get($a, $key . '.value', $default);
            }
        }
    }
    return isset($a[$key]) && is_array($a[$key])
        ? array_get($a, $key . '.value', $default)
        : array_get($a, $key, $default)
    ;
}

function ob_get_include($path)
{
    if (!is_file($path)) {
        return false;
    }
    ob_start();
    $return = include $path;
    $output = ob_get_clean();
    if ($output !== '') {
        return $output;
    }
    return $return === 1 ? '' : $return;
}

function easy_hash($seed)
{
    return strtr(rtrim(base64_encode(pack('H*', hash('adler32', $seed))), '='), '+/', '-_');
}

function device()
{
    if (!serverv('http_user_agent')) {
        return 'pc';
    }

    $ua = strtolower(serverv('http_user_agent'));

    if (strpos($ua, 'ipad') !== false) {
        return 'tablet';
    }
    if (strpos($ua, 'iphone') !== false || strpos($ua, 'ipod') !== false) {
        return 'smartphone';
    }

    if (strpos($ua, 'android') === false) {
        if (strpos($ua, 'windows phone') !== false) {
            return 'smartphone';
        }
        if (strpos($ua, 'docomo') !== false || strpos($ua, 'softbank') !== false) {
            return 'mobile';
        }
        if (strpos($ua, 'up.browser') !== false) {
            return 'mobile';
        }
        if (strpos($ua, 'bot') !== false || strpos($ua, 'spider') !== false) {
            return 'bot';
        }
        return 'pc';
    }

    if (strpos($ua, 'mobile') !== false) {
        return 'smartphone';
    }

    return 'tablet';
}

function datetime_format($format, $timestamp = '', $default = '')
{
    if (!$timestamp || strpos($timestamp, '0000-00-00') === 0) {
        return $default;
    }
    if (!preg_match('@^[0-9]+$@', $timestamp)) {
        $timestamp = strtotime(
            preg_replace('@^([0-9]+)/([0-9]+)/([0-9]+)@', '$1-$2-$3', $timestamp)
        );
    }
    if (strpos($format, '%') === false) {
        return date($format, $timestamp);
    }

    return evo()->mb_strftime($format, $timestamp);
}

function request_uri()
{
    return serverv('request_uri');
}

function request_time()
{
    static $request_time = null;

    if ($request_time) {
        return $request_time;
    }

    $request_time = serverv('request_time') ?: time();

    return $request_time;
}

function real_ip()
{
    // クライアントが詐称できるヘッダー（client-ip / x-forwarded-for）も候補に含めるが、
    // 返す値は必ず IP アドレスの形式に限定する。
    // ここを通す値はログやアクティブユーザー表の SQL にそのまま渡されるため、
    // IP として妥当でない文字列（SQL 片など）を返さないことが安全上の要になる。
    $candidates = [
        serverv('http_client_ip', ''),
        serverv('http_x_forwarded_for', ''),
        serverv('remote_addr', ''),
    ];
    foreach ($candidates as $candidate) {
        // x-forwarded-for は "client, proxy1, proxy2" のように連結されることがある
        foreach (explode(',', (string) $candidate) as $ip) {
            $ip = trim($ip);
            if ($ip !== '' && filter_var($ip, FILTER_VALIDATE_IP) !== false) {
                return $ip;
            }
        }
    }
    return 'UNKNOWN';
}

function user_agent()
{
    return serverv('http_user_agent', '');
}

/**
 * 列の長さ（文字数）に収める。不正な UTF-8 は置き換え、超えるときは末尾を省いて … を付ける。
 * db()->escape() に渡す前の生の値で行う（エスケープしたあとで切ると、バックスラッシュの途中で切れる）
 */
function fit_text($value, int $max): string
{
    $value = mb_scrub((string) $value, 'UTF-8');
    if (mb_strlen($value, 'UTF-8') <= $max) {
        return $value;
    }
    return mb_substr($value, 0, $max - 1, 'UTF-8') . '…';
}

function remove_tags($value, $params = '')
{
    if (stripos($params, 'style') === false && stripos($value, '</style>') !== false) {
        $value = preg_replace('#<style.*?>.*?</style>#is', '', $value);
    }
    if (stripos($params, 'script') === false && stripos($value, '</script>') !== false) {
        $value = preg_replace('@<script.*?>.*?</script>@is', '', $value);
    }
    if (strpos($params, '[[') === false && strpos($value, ']]') !== false) {
        $value = preg_replace('@\[\[.+?\]\]@s', '', $value);
    }
    return strip_tags($value, $params);
}

// ツリーを細くするとき、元の幅を割る数（設定 manager_tree_narrow。2: 半分、3: 3 分の 1。細くしないときは 0）
function manager_tree_narrow()
{
    $divisor = (int)config('manager_tree_narrow');
    return in_array($divisor, [2, 3], true) ? $divisor : 0;
}

/**
 * テーマの画像のフォルダーの URL（末尾は /）。テーマに画像のフォルダーが無ければ、共通の画像のフォルダー
 */
function manager_style_image_path($subdir = '')
{
    return MODX_MANAGER_ASSET_URL . manager_style_image_dir($subdir);
}

/**
 * テーマの画像のフォルダー（manager/ からの相対。末尾は /）。ファイルを探すときに使う。URL は manager_style_image_path()
 */
function manager_style_image_dir($subdir = ''): string
{
    $theme = config('manager_theme', '');
    $subdir = trim((string)$subdir, '/');
    $segments = $subdir !== '' ? '/' . $subdir : '';
    $relative = sprintf('media/style/%s/images%s', $theme, $segments);
    $absolute = MODX_MANAGER_PATH . $relative;

    if ($theme && is_dir($absolute)) {
        return rtrim($relative, '/') . '/';
    }

    $relative = 'media/style/common/images' . $segments;
    return rtrim($relative, '/') . '/';
}

/**
 * テーマの画像 1 つの URL。自前の images/ を持つテーマにそのファイルが無ければ、共通の画像の URL を返す。
 * 本体があとから足した画像を、足す前に作られたテーマでも出すために使う
 *
 * @param string $file images/ からの相対パス（例: icons/large/template.svg）
 */
function manager_style_image_file(string $file): string
{
    $file = ltrim($file, '/');
    $path = manager_style_image_dir() . $file;
    return MODX_MANAGER_ASSET_URL . (is_file(MODX_MANAGER_PATH . $path) ? $path : "media/style/common/images/{$file}");
}

function manager_style_image_url($subdir = '')
{
    return manager_style_image_path($subdir);
}

/**
 * 静的ファイルの版（更新日時）を返す。読めないときは本体の版を返す。
 * ブラウザのキャッシュが古い JS・CSS を使い続けないよう、URL の ?版 に使う。
 */
function asset_version($absPath)
{
    $mtime = is_file($absPath) ? @filemtime($absPath) : false;
    if ($mtime) {
        return (string)$mtime;
    }
    return rawurlencode((string)evo()->getVersionData('version'));
}

/**
 * 管理画面の素材の URL を、版を付けて返す。引数は manager/ からの相対パス。例: manager_asset('media/script/resource-tree.js')
 * 返り値は MODX_MANAGER_ASSET_URL から始まるので、呼び出し側で前置きを付けない。
 */
function manager_asset($path)
{
    $path = ltrim((string)$path, '/');
    return MODX_MANAGER_ASSET_URL . $path . '?' . asset_version(MODX_MANAGER_PATH . $path);
}

/**
 * DB に保存された素材のパスを出すときの URL。media/ で始まる値（モジュールのアイコンの media/style/… など）は
 * manager/ からの相対パスなので、管理画面の URL の名前を変えたサイトでも読めるように素材の URL にする
 */
function manager_stored_asset_url(string $src): string
{
    return strpos($src, 'media/') === 0 ? MODX_MANAGER_ASSET_URL . $src : $src;
}

/**
 * テーマの CSS のパス（manager/ からの相対）
 */
function manager_theme_css(string $theme): string
{
    return "media/style/{$theme}/style.css";
}

/**
 * 管理画面の配色 [値 => 表示名]。auto は、OS の設定に合わせて light か dark にする。
 * 使えるのは、テーマの CSS が --evo-color-schemes で名乗ったものだけ（assets/docs/theme-variables.md の「配色（ライト・ダークなど）」）
 */
function manager_color_schemes(): array
{
    return [
        'auto' => lang('color_scheme_auto'),
        'light' => lang('color_scheme_light'),
        'dark' => lang('color_scheme_dark'),
        'corporate' => 'Corporate',
        'business' => 'Business',
    ];
}

/**
 * 管理画面の、今の配色（設定 manager_color_scheme）
 */
function manager_color_scheme(): string
{
    $scheme = (string)evo()->config('manager_color_scheme');
    return isset(manager_color_schemes()[$scheme]) ? $scheme : 'auto';
}

/**
 * 管理画面のテーマの CSS を読む <link> を返す（common の共通の CSS と、テーマの style.css）。
 * 配色を固定しているときは、ページを描く前に <html> の data-theme に入れる（対応するテーマの CSS が読む）。
 * forms.css が @layer の順番を宣言するので、共通の CSS をテーマより先に読む。
 */
function manager_theme_stylesheets()
{
    $theme = manager_theme_css((string)evo()->config('manager_theme'));
    $paths = [
        'media/style/common/forms.css',
        'media/style/common/theme-base.css',
        'media/style/common/settings-screen.css',
        'media/style/common/sections.css',
        'media/style/common/tabs.css',
        'media/style/common/tables.css',
        'media/style/common/action-buttons.css',
        'media/style/common/context-menu.css',
        'media/style/common/topmenu.css',
        'media/style/common/command-palette.css',
        'media/style/common/tree.css',
        'media/style/common/sidebar.css',
        'media/style/common/search.css',
        'media/style/common/revisions.css',
        'media/style/common/dashboard.css',
        'media/style/common/daisyui.css',
        $theme,
        'media/style/common/spacing.css',
        'media/style/common/narrow.css',
    ];
    $scheme = manager_color_scheme();
    $links = $scheme === 'auto'
        ? ''
        : '<script>document.documentElement.dataset.theme = ' . js_literal($scheme) . ";</script>\n";
    foreach ($paths as $path) {
        // data-manager-theme は、テーマを替えるときに差し替える印（user-theme.js）
        $links .= '<link rel="stylesheet" type="text/css" href="' . hsc(manager_asset($path)) . '"'
            . ($path === $theme ? ' data-manager-theme' : '') . ' />' . "\n";
    }
    return $links;
}

/**
 * MODX_SITE_URL または MODX_BASE_URL から始まるサイト内の URL に版を付ける。
 * 外部の URL、// で始まる URL、? や # を含む URL はそのまま返す。
 */
function site_asset($url)
{
    $url = (string)$url;
    if (strpos($url, '?') !== false || strpos($url, '#') !== false) {
        return $url;
    }
    // 絶対 URL（MODX_SITE_URL から始まる）と、サイトの根からの相対 URL（MODX_BASE_URL から始まる）だけ。
    // // で始まるプロトコル相対や、ほかのホストの URL はそのまま返す
    if (strpos($url, MODX_SITE_URL) === 0) {
        $relative = substr($url, strlen(MODX_SITE_URL));
    } elseif (strpos($url, '//') !== 0 && strpos($url, MODX_BASE_URL) === 0) {
        $relative = substr($url, strlen(MODX_BASE_URL));
    } else {
        return $url;
    }
    return $url . '?' . asset_version(MODX_BASE_PATH . $relative);
}

function manager_style_placeholders()
{
    static $paths = null;
    if ($paths !== null) {
        return $paths;
    }

    $paths = [
        'style_images_path' => manager_style_image_path(),
        'style_icons_path' => manager_style_image_path('icons'),
        'style_misc_path' => manager_style_image_path('misc'),
        'style_tree_path' => manager_style_image_path('tree'),
        // .tpl が素材を読む前置き（[+manager_asset_url+]media/…）
        'manager_asset_url' => MODX_MANAGER_ASSET_URL,
    ];

    return $paths;
}

function set_manager_style_placeholders()
{
    foreach (manager_style_placeholders() as $key => $value) {
        evo()->setPlaceholder($key, $value);
    }
}

/**
 * 環境変数を取得するヘルパー関数
 *
 * @param string $key 環境変数のキー
 * @param mixed $default デフォルト値（環境変数が存在しない場合）
 * @return mixed
 */
function env(string $key, $default = null)
{
    $value = getenv($key);

    if ($value === false) {
        return $default;
    }

    // "true", "false", "null" 文字列を適切な型に変換
    switch (strtolower($value)) {
        case 'true':
            return true;
        case 'false':
            return false;
        case 'null':
            return null;
    }

    return $value;
}

/**
 * AJAXシェル(shell.js)からの断片要求かどうかを判定する。
 * manager/index.php と manager/includes/accesscontrol.inc.php の両方から
 * 同一の判定を行うための共通ヘルパー(条件のズレを防ぐ)。
 *
 * X-Requested-With は Evo.fetch や（アドオンが読み込んだ）jQuery の AJAX も付けるため、
 * shell.js以外の既存AJAX呼び出しまで断片要求と誤判定してしまう
 * (システムアラートの誤消費、サードパーティ互換破壊)。
 * shell.jsが明示的に付与する専用ヘッダーで判定する。
 *
 * @return bool
 */
function isEvoPaneRequest(): bool
{
    return serverv('HTTP_X_EVO_SHELL') === '1'
        || getv('ajax') === 'pane';
}

/**
 * この応答をAJAX断片(X-Evo-Pane: 1)として返しているかどうかを判定する。
 * shell.jsは応答ヘッダーX-Evo-Paneの有無だけで断片かどうかを決めるため、
 * header/footerの出力可否もリクエストではなく送信済みの応答ヘッダーで判定する
 * (execute_moduleのように途中でヘッダーを外す処理とも食い違わない)。
 *
 * @return bool
 */
function evoIsPaneResponse(): bool
{
    foreach (headers_list() as $header) {
        $parts = explode(':', $header, 2);
        if (count($parts) === 2
            && strcasecmp(trim($parts[0]), 'X-Evo-Pane') === 0
            && trim($parts[1]) === '1') {
            return true;
        }
    }
    return false;
}

/**
 * footer.inc.php相当の後処理(システムアラート表示・知らせ(トースト)・DatePicker読み込み)を出力する。
 * AJAX断片応答(manager/index.php)と通常のフルページ応答(footer.inc.php)の
 * 両方から呼び出し、重複実装によるズレを防ぐ。
 * 断片応答ではprocessor等が読み込むfooter.inc.phpとindex.php末尾の両方から呼ばれ得るため、
 * 1リクエストにつき1回だけ出力する(システムアラートの二重表示を防ぐ)。
 *
 * @return void
 */
function evoRenderPaneFooterExtras(): void
{
    global $modx;
    static $rendered = false;

    if ($rendered) {
        return;
    }
    $rendered = true;

    if (is_array($modx->SystemAlertMsgQueque) && count($modx->SystemAlertMsgQueque) > 0) {
        echo manager()->sysAlert($modx->SystemAlertMsgQueque);
    }

    // 保存のあとなどに積んだ知らせ（トースト。ManagerAPI::notice()）
    echo manager()->renderNotices();

    if (manager()->isFormRestored()) {
        echo '<script>documentDirty = true;</script>';
    }

    if (in_array(manager()->action, [85, 27, 4, 72, 131, 132, 133, 74, 13, 11, 12, 77, 78, 87, 88], true)) {
        echo manager()->loadDatePicker(
            $modx->config(
                'mgr_date_picker_path',
                'media/script/datepicker/datepicker.inc.php'
            )
        );
    }
}

function manager_is_dashboard_action(): bool
{
    return defined('IN_MANAGER_MODE')
        && IN_MANAGER_MODE === 'true'
        && manager()
        && (int)manager()->action === 2;
}

/**
 * php.ini の容量表記(128M・1G・512K・数値のみ。K・M・G は大文字小文字を問わない)をバイト数にする。
 * 解釈できない書式は 0。-1(無制限)は -1 のまま返す
 */
function ini_size_to_bytes($value)
{
    if (!preg_match('/^(-?\d+)\s*([KMG]?)$/i', trim((string) $value), $m)) {
        return 0;
    }
    $multipliers = ['' => 1, 'K' => 1024, 'M' => 1048576, 'G' => 1073741824];
    return (int) $m[1] * $multipliers[strtoupper($m[2])];
}

/**
 * 「32mb」「32M」「1.5 KB」「1024」のようなサイズの表記をバイト数にする。
 * 単位が無い値には $defaultUnit を掛ける（設定の読み手は 1=バイト、画面の入力は 1048576=MB）。
 * 空や読めない値は null。結果は四捨五入した整数
 *
 * @param mixed $value
 * @param int $defaultUnit 単位が無いときに掛ける数
 * @return int|null
 */
function size_to_bytes($value, $defaultUnit = 1)
{
    if (!is_scalar($value)
        || !preg_match('/^(\d+(?:\.\d+)?)\s*([KMG]?)(B?)$/i', trim((string) $value), $m)) {
        return null;
    }
    $unit = strtoupper($m[2]);
    // K・M・G が無く B があるときはバイト
    $multipliers = ['' => $m[3] === '' ? $defaultUnit : 1, 'K' => 1024, 'M' => 1048576, 'G' => 1073741824];
    $bytes = round((float) $m[1] * $multipliers[$unit]);
    return $bytes >= PHP_INT_MAX ? null : (int) $bytes;
}

/**
 * GD で画像を読み込んで縮小しても、memory_limit の残りに収まるかを、読み込む前に見積もる。
 * imagecreatefrom*() はメモリ不足だと例外にならず致命的エラーで処理ごと止まるため、呼び出し側は先にこれで確かめる。
 * 固定の画素数の上限にしないのは、実害が memory_limit との差で決まるため。
 * memory_limit が -1・0・解釈できない書式のときは無制限として true を返す。
 *
 * 1 画素あたりに GD が確保するバイト数は、PHP 8.4 同梱の GD で memory_get_peak_usage(true) を測った値。
 * JPEG: 展開後の本体のみで約 4。PNG: 本体 4 + デコード領域(1 行分×高さ)約 4 で約 8
 * (パレット・グレースケールの PNG は約 2 だが、getimagesize() では見分けられないので安全側の 8)。
 * GIF: 実測は約 1(パレット)だが、安全側に JPEG と同じ 4 とする。縮小先は imagecreatetruecolor() で 4。
 * BMP: 6000×6000 で約 4.1 (JPEG と同じ 4 に、4MB の余裕で収まる)。
 * WebP: GD はファイル全体をメモリ(memory_limit に数えられる)へ読み込んでから 4 で展開するので、4 + ファイルの大きさ。
 *   透過の有無では差がなく、圧縮が効く画像は 4000×3000 で約 4.2。可逆で圧縮が効かない(乱数画素)と約 7〜7.7 になるので、安全側の 8。
 *
 * @param int $width 元画像の幅
 * @param int $height 元画像の高さ
 * @param int $imageType IMAGETYPE_PNG・IMAGETYPE_WEBP は 8、それ以外(JPEG・GIF・BMP など)は 4 バイト/画素で見積もる
 * @param int $destWidth 縮小先の幅
 * @param int $destHeight 縮小先の高さ
 */
function gd_can_load_image($width, $height, $imageType, $destWidth, $destHeight)
{
    $limit = ini_size_to_bytes(ini_get('memory_limit'));
    if ($limit <= 0) {
        return true;
    }

    $bytesPerPixel = in_array((int) $imageType, [IMAGETYPE_PNG, IMAGETYPE_WEBP], true) ? 8 : 4;
    // 縮小先と、そのほかの確保の余裕(4MB)
    $need = $width * $height * $bytesPerPixel + $destWidth * $destHeight * 4 + 4194304;
    return $need <= $limit - memory_get_usage(true);
}

/**
 * JPEG の EXIF の Orientation(1〜8)を返す。読めない・タグが無いときは 1(回転なし)。
 * ブラウザは <img> で表示するとき Orientation を反映するので、GD で作る画像も同じ向きにそろえるために使う。
 * exif 拡張が無い環境では読めないので 1 を返す(従来どおり向きを反映しない)。
 */
function jpeg_exif_orientation($file)
{
    if (!function_exists('exif_read_data')) {
        return 1;
    }
    $exif = @exif_read_data($file, 'IFD0');
    $orientation = is_array($exif) ? (int) ($exif['Orientation'] ?? 1) : 1;
    return ($orientation >= 1 && $orientation <= 8) ? $orientation : 1;
}

/**
 * 文字列の JPEG データ(data URI を復号したものなど)の EXIF の Orientation(1〜8)を返す。jpeg_exif_orientation() のデータ版。
 */
function jpeg_exif_orientation_from_string($data)
{
    if (!function_exists('exif_read_data')) {
        return 1;
    }
    $stream = fopen('php://memory', 'r+');
    if (!$stream) {
        return 1;
    }
    fwrite($stream, $data);
    rewind($stream);
    $orientation = jpeg_exif_orientation($stream);
    fclose($stream);
    return $orientation;
}

/**
 * GD の画像へ EXIF の Orientation を反映した、表示上の向きの画像を返す(1 のときは同じ画像)。
 * 5〜8 は幅と高さが入れ替わる。
 *
 * @param GdImage|resource $image
 * @param int $orientation 1〜8
 * @return GdImage|resource
 */
function gd_apply_orientation($image, $orientation)
{
    switch ((int) $orientation) {
        case 2:
            imageflip($image, IMG_FLIP_HORIZONTAL);
            return $image;
        case 3:
            return imagerotate($image, 180, 0) ?: $image;
        case 4:
            imageflip($image, IMG_FLIP_VERTICAL);
            return $image;
        case 5:
            $rotated = imagerotate($image, 270, 0);
            break;
        case 6:
            return imagerotate($image, 270, 0) ?: $image;
        case 7:
            $rotated = imagerotate($image, 90, 0);
            break;
        case 8:
            return imagerotate($image, 90, 0) ?: $image;
        default:
            return $image;
    }
    // 5・7 は回転のあと左右を反転する
    if (!$rotated) {
        return $image;
    }
    imageflip($rotated, IMG_FLIP_HORIZONTAL);
    return $rotated;
}

/**
 * 画像を <img> で表示したときの幅と高さ。JPEG は EXIF の Orientation が 5〜8 なら、ブラウザが倒して表示するので入れ替える。
 * 向きを先に調べてあるときは image_display_size_by_orientation() を使う。
 *
 * @param string $file 画像の絶対パス
 * @param array $info getimagesize() の結果
 * @return int[] [幅, 高さ]
 */
function image_display_size($file, $info)
{
    $orientation = ($info[2] ?? null) === IMAGETYPE_JPEG ? jpeg_exif_orientation($file) : 1;
    return image_display_size_by_orientation($info[0], $info[1], $orientation);
}

/**
 * 幅・高さを EXIF の Orientation に合わせた表示上の大きさにする(5〜8 は入れ替える)。
 *
 * @return int[] [幅, 高さ]
 */
function image_display_size_by_orientation($width, $height, $orientation)
{
    return ((int) $orientation >= 5) ? [$height, $width] : [$width, $height];
}

/**
 * 非推奨の機能が使われたことを、1 回の要求につき 1 回だけシステムログに警告（type 2）で残す。
 * 呼び出し元のファイルと行をコンテキストに入れる（スニペット・プラグイン・URL は全ログ共通のコンテキストに入る）。
 *
 * @param string $name 非推奨の機能の名前（同じ名前は 1 回の要求で 1 回だけ記録する）
 * @param string $message 非推奨である理由と代わりの手段
 */
function logDeprecated($name, $message)
{
    static $logged = [];
    if (isset($logged[$name])) {
        return;
    }
    $logged[$name] = true;

    // logDeprecated() 自身と、これを呼んだ（非推奨の機能を定義している）ファイルを飛ばし、その機能を使った側を探す
    $trace = debug_backtrace(DEBUG_BACKTRACE_IGNORE_ARGS);
    $skip = [__FILE__, $trace[0]['file'] ?? ''];
    $context = ['deprecated' => $name];
    foreach ($trace as $frame) {
        $file = $frame['file'] ?? '';
        if ($file === '' || in_array($file, $skip, true)) {
            continue;
        }
        $context['file'] = str_replace('\\', '/', $file);
        $context['line'] = $frame['line'] ?? 0;
        break;
    }

    evo()->logEvent(0, 2, $message, 'Call deprecated feature', $context);
}

/**
 * 旧い言語の名前（japanese-utf8・japanese-euc・english）を言語のコード（ja・en）に読み替える（大文字・小文字は区別しない）。
 * 旧い名前でなければ空文字。実行時の読み替えの表はここだけに置く（マイグレーションは流れた時点の表を自分で持つ。#2278）。
 * 使うのは、旧い名前が残りうる 2 か所だけ: アップデートの途中の 2 画面（update_guard.php）と、Ditto・eForm の &language。
 *
 * @param mixed $name
 * @return string
 */
function legacy_language_code($name)
{
    static $map = ['japanese-utf8' => 'ja', 'japanese-euc' => 'ja', 'english' => 'en'];
    return is_string($name) ? ($map[strtolower($name)] ?? '') : '';
}

/**
 * スニペットの &language に書かれた値が旧い言語の名前なら、言語のコードに読み替えて返し、書き換えを促す警告を残す。
 * 旧い名前でなければそのまま返す。
 *
 * @param mixed $language &language の値
 * @param string $snippet 警告に書くスニペットの名前（Ditto・eForm）
 * @return mixed
 */
function snippet_language_param($language, $snippet)
{
    $code = legacy_language_code($language);
    if ($code === '') {
        return $language;
    }
    logDeprecated(
        "{$snippet} &language=" . strtolower($language),
        "{$snippet} の &language の値 {$language} は旧い言語の名前で、非推奨です。{$code} に書き換えてください（今は {$code} として読み替えています）"
    );
    return $code;
}
