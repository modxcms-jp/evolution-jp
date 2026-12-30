<?php

trait DocumentParserElementExecTrait
{
    public function evalPlugin($pluginCode, $params, $errorReporting = EvoErrorReporting::INHERIT)
    {
        $modx = &$this;
        $modx->event->params = $params; // store params inside event object
        if (is_array($params)) {
            extract($params, EXTR_SKIP);
            $modx->event->cm->setParams($params);
        }

        $pluginCode = preg_replace('{^<\?php}u', '', trim($pluginCode));
        $resolvedLevel = $this->resolveErrorReportingLevel($errorReporting);
        $contextState = $this->enterErrorContext('Plugin', $this->event->activePlugin ?? '', $resolvedLevel);

        ob_start();
        try {
            $return = eval($pluginCode);
        } catch (\Throwable $throwable) {
            ob_end_clean();
            $this->handleElementThrowable('Plugin', $this->event->activePlugin ?? '', $throwable);
            return '';
        }

        $echo = ob_get_clean();
        $lastError = $this->lastElementError();

        if ($this->shouldProcessBufferedError($resolvedLevel['level'], $lastError)) {
            $this->processBufferedError('Plugin', $lastError, $echo);
        }

        $this->leaveErrorContext($contextState);

        error_clear_last();

        return (($echo === false) ? '' : $echo) . ($return ?? '');
    }

    /**
     * 同梱のファイルを include した戻り値（EvoElementBody::code() の 1 行が渡す）。include は return の無いファイルで
     * 整数の 1 を返すので、1 は null にする。文字列の '1' はそのまま
     */
    public function elementFileResult($value)
    {
        return $value === 1 ? null : $value;
    }

    /**
     * 同梱のファイルを実行できるか（EvoElementBody::code() の 1 行が、include の前に確かめる）。プラグインはキャッシュから
     * 動くので、キャッシュを作ったあとでファイルが無くなると、ここで分かる。読めないときは、ファイルごとに 1 回の要求で
     * 1 件だけエラー（type 3）を残し、その要素だけを飛ばす
     *
     * @param string $file サイトのルートからの相対パス
     */
    public function canRunElementFile(string $file): bool
    {
        if (is_readable(MODX_BASE_PATH . $file)) {
            return true;
        }
        $key = "file\0{$file}";
        if (!isset($this->refusedElements[$key])) {
            $this->refusedElements[$key] = [];
            evo()->logEvent(0, 3, '本体のファイルを読めないため、要素を実行しませんでした: ' . $file, 'Element body', ['file' => $file]);
        }
        return false;
    }

    /** スニペットに渡す引数の 'true'・'false'（大文字・小文字を問わない）を真偽値にする */
    public function castBooleanParams(array $params): array
    {
        foreach ($params as $k => $v) {
            if (!is_string($v)) {
                continue;
            }
            $v = strtolower($v);
            if ($v === 'false') {
                $params[$k] = false;
            } elseif ($v === 'true') {
                $params[$k] = true;
            }
        }
        return $params;
    }

    /**
     * スニペットのコードを評価する。今のスニペットの名前・コード（currentSnippet・currentSnippetCall・currentSnippetCode）は、
     * 呼び出し側が enterSnippet() で設定し、leaveSnippet() で戻す。
     * ローカル変数は評価するコードから見えるので、ここには変数を増やさない
     */
    public function evalSnippet($phpcode, $params, $errorReporting = EvoErrorReporting::INHERIT)
    {
        $phpcode = trim($phpcode);
        if (empty($phpcode)) {
            return '';
        }

        $modx = &$this;
        $fstart = $this->getMicroTime();

        if (is_array($params)) {
            $params = $this->castBooleanParams($params);
        }

        $modx->event->params = $params; // store params inside event object
        if (is_array($params)) {
            extract($params, EXTR_SKIP);
        }

        $resolvedLevel = $this->resolveErrorReportingLevel($errorReporting);
        $contextState = $this->enterErrorContext('Snippet', $this->currentSnippet ?? '', $resolvedLevel);

        ob_start();
        try {
            if (strpos($phpcode, ';') !== false || strpos(trim($phpcode), "\n") !== false) {
                $return = eval($phpcode);
            } else {
                $return = $phpcode($params);
            }
        } catch (\Throwable $throwable) {
            ob_end_clean();
            $this->handleElementThrowable('Snippet', $this->currentSnippet ?? '', $throwable);
            return '';
        }

        $echo = ob_get_clean();
        $lastError = $this->lastElementError();

        if ($this->shouldProcessBufferedError($resolvedLevel['level'], $lastError)) {
            $this->processBufferedError('Snippet', $lastError, $echo);
        }

        $this->leaveErrorContext($contextState);

        if ($this->debug) {
            $this->addLogEntry($this->currentSnippetCall, $fstart);
        }

        error_clear_last();

        if (is_array($return) || is_object($return)) {
            return $return;
        }

        return (($echo === false) ? '' : $echo) . ($return ?? '');
    }

