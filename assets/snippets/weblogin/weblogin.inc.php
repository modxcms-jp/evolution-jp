<?php
# WebLogin 1.0
# Created By Raymond Irving 2004
#::::::::::::::::::::::::::::::::::::::::::::::::::::::::::::::::

defined('IN_PARSER_MODE') or die();

// weblogin.processor.inc.php が出したメッセージ（webLoginAlert）を消さない
$output = $output ?? '';

# load tpl
if (is_numeric($tpl)) {
    $doc = $modx->getDocument($tpl);
    $code = ($doc) ? $doc['content'] : sprintf("Document '%d' not found.", $tpl);
} elseif ($tpl) {
    $chunk = $modx->getChunk($tpl);
    $code = ($chunk) ? $chunk : sprintf("Chunk '%s' not found.", $tpl);
} else {
    $code = getWebLogintpl();
}

// extract declarations
$declare = webLoginExtractDeclarations($code);
$delim = isset($declare['separator']) ? $declare['separator'] : '<!--tpl_separator-->';
$tpls = explode($delim, $code);
unset($code);

if (!isset($tplLogin)) $tplLogin = $tpls[0];
if (!isset($tplReminder)) $tplReminder = (isset($tpls[2])) ? $tpls[2] : '';
if (!isset($tplLogout)) $tplLogout = $tpls[1] ?? '';

if (sessionv('webValidated') === null) {
    $username = hsc(trim(post_strvar('username')), ENT_QUOTES);
    if (isset($uid)) {
        $rs = db()->select('*', '[+prefix+]web_users', "id='{$uid}'");
        $row = db()->getRow($rs);
        if ($row) {
            $username = hsc($row['username'], ENT_QUOTES);
        }
    }

    // display login
    $form = '<script type="text/javascript" src="' . hsc(site_asset(MODX_BASE_URL . 'assets/snippets/weblogin/weblogin.js')) . '"></script>';
    $form .='<div id="WebLoginLayer0" style="position:relative">' . $tplLogin . '</div>';
    $form .= '<div id="WebLoginLayer2" style="position:relative;display:none">' . $tplReminder . '</div>';
    $refurl = webLoginRefUrl();
    $ref = $refurl !== '' ? ['refurl' => urlencode($refurl)] : [];
    $form = str_replace("[+action+]", hsc(preserveUrl($modx->documentIdentifier, '', $ref)), $form);
    $form = str_replace("[+rememberme+]", (isset($cookieSet) ? 1 : 0), $form);
    $form = str_replace("[+username+]", (isset($username) ? $username : ''), $form);
    $form = str_replace("[+checkbox+]", (isset($cookieSet) ? 'checked' : ''), $form);
    $form = str_replace("[+logintext+]", $loginText, $form);
    $form = str_replace("[+captcha+]", webLoginCaptchaHtml(), $form);
    $focus = (!empty($username)) ? 'password' : 'username';
    $form .= <<< EOT
    <script type="text/javascript">
        if (document.forms['loginfrm']) document.forms['loginfrm'].{$focus}.focus();
    </script>
EOT;
    $output .= $form;
} else {
    $_SESSION['ip'] = real_ip();

    $itemid = get_intvar('id');
    $sql = sprintf(
        "REPLACE INTO %s (internalKey, username, lasthit, action, id, ip) values(-%s, '%s', '%s', '998', %s, '%s')",
        evo()->getFullTableName('active_users'),
        (int) sessionv('webInternalKey'),
        db()->escape(sessionv('webShortname')),
        (int) time(),
        (int) $itemid,
        db()->escape(real_ip())
    );
    if (!$rs = db()->query($sql)) {
        evo()->logEvent(0, 3, 'error replacing into active users', 'WebLogin', ['sql' => $sql, 'error' => db()->getLastError()]);
        $output .= webLoginAlert('error replacing into active users!');
    } else {
        // display logout
        $url = preserveUrl($modx->documentObject['id'] ?? 0);
        $url = $url . ((strpos($url, '?') === false) ? '?' : '&') . 'webloginmode=lo';
        $tplLogout = str_replace('[+action+]', hsc($url), $tplLogout);
        $tplLogout = str_replace('[+logouttext+]', $logoutText, $tplLogout);
        $output .= $tplLogout;
    }
}
