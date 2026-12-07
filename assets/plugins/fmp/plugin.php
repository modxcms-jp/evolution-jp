<?php
include_once(MODX_BASE_PATH . 'assets/plugins/fmp/fmp.class.inc.php');
$forgot = new ForgotManagerPassword();
$forgot->run();
