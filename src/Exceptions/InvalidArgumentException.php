<?php

declare(strict_types=1);

namespace Unitary\Exceptions;

/**
 * A method was called with an argument it can't use, e.g. a negative number of
 * significant figures or a unit that can't be broken down.
 */
final class InvalidArgumentException extends \InvalidArgumentException implements UnitaryException
{
}
