<?php

/**
 * タグの構文の解析。本文・テンプレート・チャンクの文字列を、タグの木（節の並び）にする。$modx・DB・イベントに触れず、評価もしない。
 * 今の公開側のパーサーは使わない（タグの書き方を調べる EvoTagSurvey が使う）。記号の組み方の決まりは assets/docs/tag-syntax.md
 *
 * 節は配列で、type と、元の文字列での位置 start・end（end は含まない）を持つ。同じ並びの節は隙間なく続き、つなぐと元の文字列に戻る
 * - text: 文字
 * - tag: kind（TAGS の値）と children（記号の内側の節）
 * - if: branches。枝は start（<@IF:…> などの始まり）・condition（条件の節。<@ELSE> は null）・bodyStart・children（本体の節）。
 *   最後の枝の本体の終わりから end までが <@ENDIF>
 * - literal: <@LITERAL>〜<@ENDLITERAL>
 * - ignore: @IGNORE のコメント
 */
class EvoTagSyntax
{
    // 開きの記号 => [種類, 閉じの記号]
    private const TAGS = [
        '[*' => ['field', '*]'],
        '[(' => ['setting', ')]'],
        '{{' => ['chunk', '}}'],
        '[[' => ['snippet', ']]'],
        '[!' => ['uncached', '!]'],
        '[+' => ['placeholder', '+]'],
        '[~' => ['link', '~]'],
    ];
    // 今のパーサーが [[ ]] のあとで読む種類。[ と ] を [[ ]] と取り合うときは、[[ ]] が先
    private const AFTER_SNIPPET = ['uncached', 'placeholder', 'link'];
    private const SPANS = [
        ['ignore', '<!--@IGNORE:BEGIN-->', '<!--@IGNORE:END-->'],
        ['ignore', '<!--@IGNORE-->', '<!--@ENDIGNORE-->'],
        ['literal', '<@LITERAL>', '<@ENDLITERAL>'],
    ];

    /** @var array 節の並び */
    public $nodes;
    /**
     * @var array 組にならなかったもの。[problem, kind, start, end]
     * - unclosed: 閉じの無い開き / unopened: 開きの無い `!]` / crossing: 条件分岐の枝をまたぐ閉じ / condition: 組にならない条件分岐のタグ
     */
    public $problems = [];

    private $source;
    private $closers = [];
    // 位置 => 先に組を決めておくもの（[種類, 終わり, …]）
    private $marks = [];

    public function __construct(string $source)
    {
        $this->source = $source;
        foreach (self::TAGS as [$kind, $close]) {
            $this->closers[$close] = $kind;
        }
        $this->markSpans();
        $this->markConditions();
        $this->markCdata();
        $this->nodes = $this->scan(0, strlen($source));
        usort($this->problems, static function ($a, $b) {
            return $a['start'] <=> $b['start'];
        });
    }

    /**
     * タグの節の中身を、名前・修飾子・引数に分ける。中のタグは 1 つのまとまりとして扱い、その中の記号では区切らない
     *
     * @return array name・modifiers・params（書いていなければ null）。値は、中のタグを同じ長さの "\x01" に替えた文字列
     */
    public function call(array $node): array
    {
        $text = '';
        foreach ($node['children'] as $child) {
            $length = $child['end'] - $child['start'];
            $text .= $child['type'] === 'text' ? substr($this->source, $child['start'], $length) : str_repeat("\x01", $length);
        }

        $hasParams = in_array($node['kind'], ['snippet', 'uncached', 'chunk'], true);
        $offset = strspn($text, " \t\r\n");
        if (substr_compare($text, '@FILE:', $offset, 6) === 0) {
            $offset += 6; // バインディングの「:」は、修飾子の区切りではない
        }
        $nameEnd = $offset + strcspn($text, $hasParams ? ":?&\n" : ':', $offset);
        $call = ['name' => substr($text, 0, $nameEnd), 'modifiers' => null, 'params' => null];
        if ($nameEnd === strlen($text)) {
            return $call;
        }
        $end = $nameEnd;
        if ($text[$nameEnd] === ':') {
            $end = $hasParams ? self::modifiersEnd($text, $nameEnd) : strlen($text);
            $call['modifiers'] = substr($text, $nameEnd, $end - $nameEnd);
        }
        if ($end < strlen($text)) {
            $call['params'] = substr($text, $end);
        }
        return $call;
    }