    /**
     * 今のエレメントの実行中の最後のエラー。入れ子のエレメントが始まる前に外側の文脈へ預けた分
     * （enterErrorContext()）は、そのあとにエラーが無ければそれを返す
     */
    private function lastElementError()
    {
        return error_get_last() ?? ($this->currentErrorContext['pendingError'] ?? null);
    }

    private function resolveErrorReportingLevel($requested)
    {
        return EvoErrorReporting::resolve(
            $requested,
            (string)$this->config('error_reporting', EvoErrorReporting::DEFAULT_LEVEL)
        );
    }

    private function enterErrorContext($type, $name, array $resolved)
    {
        $previousErrorReporting = $this->error_reporting;
        $previousPhpErrorReporting = error_reporting($resolved['mask']);

        $this->error_reporting = $resolved['level'];
        $previousContext = $this->currentErrorContext;
        // error_get_last() はエラーを 1 件しか持たない。外側のエレメントの実行中に出ていたエラーは、
        // 外側の文脈に預けてから消す（leaveErrorContext() で外側の文脈ごと戻る）。
        // OPcache が有効だと、include したファイルのコンパイル時の警告は set_error_handler() を通らず
        // error_get_last() にだけ残るので、消すと記録の手がかりが無くなる
        $pending = error_get_last();
        if ($pending !== null && is_array($previousContext)) {
            $previousContext['pendingError'] = $pending;
        }
        error_clear_last();
        $this->currentErrorContext = [
            'type' => $type,
            'name' => $name,
            'requested' => $resolved['requested'],
            'effective' => $resolved['effective'],
            'level' => $resolved['level'],
            'global' => $resolved['global'],
            'compatibility' => $resolved['compatibility'],
            'pendingError' => null,
            // phpError() を通った最後の E_NOTICE・E_DEPRECATED と、報告する設定だったか
            'notedError' => null,
        ];

        return [
            'error_reporting' => $previousErrorReporting,
            'php_error_reporting' => $previousPhpErrorReporting,
            'context' => $previousContext,
        ];
    }

    private function leaveErrorContext(array $state)
    {
        if (array_key_exists('error_reporting', $state)) {
            $this->error_reporting = $state['error_reporting'];
        }
        if (array_key_exists('php_error_reporting', $state)) {
            error_reporting($state['php_error_reporting']);
        }
        $this->currentErrorContext = $state['context'];
    }

    /**
     * エレメントの実行後に残ったエラー（lastElementError()）を記録するか。出力にエラー文が混ざったかでは決めない
     * （display_errors はログインしているときだけ有効なので、訪問者のリクエストでは出力に出ない）。
     * - phpError() を通ったもの（E_NOTICE・E_DEPRECATED）: 控えた「報告する設定だったか」に従う。@ で抑えたものは扱わない
     * - 通らなかったもの（OPcache がコンパイルしたファイルの警告など、ユーザーのハンドラを通らないもの）: 今の段階で報告する種類なら扱う。
     *   @include で読んだファイルのコンパイル時の警告は、PHP 8.0〜8.4 で OPcache が有効だとハンドラを通らず @ の有無が残らないので扱う
     */
    private function shouldProcessBufferedError($level, $errorInfo)
    {
        if ($level <= 0 || empty($errorInfo)) {
            return false;
        }
        $noted = $this->currentErrorContext['notedError'] ?? null;
        if (
            $noted !== null
            && $noted['type'] === $errorInfo['type']
            && $noted['message'] === $errorInfo['message']
            && $noted['file'] === $errorInfo['file']
            && $noted['line'] === $errorInfo['line']
        ) {
            return $noted['reported'];
        }
        return (error_reporting() & $errorInfo['type']) !== 0;
    }

    private function processBufferedError($type, array $errorInfo, $echo)
    {
        // E_STRICT は PHP 8.4 で参照するだけで非推奨の通知が出る（PHP 7 以降は発生しない）ため扱わない
        $errorSeverity = $errorInfo['type'] === E_DEPRECATED ? 2 : 3;

        if ($this->error_reporting > 1 || $errorSeverity > 2) {
            if ($echo === false) {
                $echo = 'ob_get_contents() error';
            }
            $errorMessage = $errorInfo['message'] ?? '';
            $this->messageQuit(
                'PHP Parse Error',
                '',
                true,
                $errorInfo['type'],
                $errorInfo['file'],
                $type,
                $errorMessage,
                $errorInfo['line'],
                $echo
            );
            if ($this->isBackend()) {
                $this->event->alert(
                    sprintf(
                        'An error occurred while loading. Please see the event log for more information.<p>%s</p>',
                        hsc($echo)
                    )
                );
            }
        }
    }

