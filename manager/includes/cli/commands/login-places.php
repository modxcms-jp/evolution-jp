<?php

require_once MODX_CORE_PATH . 'login_log.class.inc.php';

$usage = 'Usage: php evo.php login:places --user=ID [--limit=N]';
$userId = 0;
$limit = EvoLoginLog::PLACES_LIMIT;

foreach ($args as $arg) {
    if (strpos($arg, '--user=') === 0) {
        $userId = (int) substr($arg, strlen('--user='));
        continue;
    }
    if (strpos($arg, '--limit=') === 0) {
        $limit = max(1, min(1000, (int) substr($arg, strlen('--limit='))));
        continue;
    }

    cli_usage($usage);
}

if ($userId < 1) {
    cli_usage($usage);
}

if (!EvoLoginLog::tableReady()) {
    cli_err('The login history table does not exist. Run the updater (install/) first.');
    exit(1);
}

$places = EvoLoginLog::places($userId, $limit);
if (!$places) {
    cli_out('(no successful logins)');
    exit(0);
}

cli_out(sprintf('%-45s  %-19s  %-19s  %s', 'IP', 'First', 'Last', 'Count'));
foreach ($places as $place) {
    cli_out(sprintf(
        '%-45s  %-19s  %-19s  %d',
        $place['ip'] !== '' ? $place['ip'] : '-',
        date('Y-m-d H:i:s', (int) $place['first_at']),
        date('Y-m-d H:i:s', (int) $place['last_at']),
        (int) $place['total']
    ));
}
