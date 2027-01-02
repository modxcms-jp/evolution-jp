<?php

trait DocumentParserTagParseTrait
{
    // MODX のタグの記号（[[ ]]・{{ }}・[* *] など）の間に空白を入れ、タグとして解析されないようにする。
    // 何度かけても結果は変わらない
    private static function breakTagDelimiters($value)
    {
        static $search = ['[[', ']]', '[!', '!]', '[*', '*]', '[(', ')]', '{{', '}}', '[+', '+]', '[~', '~]', '[^', '^]'];
        static $replace = null;
        if ($replace === null) {
            $replace = [];
            foreach ($search as $delimiter) {
                [$open, $close] = str_split($delimiter, 1);
                $replace[] = " {$open} {$close} ";
            }
        }

        return str_replace($search, $replace, $value);
    }

    public function getTagsFromContent($content, $left = '[+', $right = '+]')
    {
        static $cached = [];

        $key = hash('crc32b', $content . '|' . $left . '|' . $right);
        if (isset($cached[$key])) {
            return $cached[$key];
        }
        $_ = $this->_getTagsFromContent($content, $left, $right);
        if (!$_) {
            return [];
        }
        $tags = [[], []];
        foreach ($_ as $v) {
            $tags[0][] = $left . $v . $right;
            $tags[1][] = $v;
        }
        $cached[$key] = $tags;
        return $tags;
    }

    private function _getTagsFromContent($content, $left = '[+', $right = '+]')
    {
        if (strpos($content, $left) === false) {
            return [];
        }

        $spacer = hash('crc32b', '<<<MODX>>>');
        $content = $this->escaped_content($content, $left, $spacer);

        $lp = explode($left, $content);
        $piece = [];
        foreach ($lp as $lc => $lv) {
            if ($lc !== 0) {
                $piece[] = $left;
            }
            if (strpos($lv, $right) === false) {
                $piece[] = $lv;
                continue;
            }
            $rp = explode($right, $lv);
            foreach ($rp as $rc => $rv) {
                if ($rc !== 0) {
                    $piece[] = $right;
                }
                $piece[] = $rv;
            }
        }
        // 閉じ記号ごとに直前の未対の開きと組にし、ほかの組に含まれない組だけをタグにする。
        // 組にならなかった開きは文字として残る。
        $open = [];
        $pairs = [];
        foreach ($piece as $i => $v) {
            if ($v === $left) {
                $open[] = $i;
                continue;
            }
            if ($v !== $right || !$open) {
                continue;
            }
            $start = array_pop($open);
            while ($pairs && end($pairs)[0] > $start) {
                array_pop($pairs); // 今の組に含まれる
            }
            $pairs[] = [$start, $i];
        }

        $tags = [];
        foreach ($pairs as $pair) {
            $tag = '';
            for ($i = $pair[0] + 1; $i < $pair[1]; $i++) {
                $tag .= $piece[$i];
            }
            $tags[] = $tag;
        }

        if (!$tags) {
            return [];
        }

        foreach ($tags as $i => $tag) {
            if (strpos($tag, $spacer) === false) {
                continue;
            }
            $tags[$i] = str_replace($spacer, '', $tag);
        }
        return $tags;
    }

    // タグの記号と紛らわしい並びに $spacer を挟む。見つけたタグが元の文字列と合うよう、文字は消さない（$spacer は呼び出し側が取り除く）
    private function escaped_content($content, $left, $spacer)
    {
        // CDATA の記号の [ と ] を、タグの記号の一部として読まないようにする
        $offset = 0;
        while (($start = strpos($content, '<![CDATA[', $offset)) !== false) {
            $end = $this->cdataEnd($content, $start + 9);
            if ($end === false) {
                break;
            }
            $section = '<![CDATA[' . $spacer
                . substr($content, $start + 9, $end - $start - 9)
                . $spacer . ']' . $spacer . ']' . $spacer . '>';
            $content = substr_replace($content, $section, $start, $end + 3 - $start);
            $offset = $start + strlen($section);
        }

        if ($left === '{{') {
            if (strpos($content, ';}}') !== false) {
                $content = str_replace(';}}', sprintf(';}%s}', $spacer), $content);
            }
            if (strpos($content, '{{}}') !== false) {
                $content = str_replace('{{}}', sprintf('{%s{}%s}', $spacer, $spacer), $content);
            }
        }
        if ($left === '[[') {
            if (strpos($content, ']]]]') !== false) {
                $content = str_replace(']]]]', sprintf(']]%s]]', $spacer), $content);
            }
            if (strpos($content, ']]]') !== false) {
                $content = str_replace(']]]', sprintf(']%s]]', $spacer), $content);
            }
        }

        return $content;
    }

    // CDATA の終わりの「]]>」の位置。[[name]]> の「]]>」は、スニペットの閉じと文字の「>」なので飛ばす。
    // [[ が閉じないまま CDATA が終わるときは、最初の「]]>」にする
    private function cdataEnd(string $content, int $start)
    {
        $first = strpos($content, ']]>', $start);
        $next = strpos($content, '<![CDATA[', $start);
        for ($end = $first; $end !== false && ($next === false || $end < $next); $end = strpos($content, ']]>', $end + 1)) {
            $inner = substr($content, $start, $end - $start);
            if (substr_count($inner, '[[') <= substr_count($inner, ']]')) {
                return $end;
            }
        }
        return $first;
    }

    // mod by Raymond
    public function mergeDocumentContent($content, $ph = false, $convertValue = true)
    {

        if (strpos($content, '<@LITERAL>') !== false) {
            $content = $this->escapeLiteralTagsContent($content);
        }

        if (strpos($content, '[*') === false) {
            return $content;
        }

        if (!isset($this->documentIdentifier)) {
            return $content;
        }

        if (!isset($this->documentObject) || empty($this->documentObject)) {
            return $content;
        }

        $fstart = $this->getMicroTime();

        $ownValues = !$ph;
        if (!$ph) {
            $ph = $this->documentObject;
            // dummy phx
            $ph['phx'] = '';
            $ph['dummy'] = '';
        }

        $matches = $this->getTagsFromContent($content, '[*', '*]');
        if (!$matches) {
            return $content;
        }

        foreach ($matches[1] as $i => $key) {
            if (strpos($key, '#') === 0) {
                $key = substr($key, 1);
            }

            [$key, $modifiers] = $this->splitKeyAndFilter($key);

            if (strpos($key, '|') !== false) {
                $keys = explode('|', $key);
                foreach ($keys as $k) {
                    if (!empty($ph[$k])) {
                        $key = $k;
                        break;
                    }
                }
            }

            if (strpos($key, '@') !== false) {
                [$key, $context] = explode('@', $key, 2);
            } else {
                $context = false;
            }

            if (!isset($ph[$key]) && $modifiers) {
                $ph[$key] = '';
            }
            if (!isset($ph[$key]) && !$context) {
                continue;
            }

            if ($context) {
                $value = $this->_contextValue(
                    sprintf('%s@%s', $key, $context),
                    $this->doc('parent')
                );
            } else {
                $value = $ph[$key];
            }

            if (is_array($value)) {
                if ($modifiers === 'raw') {
                    $value = $value['value'];
                } else {
                    $value = $this->tvProcessor($value);
                }
            }

            if (strpos($value, '@') === 0 && $this->config('enable_bindings') == 1) {
                $value = $this->atBind($value);
            }

            if ($modifiers !== false) {
                $value = $this->applyFilter($value, $modifiers, $key);
            } elseif ($convertValue) {
                $value = $this->getReadableValue($key, $value);
            }

            // 配列は str_replace の置換値に使用不可（PHP 8.1+ TypeError）。整数・ブール等のスカラーは文字列化して通す
            if (is_array($value)) {
                continue;
            }
            if ($ownValues) {
                $value = $this->insertedValue($matches[0][$i], $value);
            }
            $content = str_replace($matches[0][$i], (string) $value, $content);
        }

        if ($this->debug) {
            $_ = implode(', ', $matches[0]);
            $this->addLogEntry('$modx->' . __FUNCTION__ . "[{$_}]", $fstart);
        }
        return $content;
    }

