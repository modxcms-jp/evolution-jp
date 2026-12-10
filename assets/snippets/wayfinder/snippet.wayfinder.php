<?php
/**
 * Wayfinder
 *
 * Template-driven menu builder: lists the documents under &startId as a nested menu.
 *
 * @author Kyle Jaebker, Ryan Thrash and others
 */
if (!defined('MODX_BASE_PATH')) {
    die('What are you doing? Get out of here!');
}

// 引数の既定値は manifest.json の default が渡す。渡っていなければ、manifest.json に結びつかない行から読んでいる
if (!array_key_exists('sortBy', (array) event()->params)) {
    evo()->logEvent(
        0,
        3,
        '同梱の Wayfinder の既定値が渡っていません。manifest_path の無い行から同梱のファイルを読んでいるか、runSnippet() を通さずに呼んでいます。evo()->runSnippet(\'Wayfinder\', $params) で呼んでください。',
        'Wayfinder'
    );
    return '';
}

$wf_base_path = str_replace('\\', '/', __DIR__) . '/';
$conf_path = $wf_base_path . 'configs/';

include_once $wf_base_path . 'wayfinder.inc.php';

if (!class_exists('Wayfinder')) {
    return 'error: Wayfinder class not found';
}

if (is_file($conf_path . 'default.config.php')) {
    logDeprecated(
        'Wayfinder configs/default.config.php',
        "configs/default.config.php は読まなくなりました（{$conf_path}default.config.php）。サイトの既定値は要素の「プロパティ」タブに移し、このファイルを消してください。"
    );
}

// プリセット（&config）: 引数の値の配列を返す PHP。配布の既定値・サイトの既定値より強く、呼び出しの引数より弱い
if (isset($config) && trim($config) !== '') {
    $config = ltrim(trim($config), '/');
    if (strpos($config, '@CHUNK') === 0) {
        logDeprecated(
            'Wayfinder &config=@CHUNK',
            'Wayfinder の &config=@CHUNK は廃止しました。チャンクの PHP は実行しません。引数の値の配列を返す PHP のファイルに移し、&config=@FILE サイトのルートからのパス で指定してください。'
        );
    } elseif ($config === 'default') {
        logDeprecated(
            'Wayfinder &config=default',
            'Wayfinder の &config=default は廃止しました。プリセットなしで続けます。スニペットの呼び出しから &config=default を外してください。'
        );
    } else {
        // 名前から組み立てたパスは configs/ の下にあるときだけ、サイトのルートからの指定は
        // 本体のバインドと同じ判定を通ったときだけ読む（PHP として読み込むので .php だけ）
        if (strpos($config, '@FILE') === 0) {
            $config_path = evo()->resolveBindFilePath(MODX_BASE_PATH . trim(substr($config, 6)));
        } else {
            $config_path = evo()->resolveFileUnderDir($conf_path . $config . '.config.php', $conf_path);
        }
        if ($config_path && evo()->getExtention($config_path) !== '.php') {
            $config_path = false;
        }
        // 関数の中で読み込む（プリセットからスニペットの変数は見えない）
        $config_preset = $config_path
            ? (static function (string $__file) {
                return include $__file;
            })($config_path)
            : null;
        if (!is_array($config_preset)) {
            if ($config_path) {
                $config_hint = '引数の値の配列を返す PHP（return [\'level\' => 1];）にしてください。';
            } elseif (strpos($config, '@FILE') !== 0 && substr($config, -11) === '.config.php') {
                $config_hint = 'ファイル名ではなく、&config=breadcrumb のように名前だけで指定してください。';
            } else {
                $config_hint = 'configs/ の下の 名前.config.php の名前（&config=breadcrumb）か、@FILE サイトのルートからのパス（.php）で指定してください。';
            }
            evo()->logEvent(0, 3, "Wayfinder のプリセット（&config={$config}）を読めません。{$config_hint}", 'Wayfinder');
            return sprintf('# %s # Wayfinder &config error', hsc($config));
        }
        // 呼び出しに書いた引数はプリセットに勝つ
        $config_preset = array_diff_key(array_filter($config_preset, 'is_string', ARRAY_FILTER_USE_KEY), event()->callParams);
        extract($config_preset);
        foreach ($config_preset as $config_key => $config_value) {
            event()->setParam($config_key, $config_value);
        }
        unset($config_preset, $config_path, $config_hint, $config_key, $config_value);
    }
}

