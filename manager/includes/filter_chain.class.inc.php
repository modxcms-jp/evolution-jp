<?php

// 修飾子を PHP からつなげて使う（evo()->filter($value)->stripTags()->limit(100)->get()）。
// 使い方と決まりは assets/docs/modifiers.md。修飾子の実装は MODIFIERS（ex_modifiers.php）にある。
// 不変で、修飾子を当てるたびに複製を返す。途中のチェーンを 2 つに分けても干渉しない
final class FilterChain
{
    private $modifiers;
    private $value;
    private $state;

    public function __construct(MODIFIERS $modifiers, $value)
    {
        if (is_array($value)) {
            $value = '';
        } elseif (is_object($value) && !method_exists($value, '__toString')) {
            throw new InvalidArgumentException(sprintf('filter() に渡した %s は文字列にできません。', get_class($value)));
        }
        $this->modifiers = $modifiers;
        $this->value = (string) $value;
        $this->state = new ModifierState();
        $this->state->srcValue = $this->value;
        $this->state->parseValueTags = false;
    }

    public function __call($name, $args)
    {
        return $this->apply($name, ...array_values($args));
    }

    /**
     * 修飾子を 1 つ当てる。= や % などの記号、get・apply と重なる名前、変数に入れた名前は、これで呼ぶ
     */
    public function apply($name, ...$args): self
    {
        if (!is_string($this->value)) {
            throw new LogicException('配列やオブジェクトになった値には、続けて修飾子を当てられません。get() で受け取ってください。');
        }
        $next = clone $this;
        $next->state = clone $this->state;
        $next->value = $this->modifiers->applyToChain($next->state, $this->value, (string) $name, $args);
        return $next;
    }

    /**
     * 結果。直前が条件の修飾子なら '1' か '0'。エスケープはしない。json_decode の結果は配列やオブジェクトのまま返す
     */
    public function get()
    {
        if ($this->state->conditionAdded) {
            return $this->apply('then', '1')->apply('else', '0')->value;
        }
        return $this->value;
    }

    public function __toString(): string
    {
        $value = $this->get();
        if (!is_string($value)) {
            throw new LogicException('配列やオブジェクトになった値は、文字列にできません。get() で受け取ってください。');
        }
        return $value;
    }
}
