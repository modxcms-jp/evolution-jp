<?php

trait DocumentParserSubParserTrait
{
    function sendmail($params = [], $msg = '')
    {
        global $modx;
        $p = [];
        if (isset($params) && is_string($params)) {
            if (strpos($params, '=') === false) {
                if (strpos($params, '@') !== false) {
                    $p['to'] = $params;
                } else {
                    $p['subject'] = $params;
                }
            } else {
                $params_array = explode(',', $params);
                foreach ($params_array as $k => $v) {
                    $k = trim($k);
                    $p[$k] = trim($v);
                }
            }
        } else {
            $p = $params;
        }
        if (isset($p['sendto'])) {
            $p['to'] = $p['sendto'];
        }

        if (isset($p['to']) && preg_match('@^[1-9][0-9]*$@', $p['to'])) {
            $userinfo = evo()->getUserInfo($p['to']);
            $p['to'] = $userinfo['email'];
        }
        if (isset($p['from']) && preg_match('@^[0-9]+$@', $p['from'])) {
            $userinfo = evo()->getUserInfo($p['from']);
            $p['from'] = $userinfo['email'];
            $p['fromname'] = $userinfo['username'];
        }
        if ($msg === '' && !isset($p['body'])) {
            $p['body'] = evo()->server('REQUEST_URI') . "\n" . evo()->server('HTTP_USER_AGENT') . "\n" . evo()->server('HTTP_REFERER');
        } elseif (is_string($msg) && 0 < strlen($msg)) {
            $p['body'] = $msg;
        }

        evo()->loadExtension('MODxMailer');
        $sendto = $p['to'] ?? evo()->config('emailsender');
        $sendto = explode(',', $sendto);
        foreach ($sendto as $address) {
            [$name, $address] = $modx->mail->address_split($address);
            $modx->mail->AddAddress($address, $name);
        }
        if (isset($p['cc'])) {
            $p['cc'] = explode(',', $p['cc']);
            foreach ($p['cc'] as $address) {
                [$name, $address] = $modx->mail->address_split($address);
                $modx->mail->AddCC($address, $name);
            }
        }
        if (isset($p['bcc'])) {
            $p['bcc'] = explode(',', $p['bcc']);
            foreach ($p['bcc'] as $address) {
                [$name, $address] = $modx->mail->address_split($address);
                $modx->mail->AddBCC($address, $name);
            }
        }
        if (isset($p['replyto'])) {
            [$name, $address] = $modx->mail->address_split($p['replyto']);
            $modx->mail->addReplyTo($address, $name);
        }

        if (isset($p['from']) && strpos($p['from'], '<') !== false && substr($p['from'], -1) === '>') {
            [$p['fromname'], $p['from']] = $modx->mail->address_split($p['from']);
        }
        $modx->mail->From = $p['from'] ?? evo()->config('emailsender');
        $modx->mail->FromName = $p['fromname'] ?? evo()->config('site_name');
        $modx->mail->Subject = $p['subject'] ?? evo()->config('emailsubject');
        $modx->mail->Body = $p['body'];
        $modx->mail->IsHTML($this->isHtmlMail($p));
        return $modx->mail->send();
    }

    /**
     * sendmail() で HTML メールとして送るかどうか。
     * type=html / type=text の指定を優先し、指定がなければテキストメールを既定とする。
     * type を付けずに HTML の本文を渡してくる拡張機能のため、本文に HTML の構造タグがあれば HTML で送る。
     */
    private function isHtmlMail($p)
    {
        $type = isset($p['type']) ? strtolower(trim($p['type'])) : '';
        if ($type === 'html') {
            return true;
        }
        if ($type === 'text') {
            return false;
        }
        return is_string($p['body'] ?? null)
            && preg_match('@<(?:html|body|p|br|div|table|a\s[^>]*href)\b[^>]*>@i', $p['body']) === 1;
    }

    function rotate_log($target, $limit = 2000, $trim = 100)
    {
        if ($limit < $trim) {
            $trim = $limit;
        }

        $count = db()->getValue(db()->select('COUNT(id)', "[+prefix+]{$target}"));
        $over = $count - $limit;
        if (0 < $over) {
            $trim = ($over + $trim);
            db()->delete("[+prefix+]{$target}", '', '', $trim);
        }
        if (config('automatic_optimize') == 1) {
            require_once MODX_CORE_PATH . 'db_tables.class.inc.php';
            foreach (EvoDbTables::names() as $name) {
                db()->query('OPTIMIZE TABLE `' . $name . '`');
            }
        }
    }

    function addLog($title = 'no title', $msg = '', $type = 1)
    {
        if ($title === '') {
            $title = 'no title';
        }
        if (is_array($msg)) {
            $msg = sprintf('<pre>%s</pre>', print_r($msg, true));
        }
        $this->logEvent(
            0,
            $type,
            $msg ? $msg : serverv('REQUEST_URI'),
            $title
        );
    }

    function logEvent($evtid, $type, $msg, $title = 'Parser', array $context = [])
    {
        global $modx;
        if (!$this->config && db()->isConnected()) {
            try {
                $this->loadSettingsIfEmpty();
            } catch (Throwable $e) {
                error_log('Failed to load settings in logEvent: ' . $e->getMessage());
            }
        }

        $type = (int)$type;
        if ($type < 1) {
            $type = 1;
        } // Types: 1 = information, 2 = warning, 3 = error
        if (3 < $type) {
            $type = 3;
        }

        $title = (string)$title;
        $title = mb_substr($title, 0, 100, $modx->config('modx_charset', 'utf-8'));

        $levelMap = [
            1 => EvoLogger::INFO,
            2 => EvoLogger::WARNING,
            3 => EvoLogger::ERROR,
        ];
        $level = $levelMap[$type] ?? EvoLogger::INFO;
        try {
            $logger = new EvoLogger();
            $logger->log($level, $this->normalizeLogMessage($msg), array_merge([
                'source' => $title,
            ], $context));
        } catch (Throwable $e) {
            error_log('Failed to write system log: ' . $e->getMessage());
        }

        if (config('send_errormail') && config('send_errormail') <= $type) {
            $hostname = '';
            $mailbody = [];
            $body['URL'] = MODX_SITE_URL . ltrim(evo()->server('REQUEST_URI'), '/');
            $body['Source'] = $title;
            $body['IP'] = evo()->server('REMOTE_ADDR');
            if (evo()->server('REMOTE_ADDR')) {
                $hostname = gethostbyaddr(evo()->server('REMOTE_ADDR'));
            }
            if ($hostname) {
                $body['Host name'] = $hostname;
            }
            if (is_object($modx->event) && $modx->event->activePlugin) {
                $body['Plugin'] = $modx->event->activePlugin;
            }
            if ($modx->currentSnippet) {
                $body['Snippet'] = $modx->currentSnippet;
            }
            $subject = 'Error mail from ' . evo()->config('site_name');
            foreach ($body as $k => $v) {
                $mailbody[] = sprintf('[%s] %s', $k, $v);
            }
            $mailbody = implode("\n", $mailbody);
            $modx->sendmail(['subject' => $subject, 'type' => 'text'], $mailbody);
        }
    }

    function clearCache($params = [])
    {
        global $modx;

        if (!is_array($params) && preg_match('@^[1-9][0-9]*$@', $params)) {
            $docid = $params;
            if ($modx->config('cache_type') == 2) {
                $url = evo()->config('base_url') . $modx->makeUrl($docid, '', '', 'root_rel');
                $filename = hash('crc32b', $url);
            } else {
                $filename = "docid_{$docid}";
            }

            require_once MODX_CORE_PATH . 'filesystem.class.inc.php';
            $_ = ['pages', 'pc', 'smartphone', 'tablet', 'mobile'];
            $failedPaths = [];
            foreach ($_ as $uaType) {
                $page_cache_path = MODX_CACHE_PATH . "{$uaType}/{$filename}.pageCache.php";
                if (!Filesystem::unlinkIfExists($page_cache_path)) {
                    $failedPaths[] = $page_cache_path;
                }
            }
            // 消せなかったときは、消去を止めずに 1 件だけログに残す
            if ($failedPaths) {
                $this->logEvent(0, 2, 'Some cache files could not be deleted.', 'Cache clear', [
                    'count' => count($failedPaths),
                    'paths' => $failedPaths,
                ]);
            }
        }

        if (opendir(MODX_CACHE_PATH) === false) {
            return false;
        }

        if (is_string($params) && $params === 'full') {
            $params = [];
            $params['showReport'] = false;
            $params['target'] = 'pagecache,sitecache';
        }

        $showReport = !empty($params['showReport']) ? $params['showReport'] : false;
        $target = !empty($params['target']) ? $params['target'] : 'pagecache,sitecache';

        include_once MODX_CORE_PATH . 'cache_sync.class.php';
        $sync = new synccache();
        $sync->setCachepath(MODX_CACHE_PATH);
        $sync->setReport($showReport);
        $sync->setTarget($target);
        if (!empty($params['reflectDueSchedules'])) {
            $sync->reflectDueSchedules();
        }
        $sync->emptyCache(); // first empty the cache

        return true;
    }

