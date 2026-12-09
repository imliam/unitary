<?php

declare(strict_types=1);

namespace Unitary\Parsing;

use NumberFormatter;

/**
 * Rewrites numbers written as words in other languages as numerals: "zwei
 * Meter" → "2 Meter", "quatre-vingt-dix-neuf" → "99", "二千一" → "2001".
 *
 * Plain number words are read with ICU's spell-out rules (ext-intl), which
 * know every CLDR locale. Idioms ICU doesn't read, like German "dreieinhalb",
 * French "deux heures et demie" or Spanish "una docena", come from a table of
 * common languages. English is left to NumberWords, which knows more idioms.
 *
 * @internal
 */
final class LocalizedNumberWords
{
    /**
     * Idioms by language. "{n}" stands for a number, written as a numeral or a word, and
     * "{unit}" for a unit name. Each rewrite is a value expression over {n}: "{n}+1/2" is
     * a half more than {n}, "{n}*12" is {n} dozen. Rewrites with "{unit}" keep the unit,
     * and a trailing space keeps a word joined by a hyphen apart: "demi-litre" → "1/2 litre".
     * The "de" or "di" that joins a quantity word to its unit is dropped: "une douzaine de".
     *
     * @var array<string, list<array{string, string}>>
     */
    private const IDIOMS = [
        'de' => [
            ['/\banderthalb\b/iu', '3/2'],
            ['/\b{n}(?:und)?einhalb\b/iu', '{n}+1/2'],
            ['/\b{n}viertel\b/iu', '{n}/4'],
            ['/\b(?:ein|eine|einen|einem)\s+viertel\b/iu', '1/4'],
            ['/\b(?:ein|eine|einen|einem)\s+halbe[nmrs]?\b/iu', '1/2'],
            ['/\b(?:ein|eine|einem)\s+halbes\s+dutzend\b/iu', '6'],
            ['/\b(?:ein|einem)\s+dutzend\b/iu', '12'],
            ['/\b{n}\s+dutzend\b/iu', '{n}*12'],
        ],
        'fr' => [
            ['/\b{n}\s+{unit}\s+et\s+demie?\b/iu', '{n}+1/2 {unit}'],
            ['/\b{n}\s+{unit}\s+et\s+quart\b/iu', '{n}+1/4 {unit}'],
            ['/\b{n}\s+et\s+demie?\b/iu', '{n}+1/2'],
            ['/\b(?:une\s+)?demi-douzaine(?:\s+de\b|\s+d[\'’])?/iu', '6'],
            ['/\b(?:une\s+)?douzaine(?:\s+de\b|\s+d[\'’])?/iu', '12'],
            ['/\b{n}\s+douzaines(?:\s+de\b|\s+d[\'’])?/iu', '{n}*12'],
            ['/\b(?:un\s+|une\s+)?demi-(?=\p{L})/iu', '1/2 '],
            ['/\bun\s+quart(?:\s+de\b|\s+d[\'’])?/iu', '1/4'],
            ['/\b{n}\s+quarts(?:\s+de\b|\s+d[\'’])?/iu', '{n}/4'],
        ],
        'es' => [
            ['/\b{n}\s+{unit}\s+y\s+medi[oa]\b/iu', '{n}+1/2 {unit}'],
            ['/\b{n}\s+{unit}\s+y\s+cuarto\b/iu', '{n}+1/4 {unit}'],
            ['/\b{n}\s+y\s+medi[oa]\b/iu', '{n}+1/2'],
            ['/\bmedia\s+docena(?:\s+de\b)?/iu', '6'],
            ['/\b(?:una\s+)?docena(?:\s+de\b)?/iu', '12'],
            ['/\b{n}\s+docenas(?:\s+de\b)?/iu', '{n}*12'],
            ['/\b(?:un\s+|una\s+)?medi[oa]\b(?=\s+\p{L})/iu', '1/2'],
            ['/\bun\s+cuarto\b/iu', '1/4'],
            ['/\b{n}\s+cuartos\b/iu', '{n}/4'],
        ],
        'it' => [
            ['/\b{n}\s+{unit}\s+e\s+mezz[oa]\b/iu', '{n}+1/2 {unit}'],
            ['/\b{n}\s+e\s+mezz[oa]\b/iu', '{n}+1/2'],
            ['/\bmezza\s+dozzina(?:\s+di\b)?/iu', '6'],
            ['/\b(?:una\s+)?dozzina(?:\s+di\b)?/iu', '12'],
            ['/\b{n}\s+dozzine(?:\s+di\b)?/iu', '{n}*12'],
            ['/\b(?:un\s+|una\s+|un\')?mezz[oa]\b(?=\s+\p{L})/iu', '1/2'],
            ['/\bun\s+quarto\b/iu', '1/4'],
        ],
        'pt' => [
            ['/\b{n}\s+{unit}\s+e\s+mei[oa]\b/iu', '{n}+1/2 {unit}'],
            ['/\b{n}\s+e\s+mei[oa]\b/iu', '{n}+1/2'],
            ['/\bmeia\s+dúzia(?:\s+de\b)?/iu', '6'],
            ['/\b(?:uma\s+)?dúzia(?:\s+de\b)?/iu', '12'],
            ['/\b{n}\s+dúzias(?:\s+de\b)?/iu', '{n}*12'],
            ['/\b(?:um\s+|uma\s+)?mei[oa]\b(?=\s+\p{L})/iu', '1/2'],
            ['/\bum\s+quarto\b/iu', '1/4'],
        ],
        'nl' => [
            ['/\banderhalf\b/iu', '3/2'],
            ['/\b{n}[eë]nhalf\b/iu', '{n}+1/2'],
            ['/\bdriekwart\b/iu', '3/4'],
            ['/\been\s+kwart\b/iu', '1/4'],
            ['/\been\s+halve?\b/iu', '1/2'],
            ['/\been\s+half\s+dozijn\b/iu', '6'],
            ['/\been\s+dozijn\b/iu', '12'],
            ['/\b{n}\s+dozijn\b/iu', '{n}*12'],
        ],
    ];

