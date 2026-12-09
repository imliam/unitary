<?php

declare(strict_types=1);

namespace Unitary\Tests\Laravel\Fixtures;

use Filament\Actions\Concerns\InteractsWithActions;
use Filament\Actions\Contracts\HasActions;
use Filament\Schemas\Concerns\InteractsWithSchemas;
use Filament\Schemas\Contracts\HasSchemas;
use Filament\Tables\Concerns\InteractsWithTable;
use Filament\Tables\Contracts\HasTable;
use Filament\Tables\Table;
use Livewire\Component;
use Unitary\Laravel\Filament\QuantityColumn;

final class ListParcels extends Component implements HasActions, HasSchemas, HasTable
{
    use InteractsWithActions;
    use InteractsWithSchemas;
    use InteractsWithTable;

    public function table(Table $table): Table
    {
        return $table
            ->query(Parcel::query())
            ->columns([
                QuantityColumn::make('weight')->displayUnit('g')->decimals(0)->sortable(),
                QuantityColumn::make('height')->decimals(1)->sortable(),
            ]);
    }

    public function render(): string
    {
        return '<div>{{ $this->table }}</div>';
    }
}