    // 修飾子の列の終わり（引数の始まり）。修飾子の引数の中の ? と & では終わらない
    private static function modifiersEnd(string $text, int $i): int
    {
        $length = strlen($text);
        while ($i < $length) {
            $i += strcspn($text, "?&\n(`\"'", $i);
            if ($i >= $length || strpos("?&\n", $text[$i]) !== false) {
                return $i;
            }
            $close = $text[$i];
            if ($close === '(') {
                $quote = substr($text, $i + 1, 1);
                $close = $quote !== '' && strpos("`\"'", $quote) !== false ? $quote . ')' : ')';
            }
            $end = strpos($text, $close, $i + 1);
            $i = $end === false ? $i + 1 : $end + strlen($close);
        }
        return $length;
    }

    private function scan(int $from, int $to): array
    {
        $out = [];
        // 開いているもの。[種類, $out での位置, 始まり, 2 つめの記号を別のタグに使ったか]。条件分岐（if）は、中のタグが枝の外と組にならないための仕切りも兼ねる
        $open = [];
        // 仕切りの内側で開いている数と、外側で開いている数（種類ごと）
        $inside = $outside = array_fill_keys(array_merge(array_values($this->closers), ['brace']), 0);
        $textFrom = $i = $from;

        while ($i < $to) {
            $i += strcspn($this->source, '[{]}*()+!~<', $i, $to - $i);
            if ($i >= $to) {
                break;
            }

            if (isset($this->marks[$i]) && $this->marks[$i][1] <= $to) {
                $mark = $this->marks[$i];
                $this->addText($out, $textFrom, $i);
                if ($mark[0] === 'text') {
                    $this->addText($out, $i, $mark[1]);
                } elseif ($mark[0] === 'if') {
                    $open[] = ['if', count($out), $i, [], $inside, $outside];
                    foreach ($inside as $kind => $count) {
                        $outside[$kind] += $count;
                        $inside[$kind] = 0;
                    }
                    $this->addBranch($open, $out, $i, $mark);
                } elseif ($mark[0] === 'branch' || $mark[0] === 'endif') {
                    $this->closeBranch($open, $out, $inside);
                    if ($mark[0] === 'branch') {
                        $this->addBranch($open, $out, $i, $mark);
                    } else {
                        [, , $start, $branches, $inside, $outside] = array_pop($open);
                        $out[] = ['type' => 'if', 'start' => $start, 'end' => $mark[1], 'branches' => $branches];
                    }
                } else {
                    $out[] = ['type' => $mark[0], 'start' => $i, 'end' => $mark[1]];
                }
                $textFrom = $i = $mark[1];
                continue;
            }

            $two = $i + 1 < $to ? substr($this->source, $i, 2) : '';
            $next = $i + 2 < $to ? $this->source[$i + 2] : '';

            if (isset(self::TAGS[$two])) {
                if ($two === '[[' && ($next === '*' || $next === '(')) {
                    $i++; // [[*a*]] は、[ と [*a*] と ]
                    continue;
                }
                if ($two === '{{' && $next === '}') {
                    $i += 4; // {{}} は文字
                    continue;
                }
                $kind = $two === '{{' && $next === ' ' ? 'brace' : self::TAGS[$two][0]; // 「{{ 」は文字
                $this->addText($out, $textFrom, $i);
                $open[] = [$kind, count($out), $i, false];
                $inside[$kind]++;
                $this->addText($out, $i, $i + 2);
                $textFrom = $i += 2;
                continue;
            }

            if (!isset($this->closers[$two]) || ($two === '}}' && $i > $from && $this->source[$i - 1] === ';')) {
                $i++; // 「;}}」は CSS などの文字
                continue;
            }
            $kind = $this->closers[$two];
            $top = $open ? end($open)[0] : '';
            if ($two === ']]') {
                if (strspn($this->source, ']', $i, min(4, $to - $i)) === 3) {
                    $i++; // ] が奇数個続くときは、最後の組の前の 1 つを文字にする
                    continue;
                }
            } elseif ($next === ']' && $top === 'snippet') {
                $i++; // [[a?&b=1+]] の +] は、閉じではない
                continue;
            }
            if ($two === '}}' && $top === 'brace') {
                $kind = 'brace';
            }
            $isLate = in_array($kind, self::AFTER_SNIPPET, true);
            if ($isLate && $inside['snippet'] && strspn($this->source, ']', $i + 1, min(3, $to - $i - 1)) === 2) {
                $i++; // [[a?&b=[+c+]] の最後の ]] は、[[ を閉じる
                continue;
            }
            if ($isLate && $top === 'snippet') {
                [, $index, $start, $shared] = end($open);
                if (!$shared && $start + 2 < $i && $this->source[$start + 2] === $two[0]) {
                    // [[+a+],1] は、[ と [+a+] と ,1]。[[ の 2 つめの [ を、先に別のタグの開きとして使う。
                    // あとで ]] が来たら、[[ の中身として戻す（unshare()）
                    $this->addText($out, max($textFrom, $start + 3), $i);
                    $children = self::startAt(self::takeFrom($out, $index + 1), $start + 3);
                    $out[$index]['end'] = $start + 1;
                    $out[] = ['type' => 'tag', 'kind' => $kind, 'start' => $start + 1, 'end' => $i + 2, 'children' => $children];
                    $open[count($open) - 1][3] = true;
                    $textFrom = $i += 2;
                    continue;
                }
            }
            if (!$inside[$kind]) {
                if ($outside[$kind]) {
                    $this->addProblem('crossing', $kind, $i, $i + 2);
                } elseif ($kind === 'uncached') {
                    $this->addProblem('unopened', $kind, $i, $i + 2);
                }
                $i += 2;
                continue;
            }

            while (end($open)[0] !== $kind) {
                $this->dropOpen($open, $inside);
            }
            [, $index, $start, $shared] = array_pop($open);
            $inside[$kind]--;
            if ($kind !== 'brace') {
                $this->addText($out, $textFrom, $i);
                $children = self::takeFrom($out, $index + 1);
                array_pop($out); // 開きの記号
                if ($shared) {
                    $children = self::unshare($children);
                }
                $out[] = ['type' => 'tag', 'kind' => $kind, 'start' => $start, 'end' => $i + 2, 'children' => $children];
                $textFrom = $i + 2;
            }
            $i += 2;
        }

        while ($open) {
            $this->dropOpen($open, $inside);
        }
        $this->addText($out, $textFrom, $to);
        return self::joinTexts($out);
    }

