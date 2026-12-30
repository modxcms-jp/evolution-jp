<?php

require_once MODX_CORE_PATH . 'api_token.class.inc.php';

$usage = 'Usage: php evo.php api-token:list [--user=ID]';
$userId = null;

foreach ($args as $arg) {
    if (strpos($arg, '--user=') === 0) {
        $userId = to_intvar(substr($arg, strlen('--user=')));
        if ($userId < 1) {
            cli_usage($usage);
        }
        continue;
    }

    cli_usage($usage);
}

if (!EvoApiToken::tableReady()) {
    cli_err('The API token table does not exist. Run the updater (install/) first.');
    exit(1);
}

$rows = EvoApiToken::rows($userId);
if (!$rows) {
    cli_out('(no API tokens)');
    exit(0);
}

$usernames = array_column(db()->table('manager_users')->get(['id', 'username']), 'username', 'id');

$date = static function ($value, string $zero) {
    return (int) $value === 0 ? $zero : date('Y-m-d H:i:s', (int) $value);
};

cli_out('ID  User  Name  Created  Last used  Expires');
foreach ($rows as $row) {
    $expiresAt = (int) $row['expires_at'];
    cli_out(sprintf(
        '%d  %s (id %d)  %s  %s  %s  %s',
        (int) $row['id'],
        cli_printable($usernames[$row['internalKey']] ?? '-'),
        (int) $row['internalKey'],
        cli_printable($row['name']),
        $date($row['created_at'], '-'),
        $date($row['last_used_at'], '-'),
        $date($expiresAt, 'never') . ($expiresAt !== 0 && $expiresAt <= request_time() ? ' (expired)' : '')
    ));
}
