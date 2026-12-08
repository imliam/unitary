<?php

declare(strict_types=1);

namespace Unitary\Support;

use Brick\Math\BigInteger;
use Brick\Math\BigRational;
use Brick\Math\RoundingMode;
use Unitary\Algebra\DimensionVector;
use Unitary\Algebra\Superscript;
use Unitary\CompoundUnit;
use Unitary\Converter;
use Unitary\Dimension;
use Unitary\Exceptions\ArithmeticException;
use Unitary\Exceptions\IncompatibleUnitsException;
use Unitary\MeasurementUnit;
use Unitary\Unit;
use Unitary\UnitRegistry;
use Unitary\Units\Ratio;

/**
 * nth roots of values and units, for Quantity::sqrt() and Quantity::root().
 *
 * @internal
 */
final class Root
{
    /**
     * The nth root of a value: exact when the value is a perfect nth power (√(9/4) = 3/2),
     * otherwise rounded to $precision significant digits.
     *
     * @param  positive-int  $n
     *
     * @throws ArithmeticException for an even root of a negative number, or a result too precise to work out
     */
    public static function of(BigRational $value, int $n, int $precision): BigRational
    {
        if ($n === 1 || $value->isZero()) {
            return $value;
        }

        if ($value->isNegative()) {
            if ($n % 2 === 0) {
                throw new ArithmeticException(sprintf('The %s of a negative number has no real answer', self::name($n)));
            }

            return self::of($value->negated(), $n, $precision)->negated();
        }

        if ($n > Exact::MAX_DIGITS) {
            throw ArithmeticException::tooLarge('root');
        }

        $numerator = $value->getNumerator();
        $denominator = $value->getDenominator();
        $top = $numerator->nthRoot($n, RoundingMode::Down);
        $bottom = $denominator->nthRoot($n, RoundingMode::Down);

        if ($top->power($n)->isEqualTo($numerator) && $bottom->power($n)->isEqualTo($denominator)) {
            return BigRational::ofFraction($top, $bottom);
        }

        // floor(root × 10ᵏ) with at least two digits beyond $precision. The root is irrational
        // here, so it never sits exactly on a tie and rounding the floor half up is exact.
        $exponent = self::exponent($value);
        $places = $precision + 1 - intdiv($exponent < 0 ? $exponent - $n + 1 : $exponent, $n);
        $shift = $n * $places;

        if (abs($shift) > Exact::MAX_DIGITS) {
            throw ArithmeticException::tooLarge('root');
        }

        $scaled = $shift >= 0
            ? $numerator->multipliedBy(BigInteger::ten()->power($shift))->quotient($denominator)
            : $numerator->quotient($denominator->multipliedBy(BigInteger::ten()->power(-$shift)));
        $digits = $scaled->nthRoot($n, RoundingMode::Down);
        $drop = max(0, strlen((string) $digits) - $precision);
        $rounded = $digits->dividedBy(BigInteger::ten()->power($drop), RoundingMode::HalfUp);

        return Exact::power(BigRational::ten(), $drop - $places)->multipliedBy($rounded);
    }

    /**
     * The unit of a quantity's nth root, and the unit the quantity must be in first:
     * km² → [km, km²], m²/s² → [m/s, m²/s²], ha → [m, m²], L (cube root) → [m, m³].
     *
     * Named units whose symbol spells out a divisible power are split as written (km² → km);
     * anything else goes through the coherent SI units of its dimension (ha → m² → m).
     *
     * @param  positive-int  $n
     * @return array{Unit, Unit} the root's unit, and the unit to convert to before taking the root
     *
     * @throws IncompatibleUnitsException when no unit raised to the nth power gives this one (√m, √°C)
     */
    public static function unit(Unit $unit, int $n, UnitRegistry $registry): array
    {
        if ($n === 1 || $unit === Ratio::One) {
            return [$unit, $unit];
        }

        if ($unit instanceof MeasurementUnit && ! $unit->definition()->isLinear()) {
            throw self::noRoot($unit, $n);
        }

        $expanded = $registry->expand($unit);
        $factors = array_map(
            fn (array $factor) => self::splitPower($factor['unit'], $factor['power'], $registry),
            $expanded instanceof CompoundUnit ? $expanded->factors : [['unit' => $expanded, 'power' => 1]],
        );

        if (self::divisible(array_column($factors, 'power'), $n)) {
            $root = $registry->canonical(new CompoundUnit(array_map(
                fn (array $factor) => ['unit' => $factor['unit'], 'power' => intdiv($factor['power'], $n)],
                $factors,
            )));

            return [$root, $unit];
        }

        // Otherwise build the root from the coherent unit of each base dimension: ha → m², √ → m.
        $exponents = CompoundUnit::vectorOf($unit)->exponents;

        if (isset($exponents['¤']) || isset($exponents['G']) || ! self::divisible(array_values($exponents), $n)) {
            throw self::noRoot($unit, $n);
        }

        $rootFactors = [];

        foreach ($exponents as $base => $exponent) {
            $coherent = self::coherentBase($base, $registry) ?? throw self::noRoot($unit, $n);
            $rootFactors[] = ['unit' => $coherent, 'power' => intdiv($exponent, $n)];
        }

        $root = $registry->canonical(new CompoundUnit($rootFactors));
        $via = $registry->canonical(CompoundUnit::power($root, $n));

        if (! Converter::compatible($unit, $via)) {
            throw self::noRoot($unit, $n);
        }

        return [$root, $via];
    }

