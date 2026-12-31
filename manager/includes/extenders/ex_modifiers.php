<?php

if (!defined('MODX_CORE_PATH')) {
    define('MODX_CORE_PATH', MODX_BASE_PATH . 'manager/includes/');
}

$this->filter = new MODIFIERS;

class MODIFIERS
{
    // parsePhx() が結果を覚えない修飾子。
    // ページの外（プレースホルダー・<head>・</body> の前）を書き換えるのが目的で、返す値は '' に決まっている。
    // 覚えると 2 回目に書き換えが起きない（間で上書きされたプレースホルダーを setvar で設定し直せない など）。
    // getValueFromPreset() にこの種の修飾子を足したときは、ここにも足す
    private const PHX_UNCACHEABLE_MODIFIERS = [
        'setvar',
        'csstohead',
        'htmltohead',
        'htmltobottom',
        'jstohead',
        'jstobottom',
    ];

    public $documentObject;
    public $placeholders = [];
    public $vars = [];
    public $srcValue;
    public $condition = [];
    // :show・:this・:then・:else が今の条件を使ったあとか。使ったあとに条件の修飾子を足すと、新しい条件として積み直す
    private $conditionUsed = false;
    public $condModifiers;
    // モディファイアの部品（mdf_memberof・mdf_moduser）が 1 リクエストの間だけ使う結果の控え
    public $cache = [];
    // getSnippetFromFile() がコアの部品（extenders/modifiers/）から読んだ修飾子の名前。parsePhx() が覚えてよいかの判定に使う
    private $coreModifierFiles = [];

    // いま当てている修飾子のタグ（名前:修飾子）。入れ子の分を積み、展開の循環の警告に出す
    private $filterTrail = [];

    // getSnippetFromDB() が読んだ設定値（プロパティ）。修飾子の名前と DB の名前は違うことがある（phx: の有無）
    private $snippetProperties = [];
    private $closureMemo = null;

    // タグの開きと閉じの組。引数の閉じの区切りを探すとき（findClosure()）と、修飾子の列の途中のタグを探すとき（tagLengthAt()）に使う
    private const TAG_PAIRS = ['[*' => '*]', '[+' => '+]', '[[' => ']]', '{{' => '}}', '[(' => ')]', '[!' => '!]', '[~' => '~]'];

    public $key;
    public $value;
    public $opt;

    public function __construct()
    {
        // 設定は DocumentParser::loadExtension() が、この部品を読み込む前に読み込んでいる
        mb_internal_encoding(evo()->config('modx_charset', 'utf-8'));

        $this->condModifiers = '=,is,eq,equals,ne,neq,notequals,isnot,isnt,not,%,isempty,isnotempty,isntempty,>=,gte,eg,gte,greaterthan,>,gt,isgreaterthan,isgt,lowerthan,<,lt,<=,lte,islte,islowerthan,islt,el,find,in,inarray,in_array,fnmatch,wcard,wcard_match,wildcard,wildcard_match,is_file,is_dir,file_exists,is_readable,is_writable,is_image,regex,preg,preg_match,memberof,mo,isinrole,ir';
    }

    // $breakTags が true なら、修飾子を 1 つ当てるたびに結果のタグの記号を崩す（parsePhx() を参照）
    public function phxFilter($key, $value, $modifiers, $breakTags = false)
    {
        // 修飾子は文字列の値を受ける前提で、配列は下の strpos() などで止まる（PHP 8 は TypeError、7.4 は警告から 500）。
        // 配列（?b[]=x のようなリクエストの値、配列を入れたプレースホルダー、配列を返すスニペット）は、
        // 修飾子を当てずに空にする。修飾子の無いタグも配列は差し込まず空になるので、それとそろえる。
        // id( と id の省略形（:362）で始まる列は値を使わずに文書の項目を読むので、配列のまま当て、値も先に解析しない。
        // 括弧の中が空と評価されたときは、id 修飾子（getValueFromPreset()）が配列なら空を返す
        $this->filterTrail[] = mb_strimwidth("{$key}:{$modifiers}", 0, 100, '…');
        // 入れ子の呼び出し（引数の中のタグ、修飾子として呼んだスニペットが解析したタグ）は、
        // 外側の修飾子が使っている途中の値（:show の元の値、条件の積み重ね、スニペットへ渡す参照）を上書きする。
        // 控えておき、終わったら外側の値に戻す。vars の中身は参照のまま戻るので、外側のスニペットは続けて値を書き換えられる
        $outerState = count($this->filterTrail) > 1
            ? [$this->srcValue, $this->condition, $this->vars, $this->conditionUsed]
            : null;
        try {
            if (!$this->startsWithIdModifier($modifiers)) {
                if (is_array($value)) {
                    return '';
                }
                $value = $this->parseDocumentSource($value);
            }
            $this->srcValue = $value;
            $modifiers = trim($modifiers);
            $modifiers = ':' . trim($modifiers, ':');
            $modifiers = str_replace(["\r\n", "\r"], "\n", $modifiers);
            $modifiers = $this->splitEachModifiers($modifiers);

            // 引数の [+key+] の値（setModifiersVariable()）は、いちばん外側のタグの引数を読み終えるまで残す。
            // 入れ子の呼び出しで消すと、外側の残りの引数が読めない。
            // 入れ子では phx・dummy だけを足す（空のままだと parseText() が引数の [+dummy:…+] を読まない）
            if ($outerState === null) {
                $this->placeholders = ['phx' => '', 'dummy' => ''];
            } else {
                $this->placeholders += ['phx' => '', 'dummy' => ''];
            }
            $this->condition = [];
            $this->conditionUsed = false;
            $this->vars = [];
            $this->vars['name'] = &$key;
            $value = $this->parsePhx($key, $value, $modifiers, $breakTags);
            $this->vars = [];
            return $value;
        } finally {
            if ($outerState !== null) {
                [$this->srcValue, $this->condition, $this->vars, $this->conditionUsed] = $outerState;
            }
            array_pop($this->filterTrail);
        }
    }