    private function splitKeyAndFilter($key)
    {
        $key = ltrim($key);
        // @FILE:パス の : はバインディングの区切りなので、修飾子はパスより後ろの : から取る
        $offset = strpos($key, '@FILE:') === 0 ? strlen('@FILE:') : 0;
        $pos = strpos($key, ':', $offset);
        if ($pos === false) {
            return [trim($key), false];
        }

        return [trim(substr($key, 0, $pos)), trim(substr($key, $pos + 1))];
    }

    private function getReadableValue($key, $value)
    {
        if ($this->get_docfield_type($key) === 'datetime') {
            return $this->toDateFormat($value);
        }
        if ($this->get_docfield_type($key) === 'user') {
            $user = $this->getUserInfo($value);
            return is_array($user) ? $user['username'] : '';
        }
        return $value;
    }

    private function _contextValue($key, $parent = false)
    {
        if (preg_match('/@\d+\/u/', $key)) {
            $key = str_replace(['@', '/u'], ['@u(', ')'], $key);
        }
        [$key, $str] = explode('@', $key, 2);

        [$context, $option] = array_pad(explode('(', $str, 2), 2, '');
        if ($option !== '') {
            $option = trim($option, ')(\'"`');
        }

        switch (strtolower($context)) {
            case 'site_start':
                $docid = $this->config('site_start');
                break;
            case 'parent':
            case 'p':
                $docid = $parent;
                if ($docid == 0) {
                    $docid = $this->config('site_start');
                }
                break;
            case 'ultimateparent':
            case 'uparent':
            case 'up':
            case 'u':
                if (strpos($str, '(') !== false) {
                    $top = trim(
                        substr(
                            $str,
                            strpos($str, '(')
                        ),
                        '()"\''
                    );
                } else {
                    $top = 0;
                }
                $docid = $this->getUltimateParentId($this->documentIdentifier, $top);
                break;
            case 'alias':
                $str = substr($str, strpos($str, '('));
                $str = trim($str, '()"\'');
                $docid = $this->getIdFromAlias($str);
                break;
            case 'inherit':
                $docid = $this->inheritDocId($key, $this->documentIdentifier);
                break;
            case 'prev':
                if (!$option) {
                    $option = 'menuindex,ASC';
                } elseif (strpos($option, ',') === false) {
                    $option .= ',ASC';
                }
                [$by, $dir] = explode(',', $option, 2);
                $children = $this->getActiveChildren($parent, $by, $dir);
                $find = false;
                $prev = false;
                foreach ($children as $row) {
                    if ($row['id'] == $this->documentIdentifier) {
                        $find = true;
                        break;
                    }
                    $prev = $row;
                }
                if ($find) {
                    if (isset($prev[$key])) {
                        return $prev[$key];
                    }
                    // 先頭の文書には前が無い
                    $docid = $prev ? $prev['id'] : '';
                } else {
                    $docid = '';
                }
                break;
            case 'next':
                if (!$option) {
                    $option = 'menuindex,ASC';
                } elseif (strpos($option, ',') === false) {
                    $option .= ',ASC';
                }
                [$by, $dir] = explode(',', $option, 2);
                $children = $this->getActiveChildren($parent, $by, $dir);
                $find = false;
                $next = false;
                foreach ($children as $row) {
                    if ($find) {
                        $next = $row;
                        break;
                    }
                    if ($row['id'] == $this->documentIdentifier) {
                        $find = true;
                    }
                }
                if ($find) {
                    if (isset($next[$key])) {
                        return $next[$key];
                    }
                    // 末尾の文書には次が無い
                    $docid = $next ? $next['id'] : '';
                } else {
                    $docid = '';
                }
                break;
            default:
                $docid = $str;
        }

        if (preg_match('@^[1-9][0-9]*$@', $docid)) {
            // 文書に無いフィールドは、文書が見つからないときと同じく空にする
            return $this->getField($key, $docid) ?? '';
        }
        return '';
    }

    public function inheritDocId($key, $docId)
    {
        $currentId = $docId;
        while ($currentId != 0) {
            $doc = $this->getDocumentObject('id', $currentId);
            if (!is_array($doc)) {
                break;
            }
            if (isset($doc[$key])) {
                $value = is_array($doc[$key]) ? $doc[$key]['value'] : $doc[$key];
                if ($value !== '' && strpos($value, '@INHERIT') !== 0) {
                    return $currentId;
                }
            }
            $currentId = $this->getParentID($currentId);
        }
        return $docId;
    }

    public function mergeSettingsContent($content, $ph = false)
    {
        if (strpos($content, '<@LITERAL>') !== false) {
            $content = $this->escapeLiteralTagsContent($content);
        }
        if (strpos($content, '[(') === false) {
            return $content;
        }

        $fstart = $this->getMicroTime();

        $ownValues = !$ph;
        if (!$ph) {
            $ph = $this->config;
        }

        $matches = $this->getTagsFromContent($content, '[(', ')]');
        if (!$matches) {
            return $content;
        }

        foreach ($matches[1] as $i => $key) {
            [$key, $modifiers] = $this->splitKeyAndFilter($key);

            if (isset($ph[$key])) {
                $value = $ph[$key];
            } else {
                continue;
            }

            if ($modifiers !== false) {
                $value = $this->applyFilter($value, $modifiers, $key);
            }
            // 配列は str_replace の置換値に使用不可（PHP 8.1+ TypeError）。整数・ブール等のスカラーは文字列化して通す
            if (is_array($value)) {
                continue;
            }
            if ($ownValues) {
                $value = $this->insertedValue($matches[0][$i], $value);
            }
            $content = str_replace($matches[0][$i], (string) $value, $content);
        }

        if ($this->debug) {
            $_ = implode(', ', $matches[0]);
            $this->addLogEntry('$modx->' . __FUNCTION__ . "[{$_}]", $fstart);
        }
        return $content;
    }

