<?php

trait ModifiersStringTrait
{
    private function applyStringModifier($key, $value, $cmd, $opt)
    {
        switch ($cmd) {
            // Encode / Decode / Hash / Escape
            case 'htmlent':
            case 'htmlentities':
                return htmlentities($value, ENT_QUOTES, evo()->config('modx_charset', 'utf-8'));
            case 'html_entity_decode':
            case 'decode_html':
            case 'html_decode':
                return html_entity_decode($value, ENT_QUOTES, evo()->config('modx_charset', 'utf-8'));
            case 'htmlspecialchars':
            case 'hsc':
            case 'encode_html':
            case 'html_encode':
                return evo()->hsc($value, ENT_QUOTES);
            case 'esc':
            case 'escape':
                return str_replace(
                    ['[', ']', '{', '}', '`'],
                    ['&#91;', '&#93;', '&#123;', '&#125;', '&#96;'],
                    evo()->hsc($value, ENT_QUOTES)
                );
            case 'sql_escape':
            case 'encode_js':
                return db()->escape($value);
            case 'spam_protect':
                return str_replace(['@', '.'], ['&#64;', '&#46;'], $value);
            case 'strip_linefeeds':
                return str_replace(["\n", "\r"], '', $value);
            case 'strip':
                if ($opt === '') {
                    $opt = ' ';
                }
                return preg_replace('/[\n\r\t\s]+/', $opt, $value);
            case 'notags':
            case 'strip_tags':
            case 'remove_html':
                if ($opt !== '') {
                    $param = [];
                    foreach (explode(',', $opt) as $v) {
                        $v = trim($v, '</> ');
                        $param[] = "<" . $v . ">";
                    }
                    $params = implode(',', $param);
                } else {
                    $params = '';
                }
                return remove_tags($value, $params);
            case 'urlencode':
            case 'url_encode':
            case 'encode_url':
                return urlencode($value);
            case 'base64_decode':
                if ($opt !== 'false') {
                    $opt = true;
                } else {
                    $opt = false;
                }
                return base64_decode($value, $opt);
            case 'urldecode':
            case 'url_decode':
                return urldecode($value);
            case 'addslashes':
            case 'rawurlencode':
            case 'rawurldecode':
            case 'base64_encode':
            case 'md5':
            case 'sha1':
            case 'json_encode':
            case 'json_decode':
                return $cmd($value);
            // String Modifiers
            case 'lcase':
            case 'strtolower':
            case 'lower_case':
                return $this->strtolower($value);
            case 'ucase':
            case 'strtoupper':
            case 'upper_case':
                return $this->strtoupper($value);
            case 'capitalize':
                $_ = explode(' ', $value);
                foreach ($_ as $i => $v) {
                    $_[$i] = ucfirst($v);
                }
                return implode(' ', $_);
            case 'zenhan':
                return mb_convert_kana(
                    $value,
                    $opt ? $opt : 'VKas',
                    evo()->config('modx_charset', 'utf-8')
                );
            case 'hanzen':
                return mb_convert_kana(
                    $value,
                    $opt ? $opt : 'VKAS',
                    evo()->config('modx_charset', 'utf-8')
                );
            case 'str_shuffle':
            case 'shuffle':
                return $this->str_shuffle($value);
            case 'reverse':
            case 'strrev':
                return $this->strrev($value);
            case 'length':
            case 'len':
            case 'strlen':
            case 'count_characters':
                return $this->strlen($value);
            case 'count_words':
                return count(preg_split('/\s+/', trim($value)));
            case 'str_word_count':
            case 'word_count':
            case 'wordcount':
                return $this->str_word_count($value);
            case 'count_paragraphs':
                return count(
                    preg_split(
                        '/\n+/',
                        preg_replace(
                            '/\r/',
                            '',
                            trim($value)
                        )
                    )
                );
            case 'strpos':
                if ($opt === '') {
                    return $value;
                }
                return $this->strpos($value, $opt);
            case 'wordwrap':
                // default: 70
                return $this->includeMdfFile('wordwrap');
            case 'wrap_text':
                $width = preg_match('/^[1-9][0-9]*$/', $opt) ? $opt : 70;
                if (evo()->config('manager_language') !== 'ja') {
                    return $this->wrapWords($value, $width);
                }
                $chunk = [];
                $bt = '';
                while ($bt != $value) {
                    $bt = $value;
                    if ($this->strlen($value) < $width) {
                        $chunk[] = $value;
                        break;
                    }
                    $chunk[] = $this->substr($value, 0, $width);
                    $value = $this->substr($value, $width);
                }
                return implode("\n", $chunk);
            case 'substr':
                if (!$opt) {
                    break;
                }
                if (strpos($opt, ',') === false) {
                    return $this->substr($value, $opt);
                }
                [$b, $e] = explode(',', $opt, 2);
                return $this->substr($value, $b, (int)$e);
            case 'limit':
            case 'trim_to': // http://www.movabletype.jp/documentation/appendices/modifiers/trim_to.html
                if (strpos($opt, '+') === false) {
                    $len = $opt;
                    $str = '';
                } else {
                    [$len, $str] = explode('+', $opt, 2);
                }
                return $this->limitText($value, $len, $str);
            case 'summary':
            case 'smart_description':
            case 'smart_desc':
                return $this->includeMdfFile('summary');
            case 'replace':
            case 'str_replace':
                if (empty($opt)) {
                    break;
                }
                if (substr_count($opt, ',') == 1 && $this->substr($opt, 0, 1) !== ',') {
                    $delim = ',';
                } elseif (substr_count($opt, '|') == 1) {
                    $delim = '|';
                } elseif (substr_count($opt, '=>') == 1) {
                    $delim = '=>';
                } elseif (substr_count($opt, '/') == 1) {
                    $delim = '/';
                } else {
                    break;
                }
                [$s, $r] = explode($delim, $opt);
                return $this->replaceText($value, $s, $r);
            case 'replace_to':
            case 'tpl':
                if ($value !== '') {
                    return $this->insertValue($opt, $value);
                }
                break;
            case 'eachtpl':
                if (strpos($value, '||') !== false) {
                    $delim = '||';
                } else {
                    $delim = ',';
                }
                $value = explode($delim, $value);
                $_ = [];
                foreach ($value as $v) {
                    $_[] = $this->insertValue($opt, $v);
                }
                return implode("\n", $_);
            case 'array_pop':
            case 'array_shift':
                if (strpos($value, '||') !== false) {
                    $delim = '||';
                } else {
                    $delim = ',';
                }
                return $cmd(explode($delim, $value));
            case 'preg_replace':
            case 'regex_replace':
                if (empty($opt) || strpos($opt, ',') === false) {
                    break;
                }
                [$s, $r] = explode(',', $opt, 2);
                return $this->replacePattern($value, $s, $r);
            case 'cat':
            case 'concatenate':
            case '.':
                if ($value !== '') {
                    return $value . $opt;
                }
                break;
            case 'sprintf':
            case 'string_format':
                if ($value !== '') {
                    return sprintf($opt, $value);
                }
                break;
            case 'number_format':
                // 「要相談」のように数で始まらない値は、0 にせずそのまま出す
                if (!preg_match('/^\s*[+-]?\.?[0-9]/', $value)) {
                    return $value;
                }
                return number_format((float)$value, (int)$opt);
            case 'money_format':
                setlocale(LC_MONETARY, setlocale(LC_TIME, 0));
                if ($value !== '') {
                    $fmt = new NumberFormatter('ja_JP', NumberFormatter::CURRENCY);
                    return $fmt->format((float)$value);
                }
                break;
            case 'tobool':
                return (bool)$value;
            case 'nl2lf':
                if ($value !== '') {
                    return str_replace(["\r\n", "\n", "\r"], '\n', $value);
                }
                break;
            case 'br2nl':
                return preg_replace('@<br[\s/]*>@i', "\n", $value);
            case 'nl2br':
                if ($opt !== '') {
                    $opt = strtolower(trim($opt));
                    if ($opt === 'false') {
                        $opt = false;
                    }
                    return nl2br($value, (bool) $opt);
                }
                return nl2br(
                    $value,
                    (evo()->config('mce_element_format') === 'xhtml')
                );
            case 'ltrim':
            case 'rtrim':
            case 'trim': // ref http://mblo.info/modifiers/custom-modifiers/rtrim_opt.html
                if ($opt === '') {
                    return $cmd($value);
                }
                return $cmd($value, $opt);
            // These are all straight wrappers for PHP functions
            case 'ucfirst':
            case 'lcfirst':
            case 'ucwords':
                return $this->$cmd($value);
        }
        return $value;
    }

