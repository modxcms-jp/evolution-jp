<?php

require_once MODX_CORE_PATH . 'document_revision.class.inc.php';

$usage = 'Usage: php evo.php revision:restore <revision ID> [--fields=pagetitle,content,tv12]';
$id = 0;
$fields = null;

foreach ($args as $arg) {
    if (strpos($arg, '--fields=') === 0) {
        $fields = array_values(array_filter(array_map('trim', explode(',', substr($arg, strlen('--fields='))))));
        if (!$fields) {
            cli_usage($usage);
        }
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
$current = $revision && $revision['type'] === EvoDocumentRevision::TYPE ? EvoDocumentContent::read((int) $revision['target_id']) : null;
if ($current === null) {
    cli_err("Revision not found: {$id}");
    exit(1);
}

$restorable = EvoDocumentRevision::restorableKeys((int) $revision['target_id'], EvoRevisionStore::decode($revision['content']), $current);
if (!$restorable) {
    cli_out('Nothing to restore: the document already has this content.');
    exit(0);
}
$fields = $fields ?? $restorable;
$invalid = array_diff($fields, $restorable);
if ($invalid) {
    cli_err('Not restorable: ' . implode(',', $invalid) . ' (restorable: ' . implode(',', $restorable) . ')');
    exit(1);
}

$reason = EvoDocumentRevision::restore($id, $fields, EvoDocumentRevision::hash($current), 0);
if ($reason) {
    cli_err($reason['message']);
    exit(1);
}
cli_out(sprintf('Restored document %d from revision %d: %s', $revision['target_id'], $id, implode(',', $fields)));