    /**
     * 値の展開（チャンクの中身・修飾子の前の解析）を $expand で行い、その結果を返す。$key は値を表す名前。
     * 同じ値を展開している途中なら循環なので、$expand を呼ばずに警告を残して空を返す（その箇所は空になる）。
     * $label は警告の「展開の順」に出す名前
     */
    public function withExpansion($key, $label, callable $expand)
    {
        if (isset($this->expanding[$key])) {
            $this->reportExpansionCycle($key, $label, $this->expanding);
            return '';
        }
        $this->expanding[$key] = $label;
        try {
            return $expand();
        } finally {
            unset($this->expanding[$key]);
        }
    }

    /**
     * 中のタグを解析せずに差し込む値 $value を、タグ $tag（`[*content*]` などタグの全体）の値として控えて返す。
     * 差し込んだ値の中のタグは、あとの周回（parseDocumentSource() などの繰り返し）で読まれるので、展開の途中かどうかを
     * 呼び出しの入れ子（withExpansion()）では見られない。代わりに、控えた値に書かれているタグを、その値の展開の続きとして扱う。
     * 最後に差し込んだのと同じ値で、その値の続きをたどると同じタグに戻るなら循環なので、警告を残して空を返す（その箇所は空になる）。
     * 同じタグに前と違う値を差し込んだら、前の値の控えは外す（今の値の続きだけをたどる）
     */
    private function insertedValue($tag, $value)
    {
        $value = (string) $value;
        if (!preg_match('/\[[*(\[!+]|\{\{/', $value)) {
            $this->forgetInsertedValues($tag);
            return $value;
        }
        // 値がタグそのもの（あとの周回で読み直すように、自分の呼び出しだけを返すスニペットなど）なら、何も差し込まれないので数えない
        if ($this->withCachedSnippetTags($value) === $tag) {
            return $value;
        }

        $key = "{$tag}|" . md5($value);
        $this->forgetInsertedValues($tag, $key);
        if (!isset($this->insertedValues[$key])) {
            $this->insertedValues[$key] = [
                'label' => mb_strimwidth($tag, 0, 80, '…', 'UTF-8'),
                'tags' => $this->parsableTags($value),
            ];
            $this->insertedKeys[$tag] = $key;
            return $value;
        }

        $visited = [];
        $trail = $this->insertedTrailTo($tag, $key, $visited);
        if ($trail === null) {
            return $value;
        }
        $this->reportExpansionCycle($key, $this->insertedValues[$key]['label'], $trail);
        return '';
    }

    // タグ $tag の控えのうち、$keepKey 以外を外す
    private function forgetInsertedValues($tag, $keepKey = null)
    {
        $oldKey = $this->insertedKeys[$tag] ?? null;
        if ($oldKey === null || $oldKey === $keepKey) {
            return;
        }
        unset($this->insertedValues[$oldKey], $this->insertedKeys[$tag]);
    }

    // 控えた値 $key から、書かれているタグの値をたどって、タグ $tag に戻るまでの道（キー => 警告に出す名前）。戻らなければ null
    private function insertedTrailTo($tag, $key, array &$visited)
    {
        $visited[$key] = true;
        $trail = [$key => $this->insertedValues[$key]['label']];
        foreach ($this->insertedValues[$key]['tags'] as $child) {
            if ($child === $tag) {
                return $trail;
            }
            $childKey = $this->insertedKeys[$child] ?? null;
            if ($childKey === null || isset($visited[$childKey])) {
                continue;
            }
            $rest = $this->insertedTrailTo($tag, $childKey, $visited);
            if ($rest !== null) {
                return $trail + $rest;
            }
        }
        return null;
    }

    // [!snippet!] は、解析の前に [[snippet]] に書き換えられる。タグを見比べるときは、書き換えたあとの形にそろえる
    private function withCachedSnippetTags($content)
    {
        return str_replace(['[!', '!]'], ['[[', ']]'], $content);
    }

    /**
     * 周回の前処理を、PASS_PREPROCESSES の上から順に $content にかける。
     * $use は 'apply'（parseDocumentSource() の周回）か 'forecast'（parsableTags() の予想）
     */
    private function preprocessPass($content, $use)
    {
        foreach (self::PASS_PREPROCESSES as $step) {
            if (strpos($content, $step['marker']) !== false) {
                $content = $this->{$step[$use]}($content, ...$step['args']);
            }
        }
        return $content;
    }

    // 条件分岐（<@IF:…> から <@ENDIF> まで。<!--@IF の書き方を含む）を、条件を評価せずに、中身ごと除く
    private function withoutConditionalTagsContent($content)
    {
        $content = $this->_prepareCTag($content);
        $matches = $this->getTagsFromContent($content, '<@IF:', '<@ENDIF>');
        return $matches ? str_replace($matches[0], '', $content) : $content;
    }

    // $content に書かれている、解析されるタグ（引数の中に書かれたものを含む。タグの全体の並び）
    private function parsableTags($content)
    {
        // <@LITERAL> の中は解析されない。ほかは、次の周回の前処理で起きることを予想する
        $content = $this->escapeLiteralTagsContent($content);
        $content = $this->preprocessPass($content, 'forecast');
        $content = $this->withCachedSnippetTags($content);
        $tags = [];
        foreach ([['[*', '*]'], ['[(', ')]'], ['{{', '}}'], ['[[', ']]'], ['[+', '+]']] as [$left, $right]) {
            $matches = $this->getTagsFromContent($content, $left, $right);
            foreach ($matches[0] ?? [] as $i => $tag) {
                $tags[] = $tag;
                // 違う種類のタグは、入れ子の中でも上の切り出しで見つかる。同じ種類の入れ子だけ、中をもう一度見る
                if (strpos($matches[1][$i], $left) !== false) {
                    $tags = array_merge($tags, $this->parsableTags($matches[1][$i]));
                }
            }
        }
        return array_values(array_unique($tags));
    }

    // $expanding は、展開している途中の値（キー => 警告に出す名前）を、たどった順に並べたもの
    private function reportExpansionCycle($key, $label, array $expanding)
    {
        // 循環は、戻ってきた値から今の位置まで。同じ値の組を巡る循環と、同じ名前の組を巡る循環は 1 件にまとめる
        // （入り口が違うだけの a → b → a と b → a → b、同じ値を別の修飾子で読むもの、修飾子の引数の切り出し方が違うだけのもの）
        $cycle = array_slice($expanding, array_search($key, array_keys($expanding), true));
        $chain = array_values($cycle);
        $chain[] = $label;
        $reported = false;
        foreach ([array_keys($cycle), $chain] as $members) {
            $members = array_unique($members);
            sort($members);
            $cycleKey = "{$this->documentIdentifier}|" . implode("\n", $members);
            $reported = $reported || isset($this->reportedExpansionCycles[$cycleKey]);
            $this->reportedExpansionCycles[$cycleKey] = true;
        }
        if ($reported) {
            return;
        }

        $this->logEvent(
            0,
            2,
            sprintf(
                'タグの展開が循環しているため、その箇所を空にしました。文書ID: %s / 展開の順: %s',
                $this->documentIdentifier,
                implode(' → ', $chain)
            ),
            'Parser',
            ['document_identifier' => $this->documentIdentifier, 'chain' => $chain]
        );
    }