    private function handleElementThrowable($type, $name, \Throwable $throwable)
    {
        $source = $type;
        if ($name !== '') {
            $source .= ' - ' . $name;
        }

        $message = sprintf('%s: %s', get_class($throwable), $throwable->getMessage());

        $this->messageQuit(
            'Uncaught Throwable',
            '',
            true,
            E_ERROR,
            $throwable->getFile(),
            $source,
            $message,
            $throwable->getLine()
        );
    }

    public function evalSnippets($content)
    {
        if (strpos($content, '[[') === false) {
            return $content;
        }

        $matches = $this->getTagsFromContent($content, '[[', ']]');
        if (!$matches) {
            return $content;
        }

        $this->snipLapCount++;
        if ($this->dumpSnippets) {
            $tpl = '<legend><b style="color: #821517;">PARSE LAP %s</b></legend>';
            $tpl = '<fieldset style="margin:1em;">' . $tpl . '<div style="width:100%;text-align:left;">';
            $this->dumpSnippetsCode[] = sprintf($tpl, $this->snipLapCount);
        }

        foreach ($matches[1] as $i => $call) {
            if (strpos($call, '$_') === 0) {
                if (strpos($content, '_PHX_INTERNAL_') === false) {
                    $value = $this->_getSGVar($call);
                } else {
                    $value = $matches[0][$i];
                }
                // 配列は str_replace の置換値に使用不可（PHP 8.1+ TypeError）。整数・ブール等のスカラーは文字列化して通す
                if (is_array($value)) {
                    continue;
                }
                $content = str_replace($matches[0][$i], (string) $value, $content);
                continue;
            }
            if (stripos($call, '@include:') === 0) {
                // 読むファイルの場所と種類は、バインドの @INCLUDE と同じ判定に従う
                $value = $this->atBindInclude('@INCLUDE ' . trim(substr($call, strlen('@include:'))));
                $content = str_replace($matches[0][$i], is_scalar($value) ? (string) $value : '', $content);
                continue;
            }
            $value = $this->insertedValue($matches[0][$i], $this->_get_snip_result($call));
            $content = str_replace($matches[0][$i], $value, $content);
        }

        if ($this->dumpSnippets) {
            $this->dumpSnippetsCode[] = '</div></fieldset>';
        }

        return $content;
    }

    /**
     * スニペットを動かす前に、今のスニペットの名前を設定し、前の値を返す。
     * 終わったら leaveSnippet() に渡して戻す（中で別のスニペットが動いても、外側の名前に戻る）
     */
    private function enterSnippet($snippetName)
    {
        $previous = [
            'snippet' => $this->currentSnippet,
            'call' => $this->currentSnippetCall,
            'code' => $this->currentSnippetCode,
            'event' => $this->event->saveParams(),
        ];
        $this->event->callParams = [];
        $this->currentSnippet = $snippetName;
        $this->currentSnippetCall = $snippetName;
        return $previous;
    }

    private function leaveSnippet(array $previous)
    {
        $this->currentSnippet = $previous['snippet'];
        $this->currentSnippetCall = $previous['call'];
        $this->currentSnippetCode = $previous['code'];
        $this->event->restoreParams($previous['event']);
    }

    public function runSnippet($snippetName, $params = [])
    {
        $previous = $this->enterSnippet($snippetName);

        if (isset($this->snippetCache[$snippetName])) {
            // manifest.json を読めないスニペットは動かさない（キャッシュの Props が null）
            if (
                array_key_exists($snippetName . 'Props', $this->snippetCache)
                && $this->snippetCache[$snippetName . 'Props'] === null
            ) {
                $this->refuseElement('snippet', $snippetName);
                $this->leaveSnippet($previous);

                return '';
            }
            // load default params/properties
            $parameters = array_merge(
                $this->parseProperties(
                    $this->snippetCache[$snippetName . 'Props']
                ),
                $params
            );
            // run snippet
            $errorReporting = $this->snippetCache[$snippetName . 'ErrorReporting'] ?? EvoErrorReporting::INHERIT;
            $this->currentSnippetCode = $this->snippetCache[$snippetName];
            $this->event->callParams = is_array($params) ? $params : [];
            $result = $this->evalSnippet(
                $this->snippetCache[$snippetName],
                $parameters,
                $errorReporting
            );
            $this->leaveSnippet($previous);

            return $result;
        }

        // not in cache so let's check the db
        $esc_name = db()->escape($snippetName);
        // error_reporting 列はアップデーターで足す。DB の更新前でも動くよう、列を指定せずに読む
        $result = db()->select('*', '[+prefix+]site_snippets', "name='{$esc_name}'");
        if (db()->count($result) == 1) {
            $row = db()->getRow($result);
            $phpCode = $this->snippetCache[$snippetName] = $this->elementCode('snippet', $row);
            $properties = $this->snippetCache["{$snippetName}Props"] = $this->runtimeProperties($row);
            $this->snippetCache["{$snippetName}ErrorReporting"] = $row['error_reporting'] ?? EvoErrorReporting::INHERIT;
            if ($properties === null) {
                $this->refuseElement('snippet', $snippetName, $row);
                $this->leaveSnippet($previous);

                return '';
            }
        } else {
            $phpCode = $this->snippetCache[$snippetName] = "return false;";
            $properties = '';
            $this->snippetCache["{$snippetName}Props"] = '';
            $this->snippetCache["{$snippetName}ErrorReporting"] = EvoErrorReporting::INHERIT;
        }
        // load default params/properties
        $parameters = $this->parseProperties($properties);
        $parameters = array_merge($parameters, $params);
        // run snippet
        $errorReporting = $this->snippetCache["{$snippetName}ErrorReporting"] ?? EvoErrorReporting::INHERIT;
        $this->currentSnippetCode = $phpCode;
        $this->event->callParams = is_array($params) ? $params : [];
        $result = $this->evalSnippet($phpCode, $parameters, $errorReporting);

        $this->leaveSnippet($previous);

        return $result;
    }

