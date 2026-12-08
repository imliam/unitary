<?php

declare(strict_types=1);

namespace Unitary\PHPStan;

use PhpParser\Node\Expr\StaticCall;
use PHPStan\Analyser\Scope;
use PHPStan\Reflection\MethodReflection;
use PHPStan\Type\DynamicStaticMethodReturnTypeExtension;
use PHPStan\Type\Generic\GenericObjectType;
use PHPStan\Type\Type;
use Unitary\Quantity;
use Unitary\Units\TemperatureDifference;

/**
 * Quantity::sum(), average(), min() and max() keep the first quantity's unit, whether the
 * quantities are passed directly or as one iterable:
 *
 *     Quantity::sum($km, $miles)    →  Quantity<Length::Kilometer>
 *     Quantity::max($listOfKm)      →  Quantity<Length::Kilometer>
 */
final class AggregateReturnTypeExtension implements DynamicStaticMethodReturnTypeExtension
{
    public function getClass(): string
    {
        return Quantity::class;
    }

    public function isStaticMethodSupported(MethodReflection $methodReflection): bool
    {
        return in_array($methodReflection->getName(), ['sum', 'average', 'min', 'max'], true);
    }

    public function getTypeFromStaticMethodCall(MethodReflection $methodReflection, StaticCall $methodCall, Scope $scope): ?Type
    {
        $args = $methodCall->getArgs();

        if (! isset($args[0]) || $args[0]->name !== null) {
            return null;
        }

        $type = $scope->getType($args[0]->value);

        // Quantity::sum(...$list), or Quantity::sum($list) with a single iterable.
        if ($args[0]->unpack || (count($args) === 1 && ! ConversionCall::isQuantity($type) && $type->isIterable()->yes())) {
            $type = $type->getIterableValueType();
        }

        $unitType = UnitTypes::quantityUnit($type);

        if ($unitType === null) {
            return null;
        }

        // A difference plus a temperature is that temperature, so the sum's unit isn't known.
        if ($methodReflection->getName() === 'sum' && UnitTypes::unit($unitType) instanceof TemperatureDifference) {
            return null;
        }

        return new GenericObjectType(Quantity::class, [$unitType]);
    }
}
