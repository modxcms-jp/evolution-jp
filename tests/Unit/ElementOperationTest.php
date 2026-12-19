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
}