    private function addText(array &$out, int $start, int $end): void
    {
        if ($start < $end) {
            $out[] = ['type' => 'text', 'start' => $start, 'end' => $end];
        }
    }

    // $index から後ろの節を取り出す。array_splice() は残す側も写すので、長い文字列で遅くなる
    private static function takeFrom(array &$out, int $index): array
    {
        $nodes = [];
        while (count($out) > $index) {
            $nodes[] = array_pop($out);
        }
        return self::joinTexts(array_reverse($nodes));
    }

    // 先頭の文字の節を、$start から始まるようにする（空になれば外す）
    private static function startAt(array $nodes, int $start): array
    {
        if ($nodes && $nodes[0]['start'] < $start) {
            $nodes[0]['start'] = $start;
            if ($nodes[0]['end'] === $start) {
                array_shift($nodes);
            }
        }
        return $nodes;
    }

    // 先頭のタグ（[[ の 2 つめの [ を開きに使ったもの）を、記号の文字と中身に戻す
    private static function unshare(array $children): array
    {
        $tag = array_shift($children);
        $texts = [
            ['type' => 'text', 'start' => $tag['start'] + 1, 'end' => $tag['start'] + 2],
            ['type' => 'text', 'start' => $tag['end'] - 2, 'end' => $tag['end']],
        ];
        return self::joinTexts(array_merge([$texts[0]], $tag['children'], [$texts[1]], $children));
    }

