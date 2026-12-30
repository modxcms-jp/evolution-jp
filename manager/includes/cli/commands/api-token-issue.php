<?php

require_once MODX_CORE_PATH . 'api_token.class.inc.php';

$usage = 'Usage: php evo.php api-token:issue --user=ID --name=NAME [--days=30|90|365|0]';
$userId = 0;
$name = '';
$days = EvoApiToken::DEFAULT_DAYS;

foreach ($args as $arg) {
    if (strpos($arg, '--user=') === 0) {
        $userId = to_intvar(substr($arg, strlen('--user=')));
        continue;
    }
    if (strpos($arg, '--name=') === 0) {
        $name = trim(substr($arg, strlen('--name=')));
        continue;
    }
    if (strpos($arg, '--days=') === 0) {
        $days = to_choicevar(substr($arg, strlen('--days=')), EvoApiToken::DAYS, null);
        continue;
    }

    cli_usage($usage);
}

if ($userId < 1 || $days === null) {
    cli_usage($usage);
}
if ($name === '' || mb_strlen($name, 'UTF-8') > EvoApiToken::NAME_MAX) {
    cli_err(sprintf('The name must be 1 to %d characters.', EvoApiToken::NAME_MAX));
    cli_usage($usage);
}

if (!EvoApiToken::tableReady()) {
    cli_err('The API token table does not exist. Run the updater (install/) first.');
    exit(1);
}

$user = evo()->getUserInfo($userId);
if (!$user) {
    cli_err("User not found: {$userId}");
    exit(1);
}
if ((int) (manager()->getMgrPermissions($user['role'])[EvoApiToken::PERMISSION] ?? 0) !== 1) {
    cli_err("The role of user {$userId} does not have the permission to issue API tokens.");
    exit(1);
}

$issued = EvoApiToken::issue($userId, $name, $days);
evo()->logEvent(0, 1, 'Issued an API token', 'API token', [
    'tokenId' => $issued['id'],
    'internalKey' => $userId,
    'name' => $name,
]);

cli_out($issued['token']);
cli_err('This token is shown only once. Keep it in a safe place.');