    private function _get_snip_result($piece)
    {
        if (ltrim($piece) !== $piece) {
            return '';
        }

        $snip_call = $this->_split_snip_call($piece);

        [$key, $modifiers] = $this->splitKeyAndFilter($snip_call['name']);

        $snippetObject = $this->_getSnippetObject($key);
        if (!$snippetObject) {
            return '';
        }
        // manifest.json を読めないスニペットは動かさない（キャッシュの Props が null）
        if (array_key_exists('properties', $snippetObject) && $snippetObject['properties'] === null) {
            $this->refuseElement('snippet', $key);
            return '';
        }

        $snip_call['name'] = $key;
        $previous = $this->enterSnippet($key);

        // current params
        $params = $this->getParamsFromString($snip_call['params']);
        // 呼び出しに書いた引数だけ（既定値と合わせる前）
        $this->event->callParams = $params;

        if (isset($snippetObject['properties'])) {
            if (is_array($snippetObject['properties'])) {
                $default_params = $snippetObject['properties'];
            } else {
                $default_params = $this->parseProperties($snippetObject['properties']);
            }
            $params = array_merge($default_params, $params);
        }
        $this->noteExpansionCrossing("[[{$key}]]", serialize($params));
        $errorReporting = $snippetObject['error_reporting'] ?? EvoErrorReporting::INHERIT;
        $this->currentSnippetCode = $snippetObject['content'];
        $value = $this->evalSnippet($snippetObject['content'], $params, $errorReporting);
        $this->leaveSnippet($previous);

        if ($modifiers !== false) {
            $value = $this->applyFilter($value, $modifiers, $key);
        }

        // 配列は str_replace の置換値や出力に使用不可（PHP 8.1+ TypeError）。タグの出力としては空にする
        if (is_array($value)) {
            $value = '';
        }

        if ($this->dumpSnippets) {
            $tpl = '<div style="background-color:#fff;padding:1em;border:1px solid #ccc;border-radius:8px;margin-bottom:1em;">%s</div>';
            $piece = sprintf($tpl, nl2br(str_replace(' ', '&nbsp;', $this->htmlspecialchars('[[' . $piece . ']]'))));
            $params = sprintf($tpl, nl2br(str_replace(' ', '&nbsp;', $this->htmlspecialchars(print_r($params, true)))));
            $code = sprintf($tpl, nl2br(str_replace(' ', '&nbsp;', $this->htmlspecialchars($value))));
            $this->dumpSnippetsCode[] = sprintf(
                '<fieldset style="margin-bottom:1em;"><legend><b>Output of %s</b></legend>%s%s%s</fieldset>',
                $key,
                $piece,
                $params,
                $code
            );
        }
        return $value;
    }

