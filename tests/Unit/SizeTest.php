<?php

use PHPUnit\Framework\TestCase;

/**
 * 容量表記のバイト数への変換。#1340: アップロードの上限に 32mb と入れると (int) で 32 バイトになった
 */
final class SizeTest extends TestCase
{
    /**
     * @dataProvider iniSizes
     */
    public function testIniSizeToBytes($value, int $expected): void
    {
        $this->assertSame($expected, ini_size_to_bytes($value));
    }

    public static function iniSizes(): array
    {
        return [
            'M' => ['128M', 134217728],
            'lowercase m' => ['128m', 134217728],
            'G' => ['1G', 1073741824],
            'K' => ['512K', 524288],
            'digits only is bytes' => ['8192', 8192],
            'int' => [8192, 8192],
            'unlimited' => ['-1', -1],
            'spaces' => [' 64 M ', 67108864],
            'empty' => ['', 0],
            'unreadable' => ['abc', 0],
            'two letters are not php.ini notation' => ['32mb', 0],
            'decimal is not php.ini notation' => ['1.5M', 0],
            'null' => [null, 0],
        ];
    }

    /**
     * @dataProvider sizes
     */
    public function testSizeToBytes($value, $expected, int $defaultUnit = 1): void
    {
        $this->assertSame($expected, size_to_bytes($value, $defaultUnit));
    }

    public static function sizes(): array
    {
        return [
            '32mb' => ['32mb', 33554432],
            '32MB' => ['32MB', 33554432],
            '32M' => ['32M', 33554432],
            '32m' => ['32m', 33554432],
            'bytes as saved' => ['33554432', 33554432],
            'int' => [33554432, 33554432],
            'decimal' => ['1.5 KB', 1536],
            'b suffix means bytes' => ['100b', 100],
            'screen input is MB' => ['32', 33554432, 1048576],
            'unit given wins over default' => ['2k', 2048, 1048576],
            'b suffix, screen input is MB' => ['100b', 100, 1048576],
            'empty' => ['', null],
            'unreadable' => ['abc', null],
            'negative' => ['-1', null],
            'array' => [['1'], null],
            'too large' => ['99999999999999G', null],
        ];
    }
}