    // sendForward() は展開の途中で別の解析を始めて戻らないので、その前に展開の控えを空にする
    private function resetExpansions()
    {
        $this->expanding = [];
        $this->chunkExpansionStarts = [];
        $this->insertedValues = [];
        $this->insertedKeys = [];
    }

    // 解析の途中で外から値を持ち込んだもの（スニペットの呼び出し、チャンクのタグを含むプレースホルダーの値）を控える。
    // $label は警告に出す名前、$identity は同じ持ち込みかを見分ける中身
    private function noteExpansionCrossing($label, $identity)
    {
        $this->expansionCrossings[] = "{$label}?" . md5($identity);
    }

    /**
     * チャンクの中身を $expand で展開する。展開している途中の同じチャンクに戻ったら循環（空を返す）。
     * ただし、外側の同じチャンクのタグを解析し始めてから外の値を持ち込んでいれば（noteExpansionCrossing()）、
     * そこから来た呼び出しとして別に数える（引数に書いたスニペットの出力やプレースホルダーの値に、外側と同じチャンクが
     * ある書き方）。同じものを挟んで戻るのを繰り返したら循環。
     * $crossingsAtStart は、このタグの引数を解析する前の $expansionCrossings の数
     */
    private function withChunkExpansion($name, $crossingsAtStart, callable $expand)
    {
        $outerStarts = $this->chunkExpansionStarts[$name] ?? [];
        $crossed = $outerStarts ? array_slice($this->expansionCrossings, end($outerStarts)) : [];
        $key = "chunk:{$name}";
        $label = "{{{$name}}}";
        if ($crossed) {
            $key .= '|' . md5(implode("\n", $crossed));
            foreach ($crossed as $i => $crossing) {
                $crossed[$i] = substr($crossing, 0, strrpos($crossing, '?'));
            }
            $label = implode(' → ', $crossed) . " → {$label}";
        }
        $this->chunkExpansionStarts[$name][] = $crossingsAtStart;
        try {
            return $this->withExpansion($key, $label, $expand);
        } finally {
            array_pop($this->chunkExpansionStarts[$name]);
        }
    }

    public function mergeChunkContent($content, $ph = false)
    {
        if (strpos($content, '{{ ') !== false) {
            $content = str_replace(['{{ ', ' }}'], ['\{\{ ', ' \}\}'], $content);
        }
        if (strpos($content, '<@LITERAL>') !== false) {
            $content = $this->escapeLiteralTagsContent($content);
        }
        if (strpos($content, '{{') === false) {
            return $content;
        }

        $fstart = $this->getMicroTime();

        $ownValues = !$ph;
        if (!$ph) {
            $ph = $this->chunkCache;
        }

        $matches = $this->getTagsFromContent($content, '{{', '}}');
        if (!$matches) {
            return $content;
        }

        foreach ($matches[1] as $i => $key) {
            $snip_call = $this->_split_snip_call($key);
            $key = $snip_call['name'];
            $crossingsAtStart = count($this->expansionCrossings);
            $params = $this->getParamsFromString($snip_call['params']);

            [$key, $modifiers] = $this->splitKeyAndFilter($key);

            if (!isset($ph[$key])) {
                $ph[$key] = $this->getChunk($key);
            }
            $value = $ph[$key];
            if ($value === null) {
                continue;
            }

            // チャンクの中身は、ここで自分を呼んで展開し切る。展開の途中で同じチャンクに戻ったら空にする
            $value = $this->withChunkExpansion($key, $crossingsAtStart, function () use ($value, $params) {
                $value = $this->mergePlaceholderContent($value, $params);
                $value = $this->mergeConditionalTagsContent($value);
                $value = $this->mergeDocumentContent($value);
                $value = $this->mergeSettingsContent($value);
                return $this->mergeChunkContent($value);
            });

            if ($modifiers !== false) {
                $value = $this->applyFilter($value, $modifiers, $key);
            }

            // 配列は str_replace の置換値に使用不可（PHP 8.1+ TypeError）。整数・ブール等のスカラーは文字列化して通す
            if (is_array($value)) {
                continue;
            }
            if ($ownValues) {
                $value = $this->insertedValue($matches[0][$i], $value);
            }
            $content = str_replace($matches[0][$i], (string) $value, $content);
        }

        if ($this->debug) {
            $_ = implode(', ', $matches[0]);
            $this->addLogEntry('$modx->' . __FUNCTION__ . "[{$_}]", $fstart);
        }
        return $content;
    }

    // Added by Raymond
    public function mergePlaceholderContent($content, $ph = false)
    {

        if (strpos($content, '<@LITERAL>') !== false) {
            $content = $this->escapeLiteralTagsContent($content);
        }

        if (strpos($content, '[+') === false) {
            return $content;
        }

        $fstart = $this->getMicroTime();

        $ownValues = !$ph;
        if (!$ph) {
            $ph = $this->placeholders;
        }

        $content = $this->mergeConditionalTagsContent($content);
        $content = $this->mergeDocumentContent($content);
        $content = $this->mergeSettingsContent($content);
        $matches = $this->getTagsFromContent($content, '[+', '+]');
        if (!$matches) {
            return $content;
        }
        foreach ($matches[1] as $i => $key) {

            [$key, $modifiers] = $this->splitKeyAndFilter($key);

            if (isset($ph[$key])) {
                $value = $ph[$key];
            } elseif ($key === 'phx') {
                $value = '';
            } else {
                continue;
            }

            if ($modifiers !== false) {
                $modifiers = $this->mergePlaceholderContent($modifiers);
                $value = $this->applyFilter($value, $modifiers, $key);
            }
            // 配列は str_replace の置換値に使用不可（PHP 8.1+ TypeError）。整数・ブール等のスカラーは文字列化して通す
            if (is_array($value)) {
                continue;
            }
            if (is_string($value) && strpos($value, '{{') !== false) {
                $this->noteExpansionCrossing("[+{$key}+]", $value);
            }
            if ($ownValues) {
                $value = $this->insertedValue($matches[0][$i], $value);
            }
            $content = str_replace($matches[0][$i], (string) $value, $content);
        }
        if ($this->debug) {
            $_ = implode(', ', $matches[0]);
            $this->addLogEntry('$modx->' . __FUNCTION__ . "[{$_}]", $fstart);
        }
        return $content;
    }

    public function mergeCommentedTagsContent($content, $left = '<!--@MODX:', $right = '-->')
    {
        if (strpos($content, $left) === false) {
            return $content;
        }

        $fstart = $this->getMicroTime();

        $matches = $this->getTagsFromContent($content, $left, $right);
        if (empty($matches)) {
            return $content;
        }

        foreach ($matches[1] as $i => $v) {
            $matches[1][$i] = trim($v);
        }
        $content = str_replace($matches[0], $matches[1], $content);

        if ($this->debug) {
            $this->addLogEntry('$modx->' . __FUNCTION__, $fstart);
        }
        return $content;
    }

