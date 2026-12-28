<?php
if (!isset($modx) || !evo()->isLoggedin()) exit;

function iconElements()
{
    global $modx;

    if (!manager_is_dashboard_action()) return;
    // 開ける一覧の画面（種類ごとの一覧とエレメント一覧）のアイコンを並べる
    require_once MODX_CORE_PATH . 'element_list.class.inc.php';
    $icons = '';
    foreach (EvoElementList::entrances() as $entrance) {
        $icons .= sprintf(
            '<span class="dashboard-button"><a class="dashboard-link" href="%s"><img src="%s" alt="" />%s</a></span>' . "\n",
            hsc($entrance['url']),
            hsc($entrance['icon']),
            hsc($entrance['title'])
        );
    }
    if ($icons !== '') {
        $modx->setPlaceholder('iconElements', $icons);
    }
}

function iconNewDoc()
{
    global $modx;

    if (!manager_is_dashboard_action()) return;
    if (manager()->canCreateDocumentUnder(0)) {
        $ph['imgsrc'] = manager_style_image_file('icons/large/newdoc.svg');
        $ph['action'] = 'index.php?a=4';
        $ph['title'] = lang('new_resource');
        $modx->setPlaceholder('iconNewDoc', $modx->parseText(icontpl(), $ph));
    }
}

function iconSettings()
{
    global $modx;

    if (!manager_is_dashboard_action()) return;
    if (evo()->hasPermission('settings')) {
        $ph['imgsrc'] = manager_style_image_file('icons/large/settings.svg');
        $ph['action'] = 'index.php?a=17';
        $ph['title'] = lang('system_settings');
        $modx->setPlaceholder('iconSettings', $modx->parseText(icontpl(), $ph));
    }
}

function iconResources()
{
    global $modx;

    if (!manager_is_dashboard_action()) return;
    if (evo()->hasPermission('view_document')) {
        $ph['imgsrc'] = manager_style_image_file('icons/large/resources.svg');
        $ph['action'] = 'index.php?a=120';
        $ph['title'] = lang('view_child_resources_in_container');
        $modx->setPlaceholder('iconResources', $modx->parseText(icontpl(), $ph));
    }
}

function iconHelp()
{
    global $modx;

    if (!manager_is_dashboard_action()) return;
    if (evo()->hasPermission('help')) {
        $ph['imgsrc'] = manager_style_image_file('icons/large/help.svg');
        $ph['action'] = 'index.php?a=9';
        $ph['title'] = lang('help');
        $modx->setPlaceholder('iconHelp', $modx->parseText(icontpl(), $ph));
    }
}

function iconFileManager()
{
    global $modx;

    if (!manager_is_dashboard_action()) return;
    if (evo()->hasPermission('file_manager')) {
        $ph['imgsrc'] = manager_style_image_file('icons/large/files.svg');
        $ph['action'] = 'index.php?a=31';
        $ph['title'] = lang('file_manager');
        $modx->setPlaceholder('iconFileManager', $modx->parseText(icontpl(), $ph));
    }
}

function iconEventLog()
{
    global $modx;

    if (!manager_is_dashboard_action()) return;
    if (evo()->hasPermission('view_eventlog')) {
        $ph['imgsrc'] = manager_style_image_file('icons/large/log.svg');
        $ph['action'] = 'index.php?a=114';
        $ph['title'] = lang('eventlog');
        $modx->setPlaceholder('iconEventLog', $modx->parseText(icontpl(), $ph));
    }
}

function iconSysInfo()
{
    global $modx;

    if (!manager_is_dashboard_action()) return;
    if (evo()->hasPermission('logs')) {
        $ph['imgsrc'] = manager_style_image_file('icons/large/info.svg');
        $ph['action'] = 'index.php?a=53';
        $ph['title'] = lang('system_info');
        $modx->setPlaceholder('iconSysInfo', $modx->parseText(icontpl(), $ph));
    }
}

function iconSearch()
{
    global $modx;

    if (!manager_is_dashboard_action()) return;
    if (!manager()->canOpenRoute(71)) return;
    $ph['imgsrc'] = manager_style_image_file('icons/large/search.svg');
    $ph['action'] = 'index.php?a=71';
    $ph['title'] = lang('search_resource');
    $modx->setPlaceholder('iconSearch', $modx->parseText(icontpl(), $ph));
}

