<?php

declare(strict_types=1);

namespace EvolutionCMS\Tests\Unit;

use EvoSettingsForm;
use PHPUnit\Framework\TestCase;

/**
 * プラグインの HTML から、送信される欄の名前を取る EvoSettingsForm::fieldNames()
 */
final class SettingsFieldNamesTest extends TestCase
{
    /**
     * @dataProvider htmlProvider
     */
    public function testFieldNames(string $html, array $expected): void
    {
        $this->assertSame($expected, EvoSettingsForm::fieldNames($html));
    }

    public static function htmlProvider(): array
    {
        return [
            '欄の種類と引用符' => ['<input name="a"><select name=\'b\'></select><textarea name=c>x</textarea>', ['a', 'b', 'c']],
            '配列と、PHP が置き換える文字' => ['<input name="a[]"><input name="b[x]"><input name="c.d e">', ['a', 'b', 'c_d_e']],
            'disabled の欄は送られない' => ['<input name="a" disabled><input disabled="disabled" name="b"><input name="c" DISABLED/>', []],
            '値の中の disabled' => ['<input name="a" value="editor disabled"><input class=\'x disabled\' name="b">', ['a', 'b']],
            '値の中の > と name' => ['<select onchange="if (this.value > 0) go()" name="a"></select><input value="x name=z" name="b">', ['a', 'b']],
            'data-name は名前ではない' => ['<input data-name="x" name="a"><input data-disabled="1" name="b">', ['a', 'b']],
            '送信されない部分' => ['<!-- <input name="a"> --><script>"<input name=\'b\'>"</script><textarea name="c"><input name="d"></textarea>', ['c']],
            '名前の無い欄' => ['<input type="submit">', []],
        ];
    }
}
