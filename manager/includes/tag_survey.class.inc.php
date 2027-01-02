<?php

require_once __DIR__ . '/modifier_syntax.class.inc.php';
require_once __DIR__ . '/tag_syntax.class.inc.php';

/**
 * タグの書き方を調べ、思わぬ動きになりやすい所を挙げる（CLI の tag:survey）。文字列を読むだけで、$modx・DB に触れず、評価もしない。
 * 値やスニペットの出力に書かれたタグは見えないので、挙がらないことは、問題が無いことの保証にはならない。
 * 今の動きの正本は assets/docs/tag-syntax.md
 */
class EvoTagSurvey
{
    /** 規則 => 説明（CLI の出力） */
    public const RULES = [
        'condition-unpaired' => 'Condition tag without its pair or its ">" (printed as text)',
        'condition-crossing' => 'Tag that starts and ends in different branches of a condition',
        'condition-cut' => 'Condition that seems to contain ">" (it ends at the first ">")',
        'condition-text' => 'Condition that cannot be calculated, such as [*id*]=3 or a=b (always true)',
        'condition-placeholder' => 'Placeholder in a condition (the result depends on when it is set)',
        'condition-uncached' => '[!snippet!] in a condition (fixed when the page is cached)',
        'branch-snippet' => '[[snippet]] in a condition written in a document (runs even when the branch is not shown)',
        'literal-condition' => 'Condition inside <@LITERAL> (it is evaluated)',
        'tag-unclosed' => 'Tag without its closing mark (printed as text)',
        'tag-not-a-name' => 'Text read as a tag, such as [[1,2]] (removed from the page)',
        'tag-name-built' => 'Tag name built from another tag',
        'tag-name-space' => '[[ name]] or [! name!] with a space before the name (becomes empty)',
        'bang-unpaired' => '"[!" or "!]" without its pair (may be rewritten to "[[" or "]]")',
        'modifier-built' => 'Modifiers built from a tag (planned to be unsupported)',
        'param-comma' => 'Comma after a backquoted parameter (joined with the next parameter)',
        'uncached-in-cached' => '[!snippet!] inside another tag (fixed when the page is cached)',
        'cached-in-uncached' => '[[snippet]] inside [!snippet!] (fixed when the page is cached)',
    ];

    private const NAME = '/\G[A-Za-z_#$@\x80-\xff][\w.\-\x80-\xff]*';
    // 閉じの無い開きのうち、タグのつもりで書いたもの。名前の後ろに、修飾子・引数・閉じの記号の片方・行の終わりが続く
    private const UNCLOSED = [
        'field' => self::NAME . '(?:[:*\]]|<@|\s*$)/m',
        'setting' => self::NAME . '(?:[:\]]|<@|\s*$)/m',
        'chunk' => self::NAME . '(?:[:?&}]|<@|\s*$)/m',
        'snippet' => self::NAME . '(?:[:?&\]]|<@|\s*$)/m',
        'placeholder' => self::NAME . '(?:[:+\]]|<@|\s*$)/m',
        'link' => '/\G[\w\-]+(?:[~\]]|<@|\s*$)/m',
    ];
    // 条件の「>」の後ろに残った、比較の続き（数・タグ・引用符の文字を、and や演算子でつないだもの）
    private const COMPARED = '(?:\d+(?:\.\d+)?|[\[{]{1,2}[^<>\[\]{}\n]+[\]}]{1,2}|"[^"<>\n]*"|\'[^\'<>\n]*\')';
    private const CUT = '/\G=?\s*' . self::COMPARED . '(?:\s*(?:and|or|&&|\|\||[-+*\/%=])\s*' . self::COMPARED . ')*\s*(?:--)?>/i';

    private $source;
    private $syntax;
    private $inDocument;
    private $findings = [];

