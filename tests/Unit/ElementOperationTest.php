<?php

use PHPUnit\Framework\TestCase;

final class ElementOperationTest extends TestCase
{
    /** 種類に固有の確かめ（CHECKS）が、定義にある種類・操作と、クラスにあるメソッドを指していること */
    public function testChecksPointToDefinedOperationsAndMethods(): void
    {
        $reflection = new ReflectionClass(EvoElementOperation::class);
        $checks = $reflection->getReflectionConstant('CHECKS')->getValue();
        $this->assertNotSame([], $checks);
        foreach ($checks as $type => $byOperation) {
            foreach ($byOperation as $op => $methods) {
                $this->assertArrayHasKey($op, EvoElementTypes::operations($type), "{$type}/{$op}");
                foreach ($methods as $method) {
                    $this->assertTrue($reflection->hasMethod($method), "{$type}/{$op}/{$method}");
                    $this->assertTrue($reflection->getMethod($method)->isStatic(), "{$method}");
                }
            }
        }
    }

    public function testParentTemplateIsBlockedUnlessItsChildrenAreDeletedToo(): void
    {
        $method = new ReflectionMethod(EvoElementOperation::class, 'blockedParents');
        if (PHP_VERSION_ID < 80100) {
            $method->setAccessible(true);
        }
        $blocked = static function (array $ids, array $children) use ($method): array {
            return $method->invoke(null, $ids, $children);
        };

        $this->assertSame([], $blocked([1, 2], [1 => [2]]));
        $this->assertSame([1 => 1], $blocked([1], [1 => [2]]));
        // 孫が残ると、子も、その親も削除できない
        $this->assertSame([2 => 1, 1 => 1], $blocked([1, 2], [1 => [2], 2 => [3]]));
    }
}
