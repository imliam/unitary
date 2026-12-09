<?php

declare(strict_types=1);

namespace Unitary\Tests\Laravel\Fixtures;

use Livewire\Component;
use Unitary\Quantity;

final class ParcelForm extends Component
{
    /** @var ?Quantity<\Unitary\Unit> */
    public ?Quantity $weight = null;

    public mixed $anything = null;

    public string $note = '';

    public function mount(?string $initial = null): void
    {
        $this->weight = $initial === null ? null : Quantity::parse($initial);
    }

    public function double(): void
    {
        $this->weight = $this->weight?->multipliedBy(2);
    }

    public function render(): string
    {
        return '<div><input wire:model="weight"> @error("weight") {{ $message }} @enderror</div>';
    }
}
