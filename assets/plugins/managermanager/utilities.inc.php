<?php


//-----------------------------------------------------------------------
//   Utility functions
//
//-----------------------------------------------------------------------


// Pass useThisRule a comma separated list of allowed roles and templates, and it will
// return TRUE or FALSE to indicate whether this rule should be run on this page
function useThisRule($roles = '', $templates = '')
{

    global $mm_current_page;

    $exclude_templates = false;

    // Are they negative roles?
    if (strpos($roles, '!') === 0) {
        $roles = substr($roles, 1);
        $match_role_list = !in_array($mm_current_page['role'], makeArray($roles));
    } else {
        $match_role_list = in_array($mm_current_page['role'], makeArray($roles));
    }

    if (strpos($templates, '!') === 0) {
        $templates = substr($templates, 1);
        $match_template_list = !in_array($mm_current_page['template'], makeArray($templates));
    } else {
        $match_template_list = in_array($mm_current_page['template'], makeArray($templates));
    }

    return ($match_role_list || !makeArray($roles)) && ($match_template_list || !makeArray($templates));
}

/**
 * 欄を探す CSS セレクタ（行を動かす・隠す・名前や説明を変える部品で使う）。
 * TV は、入力欄の形（input・select・textarea）を決めつけずに name で探す。独自の TV（custom_tv）の形は
 * 「入力時の選択肢」の文字から推し量っているので、選択肢をファイルやコードで作る TV では外れることがあるため
 */
function mmFieldSelector($field)
{
    global $mm_fields;

    $fieldname = str_replace('\\', '', $mm_fields[$field]['fieldname']); // fieldname の \\[\\] は CSS のエスケープなので外す
    if (!empty($mm_fields[$field]['tv'])) {
        return sprintf('[name="%s"]', $fieldname);
    }
    return sprintf('%s[name="%s"]', $mm_fields[$field]['fieldtype'], $fieldname);
}

/**
 * リソースの設定のチェックボックスに値を入れる JS。保存に使う隠しの値と、見た目のチェックをそろえる
 * （change は起こさない。画面を開いた直後に未保存の扱いにしないため）
 *
 * @param string $column 隠しの値の name（hidemenu など。チェックボックスの name は、後ろに check が付く）
 * @param bool $value 隠しの値。hidemenu・donthit は、見た目のチェックと逆になる
 */
function mm_check_script($column, $value)
{
    $checked = in_array($column, ['hidemenu', 'donthit'], true) ? !$value : $value;
    return sprintf(
        'MM.setValue("input[name=%1$s]", "%2$d"); MM.setChecked("input[name=%1$scheck]", %3$s); ' . "\n",
        $column,
        $value,
        $checked ? 'true' : 'false'
    );
}

/**
 * 開き直す前の画面で利用者が変えた欄の name（MM.trackChanges() が送信に添えたもの）。開いた直後の画面では空
 *
 * @return string[]
 */
function mm_changed_fields()
{
    return array_values(array_filter(explode(',', (string)doc('mm_changed')), 'strlen'));
}

/**
 * 開き直す前の画面で利用者がその欄（$mm_fields のキー）を変えたか
 */
function mm_field_changed($field)
{
    global $mm_fields;

    // fieldname の \\[\\] は CSS のエスケープなので外す
    $name = str_replace('\\', '', $mm_fields[$field]['fieldname'] ?? '');
    return in_array($name, mm_changed_fields(), true);
}

// Makes a commas separated list into an array
function makeArray($csv)
{
    // If we've already been supplied an array, just return it
    if (is_array($csv)) {
        return $csv;
    }

    // Else if we have an empty string
    if (trim($csv) == '') {
        return [];
    }

    // Otherwise, turn it into an array
    $return = explode(',', $csv);
    foreach ($return as $i => $v) {
        $return[$i] = trim($v);
    }
    return $return;
}

// innerHTML（MM.html()）に入れる文字列の、JS の文字列リテラル（引用符付き）を返す
// 値は先に HTML のエスケープをする（既にある文字参照は二重にしない）。JS への埋め込みは js_literal() が行う
function mmHtmlLiteral($str)
{
    return js_literal(htmlentities((string)$str, ENT_QUOTES, config('modx_charset', 'utf-8'), false));
}

