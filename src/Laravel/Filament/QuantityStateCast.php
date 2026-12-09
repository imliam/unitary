<?php

declare(strict_types=1);

namespace Unitary\Laravel\Filament;

use Closure;
use Filament\Schemas\Components\StateCasts\Contracts\StateCast;
use Unitary\Dimension;
use Unitary\Exceptions\UnitaryException;
use Unitary\Laravel\InputLocale;
use Unitary\Quantity;
use Unitary\Unit;

/**
 * Turns a quantity into the text a QuantityInput shows, and the text back into
 * a quantity when the form is saved. Validation rejects text that isn't a
 * quantity before the form is saved.
 *
 * @internal
 */
final class QuantityStateCast implements StateCast
{
    /**
     * @param  Closure(): ?Dimension  $dimension
     * @param  Closure(): (Unit|string|null)  $unit  the unit a bare number is in
     * @param  Closure(): (Unit|string|null)  $convertTo  the unit to save in
     * @param  Closure(): ?string  $locale
     */
    public function __construct(
        private readonly Closure $dimension,
        private readonly Closure $unit,
        private readonly Closure $convertTo,
        private readonly Closure $locale,
    ) {
    }

    /**
     * @return ?\Unitary\Quantity<\Unitary\Unit>
     */
    public function get(mixed $state): ?Quantity
    {
        if ($state === null || (is_string($state) && trim($state) === '')) {
            return null;
        }

        if (! $state instanceof Quantity) {
            if (! is_string($state) && ! is_int($state) && ! is_float($state)) {
                return null;
            }

            try {
                $state = InputLocale::quantity($state, ($this->dimension)(), ($this->unit)(), ($this->locale)());
            } catch (UnitaryException) {
                $state = null;
            }

            if ($state === null) {
                return null;
            }
        }

        $convertTo = ($this->convertTo)();

        if ($convertTo === null) {
            return $state;
        }

        try {
            return $state->to($convertTo);
        } catch (UnitaryException) {
            return $state;
        }
    }

    public function set(mixed $state): mixed
    {
        if ($state instanceof Quantity) {
            return $state->format(locale: ($this->locale)() ?? InputLocale::current());
        }

        return $state;
    }
}