    private function getParamsFromString($string = '') // _snipParamsToArray()
    {
        if (empty($string)) {
            return [];
        }

        if (strpos($string, '&_PHX_INTERNAL_') !== false) {
            $string = str_replace(['&_PHX_INTERNAL_091_&', '&_PHX_INTERNAL_093_&'], ['[', ']'], $string);
        }

        $_ = $this->documentOutput;
        $this->documentOutput = $string;
        $this->invokeEvent('OnParseDocument');
        $string = $this->documentOutput;
        $this->documentOutput = $_;

        $_tmp = $string;
        $_tmp = ltrim($_tmp, '?&');
        $temp_params = [];
        $params = [];
        $key = '';
        $value = null;
        while ($_tmp !== '') {
            $bt = $_tmp;
            $char = substr($_tmp, 0, 1);
            $_tmp = substr($_tmp, 1);

            if ($char === '=') {
                $_tmp = trim($_tmp);
                $delim = substr($_tmp, 0, 1);
                if (in_array($delim, ['"', "'", '`'])) {
                    $delimParts = explode($delim, $_tmp, 3);
                    $value = $delimParts[1] ?? '';
                    $_tmp = $delimParts[2] ?? '';
                    while (strpos(trim($_tmp), '//') === 0) {
                        $_ = $_tmp;
                        $_tmp = strstr(trim($_tmp), "\n");
                        if ($_tmp === $_) {
                            break;
                        }
                    }
                    $i = 0;
                    while ($delim === '`' && substr(trim($_tmp), 0, 1) !== '&' && 1 < substr_count($_tmp, '`')) {
                        [$inner, $outer, $_tmp] = explode('`', $_tmp, 3);
                        $value .= "`{$inner}`{$outer}";
                        $i++;
                        if (20 < $i) {
                            exit('The nest of values are hard to read. Please use three different quotes.');
                        }
                    }
                    if ($i && $delim === '`') {
                        $value = rtrim($value, '`');
                    }
                } elseif (strpos($_tmp, '&') !== false) {
                    [$value, $_tmp] = explode('&', $_tmp, 2);
                    $value = trim($value);
                } else {
                    $value = $_tmp;
                    $_tmp = '';
                }
            } elseif ($char === '&') {
                if (trim($key) !== '') {
                    $value = '1';
                } else {
                    continue;
                }
            } elseif ($_tmp === '') {
                $key .= $char;
                $value = '1';
            } elseif ($key !== '' || trim($char) !== '') {
                $key .= $char;
            }

            if (isset($value) && $value !== null) {
                if (strpos($key, 'amp;') !== false) {
                    $key = str_replace('amp;', '', $key);
                }
                $key = trim($key);
                if (strpos($value, '[!') !== false) {
                    $value = str_replace(['[!', '!]'], ['[[', ']]'], $value);
                }
                $value = $this->mergeDocumentContent($value);
                $value = $this->mergeSettingsContent($value);
                $value = $this->mergeChunkContent($value);
                $value = $this->evalSnippets($value);
                if (strpos($value, '@CODE:') === false) {
                    $value = $this->mergePlaceholderContent($value);
                }

                $temp_params[][$key] = $value;
                $key = '';
                $value = null;

                $_tmp = ltrim($_tmp, " ,\t");
                if (strpos($_tmp, '//') === 0) {
                    $_tmp = strstr($_tmp, "\n");
                }
            }

            if ($_tmp === $bt) {
                $key = trim($key);
                if ($key !== '') {
                    $temp_params[][$key] = '';
                }
                break;
            }
        }
        // スニペットコールのパラメータを配列にも対応
        foreach ($temp_params as $p) {
            $k = key($p);
            if (substr($k, -2) === '[]') {
                $k = substr($k, 0, -2);
                $params[$k][] = current($p);
            } elseif (strpos($k, '[') !== false && substr($k, -1) === ']') {
                [$k, $subk] = explode('[', $k, 2);
                $params[$k][substr($subk, 0, -1)] = current($p);
            } else {
                $params[$k] = current($p);
            }
        }

        return $params;
    }

    private function _getSplitPosition($str)
    {
        $pos = false;
        $closeOpt = false;
        $maybePos = false;
        $inFilter = false;
        $qpos = strpos($str, '?');
        $strlen = strlen($str);
        for ($i = 0; $i < $strlen; $i++) {
            $c = substr($str, $i, 1);
            $cc = substr($str, $i, 2);
            if (!$inFilter) {
                if ($c === ':') {
                    $inFilter = true;
                } elseif ($c === '?') {
                    $pos = $i;
                } elseif ($c === ' ') {
                    $maybePos = $i;
                } elseif ($c === '&' && $maybePos) {
                    $pos = $maybePos;
                } elseif ($c === '&' && !$qpos) {
                    $pos = $i;
                } elseif ($c === "\n") {
                    $pos = $i;
                } else {
                    $pos = false;
                }
            } else {
                if ($cc == $closeOpt) {
                    $closeOpt = false;
                } elseif ($c == $closeOpt) {
                    $closeOpt = false;
                } elseif ($closeOpt) {
                    continue;
                } elseif ($cc === "('") {
                    $closeOpt = "')";
                } elseif ($cc === '("') {
                    $closeOpt = '")';
                } elseif ($cc === '(`') {
                    $closeOpt = '`)';
                } elseif ($c === '(') {
                    $closeOpt = ')';
                } elseif ($c === '?') {
                    $pos = $i;
                } elseif (
                    $c === ' '
                    && $qpos === false
                ) {
                    $pos = $i;
                } else {
                    $pos = false;
                }
            }
            if ($pos) {
                break;
            }
        }

        return $pos;
    }