    /** A number in an idiom: a numeral, or one or more letters for ICU to read as a number word. */
    private const NUMBER = '(?<n>\d+(?:\.\d+)?|\p{L}+?)';

    /** A unit name in an idiom, like "heures" or "km". */
    private const UNIT = '(?<unit>\p{L}[\p{L}.]*)';

    /** Scripts written without spaces between words, where a number word can touch a unit. */
    private const UNSPACED = '/[\p{Han}\p{Hiragana}\p{Katakana}\p{Thai}\p{Lao}\p{Khmer}\p{Myanmar}]/u';

    /** The most words a number written in words is read from. */
    private const MAX_WORDS = 12;

    /** Words and phrases remembered per locale, up to this many. */
    private const MEMO_LIMIT = 2048;

    /** @var array<string, NumberFormatter|false> */
    private static array $formatters = [];

    /** @var array<string, array<string, bool>> locale => word => whether it may start a number */
    private static array $starts = [];

    /** @var array<string, array<string, array{float|int, int}|null>> locale => text => ICU's reading */
    private static array $parsed = [];

    /** Whether NumberFormatter::parse() gives the position in bytes rather than characters. */
    private static ?bool $positionInBytes = null;

    public static function normalize(string $text, string $locale): string
    {
        $language = strtolower(explode('_', str_replace('-', '_', $locale))[0]);

        if ($language === 'en') {
            return $text;
        }

        return self::spellOut(self::idioms($text, $language, $locale), $locale);
    }

    /**
     * Rewrites the language's idioms, like "dreieinhalb" or "deux heures et demie".
     */
    private static function idioms(string $text, string $language, string $locale): string
    {
        foreach (self::IDIOMS[$language] ?? [] as [$pattern, $rewrite]) {
            $pattern = str_replace(['{n}', '{unit}'], [self::NUMBER, self::UNIT], $pattern);

            $text = (string) preg_replace_callback($pattern, function (array $matches) use ($rewrite, $locale): string {
                $number = isset($matches['n']) ? self::value($matches['n'], $locale) : null;

                if (isset($matches['n']) && $number === null) {
                    return $matches[0];
                }

                $parts = explode(' ', $rewrite, 2);
                $expression = $parts[0];
                $rest = $parts[1] ?? null;

                // An elided "d’" runs straight into the unit, so put back the space it took.
                $elided = preg_match('/[\'’]$/u', $matches[0]) === 1 ? ' ' : '';

                return self::evaluate(str_replace('{n}', (string) $number, $expression))
                    .($rest === null ? $elided : ' '.str_replace('{unit}', $matches['unit'] ?? '', $rest));
            }, $text);
        }

        return $text;
    }

