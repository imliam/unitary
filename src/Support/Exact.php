<?php

declare(strict_types=1);

namespace Unitary\Support;

use Brick\Math\BigInteger;
use Brick\Math\BigNumber;
use Brick\Math\BigRational;
use Unitary\Exceptions\ArithmeticException;
use Unitary\Exceptions\InvalidArgumentException;

/**
 * Evaluates the small exact expressions used in unit definitions,
 * e.g. "0.45359237 * 9.80665 / 0.3048", "pi / 180" or "10^-3".
 * Only multiplication, division and integer powers are supported.
 *
 * @internal
 */
final class Exact
{
    /** π to 64 decimal places; good enough for any real-world conversion. */
    public const PI = '3.1415926535897932384626433832795028841971693993751058209749445923';

    /**
     * The most digits a power may have in its numerator or denominator. 2^10000000 would take
     * a while and 9^9^9 would never finish; nothing measurable needs more than this.
     */
    public const MAX_DIGITS = 10_000;

    public static function of(BigNumber|int|string $value): BigRational
    {
        if (! is_string($value)) {
            return BigRational::of($value);
        }

        $parts = preg_split('/\s*([*\/])\s*/', trim($value), -1, PREG_SPLIT_DELIM_CAPTURE);

        if ($parts === false || $parts === ['']) {
            throw new InvalidArgumentException("Invalid expression \"{$value}\"");
        }

        $result = self::term($parts[0]);

        for ($i = 1, $count = count($parts); $i < $count; $i += 2) {
            $operand = self::term($parts[$i + 1] ?? throw new InvalidArgumentException("Invalid expression \"{$value}\""));
            $result = $parts[$i] === '*' ? $result->multipliedBy($operand) : $result->dividedBy($operand);
        }

        return $result;
    }

    /**
     * @throws ArithmeticException when the result would be too large, or for zero to a negative power.
     */
    public static function power(BigRational $base, int $exponent): BigRational
    {
        self::assertPowerSize($base, $exponent);

        if ($exponent < 0 && $base->isZero()) {
            throw ArithmeticException::divisionByZero();
        }

        $result = $base->power(abs($exponent));

        return $exponent < 0 ? $result->reciprocal() : $result;
    }

    /**
     * Throws when base^exponent would have more than MAX_DIGITS digits above or below the line.
     *
     * @throws ArithmeticException
     */
    public static function assertPowerSize(BigRational $base, BigNumber|int $exponent): void
    {
        $digits = max(self::log10($base->getNumerator()->abs()), self::log10($base->getDenominator()));

        // A base of 0, 1 or -1 never grows, however large the exponent.
        if ($digits <= 0.0) {
            return;
        }

        if (abs(is_int($exponent) ? (float) $exponent : $exponent->toFloat()) * $digits > self::MAX_DIGITS) {
            throw ArithmeticException::tooLarge('power');
        }
    }

    /** log₁₀ of a non-negative integer, close enough for estimating sizes. */
    private static function log10(BigInteger $value): float
    {
        if ($value->isZero()) {
            return 0.0;
        }

        $digits = (string) $value;

        return strlen($digits) <= 15
            ? log10((float) $digits)
            : strlen($digits) - 15 + log10((float) substr($digits, 0, 15));
    }

    private static function term(string $term): BigRational
    {
        if (str_contains($term, '^')) {
            [$base, $exponent] = explode('^', $term, 2);

            return self::power(self::term($base), (int) $exponent);
        }

        return $term === 'pi' ? BigRational::of(self::PI) : BigRational::of($term);
    }
}