    private static function joinTexts(array $nodes): array
    {
        $joined = [];
        $last = -1;
        foreach ($nodes as $node) {
            if ($node['type'] === 'text' && $last >= 0 && $joined[$last]['type'] === 'text') {
                $joined[$last]['end'] = $node['end'];
                continue;
            }
            $joined[++$last] = $node;
        }
        return $joined;
    }

    // いちばん内側の開きを、組にしないで文字のまま残す
    private function dropOpen(array &$open, array &$inside): void
    {
        [$kind, , $start, $shared] = array_pop($open);
        $inside[$kind]--;
        if ($kind !== 'brace' && !$shared) {
            $this->addProblem('unclosed', $kind, $start, $start + 2);
        }
    }

    private function addBranch(array &$open, array $out, int $start, array $mark): void
    {
        $last = count($open) - 1;
        $open[$last][1] = count($out);
        $open[$last][3][] = [
            'start' => $start,
            'condition' => $mark[2] === null ? null : $this->scan($mark[2], $mark[3]),
            'bodyStart' => $mark[1],
            'children' => [],
        ];
    }

    private function closeBranch(array &$open, array &$out, array &$inside): void
    {
        while (end($open)[0] !== 'if') {
            $this->dropOpen($open, $inside);
        }
        $last = count($open) - 1;
        $index = $open[$last][1];
        $open[$last][3][count($open[$last][3]) - 1]['children'] = self::takeFrom($out, $index);
    }

    private function addProblem(string $problem, string $kind, int $start, int $end): void
    {
        $this->problems[] = ['problem' => $problem, 'kind' => $kind, 'start' => $start, 'end' => $end];
    }

    private function markSpans(): void
    {
        foreach (self::SPANS as [$type, $left, $right]) {
            $open = [];
            foreach ($this->matches('/' . preg_quote($left, '/') . '|' . preg_quote($right, '/') . '/') as [$token, $start]) {
                if ($token === $left) {
                    $open[] = $start;
                } elseif ($open) {
                    $this->marks[array_pop($open)] = [$type, $start + strlen($right)];
                }
            }
        }
        // ほかの範囲の中のものは外す
        ksort($this->marks);
        $end = 0;
        foreach ($this->marks as $start => $mark) {
            if ($start < $end) {
                unset($this->marks[$start]);
            } else {
                $end = $mark[1];
            }
        }
    }

