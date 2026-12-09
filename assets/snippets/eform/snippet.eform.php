<?php
/**
 * eForm スニペットの処理（snippet.php から読み込まれる）
 */

# Set Snippet Paths
$snip_dir = isset($snip_dir) && preg_match('/^[\w\-]+$/', (string) $snip_dir) ? $snip_dir : 'eform';
$snipPath = base_path() . "assets/snippets/{$snip_dir}/";

if (evo()->isBackend()) return ''; // don't go any further when inside manager

// 引数の既定値は manifest.json の default が渡す。渡っていなければ、manifest.json に結びつかない行から読んでいる
if (!array_key_exists('formid', (array) event()->params)) {
    evo()->logEvent(
        0,
        3,
        '同梱の eForm の既定値が渡っていません。manifest_path の無い行から同梱のファイルを読んでいるか、runSnippet() を通さずに呼んでいます。evo()->runSnippet(\'eForm\', $params) で呼んでください。',
        'eForm'
    );
    return '';
}

// manifest.json の version とそろえる
$version = '1.5.1';
include("{$snipPath}eform.inc.php");

$output = eForm(evo(), $params);

return $output;
