<?php

declare(strict_types=1);

namespace Unitary\PHPStan;

use PhpParser\Node\Expr\FuncCall;
use PHPStan\Analyser\Scope;
use PHPStan\Reflection\FunctionReflection;
use PHPStan\Type\DynamicFunctionReturnTypeExtension;
use PHPStan\Type\Type;

/**
 * convert('5 kg') is Quantity<Mass::Kilogram>; convert('#fff') is Hex.
 * quantity(5, 'kg') is Quantity<Mass::Kilogram>; try_convert('5 kg') is Quantity<Mass::Kilogram>|null.
 */
final class ConvertFunctionReturnTypeExtension implements DynamicFunctionReturnTypeExtension
{
    public function isFunctionSupported(FunctionReflection $functionReflection): bool
    {
        return in_array($functionReflection->getName(), ['Unitary\convert', 'Unitary\quantity', 'Unitary\try_convert'], true);
    }

    public function getTypeFromFunctionCall(FunctionReflection $functionReflection, FuncCall $functionCall, Scope $scope): ?Type
    {
        return match ($functionReflection->getName()) {
            'Unitary\quantity' => ConversionCall::analyse('quantity', $functionCall->getArgs(), $scope)[0],
            'Unitary\try_convert' => ConversionCall::tryConvert($functionCall->getArgs(), $scope),
            default => ConversionCall::analyse('convert', $functionCall->getArgs(), $scope)[0],
        };
    }
}
