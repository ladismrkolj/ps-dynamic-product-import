<?php

use PHPUnit\Framework\TestCase;
use ProductImport\Service\LanguageFallback;

class LanguageFallbackTest extends TestCase
{
    public function testNewProductGetsAllLanguages(): void
    {
        $this->assertSame([1 => 'Chair', 2 => 'Chair', 3 => 'Chair'], LanguageFallback::fill([1 => 'Chair'], 1, null, [1, 2, 3]));
    }

    public function testEmptyTargetIsFilled(): void
    {
        $this->assertSame([1 => 'Chair', 2 => 'Chair'], LanguageFallback::fill([1 => 'Chair', 2 => ''], 1, 'Chair', [1, 2]));
    }

    public function testUntouchedCopyFollowsChangedDefault(): void
    {
        $this->assertSame([1 => 'Chair XL', 2 => 'Chair XL'], LanguageFallback::fill([1 => 'Chair XL', 2 => 'Chair'], 1, 'Chair', [1, 2]));
    }

    public function testRealTranslationIsKept(): void
    {
        $this->assertSame([1 => 'Chair XL', 2 => 'Stol'], LanguageFallback::fill([1 => 'Chair XL', 2 => 'Stol'], 1, 'Chair', [1, 2]));
    }

    public function testEmptyDefaultCopiesNothing(): void
    {
        $this->assertSame([1 => '', 2 => 'Stol'], LanguageFallback::fill([1 => '', 2 => 'Stol'], 1, 'Chair', [1, 2]));
    }

    public function testNewSlugComesFromTheLanguagesOwnName(): void
    {
        $slugify = static fn (string $s): string => strtolower(str_replace(' ', '-', $s));
        $slugs = LanguageFallback::slugs([1 => 'red-chair'], [1 => 'Red chair', 2 => 'Rdeč stol'], 1, [1, 2], $slugify);
        $this->assertSame([1 => 'red-chair', 2 => 'rdeč-stol'], $slugs);
    }

    public function testSlugFallsBackToDefaultSlugWithoutName(): void
    {
        $slugify = static fn (string $s): string => strtolower($s);
        $this->assertSame([1 => 'red-chair', 2 => 'red-chair'], LanguageFallback::slugs([1 => 'red-chair'], [1 => 'Red chair', 2 => ''], 1, [1, 2], $slugify));
    }

    public function testExistingSlugIsNeverOverwritten(): void
    {
        $slugify = static fn (string $s): string => 'other';
        $this->assertSame([1 => 'new', 2 => 'moj-stol'], LanguageFallback::slugs([1 => 'new', 2 => 'moj-stol'], [2 => 'Stol'], 1, [1, 2], $slugify));
    }
}
