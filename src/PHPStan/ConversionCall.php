<?php

declare(strict_types=1);

namespace Unitary\PHPStan;

use PhpParser\Node\Arg;
use PHPStan\Analyser\Scope;
use PHPStan\Type\ObjectType;
use PHPStan\Type\Type;
use PHPStan\Type\TypeCombinator;
use PHPStan\Type\VerbosityLevel;
use ReflectionMethod;
use Throwable;
use Unitary\Dimension;
use Unitary\Quantity;
use Unitary\Time\Timezone;
use Unitary\Time\ZonedTime;
use Unitary\Unitary;

/**
 * The shared logic for convert(), Unitary::convert(), Quantity::of() and
 * friends: work out the result type, or the error, from literal arguments.
 *
 * Results are memoised per operation and argument types, since the return
 * type extensions and the rule each see the same call, and code tends to
 * repeat the same literals.
 *
 * @internal
 */
final class ConversionCall
{
    /** The function or method behind each operation, for mapping named arguments onto parameters. */
    private const CALLEES = [
        'convert' => [Unitary::class, 'convert'],
        'quantity' => [Unitary::class, 'quantity'],
        'unit' => [Unitary::class, 'unit'],
        'quantity_with_unit' => [Quantity::class, 'of'],
        'parseQuantity' => [Quantity::class, 'parse'],
    ];

    private const MEMO_LIMIT = 10_000;

    /** @var array<string, array{?Type, ?Throwable}> */
    private static array $memo = [];

    /** @var array<string, list<string>> */
    private static array $parameters = [];

    /**
     * @param  array<Arg>  $args  the call's arguments as written, positional or named
     * @return array{?Type, ?Throwable} the precise result type, and the error if the literal can't be converted
     */
    public static function analyse(string $operation, array $args, Scope $scope): array
    {
        $args = self::arguments($operation, $args);

        if ($args === null || ! isset($args[0])) {
            return [null, null];
        }

        $types = [$scope->getType($args[0]->value)];

        if (isset($args[1])) {
            $types[1] = $scope->getType($args[1]->value);
        }

        $key = $operation;

        foreach ($types as $type) {
            $key .= "\0".$type->describe(VerbosityLevel::precise());
        }

        if (array_key_exists($key, self::$memo)) {
            return self::$memo[$key];
        }

        if (count(self::$memo) >= self::MEMO_LIMIT) {
            self::$memo = [];
        }

        return self::$memo[$key] = self::compute($operation, $types[0], $types[1] ?? null);
    }

    /**
     * Arguments by parameter position, whether they were passed positionally or
     * by name (`Quantity::of(unit: 'kg', value: 5)`). Null when that can't be
     * known, as with spread arguments or an unknown name.
     *
     * @param  array<Arg>  $args
     * @return array<int, Arg>|null
     */
    public static function arguments(string $operation, array $args): ?array
    {
        $parameters = self::parameters($operation);
        $positional = [];
        $position = 0;

        foreach ($args as $arg) {
            if ($arg->unpack) {
                return null;
            }

            if ($arg->name === null) {
                $positional[$position++] = $arg;

                continue;
            }

            $index = array_search($arg->name->toString(), $parameters, true);

            if ($index === false || isset($positional[$index])) {
                return null;
            }

            $positional[$index] = $arg;
        }

        return $positional;
    }

    /**
     * tryConvert() and try_convert(): convert()'s type, or null. A literal that can't be
     * converted isn't typed as null, since units registered at runtime may make it work.
     *
     * @param  array<Arg>  $args
     */
    public static function tryConvert(array $args, Scope $scope): ?Type
    {
        [$type, $error] = self::analyse('convert', $args, $scope);

        return $type === null || $error !== null ? null : TypeCombinator::addNull($type);
    }

    public static function isQuantity(Type $type): bool
    {
        return (new ObjectType(Quantity::class))->isSuperTypeOf($type)->yes();
    }

    /**
     * Forgets memoised results (for tests).
     */
    public static function reset(): void
    {
        self::$memo = [];
    }

    /**
     * @return list<string>
     */
    private static function parameters(string $operation): array
    {
        if (! isset(self::$parameters[$operation])) {
            [$class, $method] = self::CALLEES[$operation] ?? [null, null];
            $reflection = $class === null || $method === null ? null : new ReflectionMethod($class, $method);

            self::$parameters[$operation] = $reflection === null ? [] : array_map(fn (\ReflectionParameter $p) => $p->getName(), $reflection->getParameters());
        }

        return self::$parameters[$operation];
    }

    /**
     * @return array{?Type, ?Throwable}
     */
    private static function compute(string $operation, Type $valueType, ?Type $unitType): array
    {
        // convert('5 kg', null) is convert('5 kg').
        if ($unitType !== null && $unitType->isNull()->yes() && in_array($operation, ['convert', 'quantity', 'unit', 'parseQuantity'], true)) {
            $unitType = null;
        }

        if ($operation === 'unit') {
            return self::unit($valueType, $unitType);
        }

        $value = UnitTypes::literal($valueType);

        if ($operation === 'parseQuantity' || ($unitType === null && in_array($operation, ['convert', 'quantity'], true))) {
            if (! is_string($value)) {
                return [null, null];
            }

            $locale = null;

            if ($operation === 'parseQuantity' && $unitType !== null) {
                // Quantity::parse('1,5 kg', 'de'): only a literal locale can be checked.
                $locale = UnitTypes::literal($unitType);

                if (! is_string($locale)) {
                    return [null, null];
                }
            }

            $converter = UnitTypes::converter();
            [$result, $error] = UnitTypes::attempt(fn () => match ($operation) {
                'quantity', 'parseQuantity' => $converter->parseQuantity($value, locale: $locale),
                default => $converter->convert($value),
            });

            return [$result === null ? null : UnitTypes::typeOf($result), $error];
        }

        if ($unitType === null) {
            return [null, null];
        }

        // A value plus a unit: the unit alone decides the type, and the value can be checked when it's a literal.
        $unit = UnitTypes::unitArgument($unitType);

        if ($unit !== null) {
            $error = $value === null ? null : UnitTypes::attempt(fn () => UnitTypes::converter()->quantity($value, $unit))[1];

            return [UnitTypes::quantityType($unit), $error];
        }

        $strings = $unitType->getConstantStrings();

        if (count($strings) !== 1) {
            return [null, null];
        }

        if ($operation === 'convert' && Timezone::tryResolve($strings[0]->getValue()) !== null) {
            return [new ObjectType(ZonedTime::class), null];
        }

        return [null, UnitTypes::attempt(fn () => UnitTypes::converter()->units()->resolve($strings[0]->getValue()))[1]];
    }

    /**
     * Unitary::unit('km/h'), optionally preferring a dimension.
     *
     * @return array{?Type, ?Throwable}
     */
    private static function unit(Type $unitType, ?Type $preferType): array
    {
        $strings = $unitType->getConstantStrings();

        if (count($strings) !== 1) {
            return [null, null];
        }

        $prefer = null;

        if ($preferType !== null) {
            $cases = $preferType->getEnumCases();

            if (count($cases) !== 1 || $cases[0]->getClassName() !== Dimension::class) {
                return [null, null];
            }

            $prefer = constant(Dimension::class.'::'.$cases[0]->getEnumCaseName());
            assert($prefer instanceof Dimension);
        }

        [$unit, $error] = UnitTypes::attempt(fn () => UnitTypes::converter()->units()->resolve($strings[0]->getValue(), $prefer));

        return [$unit instanceof \Unitary\Unit ? UnitTypes::unitType($unit) : null, $error];
    }
}
