<?php

declare(strict_types=1);

namespace EvolutionCMS\Tests\Unit;

use EvoSettingsForm;
use PHPUnit\Framework\TestCase;

/**
 * 言語ごとに文面が違う設定（EvoSettingsForm::LANGUAGE_TEXT_KEYS）の既定値の置き場所（#2709）
 */
final class LanguageTextSettingsTest extends TestCase
{
    private const CORE = __DIR__ . '/../../manager/includes/';

    public function testDefaultConfigHasNoLanguageDependentText(): void
    {
        $defaults = include self::CORE . 'default.config.php';

        $this->assertSame([], array_intersect_key($defaults, EvoSettingsForm::LANGUAGE_TEXT_KEYS));
        foreach ($defaults as $name => $value) {
            $this->assertDoesNotMatchRegularExpression('/[^\x00-\x7F]/', (string) $value, $name);
        }
    }

    public function testEveryLanguageHasItsOwnText(): void
    {
        $ja = include self::CORE . 'lang/ja.php';
        $en = include self::CORE . 'lang/en.php';

        foreach (EvoSettingsForm::LANGUAGE_TEXT_KEYS as $name => $langKey) {
            $this->assertNotSame('', $ja[$langKey] ?? '', $name);
            $this->assertNotSame('', $en[$langKey] ?? '', $name);
            $this->assertDoesNotMatchRegularExpression('/[^\x00-\x7F]/', $en[$langKey], $name);
        }
    }
}
