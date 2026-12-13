<?php

use PHPUnit\Framework\TestCase;

final class JsonSchemaLiteTest extends TestCase
{
    public function testValidDataHasNoErrors(): void
    {
        $schema = ['type' => 'object', 'required' => ['name'], 'properties' => ['name' => ['type' => 'string', 'minLength' => 1]]];
        $this->assertSame([], EvoJsonSchemaLite::validate(['name' => 'a'], $schema));
    }

    public function testRequiredTypeAndAdditionalPropertiesAreReported(): void
    {
        $schema = [
            'type' => 'object',
            'required' => ['name'],
            'properties' => ['count' => ['type' => 'integer']],
            'additionalProperties' => false,
        ];
        $errors = EvoJsonSchemaLite::validate(['count' => 'x', 'other' => 1], $schema);
        $paths = array_column($errors, 'path');
        $this->assertCount(3, $errors);
        $this->assertContains('/count', $paths);
        $this->assertContains('/other', $paths);
        $this->assertContains('', $paths);
    }

    public function testStringLengthIsCountedInCharacters(): void
    {
        $schema = ['type' => 'string', 'minLength' => 2, 'maxLength' => 3];
        $this->assertSame([], EvoJsonSchemaLite::validate('あい', $schema));
        $this->assertCount(1, EvoJsonSchemaLite::validate('あ', $schema));
        $this->assertCount(1, EvoJsonSchemaLite::validate('あいうえ', $schema));
    }

    public function testPatternIsAnchoredAndEnumIsStrict(): void
    {
        $this->assertCount(1, EvoJsonSchemaLite::validate('ab1', ['type' => 'string', 'pattern' => '^[a-z]+$']));
        $this->assertSame([], EvoJsonSchemaLite::validate('ab', ['type' => 'string', 'pattern' => '^[a-z]+$']));
        $this->assertCount(1, EvoJsonSchemaLite::validate('c', ['enum' => ['a', 'b']]));
        $this->assertSame([], EvoJsonSchemaLite::validate('a', ['enum' => ['a', 'b']]));
    }

    public function testEmptyArrayMatchesObject(): void
    {
        $this->assertSame([], EvoJsonSchemaLite::validate([], ['type' => 'object']));
        $this->assertSame([], EvoJsonSchemaLite::validate([], ['type' => 'array']));
        $this->assertCount(1, EvoJsonSchemaLite::validate(['a'], ['type' => 'object']));
    }

    public function testRefsAndArrayItems(): void
    {
        $schema = [
            'type' => 'array',
            'uniqueItems' => true,
            'items' => ['$ref' => '#/$defs/id'],
            '$defs' => ['id' => ['type' => 'integer']],
        ];
        $this->assertSame([], EvoJsonSchemaLite::validate([1, 2], $schema));
        $this->assertCount(1, EvoJsonSchemaLite::validate([1, 'x'], $schema));
        $this->assertCount(1, EvoJsonSchemaLite::validate([1, 1], $schema));
    }

    public function testUnknownKeywordThrowsInsteadOfBeingSkipped(): void
    {
        $this->expectException(InvalidArgumentException::class);
        EvoJsonSchemaLite::validate('a', ['type' => 'string', 'format' => 'email']);
    }

    public function testAssertSupportedWalksNestedSchemas(): void
    {
        $this->expectException(InvalidArgumentException::class);
        EvoJsonSchemaLite::assertSupported(['properties' => ['a' => ['items' => ['oneOf' => []]]]]);
    }

    public function testMissingRefTargetThrows(): void
    {
        $this->expectException(InvalidArgumentException::class);
        EvoJsonSchemaLite::validate(1, ['$ref' => '#/$defs/none']);
    }
}
