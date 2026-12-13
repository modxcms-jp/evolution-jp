<?php

namespace Evo\Tests;

use PHPUnit\Runner\AfterLastTestHook;

/**
 * 全テストが終わったことの目印を立てる（phpunit.xml.dist の extension）。
 * テストの中で本体の exit に当たると、PHPUnit は何も言わずに終わり、終了コード 0 で緑になる。
 * 目印が立たないまま終わったら、bootstrap.php の shutdown 関数が失敗にする
 */
final class ExitGuard implements AfterLastTestHook
{
    public static $finished = false;

    public function executeAfterLastTest(): void
    {
        self::$finished = true;
    }
}
