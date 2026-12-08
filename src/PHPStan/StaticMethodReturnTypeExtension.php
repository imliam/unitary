<?php

declare(strict_types=1);

namespace Unitary\PHPStan;

use PhpParser\Node\Expr\StaticCall;
use PHPStan\Analyser\Scope;
use PHPStan\Reflection\MethodReflection;
use PHPStan\Type\DynamicStaticMethodReturnTypeExtension;
use PHPStan\Type\Type;
use Unitary\Quantity;
use Unitary\Unitary;

/**
 * Unitary::convert(), Unitary::tryConvert(), Unitary::quantity(), Unitary::unit(), Quantity::of() and Quantity::parse() with literals.
 */
final class StaticMethodReturnTypeExtension implements DynamicStaticMethodReturnTypeExtension
{
    /**
     * @param  class-string  $class
     */
    public function __construct(private string $class = Unitary::class)
    {
    }

    public function getClass(): string
    {
        return $this->class;
    }

    public function isStaticMethodSupported(MethodReflection $methodReflection): bool
    {
        return in_array($methodReflection->getName(), $this->class === Quantity::class ? ['of', 'parse'] : ['convert', 'tryConvert', 'quantity', 'unit'], true);
    }

    public function getTypeFromStaticMethodCall(MethodReflection $methodReflection, StaticCall $methodCall, Scope $scope): ?Type
    {
        if ($this->class === Unitary::class && $methodReflection->getName() === 'tryConvert') {
            return ConversionCall::tryConvert($methodCall->getArgs(), $scope);
        }

        return ConversionCall::analyse(self::operation($this->class, $methodReflection->getName()), $methodCall->getArgs(), $scope)[0];
    }

    /** Maps a static method onto the ConversionCall operation it performs. */
    public static function operation(string $class, string $method): string
    {
        return match (true) {
            $class === Quantity::class && $method === 'of' => 'quantity_with_unit',
            $class === Quantity::class && $method === 'parse' => 'parseQuantity',
            default => $method,
        };
    }
}