$wf = new Wayfinder();

if (isset($debug)) {
    evo()->logEvent(
        0,
        2,
        'Wayfinder の &debug は廃止しました。スニペットの呼び出しから &debug を外してください。',
        'Wayfinder'
    );
}

if (!isset($startId)) {
    $startId = evo()->documentIdentifier;
} elseif (stripos($startId, 'p') === 0) {
    $startId = $wf->getParentID(evo()->documentIdentifier);
} elseif (stripos($startId, 'i') === 0) {
    $startId = $wf->getIndexID(evo()->documentIdentifier);
} elseif (!preg_match('@^[0-9]+$@', $startId)) {
    // show the error here only; do not stop the whole page
    return sprintf('# %s # Wayfinder &startId error', hsc($startId));
}

$wf->_config = [
    'id' => $startId,
    'level' => $level,
    'includeDocs' => $includeDocs ?? 0,
    'excludeDocs' => $excludeDocs ?? 0,
    'where' => $where ?? '',
    'ph' => $ph ?? false,
    'ignoreHidden' => $ignoreHidden,
    'hideSubMenus' => $hideSubMenus,
    'useWeblinkUrl' => $useWeblinkUrl,
    // false: /about.html のようにルート相対で出す。true: サイトの URL から出す
    'fullLink' => $fullLink,
    // パンくずなどの区切り。[+delim+] に入る
    'delim' => $delim,
    'nl' => isset($removeNewLines) ? '' : "\n",
    // sortBy: 列をカンマ区切りで並べる。列ごとに向きを書ける（例: menuindex DESC, pagetitle）
    // sortOrder: 向きを書かない列の向き。同じ値どうしは最後に id の小さい順
    'sortOrder' => strtoupper($sortOrder),
    'sortBy' => $sortBy,
    'limit' => $limit,
    'cssTpl' => $cssTpl ?? false,
    'jsTpl' => $jsTpl ?? false,
    'rowIdPrefix' => $rowIdPrefix ?? false,
    'textOfLinks' => $textOfLinks,
    'titleOfLinks' => $titleOfLinks,
    'displayStart' => $displayStart,
    'showPrivate' => $showPrivate,
    'entityEncode' => $entityEncode,
    // for local references - use original document fields separated by comma (useful for set active if it is current, titles, link attr, etc)
    'useReferenced' => $useReferenced,
    'hereId' => isset($hereId) ? (int)$hereId : evo()->documentIdentifier
];

$wf->_css = [
    'first' => $firstClass ?? '',
    'last' => $lastClass,
    'here' => $hereClass,
    'parent' => $parentClass ?? '',
    'row' => $rowClass ?? '',
    'outer' => $outerClass ?? '',
    'inner' => $innerClass ?? '',
    'outerLevel' => $outerLevelClass ?? '',
    'level' => $levelClass ?? '',
    'self' => $selfClass ?? '',
    'weblink' => $webLinkClass ?? '',
];

$wf->_templates = [
    'outerTpl' => $outerTpl ?? '',
    'rowTpl' => $rowTpl ?? '',
    'parentRowTpl' => $parentRowTpl ?? '',
    'parentRowHereTpl' => $parentRowHereTpl ?? '',
    'hereTpl' => $hereTpl ?? '',
    'innerTpl' => $innerTpl ?? '',
    'innerRowTpl' => $innerRowTpl ?? '',
    'innerHereTpl' => $innerHereTpl ?? '',
    'activeParentRowTpl' => $activeParentRowTpl ?? '',
    'categoryFoldersTpl' => $categoryFoldersTpl ?? '',
    'startItemTpl' => $startItemTpl ?? '',
    'lastRowTpl' => $lastRowTpl ?? '',
];

$output = $wf->run();

if ($wf->_config['ph']) {
    evo()->setPlaceholder($wf->_config['ph'], $output);
    return;
}

return $output;
