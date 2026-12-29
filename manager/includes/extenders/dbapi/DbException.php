<?php

/**
 * db()->run()・db()->table() の失敗。getCode() は DB のエラー番号（無ければ 0）
 */
final class EvoDbException extends RuntimeException
{
}
