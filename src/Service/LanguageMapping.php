<?php

namespace ProductImport\Service;

/**
 * Per-language expressions of the field mapping. A multilingual product field may carry extra entries
 * `<field>.<id_lang>` next to the main `<field>` expression (which is read for the source's default language).
 * Pure logic, no store access.
 */
final class LanguageMapping
{
    /** Mapping targets that hold one text per shop language. */
    public const FIELDS = ['name', 'description', 'short_description', 'meta_title', 'meta_description', 'available_now', 'available_later', 'delivery_in_stock', 'delivery_out_stock'];

    /** @return array{0: string, 1: string}|null [field, language part] of a per-language key, null for any other target */
    public static function parseKey(string $key): ?array
    {
        $dot = strrpos($key, '.');
        if ($dot === false) {
            return null;
        }
        $field = substr($key, 0, $dot);
        $language = substr($key, $dot + 1);

        return in_array($field, self::FIELDS, true) && $language !== '' ? [$field, $language] : null;
    }

    /** The stored key of a field's expression for a language. */
    public static function key(string $field, int $idLang): string
    {
        return $field . '.' . $idLang;
    }

    /** @return array{0: string, 1: int}|null [field, id_lang] of a stored key `field.<digits>`, null otherwise */
    public static function parseStoredKey(string $key): ?array
    {
        $parsed = self::parseKey($key);

        return $parsed !== null && ctype_digit($parsed[1]) && (int) $parsed[1] > 0 ? [$parsed[0], (int) $parsed[1]] : null;
    }

    /**
     * The values to write per language for one field: the main value for the default language and every non-empty
     * per-language value for another shop language. Languages without an own value are left to LanguageFallback.
     *
     * @param array<string, mixed> $mappedValues evaluated mapping, keyed like the stored mapping
     * @param int[] $idLangs ids of the shop languages
     *
     * @return array<int, string> id_lang => text
     */
    public static function valuesFor(array $mappedValues, string $field, int $idLangDefault, array $idLangs): array
    {
        $values = [];
        if (isset($mappedValues[$field])) {
            $values[$idLangDefault] = (string) $mappedValues[$field];
        }
        foreach ($idLangs as $idLang) {
            if ($idLang === $idLangDefault) {
                continue;
            }
            $own = $mappedValues[self::key($field, $idLang)] ?? null;
            if (is_scalar($own) && !is_bool($own) && trim((string) $own) !== '') {
                $values[$idLang] = (string) $own;
            }
        }

        return $values;
    }

    /**
     * Languages with an own value in this run, whether written or protected as a manual edit: the fallback copy must not touch them.
     *
     * @param int[] $idLangs
     *
     * @return list<int>
     */
    public static function ownLanguages(array $mappedValues, string $field, int $idLangDefault, array $idLangs): array
    {
        return array_values(array_filter(array_keys(self::valuesFor($mappedValues, $field, $idLangDefault, $idLangs)), static fn (int $idLang): bool => $idLang !== $idLangDefault));
    }

    /**
     * Product text limits for the per-language keys present in the values.
     *
     * @param array<string, int> $limits per field
     * @param array<string, mixed> $values
     *
     * @return array<string, int>
     */
    public static function expandLimits(array $limits, array $values): array
    {
        foreach (array_keys($values) as $key) {
            $parsed = self::parseKey((string) $key);
            if ($parsed !== null && isset($limits[$parsed[0]])) {
                $limits[(string) $key] = $limits[$parsed[0]];
            }
        }

        return $limits;
    }

    /**
     * Per-language entries whose language does not exist (any more).
     *
     * @param array<string, string> $mapping
     * @param int[] $idLangs ids of the shop languages
     *
     * @return list<string> one warning per unusable key
     */
    public static function warnings(array $mapping, array $idLangs): array
    {
        $warnings = [];
        foreach (array_keys($mapping) as $key) {
            $key = (string) $key;
            $parsed = self::parseKey($key);
            if ($parsed !== null && (!ctype_digit($parsed[1]) || !in_array((int) $parsed[1], $idLangs, true))) {
                $warnings[] = 'field ' . $key . ': language "' . $parsed[1] . '" does not exist in this shop, ignored';
            }
        }

        return $warnings;
    }

    /**
     * Exported form: ids become ISO codes so the file is portable. A language without a code is dropped.
     *
     * @param array<string, string> $mapping
     * @param callable(int): ?string $isoById
     *
     * @return array<string, string>
     */
    public static function toIso(array $mapping, callable $isoById): array
    {
        $out = [];
        foreach ($mapping as $key => $expression) {
            $parsed = self::parseStoredKey((string) $key);
            if ($parsed === null) {
                $out[$key] = $expression;
            } elseif (($iso = $isoById($parsed[1])) !== null && $iso !== '') {
                $out[$parsed[0] . '.' . $iso] = $expression;
            }
        }

        return $out;
    }

    /**
     * Imported form: ISO codes become this shop's language ids. A code that is not installed here is skipped with a warning.
     *
     * @param array<string, string> $mapping
     * @param callable(string): ?int $idByIso
     * @param list<string> $warnings appended to
     *
     * @return array<string, string>
     */
    public static function fromIso(array $mapping, callable $idByIso, array &$warnings): array
    {
        $out = [];
        foreach ($mapping as $key => $expression) {
            $parsed = self::parseKey((string) $key);
            if ($parsed === null) {
                $out[$key] = $expression;
                continue;
            }
            $id = $idByIso($parsed[1]);
            if ($id === null) {
                $warnings[] = 'Mapping "' . $key . '": language "' . $parsed[1] . '" is not installed here, skipped.';
                continue;
            }
            $out[self::key($parsed[0], (int) $id)] = $expression;
        }

        return $out;
    }
}
