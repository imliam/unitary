<?php

declare(strict_types=1);

namespace Unitary\Parsing;

use IntlChar;
use IntlException;
use Locale;
use NumberFormatter;
use Unitary\Exceptions\InvalidArgumentException;
use ValueError;

/**
 * Rewrites numbers written the way a locale writes them into the form the
 * rest of the parser reads: "1.234,5" (German) → "1234.5", "1 234,5" (French)
 * → "1234.5", "1’234.5" (Swiss German) → "1234.5", "١٢٫٥" (Arabic) → "12.5".
 *
 * A number only counts as the locale's when it fits the locale's pattern, with
 * grouping in threes. Anything else is left alone for the English rules, so
 * "1.5" still means one and a half in German.
 *
 * Separators come from ICU (ext-intl). Without it, a table of common locales
 * is used, and other locales are read the English way.
 *
 * @internal
 */
final class LocalizedNumbers
{
    /**
     * Decimal and grouping separators by language, for when ext-intl isn't installed.
     */
    private const SEPARATORS = [
        'de' => [',', '.'], 'es' => [',', '.'], 'it' => [',', '.'], 'nl' => [',', '.'], 'pt' => [',', '.'],
        'da' => [',', '.'], 'id' => [',', '.'], 'tr' => [',', '.'], 'el' => [',', '.'], 'ro' => [',', '.'],
        'fr' => [',', ' '], 'ru' => [',', ' '], 'pl' => [',', ' '], 'sv' => [',', ' '], 'nb' => [',', ' '],
        'fi' => [',', ' '], 'cs' => [',', ' '], 'uk' => [',', ' '], 'sk' => [',', ' '], 'hu' => [',', ' '],
    ];

    /**
     * Regions that write numbers differently from the rest of their language, for when
     * ext-intl isn't installed. The third value is the size of groups after the first.
     */
    private const REGIONAL_SEPARATORS = [
        'de_CH' => ['.', '’', 3], 'de_LI' => ['.', '’', 3], 'it_CH' => ['.', '’', 3],
        'es_MX' => ['.', ',', 3], 'es_US' => ['.', ',', 3], 'es_419' => ['.', ',', 3],
        'en_IN' => ['.', ',', 2], 'hi_IN' => ['.', ',', 2],
    ];

    /**
     * Characters treated as a space in numbers grouped with spaces, like "1 234".
     */
    private const SPACES = " \u{00A0}\u{202F}\u{2009}";

    /**
     * The zero of each common non-Latin digit set, for when ext-intl isn't installed.
     */
    private const ZEROS = [0x0660, 0x06F0, 0x07C0, 0x0966, 0x09E6, 0x0A66, 0x0AE6, 0x0B66, 0x0BE6, 0x0C66, 0x0CE6, 0x0D66, 0x0E50, 0x0ED0, 0x0F20, 0x1040, 0x17E0, 0x1810, 0xFF10];

    /** @var array<string, array{string, string, int}> */
    private static array $separators = [];

    public static function normalize(string $text, string $locale): string
    {
        $text = self::latinDigits($text);

        // Arabic's own decimal and thousands separators go with its digits, whatever the locale's
        // default numbering is: "١٢٫٥" is 12.5 and "١٬٢٣٤" is 1,234.
        $text = (string) preg_replace(['/(?<=\d)\x{066B}(?=\d)/u', '/(?<=\d)\x{066C}(?=\d)/u'], ['.', ','], $text);
        [$decimal, $grouping, $secondaryGrouping] = self::separators($locale);

        if ($decimal === '.' && $grouping === ',' && $secondaryGrouping === 3) {
            return $text;
        }

        // Swiss "1’234.5" is often typed with a plain apostrophe: "1'234.5". ICU 78 and
        // later give the plain apostrophe as the separator, and earlier versions the curly one.
        $groupings = match (true) {
            self::isSpace($grouping) => mb_str_split(self::SPACES),
            $grouping === '’', $grouping === "'" => ['’', "'"],
            default => [$grouping],
        };

        $g = '(?:'.implode('|', array_map(fn (string $separator) => preg_quote($separator, '/'), $groupings)).')';
        $d = preg_quote($decimal, '/');

        // Grouped in threes, like "1.234.567", or, in India, in twos after the first three, like "12,34,567".
        $grouped = $secondaryGrouping === 2 ? "\\d{1,2}(?:{$g}\\d{2})*{$g}\\d{3}" : "\\d{1,3}(?:{$g}\\d{3})+";

        $replacements = [$decimal => '.'];

        foreach ($groupings as $separator) {
            $replacements[$separator] = '';
        }

        return (string) preg_replace_callback(
            "/(?<![\\d.,])(?:{$grouped}(?:{$d}\\d+)?|\\d+{$d}\\d+)(?![\\d])/u",
            fn (array $matches): string => strtr($matches[0], $replacements),
            $text,
        );
    }

