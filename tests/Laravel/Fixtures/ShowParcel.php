<?php

declare(strict_types=1);

namespace Unitary\Tests\Laravel\Fixtures;

use Filament\Actions\Concerns\InteractsWithActions;
use Filament\Actions\Contracts\HasActions;
use Filament\Schemas\Concerns\InteractsWithSchemas;
use Filament\Schemas\Contracts\HasSchemas;
use Filament\Schemas\Schema;
use Livewire\Component;
use Unitary\Laravel\Filament\QuantityEntry;

final class ShowParcel extends Component implements HasActions, HasSchemas
{
    use InteractsWithActions;
    use InteractsWithSchemas;

    public Parcel $parcel;

    public function infolist(Schema $schema): Schema
    {
        return $schema
            ->record($this->parcel)
            ->components([
                QuantityEntry::make('weight')->displayUnit('lb')->decimals(2),
                QuantityEntry::make('height')->unitDisplay('long'),
            ]);
    }

    public function render(): string
    {
        return '<div>{{ $this->infolist }}</div>';
    }
}