    private function startsWithIdModifier($modifiers)
    {
        if (strpos($modifiers, 'id(') === 0) {
            return true;
        }
        // 先頭の修飾子の名前。/ の後ろが数字のもの（:1/5）は splitEachModifiers() が割り算として切り出すので、省略形にならない
        $cmd = trim(substr($modifiers, 0, strcspn($modifiers, ':(=')));
        return strpos($cmd, '/') === false && $this->isIdShorthand($cmd);
    }

    // 数字だけの修飾子の名前（:5 や :1/5）。id で文書を指す id 修飾子の省略形
    private function isIdShorthand($cmd)
    {
        return (bool) preg_match('@^[1-9][/0-9]*$@', $cmd);
    }

    public function _getDelim($mode, $modifiers)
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

    // 区切りで囲んだ引数の閉じの位置。$string の先頭は開きの区切りで、その次（$from）から探す。
    // 区切りの無い括弧の引数（``limit([(x)])``）は、先頭から（$from = 0）、閉じの `)` を探す。
    // 引数の中でタグが開いている間（``:then=`[*b:gt=`9`:show*]` `` の内側）の区切りは、そのタグの中のものとして数えない。
    // タグの開きは、直後が名前の文字（英数字・_・#・$・@・[・{・マルチバイト）のものだけ（[+-]・[(] のような正規表現の一部を除く）。
    // 閉じは、いちばん内側で開いているタグと同じ種類のものだけを取り出す。
    // 閉じないタグが残ったまま引数が終わるときは、最初の区切りを閉じとする。
    // 同じ文字列を _getDelim()・_getOpt()・_getRemainModifiers() が続けて探すので、直前の結果を使い回す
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

    public function _getOpt($mode, $delim, $modifiers)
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

    public function _getRemainModifiers($mode, $delim, $modifiers)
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

    public function _fetchContent($string, $delim)
    {
        $len = strlen($delim);
        $string = $this->parseDocumentSource($string);
        return substr($string, strpos($string, $delim) + $len);
    }

