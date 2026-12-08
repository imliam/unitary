<?php

declare(strict_types=1);

namespace Unitary\Cli;

use Unitary\UnitRegistry;

/**
 * "Did you mean" hints for unit text the registry doesn't recognize.
 *
 * @internal
 */
final class Suggestions
{
    private const IGNORED_WORDS = ['to', 'in', 'into', 'as', 'and', 'of', 'terms', 'per'];

    public function __construct(private readonly UnitRegistry $units)
    {
    }

    /**
     * Words in the input that aren't units, each with up to three close matches.
     *
     * @return array<string, list<string>>
     */
    public function for(string $input): array
    {
        preg_match_all('/[\p{L}°µμ][\p{L}°µμ\/²³]*/u', $input, $matches);
        $suggestions = [];

        foreach (array_unique($matches[0]) as $word) {
            if (in_array(mb_strtolower($word), self::IGNORED_WORDS, true) || $this->units->candidates($word) !== []) {
                continue;
            }

            $close = $this->units->suggestions($word);

            if ($close !== []) {
                $suggestions[$word] = $close;
            }
        }

        return $suggestions;
    }
}