    /**
     * A named unit whose symbol is another unit to a power, split into the two: km² → km, 2.
     * Others are left alone.
     *
     * @return array{unit: Unit, power: int}
     */
    private static function splitPower(Unit $unit, int $power, UnitRegistry $registry): array
    {
        if (! $unit instanceof MeasurementUnit
            || ! preg_match('/^(?<base>.+?)(?<power>'.Superscript::pattern().')$/u', $unit->symbol(), $matches)) {
            return ['unit' => $unit, 'power' => $power];
        }

        $base = $registry->tryResolve($matches['base']);
        $exponent = Superscript::parse($matches['power']);

        if (! $base instanceof MeasurementUnit || ! $base->definition()->isLinear() || $exponent === null || $exponent === 0
            || ! CompoundUnit::vectorOf($base)->power($exponent)->equals(CompoundUnit::vectorOf($unit))
            || ! Exact::power(CompoundUnit::coherentFactorOf($base), $exponent)->isEqualTo(CompoundUnit::coherentFactorOf($unit))) {
            return ['unit' => $unit, 'power' => $power];
        }

        return ['unit' => $base, 'power' => $exponent * $power];
    }

    /** "square root", "cube root", "4th root". */
    public static function name(int $n): string
    {
        return match ($n) {
            2 => 'square root',
            3 => 'cube root',
            default => $n.(in_array($n % 100, [11, 12, 13], true) ? 'th' : match ($n % 10) {
                1 => 'st',
                2 => 'nd',
                3 => 'rd',
                default => 'th',
            }).' root',
        };
    }

    private static function noRoot(Unit $unit, int $n): IncompatibleUnitsException
    {
        $power = match ($n) {
            2 => 'squared',
            3 => 'cubed',
            default => "to the power {$n}",
        };

        return new IncompatibleUnitsException(sprintf(
            'Cannot take the %s of %s (%s): no unit %s gives %s',
            self::name($n),
            $unit->symbol() === '' ? '1' : $unit->symbol(),
            $unit->dimension()->label(),
            $power,
            $unit->symbol() === '' ? '1' : $unit->symbol(),
        ));
    }

    /**
     * @param  array<int>  $powers
     */
    private static function divisible(array $powers, int $n): bool
    {
        foreach ($powers as $power) {
            if ($power % $n !== 0) {
                return false;
            }
        }

        return true;
    }

    /** The coherent SI unit of a base dimension: L → m, M → kg, T → s. */
    private static function coherentBase(string $base, UnitRegistry $registry): ?Unit
    {
        $dimension = Dimension::fromVector(new DimensionVector([$base => 1]));

        if ($dimension === Dimension::Derived) {
            return null;
        }

        foreach ($registry->all($dimension) as $candidate) {
            if ($candidate instanceof MeasurementUnit && $candidate->definition()->isLinear()
                && CompoundUnit::coherentFactorOf($candidate)->isEqualTo(1)) {
                return $candidate;
            }
        }

        return null;
    }

    /** floor(log10(value)) for a positive value. */
    private static function exponent(BigRational $value): int
    {
        $exponent = strlen((string) $value->getNumerator()) - strlen((string) $value->getDenominator());

        return $value->isLessThan(Exact::power(BigRational::ten(), $exponent)) ? $exponent - 1 : $exponent;
    }
}
