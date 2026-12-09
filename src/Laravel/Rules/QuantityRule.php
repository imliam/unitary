<?php

declare(strict_types=1);

namespace Unitary\Laravel\Rules;

use Brick\Math\BigNumber;
use Closure;
use Illuminate\Contracts\Validation\ValidationRule;
use Unitary\Dimension;
use Unitary\Exceptions\IncompatibleUnitsException;
use Unitary\Exceptions\InvalidArgumentException;
use Unitary\Exceptions\UnitaryException;
use Unitary\Laravel\Casts\Units;
use Unitary\Laravel\InputLocale;
use Unitary\Quantity;
use Unitary\Unit;
use Unitary\Unitary;

/**
 * Validates freeform quantity input:
 *
 *     (new QuantityRule(Dimension::Mass))->min('1 g')->max('30 kg')
 *     'weight' => 'quantity:mass,min:1g,max:30kg'
 *     'weight' => 'quantity:mass,max:1,000 kg'
 *
 * Bare numbers are rejected unless a default unit is given with unit().
 */
final class QuantityRule implements ValidationRule
{
    /**
     * @var ?\Unitary\Quantity<\Unitary\Unit>
     */
    private ?Quantity $min = null;

    /**
     * @var ?\Unitary\Quantity<\Unitary\Unit>
     */
    private ?Quantity $max = null;

    private Unit|string|null $unit = null;

    private ?string $locale = null;

    public function __construct(private readonly ?Dimension $dimension = null)
    {
    }

    public static function of(?Dimension $dimension = null): self
    {
        return new self($dimension);
    }

    /**
     * Builds a rule from string rule parameters: a dimension name, plus any of
     * "min:<quantity>", "max:<quantity>" and "unit:<unit for bare numbers>".
     *
     * Laravel splits rule parameters on commas, so a limit written with
     * thousands separators ("max:1,000 kg") arrives as "max:1" and "000 kg";
     * those pieces are joined back together.
     *
     * @param  array<array-key, string>  $parameters
     */
    public static function fromParameters(array $parameters): self
    {
        $dimension = null;
        $options = [];
        $last = null;

        foreach ($parameters as $parameter) {
            $parameter = trim($parameter);

            if ($last !== null && preg_match('/\d$/', $options[$last]) && preg_match('/^\d{3}(?!\d)/', $parameter)) {
                $options[$last] .= ','.$parameter;
            } elseif (str_contains($parameter, ':')) {
                [$option, $argument] = explode(':', $parameter, 2);
                $last = strtolower(trim($option));
                $options[$last] = trim($argument);
            } elseif ($parameter !== '') {
                $dimension = Units::dimension($parameter);
                $last = null;
            }
        }

        $rule = new self($dimension);

        if (isset($options['unit'])) {
            $rule->unit($options['unit']);
        }

        if (isset($options['min'])) {
            $rule->min($options['min']);
        }

        if (isset($options['max'])) {
            $rule->max($options['max']);
        }

        return $rule;
    }

    /**
     * @param  \Unitary\Quantity<\Unitary\Unit>|string  $min
     *
     * @throws InvalidArgumentException when the limit isn't a quantity of the rule's dimension
     */
    public function min(Quantity|string $min): self
    {
        $this->min = $this->limit($min, 'minimum', $this->max);

        return $this;
    }

    /**
     * @param  \Unitary\Quantity<\Unitary\Unit>|string  $max
     *
     * @throws InvalidArgumentException when the limit isn't a quantity of the rule's dimension
     */
    public function max(Quantity|string $max): self
    {
        $this->max = $this->limit($max, 'maximum', $this->min);

        return $this;
    }

    /**
     * @param  \Unitary\Quantity<\Unitary\Unit>|string  $max
     * @param  \Unitary\Quantity<\Unitary\Unit>|string  $min
     */
    public function between(Quantity|string $min, Quantity|string $max): self
    {
        return $this->min($min)->max($max);
    }

    /**
     * The locale input is written in, like "de" for "1,5 kg" or "5 Fuß". Defaults to
     * config unitary.locale, else the app's locale. Use "en" to read input the English way.
     */
    public function locale(?string $locale): self
    {
        $this->locale = $locale;

        return $this;
    }

    /** The unit a bare number ("5") is interpreted in. */
    public function unit(Unit|string $unit): self
    {
        $this->unit = $unit;

        return $this;
    }

    public function validate(string $attribute, mixed $value, Closure $fail): void
    {
        $failure = $this->failure($value);

        if ($failure !== null) {
            $fail('unitary::validation.'.$failure[0])->translate($failure[1]);
        }
    }

    /**
     * The translation key (within unitary::validation) and replacements for why
     * the value fails, or null when it passes.
     *
     * @return array{string, array<string, string>}|null
     */
    public function failure(mixed $value): ?array
    {
        $quantity = $this->quantity($value, $this->locale ?? InputLocale::current());

        if ($quantity === null) {
            return ['quantity', []];
        }

        if ($this->dimension !== null && $quantity->dimension() !== $this->dimension) {
            return ['dimension', ['dimension' => $this->dimension->label()]];
        }

        // Without a rule dimension, input of another kind than the limits can't be compared.
        // Anything else (like a missing exchange rate for a currency limit) is a real error.
        try {
            if ($this->min !== null && $quantity->isLessThan($this->min)) {
                return ['min', ['min' => $this->min->toString()]];
            }

            if ($this->max !== null && $quantity->isGreaterThan($this->max)) {
                return ['max', ['max' => $this->max->toString()]];
            }
        } catch (IncompatibleUnitsException) {
            return ['dimension', ['dimension' => ($this->min ?? $this->max)?->dimension()->label() ?? 'quantity']];
        }

        return null;
    }

    /**
     * @param  \Unitary\Quantity<\Unitary\Unit>|string  $limit
     * @param  ?\Unitary\Quantity<\Unitary\Unit>  $other  the opposite limit, if set
     * @return \Unitary\Quantity<\Unitary\Unit>
     */
    private function limit(Quantity|string $limit, string $which, ?Quantity $other): Quantity
    {
        $text = is_string($limit) ? $limit : $limit->toString();
        $quantity = $this->quantity($limit) ?? throw new InvalidArgumentException("Invalid {$which} quantity \"{$text}\"");
        $expected = $this->dimension ?? $other?->dimension();

        if ($expected !== null && $quantity->dimension() !== $expected) {
            throw new InvalidArgumentException(sprintf(
                'The %s "%s" is a %s, but the rule expects a %s',
                $which,
                $text,
                $quantity->dimension()->label(),
                $expected->label(),
            ));
        }

        return $quantity;
    }

    /**
     * Limits are written in code, so they're read the English way. Input is read in $locale.
     *
     * @return ?\Unitary\Quantity<\Unitary\Unit>
     */
    private function quantity(mixed $value, string $locale = 'en'): ?Quantity
    {
        if ($value instanceof Quantity) {
            return $value;
        }

        if (! $value instanceof BigNumber && ! is_int($value) && ! is_float($value) && ! (is_string($value) && trim($value) !== '')) {
            return null;
        }

        try {
            return InputLocale::quantity($value, $this->dimension, $this->unit, $locale);
        } catch (UnitaryException) {
            return null;
        }
    }
}
