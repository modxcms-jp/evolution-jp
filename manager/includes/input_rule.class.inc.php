<?php

/**
 * フォームの 1 つの値を、決まりと比べる。画面によらない判定だけを置く。DB や $modx には触れない。
 * 欄をまとめて確かめるときは EvoInputValidator を使う
 */
final class EvoInputRule
{
    /**
     * 決まりに合わないときの言語キーと、文に入れる値。合えば null
     *
     * @param array $rule ['type' => int・permission・email・site_url・manager_url_name・megabytes, 'min' => int, 'max' => int, 'required' => bool]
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
                return preg_match('/\A0?[0-7]{3}\z/', $value) ? null : ['permission', []];
            case 'email':
                return preg_match('/\A[^\s@<>,;]+@[^\s@<>,;]+\z/', $value) ? null : ['email', []];
            case 'site_url':
                return init::parse_site_url($value) ? null : ['site_url', []];
            case 'manager_url_name':
                require_once __DIR__ . '/manager_url.inc.php';
                return EvoManagerUrl::isUsableName($value, MODX_BASE_PATH) ? null : ['manager_url_name', []];
            case 'megabytes':
                return size_to_bytes($value, 1048576) !== null ? null : ['megabytes', []];
        }
        throw new InvalidArgumentException("Unknown input rule: {$rule['type']}");
    }

    private static function intProblem(string $value, int $min, ?int $max): ?array
    {
        if (preg_match('/\A-?[0-9]{1,9}\z/', $value) && $min <= (int) $value && ($max === null || (int) $value <= $max)) {
            return null;
        }
        return $max === null
            ? ['int_min', [$min]]
            : ['int_range', [$min, $max]];
    }
}
