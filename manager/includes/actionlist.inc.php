<?php
if (!defined('IN_MANAGER_MODE') || IN_MANAGER_MODE != 'true') {
    exit();
}

require_once __DIR__ . '/manager_actions.class.inc.php';

$GLOBALS['action_list'] = EvoManagerActions::names();

function getAction($actionId, $itemid = '')
{
    global $action_list;

    $tpl = $action_list[$actionId] ?? '';
    if (!$tpl) {
        return 'Idle (unknown)';
    }

    $ret = sprintf($action_list[$actionId], $itemid);

    return $ret;
}