// HTML のエスケープをした、引用符の中に置ける JS の文字列（引用符なし）を返す。互換のため。新しいコードは mmHtmlLiteral() を使う
function jsSafe($str)
{
    return substr(mmHtmlLiteral($str), 1, -1);
}

// Does the specified template use the specified TVs?
// $tpl_id = Template ID (int)
// $tvs = TV names - either array or comma separated list
// $types = TV types - e.g. image
function tplUseTvs($tpl_id, $tvs = '', $types = '')
{

    // If it's a blank template, it can't have TVs
    if ($tpl_id == 0) {
        return false;
    }

    // Make the TVs and field types into an array
    $fields = makeArray($tvs);
    $types = makeArray($types);

    // Get the DB table names
    $from = ['[+prefix+]site_tmplvars tvs'];
    $from[] = 'LEFT JOIN [+prefix+]site_tmplvar_templates rel ON rel.tmplvarid = tvs.id';

    $where = [];
    if ($tpl_id) {
        $where[] = sprintf('rel.templateid=%d', (int)$tpl_id);
    }
    if ($fields) {
        $where[] = sprintf('tvs.name IN %s', makeSqlList($fields));
    }
    if ($types) {
        $where[] = sprintf('type IN %s', makeSqlList($types));
    }
    if ($where) {
        $where = implode(' AND ', $where);
    }

    // Do the SQL query
    $result = db()->select('id', $from, $where);

    if (!db()->count($result)) {
        return false;
    }
    return db()->makeArray($result);
}

// Create a MySQL-safe list from an array
function makeSqlList($arr)
{
    $arr = makeArray($arr);
    foreach ($arr as $k => $tv) {
        $arr[$k] = sprintf("'%s'", db()->escape($tv)); // Escape them for MySQL
    }
    return sprintf(' (%s) ', implode(',', $arr));
}

// Generates the code needed to include an external script file.
// $url is the URL of the external script
// $output_type is either js or html - depending on where the output is appearing
// 'js': OnDocFormRender のルールの実行中は URL を登録して空文字を返す（ルールより前に <script src> で読み込む）。
//       それ以外では <script> を head に足す素の JS を返す（非同期に読み込まれる）
function includeJs($url, $output_type = 'js')
{
    // サイト内の URL には版を付ける。重複の判定は版を付けた後の URL で行う（同じファイルは同じ版になる）
    $url = site_asset($url);
    if ($output_type === 'js') {
        if (mm_registerInclude('js', $url)) {
            return '';
        }
        return sprintf(
            'document.head.appendChild(Object.assign(document.createElement("script"), {src: %s}));' . "\n",
            js_literal($url)
        );
    }
    if ($output_type === 'html') {
        return sprintf('<script src="%s" type="text/javascript"></script>' . "\n", $url);
    }
    return '';
}

// Generates the code needed to include an external CSS file.
// $url is any URL
// $output_type is either js or html - depending on where the output is appearing
// 'js' の動きは includeJs() と同じ
function includeCss($url, $output_type = 'js')
{
    $url = site_asset($url);
    if ($output_type === 'js') {
        if (mm_registerInclude('css', $url)) {
            return '';
        }
        return sprintf(
            'document.head.appendChild(Object.assign(document.createElement("link"), {rel: "stylesheet", href: %s}));' . "\n",
            js_literal($url)
        );
    }
    if ($output_type === 'html') {
        return sprintf(
            '<link href="%s" rel="stylesheet" type="text/css" />' . "\n",
            $url);
    }
    return '';
}

// OnDocFormRender のルールの実行中なら URL を登録する（同じ URL は 1 回）。実行中でなければ false
// 登録先の $mm_includes は libs/OnDocFormRender.inc.php が用意して読む
function mm_registerInclude($type, $url)
{
    global $mm_includes;

    if (!is_array($mm_includes)) {
        return false;
    }
    if (!in_array($url, $mm_includes[$type], true)) {
        $mm_includes[$type][] = $url;
    }
    return true;
}

// Removed widgets
// Kept as no-op so that existing rules do not cause a fatal error.

// mm_ddGMap was removed because it loads the Google Maps API without an API key (#796).
// Use mm_widget_googlemap instead.
function mm_ddGMap($tvs = '', $roles = '', $templates = '', $w = 'auto', $h = '400', $hideField = true)
{
}
