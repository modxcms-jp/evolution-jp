<?php
/**
 * Command: config:check
 * Description: ダッシュボードに出る設定の警告（EvoConfigCheck）を、文字で一覧にする。警告があれば終了コード 1
 */

require_once MODX_CORE_PATH . 'config_check.inc.php';

if ($args) {
    cli_usage('Usage: php evo.php config:check');
}

evo()->getSettings();
$warnings = (new EvoConfigCheck(true))->warnings();
$toText = static function (string $html): string {
    $text = strip_tags(preg_replace('@<br\s*/?>|</(?:p|li|div)>@i', "\n", $html));
    $lines = array_filter(array_map('trim', explode("\n", html_entity_decode($text, ENT_QUOTES, 'UTF-8'))), 'strlen');
    return implode("\n       ", $lines);
};
foreach ($warnings as $warning) {
    cli_out('[WARN] ' . $toText($warning['title']));
    cli_out('       ' . $toText($warning['message']));
}
foreach (EvoConfigCheck::skippedInCli() as $title) {
    cli_out('[SKIP] ' . $toText($title));
}
cli_out(sprintf('%d warning(s)', count($warnings)));
exit($warnings ? 1 : 0);