    public function ignoreCommentedTagsContent($content, $left = '<!--@IGNORE:BEGIN-->', $right = '<!--@IGNORE:END-->')
    {
        if (strpos($content, $left) === false) {
            return $content;
        }

        $matches = $this->getTagsFromContent($content, $left, $right);
        if ($matches) {
            foreach ($matches[0] as $i => $v) {
                $addBreakMatches[$i] = $v . "\n";
            }
            $content = str_replace($addBreakMatches, '', $content);
            if (strpos($content, $left) !== false) {
                $content = str_replace($matches[0], '', $content);
            }
        }
        return $content;
    }

    public function escapeLiteralTagsContent($content, $left = '<@LITERAL>', $right = '<@ENDLITERAL>')
    {
        if (strpos($content, $left) === false) {
            return $content;
        }

        $matches = $this->getTagsFromContent($content, $left, $right);
        $tags = explode(',', '{{,}},[[,]],[!,!],[*,*],[(,)],[+,+],[~,~],[^,^]');
        $rTags = $this->_getEscapedTags($tags);
        if (!empty($matches)) {
            foreach ($matches[1] as $i => $v) {
                $v = str_replace($tags, $rTags, $v);
                $content = str_replace($matches[0][$i], $v, $content);
            }
        }
        return $content;
    }

    public function mergeConditionalTagsContent(
        $content,
        $iftag = '<@IF:',
        $elseiftag = '<@ELSEIF:',
        $elsetag = '<@ELSE>',
        $endiftag = '<@ENDIF>'
    ) {
        $fstart = $this->getMicroTime();

        $content = $this->_prepareCTag($content, $iftag, $elseiftag, $elsetag, $endiftag);
        if (strpos($content, $iftag) === false) {
            return $content;
        }

        $sp = '#' . hash('crc32b', 'ConditionalTags' . request_time()) . '#';
        $content = $this->markUnpairedCTags($content, $sp);
        // 本文の <? はすべて（<?XML・<?PHP・<?=・<? など、short_open_tag で開始タグになり得るもの）eval の前に目印へ逃がす
        $content = str_replace(['<?', '?>'], ["{$sp}b", "{$sp}e"], $content);

        // 条件は文字列リテラルとして埋め込まず、配列の添字で参照する（エスケープ漏れで PHP として読まれないように）
        $ctagCmds = [];
        foreach (['<@IF:' => 'if', '<@ELSEIF:' => 'elseif'] as $tag => $keyword) {
            $pieces = explode($tag, $content);
            $content = array_shift($pieces);
            foreach ($pieces as $split) {
                [$cmd, $text] = array_pad(explode('>', $split, 2), 2, '');
                $ctagCmds[] = $cmd;
                $index = count($ctagCmds) - 1;
                $content .= "<?php {$keyword}(\$this->_parseCTagCMD(\$ctagCmds[{$index}])): ?>{$text}";
            }
        }

        $content = str_replace(['<@ELSE>', '<@ENDIF>'], ['<?php else:?>', '<?php endif;?>'], $content);
        ob_start();
        eval('?>' . $content);
        $content = ob_get_clean();
        $content = str_replace(["{$sp}b", "{$sp}e", "{$sp}t"], ['<?', '?>', '<@'], $content);
        if ($this->debug) {
            $this->addLogEntry('$modx->' . __FUNCTION__, $fstart);
        }
        return $content;
    }

    /**
     * 組にならない条件分岐のタグの「<@」を目印（{$sp}t）に替え、PHP の if に置き換える対象から外す（呼び出し側が文字に戻す）。
     * <@ENDIF> は、直前の組になっていない <@IF:…> と組にする。<@ELSE> の後ろの <@ELSE>・<@ELSEIF:…> も外す
     */
    private function markUnpairedCTags(string $content, string $sp): string
    {
        // 奇数番めがタグ。条件は、置き換える側と同じく最初の「>」まで。次の <@IF: までに「>」が無ければ、閉じの無いタグになる
        $pieces = preg_split(
            '/(<@(?:IF|ELSEIF):(?:(?!<@IF:)[^>])*+>?|<@ELSE>|<@ENDIF>)/',
            $content,
            -1,
            PREG_SPLIT_DELIM_CAPTURE
        );
        $open = [];
        $unpaired = [];
        for ($i = 1, $count = count($pieces); $i < $count; $i += 2) {
            $tag = $pieces[$i];
            if (substr($tag, -1) !== '>') {
                $unpaired[] = $i;
                continue;
            }
            if (strpos($tag, '<@IF:') === 0) {
                $open[] = ['tags' => [$i], 'else' => false];
                continue;
            }
            $last = count($open) - 1;
            if ($last < 0 || ($tag !== '<@ENDIF>' && $open[$last]['else'])) {
                $unpaired[] = $i;
                continue;
            }
            if ($tag === '<@ENDIF>') {
                array_pop($open);
                continue;
            }
            $open[$last]['tags'][] = $i;
            $open[$last]['else'] = $tag === '<@ELSE>';
        }
        foreach ($open as $block) {
            $unpaired = array_merge($unpaired, $block['tags']);
        }
        if (!$unpaired) {
            return $content;
        }

        sort($unpaired);
        $labels = [];
        foreach ($unpaired as $i) {
            $labels[] = $pieces[$i];
            $pieces[$i] = str_replace('<@', "{$sp}t", $pieces[$i]); // 条件が飲み込んだ <@ENDIF> なども、一緒に文字にする
        }
        $this->reportUnpairedCTags(implode(' ', $labels));
        return implode('', $pieces);
    }

    // 文字のまま残ったタグは次の周回でも見つかるので、同じ内容の警告は 1 回のリクエストで 1 回だけ残す
    private function reportUnpairedCTags(string $tags): void
    {
        if (isset($this->reportedUnpairedCTags[$tags])) {
            return;
        }
        $this->reportedUnpairedCTags[$tags] = true;
        $this->logEvent(
            0,
            2,
            sprintf('条件分岐タグの組が合わないため、次のタグを文字のまま出しました。文書ID: %s / タグ: %s', $this->documentIdentifier, hsc($tags)),
            'Parser',
            ['document_identifier' => $this->documentIdentifier, 'tags' => $tags]
        );
    }

