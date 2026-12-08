<?php

declare(strict_types=1);

namespace Unitary\Laravel;

use Brick\Math\BigNumber;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Database\Schema\ColumnDefinition;
use Illuminate\Http\Request;
use Illuminate\Support\Collection;
use Unitary\Dimension;
use Unitary\Exceptions\ParseException;
use Unitary\Quantity;
use Unitary\Unit;
use Unitary\Unitary;

/**
 * Implementations behind the Request and Collection macros.
 *
 * @internal
 */
final class Macros
{
    public static function register(): void
    {
        Request::macro('quantity', function (string $key, Quantity|string|null $default = null, ?Dimension $dimension = null, Unit|string|null $unit = null): ?Quantity {
            return Macros::requestQuantity($this, $key, $default, $dimension, $unit);
        });

        // $table->quantity('weight') or $table->quantity('height', withUnit: true): columns wide
        // enough to hold Unitary's values without the database rounding them.
        Blueprint::macro('quantity', function (string $column, bool $withUnit = false, bool $nullable = false): ColumnDefinition {
            /** @var Blueprint $this */
            return Macros::quantityColumns($this, $column, $withUnit, $nullable);
        });

        Blueprint::macro('dropQuantity', function (string $column, bool $withUnit = false): void {
            /** @var Blueprint $this */
            $this->dropColumn($withUnit ? [$column.'_value', $column.'_unit'] : [$column]);
        });

        Collection::macro('sumQuantities', function (callable|string|null $using = null, Unit|string|null $unit = null): ?Quantity {
            return Macros::sumQuantities($this, $using, $unit);
        });
    }

    /**
     * $request->quantity('weight'), $request->quantity('weight', '0 kg', Dimension::Mass, unit: 'kg')
     *
     * Input is read the way the input locale writes it (config unitary.locale, else the
     * app's), so "1,5 kg" is one and a half kilograms in German.
     *
     * @throws ParseException when the input is present but isn't a quantity
     *
     * @param  \Unitary\Quantity<\Unitary\Unit>|string|null  $default
     * @return ?\Unitary\Quantity<\Unitary\Unit>
     */
    public static function requestQuantity(Request $request, string $key, Quantity|string|null $default = null, ?Dimension $dimension = null, Unit|string|null $unit = null): ?Quantity
    {
        $value = $request->input($key);

        if ($value === null || $value === '') {
            $value = $default;
        }

        if ($value === null || $value instanceof Quantity) {
            return $value;
        }

        if (! $value instanceof BigNumber && ! is_int($value) && ! is_float($value) && ! is_string($value)) {
            throw ParseException::cannotParse(get_debug_type($value), 'quantity');
        }

        // A default comes from code, so it's read the English way. Input is read the way
        // the input locale writes it: "1,5 kg" in German.
        $locale = $value === $default && $request->input($key) !== $value ? 'en' : InputLocale::current();

        return InputLocale::quantity($value, $dimension, $unit, $locale)
            ?? throw ParseException::cannotParse((string) $value, 'quantity', 'a unit is required');
    }

    /**
     * Sums quantities (or strings like "5 kg") in the first item's unit, or in
     * $unit when given. Returns null for an empty collection without a $unit.
     *
     * @param  Collection<array-key, mixed>  $items
     *
     * @return ?\Unitary\Quantity<\Unitary\Unit>
     */
    public static function sumQuantities(Collection $items, callable|string|null $using = null, Unit|string|null $unit = null): ?Quantity
    {
        $converter = Unitary::converter();

        $quantities = $items
            ->map(fn (mixed $item) => match (true) {
                $using === null => $item,
                is_string($using) => data_get($item, $using),
                default => $using($item),
            })
            ->filter(fn (mixed $item) => $item !== null && $item !== '')
            ->map(fn (mixed $item) => $item instanceof Quantity ? $item : $converter->parseQuantity(is_string($item) ? $item : get_debug_type($item)))
            ->values();

        if ($quantities->isEmpty()) {
            return $unit !== null ? $converter->quantity(0, $unit) : null;
        }

        $total = Quantity::sum($quantities);

        return $unit !== null ? $total->to($unit) : $total;
    }

    /** Decimal places Unitary writes (see Casts\Decimal), and the widest precision common databases allow. */
    public const COLUMN_PRECISION = 38;

    public const COLUMN_SCALE = 20;

    /** Room for compound symbols like "kg⋅m/s²" or "USD/h". */
    public const UNIT_COLUMN_LENGTH = 64;

    /**
     * The columns AsQuantity::of() (one value column) or AsQuantity::withUnit()
     * ({column}_value and {column}_unit) store a quantity in.
     */
    public static function quantityColumns(Blueprint $table, string $column, bool $withUnit, bool $nullable): ColumnDefinition
    {
        $value = $table->decimal($withUnit ? $column.'_value' : $column, self::COLUMN_PRECISION, self::COLUMN_SCALE)->nullable($nullable);

        if (! $withUnit) {
            return $value;
        }

        return $table->string($column.'_unit', self::UNIT_COLUMN_LENGTH)->nullable($nullable);
    }
}
