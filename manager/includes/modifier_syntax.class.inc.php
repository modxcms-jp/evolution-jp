<?php

// 修飾子の列（[*content:strip_tags:limit(100)*] の strip_tags:limit(100) の部分）の構文の解析。
// $modx・evo()・DB に触れない。引数の外に書いたタグの展開は、コンストラクターで受け取る
class ModifierSyntax
{
    // タグの開きと閉じの組。引数の閉じの区切りを探すとき（findClosure()）と、修飾子の列の途中のタグを探すとき（tagLengthAt()）に使う
    private const TAG_PAIRS = ['[*' => '*]', '[+' => '+]', '[[' => ']]', '{{' => '}}', '[(' => ')]', '[!' => '!]', '[~' => '~]'];

    private $expand;
    private $expandLimit;
    private $closureMemo = null;

    // $expand はタグの文字列を受けて展開した結果を返す。$expandLimit は、引数の外のタグを展開し直す回数の上限
    public function __construct(callable $expand, int $expandLimit)
    {
        $this->expand = $expand;
        $this->expandLimit = $expandLimit;
    }

    /**
     * 修飾子の列を、名前（cmd）と引数（opt）の組の配列にする。組が無ければ空の配列。
     * 引数の中のタグは展開せず、そのまま返す
     */
    public function split($modifiers)
    {
        $result = [];
        $cmd = '';
        $bt = '';
        // 展開しても別のタグが出続ける（自分を返すチャンクなど）ときに止める
        $expandCount = 0;
        while ($bt !== $modifiers) {
            $bt = $modifiers;
            // 引数の外（修飾子の名前や、引数と引数のあいだ）に書いたタグ（`x`{{mods}} のように、修飾子の続きを返すもの）は、
            // その場で展開して続きを読み直す。引数の中のタグは、区切ったあとで呼び出し側が展開する
            $tagLength = $expandCount < $this->expandLimit ? $this->tagLengthAt($modifiers) : 0;
            if ($tagLength) {
                $expanded = ($this->expand)(substr($modifiers, 0, $tagLength));
                if ($expanded !== substr($modifiers, 0, $tagLength)) {
                    $expandCount++;
                    $modifiers = $expanded . substr($modifiers, $tagLength);
                    continue;
                }
            }
            $c = substr($modifiers, 0, 1);
            $modifiers = substr($modifiers, 1);

            if ($c === ':' && preg_match('@^(!?[<>=]{1,2})@', $modifiers, $match)) {
                // :=, :!=, :<=, :>=, :!<=, :!>=
                $c = substr($modifiers, strlen($match[1]), 1);
                $debuginfo = sprintf('#i=0 #c=[%s] #m=[%s]', $c, $modifiers);
                if ($c === '(') {
                    $modifiers = substr($modifiers, strlen($match[1]) + 1);
                } else {
                    $modifiers = substr($modifiers, strlen($match[1]));
                }

                $delim = $this->getDelim($c, $modifiers);
                $opt = $this->getOpt($c, $delim, $modifiers);
                $modifiers = trim($this->getRemainModifiers($c, $delim, $modifiers));

                $result[] = ['cmd' => trim($match[1]), 'opt' => $opt, 'debuginfo' => $debuginfo];
                $cmd = '';
            } elseif (in_array($c, ['+', '-', '*', '/']) && preg_match('@^[0-9]+@', $modifiers, $match)) {
                // :+3, :-3, :*3 ...
                $modifiers = substr($modifiers, strlen($match[0]));
                $result[] = ['cmd' => 'math', 'opt' => '%s' . $c . $match[0]];
                $cmd = '';
            } elseif ($c === '(' || $c === '=') {
                $modifiers = $m1 = trim($modifiers);
                $delim = $this->getDelim($c, $modifiers);
                $opt = $this->getOpt($c, $delim, $modifiers);
                $modifiers = trim($this->getRemainModifiers($c, $delim, $modifiers));
                $debuginfo = sprintf('#i=1 #c=[%s] #delim=[%s] #m1=[%s] remainMdf=[%s]', $c, $delim, $m1, $modifiers);

                $result[] = ['cmd' => trim($cmd), 'opt' => $opt, 'debuginfo' => $debuginfo];

                $cmd = '';
            } elseif ($c === ':') {
                $debuginfo = sprintf('#i=2 #c=[%s] #m=[%s]', $c, $modifiers);
                if ($cmd !== '') {
                    $result[] = ['cmd' => trim($cmd), 'opt' => '', 'debuginfo' => $debuginfo];
                }

                $cmd = '';
            } elseif (trim($modifiers) == '' && trim($cmd) !== '') {
                $debuginfo = sprintf('#i=3 #c=[%s] #m=[%s]', $c, $modifiers);
                $cmd .= $c;
                $result[] = ['cmd' => trim($cmd), 'opt' => '', 'debuginfo' => $debuginfo];
                break;
            } else {
                $cmd .= $c;
            }
        }

        return $result;
    }

    // 引数を囲む区切り（" ' `）。区切りで始まらないか、閉じの区切りが無ければ false
    public function getDelim($mode, $modifiers)
    {
        $c = substr($modifiers, 0, 1);
        if (!in_array($c, ['"', "'", '`'])) {
            return false;
        }

        $closure = $mode === '(' ? sprintf('%s)', $c) : $c;
        if ($this->findClosure($modifiers, $closure) === false) {
            return false;
        }
        return $c;
    }