    private function _split_snip_call($call)
    {
        $spacer = hash('crc32b', 'dummy');
        if (strpos($call, ']]>') !== false) {
            $call = str_replace(']]>', "]{$spacer}]>", $call);
        }

        $splitPosition = $this->_getSplitPosition($call);

        if ($splitPosition !== false) {
            $name = substr($call, 0, $splitPosition);
            $params = substr($call, $splitPosition + 1);
        } else {
            $name = $call;
            $params = '';
        }

        $snip['name'] = trim($name);
        if (strpos($params, $spacer) !== false) {
            $params = str_replace("]{$spacer}]>", ']]>', $params);
        }
        $snip['params'] = ltrim($params, "?& \t\n");

        return $snip;
    }

    private function _getSnippetObject($snip_name)
    {
        if (!isset($this->snippetCache[$snip_name])) {
            return false;
        }
        $snippetObject['name'] = $snip_name;
        $snippetObject['content'] = $this->snippetCache[$snip_name];

        // Props が null（manifest.json を読めない）のときも運ぶ
        if (array_key_exists($snip_name . 'Props', $this->snippetCache)) {
            $snippetObject['properties'] = $this->snippetCache[$snip_name . 'Props'];
        }

        if (isset($this->snippetCache[$snip_name . 'ErrorReporting'])) {
            $snippetObject['error_reporting'] = $this->snippetCache[$snip_name . 'ErrorReporting'];
        }

        return $snippetObject;
    }

    /**
     * スニペットを、$snippetCache が最初に使われたときに読むようにする。使わない要求（キャッシュから返すページなど）では読まない。
     * public の変数なので、外のコードが直接読んでも読み込みが動くよう、変数を外して __get()・__isset() で受ける
     */
    private function deferSnippetCache()
    {
        if (is_array($this->snippetCache)) {
            $this->setSnippetCache();
            return;
        }
        unset($this->snippetCache);
    }

    /** 全部のスニペットを DB から読む。$snippetCache が最初に使われたときと、サイトのキャッシュを消したあと（synccache）に呼ぶ */
    public function setSnippetCache()
    {
        // error_reporting 列はアップデーターで足す。DB の更新前でも動くよう、列を指定せずに読む
        $rs = db()->select('*', '[+prefix+]site_snippets');
        while ($row = db()->getRow($rs)) {
            $name = $row['name'];
            $this->snippetCache[$name] = $this->elementCode('snippet', $row);
            $this->snippetCache["{$name}Props"] = $this->runtimeProperties($row);
            $this->snippetCache["{$name}ErrorReporting"] = $row['error_reporting'] ?? EvoErrorReporting::INHERIT;
        }
    }

    private function getPluginCache()
    {
        $plugins = @include(MODX_CACHE_PATH . 'plugin.siteCache.idx.php');

        if ($plugins) {
            $this->pluginCache = $plugins;
        }

        return false;
    }

    # remove all event listners - only for use within the current execution cycle
    public function removeAllEventListener()
    {
        unset($this->pluginEvent);
        $this->pluginEvent = [];
    }

    # invoke an event. $extParams - hash array: name=>value
    public function invokeEvent($evtName, &$extParams = [])
    {
        $fstart = $this->getMicroTime();
        $return = true;
        if ($this->safeMode) {
            $return = false;
        }
        if (!$evtName) {
            $return = false;
        }
        if (!isset($this->pluginEvent[$evtName])) {
            $return = false;
        }
        if (
            isset($this->pluginEvent[$evtName])
            &&
            count($this->pluginEvent[$evtName]) == 0
        ) {
            $return = [];
        }
        if (empty($return)) {
            if ($this->debug) {
                $this->addLogEntry('$modx->' . __FUNCTION__ . "({$evtName})", $fstart);
            }
            return $return;
        }

        if (!$this->pluginCache) {
            $this->getPluginCache();
        }

        $preState = $this->event->saveState();
        $this->event->name = $evtName;
        $results = [];
        foreach ($this->pluginEvent[$evtName] as $pluginName) {
            $fstart = $this->getMicroTime();
            $pluginName = stripslashes($pluginName);

            // reset event object
            $this->event->_resetEventObject();
            $preCm = $this->event->cm;
            $this->event->cm = $this->loadExtension('ConfigMediation');

            // get plugin code and properties
            $pluginCode = $this->getPluginCode($pluginName);
            $pluginProperties = $this->getPluginProperties($pluginName);
            // manifest.json を読めないプラグインは動かさない（キャッシュの Props が null）
            if ($pluginProperties === null) {
                $this->refuseElement('plugin', $pluginName);
                $this->event->cm = $preCm;
                continue;
            }
            $pluginErrorReporting = $this->pluginCache[$pluginName . 'ErrorReporting'] ?? EvoErrorReporting::INHERIT;

            // load default params/properties
            $parameter = $this->parseProperties($pluginProperties);
            if (!empty($extParams)) {
                foreach ($extParams as $k => $v) {
                    $parameter[$k] = $v;
                }
            }

            // eval plugin
            $this->event->activePlugin = $pluginName;
            $this->event->callParams = is_array($extParams) ? $extParams : [];
            $output = $this->evalPlugin($pluginCode, $parameter, $pluginErrorReporting);
            if ($output) {
                $this->event->cm->addOutput($output);
            }
            $this->event->activePlugin = '';
            if ($this->debug) {
                $this->addLogEntry('$modx->' . __FUNCTION__ . "({$evtName},{$pluginName})", $fstart);
            }

            $this->event->setAllGlobalVariables();
            if ($this->event->_output != '') {
                $results[] = $this->event->_output;
            } /* deprecation */
            if ($this->event->cm->hasOutput) {
                $results[] = $this->event->cm->showOutput();
            }
            foreach ($extParams as $key => $val) {
                $tmp = $this->event->cm->getParam($key);
                if ($val != $tmp) {
                    $extParams[$key] = $tmp;
                }
            }
            $cm = $this->event->cm;
            unset($cm);
            $this->event->cm = $preCm;
            if ($this->event->_propagate != true) {
                break;
            }
        }
        $this->event->restoreState($preState);
        return $results;
    }

