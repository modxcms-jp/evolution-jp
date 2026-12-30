<?php

trait DocumentParserTvTrait
{
    // "a, b,,c" => ['a','b','c']; drops anything that is not a plain column name
    private function columnNames($list)
    {
        return array_values(array_filter(
            array_map('trim', explode(',', (string)$list)),
            function ($v) {
                return preg_match('/^[a-z_][a-z0-9_]*$/i', $v) === 1;
            }
        ));
    }

    #::::::::::::::::::::::::::::::::::::::::
    # Added By: Raymond Irving - MODx
    #

    // Modified by Raymond for TV - Orig Modified by Apodigm - DocVars
    # returns a single TV record. $idnames - can be an id or name that belongs the template that the current document is using
    public function getTemplateVar($idname = '', $fields = '*', $docid = '', $published = 1)
    {
        if ($idname == '') {
            return false;
        }

        $result = $this->getTemplateVars([$idname], $fields, $docid, $published, '', '');
        return ($result != false) ? $result['0'] : false;
    }

    # returns an array of TV records. $idnames - can be an id or name that belongs the template that the current document is using
    public function getTemplateVars($idnames = '*', $fields = '*', $docid = '', $published = 1, $sort = 'rank', $dir = 'ASC')
    {
        // get document record
        if ($docid === '' && $this->documentIdentifier) {
            $docid = $this->documentIdentifier;
        }

        // プレビューのテンプレートを当てるのは、プレビュー中の文書だけ（ほかの文書は自分のテンプレートの TV を引く）
        if (array_get($this->previewObject, 'template') && $docid == $this->documentIdentifier) {
            $resource = $this->getDocument($docid, '*', null); //Ignore published when the preview.
            $resource['template'] = $this->previewObject['template'];
        } elseif ($docid == $this->documentIdentifier) {
            $resource = $this->documentObject;
        } else {
            $resource = $this->getDocument($docid, '*', $published);
        }

        if (!$resource) {
            return false;
        }
        // "tv1,tv2" is a list of names (the SQL below matches a single name otherwise)
        if (is_string($idnames) && $idnames !== '*' && strpos($idnames, ',') !== false) {
            $idnames = array_values(array_filter(array_map('trim', explode(',', $idnames)), 'strlen'));
            if (!$idnames) {
                return false;
            }
        }
        // names to match the built-in fields (pagetitle etc.); $idnames is quoted for SQL below
        $names = is_array($idnames) ? $idnames : explode(',', (string)$idnames);
        if (!$resource['template']) {
            $result = [];
            foreach ($resource as $key => $value) {
                // TVs merged into documentObject are arrays: not built-in fields
                if (is_array($value)) {
                    continue;
                }
                if ($idnames === '*' || in_array($key, $names)) {
                    $result[] = ['name' => $key, 'value' => $value];
                }
            }
            return $result;
        }

        // column names only ("*", "" or anything else falls back to all columns)
        $columns = $this->columnNames($fields);
        $fields = sprintf(
            "%s, IF(tvc.value!='',tvc.value,tv.default_text) as value",
            $columns ? $this->join(',', $columns, 'tv.') : 'tv.*'
        );
        $sort = $this->columnNames($sort);
        $dir = strtoupper(trim((string)$dir)) === 'DESC' ? 'DESC' : 'ASC';

        if (is_array($idnames) && !empty($idnames)) {
            // every element is a tv.name; positive integers are also looked up as tv.id
            // (a TV can be named with digits only, e.g. "2024")
            $ids = [];
            $tvNames = [];
            foreach ($idnames as $idname) {
                if (preg_match('@^[1-9][0-9]*$@', (string)$idname)) {
                    $ids[] = (int)$idname;
                }
                $tvNames[] = db()->escape($idname);
            }
            $conditions = [];
            if ($ids) {
                $conditions[] = sprintf('tv.id IN (%s)', implode(',', $ids));
            }
            if ($tvNames) {
                $conditions[] = sprintf("tv.name IN ('%s')", implode("','", $tvNames));
            }
            $where = sprintf('(%s)', implode(' OR ', $conditions));
        } elseif ($idnames === '*') {
            $where = 'tv.id<>0';
        } elseif (preg_match('@^[1-9][0-9]*$@', $idnames)) {
            $where = sprintf('tv.id=%s', $idnames);
        } elseif (strpos($idnames, "'") === 0) {
            $where = sprintf("tv.name IN (%s)", $idnames);
        } else {
            $where = sprintf("tv.name='%s'", db()->escape($idnames));
        }

        $result = [];
        $rs = db()->select(
            $fields,
            [
                '[+prefix+]site_tmplvars tv',
                'INNER JOIN [+prefix+]site_tmplvar_templates tvtpl  ON tvtpl.tmplvarid = tv.id',
                sprintf(
                    "LEFT JOIN [+prefix+]site_tmplvar_contentvalues tvc ON tvc.tmplvarid=tv.id AND tvc.contentid='%d'",
                    (int)$docid
                )
            ],
            sprintf('%s AND tvtpl.templateid=%d', $where, (int)$resource['template']),
            $sort ? sprintf('%s %s', $this->join(',', $sort, 'tv.'), $dir) : ''
        );
        while ($row = db()->getRow($rs)) {
            $result[] = $row;
        }

        // get default/built-in template variables
        ksort($resource);
        foreach ($resource as $key => $value) {
            // TVs merged into documentObject are arrays and come from the query above
            if (is_array($value)) {
                continue;
            }
            if ($idnames === '*' || in_array($key, $names)) {
                $result[] = ['name' => $key, 'value' => $value];
            }
        }
        return $result;
    }

