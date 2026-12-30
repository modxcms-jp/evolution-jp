<?php

require_once MODX_CORE_PATH . 'document_revision.class.inc.php';

$usage = 'Usage: php evo.php revision:show <revision ID> [--json]';
$id = 0;
$json = false;

foreach ($args as $arg) {
    if ($arg === '--json') {
        $json = true;
    } elseif (!$id && ctype_digit($arg)) {
        $id = (int) $arg;
    } else {
        cli_usage($usage);
    }
}

if ($id < 1) {
    cli_usage($usage);
}

$revision = EvoRevisionStore::find($id);
if (!$revision || $revision['type'] !== EvoDocumentRevision::TYPE) {
    cli_err("Revision not found: {$id}");
    exit(1);
}

$content = EvoRevisionStore::decode($revision['content']);
if ($json) {
    cli_out(json_encode(['content' => $content] + $revision, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES));
    exit(0);
}

cli_out(sprintf('Revision: %d', $id));
cli_out(sprintf('Document: %d', $revision['target_id']));
cli_out(sprintf('Recorded: %s', date('Y-m-d H:i:s', (int) $revision['createdon'])));
cli_out(sprintf('Source: %s', $revision['source']));
cli_out(sprintf('Template: %d', $content['template']));
$values = $content['fields'];
foreach ($content['tmplvars'] as $tmplvarId => $value) {
    $values['tv' . $tmplvarId] = $value ?? '(default)';
}
foreach ($values as $name => $value) {
    cli_out("--- {$name}");
    // 改行とタブは残す
    cli_out(implode("\n", array_map(static function (string $line) {
        return implode("\t", array_map('cli_printable', explode("\t", $line)));
    }, preg_split('/\r\n?|\n/', $value))));
}
