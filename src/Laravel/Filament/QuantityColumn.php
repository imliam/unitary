<?php

declare(strict_types=1);

namespace Unitary\Laravel\Filament;

use Closure;
use Filament\Tables\Columns\TextColumn;
use Illuminate\Database\Eloquent\Builder;

/**
 * A table column for quantities:
 *
 *     QuantityColumn::make('weight')->decimals(2)->displayUnit('lb')->sortable()
 *
 * On a model that uses HasQuantities, sorting goes through orderByQuantity(),
 * so columns cast with AsQuantity::withUnit() sort by their value.
 */
class QuantityColumn extends TextColumn
{
    use FormatsQuantities;

    protected function setUp(): void
    {
        parent::setUp();

        $this->setUpQuantityFormatting();
    }

    /**
     * @param  bool|array<string>|Closure  $condition
     */
    public function sortable(bool|array|Closure $condition = true, ?Closure $query = null): static
    {
        $name = $this->getName();

        if ($query === null && $condition !== false && ! str_contains($name, '.')) {
            /** @param  Builder<\Illuminate\Database\Eloquent\Model>  $query */
            $query = static function (Builder $query, string $direction) use ($name): void {
                $direction = strtolower($direction) === 'desc' ? 'desc' : 'asc';

                if (method_exists($query->getModel(), 'scopeOrderByQuantity')) {
                    $query->getModel()->scopeOrderByQuantity($query, $name, $direction);
                } else {
                    $query->orderBy($query->qualifyColumn($name), $direction);
                }
            };
        }

        return parent::sortable($condition, $query);
    }
}
