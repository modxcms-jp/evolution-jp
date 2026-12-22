<?php
define('MODX_BASE_PATH', str_replace('\\', '/', __DIR__) . '/');
define('MODX_CACHE_PATH', MODX_BASE_PATH . 'temp/cache/');
if (!is_writable(MODX_BASE_PATH . 'temp/')) {
    $message = 'Error: ' . MODX_BASE_PATH . 'temp/ is not writable.';
    if (PHP_SAPI === 'cli') {
        fwrite(STDERR, $message . PHP_EOL);
        exit(1);
    }
    die($message);
}
// php evo.php install は、実行するユーザーを確かめてから自分で作る（EvoInstallPreflight::prepareDirectories()）。
// 起動で作ると、持ち主と違うユーザー（root など）で動かしたときに、ウェブサーバーが書けないディレクトリが残る
if (!is_dir(MODX_CACHE_PATH) && !defined('EVO_CLI_INSTALL')) {
    mkdir(MODX_CACHE_PATH);
}
