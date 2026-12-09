<?php

declare(strict_types=1);

namespace Unitary;

use Brick\Math\BigDecimal;
use Brick\Math\BigNumber;
use Brick\Math\BigRational;
use Brick\Math\Exception\MathException;
use Brick\Math\Exception\RoundingNecessaryException;
use Brick\Math\RoundingMode;
use Closure;
use DateTimeInterface;
use JsonSerializable;
use Stringable;
use Unitary\Currency\Currency;
use Unitary\Exceptions\ArithmeticException;
use Unitary\Exceptions\IncompatibleUnitsException;
use Unitary\Exceptions\InvalidArgumentException;
use Unitary\Exceptions\UnitaryException;
use Unitary\Formatting\UnitNames;
use Unitary\Parsing\LocalizedNumbers;
use Unitary\Parsing\NumberParser;
use Unitary\Preferences\UnitPreferences;
use Unitary\Support\Exact;
use Unitary\Support\Root;
use Unitary\Units\Ratio;
use Unitary\Units\Temperature;
use Unitary\Units\TemperatureDifference;

/**
 * An immutable amount of something in a given unit, e.g. 1000 miles or £23.
 *
 * Values are stored as exact rationals, so chains of conversions never lose
 * precision; rounding only happens when you ask for a decimal or a string.
 *
 * A quantity may also carry an absolute uncertainty (5.0 ± 0.1 m), which is
 * propagated linearly (worst case) through conversions and arithmetic, and
 * the number of significant figures it was written with.
 *
 * @template-covariant TUnit of Unit
 */
