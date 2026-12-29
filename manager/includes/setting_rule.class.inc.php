<?php

/**
 * システム設定の値の決まり。設定の定義（settings_form.definition.inc.php）の行の rule に書いた決まりと、値を比べる。
 * DB や $modx には触れない
 */
final class EvoSettingRule
{
    /**
     * 決まりに合わないときの言語キーと、文に入れる値。合えば null
     *
     * @param array $rule ['type' => int・permission・email・site_url, 'min' => int, 'max' => int, 'required' => bool]
     * @return array{0: string, 1: array}|null
     */
    public static function problem(array $rule, string $value): ?array
    {
        $value = trim($value);
        if ($value === '' && empty($rule['required'])) {
            return null;
        }
        switch ($rule['type']) {
            case 'int':
                return self::intProblem($value, $rule['min'], $rule['max'] ?? null);
            case 'permission':
                return preg_match('/\A0?[0-7]{3}\z/', $value) ? null : ['settings_rule_permission', []];
            case 'email':
                return preg_match('/\A[^\s@<>,;]+@[^\s@<>,;]+\z/', $value) ? null : ['settings_rule_email', []];
            case 'site_url':
                return init::parse_site_url($value) ? null : ['settings_rule_site_url', []];
        }
        throw new InvalidArgumentException("Unknown setting rule: {$rule['type']}");
    }

    private static function intProblem(string $value, int $min, ?int $max): ?array
    {
        if (preg_match('/\A-?[0-9]{1,9}\z/', $value) && $min <= (int) $value && ($max === null || (int) $value <= $max)) {
            return null;
        }
        return $max === null
            ? ['settings_rule_int_min', [$min]]
            : ['settings_rule_int_range', [$min, $max]];
    }
}