    /**
     * The locale's decimal separator, grouping separator and the size of groups after the
     * first: [",", ".", 3] for German, [".", ",", 2] for Indian English.
     *
     * @return array{string, string, int}
     */
    public static function separators(string $locale): array
    {
        return self::$separators[$locale] ??= self::findSeparators($locale);
    }

    /**
     * A new ICU formatter for the locale.
     *
     * @throws InvalidArgumentException when ICU doesn't accept the locale, like "xx".
     */
    public static function formatter(string $locale, int $style): NumberFormatter
    {
        if (! self::isKnownLocale($locale)) {
            throw new InvalidArgumentException(sprintf('Unknown locale "%s"', $locale));
        }

        try {
            return new NumberFormatter(str_replace('-', '_', $locale), $style);
        } catch (ValueError|IntlException $e) {
            throw new InvalidArgumentException(sprintf('Unknown locale "%s"', $locale), previous: $e);
        }
    }

    /**
     * Whether ICU knows the locale's language. PHP 8.4 and later reject a locale like "xx"
     * when making a formatter; earlier versions quietly fall back to the root locale, so
     * the same check is made here.
     */
    public static function isKnownLocale(string $locale): bool
    {
        if (PHP_VERSION_ID >= 80400 || $locale === '' || ! class_exists(Locale::class)) {
            return true;
        }

        $language = (string) Locale::getPrimaryLanguage($locale);

        return $language !== '' && Locale::getDisplayLanguage($language, 'en') !== $language;
    }

    /**
     * @return array{string, string, int}
     */
    private static function findSeparators(string $locale): array
    {
        if (class_exists(NumberFormatter::class)) {
            $formatter = self::formatter($locale, NumberFormatter::DECIMAL);
            $decimal = (string) $formatter->getSymbol(NumberFormatter::DECIMAL_SEPARATOR_SYMBOL);
            $grouping = (string) $formatter->getSymbol(NumberFormatter::GROUPING_SEPARATOR_SYMBOL);
            $secondary = (int) $formatter->getAttribute(NumberFormatter::SECONDARY_GROUPING_SIZE);

            if ($decimal !== '') {
                return [$decimal, $grouping, $secondary > 0 ? $secondary : 3];
            }
        }

        $parts = explode('_', str_replace('-', '_', $locale));
        $language = strtolower($parts[0]);
        $region = strtoupper($parts[1] ?? '');

        if (isset(self::REGIONAL_SEPARATORS["{$language}_{$region}"])) {
            return self::REGIONAL_SEPARATORS["{$language}_{$region}"];
        }

        if ($language === 'hi') {
            return ['.', ',', 2];
        }

        return [...(self::SEPARATORS[$language] ?? ['.', ',']), 3];
    }

    /**
     * Rewrites digits from other scripts as 0–9: "١٢٣" → "123".
     */
    private static function latinDigits(string $text): string
    {
        return (string) preg_replace_callback('/[^\x00-\x7F]/u', function (array $matches): string {
            $codePoint = mb_ord($matches[0]);

            if (class_exists(IntlChar::class)) {
                $digit = IntlChar::charDigitValue($codePoint);

                return $digit >= 0 && IntlChar::isdigit($codePoint) ? (string) $digit : $matches[0];
            }

            foreach (self::ZEROS as $zero) {
                if ($codePoint >= $zero && $codePoint <= $zero + 9) {
                    return (string) ($codePoint - $zero);
                }
            }

            return $matches[0];
        }, $text);
    }

    /**
     * Whether the separator is a space of any kind. trim() works on bytes, so it can't tell.
     */
    private static function isSpace(string $separator): bool
    {
        return preg_match('/^[\s\x{00A0}\x{202F}\x{2009}]+$/u', $separator) === 1;
    }
}