    /**
     * @param bool $inDocument リソースの本文か（条件分岐を評価する時点が、テンプレート・チャンクと違う）
     * @return array 位置の順の [rule, line, excerpt]
     */
    public static function inspect(string $source, bool $inDocument = false): array
    {
        return (new self($source, $inDocument))->findings();
    }

    private function __construct(string $source, bool $inDocument)
    {
        $this->source = $source;
        $this->inDocument = $inDocument;
        $this->syntax = new EvoTagSyntax($source);
    }

    private function findings(): array
    {
        foreach ($this->syntax->problems as $problem) {
            $this->addProblem($problem);
        }
        $this->walk($this->syntax->nodes, ['fixed' => false, 'uncached' => false, 'condition' => false, 'branch' => false]);

        usort($this->findings, static function ($a, $b) {
            return [$a[1], $a[0]] <=> [$b[1], $b[0]];
        });
        $line = 1;
        $read = 0;
        $result = [];
        foreach ($this->findings as [$rule, $start, $end]) {
            $line += substr_count($this->source, "\n", $read, $start - $read);
            $read = $start;
            if ($rule === 'condition-crossing') {
                $start = max(0, $start - 30); // 閉じの記号だけでは分からないので、前の文字も見せる
            }
            $excerpt = mb_strimwidth(mb_scrub(substr($this->source, $start, min($end - $start, 400)), 'UTF-8'), 0, 100, '...', 'UTF-8');
            $result[] = ['rule' => $rule, 'line' => $line, 'excerpt' => preg_replace('/\s+/', ' ', $excerpt)];
        }
        return $result;
    }

    private function add(string $rule, int $start, int $end): void
    {
        $this->findings[] = [$rule, $start, $end];
    }

    private function addProblem(array $problem): void
    {
        $start = $problem['start'];
        $end = $problem['end'];
        if ($problem['problem'] === 'condition') {
            $this->add('condition-unpaired', $start, $end);
        } elseif ($problem['problem'] === 'crossing') {
            $this->add('condition-crossing', $start, $end);
        } elseif ($problem['kind'] === 'uncached') {
            $this->add('bang-unpaired', $start, $start + 40);
        } elseif (preg_match(self::UNCLOSED[$problem['kind']], $this->source, $m, 0, $start + 2)) {
            // ほかの開き（正規表現の [(]、JS の a[(x - 1) * 2] など）は、タグのつもりで書いたものではない
            $this->add('tag-unclosed', $start, $start + 40);
        }
    }

    // $in は、どこに書かれているか（キャッシュを作るときに展開するタグの中か・[! !] の中か・条件の中か・条件分岐の枝の中か）
    private function walk(array $nodes, array $in): void
    {
        foreach ($nodes as $node) {
            if ($node['type'] === 'tag') {
                $this->inspectTag($node, $in);
                $inner = $in;
                $inner['fixed'] = $in['fixed'] || $node['kind'] !== 'uncached';
                $inner['uncached'] = $in['uncached'] || $node['kind'] === 'uncached';
                $this->walk($node['children'], $inner);
            } elseif ($node['type'] === 'if') {
                foreach ($node['branches'] as $branch) {
                    if ($branch['condition'] !== null) {
                        $this->inspectCondition($branch);
                        $this->walk($branch['condition'], ['condition' => true] + $in);
                    }
                    $this->walk($branch['children'], ['branch' => true] + $in);
                }
            } elseif ($node['type'] === 'literal') {
                $text = substr($this->source, $node['start'], $node['end'] - $node['start']);
                if (preg_match('/<@IF:|<!--@IF[ :]/', $text)) {
                    $this->add('literal-condition', $node['start'], $node['end']);
                }
            }
        }
    }

