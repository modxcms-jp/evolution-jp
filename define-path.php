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
if (!is_dir(MODX_CACHE_PATH)) {
    mkdir(MODX_CACHE_PATH);
}
