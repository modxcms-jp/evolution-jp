<?php

trait ModifiersCalcTrait
{
    private function applyCalcModifier($key, $value, $cmd, $opt)
    {
        switch ($cmd) {
            // Date time format
            case 'strftime':
            case 'date':
            case 'dateformat':
                if (!$value) {
                    return '';
                }
                if (empty($opt)) {
                    $opt = evo()->toDateFormat(null, 'formatOnly');
                }
                return datetime_format($opt, $value);
            case 'time':
                if (empty($opt)) {
                    $opt = '%H:%M';
                }
                if (!preg_match('@^[0-9]+$@', $value)) {
                    $value = strtotime($value);
                }
                return evo()->mb_strftime($opt, 0 + $value);
            case 'strtotime':
                return strtotime($value);
            // mathematical function
            case 'toint':
                return (int)$value;
            case 'tofloat':
                return (float)$value;
            case 'round':
                if (!$opt) {
                    $opt = 0;
                }
                return $cmd($value, $opt);
            case 'max':
            case 'min':
                return $cmd(explode(',', $value));
            case 'floor':
            case 'ceil':
            case 'abs':
                return $cmd($value);
            case 'math':
            case 'calc':
                $value = (int)$value;
                if (empty($value)) {
                    $value = '0';
                }
                $filter = str_replace(['[+value+]', '[+output+]', '{value}', '%s'], '?', $opt);
                $filter = preg_replace('@([a-zA-Z\n\r\t\s])@', '', $filter);
                if (strpos($filter, '?') === false) {
                    $filter = "?" . $filter;
                }
                $filter = str_replace('?', $value, $filter);
                return eval(sprintf('return %s;', $filter));
            case 'count':
                if ($value == '') {
                    return 0;
                }
                $value = explode(',', $value);
                return count($value);
            case 'sort':
            case 'rsort':
                if (strpos($value, "\n") !== false) {
                    $delim = "\n";
                } else {
                    $delim = ',';
                }
                $swap = explode($delim, $value);
                if (!$opt) {
                    $opt = SORT_REGULAR;
                } else {
                    $opt = constant($opt);
                }
                $cmd($swap, $opt);
                return implode($delim, $swap);
        }
        return $value;
    }
}