final readonly class Quantity implements JsonSerializable, Stringable
{
    /**
     * Significant digits used when the exact value has no short decimal form
     * (e.g. 1/3, or anything derived from π).
     */
    public const DEFAULT_PRECISION = 20;

    private BigRational $value;

    private ?BigRational $uncertainty;

    /**
     * @param  TUnit  $unit
     */
    public function __construct(
        BigNumber|int|float|string $value,
        private Unit $unit,
        private ?Converter $converter = null,
        BigNumber|int|float|string|null $uncertainty = null,
        private ?int $significantFigures = null,
    ) {
        $this->value = NumberParser::parse($value);
        $this->uncertainty = $uncertainty === null ? null : NumberParser::parse($uncertainty)->abs();
    }

    /**
     * @template TOf of Unit
     *
     * @param  TOf|string  $unit
     * @return ($unit is string ? self<Unit> : self<TOf>)
     */
    public static function of(BigNumber|int|float|string $value, Unit|string $unit): self
    {
        return Unitary::converter()->quantity($value, $unit);
    }

    /**
     * @return self<Unit>
     */
    public static function parse(string $input, ?string $locale = null): self
    {
        return Unitary::converter()->parseQuantity($input, locale: $locale);
    }

    /**
     * Rebuilds a quantity from jsonSerialize() output, as a JSON string or a decoded array.
     * The exact "fraction" is used when present, so non-terminating values round-trip exactly.
     *
     * @param  string|array<mixed>  $json
     * @return self<Unit>
     *
     * @throws InvalidArgumentException when the JSON isn't a quantity
     */
    public static function fromJson(string|array $json): self
    {
        if (is_string($json)) {
            try {
                $json = json_decode($json, true, 16, JSON_THROW_ON_ERROR);
            } catch (\JsonException $e) {
                throw new InvalidArgumentException('Unable to read a quantity from invalid JSON: '.$e->getMessage(), previous: $e);
            }

            if (! is_array($json)) {
                throw new InvalidArgumentException('A quantity in JSON must be an object with "value" and "unit" keys');
            }
        }

        $number = fn (string $key): int|float|string|null => match (true) {
            ! isset($json[$key]) => null,
            is_string($json[$key]) || is_int($json[$key]) || is_float($json[$key]) => $json[$key],
            default => throw new InvalidArgumentException(sprintf('The "%s" of a quantity in JSON must be a number', $key)),
        };

        $value = $number('fraction') ?? $number('value') ?? throw new InvalidArgumentException('A quantity in JSON needs a "value"');
        $unit = $json['unit'] ?? null;

        if (! is_string($unit)) {
            throw new InvalidArgumentException('A quantity in JSON needs a "unit"');
        }

        $converter = Unitary::converter();
        $dimension = is_string($json['dimension'] ?? null) ? Dimension::tryFrom($json['dimension']) : null;
        $unit = $unit === '' ? Ratio::One : $converter->units()->resolve($unit, $dimension);

        return new self($value, $unit, $converter, $number('uncertaintyFraction') ?? $number('uncertainty'));
    }

    /**
     * The total of several quantities, in the first one's unit. Takes quantities, or a
     * single iterable of them: Quantity::sum($a, $b) or Quantity::sum($collection).
     *
     * Each one is added with plus(), so with temperatures, every one after the first is
     * read as a change: sum(20 °C, 5 °C) is 25 °C.
     *
     * @param  self<Unit>|iterable<self<Unit>>  ...$quantities
     * @return self<Unit>
     *
     * @throws InvalidArgumentException when there are no quantities
     */
    public static function sum(self|iterable ...$quantities): self
    {
        $quantities = self::collect($quantities, 'sum');
        $total = array_shift($quantities);

        foreach ($quantities as $quantity) {
            $total = $total->plus($quantity);
        }

        return $total;
    }

    /**
     * The mean of several quantities, in the first one's unit. Unlike sum(), temperatures
     * are averaged as readings: the average of 20 °C and 50 °F is 15 °C.
     *
     * @param  self<Unit>|iterable<self<Unit>>  ...$quantities
     * @return self<Unit>
     *
     * @throws InvalidArgumentException when there are no quantities
     */
    public static function average(self|iterable ...$quantities): self
    {
        $quantities = self::collect($quantities, 'average');
        $first = array_shift($quantities);
        $total = $first;

        foreach ($quantities as $quantity) {
            $total = $total->plus($quantity->to($first->unit));
        }

        return $total->dividedBy(count($quantities) + 1);
    }

    /**
     * The smallest of several quantities, as given (not converted). Ties go to the first.
     *
     * @param  self<Unit>|iterable<self<Unit>>  ...$quantities
     * @return self<Unit>
     *
     * @throws InvalidArgumentException when there are no quantities
     */
    public static function min(self|iterable ...$quantities): self
    {
        $quantities = self::collect($quantities, 'min');
        $min = array_shift($quantities);

        foreach ($quantities as $quantity) {
            $min = $quantity->isLessThan($min) ? $quantity : $min;
        }

        return $min;
    }

    /**
     * The largest of several quantities, as given (not converted). Ties go to the first.
     *
     * @param  self<Unit>|iterable<self<Unit>>  ...$quantities
     * @return self<Unit>
     *
     * @throws InvalidArgumentException when there are no quantities
     */
    public static function max(self|iterable ...$quantities): self
    {
        $quantities = self::collect($quantities, 'max');
        $max = array_shift($quantities);

        foreach ($quantities as $quantity) {
            $max = $quantity->isGreaterThan($max) ? $quantity : $max;
        }

        return $max;
    }

    /**
     * @return TUnit
     */
    public function unit(): Unit
    {
        return $this->unit;
    }

    public function dimension(): Dimension
    {
        return $this->unit->dimension();
    }

    /** The unit's full name, e.g. "kilometer", "Pound sterling", "kilometer per hour". */
    public function unitName(): string
    {
        return $this->unit->name();
    }

    /** The exact value. */
    public function value(): BigRational
    {
        return $this->value;
    }

    /** The absolute uncertainty in this quantity's unit, if known. */
    public function uncertainty(): ?BigRational
    {
        return $this->uncertainty;
    }

    /** The number of significant figures the value was written with, if known. */
    public function significantFigures(): ?int
    {
        return $this->significantFigures;
    }

    /**
     * @param  BigNumber|int|float|string|self<Unit>|null  $uncertainty
     * @return self<TUnit>
     */
    public function withUncertainty(BigNumber|int|float|string|self|null $uncertainty): self
    {
        $uncertainty = $uncertainty instanceof self ? $uncertainty->to($this->unit)->value : $uncertainty;

        return new self($this->value, $this->unit, $this->converter, $uncertainty, $this->significantFigures);
    }

    /**
     * @return self<TUnit>
     */
    public function withSignificantFigures(?int $significantFigures): self
    {
        if ($significantFigures !== null && $significantFigures < 1) {
            throw new InvalidArgumentException('Significant figures must be at least 1');
        }

        return new self($this->value, $this->unit, $this->converter, $this->uncertainty, $significantFigures);
    }

    /**
     * Rounds the value to the given (or tracked) number of significant figures.
     *
     * @return self<TUnit>
     */
    public function roundToSignificantFigures(?int $significantFigures = null): self
    {
        $significantFigures ??= $this->significantFigures ?? self::DEFAULT_PRECISION;
        $rounded = $this->value->isZero() ? $this->value : $this->value->toScale(max(0, $significantFigures - 1 - $this->exponent()), RoundingMode::HalfUp)->toBigRational();

        return new self($rounded, $this->unit, $this->converter, $this->uncertainty, $significantFigures);
    }

    /**
     * The value as a decimal. With no scale, the exact value is returned when it
     * terminates within DEFAULT_PRECISION decimal places; otherwise it's rounded
     * to DEFAULT_PRECISION significant digits.
     *
     * @param  non-negative-int|null  $scale
     */
    public function toDecimal(?int $scale = null, RoundingMode $roundingMode = RoundingMode::HalfUp): BigDecimal
    {
        if ($scale !== null) {
            return $this->value->toScale($scale, $roundingMode);
        }

        try {
            $exact = $this->value->toBigDecimal();

            if ($exact->getScale() <= self::DEFAULT_PRECISION) {
                return $exact;
            }
        } catch (RoundingNecessaryException) {
        }

        $scale = $this->value->isZero() ? 0 : max(0, self::DEFAULT_PRECISION - 1 - $this->exponent());

        return $this->value->toScale($scale, $roundingMode)->strippedOfTrailingZeros();
    }

    public function toFloat(): float
    {
        return $this->value->toFloat();
    }

    /**
     * Converts to another unit of the same dimension. Currencies can be
     * converted at a historical date when the provider supports it.
     *
     * @template TTo of Unit
     *
     * @param  TTo|string  $unit
     * @return ($unit is string ? self<Unit> : self<TTo>)
     */
    public function to(Unit|string $unit, ?DateTimeInterface $at = null): self
    {
        return $this->converter()->convertQuantity($this, $unit, $at);
    }

    /**
     * Converts to the coherent SI unit for this dimension: J/s → W,
     * m⋅ft → m², km/h → m/s, m/ft → 1.
     *
     * @return self<Unit>
     */
    public function simplify(): self
    {
        return $this->to($this->converter()->units()->coherent($this->unit));
    }

    /**
     * @return self<TUnit>
     */
    public function withConverter(Converter $converter): self
    {
        return new self($this->value, $this->unit, $converter, $this->uncertainty, $this->significantFigures);
    }

    /**
     * Applies a conversion function, carrying uncertainty through it.
     *
     * @internal
     *
     * @template TTo of Unit
     *
     * @param  Closure(BigRational): BigRational  $conversion
     * @param  TTo  $unit
     * @return self<TTo>
     */
    public function mapped(Closure $conversion, Unit $unit, Converter $converter): self
    {
        $value = ArithmeticException::guard(fn () => $conversion($this->value));
        $uncertainty = null;

        if ($this->uncertainty !== null) {
            // Non-linear conversions (mpg ↔ L/100km, dB) stretch one side more than the
            // other, so take the wider of the two.
            foreach ([$this->value->plus($this->uncertainty), $this->value->minus($this->uncertainty)] as $edge) {
                try {
                    $spread = $conversion($edge)->minus($value)->abs();
                } catch (UnitaryException|MathException|\InvalidArgumentException) {
                    continue;
                }

                $uncertainty = $uncertainty === null || $spread->isGreaterThan($uncertainty) ? $spread : $uncertainty;
            }
        }

        return new self($value, $unit, $converter, $uncertainty, $this->significantFigures);
    }

    /**
     * Adding to a temperature treats the other side as a change: 20 °C + 5 °F
     * is 20 °C warmed by 5 Fahrenheit degrees, 22.78 °C. A difference plus a
     * temperature is a temperature (the PHPStan extension knows this).
     *
     * @param  self<Unit>|BigNumber|int|float|string  $that
     * @return self<TUnit>
     */
    public function plus(self|BigNumber|int|float|string $that): self
    {
        $that = $this->coerce($that);

        // A difference plus a temperature is that temperature, shifted.
        if ($this->unit instanceof TemperatureDifference && $that instanceof self && $that->unit instanceof Temperature) {
            return $that->plus($this); // @phpstan-ignore return.type (the extension types this as the temperature)
        }

        [$value, $uncertainty] = $this->operand($that, asChange: true);

        return $this->derive($this->value->plus($value), $this->unit, self::addUncertainties($this->uncertainty, $uncertainty), $that);
    }

    /**
     * Subtracting one temperature from another gives the change between them:
     * 30 °C − 10 °C = 20 Δ°C, which is 36 Δ°F rather than 68 °F (the PHPStan
     * extension knows this).
     *
     * @param  self<Unit>|BigNumber|int|float|string  $that
     * @return self<TUnit>
     */
    public function minus(self|BigNumber|int|float|string $that): self
    {
        $that = $this->coerce($that);

        if ($this->unit instanceof TemperatureDifference && $that instanceof self && $that->unit instanceof Temperature) {
            throw IncompatibleUnitsException::between($that->unit, $this->unit);
        }

        $difference = $this->unit instanceof Temperature && $that instanceof self && $that->unit instanceof Temperature;
        [$value, $uncertainty] = $this->operand($that, asChange: ! $difference);
        $unit = $difference ? $this->unit->difference() : $this->unit;

        return $this->derive($this->value->minus($value), $unit, self::addUncertainties($this->uncertainty, $uncertainty), $that); // @phpstan-ignore return.type (the extension types temperature − temperature as a difference)
    }

    /**
     * Multiplies by a number, or by another quantity to get a derived quantity:
     * 3 m × 4 m = 12 m², $120/h × 42 h = $5,040.
     *
     * @param  self<Unit>|BigNumber|int|float|string  $that
     * @return ($that is self<Unit> ? self<Unit> : self<TUnit>)
     */
    public function multipliedBy(self|BigNumber|int|float|string $that): self
    {
        $that = $this->coerce($that);

        if (! $that instanceof self) {
            $factor = NumberParser::parse($that);

            return $this->derive($this->value->multipliedBy($factor), $this->unit, $this->uncertainty?->multipliedBy($factor->abs()));
        }

        [$value, $unit, $scale] = $this->combine($that, 1);

        // First-order propagation: δ(ab) = |b|δa + |a|δb.
        $uncertainty = self::addUncertainties(
            $this->uncertainty?->multipliedBy($that->value->abs()),
            $that->uncertainty?->multipliedBy($this->value->abs()),
        )?->multipliedBy($scale);

        return $this->derive($value, $unit, $uncertainty, $that);
    }

    /**
     * Divides by a number, or by another quantity: 90 km ÷ 3 h = 30 km/h.
     *
     * @param  self<Unit>|BigNumber|int|float|string  $that
     * @return ($that is self<Unit> ? self<Unit> : self<TUnit>)
     */
    public function dividedBy(self|BigNumber|int|float|string $that): self
    {
        $that = $this->coerce($that);

        if (! $that instanceof self) {
            $divisor = NumberParser::parse($that);

            if ($divisor->isZero()) {
                throw ArithmeticException::divisionByZero();
            }

            return $this->derive($this->value->dividedBy($divisor), $this->unit, $this->uncertainty?->dividedBy($divisor->abs()));
        }

        if ($that->value->isZero()) {
            throw ArithmeticException::divisionByZero();
        }

        [$value, $unit, $scale] = $this->combine($that, -1);

        // δ(a/b) = δa/|b| + |a|δb/b².
        $uncertainty = self::addUncertainties(
            $this->uncertainty?->dividedBy($that->value->abs()),
            $that->uncertainty?->multipliedBy($this->value->abs())->dividedBy($that->value->power(2)),
        )?->multipliedBy($scale);

        return $this->derive($value, $unit, $uncertainty, $that);
    }

    /**
     * @return self<Unit>
     */
    public function power(int $exponent): self
    {
        if ($exponent < 0 && $this->value->isZero()) {
            throw ArithmeticException::divisionByZero();
        }

        $unit = $this->converter()->units()->canonical(CompoundUnit::power($this->unit, $exponent));
        $value = Exact::power($this->value, $exponent);

        // δ(aⁿ) = |n|·|a|ⁿ⁻¹·δa.
        $uncertainty = $this->uncertainty === null || $this->value->isZero()
            ? $this->uncertainty
            : Exact::power($this->value->abs(), $exponent - 1)->multipliedBy(abs($exponent))->multipliedBy($this->uncertainty);

        return $this->derive($value, $unit, $uncertainty);
    }

    /**
     * @return self<TUnit>
     */
    public function negated(): self
    {
        return $this->derive($this->value->negated(), $this->unit, $this->uncertainty);
    }

    /**
     * @return self<TUnit>
     */
    public function abs(): self
    {
        return $this->derive($this->value->abs(), $this->unit, $this->uncertainty);
    }

    /**
     * Rounds the value to a number of decimal places, keeping the unit. Negative
     * places round to tens, hundreds and so on: 1234 m rounded to -2 is 1200 m.
     *
     * @return self<TUnit>
     *
     * @throws ArithmeticException with RoundingMode::Unnecessary when rounding is necessary
     */
    public function round(int $decimals = 0, RoundingMode $mode = RoundingMode::HalfUp): self
    {
        if (abs($decimals) > Exact::MAX_DIGITS) {
            throw ArithmeticException::tooLarge('number of decimal places');
        }

        $value = ArithmeticException::guard(function () use ($decimals, $mode): BigRational {
            if ($decimals >= 0) {
                return $this->value->toScale($decimals, $mode)->toBigRational();
            }

            $step = Exact::power(BigRational::ten(), -$decimals);

            return $this->value->dividedBy($step)->toScale(0, $mode)->toBigRational()->multipliedBy($step);
        });

        return $this->derive($value, $this->unit, $this->uncertainty);
    }

    /**
     * Rounds the value down (towards negative infinity) to a number of decimal places.
     *
     * @return self<TUnit>
     */
    public function floor(int $decimals = 0): self
    {
        return $this->round($decimals, RoundingMode::Floor);
    }

    /**
     * Rounds the value up (towards positive infinity) to a number of decimal places.
     *
     * @return self<TUnit>
     */
    public function ceil(int $decimals = 0): self
    {
        return $this->round($decimals, RoundingMode::Ceiling);
    }

    /**
     * The square root: 9 m² → 3 m, 4 ha → 200 m.
     *
     * @see self::root()
     *
     * @return self<Unit>
     */
    public function sqrt(): self
    {
        return $this->root(2);
    }

    /**
     * The nth root. Each power in the unit is divided by n (m²/s² → m/s, km³ → km), going
     * through SI units where needed (ha → m, L → m for a cube root). The value is exact
     * for perfect powers (√(9/4) = 3/2) and otherwise has DEFAULT_PRECISION significant digits.
     *
     * @return self<Unit>
     *
     * @throws InvalidArgumentException when n is less than 1
     * @throws IncompatibleUnitsException when no unit has this one as its nth power (√m, √°C)
     * @throws ArithmeticException for an even root of a negative value
     */
    public function root(int $n): self
    {
        if ($n < 1) {
            throw new InvalidArgumentException('A root must be a whole number of at least 1');
        }

        [$unit, $via] = Root::unit($this->unit, $n, $this->converter()->units());
        $quantity = $via === $this->unit ? $this : $this->to($via);
        $value = Root::of($quantity->value, $n, self::DEFAULT_PRECISION);
        $uncertainty = $quantity->uncertainty;

        if ($uncertainty !== null) {
            // δ(a^(1/n)) = δa / (n·|a|^(1−1/n)) = δa·|r| / (n·|a|). At zero, the worst case is ⁿ√δa.
            $uncertainty = $quantity->value->isZero()
                ? Root::of($uncertainty, $n, self::DEFAULT_PRECISION)
                : $uncertainty->multipliedBy($value->abs())->dividedBy($quantity->value->abs()->multipliedBy($n));
        }

        return $this->derive($value, $unit, $uncertainty);
    }

    /**
     * Compares against another quantity (converted into this unit) or a plain number.
     *
     * @param  self<Unit>|BigNumber|int|float|string  $that
     */
    public function compareTo(self|BigNumber|int|float|string $that): int
    {
        $that = $this->coerce($that);

        return $this->value->compareTo($this->operand($that)[0]);
    }

    /**
     * Whether the values are equal, or within an absolute tolerance of each other. The
     * tolerance may be a quantity, or a number in this quantity's unit; a temperature
     * tolerance is a change, so 1 °F means within 1 Fahrenheit degree.
     *
     * @param  self<Unit>|BigNumber|int|float|string  $that
     * @param  self<Unit>|BigNumber|int|float|string|null  $tolerance
     *
     * @throws InvalidArgumentException when the tolerance is negative
     */
    public function isEqualTo(self|BigNumber|int|float|string $that, self|BigNumber|int|float|string|null $tolerance = null): bool
    {
        if ($tolerance === null) {
            return $this->compareTo($that) === 0;
        }

        $tolerance = $this->operand($tolerance, asChange: true)[0];

        if ($tolerance->isNegative()) {
            throw new InvalidArgumentException('A tolerance cannot be negative');
        }

        return $this->value->minus($this->operand($that)[0])->abs()->isLessThanOrEqualTo($tolerance);
    }

    /**
     * Whether the value lies between two others, including them unless $inclusive is false.
     *
     * @param  self<Unit>|BigNumber|int|float|string  $min
     * @param  self<Unit>|BigNumber|int|float|string  $max
     */
    public function isBetween(self|BigNumber|int|float|string $min, self|BigNumber|int|float|string $max, bool $inclusive = true): bool
    {
        return $inclusive
            ? $this->compareTo($min) >= 0 && $this->compareTo($max) <= 0
            : $this->compareTo($min) > 0 && $this->compareTo($max) < 0;
    }

    /**
     * Whether to() would work for this unit. Never throws and never touches the network:
     * unknown units are false, and other currencies are true when exchange rates are set up.
     */
    public function canConvertTo(Unit|string $unit): bool
    {
        try {
            $registry = $this->converter()->units();
            $target = $registry->tryResolve($unit, $this->unit->dimension());

            if ($target === null) {
                return false;
            }

            $target = $registry->canonical($target);

            if ($this->unit instanceof TemperatureDifference && $target instanceof Temperature) {
                $target = $target->difference();
            }

            if ($target === $this->unit) {
                return true;
            }

            if (! Converter::compatible($this->unit, $target)) {
                return false;
            }

            $from = self::currencyOf($this->unit);
            $to = self::currencyOf($target);

            return $from === null || $to === null || $from === $to || $this->converter()->exchangeRates() !== null;
        } catch (UnitaryException|MathException) {
            return false;
        }
    }

    /**
     * @throws IncompatibleUnitsException when a compound mixes currencies
     */
    private static function currencyOf(Unit $unit): ?Currency
    {
        return match (true) {
            $unit instanceof Currency => $unit,
            $unit instanceof CompoundUnit => $unit->currency()[0] ?? null,
            default => null,
        };
    }

    /**
     * @param  self<Unit>|BigNumber|int|float|string  $that
     */
    public function isGreaterThan(self|BigNumber|int|float|string $that): bool
    {
        return $this->compareTo($that) > 0;
    }

    /**
     * @param  self<Unit>|BigNumber|int|float|string  $that
     */
    public function isGreaterThanOrEqualTo(self|BigNumber|int|float|string $that): bool
    {
        return $this->compareTo($that) >= 0;
    }

    /**
     * @param  self<Unit>|BigNumber|int|float|string  $that
     */
    public function isLessThan(self|BigNumber|int|float|string $that): bool
    {
        return $this->compareTo($that) < 0;
    }

    /**
     * @param  self<Unit>|BigNumber|int|float|string  $that
     */
    public function isLessThanOrEqualTo(self|BigNumber|int|float|string $that): bool
    {
        return $this->compareTo($that) <= 0;
    }

    /**
     * @param  self<Unit>|BigNumber|int|float|string  $that
     * @param  self<Unit>|BigNumber|int|float|string|null  $tolerance
     */
    public function isNotEqualTo(self|BigNumber|int|float|string $that, self|BigNumber|int|float|string|null $tolerance = null): bool
    {
        return ! $this->isEqualTo($that, $tolerance);
    }

    /**
     * Short for isEqualTo(), as in Carbon.
     *
     * @param  self<Unit>|BigNumber|int|float|string  $that
     * @param  self<Unit>|BigNumber|int|float|string|null  $tolerance
     */
    public function eq(self|BigNumber|int|float|string $that, self|BigNumber|int|float|string|null $tolerance = null): bool
    {
        return $this->isEqualTo($that, $tolerance);
    }

    /**
     * Short for isNotEqualTo(), as in Carbon.
     *
     * @param  self<Unit>|BigNumber|int|float|string  $that
     * @param  self<Unit>|BigNumber|int|float|string|null  $tolerance
     */
    public function ne(self|BigNumber|int|float|string $that, self|BigNumber|int|float|string|null $tolerance = null): bool
    {
        return $this->isNotEqualTo($that, $tolerance);
    }

    /**
     * Short for isGreaterThan(), as in Carbon.
     *
     * @param  self<Unit>|BigNumber|int|float|string  $that
     */
    public function gt(self|BigNumber|int|float|string $that): bool
    {
        return $this->isGreaterThan($that);
    }

    /**
     * Short for isGreaterThanOrEqualTo(), as in Carbon.
     *
     * @param  self<Unit>|BigNumber|int|float|string  $that
     */
    public function gte(self|BigNumber|int|float|string $that): bool
    {
        return $this->isGreaterThanOrEqualTo($that);
    }

    /**
     * Short for isLessThan(), as in Carbon.
     *
     * @param  self<Unit>|BigNumber|int|float|string  $that
     */
    public function lt(self|BigNumber|int|float|string $that): bool
    {
        return $this->isLessThan($that);
    }

    /**
     * Short for isLessThanOrEqualTo(), as in Carbon.
     *
     * @param  self<Unit>|BigNumber|int|float|string  $that
     */
    public function lte(self|BigNumber|int|float|string $that): bool
    {
        return $this->isLessThanOrEqualTo($that);
    }

    public function isZero(): bool
    {
        return $this->value->isZero();
    }

    public function isNegative(): bool
    {
        return $this->value->isNegative();
    }

    public function isPositive(): bool
    {
        return $this->value->isPositive();
    }

    /**
     * Splits into whole parts of descending units, e.g. 1.83 m → 6 ft 0.05 in.
     * Without units, sensible defaults are used for length, mass, time and volume.
     */
    public function breakdown(Unit|string ...$units): Breakdown
    {
        return Breakdown::of($this, ...$units);
    }

    /**
     * Picks the most readable unit, e.g. 0.00002 m → 20 µm, 90000 s → 1.0416 d.
     * Stays within the current unit's system unless one is given.
     *
     * @return self<Unit>
     */
    public function humanize(?UnitSystem $system = null): self
    {
        return Humanizer::humanize($this, $system);
    }

    /**
     * The unit a region uses for this kind of value, from CLDR: 80 km for
     * "en-GB" on the road is 49.71 mi, and for "sv-SE" it's 8 mil. Mixed units
     * like feet and inches come back as a Breakdown.
     *
     * @param  string  $locale  a locale ("en-GB") or region ("GB")
     * @param  string  $usage  "road", "person-height", "weather"... (see UnitPreferences::usages())
     * @return self<Unit>|Breakdown
     */
    public function forLocale(string $locale, string $usage = 'default'): self|Breakdown
    {
        return UnitPreferences::apply($this, $locale, $usage);
    }

    /** @return self<Unit> */
    public function toMetric(): self
    {
        return Humanizer::humanize($this, UnitSystem::Metric);
    }

    /** @return self<Unit> */
    public function toImperial(): self
    {
        return Humanizer::humanize($this, UnitSystem::Imperial);
    }

    /** @return self<Unit> */
    public function toUsCustomary(): self
    {
        return Humanizer::humanize($this, UnitSystem::UsCustomary);
    }

    /**
     * Human-friendly output with thousands separators, e.g. "1,609.344 m" or "£23.00".
     * Currencies default to their minor units and display symbol.
     *
     * With a locale ("de", "fr_FR") the separators come from ext-intl's
     * NumberFormatter: "1.609,344 m". Only its symbols are used, so values stay
     * exact. Explicit separators override the locale.
     *
     * With a $display (narrow, short or long), the unit is written the way CLDR
     * writes it in that locale: "2″", "2 in", "2 inches", or "2 pouces" in
     * French. Without one, the unit is Unitary's symbol, whatever the locale.
     *
     * @param  non-negative-int|null  $decimals
     */
    public function format(
        ?int $decimals = null,
        ?string $decimalPoint = null,
        ?string $thousandsSeparator = null,
        bool $withUnit = true,
        ?string $locale = null,
        UnitDisplay|string|null $display = null,
    ): string {
        [$localeDecimalPoint, $localeThousandsSeparator] = self::separators($locale);
        $decimalPoint ??= $localeDecimalPoint;
        $thousandsSeparator ??= $localeThousandsSeparator;
        $currency = $this->unit instanceof Currency ? $this->unit : null;
        $decimals ??= $currency?->minorUnits();
        $decimal = $this->toDecimal($decimals);
        $number = self::group($decimal, $decimalPoint, $thousandsSeparator);

        if ($this->uncertainty !== null) {
            $number .= ' ± '.self::group($this->uncertainty->toScale($decimals ?? $this->uncertaintyScale(), RoundingMode::HalfUp), $decimalPoint, $thousandsSeparator);
        }

        if (! $withUnit) {
            return $number;
        }

        if ($display !== null) {
            $display = is_string($display) ? UnitDisplay::from($display) : $display;

            return UnitNames::join($number, $decimal->toBigRational(), $decimal->getScale(), $this->unit, $display, $locale);
        }

        if ($currency !== null && $this->uncertainty === null) {
            // With a locale, the symbol goes where that locale puts it: "£23.00" in en, "23,00 £" in de.
            if ($locale !== null && ($affixes = self::currencyAffixes($locale, $currency, $decimal->isNegative())) !== null) {
                return $affixes[0].ltrim($number, '-').$affixes[1];
            }

            $symbol = $currency->displaySymbol();

            // "£23.00", "-US$5.00" but "23.00 zł", "23.00 CHF".
            if (preg_match('/^\P{L}|\$$/u', $symbol)) {
                return str_starts_with($number, '-') ? '-'.$symbol.substr($number, 1) : $symbol.$number;
            }

            return "{$number} {$symbol}";
        }

        return $this->joinUnit($number);
    }

    /**
     * The value to a number of significant figures (the tracked count by default), e.g. "2.50 kg".
     */
    public function toPrecision(?int $significantFigures = null, bool $withUnit = true): string
    {
        $significantFigures ??= $this->significantFigures ?? self::DEFAULT_PRECISION;
        $scale = $this->value->isZero() ? max(0, $significantFigures - 1) : max(0, $significantFigures - 1 - $this->exponent());
        $number = (string) $this->value->toScale($scale, RoundingMode::HalfUp);

        return $withUnit ? $this->joinUnit($number) : $number;
    }

    /**
     * Scientific notation for very large or very small values, e.g. "1.609344e+15 nm".
     */
    public function toScientific(int $significantDigits = 10, bool $withUnit = true): string
    {
        $significantDigits = max(1, $significantDigits);

        if ($this->value->isZero()) {
            $number = '0';
        } else {
            $exponent = $this->exponent();
            $mantissa = $this->value->abs()->dividedBy(Exact::power(BigRational::ten(), $exponent))
                ->toScale($significantDigits - 1, RoundingMode::HalfUp);

            if ($mantissa->isGreaterThanOrEqualTo(10)) {
                $exponent++;
                $mantissa = $mantissa->dividedBy(10, $significantDigits - 1, RoundingMode::HalfUp);
            }

            $number = ($this->value->isNegative() ? '-' : '')
                .$mantissa->strippedOfTrailingZeros()
                .'e'.($exponent < 0 ? '-' : '+').abs($exponent);
        }

        return $withUnit ? $this->joinUnit($number) : $number;
    }

    /**
     * A plain, parseable representation, e.g. "1609.344 m", "23 GBP" or
     * "5.00 ± 0.10 m" (uncertainty to two significant figures).
     */
    public function toString(): string
    {
        if ($this->uncertainty !== null) {
            $scale = $this->uncertaintyScale();

            return $this->joinUnit($this->value->toScale($scale, RoundingMode::HalfUp).' ± '.$this->uncertainty->toScale($scale, RoundingMode::HalfUp));
        }

        return $this->joinUnit((string) $this->toDecimal());
    }

    public function __toString(): string
    {
        return $this->toString();
    }

    /**
     * The quantity as a JSON string, which fromJson() reads back exactly.
     * Takes json_encode()'s flags, like Laravel's toJson().
     */
    public function toJson(int $flags = 0): string
    {
        return json_encode($this, $flags | JSON_THROW_ON_ERROR);
    }

    /**
     * A value that doesn't terminate within DEFAULT_PRECISION digits also gets its exact
     * "fraction" (and "uncertaintyFraction" likewise), so fromJson() can restore it exactly.
     *
     * @return array{value: string, unit: string, unitName: string, dimension: string, fraction?: string, uncertainty?: string, uncertaintyFraction?: string}
     */
    public function jsonSerialize(): array
    {
        $decimal = $this->toDecimal();
        $json = [
            'value' => (string) $decimal,
            'unit' => $this->unit->symbol(),
            'unitName' => $this->unit->name(),
            'dimension' => $this->unit->dimension()->value,
        ];

        if (! $decimal->toBigRational()->isEqualTo($this->value)) {
            $json['fraction'] = (string) $this->value;
        }

        if ($this->uncertainty !== null) {
            $uncertainty = (new self($this->uncertainty, $this->unit))->toDecimal();
            $json['uncertainty'] = (string) $uncertainty;

            if (! $uncertainty->toBigRational()->isEqualTo($this->uncertainty)) {
                $json['uncertaintyFraction'] = (string) $this->uncertainty;
            }
        }

        return $json;
    }

    /** floor(log10(|value|)) for a non-zero value. */
    private function exponent(?BigRational $of = null): int
    {
        $absolute = ($of ?? $this->value)->abs();
        $exponent = strlen((string) $absolute->getNumerator()) - strlen((string) $absolute->getDenominator());

        return $absolute->isLessThan(Exact::power(BigRational::ten(), $exponent)) ? $exponent - 1 : $exponent;
    }

    /**
     * Decimal places that show the uncertainty to two significant figures.
     *
     * @return non-negative-int
     */
    private function uncertaintyScale(): int
    {
        if ($this->uncertainty === null || $this->uncertainty->isZero()) {
            return 0;
        }

        return max(0, 1 - $this->exponent($this->uncertainty));
    }

    private function joinUnit(string $number): string
    {
        $symbol = $this->unit->symbol();

        if ($symbol === '') {
            return $number;
        }

        // Degree-style symbols hug the number: 90°, 5′, 11″, 50%.
        return preg_match('/^[°′″\'"%‰]$/u', $symbol) ? $number.$symbol : "{$number} {$symbol}";
    }

    /**
     * @return array{string, string} decimal point and thousands separator
     */
    private static function separators(?string $locale): array
    {
        if ($locale === null || ! class_exists(\NumberFormatter::class)) {
            return ['.', ','];
        }

        /** @var array<string, array{string, string}> $cache */
        static $cache = [];

        if (isset($cache[$locale])) {
            return $cache[$locale];
        }

        if (! LocalizedNumbers::isKnownLocale($locale)) {
            throw new InvalidArgumentException(sprintf('"%s" is not a valid locale', $locale));
        }

        try {
            $formatter = new \NumberFormatter($locale, \NumberFormatter::DECIMAL);
        } catch (\ValueError $e) {
            throw new InvalidArgumentException(sprintf('"%s" is not a valid locale', $locale), previous: $e);
        }

        return $cache[$locale] = [
            $formatter->getSymbol(\NumberFormatter::DECIMAL_SEPARATOR_SYMBOL),
            $formatter->getSymbol(\NumberFormatter::GROUPING_SEPARATOR_SYMBOL),
        ];
    }

    /**
     * What a locale writes before and after a currency amount, sign included:
     * ["-£", ""] in en, ["-", " £"] in de, ["£ -", ""] in nl.
     *
     * @return array{string, string}|null
     */
    private static function currencyAffixes(string $locale, Currency $currency, bool $negative): ?array
    {
        if (! class_exists(\NumberFormatter::class)) {
            return null;
        }

        /** @var array<string, array{string, string}|null> $cache */
        static $cache = [];

        return $cache[$locale.'|'.$currency->value.'|'.($negative ? '-' : '+')] ??= (static function () use ($locale, $currency, $negative): ?array {
            if (! LocalizedNumbers::isKnownLocale($locale)) {
                return null;
            }

            try {
                $formatted = (new \NumberFormatter($locale, \NumberFormatter::CURRENCY))->formatCurrency($negative ? -1 : 1, $currency->value);
            } catch (\ValueError) {
                return null;
            }

            return is_string($formatted) && preg_match('/^(\D*)\p{Nd}(?:.*\p{Nd})?(\D*)$/u', $formatted, $matches)
                ? [$matches[1], $matches[2]]
                : null;
        })();
    }

    private static function group(BigDecimal $decimal, string $decimalPoint, string $thousandsSeparator): string
    {
        [$whole, $fraction] = array_pad(explode('.', $decimal->abs()->toString(), 2), 2, '');

        return ($decimal->isNegative() ? '-' : '')
            .preg_replace('/\B(?=(\d{3})+(?!\d))/', $thousandsSeparator, $whole)
            .($fraction !== '' ? $decimalPoint.$fraction : '');
    }

    /**
     * @template TTo of Unit
     *
     * @param  TTo  $unit
     * @param  self<Unit>|BigNumber|int|float|string|null  $other
     * @return self<TTo>
     */
    private function derive(BigRational $value, Unit $unit, ?BigRational $uncertainty, self|BigNumber|int|float|string|null $other = null): self
    {
        $significantFigures = $this->significantFigures;

        if ($other instanceof self && $other->significantFigures !== null) {
            $significantFigures = min($significantFigures ?? PHP_INT_MAX, $other->significantFigures);
        }

        return new self($value, $unit, $this->converter, $uncertainty, $significantFigures);
    }

    /**
     * Multiplies (sign 1) or divides (sign −1) by another quantity, expanding
     * named units into parts and converting like dimensions into one unit so
     * they merge or cancel: m × ft → m², km/h × min → km.
     *
     * @param  self<Unit>  $that
     * @return array{BigRational, Unit, BigRational} the value, unit, and the scale applied by aligning units
     */
    private function combine(self $that, int $sign): array
    {
        $registry = $this->converter()->units();
        $factors = [];

        foreach ([[$this->unit, 1], [$that->unit, $sign]] as [$unit, $power]) {
            $expanded = $registry->expand($unit);

            foreach ($expanded instanceof CompoundUnit ? $expanded->factors : [['unit' => $expanded, 'power' => 1]] as $factor) {
                $factors[] = ['unit' => $factor['unit'], 'power' => $factor['power'] * $power];
            }
        }

        // Express every factor in the first unit of its dimension.
        $scale = BigRational::one();
        $chosen = [];

        foreach ($factors as $index => $factor) {
            $unit = $factor['unit'];

            if (! $unit instanceof MeasurementUnit || ! $unit->definition()->isLinear()) {
                continue;
            }

            $first = $chosen[$unit->dimension()->value] ??= $unit;

            if ($first !== $unit) {
                $ratio = CompoundUnit::coherentFactorOf($unit)->dividedBy(CompoundUnit::coherentFactorOf($first));
                $scale = $scale->multipliedBy(Exact::power($ratio, $factor['power']));
                $factors[$index]['unit'] = $first;
            }
        }

        $raw = $sign > 0 ? $this->value->multipliedBy($that->value) : $this->value->dividedBy($that->value);
        $unit = $registry->canonical(new CompoundUnit($factors));

        return [$raw->multipliedBy($scale), $unit, $scale->abs()];
    }

    /**
     * Reads a string that isn't a plain number as a quantity, so "5 m" may be
     * passed anywhere a Quantity can: ->plus('50 cm'), ->isBetween('1 m', '2 m').
     *
     * @param  self<Unit>|BigNumber|int|float|string  $that
     * @return self<Unit>|BigNumber|int|float|string
     */
    private function coerce(self|BigNumber|int|float|string $that): self|BigNumber|int|float|string
    {
        if (! is_string($that) || NumberParser::tryParse($that) !== null) {
            return $that;
        }

        return $this->converter()->parseQuantity($that, $this->unit->dimension());
    }

    /**
     * The other side of a sum, in this quantity's unit. With $asChange, a
     * temperature added to a temperature is read as a difference on its scale.
     *
     * @param  self<Unit>|BigNumber|int|float|string  $that
     * @return array{BigRational, ?BigRational}
     */
    private function operand(self|BigNumber|int|float|string $that, bool $asChange = false): array
    {
        $that = $this->coerce($that);

        if (! $that instanceof self) {
            return [NumberParser::parse($that), null];
        }

        if ($this->unit instanceof Temperature && ($asChange || $that->unit instanceof TemperatureDifference)) {
            $change = $that->unit instanceof Temperature
                ? new self($that->value, $that->unit->difference(), $this->converter, $that->uncertainty)
                : $that;
            $converted = $change->to($this->unit->difference());

            return [$converted->value, $converted->uncertainty];
        }

        $converted = $that->to($this->unit);

        return [$converted->value, $converted->uncertainty];
    }

    /**
     * The quantities passed to an aggregate, either directly or as one iterable.
     *
     * @param  array<self<Unit>|iterable<mixed>>  $arguments
     * @return non-empty-list<self<Unit>>
     *
     * @throws InvalidArgumentException
     */
    private static function collect(array $arguments, string $method): array
    {
        $arguments = array_values($arguments);
        $items = count($arguments) === 1 && ! $arguments[0] instanceof self ? $arguments[0] : $arguments;
        $quantities = [];

        foreach ($items as $item) {
            $quantities[] = $item instanceof self
                ? $item
                : throw new InvalidArgumentException(sprintf('Quantity::%s() only takes quantities, not %s', $method, get_debug_type($item)));
        }

        if ($quantities === []) {
            throw new InvalidArgumentException(sprintf('Quantity::%s() needs at least one quantity', $method));
        }

        return $quantities;
    }

    private static function addUncertainties(?BigRational $a, ?BigRational $b): ?BigRational
    {
        return $a === null ? $b : ($b === null ? $a : $a->plus($b));
    }

    /** The converter this quantity uses for conversions and unit lookups. */
    public function converter(): Converter
    {
        return $this->converter ?? Unitary::converter();
    }
}
