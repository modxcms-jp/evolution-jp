<?php

// 配布物の直下に置くので、ブラウザから開かれたときは何もせずに終える
if (PHP_SAPI !== 'cli') {
    exit('CLI only.');
}

define('EVO_CLI', true);
define('EVO_CLI_START', microtime(true));
define('MODX_API_MODE', true);

$bootstrap = __DIR__ . '/manager/includes/cli/bootstrap.php';
if (!is_file($bootstrap)) {
    fwrite(STDERR, "CLI bootstrap not found: {$bootstrap}\n");
    exit(1);
}

$command = $argv[1] ?? 'help';
$args = array_slice($argv, 2);

// install は、起動で DB につながず設定も読まない（config.inc.php が無い・DB につながらないサイトでも、状態を説明して止まれるように）。
// 接続はコマンドが自分で行う
if ($command === 'install') {
    define('EVO_CLI_INSTALL', true);
}

require $bootstrap;

$commandFile = EVO_CLI_COMMANDS_PATH . str_replace(':', '-', $command) . '.php';
if (is_file($commandFile)) {
    require $commandFile;
    exit(0);
}

fwrite(STDERR, "Unknown command: {$command}\n");
$helpFile = EVO_CLI_COMMANDS_PATH . 'help.php';
if (is_file($helpFile)) {
    require $helpFile;
}
exit(1);
