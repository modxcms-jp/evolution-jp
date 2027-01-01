<?php
if (!isset($modx) || !evo()->isLoggedin()) {
    exit;
}
if (!evo()->hasPermission('web_access_permissions')) {
    alert()->setError(3);
    alert()->dumpError();
}

// web access group processor.
// figure out what the user wants to do...

// Get table names (alphabetical)
$tbl_documentgroup_names = evo()->getFullTableName('documentgroup_names');
$tbl_webgroup_access = evo()->getFullTableName('webgroup_access');

$updategroupaccess = false;
$operation = any_choicevar('operation', ['add_user_group', 'add_document_group', 'delete_user_group', 'delete_document_group', 'rename_user_group', 'rename_document_group', 'add_document_group_to_user_group', 'remove_document_group_from_user_group'], '');

switch ($operation) {
    case 'add_user_group' :
        $newgroup = post_strvar('newusergroup');
        refuseGroupName(manager()->groupNameError('webgroup_names', $newgroup));
        $f['name'] = db()->escape($newgroup);
        if (!$id = db()->insert($f, '[+prefix+]webgroup_names')) {
            exit('Failed to insert new group. Possible duplicate group name?');
        }

        // invoke OnWebCreateGroup event
        $tmp = [
            'groupid' => $id,
            'groupname' => $newgroup,
        ];
        evo()->invokeEvent('OnWebCreateGroup', $tmp);
        break;
    case 'add_document_group' :
        $newgroup = post_strvar('newdocgroup');
        refuseGroupName(manager()->groupNameError('documentgroup_names', $newgroup));
        $f['name'] = db()->escape($newgroup);
        if (!$id = db()->insert($f, $tbl_documentgroup_names)) {
            exit("Failed to insert new group. Possible duplicate group name?");
        }

        // invoke OnCreateDocGroup event
        $tmp = [
            'groupid' => $id,
            'groupname' => $newgroup,
        ];
        evo()->invokeEvent('OnCreateDocGroup', $tmp);
        break;
    case 'delete_user_group' :
        $updategroupaccess = true;
        $usergroup = get_intvar('user_group');
        if (empty($usergroup)) {
            exit("No user group name specified for deletion");
        } else {
            if (!$rs = db()->delete('[+prefix+]webgroup_names', "id='{$usergroup}'")) {
                exit('Unable to delete group. SQL failed.');
            }
            if (!$rs = db()->delete($tbl_webgroup_access, "webgroup='{$usergroup}'")) {
                exit('Unable to delete group from access table. SQL failed.');
            }
            if (!$rs = db()->delete('[+prefix+]web_groups', "webgroup='{$usergroup}'")) {
                exit('Unable to delete user-group links. SQL failed.');
            }
        }
        break;
    case 'delete_document_group' :
        $group = get_intvar('document_group');
        if (empty($group)) {
            exit("No document group name specified for deletion");
        } else {
            $denial = manager()->documentGroupDeleteDenial($group);
            if ($denial !== '') {
                exit($denial);
            }
            if (!manager()->deleteDocumentGroup($group)) {
                exit('Unable to delete document group. SQL failed.');
            }
        }
        break;
    case 'rename_user_group' :
        $newgroupname = post_strvar('newgroupname');
        $groupid = post_intvar('user_group');
        if (empty($groupid)) {
            exit("No group id specified");
        }
        refuseGroupName(manager()->groupNameError('webgroup_names', $newgroupname, $groupid));
        $f['name'] = db()->escape($newgroupname);
        if (!$rs = db()->update($f, '[+prefix+]webgroup_names', "id='{$groupid}'", '', 1)) {
            exit("Failed to update group name. Possible duplicate group name?");
        }
        break;
    case 'rename_document_group' :
        $newgroupname = post_strvar('newgroupname');
        $groupid = post_intvar('document_group');
        if (empty($groupid)) {
            exit("No group id specified");
        }
        refuseGroupName(manager()->groupNameError('documentgroup_names', $newgroupname, $groupid));
        $f['name'] = db()->escape($newgroupname);
        if (!$rs = db()->update($f, $tbl_documentgroup_names, "id='{$groupid}'", '', 1)) {
            exit("Failed to update group name. Possible duplicate group name?");
        }
        break;
    case 'add_document_group_to_user_group' :
        $updategroupaccess = true;
        $usergroup = post_intvar('user_group');
        $docgroup = post_intvar('document_group');
        if (empty($usergroup) || empty($docgroup)) {
            exit("No user group or document group specified for linking");
        }
        $where = "webgroup='{$usergroup}' AND documentgroup='{$docgroup}'";
        $total = db()->getValue(db()->select('count(*)', $tbl_webgroup_access, $where));
        if ($total <= 0) {
            $f['webgroup'] = $usergroup;
            $f['documentgroup'] = $docgroup;
            if (!$rs = db()->insert($f, $tbl_webgroup_access)) {
                exit("Failed to link document group to user group");
            }
        }
        break;
    case 'remove_document_group_from_user_group' :
        $updategroupaccess = true;
        $coupling = get_intvar('coupling');
        if (empty($coupling)) {
            exit("No coupling specified for removal");
        }
        if (!$rs = db()->delete($tbl_webgroup_access, "id='{$coupling}'")) {
            exit("Failed to remove document group from user group");
        }
        break;
    default :
        exit("No operation set in request.");
}

// secure web documents - flag as private
if ($updategroupaccess == true) {
    include(MODX_CORE_PATH . 'secure_web_documents.inc.php');
    secureWebDocument();

    // Update the private group column
    $sql = 'UPDATE ' . $tbl_documentgroup_names . ' AS dgn ' .
        'LEFT JOIN ' . $tbl_webgroup_access . ' AS wga ON wga.documentgroup = dgn.id ' .
        'SET dgn.private_webgroup = (wga.webgroup IS NOT NULL)';
    $rs = db()->query($sql);

    // ページキャッシュは文書の privateweb ごと残るので、印が変わったら消す（管理側の印は公開側の判定に使わない）
    evo()->clearCache(['target' => 'pagecache']);
}

header('Location: index.php?a=91');

// 使えない名前なら、理由を知らせてグループの画面に戻す
function refuseGroupName(string $error): void
{
    if ($error !== '') {
        evo()->webAlertAndQuit($error, 'index.php?a=91');
    }
}