    # returns an associative array containing TV rendered output values. $idnames - can be an id or name that belongs the template that the current document is using
    function getTemplateVarOutput($idnames = '*', $docid = '', $published = 1, $sep = '')
    {
        if (is_array($idnames) && empty($idnames)) {
            return false;
        }

        if (is_string($idnames) && strpos($idnames, ',') !== false) {
            $idnames = explode(',', $idnames);
        }
        $vars = ($idnames == '*' || is_array($idnames)) ? $idnames : [$idnames];
        if (!preg_match('@^[1-9][0-9]*$@', $docid)) {
            $docid = $this->documentIdentifier;
        }
        $result = $this->getTemplateVars($vars, '*', $docid, $published, '', ''); // remove sort for speed
        if ($result == false) {
            return false;
        }

        $output = [];
        foreach ($result as $row) {
            if (!empty($this->previewObject[$row['name']]) && $docid == $this->documentIdentifier) {
                //Load preview
                $row['value'] = $this->previewObject[$row['name']];
            }

            // built-in fields (pagetitle etc.) have no display format
            if (!isset($row['type']) && !is_array($row['value'])) {
                $output[$row['name']] = $row['value'];
                continue;
            }

            if (!is_array($row['value'])) {
                $row['docid'] = $docid;
                if (isset($row['sep'])) {
                    $row['sep'] = $row['sep'];
                }
                $output[$row['name']] = $this->tvProcessor($row);
            } else {
                $row['value']['docid'] = $docid;
                $row['value']['sep'] = $sep;
                $output[$row['name']] = $this->tvProcessor($row['value']);
            }
        }
        return $output;
    }

