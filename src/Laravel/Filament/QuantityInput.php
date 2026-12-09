<?php

declare(strict_types=1);

namespace Unitary\Laravel\Filament;

use Closure;
use Filament\Forms\Components\TextInput;
use Filament\Schemas\Components\StateCasts\Contracts\StateCast;
use Illuminate\Database\Eloquent\Model;
use Unitary\Dimension;
use Unitary\Laravel\InputLocale;
use Unitary\Laravel\Rules\QuantityRule;
use Unitary\Quantity;
use Unitary\Unit;

/**
 * A text input for quantities, written however the user likes:
 *
 *     QuantityInput::make('weight')
 *         ->dimension(Dimension::Mass)
 *         ->min('1 g')
 *         ->max('30 kg')
 *
 * The field shows a quantity as text, like "5 kg", and saves a Quantity, so
 * pair it with an AsQuantity cast on the model.
 */
class QuantityInput extends TextInput
{
    protected Dimension|Closure|null $dimension = null;

    /** @var \Unitary\Quantity<\Unitary\Unit>|string|Closure|null */
    protected Quantity|string|Closure|null $minQuantity = null;

    /** @var \Unitary\Quantity<\Unitary\Unit>|string|Closure|null */
    protected Quantity|string|Closure|null $maxQuantity = null;

    protected Unit|string|Closure|null $unit = null;

    protected Unit|string|Closure|null $convertTo = null;

    protected string|Closure|null $inputLocale = null;

    protected function setUp(): void
    {
        parent::setUp();

        $this->rule(static fn (QuantityInput $component): QuantityRule => $component->getQuantityRule());
    }

    /**
     * Fills the field from the record when the form data doesn't have it. A record's
     * attributesToArray() leaves out attributes cast with AsQuantity::withUnit(),
     * since they're stored in two other columns.
     */
    public function callAfterStateHydrated(): static
    {
        $record = $this->getRecord();
        $name = $this->getName();

        if ($this->getRawState() === null && $record instanceof Model && $record->exists && $record->hasCast($name)) {
            $value = $record->getAttribute($name);

            if ($value instanceof Quantity) {
                $this->state($value);
            }
        }

        return parent::callAfterStateHydrated();
    }

    /** The kind of quantity the field accepts, like Dimension::Mass. */
    public function dimension(Dimension|Closure|null $dimension): static
    {
        $this->dimension = $dimension;

        return $this;
    }

    /**
     * @param  \Unitary\Quantity<\Unitary\Unit>|string|Closure|null  $min
     */
    public function min(Quantity|string|Closure|null $min): static
    {
        $this->minQuantity = $min;

        return $this;
    }

    /**
     * @param  \Unitary\Quantity<\Unitary\Unit>|string|Closure|null  $max
     */
    public function max(Quantity|string|Closure|null $max): static
    {
        $this->maxQuantity = $max;

        return $this;
    }

    /**
     * @param  \Unitary\Quantity<\Unitary\Unit>|string|Closure|null  $min
     * @param  \Unitary\Quantity<\Unitary\Unit>|string|Closure|null  $max
     */
    public function between(Quantity|string|Closure|null $min, Quantity|string|Closure|null $max): static
    {
        return $this->min($min)->max($max);
    }

    /** The unit a bare number, like "5", is in. Without one, a bare number is rejected. */
    public function unit(Unit|string|Closure|null $unit): static
    {
        $this->unit = $unit;

        return $this;
    }

    /** Converts the quantity to this unit when the form is saved. */
    public function convertTo(Unit|string|Closure|null $unit): static
    {
        $this->convertTo = $unit;

        return $this;
    }

    /** The locale input is written in. Defaults to config unitary.locale, else the app's. */
    public function inputLocale(string|Closure|null $locale): static
    {
        $this->inputLocale = $locale;

        return $this;
    }

    public function getDimension(): ?Dimension
    {
        $dimension = $this->evaluate($this->dimension);

        return $dimension instanceof Dimension ? $dimension : null;
    }

    public function getUnit(): Unit|string|null
    {
        return self::unitOrNull($this->evaluate($this->unit));
    }

    public function getConvertTo(): Unit|string|null
    {
        return self::unitOrNull($this->evaluate($this->convertTo));
    }

    public function getInputLocale(): string
    {
        $locale = $this->evaluate($this->inputLocale);

        return is_string($locale) && $locale !== '' ? $locale : InputLocale::current();
    }

    public function getQuantityRule(): QuantityRule
    {
        $rule = QuantityRule::of($this->getDimension())->locale($this->getInputLocale());

        if (($unit = $this->getUnit()) !== null) {
            $rule->unit($unit);
        }

        $min = $this->evaluate($this->minQuantity);
        $max = $this->evaluate($this->maxQuantity);

        if ($min instanceof Quantity || is_string($min)) {
            $rule->min($min);
        }

        if ($max instanceof Quantity || is_string($max)) {
            $rule->max($max);
        }

        return $rule;
    }

    /**
     * @return array<StateCast>
     */
    public function getDefaultStateCasts(): array
    {
        return [
            ...parent::getDefaultStateCasts(),
            new QuantityStateCast(
                $this->getDimension(...),
                $this->getUnit(...),
                $this->getConvertTo(...),
                $this->getInputLocale(...),
            ),
        ];
    }

    private static function unitOrNull(mixed $unit): Unit|string|null
    {
        return $unit instanceof Unit || is_string($unit) ? $unit : null;
    }
}