    private function _prepareCTag(
        $content,
        $iftag = '<@IF:',
        $elseiftag = '<@ELSEIF:',
        $elsetag = '<@ELSE>',
        $endiftag = '<@ENDIF>'
    ) {
        if (strpos($content, '<!--@IF ') !== false) {
            $content = str_replace('<!--@IF ', $iftag, $content);
        } // for jp
        if (strpos($content, '<!--@IF:') !== false) {
            $content = str_replace('<!--@IF:', $iftag, $content);
        }
        if (strpos($content, $iftag) === false) {
            return $content;
        }
        if (strpos($content, '<!--@ELSEIF:') !== false) {
            $content = str_replace('<!--@ELSEIF:', $elseiftag, $content);
        } // for jp
        if (strpos($content, '<!--@ELSE-->') !== false) {
            $content = str_replace('<!--@ELSE-->', $elsetag, $content);
        }  // for jp
        if (strpos($content, '<!--@ENDIF-->') !== false) {
            $content = str_replace('<!--@ENDIF-->', $endiftag, $content);
        }    // for jp
        if (strpos($content, '<@ENDIF-->') !== false) {
            $content = str_replace('<@ENDIF-->', $endiftag, $content);
        }
        $tags = [$iftag, $elseiftag, $elsetag, $endiftag];
        $content = str_ireplace($tags, $tags, $content); // Change to capital letters
        return $content;
    }

    private function _parseCTagCMD($cmd)
    {
        if (strpos($cmd, '[!') !== false) {
            $cmd = str_replace(['[!', '!]'], ['[[', ']]'], $cmd);
        }
        $safe = 0;
        while ($safe < 20) {
            if (strpos($cmd, '[') === false && strpos($cmd, '{') === false) {
                break;
            }
            $bt = $cmd;
            if (strpos($cmd, '[*') !== false) {
                $cmd = $this->mergeDocumentContent($cmd);
            }
            if (strpos($cmd, '[(') !== false) {
                $cmd = $this->mergeSettingsContent($cmd);
            }
            if (strpos($cmd, '{{') !== false) {
                $cmd = $this->mergeChunkContent($cmd);
            }
            if (strpos($cmd, '[[') !== false) {
                $cmd = $this->evalSnippets($cmd);
            }
            if (strpos($cmd, '[+') !== false && strpos($cmd, '[[') === false) {
                $cmd = $this->mergePlaceholderContent($cmd);
            }
            if ($bt === $cmd) {
                break;
            }
            $safe++;
        }
        $cmd = $this->cleanUpMODXTags($cmd);
        $cmd = trim($cmd);
        $cmd = rtrim($cmd, '-');
        $cmd = str_replace([' and ', ' or '], ['&&', '||'], strtolower($cmd));
        $token = preg_split('@(&&|\|\|)@', $cmd, -1, PREG_SPLIT_DELIM_CAPTURE);
        $cmd = [];
        foreach ($token as $i => $v) {
            $v = trim($v);
            if ($i % 2 == 0) {
                $reverse = (strpos($v, '!') === 0);
                if ($reverse) {
                    $v = ltrim($v, '!');
                }

                if (empty($v)) {
                    $v = 0;
                } elseif (preg_match('@^-?[0-9]+$@', $v)) {
                    $v = (int)$v;
                } elseif (preg_match('@^[0-9<>=/ \-+*()%]*$@', $v)) {
                    $v = $this->calcCondition($v);
                } elseif (trim($v, "' ") == '') {
                    $v = 0;
                } elseif (trim($v, '" ') == '') {
                    $v = 0;
                } else {
                    $v = 1;
                }

                if ($reverse) {
                    $v = (int)!$v;
                }
                $v = 0 < $v ? '1' : '0';
            }
            $cmd[] = $v;
        }
        $cmd = implode('', $cmd);
        $cmd = (int)eval("return {$cmd};");

        return $cmd;
    }

    /**
     * 条件分岐タグの条件に書かれた、数と記号だけの式を計算する。
     * 電話番号や日付（090-1234-5678 など）もここに来る。計算できないときは、式でない文字と同じく真（1）にして、ログに残す
     */
    private function calcCondition(string $expression)
    {
        try {
            return eval("return {$expression};");
        } catch (Error $e) {
            $this->logEvent(
                0,
                2,
                sprintf('条件分岐タグの条件を式として計算できないため、真として扱いました。文書ID: %s / 条件: %s', $this->documentIdentifier, hsc($expression)),
                'Parser',
                ['document_identifier' => $this->documentIdentifier, 'expression' => $expression, 'error' => $e->getMessage()]
            );
            return 1;
        }
    }

    public function mergeBenchmarkContent($content)
    {
        if (strpos($content, '^]') === false) {
            return $content;
        }

        if ($this->debug) {
            $this->addLogEntry('$modx->' . __FUNCTION__, $this->getMicroTime());
        }

        $totalTime = ($this->getMicroTime() - $this->tstart);

        try {
            return str_replace(
                ['[^q^]', '[^qt^]', '[^p^]', '[^t^]', '[^s^]', '[^m^]', '[^f^]'],
                [
                    isset($this->executedQueries) ? $this->executedQueries : 0,
                    sprintf('%2.4f s', $this->queryTime),
                    sprintf('%2.4f s', ($totalTime - $this->queryTime)),
                    sprintf('%2.4f s', $totalTime),
                    ($this->documentGenerated || !$this->config('cache_type')) ? 'database' : 'full_cache',
                    $this->nicesize(memory_get_peak_usage() - $this->mstart),
                    count(get_included_files())
                ],
                $content
            );
        } catch (\Throwable $throwable) {
            $this->logEvent(
                0,
                3,
                sprintf(
                    '%s (content length: %d)',
                    $this->htmlspecialchars($throwable->getMessage()),
                    strlen($content)
                ),
                'Benchmark placeholders'
            );
        }

        return $content;
    }

