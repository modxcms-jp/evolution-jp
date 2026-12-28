<?php

trait ModifiersConditionTrait
{
    private function applyConditionModifier($key, $value, $cmd, $opt)
    {
        switch ($cmd) {
            case 'input':
            case 'if':
                if (!$opt) {
                    return $value;
                }
                return $opt;
            case '=':
            case 'eq':
            case 'is':
            case 'equals':
            case '==':
                $this->addCondition((int)($value == $opt));
                break;
            case 'neq':
            case 'ne':
            case 'notequals':
            case 'isnot':
            case 'isnt':
            case 'not':
            case '!=':
            case '!==':
            case '<>':
                $this->addCondition((int)($value != $opt));
                break;
            case '%':
                $divisor = (int)$opt;
                $this->addCondition((int)($divisor !== 0 && (int)$value % $divisor === 0));
                break;
            case 'isempty':
                $this->addCondition((int)empty($value));
                break;
            case 'isntempty':
            case 'isnotempty':
                $this->addCondition((int)!empty($value));
                break;
            case '>=':
            case 'gte':
            case 'eg':
            case 'isgte':
                $this->addCondition((int)($value >= $opt));
                break;
            case '<=':
            case 'lte':
            case 'el':
            case 'islte':
                $this->addCondition((int)($value <= $opt));
                break;
            case '>':
            case 'gt':
            case 'greaterthan':
            case 'isgreaterthan':
            case 'isgt':
                $this->addCondition((int)($value > $opt));
                break;
            case '<':
            case 'lt':
            case 'lowerthan':
            case 'islowerthan':
            case 'islt':
                $this->addCondition((int)($value < $opt));
                break;
            case '!<=':
                $this->addCondition((int)!($value <= $opt));
                break;
            case '!>=':
                $this->addCondition((int)!($value >= $opt));
                break;
            case '!<':
                $this->addCondition((int)!($value < $opt));
                break;
            case '!>':
                $this->addCondition((int)!($value > $opt));
                break;
            case 'find':
                $this->addCondition((int)(strpos($value, $opt) !== false));
                break;
            case 'inarray':
            case 'in_array':
            case 'in':
                $this->addInCondition($value, explode(',', $opt));
                break;
            case 'wildcard_match':
            case 'wcard_match':
            case 'wildcard':
            case 'wcard':
            case 'fnmatch':
                $this->addCondition((int)(fnmatch($opt, $value) !== false));
                break;
            case 'is_file':
            case 'is_dir':
            case 'file_exists':
            case 'is_readable':
            case 'is_writable':
                if (!$opt) {
                    $path = $value;
                } else {
                    $path = $opt;
                }
                if (strpos($path, MODX_MANAGER_PATH) !== false) {
                    exit('Can not read core path');
                }
                // サイトの中のパスだけを見る（ファイルブラウザが返す URL エンコードした値も探せる）
                $real = $cmd === 'is_dir' ? false : $this->resolveFilePath($path);
                if ($real === false && $cmd !== 'is_file') {
                    $real = $this->resolveFilePath($path, true);
                }
                $this->addCondition((int)($real !== false && $cmd($real) !== false));
                break;
            case 'is_image':
                if (!$opt) {
                    $path = $value;
                } else {
                    $path = $opt;
                }
                $path = $this->resolveFilePath($path);
                if ($path === false) {
                    $this->addCondition('0');
                    break;
                }
                $_ = getimagesize($path);
                $this->addCondition($_ ? (int)$_[0] : 0);
                break;
            case 'regex':
            case 'preg':
            case 'preg_match':
                $this->addCondition((int)preg_match($opt, $value));
                break;
            case 'isinrole':
            case 'ir':
            case 'memberof':
            case 'mo':
                // Is Member Of  (same as inrole but this one can be stringed as a conditional)
                $this->addCondition($this->includeMdfFile('memberof'));
                break;
            case 'or':
                $this->condition[] = '||';
                break;
            case 'and':
                $this->condition[] = '&&';
                break;
            case 'show':
            case 'this':
                $isvalid = $this->evalCondition();
                if ($isvalid) {
                    return $this->srcValue;
                }
                return null;
            case 'then':
                $isvalid = $this->evalCondition();
                if ($isvalid) {
                    return $this->insertValue($opt, $value);
                }
                return null;
            case 'else':
                $isvalid = $this->evalCondition();
                if (!$isvalid) {
                    return $this->insertValue($opt, $value);
                }
                break;
            case 'select':
            case 'switch':
                $raw = explode('&', $opt);
                $map = [];
                $c = count($raw);
                for ($m = 0; $m < $c; $m++) {
                    $mi = explode('=', $raw[$m], 2);
                    if (isset($mi[1])) {
                        $map[$mi[0]] = $mi[1];
                    }
                }
                return $this->selectValue($value, $map);
        }
        return $value;
    }

    private function addInCondition($value, array $list)
    {
        $this->addCondition((int)(in_array($value, $list) !== false));
    }

    // select・switch の対応表を引く。表に無い値は空
    private function selectValue($value, array $map)
    {
        if (isset($map[$value])) {
            return $map[$value];
        }
        return '';
    }

    // 条件の修飾子（:is・:gt など）の結果を積む。直前の条件を :show・:this・:then・:else が使い終えていて、
    // 間に :or・:and が無いときは、前の条件を捨てて新しい条件として積み直す
    private function addCondition($result)
    {
        $last = end($this->condition);
        if ($this->conditionUsed && $last !== false && $last !== '||' && $last !== '&&') {
            $this->condition = [];
        }
        $this->conditionUsed = false;
        $this->conditionAdded = true;
        $this->condition[] = $result;
    }

    // 条件の修飾子（:is・:gt など）が積まれていないときは、条件が無いので真とみなす
    private function evalCondition()
    {
        $this->conditionUsed = true;
        if ($this->condition === []) {
            return 1;
        }
        return (int)$this->foldCondition($this->condition);
    }

    /**
     * 積んだ条件（結果と '||'・'&&'）を、and を or より先に結びつけてたたむ。
     * 結果の間に演算子が無ければ and。結果の左右のどちらかが無い演算子（先頭・末尾）は無視し、演算子が続くときは最初のものだけを使う。結果が 1 つも無ければ、条件が無いものとして真
     */
    private function foldCondition(array $items)
    {
        $or = false;
        $and = null;
        $pending = null;
        foreach ($items as $item) {
            if ($item === '||' || $item === '&&') {
                if ($and !== null && $pending === null) {
                    $pending = $item;
                }
                continue;
            }
            if ($and === null) {
                $and = (bool)$item;
            } elseif ($pending === '||') {
                $or = $or || $and;
                $and = (bool)$item;
            } else {
                $and = $and && (bool)$item;
            }
            $pending = null;
        }
        return $and === null || $or || $and;
    }
}