    function messageQuit(
        $msg = 'unspecified error',
        $query = '',
        $is_error = true,
        $nr = '',
        $file = '',
        $source = '',
        $text = '',
        $line = '',
        $output = ''
    )
    {
        global $modx;

        if (!$modx->error_reporting) {
            return true;
        }

        $version = globalv('version', '');
        $release_date = globalv('release_date', '');
        $ua = hsc(serverv('HTTP_USER_AGENT', ''));
        $referer = hsc(serverv('HTTP_REFERER', ''));
        if ($is_error) {
            $str = '<h3 style="color:red">&laquo; MODX Parse Error &raquo;</h3>
                    <table border="0" cellpadding="1" cellspacing="0">
                    <tr><td colspan="2">MODX encountered the following error while attempting to parse the requested resource:</td></tr>
                    <tr><td colspan="2"><b style="color:red;">&laquo; ' . $msg . ' &raquo;</b></td></tr>';
        } else {
            $str = '<h3 style="color:#003399">&laquo; MODX Debug/ stop message &raquo;</h3>
                    <table border="0" cellpadding="1" cellspacing="0">
                    <tr><td colspan="2">The MODX parser recieved the following debug/ stop message:</td></tr>
                    <tr><td colspan="2"><b style="color:#003399;">&laquo; ' . $msg . ' &raquo;</b></td></tr>';
        }

        $codetpl = '<tr><td colspan="2"><div style="font-weight:bold;border:1px solid #ccc;padding:8px;color:#333;background-color:#ffffcd;">[+code+]</div></td></tr>';

        if ($query) {
            $str .= parseText($codetpl, ['code' => $query]);
        }

        $errortype = [
            E_ERROR => "ERROR",
            E_WARNING => "WARNING",
            E_PARSE => "PARSING ERROR",
            E_NOTICE => "NOTICE",
            E_CORE_ERROR => "CORE ERROR",
            E_CORE_WARNING => "CORE WARNING",
            E_COMPILE_ERROR => "COMPILE ERROR",
            E_COMPILE_WARNING => "COMPILE WARNING",
            E_USER_ERROR => "USER ERROR",
            E_USER_WARNING => "USER WARNING",
            E_USER_NOTICE => "USER NOTICE",
            E_DEPRECATED => "DEPRECATED",
            E_USER_DEPRECATED => "USER DEPRECATED"
        ];

        $tpl = '<tr><td valign="top">[+left+]</td><td>[+right+]</td></tr>';
        if ($nr || $file) {
            $str .= '<tr><td colspan="2"><b>PHP error debug</b></td></tr>';
            if ($text != '') {
                $str .= $modx->parseText($codetpl, ['code' => "Error : {$text}"]);
            }
            if ($output != '') {
                $str .= $modx->parseText($codetpl, ['code' => $output]);
            }
            if (!isset($errortype[$nr])) {
                $errortype[$nr] = '';
            }
            $str .= $modx->parseText(
                $tpl,
                [
                    'left' => 'ErrorType[num] : ',
                    'right' => sprintf('%s[%s]', $errortype[$nr], $nr)
                ]
            );
            $str .= $modx->parseText(
                $tpl,
                [
                    'left' => 'File : ',
                    'right' => $file
                ]
            );
            $str .= $modx->parseText(
                $tpl,
                [
                    'left' => 'Line : ',
                    'right' => $line
                ]
            );
        }

        if ($source != '') {
            $str .= $modx->parseText(
                $tpl,
                [
                    'left' => 'Source : ',
                    'right' => $source
                ]
            );
        } elseif ($modx->currentSnippetCode && is_numeric($line)) {
            // DBAPI からの呼び出しなど、行番号がないときはスニペットの行を出さない
            $lines = explode("\n", $modx->currentSnippetCode);
            $str .= $modx->parseText(
                $tpl,
                [
                    'left' => 'Source : ',
                    'right' => sprintf(
                        '[[%s]]: %s', $modx->currentSnippet, $lines[$line - 1]
                    )
                ]
            );
        }

        if (!empty($modx->currentErrorContext)) {
            $context = $modx->currentErrorContext;
            $contextParts = [];
            if (!empty($context['type'])) {
                $contextParts[] = $context['type'];
            }
            if (!empty($context['name'])) {
                if (!empty($contextParts)) {
                    $contextParts[count($contextParts) - 1] .= ' - ' . $context['name'];
                } else {
                    $contextParts[] = $context['name'];
                }
            }
            if ($contextParts) {
                $str .= $modx->parseText(
                    $tpl,
                    [
                        'left' => 'Execution Context : ',
                        'right' => implode('', $contextParts)
                    ]
                );
            }

            $requested = $context['requested'] ?? EvoErrorReporting::INHERIT;
            $effective = $context['effective'] ?? 'n/a';
            $globalLevel = $context['global'] ?? 'n/a';
            $str .= $modx->parseText(
                $tpl,
                [
                    'left' => 'PHP Error Level : ',
                    'right' => sprintf(
                        'requested: %s / effective: %s / global: %s',
                        $requested,
                        $effective,
                        $globalLevel
                    )
                ]
            );

            if (!empty($context['compatibility'])) {
                $str .= $modx->parseText(
                    $tpl,
                    [
                        'left' => 'Compatibility Mode : ',
                        'right' => 'enabled'
                    ]
                );
            }
        }

        if (db()->lastQuery) {
            $str .= $modx->parseText(
                $tpl, [
                    'left' => 'LastQuery : ',
                    'right' => $modx->hsc(db()->lastQuery)
                ]
            );
        }

        $str .= '<tr><td colspan="2"><b>Basic info</b></td></tr>';

        $str .= '<tr><td valign="top" style="white-space:nowrap;">REQUEST_URI : </td>';
        $str .= sprintf('<td>%s</td>', hsc(urldecode(evo()->server('REQUEST_URI'))));
        $str .= '</tr>';

        $action = get_intvar('a') ?: post_intvar('a');

        if ($action) {
            include_once(MODX_CORE_PATH . 'actionlist.inc.php');
            global $action_list;
            if (isset($action_list[$action])) {
                $actionName = " - {$action_list[$action]}";
            } else {
                $actionName = '';
            }
            $str .= $modx->parseText(
                $tpl,
                [
                    'left' => 'Manager action : ',
                    'right' => $action . $actionName
                ]
            );
        }

        if (!is_null($modx->documentIdentifier) && preg_match('@^[0-9]+@', $modx->documentIdentifier)) {
            $resource = $modx->getDocumentObject('id', $modx->documentIdentifier);
            $str .= $modx->parseText(
                $tpl,
                [
                    'left' => 'Resource : ',
                    'right' => sprintf(
                        '[%s]%s',
                        $modx->documentIdentifier,
                        sprintf(
                            '<a href="%s" target="_blank">%s</a>',
                            $modx->makeUrl($modx->documentIdentifier),
                            $resource['pagetitle'] ?? ''
                        )
                    )
                ]
            );
        }

        if ($modx->event->activePlugin) {
            $str .= $modx->parseText(
                $tpl,
                [
                    'left' => 'Current Plugin : ',
                    'right' => sprintf('%s(%s)', $modx->event->activePlugin, $modx->event->name)
                ]
            );
        }

        $str .= $modx->parseText($tpl, ['left' => 'Referer : ', 'right' => $referer]);
        $str .= $modx->parseText($tpl, ['left' => 'User Agent : ', 'right' => $ua]);
        $str .= $modx->parseText($tpl, ['left' => 'IP : ', 'right' => serverv('REMOTE_ADDR', '')]);

        $str .= '<tr><td colspan="2"><b>Benchmarks</b></td></tr>';

        $str .= $modx->parseText(
            $tpl,
            [
                'left' => 'MySQL : ',
                'right' => '[^qt^] ([^q^] Requests)'
            ]
        );
        $str .= $modx->parseText(
            $tpl,
            [
                'left' => 'PHP : ',
                'right' => '[^p^]'
            ]
        );
        $str .= $modx->parseText(
            $tpl,
            [
                'left' => 'Total : ',
                'right' => '[^t^]'
            ]
        );
        $str .= $modx->parseText(
            $tpl,
            [
                'left' => 'Memory : ',
                'right' => '[^m^]'
            ]
        );

        $str .= "</table>\n";

        $str = $modx->mergeBenchmarkContent($str);

        $str .= '<br />' . $modx->get_backtrace() . "\n";


        // Log error
        if ($modx->currentSnippet) {
            $title = 'Snippet - ' . $modx->currentSnippet;
        } elseif ($modx->event->activePlugin) {
            $title = 'Plugin - ' . $modx->event->activePlugin;
        } elseif (isset($title) && $title !== '') {
            $title = 'Parser - ' . ($text ? $text : $source);
        } elseif ($query !== '') {
            $title = 'SQL Query';
        } else {
            $title = 'Parser';
        }

        if (isset($actionName) && $actionName) {
            $title .= $actionName;
        }
        if ($line) {
            $title .= ' line:' . $line;
        }

        if (!empty($modx->currentErrorContext['compatibility'])) {
            $effective = $modx->currentErrorContext['effective'] ?? '';
            if ($effective !== '') {
                $title .= ' [compatibility mode: ' . $effective . ']';
            } else {
                $title .= ' [compatibility mode]';
            }
        }

        switch ($nr) {
            case E_DEPRECATED :
            case E_USER_DEPRECATED :
            case E_NOTICE :
            case E_USER_NOTICE :
                $error_level = 2;
                break;
            default:
                $error_level = 3;
        }
        $logMessage = $text !== '' ? $text : $msg;
        $logContext = [
            'error' => [
                'type' => $errortype[$nr] ?? '',
                'number' => (int)$nr,
                'message' => $logMessage,
                'file' => $file,
                'line' => (int)$line,
                'source' => $source,
                'query' => $query,
                'last_query' => db()->lastQuery ?: '',
            ],
            'manager_action' => isset($action)
                ? [
                    'id' => $action,
                    'name' => $actionName ?? '',
                ]
                : [],
        ];
        $modx->logEvent(0, $error_level, $logMessage, $title, $logContext);

        // CLI では画面の HTML の代わりに、中身を文字で標準エラーへ出して終了コード 1 で止める
        if (PHP_SAPI === 'cli') {
            exit_with_error(message_quit_cli_text($title, $logContext['error'], EvoLogger::traceId()));
        }

        // Set 500 response header
        if (2 < $error_level && $modx->event->name !== 'OnWebPageComplete') {
            if (!headers_sent()) {
                header('HTTP/1.1 500 Internal Server Error');
            }
        }

        // Display error
        if (evo()->isLoggedin()) {
            if ($modx->event->name !== 'OnWebPageComplete') {
                echo '<!DOCTYPE html>';
                echo sprintf('<html><head><title>MODX Content Manager %s &raquo; %s</title>', $version, $release_date);
                echo '<meta charset="utf-8">';
                echo manager_theme_stylesheets();
                echo '<style type="text/css">body { padding:10px; } td {font:inherit;}</style>';
                echo '</head><body>';
            }
            if (manager_error_guide_applies()) {
                echo manager_error_guide_html();
            } else {
                echo manager_safe_mode_button_html();
                echo '<div style="text-align:left;">' . $str . '</div>';
            }
            if ($modx->event->name !== 'OnWebPageComplete') {
                echo '</body></html>';
            }
        } elseif (manager_retry_login_form_without_plugins()) {
            exit;
        } else {
            echo 'Error';
        }
        if (ob_get_level() > 0) {
            ob_end_flush();
        }

        exit;
    }

    function recDebugInfo()
    {
        global $modx;

        $incs = get_included_files();
        $backtrace = array_reverse(debug_backtrace());
        $i = 0;
        foreach ($incs as $v) {
            $incs[$i] = str_replace('\\', '/', $v);
            $i++;
        }
        $i = 0;
        foreach ($backtrace as $v) {
            if (isset($v['object'])) {
                unset($backtrace[$i]['object']);
            }
            if (isset($v['file'])) {
                $backtrace[$i]['file'] = str_replace('\\', '/', $v['file']);
            }
            if (isset($v['args']) && empty($v['args'])) {
                unset($backtrace[$i]['args']);
            }
            if (array_get($v, 'class') === 'DocumentParser' && array_get($v, 'type') === '->') {
                unset($backtrace[$i]['file']);
                unset($backtrace[$i]['class']);
                unset($backtrace[$i]['type']);
                $backtrace[$i]['function'] = '$modx->' . $v['function'] . '()';
            } elseif (isset($v['class'])) {
                if (preg_match('~[/\\\\]document\.parser\.[a-z.-]+\.php$~', array_get($v, 'file', ''))) {
                    unset($backtrace[$i]['file']);
                }
                unset($backtrace[$i]['class']);
                unset($backtrace[$i]['type']);
                $backtrace[$i]['function'] = array_get($v, 'class', '') . array_get($v, 'type', '') . $v['function'] . '()';
            }
            $i++;
        }

        $tend = $modx->getMicroTime();
        $totaltime = $tend - $modx->tstart;
        $totaltimemsg = sprintf('Total time %2.4f s', $totaltime);
        $info['request_uri'] = $modx->decoded_request_uri;
        if (isset($modx->documentIdentifier)) {
            $info['docid'] = $modx->documentIdentifier;
        }
        $info['Total time'] = $totaltimemsg;
        $info['included_files'] = print_r($incs, true);
        $info['backtrace'] = print_r($backtrace, true);
        $info['functions'] = print_r($modx->functionLog, true);
        $msg = '<pre>' . print_r($info, true) . '</pre>';
        $this->addLog('Debug log', $msg, 1);
    }

    function get_backtrace()
    {
        global $modx;
        $str = "<p><b>Backtrace</b></p>\n";
        $str .= '<table>';
        $backtrace = array_reverse(debug_backtrace());
        foreach ($backtrace as $key => $val) {
            $key++;
            if (substr($val['function'], 0, 11) === 'messageQuit') {
                break;
            }
            if (substr($val['function'], 0, 8) === 'phpError') {
                break;
            }
            $path = str_replace('\\', '/', array_get($val, 'file', ''));
            if (strpos($path, MODX_BASE_PATH) === 0) {
                $path = substr($path, strlen(MODX_BASE_PATH));
            }
            switch (array_get($val, 'type')) {
                case '->':
                case '::':
                    $class = array_get($val, 'class', '');
                    if ($class === 'DocumentParser' && $val['type'] === '->') {
                        $class = '$modx';
                    }
                    $functionName = $val['function'] = $class . $val['type'] . $val['function'];
                    break;
                default:
                    $functionName = $val['function'];
            }
            if ($functionName === 'evalSnippet' && $modx->currentSnippet) {
                $functionName .= sprintf('(%s)', $modx->currentSnippet);
            }
            $str .= '<tr><td valign="top">' . $key . "</td>";
            $str .= sprintf(
                '<td>%s()<br />%s on line %s</td>',
                $functionName,
                $path,
                array_get($val, 'line', '')
            );
        }
        $str .= '</table>';
        return $str;
    }

    function sendRedirect($url = '', $count_attempts = 0, $type = 'REDIRECT_HEADER', $responseCode = '')
    {
        global $modx;

        if ($modx->debug) {
            register_shutdown_function([& $modx, 'recDebugInfo']);
        }

        if (empty($url)) {
            $url = $modx->makeUrl($modx->documentIdentifier, '', '', 'full');
        } elseif (preg_match('@^[1-9][0-9]*$@', $url)) {
            $url = $modx->makeUrl($url, '', '', 'full');
        } else {
            if (strpos($url, '[') !== false || strpos($url, '{{') !== false) {
                $url = $modx->parseDocumentSource($url);
            }

            if (strpos($url, '?') === 0) {
                $url = $modx->makeUrl($modx->documentIdentifier, '', $url, 'full');
            } elseif (preg_match('@^[1-9][0-9]*$@', $url)) {
                $url = $modx->makeUrl($url);
            } elseif (preg_match('@^[1-9][0-9]*\?@', $url)) {
                [$url, $args] = explode('?', $url, 2);
                $url = $modx->makeUrl($url, '', $args, 'full');
            }

            if (strpos($url, '[~') !== false) {
                $url = $modx->rewriteUrls($url);
            }
            // [~ ~] は HTML 用に & を &amp; にして返すので、転送先の URL では & に戻す
            $url = str_replace('&amp;', '&', $url);
        }

        if ($count_attempts == 1) {
            // append the redirect count string to the url
            $currentNumberOfRedirects = get_uintvar('err', 0);
            if ($currentNumberOfRedirects > 3) {
                $modx->messageQuit(
                    "Redirection attempt failed - please ensure the document you're trying to redirect to exists. <p>Redirection URL: <i>{$url}</i></p>"
                );
                exit;
            }

            $currentNumberOfRedirects += 1;
            if (strpos($url, '?') > 0) {
                $url .= '&';
            } else {
                $url .= '?';
            }
            $url .= "err={$currentNumberOfRedirects}";
        }
        if ($type === 'REDIRECT_REFRESH') {
            $header = "Refresh: 0;URL={$url}";
        } elseif ($type !== 'REDIRECT_META') {
            // check if url has /$base_url
            if (substr($url, 0, 2) !== '//' && substr($url, 0, strlen(MODX_BASE_URL)) == MODX_BASE_URL) {
                // サイトのURLを付けて、Location: を絶対 URL にする
                $url = MODX_SITE_URL . substr($url, strlen(MODX_BASE_URL));
            } elseif ($url !== '' && !preg_match('@^([a-z][a-z0-9+.-]*:|/|[?#])@i', $url)) {
                // 相対パスはサイトのURL基準にして、Location: を絶対 URL にする
                $url = MODX_SITE_URL . $url;
            }
            if (strpos($url, "\n") === false) {
                $header = 'Location: ' . $url;
            } else {
                $modx->messageQuit('No newline allowed in redirect url.');
            }
        } else {
            echo '<META HTTP-EQUIV="Refresh" CONTENT="0; URL=' . hsc($url) . '" />';
            exit;
        }

        if (strpos($responseCode, '301') !== false) {
            header($header, true, 301);
            exit;
        }
        if (strpos($responseCode, '302') !== false) {
            header($header, true, 302);
            exit;
        }
        if (strpos($responseCode, '303') !== false) {
            header($header, true, 303);
            exit;
        }
        if (strpos($responseCode, '307') !== false) {
            header($header, true, 307);
            exit;
        }
        if ($responseCode) {
            header($header, true, $responseCode);
            exit;
        }
        header($header);
        exit;
    }