    private function inspectTag(array $node, array $in): void
    {
        $kind = $node['kind'];
        $start = $node['start'];
        $end = $node['end'];

        if ($kind === 'uncached' && $in['condition']) {
            $this->add('condition-uncached', $start, $end);
        } elseif ($kind === 'uncached' && $in['fixed']) {
            $this->add('uncached-in-cached', $start, $end);
        } elseif ($kind === 'snippet' && $in['uncached']) {
            $this->add('cached-in-uncached', $start, $end);
        }
        if ($kind === 'snippet' && $this->inDocument && ($in['condition'] || $in['branch'])) {
            $this->add('branch-snippet', $start, $end);
        }
        if ($kind === 'placeholder' && $in['condition']) {
            $this->add('condition-placeholder', $start, $end);
        }

        $call = $this->syntax->call($node);
        $name = $call['name'];
        if ($kind === 'placeholder' && strpos($name, '@') === 0) {
            return; // [+@値:修飾子+] は名前を持たない
        }
        if (!self::looksLikeName($name, $kind)) {
            $this->add('tag-not-a-name', $start, $end);
            return;
        }
        if ($kind !== 'link' && strpos($name, "\x01") !== false) { // [~[*id*]~] は普通の書き方
            $this->add('tag-name-built', $start, $end);
        } elseif (in_array($kind, ['snippet', 'uncached'], true) && ltrim($name) !== $name) {
            $this->add('tag-name-space', $start, $end);
        }
        if ($call['modifiers'] !== null && self::hasBuiltModifier(substr($this->source, $start + 2 + strlen($name), strlen($call['modifiers'])))) {
            $this->add('modifier-built', $start, $end);
        }
        if ($call['params'] !== null && preg_match('/`\s*,\s*&/', $call['params'])) {
            $this->add('param-comma', $start, $end);
        }
    }

    private static function looksLikeName(string $name, string $kind): bool
    {
        $name = trim($name);
        if ($name === '' || strlen($name) > 255) {
            return false;
        }
        if (strpos($name, '$_') === 0 || strpos($name, '@') === 0) {
            return true; // リクエストの値と、@FILE:・@include: のバインディング
        }
        if ($kind === 'field') {
            $name = preg_replace('/@\w+\([^()]*\)/', '', $name); // ほかの文書の項目（[*pagetitle@next(menuindex,DESC)*]）
        }
        return !preg_match('/[,;<>={}\[\]()"\'\n]/', $name);
    }

    // 修飾子の名前か続きを、タグで作っているか（引数の中のタグは数えない）
    private static function hasBuiltModifier(string $modifiers): bool
    {
        $found = false;
        $syntax = new ModifierSyntax(static function ($tag) use (&$found) {
            $found = true;
            return $tag;
        }, 1);
        $syntax->split($modifiers);
        return $found;
    }

    private function inspectCondition(array $branch): void
    {
        $text = '';
        foreach ($branch['condition'] as $child) {
            $text .= $child['type'] === 'text' ? substr($this->source, $child['start'], $child['end'] - $child['start']) : '1';
        }
        $end = $branch['bodyStart'];
        // 条件に「>」を書くと、後ろの残り（`2>` など）が本体の先頭に出る
        if (preg_match(self::CUT, $this->source, $rest, 0, $end)) {
            $this->add('condition-cut', $branch['start'], $end + strlen($rest[0]));
            return;
        }
        foreach (preg_split('/\s(?:and|or)\s|&&|\|\|/i', $text) as $term) {
            $term = trim($term);
            $term = trim(strpos($term, '!') === 0 ? substr($term, 1) : $term);
            // タグの値だけの項（"[*a*]" のように囲んだものも）は、値があるかどうかで決まる
            if ($term === '' || preg_match('/^(["\']?)1*\1$/', $term)) {
                continue;
            }
            // 計算するのは、この文字だけの式（_parseCTagCMD()）。「=」1 つの比較は、PHP の式として読めない
            if (!preg_match('/^[0-9<>=\/ \-+*()%]*$/', $term) || preg_match('/(?<![<>=])=(?!=)/', $term)) {
                $this->add('condition-text', $branch['start'], $end);
                return;
            }
        }
    }
}