    // 先頭の引数。$mode は引数の開き（( か =）
    public function getOpt($mode, $delim, $modifiers)
    {
        if ($delim) {
            $closure = $mode === '(' ? $delim . ')' : $delim;
            return substr($modifiers, 1, $this->findClosure($modifiers, $closure) - 1);
        }

        if ($mode === '(') {
            return substr($modifiers, 0, $this->findClosure($modifiers, ')', 0));
        }

        return substr($modifiers, 0, $this->bareArgLength($modifiers, ':)'));
    }

    // 先頭の引数より後ろに残る修飾子の列
    public function getRemainModifiers($mode, $delim, $modifiers)
    {
        if ($delim) {
            $closure = $mode === '(' ? $delim . ')' : $delim;
            $string = $mode === '(' ? $modifiers : trim($modifiers);
            $pos = $this->findClosure($string, $closure);
            if ($pos === false) {
                return '';
            }
            return substr($string, $pos + strlen($closure));
        }

        if ($mode === '(') {
            $pos = $this->findClosure($modifiers, ')', 0);
            return $pos === false ? '' : substr($modifiers, $pos + 1);
        }
        return substr($modifiers, $this->bareArgLength($modifiers, ':'));
    }

    // 区切りで囲んだ引数の閉じの位置。$string の先頭は開きの区切りで、その次（$from）から探す。
    // 区切りの無い括弧の引数（``limit([(x)])``）は、先頭から（$from = 0）、閉じの `)` を探す。
    // 引数の中でタグが開いている間（``:then=`[*b:gt=`9`:show*]` `` の内側）の区切りは、そのタグの中のものとして数えない。
    // タグの開きは、直後が名前の文字（英数字・_・#・$・@・[・{・マルチバイト）のものだけ（[+-]・[(] のような正規表現の一部を除く）。
    // 閉じは、いちばん内側で開いているタグと同じ種類のものだけを取り出す。
    // 閉じないタグが残ったまま引数が終わるときは、最初の区切りを閉じとする。
    // 同じ文字列を getDelim()・getOpt()・getRemainModifiers() が続けて探すので、直前の結果を使い回す
    private function findClosure($string, $closure, $from = 1)
    {
        if ($this->closureMemo && $this->closureMemo[0] === $string && $this->closureMemo[1] === $closure && $this->closureMemo[3] === $from) {
            return $this->closureMemo[2];
        }
        $stop = '[{*+])!~}' . $closure[0];
        $len = strlen($string);
        $closers = [];
        $found = false;
        $i = $from;
        while ($i < $len) {
            $i += strcspn($string, $stop, $i);
            if ($i >= $len) {
                break;
            }
            if (!$closers && substr_compare($string, $closure, $i, strlen($closure)) === 0) {
                $found = $i;
                break;
            }
            $two = substr($string, $i, 2);
            if (isset(self::TAG_PAIRS[$two]) && $this->isTagNameChar(substr($string, $i + 2, 1))) {
                $closers[] = self::TAG_PAIRS[$two];
                $i += 2;
            } elseif ($closers && $two === end($closers)) {
                array_pop($closers);
                $i += 2;
            } else {
                $i++;
            }
        }
        if ($found === false) {
            $found = strpos($string, $closure, $from);
        }
        $this->closureMemo = [$string, $closure, $found, $from];
        return $found;
    }

    private function isTagNameChar($c)
    {
        return $c !== '' && (ctype_alnum($c) || strpos('_#$@[{', $c) !== false || ord($c) >= 0x80);
    }

    // $string の先頭のタグ（[*…*]・{{…}}・[[…]] など）の長さ。先頭がタグの開きでない・閉じないときは 0。
    // 中の入れ子は findClosure() と同じ数え方（直後が名前の文字の開きだけ、閉じは内側と同じ種類だけ）
    private function tagLengthAt($string)
    {
        $open = substr($string, 0, 2);
        if (!isset(self::TAG_PAIRS[$open]) || !$this->isTagNameChar(substr($string, 2, 1))) {
            return 0;
        }
        $closers = [self::TAG_PAIRS[$open]];
        $len = strlen($string);
        $i = 2;
        while ($i < $len) {
            $i += strcspn($string, '[{*+])!~}', $i);
            if ($i >= $len) {
                break;
            }
            $two = substr($string, $i, 2);
            if ($two === end($closers)) {
                array_pop($closers);
                $i += 2;
                if (!$closers) {
                    return $i;
                }
            } elseif (isset(self::TAG_PAIRS[$two]) && $this->isTagNameChar(substr($string, $i + 2, 1))) {
                $closers[] = self::TAG_PAIRS[$two];
                $i += 2;
            } else {
                $i++;
            }
        }
        return 0;
    }

    // 区切りの無い引数の長さ。$stops のどれかの文字の手前まで。タグ（[*…*]・{{…}} など）の中の文字は区切りとして数えない
    private function bareArgLength($string, $stops)
    {
        $len = strlen($string);
        $i = 0;
        while ($i < $len) {
            if (strpos($stops, $string[$i]) !== false) {
                return $i;
            }
            $tagLength = $this->tagLengthAt(substr($string, $i));
            $i += $tagLength ?: 1;
        }
        return $len;
    }
}

// 修飾子の列を当てる間の処理状態。MODIFIERS::withState() で入れ替える
class ModifierState
{
    // :show・:this が返す元の値
    public $srcValue;
    // 条件の修飾子が積んだ結果
    public $condition = [];
    // :show・:this・:then・:else が今の条件を使ったあとか
    public $conditionUsed = false;
    // 最後に当てた修飾子が条件を積んだか。PHP のチェーン（FilterChain）が、条件で終わったかを見るのに使う
    public $conditionAdded = false;
    // 値と、値を差し込む引数のタグを解析するか。PHP のチェーンでは解析しない
    public $parseValueTags = true;
    // スニペットが参照で書き換えられる値
    public $vars = [];
}