    function sendForward($id, $responseCode = '')
    {
        global $modx;

        if ($modx->forwards) {
            $modx->forwards--;
            $modx->documentIdentifier = $id;
            $modx->forwardedResponse = true;
            $modx->previewObject = '';
            $modx->resetExpansions();
            if ($responseCode) {
                header($responseCode);
            }
            echo $modx->prepareResponse();
            exit;
        }
        $modx->messageQuit("Internal Server Error id={$id}");
        header('HTTP/1.0 500 Internal Server Error');
        echo '<h1>ERROR: Too many forward attempts!</h1><p>The request could not be completed due to too many unsuccessful forward attempts.</p>';
        exit;
    }

    function sendUnavailablePage()
    {
        global $modx;

        $dist = evo()->config('site_unavailable_page') ?: evo()->config('site_start');

        $modx->http_status_code = '503';
        $modx->sendForward($dist, 'HTTP/1.0 503 Service Unavailable');
    }

    // 存在しない URL への応答として、エラーページ（http_status_code が '404' の転送）を出力している最中か
    protected function isNotFoundResponse()
    {
        return evo()->forwardedResponse && (string) evo()->http_status_code === '404';
    }

    // エラーページの応答の中で再びエラーページが要るときは、転送を繰り返さず最小の 404 を返して終える
    private function exitIfErrorPageFailed()
    {
        if (!$this->isNotFoundResponse()) {
            return;
        }
        header(serverv('SERVER_PROTOCOL', 'HTTP/1.1') . ' 404 Not Found', true, 404);
        header('Content-Type: text/html; charset=utf-8');
        echo '<!DOCTYPE html><html><head><title>404 Not Found</title></head><body><h1>404 Not Found</h1></body></html>';
        exit;
    }

    function sendErrorPage()
    {
        global $modx;

        $this->exitIfErrorPageFailed();
        evo()->invokeEvent('OnPageNotFound');

        $modx->http_status_code = '404';
        evo()->sendForward(
            evo()->config('error_page') ? evo()->config('error_page') : evo()->config('site_start'),
            evo()->server('SERVER_PROTOCOL', '') . ' 404 Not Found'
        );
    }

    function sendUnauthorizedPage()
    {
        global $modx;

        $this->exitIfErrorPageFailed();
        if (evo()->forwardedResponse && in_array((string) evo()->http_status_code, ['403', '503'], true)) {
            // 権限外告知のページやメンテナンス中ページの転送先が出せなかったときは、エラーページへ回す
            $this->sendErrorPage();
            return;
        }
        // invoke OnPageUnauthorized event
        // ログインフォーム（WebLogin）の戻り先は unauthorizedDocumentId から読む。
        // $_REQUEST['refurl'] は本体では読まない。$_REQUEST を直接読むプラグインやスニペットのために残す
        $modx->unauthorizedDocumentId = (int) $modx->documentIdentifier;
        $_REQUEST['refurl'] = $modx->documentIdentifier; // security-lint: ignore 互換のための書き込み（$_REQUEST を直接読む外部のコード向け）
        evo()->invokeEvent('OnPageUnauthorized');

        if (evo()->config('unauthorized_page')) {
            $dist = evo()->config('unauthorized_page');
        } elseif (evo()->config('error_page')) {
            $dist = evo()->config('error_page');
        } else {
            $dist = evo()->config('site_start');
        }
        $modx->http_status_code = '403';
        $modx->sendForward($dist, 'HTTP/1.1 403 Forbidden');
    }

    function getSnippetId()
    {
        global $modx;
        if ($modx->currentSnippet) {
            $snip = db()->escape($modx->currentSnippet);
            $rs = db()->select('id', '[+prefix+]site_snippets', "name='{$snip}'", '', 1);
            $row = @ db()->getRow($rs);
            if ($row['id']) {
                return $row['id'];
            }
        }
        return 0;
    }

    function getSnippetName()
    {
        return evo()->currentSnippet;
    }

    # Change current web user's password - returns true if successful, oterhwise return error message
    function changeWebUserPassword($oldPwd, $newPwd)
    {
        if (sessionv('webValidated') != 1) {
            return false;
        }

        $uid = evo()->getLoginUserID();
        $ds = db()->select('id,username,password', '[+prefix+]web_users', "`id`='{$uid}'");
        $total = db()->count($ds);
        if ($total != 1) {
            return false;
        }

        $row = db()->getRow($ds);
        if ($row['password'] == md5($oldPwd)) {
            if (strlen($newPwd) < 6) {
                return 'Password is too short!';
            }
            if ($newPwd == '') {
                return "You didn't specify a password for this user!";
            }

            $f = [];
            $f['password'] = md5($newPwd);
            $f['cachepwd'] = '';
            $f = db()->escape($f);
            db()->update($f, '[+prefix+]web_users', "id='{$uid}'");
            // 外すのは失敗回数による一時ロックだけ。管理者が付けたブロックには触らない
            $attributes = db()->getRow(
                db()->select(
                    'blockeduntil, failedlogincount',
                    '[+prefix+]web_user_attributes',
                    sprintf("internalKey='%d'", $uid)
                )
            );
            if (isTemporaryLoginLock($attributes)) {
                db()->update(
                    ['failedlogincount' => 0, 'blockeduntil' => 0],
                    '[+prefix+]web_user_attributes',
                    sprintf("internalKey='%d'", $uid)
                );
            }
            // invoke OnWebChangePassword event
            $tmp = [
                'userid' => $row['id'],
                'username' => $row['username'],
                'userpassword' => $newPwd
            ];
            evo()->invokeEvent('OnWebChangePassword', $tmp);
            return true;
        }

        return 'Incorrect password.';
    }

    # add an event listner to a plugin - only for use within the current execution cycle
    function addEventListener($evtName, $pluginName)
    {
        global $modx;
        if (!$evtName || !$pluginName) {
            return false;
        }

        if (!isset($modx->pluginEvent[$evtName])) {
            $modx->pluginEvent[$evtName] = [];
        }
        return array_push($modx->pluginEvent[$evtName], $pluginName); // return array count
    }

    # remove event listner - only for use within the current execution cycle
    function removeEventListener($evtName, $pluginName = '')
    {
        global $modx;

        if (!$evtName) {
            return false;
        }

        if ($pluginName == '') {
            unset ($modx->pluginEvent[$evtName]);
            return true;
        }

        foreach ($modx->pluginEvent[$evtName] as $key => $val) {
            if ($modx->pluginEvent[$evtName][$key] == $pluginName) {
                unset ($modx->pluginEvent[$evtName][$key]);
                return true;
            }
        }

        return false;
    }

    function regClientCSS($src, $media = '')
    {
        global $modx;

        if (empty($src) || isset ($modx->loadedjscripts[$src])) {
            return;
        }

        $nextpos = max(array_merge([0], array_keys($modx->sjscripts))) + 1;

        $modx->loadedjscripts[$src] = [
            'startup' => true,
            'version' => '0',
            'pos' => $nextpos
        ];

        if (strpos(strtolower($src), '<style') !== false
                || strpos(strtolower($src), '<link') !== false) {
            $modx->sjscripts[$nextpos] = $src;
            return;
        }

        $modx->sjscripts[$nextpos] = sprintf(
            '<link rel="stylesheet" type="text/css" href="%s" %s/>',
            $src,
            $media ? sprintf('media="%s" ', $media) : ''
        );
    }

    # Registers Client-side JavaScript     - these scripts are loaded at the end of the page unless $startup is true
    function regClientScript(
        $src,
        $options = ['name' => '', 'version' => '0', 'plaintext' => false],
        $startup = false
    )
    {
        global $modx;

        if (empty($src)) {
            return;
        } // nothing to register

        if (!is_array($options)) {
            if (is_bool($options)) {
                $options = ['plaintext' => $options];
            } elseif (is_string($options)) {
                $options = ['name' => $options];
            } else {
                $options = [];
            }
        }
        $name = isset($options['name']) ? strtolower($options['name']) : '';
        $version = $options['version'] ?? '0';
        $plaintext = $options['plaintext'] ?? false;
        $key = $name ? $name : $src;

        $useThisVer = true;
        if (isset($modx->loadedjscripts[$key])) { // a matching script was found
            // if existing script is a startup script, make sure the candidate is also a startup script
            if ($modx->loadedjscripts[$key]['startup']) {
                $startup = true;
            }

            if (empty($name)) {
                $useThisVer = false; // if the match was based on identical source code, no need to replace the old one
            } else {
                $useThisVer = version_compare($modx->loadedjscripts[$key]['version'], $version, '<');
            }

            if ($useThisVer) {
                if ($startup == true && $modx->loadedjscripts[$key]['startup'] == false) {
                    // remove old script from the bottom of the page (new one will be at the top)
                    unset($modx->jscripts[$modx->loadedjscripts[$key]['pos']]);
                } else {
                    // overwrite the old script (the position may be important for dependent scripts)
                    $overwritepos = $modx->loadedjscripts[$key]['pos'];
                }
            } else {
                // Use the original version
                if ($startup == true && $modx->loadedjscripts[$key]['startup'] == false) {
                    // need to move the exisiting script to the head
                    $version = $modx->loadedjscripts[$key][$version];
                    $src = $modx->jscripts[$modx->loadedjscripts[$key]['pos']];
                    unset($modx->jscripts[$modx->loadedjscripts[$key]['pos']]);
                } else {
                    return;
                }
                // the script is already in the right place
            }
        }

        if ($useThisVer && $plaintext != true && (strpos(strtolower($src), "<script") === false)) {
            $src = "\t" . '<script type="text/javascript" src="' . $src . '"></script>';
        }

        if ($startup) {
            $pos = $overwritepos ?? max(array_merge([0], array_keys($modx->sjscripts))) + 1;
            $modx->sjscripts[$pos] = $src;
        } else {
            $pos = $overwritepos ?? max(array_merge([0], array_keys($modx->jscripts))) + 1;
            $modx->jscripts[$pos] = $src;
        }
        $modx->loadedjscripts[$key]['version'] = $version;
        $modx->loadedjscripts[$key]['startup'] = $startup;
        $modx->loadedjscripts[$key]['pos'] = $pos;
    }

    function regClientStartupHTMLBlock($html)
    { // Registers Client-side Startup HTML block
        $options = ['plaintext' => true];
        $startup = true;
        $this->regClientScript($html, $options, $startup);
    }

    function regClientHTMLBlock($html)
    { // Registers Client-side HTML block
        $options = ['plaintext' => true];
        $startup = false;
        $this->regClientScript($html, $options, $startup);
    }

    # Registers Startup Client-side JavaScript - these scripts are loaded at inside the <head> tag
    function regClientStartupScript($src, $options = ['name' => '', 'version' => '0', 'plaintext' => false])
    {
        $startup = true;
        $this->regClientScript($src, $options, $startup);
    }

    // 文書グループの絞り込みの判定の正は ManagerAPI（bypassesDocumentGroups()・canAccessDocument()。#1338）
    function checkPermissions($docid = false, $duplicateDoc = false)
    {
        // 配列など文字列・数値でない値（id[]=1 を渡したときなど）は、権限があるとみなさない
        if (is_array($docid) || is_object($docid)) {
            return false;
        }
        if (is_string($docid) && strpos($docid, ',') !== false) {
            $docid = substr($docid, 0, strpos($docid, ','));
        }

        $allowroot = evo()->config('udperms_allowroot');

        if (manager()->bypassesDocumentGroups()) {
            return true;
        }

        if ($docid == 0 && $allowroot == 1) {
            return true;
        }

        if (!evo()->config('use_udperms')) {
            return true;
        }

        if ($docid === false) {
            return false;
        }
        // 呼び出し元がリクエスト値をそのまま渡すことがあるため、SQL へ入れる前に整数へ揃える
        $docid = (int) $docid;

        $rs = db()->select('parent', '[+prefix+]site_content', "id='{$docid}'");
        $parent = db()->getValue($rs);
        if ($duplicateDoc == true && $parent == 0 && !manager()->canPlaceAtRoot()) {
            return false; // ルートに置けないときは、ルートの文書の複製も止める
        }

        return manager()->canAccessDocument($docid);
    }

    /*
     * Template Variable Data Source @Bindings
     * Created by Raymond Irving Feb, 2005
     */