    /**
     * Rewrites number words ICU can read in the locale, like "zweitausendeins" or "deux mille".
     *
     * ICU's lenient parsing is slow, so each word is tried once per locale, and only words
     * that could start a number are read along with the few words after them.
     */
    private static function spellOut(string $text, string $locale): string
    {
        $formatter = self::formatter($locale);

        if ($formatter === null || ! preg_match_all('/\p{L}+/u', $text, $runs, PREG_OFFSET_CAPTURE)) {
            return $text;
        }

        $output = '';
        $copied = 0;

        foreach ($runs[0] as [$run, $runOffset]) {
            foreach (self::wordStarts($run) as $start) {
                $offset = $runOffset + $start;

                if ($offset < $copied || ($start === 0 && self::followsNumeral($text, $offset))) {
                    continue;
                }

                $number = self::numberAt($formatter, $locale, $text, $offset);

                if ($number !== null) {
                    $output .= substr($text, $copied, $offset - $copied).self::format($number[0]);
                    $copied = $offset + $number[1];
                }
            }
        }

        return $output.substr($text, $copied);
    }

    /**
     * Where number words may start in a run of letters: its start, and in scripts written
     * without spaces, any letter, since "五英尺" has no space between the number and unit.
     *
     * @return list<int> byte offsets
     */
    private static function wordStarts(string $run): array
    {
        if (preg_match(self::UNSPACED, $run) !== 1) {
            return [0];
        }

        $starts = [0];
        $offset = 0;
        $previous = null;

        foreach (mb_str_split($run) as $character) {
            if ($previous !== null && preg_match(self::UNSPACED, $previous.$character) === 1) {
                $starts[] = $offset;
            }

            $offset += strlen($character);
            $previous = $character;
        }

        return $starts;
    }

    /**
     * Whether a word follows a numeral, so "5 milles" stays five miles, not "5 1000", in
     * French, where "mille" is a thousand and a mile.
     */
    private static function followsNumeral(string $text, int $offset): bool
    {
        for ($i = $offset - 1; $i >= 0 && trim($text[$i]) === ''; $i--) {
        }

        if ($i < 0) {
            return false;
        }

        // Step back to the first byte of a multibyte character.
        $end = $i;

        while ($i > 0 && (ord($text[$i]) & 0xC0) === 0x80) {
            $i--;
        }

        return preg_match('/^[\d\/½⅓⅔¼¾]$/u', substr($text, $i, $end - $i + 1)) === 1;
    }

    /**
     * The number written in words at the offset, and how many bytes it takes up.
     *
     * @return array{float|int, int}|null
     */
    private static function numberAt(NumberFormatter $formatter, string $locale, string $text, int $offset): ?array
    {
        preg_match('/\G\p{L}+/u', $text, $word, 0, $offset);

        if (! self::mayStartNumber($formatter, $locale, $word[0] ?? '')) {
            return null;
        }

        // A number is never more than a few words long, so ICU needn't see the rest of the text.
        preg_match('/\G\p{L}+(?:\P{L}{1,3}\p{L}+){0,'.(self::MAX_WORDS - 1).'}/u', $text, $window, 0, $offset);
        $window = $window[0] ?? '';
        $parsed = self::parsed($formatter, $locale, $window);

        if ($parsed === null) {
            return null;
        }

        $consumed = rtrim(mb_substr($window, 0, $parsed[1]));
        $next = mb_substr(substr($text, $offset + strlen($consumed), 4), 0, 1);

        if ($consumed === '' || preg_match('/\p{L}/u', $consumed) !== 1 || ! self::endsWord($consumed, $next)) {
            return null;
        }

        return [$parsed[0], strlen($consumed)];
    }

    /**
     * Whether ICU reads a number from the start of the word. Unit names never start one.
     */
    private static function mayStartNumber(NumberFormatter $formatter, string $locale, string $word): bool
    {
        if ($word === '') {
            return false;
        }

        if (isset(self::$starts[$locale][$word])) {
            return self::$starts[$locale][$word];
        }

        if (count(self::$starts[$locale] ?? []) >= self::MEMO_LIMIT) {
            self::$starts[$locale] = [];
        }

        return self::$starts[$locale][$word] = LocalizedUnitNames::symbolFor($word, $locale) === null
            && (self::parsed($formatter, $locale, $word)[1] ?? 0) > 0;
    }

