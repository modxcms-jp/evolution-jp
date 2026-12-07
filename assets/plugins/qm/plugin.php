<?php
$version = '1.5.7';

// In manager
if (!isset($_SESSION['mgrValidated'])) {
	return;
}

include_once(config('base_path').'assets/plugins/qm/qm.inc.php');
$modx->event->params['version'] = $version;
$qm = new Qm($modx, $modx->event->params);
$qm->run();
