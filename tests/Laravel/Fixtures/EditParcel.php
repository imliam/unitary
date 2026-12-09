<?php

declare(strict_types=1);

namespace Unitary\Tests\Laravel\Fixtures;

use Filament\Actions\Concerns\InteractsWithActions;
use Filament\Actions\Contracts\HasActions;
use Filament\Schemas\Concerns\InteractsWithSchemas;
use Filament\Schemas\Contracts\HasSchemas;
use Filament\Schemas\Schema;
use Livewire\Component;
use Unitary\Dimension;
use Unitary\Laravel\Filament\QuantityInput;

/**
 * @property-read Schema $form
 */
final class EditParcel extends Component implements HasActions, HasSchemas
{
    use InteractsWithActions;
    use InteractsWithSchemas;

    public Parcel $parcel;

    /** @var array<string, mixed>|null */
    public ?array $data = [];

    public function mount(Parcel $parcel): void
    {
        $this->parcel = $parcel;
        $this->form->fill($parcel->attributesToArray());
    }

    public function form(Schema $schema): Schema
    {
        return $schema
            ->components([
                QuantityInput::make('weight')
                    ->dimension(Dimension::Mass)
                    ->unit('kg')
                    ->max('30 kg'),
                QuantityInput::make('height')
                    ->dimension(Dimension::Length)
                    ->convertTo('cm'),
            ])
            ->statePath('data')
            ->model($this->parcel);
    }

    public function save(): void
    {
        $this->parcel->update($this->form->getState());
    }

    public function render(): string
    {
        return '<div>{{ $this->form }}</div>';
    }
}