    function ProcessTVCommand($input, $name = '', $docid = '', $src = 'docform')
    {
        global $modx;
        $docid = (int)$docid ? (int)$docid : $modx->documentIdentifier;
        $input = trim($input);

        if (strpos($input, '@') === 0 && evo()->config('enable_bindings') != 1 && $src === 'docform') {
            return '@Bindings is disabled.';
        }

        [$CMD, $param] = $this->splitTVCommand($input);

        if (!$CMD) {
            return $input;
        }

        $CMD = '@' . trim($CMD);
        $param = trim($param);
        switch ($CMD) {
            case '@PARSE' :
            case '@MODX' :
                if (strpos($param, '[!') !== false) {
                    $param = str_replace(['[!', '!]'], ['[[', ']]'], $param);
                }
                if (strpos($param, '[*') !== false) {
                    $param = $modx->mergeDocumentContent($param);
                }
                if (strpos($param, '[(') !== false) {
                    $param = $modx->mergeSettingsContent($param);
                }
                if (strpos($param, '{{') !== false) {
                    $param = $modx->mergeChunkContent($param);
                }
                if (strpos($param, '[[') !== false) {
                    $param = $modx->evalSnippets($param);
                }
                $output = trim($param);
                break;
            case '@FILE' :
                if (strpos($param, "\n") !== false) {
                    $param = substr($param, 0, strpos($param, "\n"));
                }
                $param = trim($param);
                if ($modx->getExtention($param) === '.php') {
                    $output = 'Could not retrieve PHP file.';
                } else {
                    $file_path = $this->findBindFile($param);
                    if ($file_path === false) {
                        $output = false;
                    } elseif ($modx->getExtention($file_path) === '.php') {
                        $output = 'Could not retrieve PHP file.';
                    } else {
                        $output = @file_get_contents($file_path);
                    }
                }
                if ($output === false) {
                    $output = " Could not retrieve document '{$param}'.";
                }
                break;
            case '@CHUNK' : // retrieve a chunk and process it's content
                $output = $modx->getChunk(trim($param));
                break;
            case '@DOCUMENT' : // retrieve a document and process it's content
            case '@DOC' :
                $param = trim($param);
                $rs = preg_match('/^[1-9][0-9]*$/', $param) ? $modx->getDocument((int)$param) : false;
                if (is_array($rs)) {
                    $output = $rs['content'];
                } else {
                    $output = "Unable to locate document {$param}";
                }
                break;
            case '@SELECT' : // selects a record from the cms database
                $ph = [
                    'dbase' => db()->config['dbase'],
                    'DBASE' => db()->config['dbase'],
                    'prefix' => db()->config['table_prefix'],
                    'PREFIX' => db()->config['table_prefix']
                ];
                $param = $modx->parseText($param, $ph);
                $rs = db()->query("SELECT {$param}");
                if (db()->count($rs) == 0) {
                    return;
                }
                $output = $rs;
                break;
            case '@EVAL' : // evaluates text as php codes return the results
                $output = eval ($param);
                break;
            case '@INHERIT' :
                $output = $param;
                if (empty($docid) && anyv('pid') !== null) {
                    $doc['parent'] = anyv('pid');
                } else {
                    $doc = $modx->getPageInfo($docid, 0, 'id,parent');
                }

                while (is_array($doc) && $doc['parent'] != 0) {
                    $doc = $modx->getPageInfo($doc['parent'], 0, 'id,parent');
                    if (!is_array($doc)) {
                        break;
                    }
                    $tv = $modx->getTemplateVar($name, '*', $doc['id'], null);
                    if (!is_array($tv)) {
                        continue;
                    }
                    $value = (string)$tv['value'];
                    if ($value !== '' && strpos($value, '@INHERIT') !== 0) {
                        $output = $value;
                        break;
                    }
                }
                break;
            case '@DIRECTORY' :
            case '@DIR' :
                $files = [];
                $param = trim($param, '/');
                // @FILE・@INCLUDE と同じ場所の判定。無い・許されない場所は空にする
                $path = $this->resolveBindDirPath(MODX_BASE_PATH . $param);
                if ($path === false) {
                    $output = '';
                    break;
                }

                // 値はサイトのルートからのパス（フォルダーとファイル名の間に / を入れる）
                $prefix = $param === '' ? '' : "{$param}/";
                $dir = dir($path);
                while (($file = $dir->read()) !== false) {
                    if (strpos($file, '.') !== 0) {
                        $files[] = "{$file}=={$prefix}{$file}";
                    }
                }
                asort($files);
                $output = implode('||', $files);
                break;
            case '@NULL' :
            case '@NONE' :
                $output = '';
                break;
            default :
                $output = $input;
                break;
        }
        // support for nested bindings
        if (is_string($output) && strpos($output, '@') === 0 && $output != $input) {
            $output = $this->ProcessTVCommand($output, $name, $docid, $src);
        }

        return $output;
    }

    // separate @ cmd from params
    function splitTVCommand($binding_string)
    {
        if (strpos($binding_string, '@') !== 0) {
            return [null, null];
        }
        if (strpos($binding_string, '@INHERIT') === 0) {
            return ['INHERIT', ''];
        }

        if (strpos($binding_string, '@@EVAL') === 0) {
            $binding_string = substr($binding_string, 1);
        }

        $BINDINGS = explode(',', 'PARSE,MODX,FILE,CHUNK,DOCUMENT,DOC,SELECT,EVAL,INHERIT,DIRECTORY,DIR,NULL,NONE');
        $binding_array = [];
        foreach ($BINDINGS as $CMD) {
            if (strpos($binding_string, "@{$CMD}") !== 0) {
                continue;
            }
            $code = substr($binding_string, strlen($CMD) + 2);
            $binding_array = [$CMD, trim($code)];
            break;
        }
        return $binding_array ?: [null, null];
    }

    function getExtention($str)
    {
        $str = trim($str);
        $str = strtolower($str);
        $pos = strrpos($str, '.');
        if ($pos === false) {
            return false;
        }
        return substr($str, $pos);
    }

    function decodeParamValue($s)
    {
        $s = str_replace(
            ['%3B', '%3D', '%26', '%2C', '%5C'],
            [';', '=', '&', ',', '\\'],
            $s
        );
        return $s;
    }

    // returns an array if a delimiter is present. returns array is a recordset is present
    function parseInput($src, $delim = '||', $type = 'string', $columns = true)
    { // type can be: string, array
        if (db()->isResult($src)) {
            // must be a recordset
            $rows = [];
            db()->numFields($src);
            while ($cols = db()->getRow($src, 'num')) {
                $rows[] = ($columns) ? $cols : implode(' ', $cols);
            }
            return ($type == 'array') ? $rows : implode($delim, $rows);
        }

        if ($type === 'array') {
            return explode($delim, $src);
        }
        return $src;
    }

    function getUnixtimeFromDateString($value)
    {
        $timestamp = false;
        // Check for MySQL or legacy style date
        $date_match_1 = '/^([0-9]{2})-([0-9]{2})-([0-9]{4}) ([0-9]{2}):([0-9]{2}):([0-9]{2})$/';
        $date_match_2 = '/^([0-9]{4})-([0-9]{2})-([0-9]{2}) ([0-9]{2}):([0-9]{2}):([0-9]{2})$/';
        $matches = [];
        if (strpos($value, '-') !== false) {
            if (preg_match($date_match_1, $value, $matches)) {
                $timestamp = mktime(
                    $matches[4],
                    $matches[5],
                    $matches[6],
                    $matches[2],
                    $matches[1],
                    $matches[3]
                );
            } elseif (preg_match($date_match_2, $value, $matches)) {
                $timestamp = mktime(
                    $matches[4],
                    $matches[5],
                    $matches[6],
                    $matches[2],
                    $matches[3],
                    $matches[1]
                );
            }
        }
        // If those didn't work, use strtotime to figure out the date
        if ($timestamp === false || $timestamp === -1) {
            $timestamp = strtotime($value);
        }
        return $timestamp;
    }

    // DISPLAY FORM ELEMENTS
    public function renderFormElement(
        $field_type,
        $field_id,
        $default_text = '',
        $field_elements = '',
        $field_value = '',
        $field_style = '',
        $row = []
    )
    {
        global $modx, $content;

        $field_type = strtolower($field_type);
        $default_text = (string)($default_text ?? '');
        $field_elements = (string)($field_elements ?? '');
        if ($field_value === null) {
            $field_value = '';
        }

        if (isset($content['id'])) {
            global $docObject;
            if ($docObject) {
                $modx->documentObject = $docObject;
            } elseif (!isset($modx->documentObject)) {
                $modx->documentObject = $modx->getDocumentObject('id', $content['id']);
            }

            if (!isset($modx->documentIdentifier)) {
                $modx->documentIdentifier = $content['id'];
            }
        }

        if (strpos($default_text, '<?php') === 0) {
            $default_text = "@@EVAL:\n" . substr($default_text, 6);
        }
        if (is_string($field_value) && strpos($field_value, '<?php') === 0) {
            $field_value = "@@EVAL:\n" . substr($field_value, 6);
        }

        if (strpos($default_text, '@@EVAL') === 0 && $field_value === $default_text) {
            $default_text = eval(trim(substr($default_text, 7)));
            $field_value = $default_text;
        }

        if (in_array($field_type, ['text', 'rawtext', 'email', 'number', 'zipcode', 'tel'])) {
            return $this->rendarFormText($field_type, $field_id, $field_value, $field_style);
        }
        if ($field_type === 'url') {
            return $this->rendarFormUrl($field_id, $field_value, $field_style);
        }

        if (in_array($field_type, ['textarea', 'rawtextarea', 'htmlarea', 'richtext', 'textareamini'])) {
            return $this->rendarFormTextarea($field_type, $field_id, $field_value, $field_style);
        }
        if (in_array($field_type, ['date', 'dateonly'])) {
            return $this->rendarFormDate($field_type, $field_id, $field_value, $field_style, $row);
        }

        if ($field_type === 'image') {
            return $this->rendarFormImage($field_id, $field_value, $field_style);
        }
        if ($field_type === 'file') {
            return $this->rendarFormFile($field_id, $field_value, $field_style);
        }
        if ($field_type === 'hidden') {
            return $this->rendarFormHidden($field_id, $field_value);
        }

        if (strpos($field_elements, '<?php') === 0) {
            $field_elements = "@EVAL:\n" . substr($field_elements, 6);
        }
        if (strpos($field_elements, '@@EVAL') === 0) {
            $field_elements = "@EVAL:\n" . substr($field_elements, 7);
        }

        if (in_array($field_type, ['dropdown', 'listbox', 'listbox-multiple'])) {
            return $this->rendarFormSelect($field_type, $field_id, $field_value, $field_elements);
        }
        if ($field_type === 'checkbox') {
            return $this->rendarFormCheckbox($field_type, $field_id, $field_value, $field_elements);
        }
        if ($field_type === 'option') {
            return $this->rendarFormRadio($field_id, $field_value, $field_elements);
        }
        if ($field_type === 'custom_tv') {
            return $this->rendarFormCustom(
                $field_type,
                $field_id,
                $field_value,
                $field_style,
                $field_elements,
                $default_text
            );
        }

        // the default handler -- for errors, mostly
        if (strpos($field_elements, '@EVAL') === 0) {
            return eval(trim(substr($field_elements, 6)));
        }

        $result = db()->select(
            'snippet',
            '[+prefix+]site_snippets',
            sprintf("name='input:%s'", $field_type)
        );
        if (db()->count($result) == 1) {
            return eval(db()->getValue($result));
        }

        return sprintf(
            '<input type="text" id="tv%s" name="tv%s" value="%s" style="%s" />',
            $field_id,
            $field_id,
            hsc_for_tpl($field_value),
            $modx->hsc($field_style)
        );
    }

    private function rendarFormText($field_type, $field_id, $field_value, $field_style)
    {
        if ($field_type === 'text') {
            $class = 'text';
        } elseif ($field_type === 'number') {
            $class = 'text imeoff';
        } else {
            $class = 'text ' . $field_type;
        }
        return evo()->parseText(
            file_get_contents(MODX_CORE_PATH . 'docvars/inputform/form_text.tpl'),
            [
                'class'  => $class,
                'id'     => 'tv' . $field_id,
                'name'   => 'tv' . $field_id,
                'value'  => hsc_for_tpl($field_value),
                'style'  => $field_style,
                'tvtype' => $field_type
            ]
        );
    }

    private function rendarFormTextarea($field_type, $field_id, $field_value, $field_style)
    {
        return evo()->parseText(
            file_get_contents(MODX_CORE_PATH . 'docvars/inputform/form_textarea.tpl'),
            [
                'id'     => 'tv' . $field_id,
                'name'   => 'tv' . $field_id,
                'value'  => hsc_for_tpl($field_value),
                'style'  => $field_style,
                'tvtype' => $field_type,
                'rows'   => $field_type === 'textareamini' ? '5' : '15'
            ]
        );
    }

    private function rendarFormUrl($field_id, $field_value, $field_style)
    {
        $field_value = (string)$field_value;
        $prefixes = array_combine(tv_url_prefixes(), tv_url_prefixes());
        $selectedPrefix = '--';

        if (preg_match('/^\[~([0-9]+)~\]$/', $field_value, $matches)) {
            $selectedPrefix = 'DocID';
            $field_value = $matches[1];
        } elseif (strpos($field_value, '--') === 0) {
            $field_value = substr($field_value, 2);
        } else {
            foreach ($prefixes as $prefix => $label) {
                if ($prefix === '--' || $prefix === 'DocID') {
                    continue;
                }
                if (strpos($field_value, $prefix) === 0) {
                    $selectedPrefix = $prefix;
                    $field_value = substr($field_value, strlen($prefix));
                    break;
                }
            }
        }

        $options = [];
        foreach ($prefixes as $prefix => $label) {
            $options[] = evo()->parseText(
                '<option value="[+value+]" [+selected+]>[+label+]</option>',
                [
                    'value' => evo()->hsc($prefix),
                    'label' => evo()->hsc($label),
                    'selected' => $prefix === $selectedPrefix ? 'selected="selected"' : ''
                ]
            );
        }

        return evo()->parseText(
            file_get_contents(MODX_CORE_PATH . 'docvars/inputform/form_url.tpl'),
            [
                'id' => evo()->hsc('tv' . $field_id),
                'name' => evo()->hsc('tv' . $field_id),
                'prefix_id' => evo()->hsc('tv' . $field_id . '_prefix'),
                'prefix_name' => evo()->hsc('tv' . $field_id . '_prefix'),
                'options' => implode("\n", $options),
                'value' => hsc_for_tpl($field_value),
                'style' => evo()->hsc($field_style)
            ]
        );
    }

    private function rendarFormDate($field_type, $field_id, $field_value, $field_style, $row = [])
    {
        $format = evo()->config('datetime_format');
        if ($field_type === 'date') {
            $format .= ' hh:mm:00';
        }
        $formName = isset($row['form_name']) ? $row['form_name'] : 'mutate';
        return evo()->parseText(
            file_get_contents(MODX_CORE_PATH . 'docvars/inputform/form_date.tpl'),
            [
                'id' => sprintf(
                    'tv%s',
                    str_replace(['-', '.'], '_', urldecode($field_id))
                ),
                'name'            => 'tv' . $field_id,
                'value'           => $field_value ? hsc_for_tpl($field_value) : '',
                'style'           => evo()->hsc($field_style),
                'tvtype'          => $field_type,
                'form_name'       => evo()->hsc($formName),
                'cal_nodate'      => style('icons_cal_nodate'),
                'yearOffset'      => evo()->config('datepicker_offset'),
                'datetime_format' => $format,
                'timepicker'      => $field_type === 'date' ? 'true' : 'false'
            ]
        );
    }

