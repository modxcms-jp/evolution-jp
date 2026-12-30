<?php

require_once MODX_CORE_PATH . 'api_token.class.inc.php';

$usage = 'Usage: php evo.php api-token:revoke --id=ID';
$id = 0;

foreach ($args as $arg) {
    if (strpos($arg, '--id=') === 0) {
        $id = to_intvar(substr($arg, strlen('--id=')));
        continue;
    }

    cli_usage($usage);
}

if ($id < 1) {
    cli_usage($usage);
}

if (!EvoApiToken::tableReady()) {
    cli_err('The API token table does not exist. Run the updater (install/) first.');
    exit(1);
}

$row = array_column(EvoApiToken::rows(), null, 'id')[$id] ?? null;
if (!$row || !EvoApiToken::revoke($id)) {
    cli_err("API token not found: {$id}");
    exit(1);
}
evo()->logEvent(0, 1, 'Revoked an API token', 'API token', [
    'tokenId' => $id,
    'internalKey' => (int) $row['internalKey'],
    'name' => $row['name'],
]);
cli_out("Revoked the API token: {$id}");
