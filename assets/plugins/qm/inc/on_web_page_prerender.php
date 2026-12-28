<?php
if ((evo()->documentObject['contentType'] ?? '') !== 'text/html') {
    return;
}
if ((evo()->documentObject['content_dispo'] ?? 0) == 1) {
    return;
}

$_lang = evo()->getLexicon($manager_language);

// Get document id
$docID = evo()->documentIdentifier;

// Get page output
$output = &evo()->documentOutput;

// Close modal box after saving (previously close.php)
if (getv('quickmanagerclose')) {
    // Set url to refresh
    $url = evo()->makeUrl($docID, '', '', 'full');
    exit(sprintf('<script>parent.location.href=%s;</script>', js_literal($url)));
}

// QM+ TV edit
if (get_intvar('quickmanagertv') === 1 && get_strvar('tvname') !== '' && $this->tvbuttons == 'true') {
    $output = include 'edit_tv.inc.php';
} // QM+ with toolbar
else {
    if (sessionv('mgrValidated') && get_strvar('mgr_preview') === '') {
        // Edit button

        $editButton = '
<li class="qmEdit">
<a class="qmButton qmEdit colorbox" href="' . MODX_SITE_URL . 'manager/index.php?a=27&amp;id=' . $docID . '&amp;quickmanager=1"><span> ' . $_lang['edit_resource'] . '</span></a>
</li>
';
        // Check if user has manager access to current document
        $access = $this->checkAccess();

        // Does user have permissions to edit document
        $controls = '';
        if ($access) {
            $controls .= $editButton;
        }

        if ($this->addbutton == 'true' && manager()->canCreateDocumentUnder($docID)) {
            // Add button
            $addButton = '
<li class="qmAdd">
<a class="qmButton qmAdd colorbox" href="' . MODX_SITE_URL . 'manager/index.php?a=4&amp;pid=' . $docID . '&amp;quickmanager=1"><span>' . $_lang['create_resource_here'] . '</span></a>
</li>
';

            $controls .= $addButton;
        }

        // Custom add buttons if not empty and enough permissions
        if ($this->custombutton != '') {
            $this->custombutton = evo()->mergeDocumentContent($this->custombutton);
            $this->custombutton = evo()->mergeSettingsContent($this->custombutton);
            $this->custombutton = evo()->mergeChunkContent($this->custombutton);
            $this->custombutton = evo()->evalSnippets($this->custombutton);
            // Handle [~id~] links
            $this->custombutton = evo()->rewriteUrls($this->custombutton);

            $buttons = explode("||", $this->custombutton); // Buttons are divided by "||"

            // Custom buttons class index
            $i = 0;

            // Parse buttons
            foreach ($buttons as $key => $field) {
                $i++;

                $field = substr($field, 1, -1); // Trim "'" from beginning and from end
                $buttonParams = array_pad(explode("','", $field), 5, ''); // Button params are divided by "','"

                $buttonTitle = $buttonParams[0];
                $buttonAction = $buttonParams[1]; // Contains URL if this is not add button
                $buttonParentId = $buttonParams[2]; // Is empty is this is not add button
                $buttonTplId = $buttonParams[3];

                // Button visible for all
                if ($buttonParams[4] == '') {
                    $showButton = TRUE;
                } else {
                    // Button is visible for specific user roles
                    $showButton = FALSE;
                    // Get user roles the button is visible for
                    $buttonRoles = explode(",", $buttonParams[4]); // Roles are divided by ','

                    // Check if user role is found
                    foreach ($buttonRoles as $mgrRole) {
                        if (trim($mgrRole) != sessionv('mgrRole')) {
                            continue;
                        }
                        $showButton = TRUE;
                        break;
                    }
                }

                // Show custom button
                if ($showButton) {
                    $customButton = '';
                    switch ($buttonAction) {
                        case 'new':
                            // 新規作成の権限・範囲・親の文書グループを、親の id で確かめる（追加ボタンと同じ判定）
                            if (!manager()->canCreateDocumentUnder((int)$buttonParentId)) {
                                break;
                            }
                            $customButton = '
<li class="qm-custom-' . $i . ' qmCustom">
<a class="qmButton qmCustom colorbox" href="' . MODX_SITE_URL . 'manager/index.php?a=4&amp;pid=' . $buttonParentId . '&amp;quickmanager=1&amp;customaddtplid=' . $buttonTplId . '"><span>' . $buttonTitle . '</span></a>
</li>
';
                            break;
                        case 'link':
                            $customButton = '
<li class="qm-custom-' . $i . ' qmCustom">
<a class="qmButton qmCustom" href="' . $buttonParentId . '" ><span>' . $buttonTitle . '</span></a>
</li>
';
                            break;
                        case 'modal':
                            $customButton = '
<li class="qm-custom-' . $i . ' qmCustom">
<a class="qmButton qmCustom colorbox" href="' . $buttonParentId . '" ><span>' . $buttonTitle . '</span></a>
</li>
';
                            break;
                    }
                    $controls .= $customButton;
                }
            }
        }

        // Go to Manager button
        if ($this->managerbutton == 'true') {
            $managerButton = '
<li class="qmManager">
<a class="qmButton qmManager" title="' . $_lang['manager'] . '" href="' . MODX_SITE_URL . 'manager/" ><span>' . $_lang['manager'] . '</span></a>
</li>
';
            $controls .= $managerButton;
        }
        // Logout button
        $logout = MODX_SITE_URL . 'manager/index.php?a=8&amp;quickmanager=logout&amp;logoutid=' . $docID;
        // ログアウトは POST でしか受け付けず、CSRF トークンも要る。表側には csrf.js が無いため、
        // 管理画面と共有のセッションから最新のトークンを入れたフォームを置き、リンクのクリックで送る
        $csrfTokens = array_keys((array) sessionv('csrf_tokens', []));
        $csrfToken = $csrfTokens ? (string) end($csrfTokens) : '';
        $logoutButton = '
<li class="qmLogout">
<form id="qmLogoutForm" method="post" action="' . $logout . '" style="display:none"><input type="hidden" name="csrf_token" value="' . hsc($csrfToken) . '" /></form>
<a id="qmLogout" class="qmButton qmLogout" title="' . $_lang['logout'] . '" href="' . $logout . '" onclick="document.getElementById(\'qmLogoutForm\').submit(); return false;"><span>' . $_lang['logout'] . '</span></a>
</li>
';
        $controls .= $logoutButton;

        // Add action buttons
        $editor = '
<div id="qmEditorClosed"></div>

<div id="qmEditor">

<ul>
<li id="qmClose"><a class="qmButton qmClose" href="#" onclick="return false;">X</a></li>
<li><a id="qmLogoClose" class="qmClose" href="#" onclick="return false;"></a></li>
' . $controls . '
</ul>
</div>';
        $css = '
<link rel="stylesheet" type="text/css" href="' . site_asset(MODX_SITE_URL . 'assets/plugins/qm/css/style.css') . '" />
';

        // Autohide toolbar? Default: true
        if ($this->autohide == 'false') {
            $css .= '
<style type="text/css">
#qmEditor, #qmEditorClosed { top: 0px; }
</style>
';
        }

        // 編集画面を開くモーダル（loadtb）とツールバーの開閉。QM は jQuery を使わず、読み込みもしない
        $head = sprintf(
            '<script type="text/javascript" src="%s"></script>'
            . '<script type="text/javascript">QM.init({modal: %s, width: %s, height: %s});</script>',
            site_asset(MODX_SITE_URL . 'assets/plugins/qm/js/qm.js'),
            $this->loadtb == 'true' ? 'true' : 'false',
            js_literal($this->tbwidth),
            js_literal($this->tbheight)
        );
        // Insert QM+ css in head
        $head .= $css;

        // Place QM+ head information in head, just before </head> tag
        $output = preg_replace('~(</head>)~i', $head . '\1', $output);

        // Insert editor toolbar right after <body> tag
        $output = preg_replace('~(<body[^>]*>)~i', '\1' . $editor, $output);

        // Search and create edit buttons in to the content
        if ($this->editbuttons == 'true' && $access) {
            $output = preg_replace('/<!-- ' . preg_quote($this->editbclass, '/') . ' ([0-9]+) ([\'|\\"])([^\\"\'\(\)<>!?]+)\\2 -->/', '<span class="' . hsc($this->editbclass) . '"><a class="colorbox" href="' . MODX_SITE_URL . 'manager/index.php?a=27&amp;id=$1&amp;quickmanager=1&amp;qmrefresh=' . $docID . '"><span>$3</span></a></span>', $output);
        }

        // Search and create new document buttons in to the content
        if ($this->newbuttons == 'true' && $access) {
            $output = preg_replace_callback('/<!-- ' . preg_quote($this->newbclass, '/') . ' ([0-9]+) ([0-9]+) ([\'|\\"])([^\\"\'\(\)<>!?]+)\\3 -->/', function (array $m) {
                if (!manager()->canCreateDocumentUnder((int)$m[1])) {
                    return $m[0];
                }
                return '<span class="' . hsc($this->newbclass) . '"><a class="colorbox" href="' . MODX_SITE_URL . 'manager/index.php?a=4&amp;pid=' . $m[1] . '&amp;quickmanager=1&amp;customaddtplid=' . $m[2] . '"><span>' . $m[4] . '</span></a></span>';
            }, $output);
        }

        // Search and create new document buttons in to the content
        if ($this->tvbuttons == 'true' && $access) {
            // Create TV buttons and check TV permissions
            $output = preg_replace_callback('/<!-- ' . preg_quote($this->tvbclass, '/') . ' ([^\\"\'\(\)<>!?]+) -->/', [&$this, 'createTvButtons'], $output);
        }
    }
}
