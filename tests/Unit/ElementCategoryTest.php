<?php

use PHPUnit\Framework\TestCase;

final class ElementCategoryTest extends TestCase
{
    public function testAcceptsNewName(): void
    {
        $this->assertSame('', EvoElementCategory::nameError('共通部品', ['ヘッダー', 'フッター']));
        $this->assertSame('', EvoElementCategory::nameError('A', []));
    }

    public function testEmptyIsRejected(): void
    {
        $this->assertSame('category_name_empty', EvoElementCategory::nameError('', []));
    }

    public function testLengthIsCountedInCharacters(): void
    {
        $this->assertSame('', EvoElementCategory::nameError(str_repeat('あ', 45), []));
        $this->assertSame('category_name_too_long', EvoElementCategory::nameError(str_repeat('あ', 46), []));
    }

    public function testDuplicateOfAnotherCategoryIsRejected(): void
    {
        $this->assertSame('category_name_duplicate', EvoElementCategory::nameError('ヘッダー', ['ヘッダー', 'フッター']));
    }

    public function testDuplicateIsExactMatch(): void
    {
        // 要素の保存の checkCategory() と同じく、完全に同じ文字列だけを重複とする
        $this->assertSame('', EvoElementCategory::nameError('header', ['Header']));
    }

    public function testEveryTypeIsDefined(): void
    {
        foreach (EvoElementCategory::TYPES as $type) {
            $this->assertNotEmpty(EvoElementTypes::get($type)['title'] ?? '', $type);
        }
    }
}