    /**
     * ICU's reading of the text: the number and how many characters it took, or null.
     *
     * @return array{float|int, int}|null
     */
    private static function parsed(NumberFormatter $formatter, string $locale, string $text): ?array
    {
        if (array_key_exists($text, self::$parsed[$locale] ?? [])) {
            return self::$parsed[$locale][$text];
        }

        if (count(self::$parsed[$locale] ?? []) >= self::MEMO_LIMIT) {
            self::$parsed[$locale] = [];
        }

        [$value, $position] = self::parseWithPosition($formatter, $text);

        if ($value === false) {
            return self::$parsed[$locale][$text] = null;
        }

        $length = self::positionInBytes() ? mb_strlen(substr($text, 0, $position)) : $position;

        return self::$parsed[$locale][$text] = [$value, $length];
    }

    /**
     * ICU's reading of the text, and the position it stopped at as this PHP build gives it.
     *
     * @return array{float|int|false, int}
     */
    private static function parseWithPosition(NumberFormatter $formatter, string $text): array
    {
        $position = 0;
        $value = $formatter->parse($text, NumberFormatter::TYPE_DOUBLE, $position);

        return [$value, $position];
    }

    /**
     * Some PHP builds give NumberFormatter::parse()'s position in bytes and others in
     * characters, so it's checked once against a number word that takes three bytes.
     */
    private static function positionInBytes(): bool
    {
        return self::$positionInBytes ??= self::parseWithPosition(new NumberFormatter('zh', NumberFormatter::SPELLOUT), '五')[1] === 3;
    }

    /**
     * A number word has to end where a word ends, so "drei" isn't read from "dreieinhalb".
     * In scripts written without spaces, it may run straight into a unit: "五英尺".
     */
    private static function endsWord(string $consumed, string $next): bool
    {
        if ($next === '' || preg_match('/\p{L}/u', $next) !== 1) {
            return true;
        }

        return preg_match(self::UNSPACED, mb_substr($consumed, -1).$next) === 1;
    }

    /**
     * The value of a numeral or a number word, like "3" or "drei".
     */
    private static function value(string $number, string $locale): ?string
    {
        if (is_numeric($number)) {
            return $number;
        }

        $formatter = self::formatter($locale);

        if ($formatter === null) {
            return null;
        }

        $parsed = self::parsed($formatter, $locale, $number);

        return $parsed !== null && $parsed[1] === mb_strlen($number) ? self::format($parsed[0]) : null;
    }

    /**
     * Evaluates a rewrite like "3+1/2", "2*12" or "3/4" as a numeral or mixed number.
     */
    private static function evaluate(string $expression): string
    {
        if (preg_match('/^(?<n>[\d.]+)\+(?<a>\d+)\/(?<b>\d+)$/', $expression, $matches) === 1) {
            return is_numeric($matches['n']) && (float) $matches['n'] === floor((float) $matches['n'])
                ? $matches['n'].' '.$matches['a'].'/'.$matches['b']
                : self::format((float) $matches['n'] + (int) $matches['a'] / (int) $matches['b']);
        }

        if (preg_match('/^(?<n>[\d.]+)\*(?<m>\d+)$/', $expression, $matches) === 1) {
            return self::format((float) $matches['n'] * (int) $matches['m']);
        }

        return $expression;
    }

    private static function format(float|int $value): string
    {
        return floor((float) $value) === (float) $value
            ? (string) (int) $value
            : rtrim(rtrim(number_format((float) $value, 10, '.', ''), '0'), '.');
    }

    private static function formatter(string $locale): ?NumberFormatter
    {
        if (! class_exists(NumberFormatter::class)) {
            return null;
        }

        $locale = str_replace('-', '_', $locale);

        if (! isset(self::$formatters[$locale])) {
            $formatter = LocalizedNumbers::formatter($locale, NumberFormatter::SPELLOUT);
            $formatter->setAttribute(NumberFormatter::LENIENT_PARSE, 1);
            self::$formatters[$locale] = $formatter;
        }

        return self::$formatters[$locale] ?: null;
    }
}
