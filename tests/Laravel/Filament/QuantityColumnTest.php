<?php

declare(strict_types=1);

use Livewire\Livewire;
use Unitary\Tests\Laravel\Filament\FilamentTestCase;
use Unitary\Tests\Laravel\Fixtures\ListParcels;
use Unitary\Tests\Laravel\Fixtures\Parcel;
use Unitary\Tests\Laravel\Fixtures\ShowParcel;

uses(FilamentTestCase::class);

it('formats quantities in a table', function () {
    Parcel::create(['weight' => '1.5 kg', 'height' => '5 ft 11 in']);

    Livewire::test(ListParcels::class)
        ->assertSee('1,500 g')
        ->assertSee('71.0 in');
});

it('sorts by quantity, including two-column quantities', function () {
    $short = Parcel::create(['weight' => '3 kg', 'height' => '1 m']);
    $tall = Parcel::create(['weight' => '1 kg', 'height' => '5 ft']);
    $middle = Parcel::create(['weight' => '2 kg', 'height' => '120 cm']);

    Livewire::test(ListParcels::class)
        ->sortTable('height')
        ->assertCanSeeTableRecords([$short, $middle, $tall], inOrder: true)
        ->sortTable('height', 'desc')
        ->assertCanSeeTableRecords([$tall, $middle, $short], inOrder: true)
        ->sortTable('weight')
        ->assertCanSeeTableRecords([$tall, $middle, $short], inOrder: true);
});

it('formats quantities in an infolist', function () {
    $parcel = Parcel::create(['weight' => '10 kg', 'height' => '2 m']);

    Livewire::test(ShowParcel::class, ['parcel' => $parcel])
        ->assertSee('22.05 lb')
        ->assertSee('2 meters');
});
