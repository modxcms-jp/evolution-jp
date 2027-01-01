<?php

/**
 * 管理ユーザーとウェブユーザーのプロフィールの文字の欄。
 * 長さは user_attributes・web_user_attributes の列に合わせる。超える値を DB に渡すと、ログイン名の行だけが残る
 */
final class EvoUserProfile
{
    /** 欄の名前 => [見出しの言語キー, 文字数の上限] */
    private const TEXT_FIELDS = [
        'email' => ['user_email', 100],
        'fullname' => ['user_full_name', 100],
        'phone' => ['user_phone', 100],
        'mobilephone' => ['user_mobile', 100],
        'fax' => ['user_fax', 100],
        'street' => ['user_street', 255],
        'city' => ['user_city', 255],
        'state' => ['user_state', 25],
        'zip' => ['user_zip', 25],
        'photo' => ['user_photo', 255],
    ];

    /** 欄の文字数の上限（maxlength に使う） */
    public static function maxLength(string $field): int
    {
        return self::TEXT_FIELDS[$field][1];
    }

    /**
     * 長すぎる欄があれば、その知らせを返す（無ければ空文字）
     *
     * @param callable $value 欄の名前を渡すと、送られた値を返す関数
     */
    public static function lengthError(callable $value): string
    {
        foreach (self::TEXT_FIELDS as $field => [$labelKey, $max]) {
            if (mb_strlen((string) $value($field), 'UTF-8') > $max) {
                return sprintf(lang('field_too_long'), lang($labelKey), $max);
            }
        }
        return '';
    }
}
