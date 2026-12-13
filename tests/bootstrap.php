<?php

// 単体テスト用。グローバルの状態を持たないファイルだけを読む。$modx は作らず、DB にも触れない。
// DB・$modx を使うものはここで読まない（assets/docs/testing.md）
error_reporting(E_ALL);

require_once __DIR__ . '/../vendor/autoload.php';

$includes = __DIR__ . '/../manager/includes/';
require_once $includes . 'helpers.php';
require_once $includes . 'password_policy.class.inc.php';
require_once $includes . 'json_schema_lite.class.inc.php';
require_once $includes . 'element_manifest.class.inc.php';
require_once $includes . 'htaccess.class.inc.php';
