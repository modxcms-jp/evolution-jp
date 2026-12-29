<?php

trait DocumentParserLogErrorTrait
{
    public function addLogEntry($fname, $fstart)
    {
        $tend = $this->getMicroTime();
        $totaltime = $tend - $fstart;
        $fname = $this->htmlspecialchars($fname);
        $msg = sprintf('%2.4fs, %s', $totaltime, $fname);
        $this->functionLog[] = $msg;
    }


    /***************************************************************************************/
    /* End of API functions                                       */
    /***************************************************************************************/

    public function phpError($nr, $text, $file, $line)
    {
        // E_NOTICE・E_DEPRECATED はここでは扱わず、PHP の標準の処理へ渡す（error_get_last() に残る）。
        // エレメントの実行中なら、その時点で報告する設定だったか（@ で抑えていれば false）を控え、
        // 実行後に shouldProcessBufferedError() が記録するかを決める
        if ($nr === E_NOTICE || $nr === E_DEPRECATED) {
            if (is_array($this->currentErrorContext)) {
                $this->currentErrorContext['notedError'] = [
                    'type' => $nr,
                    'message' => $text,
                    'file' => $file,
                    'line' => $line,
                    'reported' => (error_reporting() & $nr) !== 0,
                ];
            }
            return false;
        }
        // CLI環境であれば処理をスキップ
        if (php_sapi_name() == 'cli') {
            return true;
        }
        // PHP 8 では @ を付けても error_reporting() は 0 にならない（4437 などになる）ため、ビットで判定する
        if ($nr == 0 || !(error_reporting() & $nr)) {
            return true;
        }
        if ($this->stopOnNotice == false) {
            switch ($nr) {
                case E_NOTICE:
                case E_USER_NOTICE:
                    if ($this->error_reporting <= 2) {
                        return true;
                    }
                    break;
                case E_DEPRECATED:
                case E_USER_DEPRECATED:
                    if ($this->error_reporting <= 1) {
                        return true;
                    }
                    break;
                default:
                    if ($this->error_reporting === 0) {
                        return true;
                    }
            }
        }

        if (is_readable($file)) {
            $source = file($file);
            $source = $source[$line - 1];
        } else {
            $source = '';
        } //Error $nr in $file at $line: <div><code>$source</code></div>
        $result = $this->messageQuit('PHP Parse Error', '', true, $nr, $file, $source, $text, $line);
        if ($result === false) {
            exit();
        }
        return $result;
    }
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

        if ($modx->errorResponder) {
            while (ob_get_level() > 0) {
                ob_end_clean();
            }
            ($modx->errorResponder)();
            exit;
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
}
