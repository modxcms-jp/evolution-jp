<?php

/**
 * バージョンの要件（manifest.json の requires）の書き方と、満たすかどうかの比べ方。
 * 本体のバージョンの末尾の J（1.3 系まで。1.4.0 からは付けない）を外す所はここだけにする（assets/docs/release-process.md の「末尾の J」）。
 *
 * 要件は、比べる式（>=・>・<=・<・=・!=）とバージョンの組を、半角空白 1 つで区切って並べた文字列。すべて満たすと満たす。
 * 例: ">=1.4.0 <2.0.0"。組の中に空白は置かない（">= 1.4.0" は誤り）。バージョンは数字を . でつなげた 1〜3 桁（8.0 は 8.0.0 と同じ）
 * 外部のクラスに依存しない（.github/scripts の lint も読み込む）
 */
final class EvoVersionRequirement
{
    /** manifest.json のスキーマ（requires の evo・php）の pattern と同じ形 */
    private const PAIR = '(>=|<=|!=|>|<|=)([0-9]+(?:\.[0-9]+){0,2})';

    /**
     * 本体のバージョンから、先頭の release-（タグの名前）と末尾の J を、あってもなくても外す（J を外す所はここだけ）。
     * 1.3.0rc2 のような途中の表記はそのまま残す
     */
    public static function withoutJ(string $version): string
    {
        return (string) preg_replace('/^release-|J$/', '', trim($version));
    }

    /**
     * 要件と比べるための形にする。withoutJ() で J を外したうえで、数字の部分（1.4.0rc2 → 1.4.0。足りない桁は 0 で埋める）だけを返す。
     * 数字で始まらなければ空文字
     */
    public static function coreVersion(string $version): string
    {
        return self::normalize(self::withoutJ($version));
    }

    /** 数字の部分を 3 桁にそろえる。数字で始まらなければ空文字 */
    private static function normalize(string $version): string
    {
        if (!preg_match('/^[0-9]+(?:\.[0-9]+){0,2}/', $version, $m)) {
            return '';
        }
        $parts = array_map('intval', explode('.', $m[0]));
        while (count($parts) < 3) {
            $parts[] = 0;
        }
        return implode('.', $parts);
    }

    /** 要件の書き方が正しいか */
    public static function isValid(string $requirement): bool
    {
        return self::parse($requirement) !== null;
    }

    /**
     * 要件を、[式, バージョン] の組の配列にする。書き方が誤りなら null
     *
     * @return array<int, array{0: string, 1: string}>|null
     */
    public static function parse(string $requirement): ?array
    {
        $pairs = [];
        foreach (explode(' ', $requirement) as $token) {
            if (!preg_match('/^' . self::PAIR . '$/', $token, $m)) {
                return null;
            }
            $pairs[] = [$m[1], self::normalize($m[2])];
        }
        return $pairs;
    }

    /**
     * $version が要件をすべて満たすか。要件の書き方が誤りのとき、$version が数字で始まらないときは満たさない
     * （$version は coreVersion() を通す。J の有無・PHP_VERSION の末尾の文字は問わない）
     */
    public static function satisfies(string $version, string $requirement): bool
    {
        $pairs = self::parse($requirement);
        $actual = self::coreVersion($version);
        if ($pairs === null || $actual === '') {
            return false;
        }
        foreach ($pairs as [$operator, $required]) {
            if (!version_compare($actual, $required, $operator === '=' ? '==' : $operator)) {
                return false;
            }
        }
        return true;
    }
}
