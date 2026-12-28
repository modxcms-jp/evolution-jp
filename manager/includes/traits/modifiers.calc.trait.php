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
                return round($this->toNumber($value), (int)$opt);
            case 'max':
            case 'min':
                return $cmd(explode(',', $value));
            case 'floor':
            case 'ceil':
            case 'abs':
                return $cmd($this->toNumber($value));
            case 'math':
            case 'calc':
                $value = (int)$value;
                if (empty($value)) {
                    $value = '0';
                }
                $filter = $this->markMathValue($opt);
                $filter = preg_replace('@([a-zA-Z\n\r\t\s])@', '', $filter);
                if (strpos($filter, '?') === false) {
                    $filter = "?" . $filter;
                }
                // 10-? に -5 を差し込むと 10--5 になり、式として読めない
                if ($value < 0) {
                    $value = "({$value})";
                }
                $filter = str_replace('?', $value, $filter);
                return $this->calculate($cmd, $filter);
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

    // 数でない値は、先頭の数として読める部分（無ければ 0）にする
    private function toNumber($value)
    {
        return is_numeric($value) ? $value : (float)$value;
    }

    // 計算式の結果。正しくない式と 0 での割り算は、PHP のチェーンでは例外のまま投げ、タグではログに残して空にする
    private function calculate($cmd, $formula)
    {
        try {
            // PHP 7.4 の / は、0 で割っても警告だけで例外にならない
            set_error_handler(function ($errno, $errstr) {
                throw new DivisionByZeroError($errstr);
            }, E_WARNING);
            try {
                return eval(sprintf('return %s;', $formula));
            } finally {
                restore_error_handler();
            }
        } catch (Error $e) {
            if (!$this->parseValueTags) {
                throw $e;
            }
            evo()->logEvent(
                0,
                2,
                "Modifier '{$cmd}' execution error\n\n" .
                'Error Type: ' . get_class($e) . "\n" .
                "Formula: {$formula}\n\n" .
                "Key: {$this->key}\n" .
                'Value: ' . mb_strimwidth($this->value, 0, 100, '…') . "\n" .
                'Option: ' . var_export($this->opt, true),
                'Modifier Execution Error'
            );
            return '';
        }
    }

    // 計算式の中の、値を差し込む記号を ? にそろえる
    private function markMathValue($opt)
    {
        return str_replace(['[+value+]', '[+output+]', '{value}', '%s'], '?', $opt);
    }

    // 計算式は eval するので、PHP のチェーンからは、数と演算子と値を差し込む記号だけの式を受ける
    private function assertMathExpression($opt)
    {
        if (!preg_match('@\A[0-9+\-*/%(). ?]*\z@', $this->markMathValue($opt))) {
            throw new InvalidArgumentException('計算式に使えるのは、数・+-*/%().・空白と、値を差し込む記号（?・%s・{value}・[+value+]・[+output+]）だけです。');
        }
    }
}