function tabYourInfo()
{
    global $modx, $_lang;

    if (!manager_is_dashboard_action()) return;

    $ph = $_lang;

    if (sessionv('mgrLastlogin')) {
        $Lastlogin = $modx->toDateFormat(sessionv('mgrLastlogin', 0));
    } else {
        $Lastlogin = '-';
    }

    $ph['UserName'] = hsc($modx->getLoginUserName());
    $ph['name'] = hsc(sessionv('mgrPermissions.name'));
    $ph['Lastlogin'] = $Lastlogin;
    $ph['Logincount'] = sessionv('mgrLogincount', 0) + 1;


    $tpl = <<< TPL
<p>[+yourinfo_message+]</p>
<table border="0" cellspacing="0" cellpadding="0">
  <tr>
    <td width="150">[+yourinfo_username+]</td>
    <td width="20">&nbsp;</td>
    <td><b>[+UserName+]</b></td>
  </tr>
  <tr>
    <td>[+yourinfo_role+]</td>
    <td>&nbsp;</td>
    <td><b>[+name+]</b></td>
  </tr>
  <tr>
    <td>[+yourinfo_previous_login+]</td>
    <td>&nbsp;</td>
    <td><b>[+Lastlogin+]</b></td>
  </tr>
  <tr>
    <td>[+yourinfo_total_logins+]</td>
    <td>&nbsp;</td>
    <td><b>[+Logincount+]</b></td>
  </tr>
</table>
TPL;
    $user_info = $modx->parseText($tpl, $ph);

    // recent document info
    $uid = evo()->getLoginUserID();
    $field = 'id, pagetitle, description, editedon, editedby';
    $tbl_site_content = evo()->getFullTableName('site_content');
    $where = "deleted=0 AND editedby='{$uid}'";
    $rs = db()->select($field, $tbl_site_content, $where, 'editedon DESC', 10);

    $recent_info = lang("activity_message") . '<br /><br /><ul>';

    if (db()->count($rs) < 1) {
        $recent_info .= '<li>' . lang('no_activity_message') . '</li>';
    } else {
        $tpl = '<li><b>[+editedon+]</b> - [[+id+]] <a href="index.php?a=3&amp;id=[+id+]">[+pagetitle+]</a>[+description+]</li>';
        while ($row = db()->getRow($rs)) {
            $row['editedon'] = $modx->toDateFormat($row['editedon']);
            $row['pagetitle'] = hsc_for_tpl($row['pagetitle']);
            if ($row['description'] != '') {
                $row['description'] = ' - ' . hsc_for_tpl($row['description']);
            }
            $recent_info .= $modx->parseText($tpl, $row);
        }
    }
    $recent_info .= '</ul>';

    $modx->setPlaceholder('recent_docs', lang('recent_docs'));
    $ph['UserInfo'] = $user_info;
    $ph['RecentInfo'] = $recent_info;

    $tpl = <<< TPL
<div class="tab-page" id="tabYour">
	<h2 class="tab">[+yourinfo_title+]</h2>
    <script type="text/javascript">tpPane.addTabPage( document.getElementById( "tabYour" ) );</script>
	<div class="sectionHeader">[+activity_title+]</div>
	<div class="sectionBody">[+RecentInfo+]</div>
	<div class="sectionHeader">[+yourinfo_title+]</div>
	<div class="sectionBody">[+UserInfo+]</div>
</div>
TPL;
    $tabYourInfo = $modx->parseText($tpl, $ph);
    $modx->setPlaceholder('tabYourInfo', $tabYourInfo);
}

function tabOnlineUser()
{
    global $modx, $_lang;

    if (!manager_is_dashboard_action()) return;
    $ph = $_lang;
    $timetocheck = (time() - (60 * 20));

    include_once(config('core_path') . 'actionlist.inc.php');
    $rs = db()->select('*', '[+prefix+]active_users', "lasthit>'{$timetocheck}'", 'username ASC');
    $total = db()->count($rs);
    if ($total == 1) {
        $ph['OnlineInfo'] = $modx->parseText('<p>[+no_active_users_found+]</p>', $ph);
    } else {
        $tr = [];
        while ($row = db()->getRow($rs)) {
            $currentaction = getAction($row['action'], $row['id']);
            $webicon = ($row['internalKey'] < 0) ? '<img src="' . manager_style_image_file('tree/link.svg') . '" alt="Web user" />' : '';
            $tr[] = sprintf(
                "<tr><td><b>%s</b></td><td>%s&nbsp;%d</td><td>%s</td><td>%s</td><td>%s</td></tr>",
                hsc($row['username']),
                $webicon,
                abs($row['internalKey']),
                $row['ip'],
                date('H:i:s', $row['lasthit']),
                $currentaction
            );
        }
        if (!empty($tr)) $ph['userlist'] = implode("\n", $tr);
        $ph['now'] = date('H:i:s', time());
        $tpl = <<< TPL
<p>[+onlineusers_message+]<b>[+now+]</b>)</p>
<table width="100%" class="grid">
<thead>
<tr>
<th>[+onlineusers_user+]</th>
<th>[+onlineusers_userid+]</th>
<th>[+onlineusers_ipaddress+]</th>
<th>[+onlineusers_lasthit+]</th>
<th>[+onlineusers_action+]</th>
</tr>
</thead>
<tbody>
[+userlist+]
</tbody>
</table>
TPL;
        $ph['OnlineInfo'] = $modx->parseText($tpl, $ph);

    }
    $tpl = <<< TPL
<div class="tab-page" id="tabOnline">
	<h2 class="tab">[+online+]</h2>
    <script type="text/javascript">tpPane.addTabPage( document.getElementById( "tabOnline" ) );</script>
	<div class="sectionHeader">[+onlineusers_title+]</div>
    <div class="sectionBody">[+OnlineInfo+]</div>
</div>
TPL;
    $tabOnlineUser = $modx->parseText($tpl, $ph);
    $modx->setPlaceholder('tabOnlineUser', $tabOnlineUser);
}

function icontpl()
{
    return '<span class="dashboard-button"><a class="dashboard-link" href="[+action+]"><img src="[+imgsrc+]" alt="" />[+title+]</a></span>' . "\n";
}
