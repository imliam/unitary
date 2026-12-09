<?php

declare(strict_types=1);

namespace Unitary\Parsing;

/**
 * Rewrites the ways people phrase a conversion as a question into the plain
 * "<amount> in <unit>" form the parser reads:
 *
 *     "how many cm in 5 ft?"                   => "5 ft in cm"
 *     "what's 5 kg in lb, please"              => "5 kg in lb"
 *     "5 kg is how many pounds"                => "5 kg in pounds"
 *     "convert 5 kg to lb"                     => "5 kg to lb"
 *     "twice 5 kg"                             => "2 × 5 kg"
 *     "how long to drive 100 km at 50 km/h"    => "100 km / (50 km/h)"
 *
 * English only. Anything that doesn't look like one of these is left alone.
 *
 * @internal
 */
final class Phrasing
{
    /** Leading words that ask for the answer without changing the question. */
    private const PREFIX = '/^(?:so\s+)?(?:what\s+is|what\'s|what’s|whats|what\s+are|how\s+much\s+is|how\s+much\s+are|how\s+(?:far|long|heavy|big|tall|hot|cold|warm|fast|wide|deep|high|large)\s+is|calculate|compute|convert|work\s+out)\s+(?=\S)/iu';

    /** "how many cm in 5 ft", "how many seconds are there in a day", "how many cups make a gallon" */
    private const HOW_MANY = '/^how\s+many\s+(?<target>.+?)\s+(?:are\s+there\s+in|is\s+there\s+in|are\s+in|is\s+in|in|is|are|makes?|make\s+up|equals?|fit\s+in(?:to)?)\s+(?<source>.+)$/iu';

    /** "5 kg is how many lb", "2 m equals how many feet", "1 mile = how many km" */
    private const IS_HOW_MANY = '/^(?<source>.+?)\s*(?:\s(?:is|are|equals?|makes?|in|to)\s|=)\s*how\s+many\s+(?<target>.+)$/iu';

    /** "how long to drive 100 km at 50 km/h", "how long does it take to walk 5 km at 4 mph in minutes" */
    private const HOW_LONG = '/^how\s+long\s+(?:(?:does|will|would)\s+it\s+take\s+(?:(?:me|you|us|them)\s+)?)?to\s+(?:drive|travel|walk|run|jog|cycle|bike|ride|fly|go|sail|swim|cover|get)\s+(?<distance>.+?)\s+at\s+(?<speed>.+?)(?:\s+(?:in|to|into)\s+(?<target>\p{L}[\p{L}\s]*))?$/iu';

    /** "twice 5 kg", "double $40", "triple (2 m + 1 m)" */
    private const MULTIPLES = '/(?<![\p{L}\p{N}])(?<word>twice|double|triple|thrice|quadruple)\s+(?:of\s+)?(?=[\d(\$£€¥])/iu';

    private const FACTORS = ['twice' => 2, 'double' => 2, 'triple' => 3, 'thrice' => 3, 'quadruple' => 4];

    public static function normalize(string $input): string
    {
        $text = self::withoutPoliteness(trim($input));

        if (preg_match(self::HOW_LONG, $text, $m)) {
            return sprintf('%s / (%s)', trim($m['distance']), trim($m['speed'])).(($m['target'] ?? '') !== '' ? ' in '.trim($m['target']) : '');
        }

        $text = preg_replace(self::PREFIX, '', $text) ?? $text;

        if (preg_match(self::HOW_MANY, $text, $m) || preg_match(self::IS_HOW_MANY, $text, $m)) {
            $text = trim($m['source']).' in '.trim($m['target']);
        }

        return preg_replace_callback(
            self::MULTIPLES,
            fn (array $m) => self::FACTORS[mb_strtolower($m['word'])].' × ',
            $text,
        ) ?? $text;
    }

    /**
     * "please convert 5 kg to lb?", "5 kg in lb please", "5 kg in lb = ?"
     */
    private static function withoutPoliteness(string $text): string
    {
        do {
            $before = $text;
            $text = preg_replace([
                '/^(?:please|pls|plz)[,\s]+(?=\S)/iu',
                '/(?<=\S)(?:\s*[?!]+|,?\s+(?:please|pls|plz|thanks|thank\s+you))$/iu',
                '/(?<=\S)\s*=\s*$/u',
            ], '', $text) ?? $text;
            $text = trim($text);
        } while ($text !== $before);

        return $text;
    }
}