    private function _getSGVar($value)
    { // Get super globals
        $key = $value;
        [$key, $modifiers] = $this->splitKeyAndFilter($key);
        [$raw, $modifiers] = $this->splitRawModifier($modifiers);

        $key = str_replace(['(', ')'], ["['", "']"], $key);
        $session = null;
        if (strpos($key, '$_SESSION') !== false) {
            $session = $_SESSION;
            if (isset($session['mgrFormValues'])) {
                unset($session['mgrFormValues']);
            }
            if (isset($session['token'])) {
                unset($session['token']);
            }
        }
        if ($session !== null && $key === '$_SESSION') {
            $value = print_r($session, true);
        } elseif ($this->isSuperGlobalAccessor($key) && strpos($key, '[') !== false) {
            $value = $this->fetchSuperGlobalValue($key, $session);
        } elseif ($this->isSuperGlobalAccessor($key)) {
            $source = $this->getSuperGlobalSource(substr($key, 2), $session);
            $value = (is_array($source) && count($source) > 0) ? print_r($source, true) : '';
        } else {
            $value = '';
        }

        $name = $this->superGlobalName($key);
        // タグの記号を崩す対象（GET・POST・REQUEST・COOKIE・SERVER）と、HTML エスケープの対象（GET・POST・REQUEST）を分ける。
        // COOKIE・SERVER の値は HTML エスケープしない（今までの出力を変えない。タグの記号だけ崩す）。
        // SERVER は HTTP_*・REQUEST_URI・QUERY_STRING などリクエストから来る値を含み、起動時の sanitizeVars() が
        // タグの記号を崩すのは、その一部（4 キー。sanitize_gpc 有効時）だけ。SERVER_NAME などサーバーの値にタグの記号は
        // ふつう含まれず、崩しても実害が無いので、キーで分けず SERVER 全体を対象にする
        $breakTags = in_array($name, ['GET', 'POST', 'REQUEST', 'COOKIE', 'SERVER'], true);
        $escapeHtml = in_array($name, ['GET', 'POST', 'REQUEST'], true);
        if ($breakTags) {
            // 差し込む値にタグの記号を残さない。起動時と同じ無害化を、設定（sanitize_gpc）や
            // フロントの $_POST かどうかに依らずかける。修飾子が値をタグとして解析する前にかける。
            // COOKIE は起動時に同じ無害化を受けていて（sanitize_gpc 有効時）、重ねてかけても結果は変わらない。
            // SERVER の一部も起動時にタグの記号を崩されていて（同上）、重ねて崩してもタグの記号は変わらない
            $values = [$value];
            $this->sanitize_gpc($values);
            $value = $values[0];
        }

        if ($modifiers !== false) {
            // タグの記号を崩す対象の値は、修飾子を 1 つ当てるたびに結果のタグの記号を崩す（:urldecode などで戻したタグを、
            // 続く :summary などが解析しないため）。修飾子が作った文字参照は崩さないよう、タグの記号だけにする
            $value = $this->applyFilter($value, $modifiers, $key, $breakTags);
        }

        // HTML エスケープの対象は、HTML として解釈されないように、修飾子の後でエスケープする（:raw のときはしない）。
        // 修飾子を当てたときは、:hsc などで既にエスケープした文字参照を二重にしない（double_encode = false）
        if ($escapeHtml && !$raw) {
            $value = hsc($value, ENT_QUOTES | ENT_SUBSTITUTE | ENT_HTML401, null, $modifiers === false);
        }

        return $value;
    }

    // 値（配列なら中の文字列すべて）のタグの記号を崩す。文字列でない値はそのまま返す
    public function breakTagDelimitersRecursive($value)
    {
        if (!is_array($value)) {
            return is_string($value) ? self::breakTagDelimiters($value) : $value;
        }
        array_walk_recursive($value, static function (&$item) {
            if (is_string($item)) {
                $item = self::breakTagDelimiters($item);
            }
        });

        return $value;
    }

    // 最初の修飾子が raw なら、[[$_GET[...]]] などの自動のエスケープを外す。残りの修飾子はそのまま使う
    private function splitRawModifier($modifiers)
    {
        if ($modifiers === false) {
            return [false, false];
        }
        if ($modifiers === 'raw') {
            return [true, false];
        }
        if (strpos($modifiers, 'raw:') === 0) {
            $rest = substr($modifiers, strlen('raw:'));
            return [true, $rest === '' ? false : $rest];
        }

        return [false, $modifiers];
    }

    private function isSuperGlobalAccessor($key)
    {
        return $this->superGlobalName($key) !== '';
    }

    // '$_GET[...]' の 'GET' のように、タグが指すスーパーグローバルの名前を返す。当たらなければ空文字
    private function superGlobalName($key)
    {
        return $this->matchSuperGlobal($key)[1] ?? '';
    }

    private function matchSuperGlobal($key)
    {
        if (!preg_match('/^\$_(GET|POST|REQUEST|SESSION|COOKIE|SERVER)(\[.*)?$/s', $key, $matches)) {
            return [];
        }

        return $matches;
    }

    private function fetchSuperGlobalValue($key, $session)
    {
        $matches = $this->matchSuperGlobal($key);
        if (!$matches) {
            return '';
        }

        $target = $matches[1];
        $path = $this->convertBracketToDot($matches[2] ?? '');
        $superGlobal = $this->getSuperGlobalSource($target, $session);

        if ($path === '') {
            return $superGlobal;
        }

        return array_get($superGlobal, $path, '');
    }

    private function convertBracketToDot($path)
    {
        if ($path === '') {
            return '';
        }

        preg_match_all("/\[['\"]?([^'\"\]]+)['\"]?\]/", $path, $matches);

        return empty($matches[1]) ? '' : implode('.', $matches[1]);
    }

    private function getSuperGlobalSource($key, $session)
    {
        switch ($key) {
            case 'GET':
                return getv();
            case 'POST':
                return postv();
            case 'REQUEST':
                // $_REQUEST は php.ini の設定次第で cookie を含むので、GET・POST だけを読む anyv() を使う
                return anyv();
            case 'SESSION':
                return $session ?? $_SESSION;
            case 'COOKIE':
                return cookiev();
            case 'SERVER':
                return $_SERVER;
        }

        return [];
    }

    /**
     * name: parseDocumentSource - used by parser
     * desc: return document source aftering parsing tvs, snippets, chunks, etc.
     */
    public function parseDocumentSource($source)
    {
        $orgDocumentOutput = $this->documentOutput;
        $i = 0;
        while ($i < $this->maxParserPasses) {
            $bt = md5($source);
            // invoke OnParseDocument event
            $this->documentOutput = $source; // store source code so plugins can
            $this->invokeEvent('OnParseDocument'); // work on it via $modx->documentOutput
            $source = $this->documentOutput;

            $source = $this->preprocessPass($source, 'apply');

            if (strpos($source, '[+@') !== false) {
                $source = $this->mergeInlineFilter($source);
            }
            if (strpos($source, '[*') !== false) {
                $source = $this->mergeDocumentContent($source);
            }
            if (strpos($source, '[(') !== false) {
                $source = $this->mergeSettingsContent($source);
            }
            if (strpos($source, '{{') !== false) {
                $source = $this->mergeChunkContent($source);
            }
            // ここまでの処理が守るのは、それぞれのタグがあるときだけ。スニペットを動かす前に、残りを必ず守る
            $source = $this->escapeLiteralTagsContent($source);
            if (strpos($source, '[[') !== false) {
                $source = $this->evalSnippets($source);
            }
            if (
                strpos($source, '[+') !== false
                && !$this->getTagsFromContent($source, '[[', ']]')
            ) {
                $source = $this->mergePlaceholderContent($source);
            }

            if (strpos($source, '[~') !== false && strpos($source, '[~[+') === false) {
                $source = $this->rewriteUrls($source);
            }

            if ($bt === md5($source)) {
                break;
            }

            $i++;
        }
        $this->documentOutput = $orgDocumentOutput; //Return to original output
        return $source;
    }

    public function getChunk($chunk_name)
    {
        $chunk_name = trim($chunk_name);
        if ($chunk_name === '') {
            return false;
        }

        if (isset($this->chunkCache[$chunk_name])) {
            return $this->_return_chunk_value(
                $chunk_name,
                $this->chunkCache[$chunk_name],
                true
            );
        }

        if (strpos($chunk_name, '@FILE') === 0) {
            return $this->_return_chunk_value(
                $chunk_name,
                $this->atBindFile($chunk_name),
                false
            );
        }

        return $this->_return_chunk_value(
            $chunk_name,
            !$this->hasChunk($chunk_name) ? '' : $this->chunkCache[$chunk_name],
            false
        );
    }