    private function rendarFormSelect($field_type, $field_id, $field_value, $field_elements)
    {
        $tpl = file_get_contents(MODX_CORE_PATH . 'docvars/inputform/form_list.tpl');
        if ($field_type === 'listbox-multiple' && strpos($tpl, '[+name+][]') === false) {
            $tpl = str_replace('[+name+]', '[+name+][]', $tpl);
        }
        $index_list = $this->ParseInputOptions(
            $this->ProcessTVCommand($field_elements, $field_id, '', 'tvform')
        );
        $field_values = explode('||', $field_value);
        $options = [];
        foreach ($index_list as $item) {
            [$label, $value] = $this->splitOption($item);
            $options[] = evo()->parseText(
                '<option value="[+value+]" [+selected+]>[+label+]</option>',
                [
                    'label' => evo()->hsc($label),
                    'value' => evo()->hsc($value),
                    'selected' => in_array($value, $field_values) ? 'selected="selected"' : ''
                ]
            );
        }
        if ($field_type === 'dropdown') {
            $size = '1';
        } else {
            $size = count($index_list) < 8 ? count($index_list) : 8;
        }
        return evo()->parseText(
            $tpl,
            [
                'options' => implode("\n", $options),
                'id' => 'tv' . $field_id,
                'name' => 'tv' . $field_id,
                'size' => $size,
                'extra' => ($field_type === 'listbox-multiple') ? 'multiple' : ''
            ]
        );
    }

    private function rendarFormCheckbox($field_type, $field_id, $field_value, $field_elements)
    {
        if (!is_array($field_value)) {
            $field_value = explode('||', $field_value);
        }
        $index_list = $this->ParseInputOptions(
            $this->ProcessTVCommand($field_elements, $field_id, '', 'tvform')
        );
        $tpl = file_get_contents(MODX_CORE_PATH . 'docvars/inputform/form_checkbox.tpl');
        $field_html = '';
        $i = 0;
        foreach ($index_list as $item) {
            [$label, $value] = $this->splitOption($item);
            $field_html .= evo()->parseText(
                $tpl,
                [
                    'id' => 'tv' . $field_id . '_' . $i,
                    'name' => 'tv' . $field_id . '[]',
                    'value' => evo()->hsc($value),
                    'tvtype' => $field_type,
                    'label' => evo()->hsc($label),
                    'checked' => $this->isSelected($label, $value, $item, $field_value) ?
                        ' checked' : ''
                ]
            );
            $i++;
        }
        return trim($field_html);
    }

    private function rendarFormRadio($field_id, $field_value, $field_elements)
    {
        $index_list = $this->ParseInputOptions(
            $this->ProcessTVCommand($field_elements, $field_id, '', 'tvform')
        );
        $i = 0;
        $field_html = '';
        $tpl = file_get_contents(MODX_CORE_PATH . 'docvars/inputform/form_radio.tpl');
        foreach ($index_list as $item) {
            [$label, $value] = $this->splitOption($item);
            $field_html .= evo()->parseText(
                $tpl,
                [
                    'i'       => $i,
                    'value'   => evo()->hsc($value),
                    'id'      => $field_id,
                    'checked' => $this->isSelected($label, $value, $item, $field_value)
                        ? 'checked="checked"' : '',
                    'label' => evo()->hsc($label)
                ]
            );
            $i++;
        }
        return $field_html;
    }

    private function rendarFormImage($field_id, $field_value, $field_style)
    {
        return sprintf(
            file_get_contents(MODX_CORE_PATH . 'docvars/inputform/form_image.tpl'),
            $field_id,
            $field_id,
            hsc_for_tpl($field_value),
            evo()->hsc($field_style),
            lang('insert'),
            $field_id
        );
    }

    private function rendarFormFile($field_id, $field_value, $field_style)
    {
        return sprintf(
            file_get_contents(MODX_CORE_PATH . 'docvars/inputform/form_file.tpl'),
            $field_id,
            $field_id,
            hsc_for_tpl($field_value),
            evo()->hsc($field_style),
            lang('insert'),
            $field_id
        );
    }

    private function rendarFormHidden($field_id, $field_value)
    {
        return sprintf(
            '<input type="hidden" id="tv%s" name="tv%s" value="%s" tvtype="%s" />',
            $field_id,
            $field_id,
            hsc_for_tpl($field_value),
            'hidden'
        );
    }

    private function rendarFormCustom($field_type, $field_id, $field_value, $field_style, $field_elements, $default_text)
    {
        $ph['field_type'] = $field_type;
        $ph['field_id'] = $field_id;
        $ph['field_name'] = "tv" . $field_id;
        $ph['name'] = "tv" . $field_id;
        $ph['default_text'] = $default_text;
        $ph['field_value'] = evo()->hsc($field_value);
        $ph['value'] = evo()->hsc($field_value);
        $ph['field_style'] = $field_style;
        $tpl = $this->custom_tv_tpl($field_id, $field_elements, $ph);
        // 定義に差し込む値は、このあとのタグの評価を通るので、値の中のタグが評価されないよう hsc_for_tpl() にする
        $ph['field_value'] = $ph['value'] = hsc_for_tpl($field_value);
        return evo()->evalSnippets(
            evo()->mergeChunkContent(
                evo()->mergeSettingsContent(
                    evo()->mergeDocumentContent(
                        evo()->parseText($tpl, $ph)
                    )
                )
            )
        );
    }

    private function custom_tv_tpl($field_id, $field_elements, $ph)
    {
        // $_lang は @INCLUDE・@EVAL で実行するコードが読むため global に残す
        global $modx, $_lang;
        if (strpos($field_elements, '@FILE') === 0) {
            $path_str = trim(substr($field_elements, 6));
            $lfpos = strpos($path_str, "\n");
            if ($lfpos !== false) {
                $path_str = substr($path_str, 0, $lfpos);
            }
            $path_str = MODX_BASE_PATH . trim($path_str);

            if (!is_file($path_str)) {
                return $path_str . ' does not exist';
            }

            return file_get_contents($path_str);
        }

        if (strpos($field_elements, '@INCLUDE') === 0) {
            $path_str = substr($field_elements, 9);
            if (strpos($path_str, "\n") !== false) {
                $path_str = strstr($path_str, "\n", true);
            }
            $path_str = trim($path_str);
            if (is_file(MODX_BASE_PATH . 'assets/tvs/' . $path_str)) {
                $path = MODX_BASE_PATH . 'assets/tvs/' . $path_str;
            } elseif (is_file(MODX_BASE_PATH . ltrim($path_str, '/'))) {
                $path = MODX_BASE_PATH . ltrim($path_str, '/');
            } else {
                return $path_str . ' does not exist';
            }
            extract($ph);
            ob_start();
            $return = include $path;
            return ob_get_clean() ?: $return;
        }

        if (strpos($field_elements, '@CHUNK') === 0) {
            $chunk_name = trim(substr($field_elements, 7));
            $tpl = $modx->getChunk($chunk_name);
            if ($tpl !== false) {
                return $tpl;
            }
            return sprintf(
                '%s(%s:%s)',
                lang('chunk_no_exist'),
                lang('htmlsnippet_name'),
                $chunk_name
            );
        }

        if (strpos($field_elements, '@EVAL') === 0) {
            extract($ph);
            return eval(
                trim(substr($field_elements, 6))
            );
        }

        if (strpos($field_elements, '@') === 0) {
            return $this->ProcessTVCommand(
                $field_elements,
                $field_id,
                '',
                'tvform'
            );
        }
        return $field_elements;
    }

    function ParseInputOptions($v)
    {
        if (is_array($v)) {
            return $v;
        }

        if (db()->isResult($v)) {
            $a = [];
            while ($cols = db()->getRow($v, 'num')) {
                $a[] = $cols;
            }
            return $a;
        }

        $v = trim($v);
        if (strpos($v, '||') !== false) {
            return explode('||', $v);
        }

        if (strpos($v, "\n") !== false) {
            $v = str_replace("\n", '||', $v);
        } elseif (strpos($v, ',') !== false) {
            $v = str_replace(',', '||', $v);
        }

        return explode('||', $v);
    }

    function splitOption($value)
    {
        if (is_array($value)) {
            $label = $value[0];
            $value = isset($value[1]) ? $value[1] : $value[0];
        } else {
            if (strpos($value, '==') === false) {
                $label = $value;
            } else {
                [$label, $value] = explode('==', $value, 2);
            }
        }
        return [trim($label), trim($value)];
    }

    function isSelected($label, $value, $item, $field_value)
    {
        if (is_array($item)) {
            $item = $item['0'];
        }

        if (strpos($item, '==') !== false && strlen($value) == 0) {
            if (is_array($field_value)) {
                $rs = in_array($label, $field_value);
            } else {
                $rs = ($label === $field_value);
            }
        } else {
            if (is_array($field_value)) {
                $rs = in_array($value, $field_value);
            } else {
                $rs = ($value === $field_value);
            }
        }
        return $rs;
    }

    /**
     * Displays a javascript alert message in the web browser and quit
     *
     * @param string $msg Message to show
     * @param string $url URL to redirect to
     */
    function webAlertAndQuit($msg, $url = "")
    {
        global $modx, $modx_manager_charset;
        // メッセージと URL は <script> 内の JS 文字列リテラルとして埋め込む（js_literal()。addslashes() では </script> などを防げない）。
        // 'javascript:' で始まる $url は、呼び出し側が意図して渡す JS としてそのまま使う
        if (strpos(strtolower($url), 'javascript:') === 0) {
            $fnc = substr($url, 11);
        } elseif ($url) {
            $fnc = 'window.location.href=' . js_literal($url) . ';';
        } elseif (sessionv('previous_request_uri') !== null) {
            $fnc = 'window.location.href=' . js_literal(sessionv('previous_request_uri')) . ';';
        } else {
            $fnc = "history.back(-1);";
        }
        $msg = js_literal($msg);
        echo "<html><head>
            <title>MODX :: Alert</title>
            <meta http-equiv=\"Content-Type\" content=\"text/html; charset={$modx_manager_charset};\">
            " . manager_theme_stylesheets() . "
            <script>
                function __alertQuit() {
                    alert(" . $msg . ");
                    {$fnc}
                }
                window.setTimeout('__alertQuit();',100);
            </script>
            </head><body>
            </body></html>";
        exit;
    }

    function getMimeType($filepath = '')
    {
        $fp = fopen($filepath, 'rb');
        $head = fread($fp, 2);
        fclose($fp);
        $head = mb_convert_encoding($head, '8BIT');

        if ($head === 'BM') {
            return 'image/bmp';
        }

        if ($head === 'GI') {
            return 'image/gif';
        }

        if ($head === chr(0xFF) . chr(0xd8)) {
            return 'image/jpeg';
        }

        if ($head === chr(0x89) . 'P') {
            return 'image/png';
        }

        return false;
    }

    # returns true if the current web user is a member the specified groups
    function isMemberOfWebGroup($groupNames = [])
    {
        if (!is_array($groupNames)) {
            return false;
        }

        // check cache
        $grpNames = sessionv('webUserGroupNames', false);
        if (!is_array($grpNames)) {
            $uid = evo()->getLoginUserID();
            $from = '[+prefix+]webgroup_names wgn' .
                " INNER JOIN [+prefix+]web_groups wg ON wg.webgroup=wgn.id AND wg.webuser='{$uid}'";
            $rs = db()->select('wgn.name', $from);
            $grpNames = db()->getColumn('name', $rs);

            // save to cache
            $_SESSION['webUserGroupNames'] = $grpNames;
        }
        foreach ($groupNames as $k => $v) {
            if (in_array(trim($v), $grpNames, true)) {
                return true;
            }
        }
        return false;
    }

    # Returns a record for the web user
    function getWebUserInfo($uid)
    {
        // 属性の表にも列 id がある。ユーザーの ID は web_users.id なので、後ろに書いて読む
        $field = 'wua.*, wu.id, wu.username, wu.password';
        $from = '[+prefix+]web_users wu INNER JOIN [+prefix+]web_user_attributes wua ON wua.internalkey=wu.id';
        $rs = db()->select($field, $from, 'wu.id=' . (int)$uid);
        $limit = db()->count($rs);
        if ($limit == 1) {
            $row = db()->getRow($rs);
            if (!$row['usertype']) {
                $row['usertype'] = 'web';
            }
            return $row;
        }
        return false;
    }

    # Returns a record for the manager user
    function getUserInfo($uid)
    {
        $rs = db()->select(
            // 属性の表にも列 id がある。ユーザーの ID は manager_users.id なので、後ろに書いて読む
            'attrib.*, user.id, user.username, user.password',
            [
                '[+prefix+]manager_users user',
                'INNER JOIN [+prefix+]user_attributes attrib ON attrib.internalKey=user.id'
            ],
            'user.id=' . (int)$uid
        );
        if (db()->count($rs) == 1) {
            $row = db()->getRow($rs);
            if (!isset($row['usertype'])) {
                $row['usertype'] = 'manager';
            }
            if (!isset($row['failedlogins'])) {
                $row['failedlogins'] = 0;
            }
            return $row;
        }
        return false;
    }

