<?php

$commands = [];
$files = glob(EVO_CLI_COMMANDS_PATH . '*.php');
if (is_array($files)) {
    foreach ($files as $file) {
        $name = basename($file, '.php');
        // グループ名に - を含むコマンドは、区切りの位置をここに書く
        $commands[] = strpos($name, 'api-token-') === 0
            ? 'api-token:' . substr($name, strlen('api-token-'))
            : str_replace('-', ':', $name);
    }
}

sort($commands);

echo "Usage:\n";
echo "  php evo.php <command> [args]\n\n";

echo "Commands:\n";
foreach ($commands as $name) {
    echo "  {$name}\n";
}