    public function hasChunk($chunk_name)
    {
        static $db = null;
        if ($db === null) {
            $db = [];
            $rs = db()->select(
                'name,snippet,published',
                '[+prefix+]site_htmlsnippets',
                'published=1'
            );
            while ($row = db()->getRow($rs)) {
                $db[$row['name']] = $row;
                $this->chunkCache[$row['name']] = $row['snippet'];
            }
        }
        return isset($db[$chunk_name]);
    }

    private function _return_chunk_value($chunk_name, $value, $isCache)
    {
        $params = [
            'name' => $chunk_name,
            'value' => $value,
            'isCache' => $isCache
        ];
        $this->invokeEvent('OnCallChunk', $params);
        return $value;
    }

    public function parseChunk($chunkName, $ph, $left = '{', $right = '}', $mode = 'chunk')
    {
        if (!is_array($ph)) {
            return false;
        }

        $tpl = ($mode === 'chunk') ? $this->getChunk($chunkName) : $chunkName;

        if (strpos($tpl, '{{') !== false) {
            return $this->parseText($tpl, $ph, '{{', '}}');
        }
        return $this->parseText($tpl, $ph, $left, $right);
    }

    public function parseText($tpl = '', $ph = [], $left = '[+', $right = '+]', $execModifier = true)
    {
        if (is_array($tpl) && !is_array($ph)) {
            [$tpl, $ph] = [$ph, $tpl];
        } // ditto->paginate()

        if (is_array($tpl)) {
            $tpl = implode('', $tpl);
        }

        if (strpos($tpl, '@') === 0) {
            $tpl = $this->atBind($tpl);
        }

        if (!$ph || !$tpl) {
            return $tpl;
        }

        if (strpos($tpl, '<@LITERAL>') !== false) {
            $tpl = $this->escapeLiteralTagsContent($tpl);
        }
        $matches = $this->getTagsFromContent($tpl, $left, $right);
        if (!$matches) {
            return $tpl;
        }

        foreach ($matches[1] as $i => $key) {
            if (strpos($key, ':') !== false && $execModifier) {
                [$key, $modifiers] = $this->splitKeyAndFilter($key);
            } else {
                $modifiers = false;
            }

            if (strpos($key, '@') !== false) {
                [$key, $context] = explode('@', $key, 2);
            } else {
                [$key, $context] = [$key, ''];
            }

            if (!isset($ph['parent'])) {
                $ph['parent'] = false;
            }

            if ($key === '') {
                $key = 'value';
            }

            if (!isset($ph[$key]) && !$context) {
                continue;
            } elseif ($context) {
                $value = $this->_contextValue("{$key}@{$context}", $ph['parent']);
            } else {
                $value = $ph[$key];
            }

            if ($modifiers !== false) {
                if (strpos($modifiers, $left) !== false) {
                    $modifiers = $this->parseText($modifiers, $ph, $left, $right);
                }
                $value = $this->applyFilter($value, $modifiers, $key);
            }
            // 配列は str_replace の置換値に使用不可（PHP 8.1+ TypeError）。整数・ブール等のスカラーは文字列化して通す
            if (is_array($value)) {
                continue;
            }
            $tpl = str_replace($matches[0][$i], (string) $value, $tpl);
        }

        return $tpl;
    }

    public function parseList($tpl = '', $multiPH = [])
    {

        if (empty($multiPH) || empty($tpl)) {
            return $tpl;
        }
        if (strpos($tpl, '@') === 0) {
            $tpl = $this->atBind($tpl);
        }

        foreach ($multiPH as $ph) {
            $_[] = $this->parseText($tpl, $ph);
        }
        return implode("\n", $_);
    }

    # return placeholder value
    public function ph($name = null, $default = '')
    {
        if (!$name) {
            return $this->placeholders;
        }
        return $this->placeholders[$name] ?? $default;
    }

    # sets a value for a placeholder
    public function setPh($name, $value)
    {
        $this->placeholders[$name] = $value;
    }

    # return placeholder value
    public function getPlaceholder($name = null, $default = '')
    {
        return $this->ph($name, $default);
    }

    # sets a value for a placeholder
    public function setPlaceholder($name, $value)
    {
        $this->setPh($name, $value);
    }

    # set arrays or object vars as placeholders
    public function toPlaceholders($ph, $prefix = '')
    {
        if (is_object($ph)) {
            $ph = get_object_vars($ph);
        }
        if (is_array($ph)) {
            foreach ($ph as $key => $value) {
                $this->toPlaceholder($key, $value, $prefix);
            }
        }
    }

    public function toPlaceholder($key, $value, $prefix = '')
    {
        if (is_array($value) || is_object($value)) {
            $this->toPlaceholders(
                $value,
                sprintf('%s%s.', $prefix, $key)
            );
            return;
        }
        $this->setPlaceholder(
            sprintf('%s%s', $prefix, $key),
            $value
        );
    }

    // $breakTags が true なら、修飾子を 1 つ当てるたびに結果のタグの記号を崩す（リクエストの値のタグで使う）
    public function applyFilter($value = '', $modifiers = false, $key = '', $breakTags = false)
    {
        if ($modifiers === false || $modifiers === 'raw') {
            return $value;
        }
        $this->loadExtension('MODIFIERS');
        return $this->filter->phxFilter($key, $value, trim($modifiers), $breakTags);
    }

    /**
     * 修飾子を PHP からつなげて使う（evo()->filter($value)->stripTags()->limit(100)->get()）。
     * 値と引数のタグは解析しないので、利用者の入力を渡せる。タグの展開が要るときは applyFilter() を使う（assets/docs/modifiers.md）
     */
    public function filter($value): FilterChain
    {
        $this->loadExtension('MODIFIERS');
        require_once MODX_CORE_PATH . 'filter_chain.class.inc.php';
        return new FilterChain($this->filter, $value);
    }

    public function addFilter($name, $phpCode)
    {
        $this->snippetCache['phx:' . $name] = $phpCode;
        $this->snippetCache['phx:' . $name . 'Props'] = '';
    }

    public function cleanUpMODXTags($content = '')
    {
        $_ = ['[* *]', '[( )]', '{{ }}', '[[ ]]', '[+ +]'];
        foreach ($_ as $brackets) {
            [$left, $right] = explode(' ', $brackets);
            if (strpos($content, $left) === false) {
                continue;
            }
            $matches = $this->getTagsFromContent($content, $left, $right);
            if (!$matches || empty($matches[0])) {
                continue;
            }
            $content = str_replace($matches[0], '', $content);
        }
        if (strpos($content, '<!---->') !== false) {
            $content = str_replace('<!---->', '', $content);
        }
        return $content;
    }

    public function parsePlaceholder($src = '', $ph = [], $left = '[+', $right = '+]', $mode = 'ph')
    {
        return $this->parseText($src, $ph, $left, $right, $mode);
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
}
