<?php

declare(strict_types=1);

namespace Unitary\Exceptions;

use InvalidArgumentException;

final class UnknownUnitException extends InvalidArgumentException implements UnitaryException
{
    /** @var list<string> known spellings close to the unit, best first */
    private array $suggestions = [];

    /**
     * @param  list<string>  $suggestions  Close matches to offer: "Did you mean "kilometers"?"
     */
    public static function for(string $unit, array $suggestions = []): self
    {
        $message = sprintf('Unknown unit "%s"', $unit);

        if ($suggestions !== []) {
            $quoted = array_map(fn (string $suggestion) => sprintf('"%s"', $suggestion), $suggestions);
            $last = array_pop($quoted);
            $message .= sprintf('. Did you mean %s?', $quoted === [] ? $last : implode(', ', $quoted).' or '.$last);
        }

        $exception = new self($message);
        $exception->suggestions = $suggestions;

        return $exception;
    }

    /**
     * Known spellings close to the unknown unit, best first.
     *
     * @return list<string>
     */
    public function suggestions(): array
    {
        return $this->suggestions;
    }
}