    # Returns current user name
    function getLoginUserName($context = '')
    {
        if ($context && evo()->session($context . 'Validated')) {
            return evo()->session($context . 'Shortname');
        }

        if (evo()->isFrontend() && evo()->session('webValidated')) {
            return evo()->session('webShortname');
        }

        if (evo()->isBackend() && evo()->session('mgrValidated')) {
            return evo()->session('mgrShortname');
        }

        return false;
    }

    # Returns current login user type - web or manager
    function getLoginUserType()
    {
        if (evo()->isFrontend() && evo()->session('webValidated')) {
            return 'web';
        }

        if (evo()->isBackend() && evo()->session('mgrValidated')) {
            return 'manager';
        }

        return '';
    }

    function getDocumentChildrenTVars(
        $parentid   = 0,
        $tvidnames  = '*',
        $published  = 1,
        $docsort    = 'menuindex',
        $docsortdir = 'ASC',
        $tvfields   = '*',
        $tvsort     = 'rank',
        $tvsortdir  = 'ASC'
    )
    {
        global $modx;

        $docs = $modx->getDocumentChildren(
            $parentid,
            $published,
            0,
            '*',
            '',
            $docsort,
            $docsortdir
        );
        if (!$docs) {
            return false;
        }

        foreach ($docs as $doc) {
            $result[] = $modx->getTemplateVars(
                $tvidnames,
                $tvfields,
                $doc['id'],
                $published
            );
        }
        return $result;
    }

    function getDocumentChildrenTVarOutput(
        $parentid = 0,
        $tvidnames = '*',
        $published = 1,
        $docsort = 'menuindex',
        $docsortdir = 'ASC'
    )
    {
        global $modx;

        $docs = $modx->getDocumentChildren($parentid, $published, 0, '*', '', $docsort, $docsortdir);
        if (!$docs) {
            return false;
        }

        $result = [];
        foreach ($docs as $doc) {
            $tvs = $modx->getTemplateVarOutput($tvidnames, $doc['id'], $published, '', '');
            if ($tvs) {
                $result[$doc['id']] = $tvs;
            } // Use docid as key - netnoise 2006/08/14
        }
        return $result;
    }

    /**
     * 直下の子の行。文書グループの権限で絞る（表側は privateweb、管理画面は documentAccessCondition()）。
     * 公開・非公開でも削除済みでも絞らない。$where を渡すと、その条件だけを使う。
     * 公開中で削除されていない子だけなら getActiveChildren()。使い分けは assets/docs/method-index.md の「文書の木をたどる」
     */
    function getAllChildren(
        $id = 0,
        $sort = 'menuindex',
        $dir = 'ASC',
        $fields = 'id, pagetitle, description, parent, alias, menutitle',
        $where = false
    )
    {
        global $modx;
        static $cache = [];

        // 引数の型と並びをそのまま残すキーにする（ハッシュにすると別の引数が同じキーになりうる）
        $cacheKey = serialize([(string) $id, $sort, $dir, $fields, $where]);
        if (isset($cache[$cacheKey])) {
            return $cache[$cacheKey];
        }

        // modify field names to use sc. table reference
        $fields = $modx->join(',', explode(',', $fields), 'sc.');
        $sort = $modx->join(',', explode(',', $sort), 'sc.');

        // build query
        $from = '[+prefix+]site_content sc LEFT JOIN [+prefix+]document_groups dg on dg.document = sc.id';
        if ($where === false) {
            if ($modx->isFrontend()) {
                // 絞り込みを受けない管理者は条件なし（#1338）
                $access = '';
                if (!$modx->managerBypassesDocumentGroups()) {
                    $access = 'sc.privateweb=0';
                    if ($modx->getUserDocGroups()) {
                        $access .= sprintf(
                            ' OR dg.document_group IN (%s)',
                            implode(',', $modx->getUserDocGroups())
                        );
                    }
                }
            } else {
                $access = manager()->documentAccessCondition('sc');
            }
            $where = sprintf('sc.parent=%d', $id);
            if ($access !== '') {
                $where .= " AND ({$access})";
            }
            $where .= ' GROUP BY sc.id';
        }
        $orderby = "{$sort} {$dir}";
        $result = db()->select("DISTINCT {$fields}", $from, $where, $orderby);
        $resourceArray = [];
        while ($row = db()->getRow($result)) {
            $resourceArray[] = $row;
        }

        $cache[$cacheKey] = $resourceArray;

        return $resourceArray;
    }

    /**
     * 直下の子の行のうち、公開中で削除されていないもの。文書グループの権限で絞る。
     * 公開・削除の状態を引数で選ぶなら getDocumentChildren()。使い分けは assets/docs/method-index.md の「文書の木をたどる」
     */
    function getActiveChildren(
        $id = 0,
        $sort = 'menuindex',
        $dir = 'ASC',
        $fields = 'id, pagetitle, description, parent, alias, menutitle'
    )
    {
        global $modx;
        static $cache = [];

        // 引数の型と並びをそのまま残すキーにする（ハッシュにすると別の引数が同じキーになりうる）
        $cacheKey = serialize([(string) $id, $sort, $dir, $fields]);
        if (isset($cache[$cacheKey])) {
            return $cache[$cacheKey];
        }
        $where = [
            sprintf('sc.parent=%d', $id),
            'AND sc.published=1',
            'AND sc.deleted=0'
        ];
        if ($modx->isFrontend()) {
            if ($modx->getUserDocGroups()) {
                $where[] = sprintf(
                    "AND (sc.privateweb=0 OR dg.document_group IN (%s))",
                    implode(',', $modx->getUserDocGroups())
                );
            } else {
                $where[] = 'AND sc.privateweb=0';
            }
        } else {
            $cond = manager()->documentAccessCondition('sc');
            if ($cond !== '') {
                $where[] = 'AND ' . $cond;
            }
        }
        $where[] = "GROUP BY sc.id";

        $resourceArray = $modx->getAllChildren($id, $sort, $dir, $fields, $where);

        $cache[$cacheKey] = $resourceArray;

        return $resourceArray;
    }

    /**
     * 直下の子の行。公開・削除の状態を $published・$deleted で選び、文書グループの権限で絞る。
     * $customWhere は SQL にそのまま入るので、呼び出し側で値を安全にしてから渡す。使い分けは assets/docs/method-index.md の「文書の木をたどる」
     */
    function getDocumentChildren(
        $parentid = 0,
        $published = 1,
        $deleted = 0,
        $fields = '*',
        $customWhere = '',
        $sort = 'menuindex',
        $dir = 'ASC',
        $limit = ''
    )
    {
        global $modx;

        // modify field names to use sc. table reference
        $fields = $modx->join(',', explode(',', $fields), 'sc.');

        $from = '[+prefix+]site_content sc LEFT JOIN [+prefix+]document_groups dg on dg.document = sc.id';

        if ($modx->isFrontend()) {
            $access = 'sc.privateweb=0';
            if ($docgrp = $modx->getUserDocGroups()) {
                $access .= sprintf(' OR dg.document_group IN (%s)', implode(',', $docgrp));
            }
        } else {
            // 管理画面側の判定は ManagerAPI に置く（#1338）
            $access = manager()->documentAccessCondition('sc');
        }

        $_ = [];
        $_[] = sprintf('sc.parent=%d', $parentid);
        $_[] = sprintf('sc.published=%d', $published);
        $_[] = sprintf('sc.deleted=%d', $deleted);
        if ($customWhere != '') {
            $_[] = $customWhere;
        }
        if ($access != '') {
            $_[] = "({$access})";
        }
        $where = implode(' AND ', $_) . ' GROUP BY sc.id';

        if (strpos($sort, ',') !== false) {
            $orderby = $modx->join(',', explode(',', $sort), 'sc.');
        } else {
            $orderby = "{$sort} {$dir}";
        }

        $result = db()->select("DISTINCT {$fields}", $from, $where, $orderby, $limit);
        $resourceArray = [];
        while ($row = db()->getRow($result)) {
            $resourceArray[] = $row;
        }
        return $resourceArray;
    }

    function getPreviewObject($input = [])
    {
        global $modx;

        try {
            if ($modx->previewObject) {
                return $modx->previewObject;
            }

            if (!isset($input['id']) || empty($input['id'])) {
                $input['id'] = evo()->config('site_start');
            }

            $modx->documentIdentifier = $input['id'];

            $rs = db()->select(
                'id,name,type,display,display_params',
                '[+prefix+]site_tmplvars'
            );
            $tvname = [];
            while ($row = db()->getRow($rs)) {
                $tvid = 'tv' . $row['id'];
                $tvname[$tvid] = ['name' => $row['name'], 'type' => $row['type']];
            }

        foreach ($input as $k => $v) {
            if (isset($tvname[$k])) {
                if (is_array($v)) {
                    $v = implode('||', $v);
                }
                $name = $tvname[$k]['name'];
                $prefix_key = "{$k}_prefix";
                if (($tvname[$k]['type'] ?? '') === 'url' && isset($input[$prefix_key])) {
                    $v = normalize_url_tv_value($v, $input[$prefix_key]);
                }
                unset($input[$k]);
                $input[$name] = $v;
                continue;
            }
            if ($k === 'ta') {
                $input['content'] = $v;
                unset($input['ta']);
            }
        }

        // フォームに無い日付（下書きの画面など）は足さず、文書の値のままにする
        foreach (['pub_date', 'unpub_date', 'publishedon'] as $dateKey) {
            if (array_key_exists($dateKey, $input)) {
                $input[$dateKey] = evo()->toTimeStamp($input[$dateKey]);
            }
        }

        $modx->previewObject = $input;

            return $modx->previewObject;

        } catch (Throwable $e) {
            $modx->logEvent(
                0,
                3,
                "getPreviewObject: Error occurred - " . $e->getMessage() . " in " . $e->getFile() . " line " . $e->getLine(),
                'getPreviewObject - Error'
            );
            return [];
        }
    }

    /**
     * プレビュー用の一時的な下書きの置き場（セッション preview_drafts）の決まり。
     * 書く storePreviewDraft() と読む loadPreviewDraft() はこの 1 組だけを使う。
     */
    private static function previewDraftPolicy()
    {
        return ['max' => 5, 'ttl' => 3600];
    }

    /**
     * 編集中の値を getPreviewObject() と同じ規則で変換し、プレビュー用の下書きとして置く。
     *
     * @param int   $docid 対象の文書 ID
     * @param array $input 編集フォームの値
     * @param string|null $reuseKey 使い回すキー。同じ文書の下書きとして本人のセッションにあれば内容を上書きして同じキーを返し、無い・形が違う・別文書・期限切れなら新しいキーを作る
     * @return string 32 桁の hex のキー
     * @throws RuntimeException 下書きを作れないとき
     */
    public function storePreviewDraft($docid, array $input, $reuseKey = null)
    {
        $policy = self::previewDraftPolicy();
        $drafts = $this->purgePreviewDrafts((array)sessionv('preview_drafts'));

        $data = $this->getPreviewObject($input);
        if (!$data) {
            // 変換に失敗すると空が返る。空の下書きを置くと保存済みのページが黙って出る
            throw new RuntimeException('Failed to build the preview draft');
        }
        if (
            is_string($reuseKey)
            && preg_match('/^[0-9a-f]{32}$/', $reuseKey)
            && isset($drafts[$reuseKey])
            && (int)$drafts[$reuseKey]['docid'] === (int)$docid
        ) {
            $key = $reuseKey;
            // 上書きしたものは新しい扱いにするため、末尾へ移す
            unset($drafts[$key]);
        } else {
            $key = bin2hex(random_bytes(16));
        }
        $drafts[$key] = [
            'docid' => (int)$docid,
            'created' => time(),
            'data' => $data,
        ];
        // 上限を超えたら古いものから消す（連想配列は挿入順を保つ）
        while (count($drafts) > $policy['max']) {
            reset($drafts);
            unset($drafts[key($drafts)]);
        }
        sessionv('*preview_drafts', $drafts);

        return $key;
    }

    /**
     * プレビュー用の下書きを読む。無い・期限切れ・文書が違うときは false。
     *
     * @param string $key   storePreviewDraft() が返したキー
     * @param int    $docid プレビューしようとしている文書の ID
     * @return array|false
     */
    public function loadPreviewDraft($key, $docid)
    {
        if (!is_string($key) || !preg_match('/^[0-9a-f]{32}$/', $key)) {
            return false;
        }
        $all = (array)sessionv('preview_drafts');
        $drafts = $this->purgePreviewDrafts($all);
        if ($drafts !== $all) {
            sessionv('*preview_drafts', $drafts);
        }
        if (!isset($drafts[$key]) || (int)$drafts[$key]['docid'] !== (int)$docid) {
            return false;
        }
        return (array)$drafts[$key]['data'];
    }

    private function purgePreviewDrafts(array $drafts)
    {
        $limit = time() - self::previewDraftPolicy()['ttl'];
        foreach ($drafts as $key => $draft) {
            if (!is_array($draft) || (int)($draft['created'] ?? 0) < $limit) {
                unset($drafts[$key]);
            }
        }
        return $drafts;
    }

    function loadLexicon($target = 'manager')
    {
        $langname = evo()->config('manager_language', 'en');

        if ($target === 'manager') {
            global $_lang, $modx_manager_charset, $modx_lang_attribute, $modx_textdir;
            $_lang = $this->getLexicon($langname);
            $modx_manager_charset = 'UTF-8';
            $modx_lang_attribute = $_lang['lang_attribute'] ?? 'en';
            $modx_textdir = $_lang['textdir'] ?? 'ltr';
            return;
        }

        if ($target === 'locale') {
            global $_lc;
            $path = MODX_CORE_PATH . 'lang/locale/';
        } else {
            $path = $target;
        }

        $file_path = $this->languageFile($path, $langname);
        if ($file_path !== '') {
            include_once($file_path);
        }
    }