    private function getPluginCode($pluginName)
    {
        if (!isset($this->pluginCache[$pluginName])) {
            $this->setPluginCache($pluginName);
        }
        return $this->pluginCache[$pluginName];
    }

    private function getPluginProperties($pluginName)
    {
        if (!array_key_exists("{$pluginName}Props", $this->pluginCache)) {
            $this->setPluginCache($pluginName);
        }
        return $this->pluginCache["{$pluginName}Props"];
    }

    private function setPluginCache($pluginName)
    {
        if (isset($this->pluginCache[$pluginName])) {
            $this->pluginCache["{$pluginName}Props"] = '';
            if (!isset($this->pluginCache["{$pluginName}ErrorReporting"])) {
                $this->pluginCache["{$pluginName}ErrorReporting"] = EvoErrorReporting::INHERIT;
            }
            return;
        }
        // error_reporting 列はアップデーターで足す。DB の更新前でも動くよう、列を指定せずに読む
        $result = db()->select(
            '*',
            '[+prefix+]site_plugins',
            [
                where('name', '=', db()->escape($pluginName)),
                'AND disabled=0'
            ]
        );
        if (db()->count($result) == 1) {
            $row = db()->getRow($result);
            $code = $this->elementCode('plugin', $row);
            $properties = $this->runtimeProperties($row);
            if ($properties === null) {
                // 動かさない理由を、読んだ行から記録する（invokeEvent() の飛ばす所は、記録済みなら何もしない）
                $this->refuseElement('plugin', $pluginName, $row);
            }
            $errorReporting = $row['error_reporting'] ?? EvoErrorReporting::INHERIT;
        } else {
            $code = 'return false;';
            $properties = '';
            $errorReporting = EvoErrorReporting::INHERIT;
        }
        $this->pluginCache[$pluginName] = $code;
        $this->pluginCache["{$pluginName}Props"] = $properties;
        $this->pluginCache["{$pluginName}ErrorReporting"] = $errorReporting;
    }

    /** DB の行の、実行に渡す本体（EvoElementBody::code()） */
    private function elementCode(string $type, array $row): ?string
    {
        require_once MODX_CORE_PATH . 'element_body.class.inc.php';
        return EvoElementBody::code($type, $row);
    }

    /**
     * DB の行（properties・manifest_path）から、実行時に渡す既定の引数の配列を作る。
     * manifest.json の既定値と設定値を合わせたもので、プラグインのキャッシュ（plugin.siteCache.idx.php）にもこの配列を入れる。
     * manifest.json を読めない行は null（その要素は実行しない）
     */
    private function runtimeProperties(array $row): ?array
    {
        require_once MODX_CORE_PATH . 'element_properties.class.inc.php';
        return EvoElementProperties::runtimeValues($row);
    }

