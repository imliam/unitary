<?php

declare(strict_types=1);

use Livewire\Livewire;
use Unitary\Quantity;
use Unitary\Tests\Laravel\Filament\FilamentTestCase;
use Unitary\Tests\Laravel\Fixtures\EditParcel;
use Unitary\Tests\Laravel\Fixtures\Parcel;

uses(FilamentTestCase::class);

it('shows the record\'s quantities as text', function () {
    $parcel = Parcel::create(['weight' => '2.5 kg', 'height' => '5 ft']);

    Livewire::test(EditParcel::class, ['parcel' => $parcel])
        ->assertSet('data.weight', '2.5 kg')
        ->assertSet('data.height', '5 ft');
});

it('saves text as a quantity', function () {
    $parcel = Parcel::create(['weight' => '1 kg']);

    Livewire::test(EditParcel::class, ['parcel' => $parcel])
        ->set('data.weight', '2 lb 3 oz')
        ->set('data.height', '5 ft 11 in')
        ->call('save')
        ->assertHasNoErrors();

    $parcel->refresh();

    expect($parcel->weight?->isEqualTo(Quantity::parse('35 oz')))->toBeTrue()
        ->and((string) $parcel->height)->toBe('180.34 cm');
});

it('reads a bare number in the field\'s unit', function () {
    $parcel = Parcel::create();

    Livewire::test(EditParcel::class, ['parcel' => $parcel])
        ->set('data.weight', '12')
        ->call('save')
        ->assertHasNoErrors();

    expect((string) $parcel->refresh()->weight)->toBe('12 kg');
});

it('validates the text', function (string $weight, string $error) {
    $parcel = Parcel::create();

    Livewire::test(EditParcel::class, ['parcel' => $parcel])
        ->set('data.weight', $weight)
        ->call('save')
        ->assertHasErrors(['data.weight'])
        ->assertSee($error, false);

    expect($parcel->refresh()->weight)->toBeNull();
})->with([
    ['five florbs', 'must be a valid quantity'],
    ['5 m', 'must be a valid mass'],
    ['31 kg', 'must not be greater than 30 kg'],
]);

it('reads text in the app locale', function () {
    app()->setLocale('de');
    $parcel = Parcel::create(['weight' => '1.5 kg']);

    Livewire::test(EditParcel::class, ['parcel' => $parcel])
        ->assertSet('data.weight', '1,5 kg')
        ->set('data.weight', '2,25 kg')
        ->call('save')
        ->assertHasNoErrors();

    expect((string) $parcel->refresh()->weight)->toBe('2.25 kg');
});

it('clears a quantity when the field is emptied', function () {
    $parcel = Parcel::create(['weight' => '1 kg', 'height' => '1 m']);

    Livewire::test(EditParcel::class, ['parcel' => $parcel])
        ->set('data.height', '')
        ->call('save')
        ->assertHasNoErrors();

    expect($parcel->refresh()->height)->toBeNull();
});