    /**
     * 言語のコード（言語ファイルの名前と manager_language の値の形）か
     *
     * ja・en・pt-BR・zh-Hant の形だけを通す。旧い名前（japanese-utf8 など）は合わない。
     * 言語のコードを使ってファイルのパスを組み立てる前の確認は、これか languageFile() で行う。
     * 言語ファイルの読み方の一覧は assets/docs/method-index.md の「言語ファイルを読む」
     *
     * @param mixed $code
     * @return bool
     */
    function isLanguageCode($code)
    {
        return is_string($code) && preg_match('/\A[a-z]{2,3}(?:-[A-Za-z0-9]{2,8})*\z/', $code) === 1;
    }

    /**
     * 言語のコードに対応する言語ファイル（{$dir}{$code}.php）のパスを返す
     *
     * コードの形に合わない、またはファイルが無いときは空文字
     *
     * @param string $dir 言語ファイルのフォルダ
     * @param mixed $code 言語のコード（ja・en など）
     * @return string
     */
    function languageFile($dir, $code)
    {
        if (!$this->isLanguageCode($code)) {
            return '';
        }
        $file_path = rtrim($dir, '/') . '/' . $code . '.php';
        return is_file($file_path) ? $file_path : '';
    }

    /**
     * 管理画面の言語の配列を返す。英語を読んでから、指定した言語で上書きする
     *
     * 1 つのファイルだけを、英語で補わずに読むときは readLexiconFile()。
     * 使い分けは assets/docs/method-index.md の「言語ファイルを読む」
     *
     * @param string|null $langname 言語のコード（ja・en など。省略時は manager_language の設定）
     * @return array
     */
    function getLexicon($langname = null)
    {
        $langname = $langname ?: evo()->config('manager_language', 'en');
        $path = MODX_CORE_PATH . 'lang/';
        $lexicon = $this->readLexiconFile($path . 'en.php');
        if ($langname === 'en') {
            return $lexicon;
        }
        $file_path = $this->languageFile($path, $langname);
        if ($file_path === '') {
            return $lexicon;
        }
        return array_merge($lexicon, $this->readLexiconFile($file_path));
    }

    /**
     * 言語ファイルを 1 つ読み、配列で返す（英語で補わない）
     *
     * `return [...]` で配列を返す形と、`$_lang` に書き込む古い形の両方を読める。
     * 古い形の $modx_lang_attribute・$modx_textdir は、lang_attribute・textdir のキーにする。
     * 英語で補った配列は getLexicon()。使い分けは assets/docs/method-index.md の「言語ファイルを読む」
     *
     * @param string $file_path
     * @return array
     */
    function readLexiconFile($file_path)
    {
        if (!is_file($file_path)) {
            return [];
        }
        return (static function () {
            $_lang = [];
            $result = include func_get_arg(0);
            if (is_array($result)) {
                return $result;
            }
            if (isset($modx_lang_attribute)) {
                $_lang['lang_attribute'] = $modx_lang_attribute;
            }
            if (isset($modx_textdir)) {
                $_lang['textdir'] = $modx_textdir;
            }
            return $_lang;
        })($file_path);
    }

    function snapshot($filename = '', $target = '')
    {
        if (is_array($filename)) {
            $target = $filename['target'] ?? '';
            $filename = $filename['filename'] ?? '';
        }
        $filename = (string)$filename;

        if (strpos($filename, '/') !== false || strpos($filename, '\\') !== false) {
            return false;
        }
        $target = substr(strtolower((string)$target), 0, 1);

        include_once MODX_CORE_PATH . 'backup_manager.class.inc.php';
        $backup = new EvoBackupManager();
        $filename = $backup->store()->normalizeName($filename);
        if ($filename !== '' && !$backup->store()->isValidFilename($filename)) {
            return false;
        }

        // target が c のときはコンテンツのテーブルだけを書き出す
        if ($backup->createSnapshot($filename, ['contentsOnly' => $target === 'c']) === false) {
            return false;
        }
        return filesize($backup->createdPath());
    }

    /**
     * Returns the MODX version information as version, branch, release date and full application name.
     *
     * @return array
     */

    function getVersionData($data = null)
    {
        global $modx;
        if (!$modx->version || !is_array($modx->version)) {
            //include for compatibility modx version < 1.0.10
            include MODX_CORE_PATH . 'version.inc.php';
            $modx->version = [];
            $modx->version['version'] = $modx_version ?? '';
            $modx->version['branch'] = $modx_branch ?? '';
            $modx->version['release_date'] = $modx_release_date ?? '';
            $modx->version['full_appname'] = $modx_full_appname ?? '';
            $modx->version['new_version'] = evo()->config('newversiontext', '');
        }
        return ($data !== null && is_array($modx->version) && isset($modx->version[$data])) ? $modx->version[$data] : $modx->version;
    }

    function genTokenString($seed = '')
    {
        static $tokenString = null;
        if ($tokenString) {
            return $tokenString;
        }
        if (!$seed) {
            $seed = md5(mt_rand());
        }
        $_ = str_split($seed, 5);
        $p = [];
        foreach ($_ as $v) {
            $p[] = base_convert($v, 16, 36);
        }
        $tokenString = substr(
            implode('', $p),
            0,
            12
        );
        return $tokenString;
    }

    function setCacheRefreshTime($unixtime = 0)
    {
        if ($unixtime == 0) {
            return;
        }
        if (!db()->isConnected() || !db()->tableExists('[+prefix+]system_settings')) {
            return;
        }
        include_once MODX_CORE_PATH . 'cache_sync.class.php';
        $cache = new synccache();
        $cache->setCacheRefreshTime($unixtime);
        $cache->publishBasicConfig();
    }

    /*
     * TV の値などで受け取った、サイトの中のファイル（$isDir なら フォルダー）を指すパスか URL を実パスにする。
     * - サイトの URL（MODX_SITE_URL）や MODX_BASE_URL で始まる値は、その部分を除いてサイトのルートからのパスとみなす
     * - サイトのルートの絶対パス（MODX_BASE_PATH で始まる値）はそのまま使う。それ以外はサイトのルートからの相対パス
     * - ほかのホストの URL は扱わない
     * ファイルブラウザが返す値は名前を URL エンコードしているため、まずそのままの値で探し、
     * 無ければ rawurldecode() した値で探す（% を含む昔の名前を壊さないよう、そのままの値を先にする）。
     * 場所の確かめは resolveBindFilePath() / resolveBindDirPath() と同じ（サイトのルートの下で、管理画面の下・読まない場所ではない）。
     * $extraRoot（フォルダーのパス）を渡すと、サイトのルートの外にある実パスでも、その実体の下なら返す（メディアの置き場をシンボリックリンクで
     * サイトの外へ出した構成のため。隠しファイル・隠しフォルダーは除く）。どのフォルダーを許すかは呼び出し側が決める
     */
    function resolveSitePath($value, $isDir = false, $extraRoot = '')
    {
        $value = str_replace('\\', '/', trim((string) $value));
        if ($value === '' || strpos($value, "\0") !== false) {
            return false;
        }

        $base = str_replace('\\', '/', MODX_BASE_PATH);
        if (strpos($value, MODX_SITE_URL) === 0) {
            $value = $base . ltrim(substr($value, strlen(MODX_SITE_URL)), '/');
        } elseif (strpos($value, $base) !== 0) {
            if (strpos($value, '//') === 0 || preg_match('@^[a-z][a-z0-9+.\-]*:@i', $value)) {
                return false;
            }
            if (MODX_BASE_URL !== '' && strpos($value, MODX_BASE_URL) === 0) {
                $value = substr($value, strlen(MODX_BASE_URL));
            }
            $value = $base . ltrim($value, '/');
        }

        $candidates = [$value];
        $decoded = rawurldecode($value);
        if ($decoded !== $value) {
            $candidates[] = $decoded;
        }
        foreach ($candidates as $candidate) {
            $real = $isDir ? $this->resolveBindDirPath($candidate) : $this->resolveBindFilePath($candidate);
            if ($real === false && $extraRoot !== '') {
                $real = $this->resolvePathUnderRoot($candidate, $extraRoot, $isDir);
            }
            if ($real !== false) {
                return $real;
            }
        }

        return false;
    }

    /*
     * $path の実パスが、フォルダー $root の実体の下にあるファイル（$isDir ならフォルダー）なら、その実パスを返す
     * （フォルダーは末尾に / を付ける）。$root から下の名前に、隠しファイル・隠しフォルダー（. で始まる名前）があれば返さない。
     * サイトのルートの下の実パスは返さない（サイトの中は resolveBindFilePath() / resolveBindDirPath() の決まりだけで決め、
     * 管理画面の下・読まない場所をここで通さない）
     */
    private function resolvePathUnderRoot($path, $root, $isDir)
    {
        $real = realpath($path);
        $realRoot = realpath($root);
        $base = realpath(MODX_BASE_PATH);
        if ($real === false || $realRoot === false || $base === false || !is_dir($realRoot)) {
            return false;
        }
        if ($isDir ? !is_dir($real) : !is_file($real)) {
            return false;
        }

        $real = str_replace('\\', '/', $real);
        $realRoot = rtrim(str_replace('\\', '/', $realRoot), '/') . '/';
        $base = rtrim(str_replace('\\', '/', $base), '/') . '/';
        $check = $isDir ? rtrim($real, '/') . '/' : $real;
        if (strpos(strtolower($check), strtolower($base)) === 0) {
            return false;
        }
        if (strpos($check, $realRoot) !== 0) {
            return false;
        }
        foreach (explode('/', substr($check, strlen($realRoot))) as $segment) {
            if (strpos($segment, '.') === 0) {
                return false;
            }
        }

        return $isDir ? $check : $real;
    }

    /*
     * バインドで読むファイルの場所の判定。
     * 実パスがサイトのルートの下で、管理画面の下ではないときだけ実パスを返す。
     */
    function resolveBindFilePath($path)
    {
        $path = str_replace('\\', '/', trim((string) $path));
        if ($path === '' || strpos($path, "\0") !== false) {
            return false;
        }

        $real = realpath($path);
        $base = realpath(MODX_BASE_PATH);
        if ($real === false || $base === false || !is_file($real)) {
            return false;
        }

        $real = str_replace('\\', '/', $real);
        $base = rtrim(str_replace('\\', '/', $base), '/') . '/';
        if (strpos($real, $base) !== 0) {
            return false;
        }

        // 拒む側の判定は、大文字小文字を区別しないファイルシステムに備えてそろえて比べる
        $lower = strtolower($real);

        $manager = realpath(MODX_MANAGER_PATH);
        if ($manager !== false) {
            $manager = strtolower(rtrim(str_replace('\\', '/', $manager), '/')) . '/';
            if (strpos($lower, $manager) === 0) {
                return false;
            }
        }

        if ($this->isBindDeniedPath($real)) {
            return false;
        }

        return $real;
    }

    /*
     * resolveBindFilePath() のディレクトリ版。
     * 実パスがサイトのルートの下で、管理画面の下・読まない場所ではないときだけ、末尾に / を付けた実パスを返す。
     */
    function resolveBindDirPath($path)
    {
        $path = str_replace('\\', '/', trim((string) $path));
        if ($path === '' || strpos($path, "\0") !== false) {
            return false;
        }

        $real = realpath($path);
        $base = realpath(MODX_BASE_PATH);
        if ($real === false || $base === false || !is_dir($real)) {
            return false;
        }

        $real = rtrim(str_replace('\\', '/', $real), '/') . '/';
        $base = rtrim(str_replace('\\', '/', $base), '/') . '/';
        if (strpos($real, $base) !== 0) {
            return false;
        }

        $manager = realpath(MODX_MANAGER_PATH);
        if ($manager !== false) {
            $manager = strtolower(rtrim(str_replace('\\', '/', $manager), '/')) . '/';
            if (strpos(strtolower($real), $manager) === 0) {
                return false;
            }
        }

        if ($this->isBindDeniedPath($real)) {
            return false;
        }

        return $real;
    }

    /*
     * $path の実パスが、ディレクトリ $dir の実パスの下にあるファイルなら、その実パスを返す。
     * 名前をつないで組み立てたパスが、そのディレクトリから外れていないかを確かめるのに使う。
     */
    function resolveFileUnderDir($path, $dir)
    {
        $path = (string) $path;
        $dir = (string) $dir;
        if ($path === '' || $dir === '' || strpos($path, "\0") !== false || strpos($dir, "\0") !== false) {
            return false;
        }

        $real = realpath($path);
        $real_dir = realpath($dir);
        if ($real === false || $real_dir === false || !is_file($real) || !is_dir($real_dir)) {
            return false;
        }

        $real = str_replace('\\', '/', $real);
        $real_dir = rtrim(str_replace('\\', '/', $real_dir), '/') . '/';
        if (strpos($real, $real_dir) !== 0) {
            return false;
        }

        return $real;
    }

    /*
     * サイトのルートの下の実パスのうち、バインドで読まない場所かどうか。
     * . で始まる区切りを含む場所と、バックアップ・スナップショットの置き場所が対象。
     * 管理画面の下かどうかは、呼び出し側が判断する。
     */
    function isBindDeniedPath($real)
    {
        $real = str_replace('\\', '/', (string) $real);
        $base = realpath(MODX_BASE_PATH);
        if ($base === false) {
            return true;
        }
        $base = rtrim(str_replace('\\', '/', $base), '/') . '/';
        if (strpos($real, $base) !== 0) {
            return true;
        }

        $relative = substr($real, strlen($base));
        foreach (explode('/', $relative) as $segment) {
            if (strpos($segment, '.') === 0) {
                return true;
            }
        }

        $lower = strtolower($real);
        foreach ($this->getBindDenyDirs() as $deny_dir) {
            if (strpos($lower, $deny_dir) === 0) {
                return true;
            }
        }

        return false;
    }

