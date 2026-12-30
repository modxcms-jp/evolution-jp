<?php

require_once MODX_CORE_PATH . 'document_revision.class.inc.php';

$usage = 'Usage: php evo.php revision:list <document ID> [--json]';
$docid = 0;
$json = false;

foreach ($args as $arg) {
    if ($arg === '--json') {
        $json = true;
    } elseif (!$docid && ctype_digit($arg)) {
        $docid = (int) $arg;
    } else {
        cli_usage($usage);
    }
}

if ($docid < 1) {
    cli_usage($usage);
}

$rows = EvoRevisionStore::all(EvoDocumentRevision::TYPE, $docid);
if (!$rows && !$json) {
    cli_out('(no revisions)');
    exit(0);
}

$usernames = array_column(db()->table('manager_users')->get(['id', 'username']), 'username', 'id');
$read = static function (array $row): array {
    return EvoRevisionStore::decode(EvoRevisionStore::find((int) $row['id'])['content']);
};

if (!$json) {
    cli_out('ID  Recorded  Source  User  Changed');
}
// 中身は大きいので、隣の 1 件とだけ比べる
$content = $rows ? $read($rows[0]) : [];
foreach ($rows as $i => $row) {
    $older = isset($rows[$i + 1]) ? $read($rows[$i + 1]) : null;
    $changes = $older === null ? [] : EvoDocumentRevision::changes($older, $content);
    $content = $older;
    if ($json) {
        cli_out(json_encode($row + ['changes' => $changes], JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES));
        continue;
    }
    $userId = (int) $row['createdby'];
    cli_out(sprintf(
        '%d  %s  %s  %s  %s',
        (int) $row['id'],
        date('Y-m-d H:i:s', (int) $row['createdon']),
        $row['source'] . ($row['restored_from'] ? " (from {$row['restored_from']})" : ''),
        $userId ? cli_printable($usernames[$userId] ?? '-') . " (id {$userId})" : '-',
        implode(',', $changes) ?: '-'
    ));
}