    // $width 文字までで折る。空白があればそこで、空白の無い長い並びは途中で切る。
    // wordwrap() はバイト数で数えるので、多バイトの文字を 1 バイトの文字に置き換えて折り、あとで戻す
    private function wrapWords($value, $width)
    {
        $pattern = '/[^\x00-\x7e]/u';
        preg_match_all($pattern, $value, $chars);
        $wrapped = wordwrap(preg_replace($pattern, "\x7f", $value), $width, "\n", true);
        $i = 0;
        return preg_replace_callback('/\x7f/', function () use ($chars, &$i) {
            return $chars[0][$i++];
        }, $wrapped);
    }

    // limit・trim_to の本体。$len が正なら先頭から、負なら末尾から切り出して $suffix を足す。値が $len より短いときは足さない。
    // $len が整数の形でないときは値をそのまま返す
    private function limitText($value, $len, $suffix)
    {
        if ($len === '') {
            $len = 100;
        }
        if (abs($len) > $this->strlen($value)) {
            $suffix = '';
        }
        if (preg_match('/^[1-9][0-9]*$/', $len)) {
            return $this->substr($value, 0, $len) . $suffix;
        }
        if (preg_match('/^-[1-9][0-9]*$/', $len)) {
            return $suffix . $this->substr($value, $len);
        }
        return $value;
    }

    private function replaceText($value, $search, $replace)
    {
        if ($value !== '') {
            return str_replace($search, $replace, $value);
        }
        return $value;
    }

    private function replacePattern($value, $pattern, $replace)
    {
        if ($value !== '') {
            return preg_replace($pattern, $replace, $value);
        }
        return $value;
    }
}