    /*
     * バインドで読まない置き場所（スナップショットの保存先と、以前の置き場所、temp/upgrade/）の実パスの一覧。
     * 小文字にそろえ、末尾に / を付けて返す。存在しない場所は含めない。
     */
    function getBindDenyDirs()
    {
        include_once MODX_CORE_PATH . 'snapshot_store.class.inc.php';
        $dirs = (new EvoSnapshotStore())->denyDirs();
        // system:upgrade のバックアップ（config.inc.php などを含む）と作業用のディレクトリ
        $upgrade = realpath(MODX_BASE_PATH . 'temp/upgrade');
        if ($upgrade !== false && is_dir($upgrade)) {
            $dirs[] = strtolower(rtrim(str_replace('\\', '/', $upgrade), '/')) . '/';
        }
        return $dirs;
    }

    /*
     * @FILE・@INCLUDE の指定から読むファイルを探す。
     * 絶対パス、サイトのルートからの相対、assets/templates/ からの相対、作業ディレクトリからの相対の順に探し、
     * 場所の判定を通った最初の実パスを返す。
     */
    function findBindFile($str)
    {
        $str = str_replace('\\', '/', trim((string) $str));
        if ($str === '') {
            return false;
        }

        if (strpos($str, '/') === 0) {
            $candidates = [$str, MODX_BASE_PATH . trim($str, '/')];
        } else {
            // 最後は作業ディレクトリからの相対（管理画面では manager/ から）。場所の判定は同じ
            $candidates = [MODX_BASE_PATH . $str, MODX_BASE_PATH . 'assets/templates/' . $str, $str];
        }

        foreach ($candidates as $candidate) {
            $file_path = $this->resolveBindFilePath($candidate);
            if ($file_path !== false) {
                return $file_path;
            }
        }

        return false;
    }

    function atBind($str = '')
    {
        if (strpos($str, '@') !== 0) {
            return $str;
        }

        if (strpos($str, '@FILE') === 0) {
            return $this->atBindFile($str);
        }
        if (strpos($str, '@URL') === 0) {
            return $this->atBindUrl($str);
        }
        if (strpos($str, '@INCLUDE') === 0) {
            return $this->atBindInclude($str);
        }

        return $str;
    }

    function atBindFile($str = '')
    {
        if (strpos($str, '@FILE') !== 0) {
            return $str;
        }
        $str = trim($str);
        if (strpos($str, "\n") !== false) {
            $str = substr($str, 0, strpos($str, "\n"));
        }

        $str = substr($str, 6);
        $str = trim($str);
        $file_path = $this->findBindFile($str);

        if (!$file_path) {
            return false;
        }

        if (evo()->getExtention($file_path) === '.php') {
            return 'Could not retrieve PHP file.';
        }

        $content = file_get_contents($file_path);
        if (!$content) {
            return '';
        }

        global $recent_update;
        if ($recent_update < filemtime($file_path)) {
            evo()->clearCache();
        }
        $base_path = str_replace('\\', '/', (string) realpath(MODX_BASE_PATH));
        if (!evo()->template_path && strpos($file_path, rtrim($base_path, '/') . '/assets/templates/') === 0) {
            evo()->template_path = $file_path . '/';
        }

        return $content;
    }

    function atBindUrl($str = '')
    {
        if (strpos($str, '@URL') !== 0) {
            return $str;
        }

        $str = trim($str);
        $pos = strpos($str, "\n");
        if ($pos) {
            $str = substr($str, 0, $pos);
        }

        $str = substr($str, 5);
        $str = trim($str);
        if (strpos($str, 'http') !== 0) {
            return 'Error @URL';
        }

        return file_get_contents($str);
    }

    function atBindInclude($str = '')
    {
        if (strpos($str, '@INCLUDE') !== 0) {
            return $str;
        }
        $str = trim($str);
        if (strpos($str, "\n") !== false) {
            $str = substr($str, 0, strpos($str, "\n"));
        }

        $str = substr($str, 9);
        $str = trim($str);
        $file_path = $this->findBindFile($str);
        // PHP として読み込むので、.php だけを対象にする
        if (!$file_path || !is_file($file_path) || $this->getExtention($file_path) !== '.php') {
            return false;
        }

        // 読み込むファイルからは $modx でパーサーを使える（@INCLUDE で読むテンプレートなどの PHP が前提にしている）
        $modx = evo();
        ob_start();
        $result = include($file_path);
        if ($result === 1) {
            $result = '';
        }
        $content = ob_get_clean();
        if (!$content && $result) {
            $content = $result;
        }
        return $content;
    }

    function setOption($key, $value = '')
    {
        global $modx;

        $modx->config[$key] = $value;
    }

    function getOption($key, $default = null, $options = null, $skipEmpty = false)
    {
        global $modx;

        $option = $default;

        if (strpos($key, ',') !== false) {
            $key = explode(',', $key);
        }
        if (is_array($key)) {
            if (!is_array($option)) {
                $default = $option;
                $option = [];
            }
            foreach ($key as $k) {
                $k = trim($k);
                $option[$k] = $this->getOption($k, $default, $options);
            }
            return $option;
        }

        if (is_string($key) && $key) {
            if (is_array($options) && array_key_exists($key,
                    $options) && (!$skipEmpty || ($skipEmpty && $options[$key] !== ''))) {
                return $options[$key];
            }
            if (is_array($modx->config) && array_key_exists($key,
                    $modx->config) && (!$skipEmpty || ($skipEmpty && $modx->config[$key] !== ''))) {
                return $modx->config[$key];
            }
        }
        return $option;
    }

    function regOption($key, $value = '')
    {
        global $modx;

        $modx->config[$key] = $value;
        $f['setting_name'] = $key;
        $f['setting_value'] = db()->escape($value);
        $key = db()->escape($key);
        $rs = db()->select('*', '[+prefix+]system_settings', "setting_name='{$key}'");

        if (db()->count($rs) == 0) {
            db()->insert($f, '[+prefix+]system_settings');
            $diff = $modx->db->getAffectedRows();
            if (!$diff) {
                $modx->messageQuit('Error while inserting new option into database.', $modx->db->lastQuery);
                exit();
            }
        } else {
            db()->update($f, '[+prefix+]system_settings', "setting_name='{$key}'");
        }

        $modx->getSettings();
    }

    function mergeInlineFilter($content)
    {
        global $modx;

        if (strpos($content, '[+@') === false) {
            return $content;
        }

        $fstart = $modx->getMicroTime();

        $matches = $modx->getTagsFromContent($content, '[+@', '+]');
        if (!$matches) {
            return $content;
        }

        $replace = [];
        foreach ($matches['1'] as $i => $key) {
            $delim = substr($key, 0, 1);
            switch ($delim) {
                case '"':
                case '`':
                case "'":
                    if (substr_count($key, $delim) == 1) {
                        break;
                    }
                    $key = substr($key, 1);
                    [$body, $remain] = explode($delim, $key, 2);
                    $key = str_replace(':', hash('crc32b', ':'), $body) . $remain;
            }
            if (strpos($key, ':') !== false) {
                [$key, $modifiers] = explode(':', $key, 2);
            } else {
                $modifiers = false;
            }
            if (strpos($key, hash('crc32b', ':')) !== false) {
                $key = str_replace(hash('crc32b', ':'), ':', $key);
            }
            $value = $key;
            if ($modifiers !== false) {
                evo()->loadExtension('MODIFIERS');
                $value = $modx->filter->phxFilter($key, $value, $modifiers);
            }
            $replace[$i] = $value;
        }

        $content = str_replace($matches['0'], $replace, $content);
        if ($modx->debug) {
            $_ = implode(', ', $matches['0']);
            $modx->addLogEntry('$modx->' . __FUNCTION__ . "[{$_}]", $fstart);
        }
        return $content;
    }

    /**
     * 時刻が来た下書きの予約を文書へ反映し、反映した文書の ID を返す
     */
    function updateDraft()
    {
        $now = (int)serverv('REQUEST_TIME', 0);

        require_once MODX_CORE_PATH . 'publish_schedule.class.inc.php';
        $rs = db()->select(
            '*',
            '[+prefix+]site_revision',
            sprintf('%s AND pub_date<=%d', EvoPublishSchedule::draftWhere(), $now)
        );

        if (!db()->count($rs)) {
            return [];
        }

        evo()->loadExtension('REVISION');
        evo()->loadExtension('DocAPI');
        $updated = [];
        while ($row = db()->getRow($rs)) {
            $docid = (int)$row['elmid'];
            $draftid = (int)$row['internalKey'];
            // 先に行を失敗の状態（理由 interrupted）にしてから採用する。切り替えられなければ、ほかの要求が先に取ったので飛ばす。
            // 採用の途中で SQL のエラーなどで止まっても、行は予約でないので次の要求は試さず、理由が残る
            if (!evo()->revision->claimForAdoption($draftid)) {
                continue;
            }
            // 最初の SELECT と取るまでのあいだに下書きが保存し直されていても、取った時点の中身で採用する
            $row = db()->getRow(db()->select('*', '[+prefix+]site_revision', sprintf('internalKey=%d', $draftid)));
            if (!$row) {
                continue;
            }
            $log = ['docid' => $docid, 'draftid' => $draftid];

            // 中身が空の下書きは、今すぐ採用と同じく、文書を更新せずイベントも出さずに行を消す
            $draftValues = evo()->revision->draftFromRow($row);
            if ($draftValues === false) {
                evo()->revision->markAdoptFailed($draftid, 'unreadable');
                evo()->logEvent(0, 3, 'The draft could not be read.', 'Draft update failed', $log + ['reason' => 'unreadable']);
                continue;
            }
            if (!$draftValues) {
                db()->delete('[+prefix+]site_revision', sprintf('internalKey=%d', $draftid));
                continue;
            }
            // ごみ箱に入った文書の予約は採用しない（行が無いときは、次の draftForAdoption() の doc_missing に任せる）
            $deleted = db()->getValue(
                db()->select('deleted', '[+prefix+]site_content', where('id', '=', $docid))
            );
            if ((string)$deleted === '1') {
                evo()->revision->markAdoptFailed($draftid, 'deleted');
                evo()->logEvent(0, 2, 'The document is in the trash.', 'Draft update skipped', $log + ['reason' => 'deleted']);
                continue;
            }
            // 今すぐ採用と同じく、下書きの中身の項目だけを採用する値にする
            [$draft, $reason] = evo()->doc->draftForAdoption($docid, $draftValues);
            if ($reason) {
                if ($reason['code'] === 'doc_missing') {
                    // 文書が外から消されていた。どの画面からも開けない行なので消す
                    db()->delete('[+prefix+]site_revision', sprintf('internalKey=%d', $draftid));
                    evo()->logEvent(0, 2, 'The document of the draft does not exist.', 'Draft update skipped', $log + ['reason' => 'doc_missing']);
                    continue;
                }
                evo()->revision->markAdoptFailed($draftid, $reason['code'], (string)array_get($reason, 'field', ''));
                evo()->logEvent(0, 3, $reason['message'], 'Draft update failed', $log + ['reason' => $reason['code']]);
                continue;
            }
            // 予約の採用には操作する人がいないので、下書きを最後に保存した利用者にする（editedon は採用の時刻になる）
            $draft['editedby'] = (int)$row['editedby'];

            // 公開側で動くので、TV の既定値の @@EVAL は評価しない（既定値と同じ値は、下書きの保存で空にしてある）
            if (evo()->doc->updateFromDraft($draft, $docid, false, false) !== false) {
                db()->delete('[+prefix+]site_revision', sprintf('internalKey=%d', $draftid));
                $updated[] = $docid;
            } else {
                evo()->logEvent(0, 3, 'Update failed.', 'Draft update error', $log + ['reason' => 'interrupted']);
            }
        }

        return $updated;
    }

    private function normalizeLogMessage($message): string
    {
        if (is_array($message)) {
            $message = print_r($message, true);
        } elseif (!is_scalar($message) && $message !== null) {
            $message = print_r($message, true);
        }

        $message = (string)$message;
        if ($message === '' || strpos($message, '<') === false) {
            return $message;
        }

        $message = preg_replace('@<(br|/p|/div|/tr|/table|/h[1-6])\b[^>]*>@i', "\n", $message);
        $message = strip_tags($message);
        $message = html_entity_decode($message, ENT_QUOTES | ENT_HTML5, evo()->config('modx_charset', 'utf-8'));
        $lines = array_map('trim', preg_split('/\R+/u', $message) ?: []);
        $lines = array_filter($lines, function ($line) {
            return $line !== '';
        });

        return implode("\n", $lines);
    }

    function setdocumentMap()
    {
        global $modx;

        $fields = 'id, parent';
        $rs = db()->select($fields, '[+prefix+]site_content', 'deleted=0', 'parent, menuindex');
        $modx->documentMap = [];
        while ($row = db()->getRow($rs)) {
            $modx->documentMap[] = [$row['parent'] => $row['id']];
        }
    }

    function setAliasListing()
    {
        global $modx;

        $aliasListingCachePath = MODX_CACHE_PATH . 'aliasListing.siteCache.idx.php';
        if (!$modx->aliasListing && is_file($aliasListingCachePath)) {
            $aliases = include $aliasListingCachePath;
            if ($aliases) {
                $modx->aliasListing = $aliases;
            }
        }

        $documentMapCachePath = MODX_CACHE_PATH . 'documentMap.siteCache.idx.php';
        if (!$modx->documentMap && is_file($documentMapCachePath)) {
            $documentMap = include MODX_CACHE_PATH . 'documentMap.siteCache.idx.php';
            if ($documentMap) {
                $modx->documentMap = $documentMap;
            }
        }
        return false;
    }
}

if (!class_exists('SubParser')) {
    /**
     * @deprecated Use DocumentParser methods directly.
     */
    class SubParser
    {
        use DocumentParserSubParserTrait;
    }
}
