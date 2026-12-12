<?php

namespace ProductImport\Service;

/**
 * Fills the other shop languages of a product text from the source language,
 * the way saving a product in the back office does, without touching real translations.
 */
class LanguageFallback
{
    /**
     * A language gets the default value when it is empty or still an untouched copy of the previous default value.
     *
     * @param array<int, string> $translations values per language id, default language already updated
     * @param int[] $idLangs ids of all languages to consider
     * @param int[] $skip languages that have an own mapped value and are never copied into
     *
     * @return array<int, string>
     */
    public static function fill(array $translations, int $idLangDefault, ?string $previousDefault, array $idLangs, array $skip = []): array
    {
        $default = (string) ($translations[$idLangDefault] ?? '');
        if ($default === '') {
            return $translations;
        }
        foreach ($idLangs as $idLang) {
            if ($idLang === $idLangDefault || in_array($idLang, $skip, true)) {
                continue;
            }
            $value = (string) ($translations[$idLang] ?? '');
            if ($value === '' || ($previousDefault !== null && $value === $previousDefault)) {
                $translations[$idLang] = $default;
            }
        }

        return $translations;
    }

    /**
     * An empty slug becomes the slug of that language's name, or the default-language slug without a name.
     * Existing slugs are never changed.
     *
     * @param array<int, string> $slugs
     * @param array<int, string> $names
     * @param int[] $idLangs
     * @param callable(string): string $slugify
     *
     * @return array<int, string>
     */
    public static function slugs(array $slugs, array $names, int $idLangDefault, array $idLangs, callable $slugify): array
    {
        $default = (string) ($slugs[$idLangDefault] ?? '');
        foreach ($idLangs as $idLang) {
            if ($idLang === $idLangDefault || (string) ($slugs[$idLang] ?? '') !== '') {
                continue;
            }
            $slug = $slugify((string) ($names[$idLang] ?? ''));
            if ($slug === '') {
                $slug = $default;
            }
            if ($slug !== '') {
                $slugs[$idLang] = $slug;
            }
        }

        return $slugs;
    }
}
