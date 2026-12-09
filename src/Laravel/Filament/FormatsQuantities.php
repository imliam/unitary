<?php

declare(strict_types=1);

namespace Unitary\Laravel\Filament;

use Closure;
use Unitary\Exceptions\UnitaryException;
use Unitary\Laravel\QuantityFormatter;
use Unitary\Quantity;
use Unitary\UnitDisplay;

/**
 * Formatting options shared by QuantityColumn and QuantityEntry. They mirror the
 * @quantity Blade directive.
 *
 * @internal
 */
trait FormatsQuantities
{
    protected int|Closure|null $decimals = null;

    protected string|Closure|null $displayUnit = null;

    protected string|Closure|null $usage = null;

    protected UnitDisplay|string|Closure|null $unitDisplay = null;

    protected function setUpQuantityFormatting(): void
    {
        $this->formatStateUsing(static function (self $component, mixed $state): mixed {
            if (! $state instanceof Quantity && ! is_string($state)) {
                return $state;
            }

            try {
                return QuantityFormatter::format(
                    $state,
                    $component->getDecimals(),
                    $component->getDisplayUnit(),
                    $component->getUsage(),
                    $component->getUnitDisplay(),
                );
            } catch (UnitaryException) {
                return $state;
            }
        });
    }

    /** How many decimal places to show. */
    public function decimals(int|Closure|null $decimals): static
    {
        $this->decimals = $decimals;

        return $this;
    }

    /** Shows the quantity in this unit, like "lb". */
    public function displayUnit(string|Closure|null $unit): static
    {
        $this->displayUnit = $unit;

        return $this;
    }

    /**
     * Shows the quantity in the unit the app's region uses for this, like "road"
     * for miles in the UK and kilometres in Germany.
     */
    public function usage(string|Closure|null $usage): static
    {
        $this->usage = $usage;

        return $this;
    }

    /** Writes the unit in the app's language: narrow, short or long. */
    public function unitDisplay(UnitDisplay|string|Closure|null $display): static
    {
        $this->unitDisplay = $display;

        return $this;
    }

    /** @return non-negative-int|null */
    public function getDecimals(): ?int
    {
        $decimals = $this->evaluate($this->decimals);

        return is_int($decimals) ? max(0, $decimals) : null;
    }

    public function getDisplayUnit(): ?string
    {
        $unit = $this->evaluate($this->displayUnit);

        return is_string($unit) ? $unit : null;
    }

    public function getUsage(): ?string
    {
        $usage = $this->evaluate($this->usage);

        return is_string($usage) ? $usage : null;
    }

    public function getUnitDisplay(): UnitDisplay|string|null
    {
        $display = $this->evaluate($this->unitDisplay);

        return $display instanceof UnitDisplay || is_string($display) ? $display : null;
    }
}
