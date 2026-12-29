<?php

require_once __DIR__ . '/input_rule.class.inc.php';

/**
 * フォームから届いた値を、欄ごとの決まりと比べて、知らせる文を返す。どの画面の保存処理からも使う。
 * 欄と決まりは呼び出し側が渡す。書き方は assets/docs/request-input.md の「値の決まりを確かめる」
 */
final class EvoInputValidator
{
    /**
     * @param array $fields  [欄の名前 => ['label' => 欄の見出し（文字列）, 'rule' => EvoInputRule の決まり]]
     * @param array $values  届いた値。届いていない欄と、文字列でない値は確かめない
     * @param array $current 今の値（欄に出した形）。渡した欄は、変えたときだけ確かめる
     * @return array<string, string> [欄の名前 => 知らせる文]。すべて合えば空
     */
    public static function check(array $fields, array $values, array $current = []): array
    {
        $messages = [];
        $lexicon = null;
        foreach ($fields as $name => $field) {
            $value = $values[$name] ?? null;
            if (!is_string($value) || isset($current[$name]) && trim($value) === trim($current[$name])) {
                continue;
            }
            $problem = EvoInputRule::problem($field['rule'], $value);
            if ($problem) {
                $lexicon = $lexicon ?? evo()->getLexicon(null, 'validation');
                $messages[$name] = vsprintf($lexicon[$problem[0]], array_merge([$field['label']], $problem[1]));
            }
        }
        return $messages;
    }
}