    private function markConditions(): void
    {
        // 大文字の <@IF: か <!--@IF があるときだけ読む。そのときは、小文字の <@if: も読む。無ければ、どのタグも文字のまま
        $active = preg_match('/<@IF:|<!--@IF[ :]/', $this->source);
        $tokens = $this->matches(
            !$active ? '/<(?:!--)?@(?:(?:ELSE)?IF[ :][^>]*+>?|(?:ELSE|ENDIF)(?:--)?>)/i' : '/(?:(?i:<@(?:ELSE)?IF:)|<!--@IF[ :]|<!--@ELSEIF:)(?:(?!(?i:<@IF:)|<!--@IF[ :])[^>])*+>?'
            . '|(?i:<@ELSE>|<@ENDIF>)|<!--@ELSE-->|<!--@ENDIF-->|<@ENDIF-->/'
        );
        $spans = [];
        foreach ($this->marks as $start => $mark) {
            $spans[] = [$start, $mark[1]];
        }

        $open = [];
        $unpaired = [];
        $span = 0;
        foreach ($tokens as [$token, $start]) {
            while (isset($spans[$span]) && $spans[$span][1] <= $start) {
                $span++;
            }
            if (isset($spans[$span]) && $spans[$span][0] <= $start) {
                continue;
            }
            $end = $start + strlen($token);
            if (!$active) {
                $unpaired[$start] = $end;
                continue;
            }
            $word = strtoupper(ltrim($token, '<!-@'));
            $mark = null;
            if (preg_match('/^(?:ELSE)?IF[ :]/', $word, $head)) {
                if (substr($token, -1) !== '>') {
                    $unpaired[$start] = $end;
                    continue;
                }
                $conditionStart = $end - strlen($word) + strlen($head[0]);
                $comment = strpos($token, '<!--') === 0 && substr($token, -3) === '-->';
                $mark = [$word[0] === 'I' ? 'if' : 'branch', $end, $conditionStart, max($conditionStart, $end - ($comment ? 3 : 1))];
                if ($mark[0] === 'if') {
                    $open[] = ['marks' => [$start => $mark], 'else' => false];
                    continue;
                }
            }
            $last = count($open) - 1;
            $isEnd = strpos($word, 'ENDIF') === 0;
            if ($last < 0 || (!$isEnd && $open[$last]['else'])) {
                $unpaired[$start] = $end;
                continue;
            }
            $open[$last]['marks'][$start] = $mark ?? [$isEnd ? 'endif' : 'branch', $end, null, null];
            if ($isEnd) {
                $this->marks += array_pop($open)['marks'];
            } elseif (!$mark) {
                $open[$last]['else'] = true;
            }
        }
        foreach ($open as $block) {
            foreach ($block['marks'] as $start => $mark) {
                $unpaired[$start] = $mark[1];
            }
        }
        foreach ($unpaired as $start => $end) {
            $this->addProblem('condition', 'if', $start, $end);
        }
    }

    // CDATA の記号の [ と ] を、タグの記号の一部として読まない。[[name]]> の「]]>」は、スニペットの閉じと文字の「>」とみなす。
    // [[ が閉じないまま CDATA が終わるときは、最初の「]]>」を終わりにする
    private function markCdata(): void
    {
        if (strpos($this->source, '<![CDATA[') === false) {
            return;
        }
        $first = null;
        $depth = 0;
        $inside = false;
        foreach ($this->matches('/<!\[CDATA\[|\[\[|\]{2,}>?/') as [$token, $start]) {
            if ($token === '<![CDATA[') {
                $this->markText($first);
                $this->markText([$start, $start + 9]);
                $inside = true;
                $first = null;
                $depth = 0;
            } elseif (!$inside) {
                continue;
            } elseif ($token === '[[') {
                $depth++;
            } else {
                $pairs = intdiv(strspn($token, ']'), 2);
                if (substr($token, -1) === '>') {
                    $end = $start + strlen($token);
                    $first = $first ?? [$end - 3, $end];
                    if ($depth <= $pairs - 1) {
                        $this->markText([$end - 3, $end]);
                        $inside = false;
                        $first = null;
                        continue;
                    }
                }
                $depth -= $pairs;
            }
        }
        $this->markText($first);
    }

    private function markText(?array $range): void
    {
        if ($range) {
            $this->marks += [$range[0] => ['text', $range[1]]];
        }
    }

    private function matches(string $pattern): array
    {
        if (preg_match_all($pattern, $this->source, $matches, PREG_OFFSET_CAPTURE) === false) {
            throw new RuntimeException('Cannot read the tags: ' . preg_last_error());
        }
        return $matches[0];
    }
}
