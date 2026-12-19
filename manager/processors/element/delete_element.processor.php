<?php
if (!isset($modx) || !evo()->isLoggedin()) {
    exit;
}

require_once MODX_CORE_PATH . 'element_list.class.inc.php';

$type = EvoElementTypes::typeByAction('delete', manager()->action);
$def = EvoElementTypes::get($type);
if (!$def) {
    exit;
}

if (!evo()->hasPermission($def['permissions']['delete'])) {
    alert()->setError(3);
    alert()->dumpError();
}

$id = get_intvar('id');
if (!$id) {
    alert()->setError(2);
    alert()->dumpError();
}

if (!manager()->deleteElement($type, $id)) {
    exit("Something went wrong while trying to delete the {$def['label']}...");
}

evo()->clearCache();
header('Location: ' . EvoElementList::returnUrl($type));
