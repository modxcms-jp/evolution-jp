<?php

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
        'condition-text' => 'Condition compared with words (always true)',
        'condition-placeholder' => 'Placeholder in a condition (the result depends on when it is set)',
        'condition-uncached' => '[!snippet!] in a condition (fixed when the page is cached)',
        'branch-snippet' => '[[snippet]] in a condition written in a document (runs even when the branch is not shown)',
        'literal-condition' => 'Condition inside <@LITERAL> (it is evaluated)',
        'tag-unclosed' => 'Tag without its closing mark (printed as text)',
        'tag-not-a-name' => 'Text read as a tag, such as [[1,2]] (removed from the page)',
        'tag-name-built' => 'Tag name built from another tag',
        'tag-name-space' => '[[ name]] with a space before the name (becomes empty)',
        'bang-unpaired' => '"[!" or "!]" without its pair (rewritten to "[[" or "]]" on pages with [!snippet!])',
        'modifier-built' => 'Modifiers built from a tag (planned to be unsupported)',
        'param-comma' => 'Comma after a backquoted parameter (joined with the next parameter)',
        'uncached-in-cached' => '[!snippet!] inside another tag (fixed when the page is cached)',
        'cached-in-uncached' => '[[snippet]] inside [!snippet!] (fixed when the page is cached)',
    ];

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
        $this->walk($this->syntax->nodes, ['tag' => null, 'uncached' => false, 'condition' => false, 'branch' => false]);

        usort($this->findings, static function ($a, $b) {
            return [$a[1], $a[0]] <=> [$b[1], $b[0]];
        });
        $line = 1;
        $read = 0;
        $result = [];
        foreach ($this->findings as [$rule, $start, $end]) {
            $line += substr_count($this->source, "\n", $read, $start - $read);
            $read = $start;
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
            $this->add('condition-crossing', max(0, $start - 30), $end);
        } elseif ($problem['kind'] === 'uncached') {
            $this->add('bang-unpaired', $start, $start + 40);
        } elseif (preg_match('/\G[A-Za-z_#$@\x80-\xff]/', $this->source, $m, 0, $start + 2)) {
            // 名前の文字が続かない開き（正規表現の [(] など）は、タグのつもりで書いたものではない
            $this->add('tag-unclosed', $start, $start + 40);
        }
    }

    // $in は、どこに書かれているか（外側のタグの種類・[! !] の中か・条件の中か・条件分岐の枝の中か）
    private function walk(array $nodes, array $in): void
    {
        foreach ($nodes as $node) {
            if ($node['type'] === 'tag') {
                $this->inspectTag($node, $in);
                $inner = $in;
                $inner['tag'] = $node['kind'];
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
        } elseif ($kind === 'uncached' && $in['tag'] !== null) {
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
        } elseif ($kind === 'snippet' && ltrim($name) !== $name) {
            $this->add('tag-name-space', $start, $end);
        }
        if ($call['modifiers'] !== null && strpos(self::withoutArguments($call['modifiers']), "\x01") !== false) {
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
        // 文書の項目は、ほかの文書の項目（[*pagetitle@alias(名前)*]）に括弧と引用符を使う
        return !preg_match($kind === 'field' ? '/[,;<>={}\[\]\n]/' : '/[,;<>={}\[\]()"\'\n]/', $name);
    }

    // 修飾子の列から引数を除く。残りにタグがあれば、修飾子の名前か続きをタグで作っている
    private static function withoutArguments(string $modifiers): string
    {
        $quoted = '`[^`]*`|"[^"]*"|\'[^\']*\'';
        $rest = preg_replace('/\(\s*(?:' . $quoted . '|[^)]*)\s*\)|=\s*(?:' . $quoted . '|[^:`"\']*)/', '', $modifiers);
        if ($rest === null) {
            throw new RuntimeException('Cannot read the modifiers: ' . preg_last_error());
        }
        return $rest;
    }

    private function inspectCondition(array $branch): void
    {
        $text = '';
        foreach ($branch['condition'] as $child) {
            $text .= $child['type'] === 'text' ? substr($this->source, $child['start'], $child['end'] - $child['start']) : '1';
        }
        $end = $branch['bodyStart'];
        // 条件に「>」を書くと、後ろの残り（`2>` など）が本体の先頭に出る
        if (preg_match('/\G=?[ \t]*[^\s<>][^<>\n]{0,80}>/', $this->source, $rest, 0, $end)) {
            $this->add('condition-cut', $branch['start'], $end + strlen($rest[0]));
            return;
        }
        foreach (preg_split('/\s(?:and|or)\s|&&|\|\|/i', $text) as $term) {
            $term = trim(ltrim(trim($term), '!'));
            if ($term !== '' && $term !== "''" && $term !== '""' && !preg_match('/^[\d\s<>=!\/+*()%.-]+$/', $term)) {
                $this->add('condition-text', $branch['start'], $end);
                return;
            }
        }
    }
}
