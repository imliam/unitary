<?php

declare(strict_types=1);

namespace Unitary\Exceptions;

use Brick\Math\Exception\DivisionByZeroException;
use Brick\Math\Exception\MathException;
use DomainException;
use Throwable;

/**
 * The maths has no answer: dividing by zero, a logarithm of zero, the square
 * root of a negative number, or a result too large to work with.
 */
final class ArithmeticException extends DomainException implements UnitaryException
{
    public static function divisionByZero(?Throwable $previous = null): self
    {
        return new self('Division by zero', previous: $previous);
    }

    public static function tooLarge(string $what = 'number'): self
    {
        return new self(sprintf('The %s is too large to work with', $what));
    }

    public static function from(MathException $exception): self
    {
        return $exception instanceof DivisionByZeroException
            ? self::divisionByZero($exception)
            : new self($exception->getMessage(), previous: $exception);
    }

    /**
     * Runs a calculation, turning brick/math's exceptions into Unitary ones.
     *
     * @template T
     *
     * @param  callable(): T  $calculation
     * @return T
     */
    public static function guard(callable $calculation): mixed
    {
        try {
            return $calculation();
        } catch (MathException $exception) {
            throw self::from($exception);
        }
    }
}