    public function splitEachModifiers($modifiers)
    {
        global $modx;

        $cmd = '';
        $bt = '';
        // 引数の外のタグを展開し直す回数。展開しても別のタグが出続ける（自分を返すチャンクなど）ときに止める
        $expandLimit = (int) (evo()->maxParserPasses ?: 10);
        $expandCount = 0;
        while ($bt !== $modifiers) {
            $bt = $modifiers;
            // 引数の外（修飾子の名前や、引数と引数のあいだ）に書いたタグ（`x`{{mods}} のように、修飾子の続きを返すもの）は、
            // その場で展開して続きを読み直す。引数の中のタグは、区切ったあとで展開する（下の $result の opt）
            $tagLength = $expandCount < $expandLimit ? $this->tagLengthAt($modifiers) : 0;
            if ($tagLength) {
                $expanded = $this->parseDocumentSource(substr($modifiers, 0, $tagLength));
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

                $delim = $this->_getDelim($c, $modifiers);
                $opt = $this->_getOpt($c, $delim, $modifiers);
                $modifiers = trim($this->_getRemainModifiers($c, $delim, $modifiers));

                $result[] = ['cmd' => trim($match[1]), 'opt' => $opt, 'debuginfo' => $debuginfo];
                $cmd = '';
            } elseif (in_array($c, ['+', '-', '*', '/']) && preg_match('@^[0-9]+@', $modifiers, $match)) {
                // :+3, :-3, :*3 ...
                $modifiers = substr($modifiers, strlen($match[0]));
                $result[] = ['cmd' => 'math', 'opt' => '%s' . $c . $match[0]];
                $cmd = '';
            } elseif ($c === '(' || $c === '=') {
                $modifiers = $m1 = trim($modifiers);
                $delim = $this->_getDelim($c, $modifiers);
                $opt = $this->_getOpt($c, $delim, $modifiers);
                $modifiers = trim($this->_getRemainModifiers($c, $delim, $modifiers));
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

        if (empty($result)) {
            return [];
        }

        foreach ($result as $i => $a) {
            $a['opt'] = $this->parseDocumentSource($a['opt']);
            $result[$i]['opt'] = evo()->parseText($a['opt'], $this->placeholders);
        }

        return $result;
    }

    // $breakTags が true なら、修飾子を 1 つ当てるたびに結果のタグの記号を崩す。
    // リクエストの値（[[$_GET[...]]] など）で、:urldecode などで戻したタグを続く修飾子（:summary など）が解析しないため
    public function parsePhx($key, $value, $modifiers, $breakTags = false)
    {
        static $cache = [];
        $cacheKey = null;
        // 覚えるのは値が文字列・数などのときだけ（オブジェクトや配列は serialize() できないことがある）
        if (is_scalar($value) || $value === null) {
            // 値に本文などの長い文字列が入るので、キーには 128 ビットのハッシュを使う（32 ビットでは別の引数と重なりうる）。
            // serialize() は長さと型を含むので、名前・値・修飾子の境目がずれて同じ文字列になることもない。
            // タグの記号を崩すかどうかで結果が変わるので、$breakTags もキーに含める
            $cacheKey = md5(serialize([$key, $value, $modifiers, $breakTags]));
            if (isset($cache[$cacheKey])) {
                return $cache[$cacheKey];
            }
        }
        if (empty($modifiers)) {
            return '';
        }

        foreach ($modifiers as $m) {
            $lastKey = strtolower($m['cmd']);
        }

        $_ = explode(',', $this->condModifiers);
        if (in_array($lastKey, $_)) {
            $modifiers[] = ['cmd' => 'then', 'opt' => '1'];
            $modifiers[] = ['cmd' => 'else', 'opt' => '0'];
        }

        foreach ($modifiers as $i => $a) {
            $fstart = evo()->getMicroTime();
            $value = $this->Filter($key, $value, $a['cmd'], $a['opt']);
            if ($breakTags) {
                $value = evo()->breakTagDelimitersRecursive($value);
            }
            if (evo()->debug) {
                evo()->addLogEntry(
                    sprintf(
                        'evo()->filter->%s(:%s)',
                        __FUNCTION__,
                        $a['cmd']
                    ),
                    $fstart
                );
            }
        }
        // 覚えない組は保存しないので、上の読み出しで当たるのは覚えてよい組だけ（当たったときの判定は要らない）
        if ($cacheKey !== null && $this->isCacheablePhx($key, $modifiers)) {
            $cache[$cacheKey] = $value;
        }
        return $value;
    }

    // 結果が名前・値・修飾子だけで決まる組か。決まらない組を覚えると、同じ組の 2 回目に古い結果を返す
    private function isCacheablePhx($key, $modifiers)
    {
        // Filter() が値の代わりに今の文書の id を使う
        if ($key === 'documentObject') {
            return false;
        }
        foreach ($modifiers as $m) {
            $cmd = $m['cmd'];
            // 名前にタグを含むと、Filter() で解析するまで何の修飾子か決まらない
            if (strpos($cmd, '[') !== false || strpos($cmd, '{') !== false) {
                return false;
            }
            $opt = $m['opt'];
            $cmd = $this->normalizeCmd($cmd, $opt);
            if (in_array($cmd, self::PHX_UNCACHEABLE_MODIFIERS, true)) {
                return false;
            }
            // スニペット（DB・assets/modifiers などのファイル）を修飾子として呼ぶもの。中身は何でも書けるので、
            // 時刻・カウンター・ほかのプレースホルダーを見ると、同じ組でも結果が変わる。
            // コアの部品（extenders/modifiers/ の summary など）は値と修飾子だけで決まるので覚える
            // （getValueFromPreset() が includeMdfFile() で同じファイルを呼ぶ場合と扱いをそろえる）。
            // summary・addbreak は値に残ったタグを解析するが、値は phxFilter() が先に解析し切るので、
            // タグが残るのは :id(...) で始まる修飾子などに限られる。
            // Filter() で一度呼んだあとなので、snippetCache を見るだけで済む
            if ($this->snippet_exists($cmd) && !isset($this->coreModifierFiles[$cmd])) {
                return false;
            }
        }
        return true;
    }

    // Parser: modifier detection and eXtended processing if needed
    public function Filter($key, $value, $cmd, $opt = '')
    {
        if ($key === 'documentObject') {
            $value = evo()->documentIdentifier;
        }
        $cmd = $this->normalizeCmd($this->parseDocumentSource($cmd), $opt);

        if ($this->snippet_exists($cmd)) {
            $value = $this->getValueFromPHP($key, $value, $cmd, $opt);
        } elseif ($this->chunk_exists($cmd)) {
            if (strlen(trim($value))) {
                $value = $this->getValueFromHTML($key, $value, $cmd, $opt);
            }
        } else {
            $value = $this->getValueFromPreset($key, $value, $cmd, $opt);
        }

        if ($value === null) {
            return '';
        }

        return str_replace('[+key+]', $key, $value);
    }

    // 修飾子の名前を Filter() で振り分ける形にそろえる。数字だけの名前（:5 や :1/5）は、id で文書を指す id 修飾子になる
    private function normalizeCmd($cmd, &$opt)
    {
        if ($this->isIdShorthand($cmd)) {
            if (strpos($cmd, '/') !== false) {
                $cmd = $this->substr($cmd, strrpos($cmd, '/') + 1);
            }
            $opt = $cmd;
            $cmd = 'id';
        }

        $cmd = strtolower($cmd);
        if ($cmd === 'encode_sha1') {
            $cmd = 'sha1';
        }
        return $cmd;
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

    /**
     * ファイル系の修飾子が読むファイル（$isDir ならフォルダー）の実パス。読めない・許さない場所なら false。
     * サイトのルートの下（evo()->resolveSitePath() の決まり）に加え、メディアの置き場（rb_base_dir）の実体の下も読む。
     * content/ をシンボリックリンクでサイトの外へ出した構成のため（assets/docs/file-storage.md）。
     * rb_base_dir は利用者ごとの設定で変えられるので、システム設定の値だけを使う。@FILE・@INCLUDE はここを通らない
     */
    private function resolveFilePath($value, $isDir = false)
    {
        $mediaRoot = str_replace('[(base_path)]', MODX_BASE_PATH, (string)evo()->systemConfig('rb_base_dir', ''));
        return evo()->resolveSitePath($value, $isDir, $mediaRoot);
    }

    public function snippet_exists($cmd)
    {
        global $modx;

        if (!$cmd) {
            return 0;
        }

        if (isset($modx->snippetCache['phx:' . $cmd])) {
            if (!$modx->snippetCache['phx:' . $cmd]) {
                return 0;
            }
            return 1;
        }

        if (isset($modx->snippetCache[$cmd])) {
            if (!$modx->snippetCache[$cmd]) {
                return 0;
            }
            return 1;
        }

        $code = $this->getSnippetFromDB($cmd);
        if ($code) {
            $modx->snippetCache['phx:' . $cmd] = $code;
            $modx->snippetCache['phx:' . $cmd . 'Props'] = $this->snippetProperties[$cmd] ?? '';
            return 1;
        }

        $code = $this->getSnippetFromFile($cmd);
        if ($code) {
            $modx->snippetCache['phx:' . $cmd] = $code;
            $modx->snippetCache['phx:' . $cmd . 'Props'] = '';
            return 1;
        }

        $modx->snippetCache['phx:' . $cmd] = false;
        return 0;
    }

    public function chunk_exists($cmd)
    {
        if (evo()->getChunk('phx:' . $cmd)) {
            return 1;
        }

        if (evo()->getChunk($cmd) && strpos(evo()->getChunk($cmd), '[+value+]') !== false) {
            return 1;
        }

        return 0;
    }

    public function getValueFromPHP($key, $value, $cmd, $opt)
    {
        global $modx;

        $name = array_get($modx->snippetCache, 'phx:' . $cmd) ? 'phx:' . $cmd : $cmd;
        $code = array_get($modx->snippetCache, $name);
        // 普通に呼んだとき（evalSnippet()）と同じく、スニペットの設定値を渡す。ファイルの修飾子と addFilter() で足したものは Props が空
        $properties = (string) array_get($modx->snippetCache, $name . 'Props');
        $params = $properties === '' ? [] : evo()->castBooleanParams(evo()->parseProperties($properties));

        ob_start();
        // スニペットが参照（$this->vars['value']）で値を書き換えたかを見分けるための、元の値
        $original = $value;
        $this->setupEvalContext($value, $opt);
        // DB のスニペットは、普通に呼んだときと同じく、自分の設定値を event()->params で読める。終わったら外側の値に戻す
        $savedParams = null;
        if ($properties !== '') {
            $savedParams = evo()->event->saveParams();
            evo()->event->params = $params;
        }
        try {
            $return = $this->executeEvalCode($code, $cmd, $key, $value, $opt, $params);
        } finally {
            if ($savedParams !== null) {
                evo()->event->restoreParams($savedParams);
            }
        }
        $msg = ob_get_contents();
        ob_end_clean();

        if ($value === $original) {
            $value = $msg . $return;
        }

        return $value;
    }

    private function setupEvalContext(&$value, &$opt)
    {
        $this->vars['value'] = &$value;
        $this->vars['input'] = &$value;
        $this->vars['option'] = &$opt;
        $this->vars['options'] = &$opt;
    }

    private function executeEvalCode($code, $cmd, $key, $value, $opt, array $params)
    {
        $errorOccurred = false;

        set_error_handler(function($errno, $errstr, $errfile, $errline) use ($code, $cmd, $key, $value, $opt, &$errorOccurred) {
            $this->logEvalError($errno, $errstr, $errfile, $errline, $code, $cmd, $key, $value, $opt);
            // 非推奨と NOTICE は、ログに残すだけにして結果を使う（PHP の版を上げただけで出力が消えないように）
            if (!in_array($errno, [E_DEPRECATED, E_USER_DEPRECATED, E_NOTICE, E_USER_NOTICE], true)) {
                $errorOccurred = true;
            }
            return true; // エラーを抑制（通常のエラーハンドラーに渡さない）
        });

        try {
            if (strpos($code, ';') !== false) {
                // evalされるコード内で使用される可能性がある変数
                global $modx;
                $options = $opt;
                $output = $value;
                $name = $key;
                // スニペットの設定値。修飾子の変数（$value・$opt など）と同じ名前のものは入れない
                extract($params, EXTR_SKIP);
                $return = @eval($code); // @ でPHP標準のエラー出力も抑制
            } else {
                $return = @call_user_func_array($code, $this->acceptedArguments($code, [$value, $opt]));
            }
        } finally {
            restore_error_handler();
        }

        // 警告（WARNING）以上のエラーが起きた場合は空文字列を返す
        if ($errorOccurred) {
            return '';
        }

        return $return;
    }

    // PHP 8 は、組み込み関数に受け取れる数より多い引数を渡すとエラーになる。
    // PHP 7.4 は警告にとどまり、executeEvalCode() が結果を空にするので、引数を変えない
    private function acceptedArguments($function, array $args)
    {
        if (PHP_VERSION_ID < 80000 || !function_exists($function)) {
            return $args;
        }
        $reflection = new ReflectionFunction($function);
        if (!$reflection->isInternal() || $reflection->isVariadic()) {
            return $args;
        }
        return array_slice($args, 0, $reflection->getNumberOfParameters());
    }

    private function logEvalError($errno, $errstr, $errfile, $errline, $code, $cmd, $key, $value, $opt)
    {
        $codeLines = explode("\n", $code);
        $errorContext = '';
        $contextRange = 3;

        $startLine = max(0, $errline - $contextRange - 1);
        $endLine = min(count($codeLines) - 1, $errline + $contextRange - 1);

        for ($i = $startLine; $i <= $endLine; $i++) {
            $lineNum = $i + 1;
            $marker = ($lineNum === $errline) ? '>>> ' : '    ';
            $errorContext .= sprintf("%s%d: %s\n", $marker, $lineNum, $codeLines[$i] ?: '');
        }

        $errorType = $this->getErrorTypeName($errno);
        $valuePreview = is_string($value) && strlen($value) > 100
            ? substr($value, 0, 100) . '...'
            : var_export($value, true);

        evo()->logEvent(
            0,
            2,
            "Modifier '{$cmd}' execution error\n\n" .
            "Error Type: {$errorType}\n" .
            "Error Message: {$errstr}\n" .
            "Error Line: {$errline}\n\n" .
            "Key: {$key}\n" .
            "Value: {$valuePreview}\n" .
            "Option: " . var_export($opt, true) . "\n\n" .
            "Code Context:\n{$errorContext}\n" .
            "Full Code:\n{$code}",
            'Modifier Execution Error'
        );
    }

    private function getErrorTypeName($errno)
    {
        $errorTypes = [
            E_ERROR => 'ERROR',
            E_WARNING => 'WARNING',
            E_PARSE => 'PARSE',
            E_NOTICE => 'NOTICE',
            E_CORE_ERROR => 'CORE_ERROR',
            E_CORE_WARNING => 'CORE_WARNING',
            E_COMPILE_ERROR => 'COMPILE_ERROR',
            E_COMPILE_WARNING => 'COMPILE_WARNING',
            E_USER_ERROR => 'USER_ERROR',
            E_USER_WARNING => 'USER_WARNING',
            E_USER_NOTICE => 'USER_NOTICE',
            E_RECOVERABLE_ERROR => 'RECOVERABLE_ERROR',
            E_DEPRECATED => 'DEPRECATED',
            E_USER_DEPRECATED => 'USER_DEPRECATED',
        ];

        return $errorTypes[$errno] ?? 'UNKNOWN';
    }

    public function getSnippetFromDB($cmd)
    {
        $rs = db()->select(
            'snippet,properties',
            '[+prefix+]site_snippets',
            sprintf('name=\'phx:%1$s\' OR name=\'%1$s\'', db()->escape($cmd)),
            '',
            1
        );
        $row = db()->getRow($rs);
        if (!$row) {
            return false;
        }

        $this->snippetProperties[$cmd] = (string) $row['properties'];
        return $row['snippet'];
    }

    public function getSnippetFromFile($cmd)
    {
        $_ = [
            sprintf('%sassets/modifiers/mdf_%s.inc.php', MODX_BASE_PATH, $cmd),
            sprintf('%sassets/modifiers/%s.php', MODX_BASE_PATH, $cmd),
            sprintf('%sassets/plugins/phx/modifiers%s.phx.php', MODX_BASE_PATH, $cmd),
        ];
        // 条件系のモディファイアは getValueFromPreset() で $this->condition に積む。
        // コアの同名ファイル（mdf_memberof.inc.php など）は真偽を返す部品なので、
        // 単独のスニペットとして動かすと条件が積まれず、then・else の条件式が空になる
        $corePath = sprintf('%sextenders/modifiers/mdf_%s.inc.php', MODX_CORE_PATH, $cmd);
        if (!in_array($cmd, explode(',', $this->condModifiers), true)) {
            $_[] = $corePath;
        }
        foreach ($_ as $mdf_path) {
            if (is_file($mdf_path)) {
                break;
            }
            $mdf_path = false;
        }

        if (empty($mdf_path)) {
            return false;
        }
        if ($mdf_path === $corePath) {
            $this->coreModifierFiles[$cmd] = true;
        }

        $code = trim(@file_get_contents($mdf_path));
        if (substr($code, 0, 5) === '<?php') {
            return substr($code, 6);
        }
        if (substr($code, 0, 2) === '<?') {
            return substr($code, 3);
        }
        if (substr($code, -2) === '?>') {
            return substr($code, 0, -2);
        }
        return $code;
    }

    public function getValueFromHTML($key, $value, $cmd, $opt)
    {
        if (evo()->getChunk('phx:' . $cmd)) {
            $html = evo()->getChunk('phx:' . $cmd);
        } elseif (evo()->getChunk($cmd) && strpos(evo()->getChunk($cmd), '[+value+]') !== false) {
            $html = evo()->getChunk($cmd);
        } else {
            return false;
        }

        $html = str_replace(['[+value+]', '[+output+]'], $value, $html);
        $value = str_replace(['[+options+]', '[+param+]'], $opt, $html);

        return $value;
    }

    public function isEmpty($cmd, $value)
    {
        if ($value !== '') {
            return false;
        }

        $_ = explode(
            ',',
            $this->condModifiers . ',_default,default,if,input,or,and,show,this,select,switch,then,else,id,ifempty,smart_desc,smart_description,summary'
        );
        if (in_array($cmd, $_)) {
            return false;
        }
        return true;
    }

    public function getValueFromPreset($key, $value, $cmd, $opt)
    {
        global $modx;

        if ($this->isEmpty($cmd, $value)) {
            return '';
        }

        $this->key = $key;
        $this->value = $value;
        $this->opt = $opt;
        switch ($cmd) {
            // Conditional Modifiers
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
                $this->addCondition((int)($value == $opt));
                break;
            case 'neq':
            case 'ne':
            case 'notequals':
            case 'isnot':
            case 'isnt':
            case 'not':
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
            case 'find':
                $this->addCondition((int)(strpos($value, $opt) !== false));
                break;
            case 'inarray':
            case 'in_array':
            case 'in':
                $opt = explode(',', $opt);
                $this->addCondition((int)(in_array($value, $opt) !== false));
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
                    $opt = str_replace(['[+value+]', '[+output+]', '{value}', '%s'], $value, $opt);
                    return $opt;
                }
                return null;
            case 'else':
                $isvalid = $this->evalCondition();
                if (!$isvalid) {
                    $opt = str_replace(['[+value+]', '[+output+]', '{value}', '%s'], $value, $opt);
                    return $opt;
                }
                break;
            case 'select':
            case 'switch':
                $raw = explode('&', $opt);
                $map = [];
                $c = count($raw);
                for ($m = 0; $m < $c; $m++) {
                    $mi = explode('=', $raw[$m], 2);
                    $map[$mi[0]] = $mi[1] ?? null;
                }
                if (isset($map[$value])) {
                    return $map[$value];
                }
                return '';
            // End of Conditional Modifiers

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
                    ['[', ']', '`'],
                    ['&#91;', '&#93;', '&#96;'],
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
                if (!strpos($params, '<br>') === false) {
                    $value = preg_replace(
                        '@<br[ /]*>@',
                        "\n",
                        preg_replace(
                            '@(<br[ /]*>)\n@',
                            '$1',
                            $value
                        )
                    );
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
                if (evo()->config('manager_language') !== 'japanese-utf8') {
                    return wordwrap($value, $width, "\n", true);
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
                if ($len === '') {
                    $len = 100;
                }
                if (abs($len) > $this->strlen($value)) {
                    $str = '';
                }
                if (preg_match('/^[1-9][0-9]*$/', $len)) {
                    return $this->substr($value, 0, $len) . $str;
                }
                if (preg_match('/^-[1-9][0-9]*$/', $len)) {
                    return $str . $this->substr($value, $len);
                }
                break;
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
                if ($value !== '') {
                    return str_replace($s, $r, $value);
                }
                break;
            case 'replace_to':
            case 'tpl':
                if ($value !== '') {
                    return str_replace(['[+value+]', '[+output+]', '{value}', '%s'], $value, $opt);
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
                    $_[] = str_replace(['[+value+]', '[+output+]', '{value}', '%s'], $v, $opt);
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
                if ($value !== '') {
                    return preg_replace($s, $r, $value);
                }
                break;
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
                // 数で始まらない値は、0 にせずそのまま出す
                if (!preg_match('/^\s*[+-]?\.?[0-9]/', $value)) {
                    return $value;
                }
                return number_format($this->toNumber($value), (int)$opt);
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
                    (evo()->config('mce_element_format') === 'html')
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
                $filter = str_replace(['[+value+]', '[+output+]', '{value}', '%s'], '?', $opt);
                $filter = preg_replace('@([a-zA-Z\n\r\t\s])@', '', $filter);
                if (strpos($filter, '?') === false) {
                    $filter = "?" . $filter;
                }
                // -? に負の値を差し込むと --5 になり、式として読めない
                if ($value < 0) {
                    $filter = str_replace('-?', "-({$value})", $filter);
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
            // Resource fields
            case 'id':
                if ($opt) {
                    return $this->getDocumentObject($opt, $key);
                }
                // 括弧の中が空なら値をそのまま返すので、配列は続く修飾子に渡さず空にする
                if (is_array($value)) {
                    return '';
                }
                break;
            case 'type':
            case 'contenttype':
            case 'pagetitle':
            case 'longtitle':
            case 'description':
            case 'alias':
            case 'introtext':
            case 'link_attributes':
            case 'published':
            case 'pub_date':
            case 'unpub_date':
            case 'parent':
            case 'isfolder':
            case 'content':
            case 'richtext':
            case 'template':
            case 'menuindex':
            case 'searchable':
            case 'cacheable':
            case 'createdby':
            case 'createdon':
            case 'editedby':
            case 'editedon':
            case 'deleted':
            case 'deletedon':
            case 'deletedby':
            case 'publishedon':
            case 'publishedby':
            case 'menutitle':
            case 'donthit':
            case 'haskeywords':
            case 'privateweb':
            case 'privatemgr':
            case 'content_dispo':
            case 'hidemenu':
                if ($cmd === 'contenttype') {
                    $cmd = 'contentType';
                }
                return $this->getDocumentObject($value, $cmd);
            case 'title':
                $pagetitle = $this->getDocumentObject($value, 'pagetitle');
                $longtitle = $this->getDocumentObject($value, 'longtitle');
                return $longtitle ? $longtitle : $pagetitle;
            case 'shorttitle':
                $pagetitle = $this->getDocumentObject($value, 'pagetitle');
                $menutitle = $this->getDocumentObject($value, 'menutitle');
                return $menutitle ? $menutitle : $pagetitle;
            case 'templatename':
                $rs = db()->select('templatename', '[+prefix+]site_templates', "id='" . $value . "'");
                $templateName = db()->getValue($rs);
                return !$templateName ? '(blank)' : $templateName;
            case 'getfield':
                if (!$opt) {
                    $opt = 'content';
                }
                return evo()->getField($opt, $value);
            case 'children':
            case 'childids':
                if ($value == '') {
                    $value = 0;
                } // 値がない場合はルートと見なす
                $published = 1;
                if ($opt == '') {
                    $opt = 'page';
                }
                $options = explode(',', $opt);
                $where = [];
                foreach ($options as $option) {
                    switch (trim($option)) {
                        case 'page':
                        case '!folder':
                        case '!isfolder':
                            $where[] = 'sc.isfolder=0';
                            break;
                        case 'folder':
                        case 'isfolder':
                            $where[] = 'sc.isfolder=1';
                            break;
                        case  'menu':
                        case  'show_menu':
                            $where[] = 'sc.hidemenu=0';
                            break;
                        case '!menu':
                        case '!show_menu':
                            $where[] = 'sc.hidemenu=1';
                            break;
                        case  'published':
                            $published = 1;
                            break;
                        case '!published':
                            $published = 0;
                            break;
                    }
                }
                $where = implode(' AND ', $where);
                $children = evo()->getDocumentChildren($value, $published, '0', 'id', $where);
                $result = [];
                foreach ((array)$children as $child) {
                    $result[] = $child['id'];
                }
                return implode(',', $result);
            case 'fullurl':
                if (!is_numeric($value)) {
                    return $value;
                }
                return evo()->makeUrl($value);
            case 'makeurl':
                if (!is_numeric($value)) {
                    return $value;
                }
                if (!$opt) {
                    $opt = 'full';
                }
                return evo()->makeUrl($value, '', '', $opt);

            // File system
            case 'getimageinfo':
            case 'imageinfo':
                $path = $this->resolveFilePath($value);
                if ($path === false) {
                    return '';
                }
                $_ = getimagesize($path);
                if (!$_ || !$_[0]) {
                    return '';
                }
                // 表示上の大きさ(Orientation 5〜8 の JPEG は幅と高さが入れ替わる)
                [$info['width'], $info['height']] = image_display_size($path, $_);
                if ($info['width'] > $info['height']) {
                    $info['aspect'] = 'landscape';
                } elseif ($info['width'] < $info['height']) {
                    $info['aspect'] = 'portrait';
                } else {
                    $info['aspect'] = 'square';
                }
                switch ($_[2]) {
                    case IMAGETYPE_GIF:
                        $info['type'] = 'gif';
                        break;
                    case IMAGETYPE_JPEG:
                        $info['type'] = 'jpg';
                        break;
                    case IMAGETYPE_PNG:
                        $info['type'] = 'png';
                        break;
                    default:
                        $info['type'] = 'unknown';
                }
                $info['attrib'] = sprintf('width="%d" height="%d"', $info['width'], $info['height']);
                switch ($opt) {
                    case 'width':
                        return $info['width'];
                    case 'height':
                        return $info['height'];
                    case 'aspect':
                        return $info['aspect'];
                    case 'type':
                        return $info['type'];
                    case 'attrib':
                        return $info['attrib'];
                    default:
                        return print_r($info, true);
                }

            case 'file_get_contents':
            case 'readfile':
                $path = $this->resolveFilePath($value);
                if ($path === false) {
                    // ファイルでない値はそのまま返す。サイトの外・管理画面の下などのファイルは読まない
                    return is_file($value) ? '' : $value;
                }
                $value = $path;
                $ext = strtolower(substr($value, -4));
                if ($ext === '.php') {
                    exit('Can not read php file');
                }
                if ($ext === '.cgi') {
                    exit('Can not read cgi file');
                }
                return file_get_contents($value);
            case 'filesize':
                if ($value == '') {
                    return '';
                }
                $filename = $value;
                // フォルダーを指定したときは、値をそのフォルダーからの相対パスとみなす
                $opt = trim($opt, '/');
                if ($opt !== '') {
                    if (strpos($filename, MODX_SITE_URL) === 0) {
                        $filename = substr($filename, strlen(MODX_SITE_URL));
                    }
                    $filename = $opt . '/' . trim($filename, '/');
                }

                $filename = $this->resolveFilePath($filename);
                if ($filename !== false) {
                    clearstatcache();
                    return filesize($filename);
                }
                return '';
            // User info
            case 'username':
            case 'fullname':
            case 'role':
            case 'email':
            case 'phone':
            case 'mobilephone':
            case 'blocked':
            case 'blockeduntil':
            case 'blockedafter':
            case 'logincount':
            case 'lastlogin':
            case 'thislogin':
            case 'failedlogincount':
            case 'dob':
            case 'gender':
            case 'country':
            case 'street':
            case 'city':
            case 'state':
            case 'zip':
            case 'fax':
            case 'photo':
            case 'comment':
                $this->opt = $cmd;
                return $this->includeMdfFile('moduser');
            case 'userinfo':
                if (empty($opt)) {
                    $this->opt = 'username';
                }
                return $this->includeMdfFile('moduser');
            case 'webuserinfo':
                if (empty($opt)) {
                    $this->opt = 'username';
                }
                $this->value = -$value;
                return $this->includeMdfFile('moduser');
            // Special functions
            case 'ifempty':
            case '_default':
            case 'default':
                if (empty($value)) {
                    return $opt;
                }
                break;
            case 'ifnotempty':
                if (empty($value)) {
                    return null;
                }
                $opt = str_replace(['[+output+]', '{value}', '%s'], '[+value+]', $opt);
                $opt = evo()->parseText($opt, ['value' => $value]);
                return $opt;
            case 'datagrid':
                include_once(MODX_CORE_PATH . 'controls/data_table.class.php');
                // 見出し行なし・ページ送りなし（全件）。1 行目にタブがあればタブ区切り、無ければカンマ区切り
                $text = trim($value);
                $firstLine = strstr($text, "\n", true);
                if ($firstLine === false) {
                    $firstLine = $text;
                }
                return DataTableSettings::render($text, [
                    'delimiter' => strpos($firstLine, "\t") !== false ? "\t" : ',',
                    'pageSize' => 0,
                ], 'mdf');
            case 'rotate':
            case 'evenodd':
                if (strpos($opt, ',') === false) {
                    $opt = 'odd,even';
                }
                $_ = explode(',', $opt);
                $c = count($_);
                $i = $this->toNumber($value) + $c;
                $i = $i % $c;
                return $_[$i];
            case 'takeval':
                $arr = explode(",", $opt);
                $idx = $value;
                if (!is_numeric($idx)) {
                    return $value;
                }
                return $arr[$idx] ?? '';
            case 'getimage':
                return $this->includeMdfFile('getimage');
            case 'nicesize':
                return evo()->nicesize($value);
            case 'googlemap':
            case 'googlemaps':
                if (empty($opt)) {
                    $opt = 'border:none;width:500px;height:350px;';
                }
                return evo()->parseText(
                    '<iframe style="[+style+]" src="https://maps.google.com/maps?ll=[+value+]&output=embed&z=15"></iframe>',
                    [
                        'style' => $opt,
                        'value' => $value,
                    ]
                );
            case 'youtube':
            case 'youtube16x9':
                if (empty($opt)) {
                    $opt = 560;
                }
                return sprintf(
                    '<iframe width="%s" height="%s" src="https://www.youtube.com/embed/%s" frameborder="0" allowfullscreen></iframe>',
                    $opt,
                    round($opt * 0.5625),
                    $value
                );
            //case 'youtube4x3':%s*0.75＋25
            case 'setvar':
                $modx->placeholders[$opt] = $value;
                return '';
            case 'csstohead':
                evo()->regClientCSS($value);
                return '';
            case 'htmltohead':
                evo()->regClientStartupHTMLBlock($value);
                return '';
            case 'htmltobottom':
                evo()->regClientHTMLBlock($value);
                return '';
            case 'jstohead':
                evo()->regClientStartupScript($value);
                return '';
            case 'jstobottom':
                evo()->regClientScript($value);
                return '';
            case 'dummy':
                return $value;

            // If we haven't yet found the modifier, let's look elsewhere
            default:
                $_ = compact('key', 'value', 'cmd', 'opt');
                $_['url'] = serverv('REQUEST_URI');
                $_['ip'] = serverv('REMOTE_ADDR');
                $_['ua'] = user_agent();
                $_['docid'] = evo()->documentIdentifier;
                evo()->addLog('unparsed modifire', $_, 2);
        }
        return $value;
    }

    // 数でない値は、先頭の数として読める部分（無ければ 0）にする
    private function toNumber($value)
    {
        return is_numeric($value) ? $value : (float)$value;
    }

    // 計算式の結果。正しくない式と 0 での割り算は、ログに残して空にする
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

    public function includeMdfFile($cmd)
    {
        global $modx;
        $key = $this->key;
        $value = $this->value;
        $opt = $this->opt;
        return include(MODX_CORE_PATH . "extenders/modifiers/mdf_" . $cmd . ".inc.php");
    }

    public function parseDocumentSource($content = '')
    {
        if (strpos($content, '[') === false && strpos($content, '{') === false) {
            return $content;
        }

        // ここは値のタグを展開し切るので、展開の途中で同じ文字列に戻ると限りなく入れ子になる。戻ったら空を返す。
        // どのタグの値かはここでは分からないので、文字列そのもので見分ける
        return evo()->withExpansion(
            'text:' . md5($content),
            end($this->filterTrail) ?: '(modifier)',
            function () use ($content) {
                return $this->expandTags($content);
            }
        );
    }

    private function expandTags($content)
    {
        global $modx;

        if (!$modx->maxParserPasses) {
            $modx->maxParserPasses = 10;
        }
        $bt = '';
        $i = 0;
        while ($bt !== $content) {
            $bt = $content;
            if ($modx->documentIdentifier && strpos($content, '[*') !== false) {
                $content = $modx->mergeDocumentContent($content);
            }
            if (strpos($content, '[(') !== false) {
                $content = $modx->mergeSettingsContent($content);
            }
            if (strpos($content, '{{') !== false) {
                $content = $modx->mergeChunkContent($content);
            }
            if (strpos($content, '[!') !== false) {
                $content = str_replace(['[!', '!]'], ['[[', ']]'], $content);
            }
            if (strpos($content, '[[') !== false) {
                $content = $modx->evalSnippets($content);
            }

            if ($content === $bt) {
                break;
            }
            if ($modx->maxParserPasses < $i) {
                break;
            }
            $i++;
        }
        return $content;
    }

    public function getDocumentObject($target = '', $field = 'pagetitle')
    {
        $target = trim($target);
        if (!$target) {
            $target = evo()->config('site_start');
        }

        if (!isset($this->documentObject[$target])) {
            $this->documentObject[$target] = evo()->getDocumentObject(
                preg_match('@^[1-9][0-9]*$@', $target) ? 'id' : 'alias',
                $target,
                'direct'
            );
        }

        // 文書が見つからない（false・空）ときは配列として読まず空を返す
        if (!is_array($this->documentObject[$target])) {
            return '';
        }

        if ($this->documentObject[$target]['publishedon'] == 0) {
            return '';
        }

        if (isset($this->documentObject[$target][$field])) {
            if (is_array($this->documentObject[$target][$field])) {
                $a = evo()->getTemplateVarOutput($field, $target);
                // TV を引けない（テンプレートに付いていない など）ときは空にする
                $this->documentObject[$target][$field] = is_array($a) ? ($a[$field] ?? '') : '';
            }
        } else {
            $this->documentObject[$target][$field] = false;
        }

        return $this->documentObject[$target][$field];
    }

    public function setPlaceholders($value = '', $key = '', $path = '')
    {
        if ($path !== '') {
            $key = $path . "." . $key;
        }
        if (is_array($value)) {
            foreach ($value as $subkey => $subval) {
                $this->setPlaceholders($subval, $subkey, $key);
            }
        } else {
            $this->setModifiersVariable($key, $value);
        }
    }

    // Sets a placeholder variable which can only be access by Modifiers
    public function setModifiersVariable($key, $value)
    {
        if ($key !== 'phx' && $key !== 'dummy') {
            $this->placeholders[$key] = $value;
        }
    }

    //mbstring
    private function substr($str, $s, $l = null)
    {
        if ($l === null) {
            $l = $this->strlen($str);
        }
        if (strpos($str, "\r") !== false) {
            $str = str_replace(["\r\n", "\r"], "\n", $str);
        }
        return mb_substr($str, $s, $l, evo()->config('modx_charset', 'utf-8'));
    }

    private function strpos($haystack, $needle, $offset = 0)
    {
        return mb_strpos(
            $haystack,
            $needle,
            $offset,
            evo()->config('modx_charset', 'utf-8')
        );
    }

    private function strlen($str)
    {
        return mb_strlen(
            str_replace("\r\n", "\n", $str),
            evo()->config('modx_charset', 'utf-8')
        );
    }

    private function strtolower($str)
    {
        return mb_strtolower($str);
    }

    private function strtoupper($str)
    {
        return mb_strtoupper($str);
    }

    private function ucfirst($str)
    {
        return mb_strtoupper(
                $this->substr(
                    $str,
                    0,
                    1
                )
            ) . $this->substr(
                $str,
                1,
                $this->strlen($str)
            );
    }

    private function lcfirst($str)
    {
        return mb_strtolower(
                $this->substr(
                    $str,
                    0,
                    1
                )
            ) . $this->substr(
                $str,
                1,
                $this->strlen($str)
            );
    }

    private function ucwords($str)
    {
        return mb_convert_case($str, MB_CASE_TITLE);
    }

    private function strrev($str)
    {
        preg_match_all('/./us', $str, $ar);
        return implode(array_reverse($ar[0]));
    }

    private function str_shuffle($str)
    {
        preg_match_all('/./us', $str, $ar);
        shuffle($ar[0]);
        return implode($ar[0]);
    }

    private function str_word_count($str)
    {
        return count(preg_split('~[^\p{L}\p{N}\']+~u', $str));
    }
}
