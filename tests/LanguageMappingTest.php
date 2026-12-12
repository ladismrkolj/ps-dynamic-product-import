<?php

namespace ProductImport\Tests;

use PHPUnit\Framework\TestCase;
use ProductImport\Service\ExpressionEvaluator;
use ProductImport\Service\ImportedValues;
use ProductImport\Service\LanguageFallback;
use ProductImport\Service\LanguageMapping;
use ProductImport\Service\NativeFields;
use ProductImport\Service\ProductFieldMapper;

class LanguageMappingTest extends TestCase
{
    public function testParsesOnlyKeysOfMultilingualFields(): void
    {
        self::assertSame(['name', '2'], LanguageMapping::parseKey('name.2'));
        self::assertSame(['name', 'sl'], LanguageMapping::parseKey('name.sl'));
        self::assertNull(LanguageMapping::parseKey('name'));
        self::assertNull(LanguageMapping::parseKey('price.2'));
        self::assertNull(LanguageMapping::parseKey('name.'));
        self::assertSame(['short_description', 3], LanguageMapping::parseStoredKey('short_description.3'));
        self::assertNull(LanguageMapping::parseStoredKey('name.sl'));
        self::assertNull(LanguageMapping::parseStoredKey('name.0'));
    }

    public function testMainValueIsForTheSourceLanguageAndOwnValuesForTheirLanguage(): void
    {
        $values = ['name' => 'Chair', 'name.2' => 'Stol', 'name.3' => '  ', 'name.9' => 'Ghost'];
        self::assertSame([1 => 'Chair', 2 => 'Stol'], LanguageMapping::valuesFor($values, 'name', 1, [1, 2, 3]));
        // The source language need not be language 1; its own per-language key is never read.
        self::assertSame([2 => 'Chair'], LanguageMapping::valuesFor(['name' => 'Chair', 'name.2' => 'Stol'], 'name', 2, [1, 2]));
    }

    public function testEmptyOrNonTextOwnValueIsLeftToTheFallback(): void
    {
        $values = ['name' => 'Chair', 'name.2' => null, 'name.3' => ['x'], 'name.4' => ''];
        self::assertSame([1 => 'Chair'], LanguageMapping::valuesFor($values, 'name', 1, [1, 2, 3, 4]));
        self::assertSame([], LanguageMapping::ownLanguages($values, 'name', 1, [1, 2, 3, 4]));
        self::assertSame([2], LanguageMapping::ownLanguages(['name' => 'Chair', 'name.2' => '0'], 'name', 1, [1, 2]));
    }

    public function testOwnLanguageIsNeverOverwrittenByTheCopy(): void
    {
        // The feed's Slovenian text equals the previous English one: it is real, not a stale copy.
        $own = LanguageMapping::ownLanguages(['name' => 'Chair XL', 'name.2' => 'Chair'], 'name', 1, [1, 2, 3]);
        $result = LanguageFallback::fill([1 => 'Chair XL', 2 => 'Chair', 3 => 'Chair'], 1, 'Chair', [1, 2, 3], $own);
        self::assertSame([1 => 'Chair XL', 2 => 'Chair', 3 => 'Chair XL'], $result);
    }

    public function testProtectedOwnLanguageKeepsTheManualEdit(): void
    {
        $imported = ImportedValues::fingerprint(['name.2' => 'Stol']);
        $edited = ImportedValues::fingerprint(['name.2' => 'Stol (ročno)']);
        self::assertFalse(ImportedValues::writable($imported, $edited, LanguageMapping::key('name', 2)));
        self::assertTrue(ImportedValues::writable($imported, $imported, LanguageMapping::key('name', 2)));
        // Each language is judged on its own: a hand-edited Slovenian text does not protect the source language.
        self::assertTrue(ImportedValues::writable($imported + ImportedValues::fingerprint(['name.1' => 'Chair']), $edited + ImportedValues::fingerprint(['name.1' => 'Chair']), 'name.1'));
        // The edited language also stays out of the copy.
        $own = LanguageMapping::ownLanguages(['name' => 'Chair', 'name.2' => 'Stol'], 'name', 1, [1, 2]);
        self::assertSame([1 => 'Chair', 2 => ''], LanguageFallback::fill([1 => 'Chair', 2 => ''], 1, 'Chair', [1, 2], $own));
    }

    public function testLimitsApplyToPerLanguageKeys(): void
    {
        $values = ['meta_title' => str_repeat('a', 300), 'meta_title.2' => str_repeat('b', 300), 'name.2' => 'x'];
        $limited = NativeFields::limitTexts($values, LanguageMapping::expandLimits(NativeFields::PRODUCT_TEXT_LIMITS, $values));
        self::assertSame(255, mb_strlen($limited['values']['meta_title']));
        self::assertSame(255, mb_strlen($limited['values']['meta_title.2']));
        self::assertSame(['meta_title: truncated to 255 characters', 'meta_title.2: truncated to 255 characters'], $limited['warnings']);
    }

    public function testUnknownLanguagesAreWarnedAbout(): void
    {
        $warnings = LanguageMapping::warnings(['name' => 'a', 'name.2' => 'b', 'name.9' => 'c', 'price.9' => 'd', 'description.xx' => 'e'], [1, 2]);
        self::assertCount(2, $warnings);
        self::assertStringContainsString('name.9', $warnings[0]);
        self::assertStringContainsString('description.xx', $warnings[1]);
        self::assertSame([], LanguageMapping::warnings(['name' => 'a', 'name.2' => 'b'], [1, 2]));
    }

    public function testExportUsesIsoCodesAndDropsRemovedLanguages(): void
    {
        $iso = static fn (int $id): ?string => [1 => 'en', 2 => 'sl'][$id] ?? null;
        self::assertSame(['name' => 'a', 'name.sl' => 'b', 'price' => 'p'], LanguageMapping::toIso(['name' => 'a', 'name.2' => 'b', 'name.9' => 'gone', 'price' => 'p'], $iso));
    }

    public function testImportMapsIsoCodesAndReportsUnknownOnes(): void
    {
        $warnings = [];
        $ids = static fn (string $iso): ?int => ['en' => 1, 'sl' => 2][$iso] ?? null;
        $result = LanguageMapping::fromIso(['name' => 'a', 'name.sl' => 'b', 'name.de' => 'c', 'price' => 'p'], $ids, $warnings);
        self::assertSame(['name' => 'a', 'name.2' => 'b', 'price' => 'p'], $result);
        self::assertCount(1, $warnings);
        self::assertStringContainsString('"de"', $warnings[0]);
    }

    public function testMapperEvaluatesPerLanguageExpressionsLikeTheMainOne(): void
    {
        $mapper = new ProductFieldMapper(new ExpressionEvaluator());
        $result = $mapper->map(['title_en' => 'Chair', 'title_sl' => 'Stol'], ['name' => 'fields["title_en"]', 'name.2' => 'fields["title_sl"]', 'name.3' => 'nope(']);
        self::assertSame('Chair', $result['values']['name']);
        self::assertSame('Stol', $result['values']['name.2']);
        self::assertNull($result['values']['name.3']);
        self::assertArrayHasKey('name.3', $result['errors']);
    }
}