    /**
     * 動かさない要素（キャッシュの Props が null）の記録。manifest.json を読めない要素と、manifest.json の requires
     * （本体・PHP のバージョン）を満たさない要素。種類と名前の組ごとに、1 回の要求で 1 件だけエラー（type 3）を残す。
     * 文は理由で分ける（満たさないときは、要るバージョンと今のバージョン。キャッシュが古いときは、キャッシュを消すこと）。
     * 読めない理由と満たさない理由は、管理画面（要素の編集画面）が出す
     *
     * $row は、理由を調べる DB の行（properties・manifest_path）。呼び出し元が行を持っているときは渡す。
     * 渡さない（キャッシュの経路で行を持たない）ときだけ、名前で引き直す（プラグインは有効な行だけ）
     *
     * @param string $type 要素の種類（EvoElementTypes のキー）
     * @return array 満たさないバージョンの要件（EvoElementProperties::unmetRequirements() の形）。それ以外の理由のときは空の配列
     */
    public function refuseElement(string $type, string $name, ?array $row = null): array
    {
        $key = $type . "\0" . $name;
        if (isset($this->refusedElements[$key])) {
            return $this->refusedElements[$key];
        }
        require_once MODX_CORE_PATH . 'element_properties.class.inc.php';
        $info = EvoElementProperties::inspect($row ?? $this->elementRow($type, $name));
        $unmet = $this->refusedElements[$key] = $info['unmet'];
        $context = ['type' => $type, 'name' => $name];
        if ($unmet) {
            $described = EvoElementProperties::describeUnmet($unmet);
            $message = 'manifest.json の requires を満たさないため、要素を実行しませんでした。要るバージョン: '
                . $described['required'] . '（今のバージョン: ' . $described['current'] . '）';
            $context += ['required' => $described['required'], 'current' => $described['current']];
        } elseif ($info['state'] === 'manifest') {
            // 読めて、要件も満たしているのに、キャッシュの Props が null（manifest.json を直したあと、キャッシュが古い）
            $message = 'キャッシュが古いため、要素を実行しませんでした。manifest.json は読めて要件も満たしています。キャッシュを消してください';
        } else {
            $message = 'manifest.json か本体のファイルを読めないため、要素を実行しませんでした。要素の編集画面の「プロパティ」タブで理由を確かめてください';
        }
        evo()->logEvent(0, 3, $message, 'Element manifest', $context);
        return $unmet;
    }

    /** キャッシュの経路で行を持たないときに、要素の行（properties・manifest_path）を名前で引く。無ければ空の行（プラグインは有効な行だけ） */
    private function elementRow(string $type, string $name): array
    {
        require_once MODX_CORE_PATH . 'element_properties.class.inc.php';
        $definition = EvoElementTypes::get($type);
        if (!$definition) {
            return [];
        }
        $where = [where('name', '=', db()->escape($name))];
        if ($type === 'plugin') {
            $where[] = 'AND disabled=0';
        }
        return db()->getRow(db()->select('properties,manifest_path', "[+prefix+]{$definition['table']}", $where)) ?: [];
    }

    /**
     * プロパティを、実行時に渡す引数の配列にする。
     * 配列ならそのまま、JSON の文字列（DB の properties 列の形）なら定義の既定値と設定値を合わせたもの、
     * 旧形式の文字列（`&名前=ラベル;型;値`）なら今までの読み方で返す
     */
    public function parseProperties($propertyString)
    {
        if (is_array($propertyString)) {
            return $propertyString;
        }
        if (!$propertyString) {
            return [];
        }
        if (strpos(ltrim($propertyString), '{') === 0) {
            require_once MODX_CORE_PATH . 'element_properties.class.inc.php';
            $decoded = EvoElementProperties::decode($propertyString);
            if (!$decoded['legacy']) {
                return EvoElementProperties::effective($decoded['definitions'] ?? [], $decoded['values']);
            }
        }

        $parameter = [];
        $tmpParams = explode('&', $propertyString);
        foreach ($tmpParams as $tmpParam) {
            $pTmp = explode('=', $tmpParam, 2);
            if (count($pTmp) < 2) {
                continue;
            }

            $paramName = trim($pTmp[0]);
            $paramValue = trim($pTmp[1]);
            if ($paramName === '' || $paramValue === '') {
                continue;
            }

            $pvTmp = explode(';', $paramValue);
            $pvTmp = array_pad($pvTmp, 4, '');
            if ($pvTmp[1] === 'list' && $pvTmp[3] !== '') {
                $parameter[$paramName] = $pvTmp[3]; // list default
            } elseif ($pvTmp[1] !== 'list' && $pvTmp[2] !== '') {
                $parameter[$paramName] = $pvTmp[2];
            }
        }
        foreach ($parameter as $k => $v) {
            $parameter[$k] = str_replace(['%3D', '%26'], ['=', '&'], $v);
        }
        return $parameter;
    }

    public function addSnippet($name, $phpCode, $params = [])
    {
        if (strpos($phpCode, '@') === 0) {
            $phpCode = $this->atBind($phpCode);
        }
        $this->snippetCache["#{$name}"] = $phpCode;
        $this->snippetCache["#{$name}Props"] = $params;
    }

    public function addChunk($name, $text)
    {
        if (strpos($text, '@') === 0) {
            $text = $this->atBind($text);
        }
        $this->chunkCache['#' . $name] = $text;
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
}