    /*
    * Template Variable Display Format
    * Created by Raymond Irving Feb, 2005
    */
    // Added by Raymond 20-Jan-2005
    public function tvProcessor($value, $format = '', $paramstring = '', $name = '', $tvtype = '', $docid = '', $sep = '')
    {
        $modx = &$this;

        if (is_array($value)) {
            if (isset($value['docid'])) {
                $docid = $value['docid'];
            }
            if (isset($value['sep'])) {
                $sep = $value['sep'];
            }
            $format = $value['display'];
            $paramstring = $value['display_params'];
            $name = $value['name'];
            $tvtype = $value['type'];
            $value = $value['value'];
        }
        // process any TV commands in value
        $docid = (int)$docid ? (int)$docid : $this->documentIdentifier;
        switch ($tvtype) {
            case 'dropdown':
            case 'listbox':
            case 'listbox-multiple':
            case 'checkbox':
            case 'option':
                // バインディングが無効のときは、コマンドにあたる値だけをほかの型と同じ扱いにする。
                // コマンドにあたらない @ で始まる値は、そのまま残す
                $bindings_enabled = $this->config('enable_bindings') == 1;
                $src = $bindings_enabled ? $tvtype : 'docform';
                $values = explode('||', $value);
                foreach ($values as $i => $v) {
                    if (strpos($v, '<?php') === 0) {
                        $v = "@@EVAL\n" . substr($v, 6);
                    }
                    if (strpos($v, '@') !== 0) {
                        continue;
                    }
                    if (!$bindings_enabled) {
                        $command = $this->splitTVCommand($v);
                        if ($command[0] === null) {
                            continue;
                        }
                    }
                    $values[$i] = $this->ProcessTVCommand($v, $name, $docid, $src);
                }
                // 値が @SELECT だけなら、結果のまま出力ウィジェットへ渡す（ほかの型と同じ。列の区切りを保つ）。
                // ほかの値と並ぶときは、文字列にしてからつなぐ
                $value = count($values) === 1 && db()->isResult($values[0])
                    ? $values[0]
                    : implode('||', array_map([$this, 'parseInput'], $values));
                break;
            default:
                $src = 'docform';
                if (strpos($value, '@') === 0) {
                    $value = $this->ProcessTVCommand($value, $name, $docid, $src);
                }
        }

        $params = [];
        if ($paramstring) {
            $cp = explode('&', $paramstring);
            foreach ($cp as $v) {
                $ar = explode('=', trim($v));
                if (!is_array($ar) || count($ar) != 2) {
                    continue;
                }
                if (strpos($ar[1], '%') !== false) {
                    $params[$ar[0]] = $this->decodeParamValue($ar[1]);
                } else {
                    $params[$ar[0]] = $ar[1];
                }
            }
        }

        if (!$value) {
            if ($format !== 'custom_widget' && $format !== 'richtext' && $format !== 'datagrid') {
                return $value;
            }

            if ($format === 'datagrid' && ($params['egmsg'] ?? '') === '') {
                return '';
            }
        }

        $id = "tv{$name}";
        $o = '';
        switch ($format) {
            case 'image':
            case 'delim': // display as delimitted list
            case 'string':
            case 'date':
            case 'dateonly':
            case 'hyperlink':
            case 'htmltag':
            case 'richtext':
            case 'unixtime':
            case 'datagrid':
            case 'htmlentities':
            case 'custom_widget':
                $o = include MODX_CORE_PATH . 'docvars/outputfilter/' . $format . '.inc.php';
                break;
            default:
                if (db()->isResult($value)) {
                    $value = $this->parseInput($value);
                }
                if ($tvtype === 'checkbox' || $tvtype === 'listbox-multiple') {
                    // add separator
                    $value = explode('||', $value);
                    $value = implode($sep, $value);
                }
                $o = $value;
                break;
        }
        return $o;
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
                // 文字列で返すときは、行の中の列を空白でつなぐ。配列で返すときは、$columns で列の配列のままにする
                $rows[] = ($type === 'array' && $columns) ? $cols : implode(' ', $cols);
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
            '*',
            '[+prefix+]site_snippets',
            sprintf("name='input:%s'", $field_type)
        );
        if (db()->count($result) == 1) {
            require_once MODX_CORE_PATH . 'element_body.class.inc.php';
            $row = db()->getRow($result);
            // 読めない manifest.json の 'file' の行は動かさず、下の標準の入力欄で値を保つ
            if (!EvoElementBody::isFileRow($row) || $this->runtimeProperties($row) !== null) {
                return eval(EvoElementBody::code('snippet', $row));
            }
            $this->refuseElement('snippet', $row['name'], $row);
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
}
